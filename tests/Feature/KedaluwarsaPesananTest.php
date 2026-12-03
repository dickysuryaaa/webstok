<?php

namespace Tests\Feature;

use App\Models\Penjualan;
use App\Models\Pesanan;
use App\Models\Produk;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KedaluwarsaPesananTest extends TestCase
{
    use RefreshDatabase;

    private function pesanan(User $user, string $kode, $dibuat): Pesanan
    {
        $p = Pesanan::create([
            'kode_pesanan' => $kode,
            'user_id' => $user->id,
            'total_harga' => 5000,
            'status_pesanan' => 'menunggu_pembayaran',
            'status_pembayaran' => 'pending',
            'midtrans_order_id' => $kode,
        ]);
        $p->forceFill(['created_at' => $dibuat])->save();

        return $p;
    }

    public function test_pesanan_lewat_24_jam_dibatalkan_saat_buka_riwayat_tanpa_stok_dan_penjualan(): void
    {
        $user = User::factory()->pelanggan()->create();
        $lain = User::factory()->pelanggan()->create();
        $produk = Produk::factory()->create(['stok' => 10]);

        $lama = $this->pesanan($user, 'PSN-LAMA', now()->subHours(25));
        $baru = $this->pesanan($user, 'PSN-BARU', now()->subHours(23));
        $milikLain = $this->pesanan($lain, 'PSN-LAIN', now()->subHours(30));

        $this->actingAs($user)->get('/pembeli/pesanan')
            ->assertOk()
            ->assertSee('Riwayat Pemesanan');

        $this->assertSame('dibatalkan', $lama->fresh()->status_pesanan);
        $this->assertSame('menunggu_pembayaran', $baru->fresh()->status_pesanan);
        $this->assertSame('menunggu_pembayaran', $milikLain->fresh()->status_pesanan);
        $this->assertSame(10, $produk->fresh()->stok);
        $this->assertSame(0, Penjualan::count());
    }
}
