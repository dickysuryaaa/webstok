<?php

namespace Tests\Feature;

use App\Models\Pesanan;
use App\Models\Produk;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CheckoutPelangganTest extends TestCase
{
    use RefreshDatabase;

    private function pelanggan(): User
    {
        return User::factory()->create(['role' => User::ROLE_PELANGGAN]);
    }

    public function test_dashboard_pelanggan_memuat_tombol_keranjang(): void
    {
        Produk::factory()->create(['stok' => 5]);

        $this->actingAs($this->pelanggan())->get('/dashboard')
            ->assertOk()
            ->assertSee('Tambah ke Keranjang')
            ->assertSee('keranjangPelanggan');
    }

    public function test_pelanggan_checkout_lalu_verifikasi_lunas_mengurangi_stok(): void
    {
        config(['midtrans_pembeli.server_key' => 'SB-Mid-server-test']);
        Http::fake([
            '*/v2/charge' => Http::response([
                'status_code' => '201',
                'transaction_id' => 'trx-1',
                'transaction_status' => 'pending',
                'actions' => [['name' => 'generate-qr-code', 'url' => 'https://qr.test/a.png']],
            ]),
            '*/status' => Http::response([
                'status_code' => '200',
                'transaction_status' => 'settlement',
                'gross_amount' => '30000.00',
            ]),
        ]);

        $produk = Produk::factory()->create(['stok' => 10, 'harga_jual' => 15000]);
        $user = $this->pelanggan();

        $res = $this->actingAs($user)->postJson('/pembeli/checkout', [
            'produk' => [['produk_id' => $produk->id, 'jumlah' => 2]],
        ])->assertCreated();

        $kode = $res->json('pesanan.kode_pesanan');
        $this->assertSame('https://qr.test/a.png', $res->json('pesanan.qr_url'));

        $this->actingAs($user)->postJson("/pembeli/pesanan/{$kode}/verifikasi")
            ->assertOk()
            ->assertJson(['status_pesanan' => 'dibayar']);

        $this->assertSame(8, $produk->fresh()->stok);
        $this->assertSame('dibayar', Pesanan::where('kode_pesanan', $kode)->first()->status_pesanan);
    }

    public function test_pelanggan_tidak_bisa_verifikasi_pesanan_orang_lain(): void
    {
        $produk = Produk::factory()->create(['stok' => 10, 'harga_jual' => 1000]);
        $lain = $this->pelanggan();
        $pesanan = Pesanan::create([
            'kode_pesanan' => 'PSN-TESTTESTTEST',
            'user_id' => $lain->id,
            'total_harga' => 1000,
            'status_pesanan' => 'menunggu_pembayaran',
            'status_pembayaran' => 'pending',
            'midtrans_order_id' => 'PSN-TESTTESTTEST',
        ]);

        $this->actingAs($this->pelanggan())
            ->postJson("/pembeli/pesanan/{$pesanan->kode_pesanan}/verifikasi")
            ->assertForbidden();
    }

    public function test_pekerja_tidak_bisa_checkout_pelanggan(): void
    {
        $this->actingAs(User::factory()->create(['role' => User::ROLE_PEKERJA]))
            ->postJson('/pembeli/checkout', ['produk' => []])
            ->assertForbidden();
    }
}
