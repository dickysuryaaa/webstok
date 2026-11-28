<?php

namespace App\Services;

use App\Models\Penjualan;
use App\Models\Produk;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PenjualanService
{
    /**
     * Catat satu penjualan dan kurangi stok dalam satu transaksi DB.
     * Baris produk dikunci (lockForUpdate) agar stok tidak balapan.
     *
     * @throws ValidationException bila produk tidak ada, stok habis, atau jumlah melebihi stok.
     */
    public function catat(User $user, int $produkId, int $jumlah): Penjualan
    {
        return DB::transaction(function () use ($user, $produkId, $jumlah) {
            $produk = Produk::query()->whereKey($produkId)->lockForUpdate()->first();

            if (! $produk) {
                throw ValidationException::withMessages(['produk_id' => 'Produk tidak ditemukan.']);
            }

            if ($produk->stok === 0) {
                throw ValidationException::withMessages([
                    'jumlah' => 'Stok "'.$produk->nama_produk.'" sedang habis. Penjualan tidak dapat dicatat.',
                ]);
            }

            if ($jumlah > $produk->stok) {
                throw ValidationException::withMessages([
                    'jumlah' => 'Jumlah melebihi stok. Stok "'.$produk->nama_produk.'" tersisa '.$produk->stok.' unit.',
                ]);
            }

            $penjualan = Penjualan::create([
                'produk_id' => $produk->id,
                'user_id' => $user->id,
                'jumlah' => $jumlah,
                'total_harga' => $produk->harga_jual * $jumlah,
                'keuntungan' => ($produk->harga_jual - $produk->harga_beli) * $jumlah,
                'tanggal_penjualan' => now(),
            ]);

            $produk->decrement('stok', $jumlah);

            return $penjualan;
        });
    }

    /**
     * Catat beberapa barang sekaligus (keranjang) sebagai SATU pembelian tunai.
     * Semua barang memakai kode_transaksi yang sama. Kalau ada satu saja yang
     * stoknya kurang, seluruh pembelian dibatalkan dan tidak ada yang tersimpan.
     *
     * @param  array<int, array{produk_id: int|string, jumlah: int|string}>  $items
     * @return Collection<int, Penjualan>
     *
     * @throws ValidationException bila keranjang kosong, produk tidak ada, atau stok tidak cukup.
     */
    public function catatBanyak(User $user, array $items): Collection
    {
        // Gabungkan produk yang sama: [produk_id => total jumlah].
        $gabung = [];
        foreach ($items as $item) {
            $id = (int) ($item['produk_id'] ?? 0);
            $jumlah = (int) ($item['jumlah'] ?? 0);

            if ($id < 1 || $jumlah < 1) {
                throw ValidationException::withMessages([
                    'keranjang' => 'Setiap barang harus memiliki produk dan jumlah minimal 1.',
                ]);
            }

            $gabung[$id] = ($gabung[$id] ?? 0) + $jumlah;
        }

        if ($gabung === []) {
            throw ValidationException::withMessages(['keranjang' => 'Keranjang masih kosong.']);
        }

        ksort($gabung);

        return DB::transaction(function () use ($user, $gabung) {
            // Kunci semua baris produk sekaligus, urut id supaya tidak saling menunggu.
            $produk = Produk::query()
                ->whereIn('id', array_keys($gabung))
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            // Periksa SEMUA barang dulu sebelum menyimpan apa pun.
            $pesan = [];
            foreach ($gabung as $id => $jumlah) {
                $p = $produk->get($id);

                if (! $p) {
                    $pesan[] = 'Ada produk di keranjang yang tidak ditemukan.';
                } elseif ($p->stok === 0) {
                    $pesan[] = 'Stok "'.$p->nama_produk.'" sedang habis.';
                } elseif ($jumlah > $p->stok) {
                    $pesan[] = 'Jumlah "'.$p->nama_produk.'" melebihi stok. Stok tersisa '.$p->stok.' unit.';
                }
            }

            if ($pesan !== []) {
                throw ValidationException::withMessages(['keranjang' => $pesan]);
            }

            $kode = 'TRX-'.now()->format('Ymd').'-'.Str::upper(Str::random(6));
            $waktu = now();
            $hasil = collect();

            foreach ($gabung as $id => $jumlah) {
                $p = $produk->get($id);

                $hasil->push(Penjualan::create([
                    'kode_transaksi' => $kode,
                    'produk_id' => $p->id,
                    'user_id' => $user->id,
                    'jumlah' => $jumlah,
                    'total_harga' => $p->harga_jual * $jumlah,
                    'keuntungan' => ($p->harga_jual - $p->harga_beli) * $jumlah,
                    'metode_pembayaran' => 'tunai',
                    'status_pembayaran' => 'lunas',
                    'tanggal_penjualan' => $waktu,
                ]));

                $p->decrement('stok', $jumlah);
            }

            return $hasil;
        });
    }
}