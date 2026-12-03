<?php

namespace App\Http\Controllers\Pembeli;

use App\Http\Controllers\Controller;
use App\Models\Penjualan;
use App\Models\Produk;
use App\Models\Pesanan;
use App\Services\MidtransPembeliService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class CheckoutController extends Controller
{
    /**
     * Membuat pesanan dari satu atau beberapa produk.
     */
    public function store(
        Request $request,
        MidtransPembeliService $midtrans
    ) {
        $validated = $request->validate([
            'produk' => ['required', 'array', 'min:1'],
            'produk.*.produk_id' => [
                'required',
                'integer',
                'distinct',
                'exists:produk,id',
            ],
            'produk.*.jumlah' => [
                'required',
                'integer',
                'min:1',
                'max:1000',
            ],
        ]);

        $pesanan = null;

        try {
            // Membuat pesanan dan detail pesanan.
            $pesanan = DB::transaction(function () use (
                $validated,
                $request
            ) {
                $daftarProduk = collect($validated['produk']);

                $produkDatabase = Produk::whereIn(
                    'id',
                    $daftarProduk->pluck('produk_id')
                )
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                $totalHarga = 0;
                $detail = [];

                foreach ($daftarProduk as $item) {
                    $produk = $produkDatabase->get(
                        (int) $item['produk_id']
                    );

                    $jumlah = (int) $item['jumlah'];

                    if (! $produk || $produk->stok < $jumlah) {
                        throw new RuntimeException(
                            'Stok produk ' .
                            ($produk->nama_produk ?? '') .
                            ' tidak mencukupi.'
                        );
                    }

                    $harga = (int) $produk->harga_jual;
                    $subtotal = $harga * $jumlah;

                    $totalHarga += $subtotal;

                    $detail[] = [
                        'produk_id' => $produk->id,
                        'nama_produk' => $produk->nama_produk,
                        'harga_satuan' => $harga,
                        'jumlah' => $jumlah,
                        'subtotal' => $subtotal,
                    ];
                }

                if ($totalHarga <= 0) {
                    throw new RuntimeException(
                        'Total pembayaran tidak valid.'
                    );
                }

                $kodePesanan = 'PSN-' .
                    strtoupper(Str::random(12));

                $pesanan = Pesanan::create([
                    'kode_pesanan' => $kodePesanan,
                    'user_id' => $request->user()->id,
                    'total_harga' => $totalHarga,
                    'status_pesanan' => 'menunggu_pembayaran',
                    'status_pembayaran' => 'pending',
                    'midtrans_order_id' => $kodePesanan,
                ]);

                foreach ($detail as $item) {
                    $pesanan->detailPesanan()->create($item);
                }

                return $pesanan;
            });

            // Membuat QR pembayaran menggunakan Midtrans Romi.
            $pembayaran = $midtrans->buatQr(
                $pesanan->midtrans_order_id,
                (int) $pesanan->total_harga
            );

            if (
                empty($pembayaran['transaction_id']) ||
                empty($pembayaran['qr_url']) ||
                empty($pembayaran['status'])
            ) {
                throw new RuntimeException(
                    'Respons pembayaran dari Midtrans tidak lengkap.'
                );
            }

            $pesanan->update([
                'midtrans_transaction_id' =>
                    $pembayaran['transaction_id'],
                'qr_url' => $pembayaran['qr_url'],
                'status_pembayaran' => $pembayaran['status'],
            ]);

            $pesanan->load('detailPesanan');

            return response()->json([
                'message' => 'Pesanan berhasil dibuat.',
                'pesanan' => [
                    'kode_pesanan' => $pesanan->kode_pesanan,
                    'total_harga' => $pesanan->total_harga,
                    'status_pesanan' => $pesanan->status_pesanan,
                    'status_pembayaran' =>
                        $pesanan->status_pembayaran,
                    'qr_url' => $pesanan->qr_url,
                    'detail' => $pesanan->detailPesanan,
                ],
            ], 201);

        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'message' =>
                    'Checkout belum dapat diselesaikan. Periksa kembali status pesanan sebelum mencoba ulang.',
                'kode_pesanan' => $pesanan?->kode_pesanan,
            ], 503);
        }
    }

    /**
     * Memeriksa pembayaran dan mengurangi stok setelah lunas.
     */
    public function verifikasi(
        Request $request,
        Pesanan $pesanan,
        MidtransPembeliService $midtrans
    ) {
        // Memastikan pesanan milik pembeli yang login.
        abort_unless(
            (int) $pesanan->user_id ===
                (int) $request->user()->id,
            403,
            'Kamu tidak memiliki akses ke pesanan ini.'
        );

        // Batalkan otomatis semua pesanan akun ini yang lewat 24 jam.
        Pesanan::batalkanKedaluwarsaMilik($request->user()->id);
        $pesanan->refresh();

        if ($pesanan->status_pesanan === 'dibatalkan') {
            return response()->json([
                'message' => 'Pesanan dibatalkan.',
                'status_pembayaran' => $pesanan->status_pembayaran,
                'status_pesanan' => 'dibatalkan',
            ], 422);
        }

        if (empty($pesanan->midtrans_order_id)) {
            return response()->json([
                'message' => 'ID pesanan Midtrans tidak tersedia.',
            ], 422);
        }

        try {
            // Memeriksa status langsung ke Midtrans Romi.
            $hasil = $midtrans->status(
                $pesanan->midtrans_order_id
            );

            // Memastikan nominal sesuai dengan total pesanan.
            // Status gagal/kedaluwarsa tidak membutuhkan pencocokan nominal.
            if (
                ! MidtransPembeliService::gagal($hasil['status'] ?? '') &&
                (
                    ! isset($hasil['jumlah']) ||
                    (int) $hasil['jumlah'] !==
                        (int) $pesanan->total_harga
                )
            ) {
                return response()->json([
                    'message' => 'Nominal pembayaran tidak sesuai.',
                ], 422);
            }

            $status = $hasil['status'] ?? null;

            if (! $status) {
                return response()->json([
                    'message' => 'Status pembayaran belum tersedia.',
                ], 502);
            }

            // Pembayaran belum lunas atau gagal.
            if (! MidtransPembeliService::lunas($status)) {
                $hasilProses = DB::transaction(
                    function () use ($pesanan, $status) {
                        $order = Pesanan::whereKey($pesanan->id)
                            ->lockForUpdate()
                            ->firstOrFail();

                        if ($order->stok_dikurangi_at !== null) {
                            return 'sudah_diproses';
                        }

                        // Jika pesanan dibatalkan, jangan ubah statusnya.
                        if (
                            $order->status_pesanan === 'dibatalkan'
                        ) {
                            return 'dibatalkan';
                        }

                        $order->status_pembayaran = $status;

                        if (
                            MidtransPembeliService::gagal($status)
                        ) {
                            $order->status_pesanan = 'dibatalkan';
                        }

                        $order->save();

                        return 'belum_lunas';
                    }
                );

                if ($hasilProses === 'dibatalkan') {
                    return response()->json([
                        'message' => 'Pesanan sudah dibatalkan.',
                        'status_pesanan' => 'dibatalkan',
                    ], 422);
                }

                return response()->json([
                    'message' =>
                        MidtransPembeliService::gagal($status)
                            ? 'Pembayaran gagal atau kedaluwarsa.'
                            : 'Pembayaran masih menunggu konfirmasi.',
                    'status_pembayaran' => $status,
                    'status_pesanan' =>
                        MidtransPembeliService::gagal($status)
                            ? 'dibatalkan'
                            : 'menunggu_pembayaran',
                ]);
            }

            // Pembayaran lunas: proses stok secara atomik.
            $hasilProses = DB::transaction(
                function () use ($pesanan, $status) {
                    $order = Pesanan::whereKey($pesanan->id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    // Mencegah stok berkurang dua kali.
                    if ($order->stok_dikurangi_at !== null) {
                        return 'sudah_diproses';
                    }

                    // Pembayaran terlambat setelah pesanan dibatalkan.
                    if (
                        $order->status_pesanan === 'dibatalkan'
                    ) {
                        $order->status_pembayaran = $status;
                        $order->status_pesanan = 'perlu_penanganan';
                        $order->save();

                        return 'perlu_penanganan';
                    }

                    $detail = $order->detailPesanan;

                    if ($detail->isEmpty()) {
                        $order->status_pembayaran = $status;
                        $order->status_pesanan = 'perlu_penanganan';
                        $order->save();

                        return 'perlu_penanganan';
                    }

                    $produkIds = $detail->pluck('produk_id')
                        ->unique()
                        ->sort()
                        ->values();

                    // withTrashed: pesanan yang sudah dibayar tetap diproses walau produknya diarsipkan.
                    $produkDatabase = Produk::withTrashed()->whereIn(
                        'id',
                        $produkIds
                    )
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get()
                        ->keyBy('id');

                    // Periksa seluruh stok sebelum mengurangi.
                    foreach ($detail as $item) {
                        $produk = $produkDatabase->get(
                            $item->produk_id
                        );

                        if (
                            ! $produk ||
                            $produk->stok < $item->jumlah
                        ) {
                            $order->status_pembayaran = $status;
                            $order->status_pesanan =
                                'perlu_penanganan';
                            $order->save();

                            return 'perlu_penanganan';
                        }
                    }

                    $waktu = now('Asia/Jakarta');

                    // Kurangi stok dan catat penjualan (snapshot harga saat pesanan dibuat).
                    // Satu baris penjualan per produk, semuanya memakai kode pesanan sebagai kode_transaksi.
                    foreach ($detail as $item) {
                        $produk = $produkDatabase->get(
                            $item->produk_id
                        );

                        $produk->decrement(
                            'stok',
                            $item->jumlah
                        );

                        Penjualan::create([
                            'kode_transaksi' => $order->kode_pesanan,
                            'produk_id' => $produk->id,
                            'user_id' => $order->user_id,
                            'jumlah' => $item->jumlah,
                            'total_harga' => $item->harga_satuan * $item->jumlah,
                            'keuntungan' => ($item->harga_satuan - $produk->harga_beli) * $item->jumlah,
                            'metode_pembayaran' => 'online',
                            'status_pembayaran' => 'lunas',
                            'tanggal_penjualan' => $waktu,
                        ]);
                    }

                    $order->status_pembayaran = $status;
                    $order->status_pesanan = 'dibayar';
                    $order->paid_at = $waktu;
                    $order->stok_dikurangi_at = $waktu;
                    $order->save();

                    return 'berhasil';
                }
            );

            if ($hasilProses === 'perlu_penanganan') {
                return response()->json([
                    'message' =>
                        'Pembayaran berhasil, tetapi pesanan memerlukan penanganan admin.',
                    'status_pembayaran' => $status,
                    'status_pesanan' => 'perlu_penanganan',
                ], 409);
            }

            return response()->json([
                'message' =>
                    $hasilProses === 'sudah_diproses'
                        ? 'Pembayaran sudah pernah diproses.'
                        : 'Pembayaran berhasil dan stok produk telah diperbarui.',
                'status_pembayaran' => $status,
                'status_pesanan' => 'dibayar',
            ]);

        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'message' =>
                    'Gagal memverifikasi pembayaran. Silakan coba kembali.',
            ], 500);
        }
    }
}
