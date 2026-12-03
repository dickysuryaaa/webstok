<?php

namespace App\Http\Controllers;

use App\Http\Requests\KeranjangRequest;
use App\Http\Requests\PenjualanRequest;
use App\Models\Penjualan;
use App\Models\Produk;
use App\Services\MidtransService;
use App\Services\PenjualanService;
use App\Support\Rupiah;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;
use RuntimeException;

class PenjualanController extends Controller
{
    public function index(Request $request): View
    {
        $pemilik = $request->user()->isPemilik();

        // Pilihan produk untuk form: tanpa harga_beli, untuk semua peran.
        $pilihan = Produk::query()
            ->select(['id', 'nama_produk', 'stok', 'harga_jual', 'gambar'])
            ->orderBy('nama_produk')
            ->get()
            ->map(fn ($p) => [
                'id' => $p->id,
                'nama' => $p->nama_produk,
                'stok' => $p->stok,
                'harga' => $p->harga_jual,
                'harga_teks' => Rupiah::format($p->harga_jual),
                'gambar' => $p->gambar ? asset('storage/'.$p->gambar) : null,
            ])
            ->values();

        // Kolom keuntungan hanya dimuat dari DB untuk pemilik.
        $kolom = ['id', 'produk_id', 'jumlah', 'total_harga', 'tanggal_penjualan', 'kode_transaksi', 'metode_pembayaran', 'status_pembayaran'];
        if ($pemilik) {
            $kolom[] = 'keuntungan';
        }

        $hariIni = Penjualan::query()
            ->select($kolom)
            ->with('produk:id,nama_produk')
            ->whereBetween('tanggal_penjualan', [now()->startOfDay(), now()->endOfDay()])
            ->orderByDesc('tanggal_penjualan')
            ->orderByDesc('id')
            ->get();

        return view('penjualan.index', [
            'pilihan' => $pilihan,
            'hariIni' => $hariIni,
            'pemilik' => $pemilik,
        ]);
    }

    public function store(PenjualanRequest $request, PenjualanService $service): RedirectResponse
    {
        $penjualan = $service->catat(
            $request->user(),
            (int) $request->validated('produk_id'),
            (int) $request->validated('jumlah'),
        );

        $produk = Produk::query()->select(['id', 'nama_produk', 'stok'])->find($penjualan->produk_id);

        return redirect()->route('penjualan.index')->with(
            'status',
            'Penjualan tercatat: '.$produk->nama_produk.' x '.$penjualan->jumlah
                .' = '.Rupiah::format($penjualan->total_harga).'. Sisa stok: '.$produk->stok.' unit.'
        );
    }

    public function storeKeranjang(KeranjangRequest $request, PenjualanService $service): RedirectResponse
    {
        $hasil = $service->catatBanyak($request->user(), $request->validated('items'));

        return redirect()->route('penjualan.index')->with(
            'status',
            'Penjualan tercatat ('.$hasil->count().' barang): total '
            .Rupiah::format($hasil->sum('total_harga')).'. Kode: '.$hasil->first()->kode_transaksi.'.'
        );
    }

    // ------------------------------------------------------------------
    // Pembayaran QR (Midtrans)
    // ------------------------------------------------------------------

    /** Kunci cache untuk alamat gambar QR (QR hanya diberikan sekali saat dibuat). */
    public static function kunciQr(string $kode): string
    {
        return 'qr-pembayaran:'.$kode;
    }

    /**
     * Simpan keranjang sebagai pesanan "menunggu", lalu minta QR ke Midtrans.
     * Stok belum berkurang; baru berkurang saat pembayaran lunas.
     */
    public function buatQr(KeranjangRequest $request, PenjualanService $service, MidtransService $midtrans): RedirectResponse
    {
        $baris = $service->buatPesananMenunggu($request->user(), $request->validated('items'));

        $kode = $baris->first()->kode_transaksi;
        $total = (int) $baris->sum('total_harga');

        try {
            $qr = $midtrans->buatQr($kode, $total);

            if (! $qr['qr_url']) {
                throw new RuntimeException('Midtrans tidak mengembalikan alamat QR.');
            }
        } catch (RuntimeException $e) {
            report($e);
            $service->tandaiGagal($kode);

            return back()->withInput()->withErrors([
                'keranjang' => 'QR pembayaran gagal dibuat. Coba lagi, atau pilih bayar tunai.',
            ]);
        }

        // QR GoPay/QRIS kedaluwarsa dalam beberapa menit, jadi cukup disimpan 15 menit.
        Cache::put(self::kunciQr($kode), $qr['qr_url'], now()->addMinutes(15));

        return redirect()->route('penjualan.qr', $kode);
    }

    /** Halaman QR. Tampilannya (penjualan/qr.blade.php) dibuat di E3b. */
    public function tampilQr(string $kode): View
    {
        $baris = $this->pesananOnline($kode);

        return view('penjualan.qr', [
            'kode' => $kode,
            'baris' => $baris,
            'status' => $baris->first()->status_pembayaran,
            'total' => (int) $baris->sum('total_harga'),
            'qrUrl' => Cache::get(self::kunciQr($kode)),
        ]);
    }

    /** Dipanggil berkala oleh layar kasir untuk menanyakan status pembayaran. */
    public function cekStatus(string $kode, PenjualanService $service, MidtransService $midtrans): JsonResponse
    {
        $this->pesananOnline($kode); // 404 kalau tidak ada atau bukan pesanan online

        try {
            $status = $service->periksaPembayaran($kode, $midtrans);
        } catch (RuntimeException $e) {
            report($e);

            return response()->json([
                'status' => 'galat',
                'pesan' => 'Status pembayaran belum bisa diperiksa. Mencoba lagi...',
            ]);
        }

        return response()->json(['status' => $status]);
    }

    /**
     * Ambil baris pesanan online berdasarkan kode. Kolom keuntungan sengaja
     * tidak dimuat, supaya tidak pernah bocor ke layar kasir.
     *
     * @return Collection<int, Penjualan>
     */
    private function pesananOnline(string $kode): Collection
    {
        $baris = Penjualan::query()
            ->select(['id', 'kode_transaksi', 'produk_id', 'jumlah', 'total_harga', 'status_pembayaran', 'tanggal_penjualan'])
            ->with('produk:id,nama_produk')
            ->where('kode_transaksi', $kode)
            ->where('metode_pembayaran', 'online')
            ->orderBy('id')
            ->get();

        abort_if($baris->isEmpty(), 404);

        return $baris;
    }
}