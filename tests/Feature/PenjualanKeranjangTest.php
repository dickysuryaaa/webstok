<?php

namespace Tests\Feature;

use App\Models\Penjualan;
use App\Models\Produk;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PenjualanKeranjangTest extends TestCase
{
    use RefreshDatabase;

    public function test_pekerja_mencatat_keranjang_dan_stok_berkurang(): void
    {
        $pekerja = User::factory()->create();
        $a = Produk::factory()->create(['stok' => 10, 'harga_beli' => 1000, 'harga_jual' => 1500]);
        $b = Produk::factory()->create(['stok' => 5, 'harga_beli' => 2000, 'harga_jual' => 2500]);

        $this->actingAs($pekerja)->post(route('penjualan.keranjang'), [
            'items' => [
                ['produk_id' => $a->id, 'jumlah' => 3],
                ['produk_id' => $b->id, 'jumlah' => 2],
            ],
        ])
            ->assertRedirect(route('penjualan.index'))
            ->assertSessionHas('status', fn ($m) => str_contains($m, '2 barang')
                && str_contains($m, 'Rp 9.500')
                && str_contains($m, 'TRX-')
                && ! str_contains(strtolower($m), 'untung'));

        $this->assertSame(7, $a->fresh()->stok);
        $this->assertSame(3, $b->fresh()->stok);
        $this->assertSame(2, Penjualan::count());
        $this->assertCount(1, Penjualan::pluck('kode_transaksi')->unique());
    }

    public function test_tamu_tidak_bisa_memakai_keranjang(): void
    {
        $a = Produk::factory()->create(['stok' => 10]);

        $this->post(route('penjualan.keranjang'), [
            'items' => [['produk_id' => $a->id, 'jumlah' => 1]],
        ])->assertRedirect(route('login'));

        $this->assertSame(10, $a->fresh()->stok);
    }

    public function test_keranjang_kosong_ditolak(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('penjualan.keranjang'), ['items' => []])
            ->assertSessionHasErrors('items');

        $this->assertSame(0, Penjualan::count());
    }

    public function test_jumlah_nol_di_keranjang_ditolak(): void
    {
        $a = Produk::factory()->create(['stok' => 10]);

        $this->actingAs(User::factory()->create())
            ->post(route('penjualan.keranjang'), [
                'items' => [['produk_id' => $a->id, 'jumlah' => 0]],
            ])
            ->assertSessionHasErrors('items.0.jumlah');

        $this->assertSame(10, $a->fresh()->stok);
        $this->assertSame(0, Penjualan::count());
    }

    public function test_satu_barang_kurang_stok_membatalkan_semua_dan_menampilkan_pesan(): void
    {
        $a = Produk::factory()->create(['stok' => 5]);
        $b = Produk::factory()->create(['nama_produk' => 'Barang Terbatas', 'stok' => 1]);

        $this->actingAs(User::factory()->create())
            ->post(route('penjualan.keranjang'), [
                'items' => [
                    ['produk_id' => $a->id, 'jumlah' => 2],
                    ['produk_id' => $b->id, 'jumlah' => 9],
                ],
            ])
            ->assertSessionHasErrors('keranjang');

        $this->assertSame(5, $a->fresh()->stok);
        $this->assertSame(1, $b->fresh()->stok);
        $this->assertSame(0, Penjualan::count());
    }
}