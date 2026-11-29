<?php

namespace App\Http\Controllers\Pembeli;

use App\Http\Controllers\Controller;
use App\Models\Pesanan;
use Illuminate\Http\Request;

class RiwayatPesananController extends Controller
{
    /**
     * Riwayat pesanan milik pelanggan yang sedang login.
     */
    public function index(Request $request)
    {
        $pesanan = Pesanan::with('detailPesanan')
            ->where('user_id', $request->user()->id)
            ->latest()
            ->paginate(10);

        return view('pembeli.pesanan', ['pesanan' => $pesanan]);
    }
}
