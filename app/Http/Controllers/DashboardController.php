<?php

namespace App\Http\Controllers;

use App\Models\Penjualan;
use App\Models\Produk;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
    if ($request->user()->isPelanggan()) {

        // Mengambil kata pencarian.
        $search = trim($request->query('search', ''));

        // Mengambil filter stok.
        $filter = $request->query('filter', 'all');

        if (!in_array($filter, ['all', 'tersedia', 'hampir_habis', 'habis'], true)) {
            $filter = 'all';
        }

        $ambang = (int) config('toko.stok_menipis', 5);

        // Mengatur jumlah produk per halaman.
        $perPage = (int) $request->query('per_page', 9);

        $allowedPerPage = [6, 9, 12, 15];

        if (!in_array($perPage, $allowedPerPage, true)) {
            $perPage = 9;
        }

        // Mengambil data produk.
        $produkQuery = Produk::query()
            ->select([
                'id',
                'nama_produk',
                'harga_jual',
                'stok',
                'gambar',
            ]);

        // Pencarian berdasarkan nama produk.
        if ($search !== '') {
            $produkQuery->where(
                'nama_produk',
                'like',
                '%' . $search . '%'
            );
        }

        // Filter berdasarkan status stok.
        if ($filter === 'tersedia') {
            $produkQuery->where('stok', '>', $ambang);
        } elseif ($filter === 'hampir_habis') {
            $produkQuery->where('stok', '>', 0)
                ->where('stok', '<=', $ambang);
        } elseif ($filter === 'habis') {
            $produkQuery->where('stok', 0);
        }

        // Pagination.
        $produk = $produkQuery
            ->orderBy('nama_produk')
            ->paginate($perPage)
            ->withQueryString();

        // Mengirim seluruh variabel ke dashboard pelanggan.
        return view('auth.pelanggan.dashboard', [
            'produk' => $produk,
            'search' => $search,
            'filter' => $filter,
            'perPage' => $perPage,
        ]);
    }

        $request->validate([
            'tanggal' => ['nullable', 'date_format:Y-m-d'],
        ], [
            'tanggal.date_format' => 'Format tanggal tidak valid.',
        ]);

        $pemilik = $request->user()->isPemilik();
        $hariIni = now()->startOfDay();

        $tanggal = $request->filled('tanggal')
            ? Carbon::createFromFormat('Y-m-d', $request->query('tanggal'), config('app.timezone'))->startOfDay()
            : $hariIni->copy();

        $awal = $tanggal->copy()->startOfDay();
        $akhir = $tanggal->copy()->endOfDay();

        // Jumlah transaksi dihitung per kode_transaksi (satu pembelian, banyak barang = 1 transaksi).
        // Penjualan lama tanpa kode dihitung satu per baris.
        // Keuntungan hanya dihitung di DB dan dikirim ke view untuk pemilik.
        $kolom = 'COUNT(DISTINCT kode_transaksi) + COALESCE(SUM(CASE WHEN kode_transaksi IS NULL THEN 1 ELSE 0 END), 0) as transaksi, '
            .'COALESCE(SUM(total_harga), 0) as total';
        if ($pemilik) {
            $kolom .= ', COALESCE(SUM(keuntungan), 0) as untung';
        }

        // Hanya penjualan yang sudah lunas. Pesanan QR yang menunggu atau gagal tidak dihitung.
        $rekap = Penjualan::query()
            ->selectRaw($kolom)
            ->where('status_pembayaran', 'lunas')
            ->whereBetween('tanggal_penjualan', [$awal, $akhir])
            ->first();

        // Pesanan QR yang belum dibayar pada tanggal ini, untuk pemberitahuan.
        $menunggu = Penjualan::query()
            ->where('status_pembayaran', 'menunggu')
            ->whereBetween('tanggal_penjualan', [$awal, $akhir])
            ->distinct()
            ->count('kode_transaksi');

        $ambang = (int) config('toko.stok_menipis', 5);

        $menipis = Produk::query()
            ->select(['id', 'nama_produk', 'stok'])
            ->where('stok', '<=', $ambang)
            ->orderBy('stok')
            ->orderBy('nama_produk')
            ->get();

        return view('dashboard', [
            'tanggal' => $tanggal,
            'hariIni' => $hariIni,
            'kemarin' => $hariIni->copy()->subDay(),
            'ambang' => $ambang,
            'adalahHariIni' => $tanggal->isSameDay($hariIni),
            'transaksi' => (int) $rekap->transaksi,
            'total' => (int) $rekap->total,
            'untung' => $pemilik ? (int) $rekap->untung : null,
            'menunggu' => $menunggu,
            'pemilik' => $pemilik,
            'menipis' => $menipis,
        ]);
    }
}