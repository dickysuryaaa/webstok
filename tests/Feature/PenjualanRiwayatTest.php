<?php

namespace Tests\Feature;

use App\Models\Penjualan;
use App\Models\Produk;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PenjualanRiwayatTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Dua barang dalam satu pembelian.
     * Total bayar: 4.500 + 5.200 = 9.700
     * Keuntungan : (1.500-1.000)*3 + (2.600-2.000)*2 = 1.500 + 1.200 = 2.700
     * Angka 2.700 sengaja tidak sama dengan harga mana pun di halaman.
     */
    private function jualDuaBarang(User $user): void
    {
        $a = Produk::factory()->create(['nama_produk' => 'Barang A', 'stok' => 10, 'harga_beli' => 1000, 'harga_jual' => 1500]);
        $b = Produk::factory()->create(['nama_produk' => 'Barang B', 'stok' => 5, 'harga_beli' => 2000, 'harga_jual' => 2600]);

        $this->actingAs($user)->post(route('penjualan.keranjang'), [
            'items' => [
                ['produk_id' => $a->id, 'jumlah' => 3],
                ['produk_id' => $b->id, 'jumlah' => 2],
            ],
        ])->assertRedirect(route('penjualan.index'));
    }

    public function test_dua_barang_satu_pembelian_tampil_sebagai_satu_transaksi(): void
    {
        $pekerja = User::factory()->create();
        $this->jualDuaBarang($pekerja);
        $kode = Penjualan::firstOrFail()->kode_transaksi;

        $html = $this->actingAs($pekerja)->get(route('penjualan.index'))
            ->assertOk()
            ->assertSee('Penjualan hari ini (1 transaksi)')
            ->assertSee('Barang A')
            ->assertSee('Barang B')
            ->assertSee('Rp 9.700')
            ->getContent();

        // Kode juga muncul di pesan sukses, jadi yang dihitung hanya yang ada di kartu.
        $this->assertSame(1, substr_count($html, 'break-all">'.$kode));
    }

    public function test_pekerja_tidak_melihat_keuntungan_di_riwayat_transaksi(): void
    {
        $pekerja = User::factory()->create();
        $this->jualDuaBarang($pekerja);

        $this->actingAs($pekerja)->get(route('penjualan.index'))
            ->assertOk()
            ->assertDontSee('Keuntungan')
            ->assertDontSee('Rp 2.700');
    }

    public function test_pemilik_melihat_keuntungan_per_transaksi(): void
    {
        $pemilik = User::factory()->pemilik()->create();
        $this->jualDuaBarang($pemilik);

        $this->actingAs($pemilik)->get(route('penjualan.index'))
            ->assertOk()
            ->assertSee('Keuntungan')
            ->assertSee('Rp 2.700');
    }

    public function test_dua_pembelian_tampil_sebagai_dua_transaksi(): void
    {
        $pekerja = User::factory()->create();
        $a = Produk::factory()->create(['stok' => 10]);

        $this->actingAs($pekerja)->post(route('penjualan.keranjang'), ['items' => [['produk_id' => $a->id, 'jumlah' => 1]]]);
        $this->actingAs($pekerja)->post(route('penjualan.keranjang'), ['items' => [['produk_id' => $a->id, 'jumlah' => 2]]]);

        $this->actingAs($pekerja)->get(route('penjualan.index'))
            ->assertOk()
            ->assertSee('Penjualan hari ini (2 transaksi)');
    }

    public function test_penjualan_lama_tanpa_kode_tetap_tampil(): void
    {
        $pekerja = User::factory()->create();
        $produk = Produk::factory()->create(['nama_produk' => 'Barang Lama', 'harga_jual' => 7000]);

        Penjualan::factory()->create([
            'produk_id' => $produk->id, 'user_id' => $pekerja->id, 'jumlah' => 1,
            'total_harga' => 7000, 'keuntungan' => 1000, 'tanggal_penjualan' => now(),
        ]);

        $this->actingAs($pekerja)->get(route('penjualan.index'))
            ->assertOk()
            ->assertSee('Penjualan hari ini (1 transaksi)')
            ->assertSee('Barang Lama');
    }
}