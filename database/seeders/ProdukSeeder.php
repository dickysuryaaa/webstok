<?php

namespace Database\Seeders;

use App\Models\Produk;
use Illuminate\Database\Seeder;

class ProdukSeeder extends Seeder
{
    public function run(): void
    {
        // Data sementara. Nama, harga, dan stok bisa diganti
        // dengan data asli Kartika Sari Olshop nanti.
        $daftar = [
            ['Keripik Singkong Balado 250g', 25, 12000, 15000],
            ['Keripik Pisang Coklat 200g',   40, 13000, 16000],
            ['Kacang Bawang 200g',           12, 10000, 13000],
            ['Keripik Tempe 200g',            8, 11000, 14000],
            ['Emping Melinjo 250g',           5, 22000, 27000],
            ['Rice Cooker Mini 1 Liter',      3, 185000, 225000],
            ['Baskom Plastik Besar',          0, 15000, 20000],
            ['Ember Plastik 15 Liter',       30, 18000, 24000],
            ['Panci Stainless 22 cm',        18, 55000, 70000],
            ['Gelas Plastik Set isi 6',       1, 14000, 19000],
        ];

        foreach ($daftar as [$nama, $stok, $hargaBeli, $hargaJual]) {
            Produk::updateOrCreate(
                ['nama_produk' => $nama],
                [
                    'stok' => $stok,
                    'harga_beli' => $hargaBeli,
                    'harga_jual' => $hargaJual,
                ]
            );
        }
    }
}