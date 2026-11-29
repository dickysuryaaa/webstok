<?php

namespace Tests\Feature;

use App\Models\Pesanan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PesananOnlineTest extends TestCase
{
    use RefreshDatabase;

    private function buatPesanan(User $user, string $kode, string $status): Pesanan
    {
        $pesanan = Pesanan::create([
            'kode_pesanan' => $kode,
            'user_id' => $user->id,
            'total_harga' => 5000,
            'status_pesanan' => $status,
            'status_pembayaran' => 'pending',
            'midtrans_order_id' => $kode,
        ]);
        $pesanan->detailPesanan()->create([
            'produk_id' => \App\Models\Produk::factory()->create()->id,
            'nama_produk' => 'Keripik Contoh',
            'harga_satuan' => 5000,
            'jumlah' => 1,
            'subtotal' => 5000,
        ]);

        return $pesanan;
    }

    public function test_pekerja_melihat_pesanan_online_dan_peringatan_perlu_penanganan(): void
    {
        $pelanggan = User::factory()->create(['role' => User::ROLE_PELANGGAN, 'name' => 'Budi Pelanggan']);
        $this->buatPesanan($pelanggan, 'PSN-AAAAAAAAAAAA', 'perlu_penanganan');

        $this->actingAs(User::factory()->create(['role' => User::ROLE_PEKERJA]))
            ->get('/pesanan-online')
            ->assertOk()
            ->assertSee('PSN-AAAAAAAAAAAA')
            ->assertSee('Budi Pelanggan')
            ->assertSee('Keripik Contoh')
            ->assertSee('perlu penanganan');
    }

    public function test_filter_status_pesanan_online(): void
    {
        $pelanggan = User::factory()->create(['role' => User::ROLE_PELANGGAN]);
        $this->buatPesanan($pelanggan, 'PSN-DIBAYAR00001', 'dibayar');
        $this->buatPesanan($pelanggan, 'PSN-BATAL0000001', 'dibatalkan');

        $this->actingAs(User::factory()->create(['role' => User::ROLE_PEMILIK]))
            ->get('/pesanan-online?status=dibayar')
            ->assertOk()
            ->assertSee('PSN-DIBAYAR00001')
            ->assertDontSee('PSN-BATAL0000001');
    }

    public function test_pelanggan_tidak_bisa_membuka_pesanan_online_toko(): void
    {
        $this->actingAs(User::factory()->create(['role' => User::ROLE_PELANGGAN]))
            ->get('/pesanan-online')
            ->assertForbidden();
    }

    public function test_pelanggan_hanya_melihat_riwayat_pesanannya_sendiri(): void
    {
        $saya = User::factory()->create(['role' => User::ROLE_PELANGGAN]);
        $lain = User::factory()->create(['role' => User::ROLE_PELANGGAN]);
        $this->buatPesanan($saya, 'PSN-PUNYASAYA001', 'dibayar');
        $this->buatPesanan($lain, 'PSN-PUNYALAIN001', 'dibayar');

        $this->actingAs($saya)->get('/pembeli/pesanan')
            ->assertOk()
            ->assertSee('PSN-PUNYASAYA001')
            ->assertDontSee('PSN-PUNYALAIN001');
    }

    public function test_produk_yang_hanya_punya_pesanan_online_diarsipkan_dan_hilang_dari_katalog(): void
    {
        $pelanggan = User::factory()->create(['role' => User::ROLE_PELANGGAN]);
        $pesanan = $this->buatPesanan($pelanggan, 'PSN-HAPUSPRODUK1', 'dibayar');
        $produk = \App\Models\Produk::findOrFail($pesanan->detailPesanan()->first()->produk_id);

        $this->actingAs(User::factory()->create(['role' => User::ROLE_PEMILIK]))
            ->delete(route('produk.destroy', $produk))
            ->assertRedirect(route('produk.index'))
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'diarsipkan'));

        $this->assertSoftDeleted('produk', ['id' => $produk->id]);

        // Hilang dari katalog pelanggan, tetapi riwayat pesanan tetap menampilkan barangnya.
        $this->flushSession();
        $pelangganLogin = $this->actingAs($pelanggan);
        $pelangganLogin->get('/dashboard')->assertDontSee($produk->nama_produk);
        $pelangganLogin->get('/pembeli/pesanan')->assertSee('Keripik Contoh');
    }

    public function test_pekerja_tidak_bisa_membuka_riwayat_pelanggan(): void
    {
        $this->actingAs(User::factory()->create(['role' => User::ROLE_PEKERJA]))
            ->get('/pembeli/pesanan')
            ->assertForbidden();
    }
}
