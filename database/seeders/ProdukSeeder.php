<?php

namespace Database\Seeders;

use App\Models\Produk;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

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
            ['Keripik Pisang Coklat 250g',             0, 0, 0],
            ['Keripik Ubi 250g',              0, 18000, 25000],
        ];

        foreach ($daftar as [$nama, $stok, $hargaBeli, $hargaJual]) {
            $data = [
                'stok' => $stok,
                'harga_beli' => $hargaBeli,
                'harga_jual' => $hargaJual,
            ];

            // Kalau ada fotonya di database/seeders/gambar, salin dan isi kolom gambar.
            // Kalau tidak ada, kolom gambar tidak disentuh (gambar yang sudah ada tidak terhapus).
            $gambar = $this->salinGambar($nama);
            if ($gambar !== null) {
                $data['gambar'] = $gambar;
            }

            // withTrashed: nama produk bersifat unik, termasuk yang sudah diarsipkan.
            Produk::withTrashed()->updateOrCreate(['nama_produk' => $nama], $data);
        }
    }

    /**
     * Cari foto di database/seeders/gambar dengan nama file = nama produk
     * (huruf kecil, spasi jadi "-"), lalu salin ke disk "public" folder "produk".
     * Mengembalikan alamat file untuk kolom gambar, atau null kalau fotonya tidak ada.
     */
    private function salinGambar(string $namaProduk): ?string
    {
        $slug = Str::slug($namaProduk);

        foreach (['jpg', 'jpeg', 'png', 'webp'] as $ekstensi) {
            $sumber = database_path("seeders/gambar/{$slug}.{$ekstensi}");

            if (is_file($sumber)) {
                $tujuan = "produk/{$slug}.{$ekstensi}";
                Storage::disk('public')->put($tujuan, file_get_contents($sumber));

                return $tujuan;
            }
        }

        return null;
    }
}