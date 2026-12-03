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
        Pesanan::batalkanKedaluwarsaMilik($request->user()->id);

        $pesanan = Pesanan::with('detailPesanan')
            ->where('user_id', $request->user()->id)
            ->latest()
            ->latest('id')
            ->paginate(10);

        return view('pembeli.pesanan', ['pesanan' => $pesanan]);
    }
}
