<?php

namespace App\Http\Controllers;

use App\Models\Pesanan;
use Illuminate\Http\Request;

class PesananOnlineController extends Controller
{
    public const STATUS = [
        'menunggu_pembayaran' => 'Menunggu pembayaran',
        'dibayar' => 'Dibayar',
        'dibatalkan' => 'Dibatalkan',
        'perlu_penanganan' => 'Perlu penanganan',
    ];

    /**
     * Daftar pesanan online dari pelanggan, untuk pemilik dan pekerja.
     */
    public function index(Request $request)
    {
        $status = $request->query('status');

        $pesanan = Pesanan::with(['user:id,name', 'detailPesanan'])
            ->when(array_key_exists((string) $status, self::STATUS), fn ($q) => $q->where('status_pesanan', $status))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('pesanan.index', [
            'pesanan' => $pesanan,
            'status' => $status,
            'daftarStatus' => self::STATUS,
            'perluPenanganan' => Pesanan::where('status_pesanan', 'perlu_penanganan')->count(),
        ]);
    }
}
