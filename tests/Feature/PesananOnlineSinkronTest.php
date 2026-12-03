<?php

namespace Tests\Feature;

use App\Models\Penjualan;
use App\Models\Produk;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PesananOnlineSinkronTest extends TestCase
{
    use RefreshDatabase;

    private function bayar(User $pelanggan, Produk $produk, int $jumlah): string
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
                'gross_amount' => number_format($produk->harga_jual * $jumlah, 2, '.', ''),
            ]),
        ]);

        $kode = $this->actingAs($pelanggan)->postJson('/pembeli/checkout', [
            'produk' => [['produk_id' => $produk->id, 'jumlah' => $jumlah]],
        ])->assertCreated()->json('pesanan.kode_pesanan');

        $this->actingAs($pelanggan)->postJson("/pembeli/pesanan/{$kode}/verifikasi")->assertOk();

        return $kode;
    }

    public function test_pesanan_online_lunas_tercatat_sebagai_penjualan_dan_tampil_di_dasbor(): void
    {
        $produk = Produk::factory()->create(['stok' => 10, 'harga_beli' => 10000, 'harga_jual' => 15000]);
        $pelanggan = User::factory()->create(['role' => User::ROLE_PELANGGAN]);

        $kode = $this->bayar($pelanggan, $produk, 3);

        $baris = Penjualan::where('kode_transaksi', $kode)->get();
        $this->assertCount(1, $baris);
        $this->assertSame(45000, $baris[0]->total_harga);
        $this->assertSame(15000, $baris[0]->keuntungan);
        $this->assertSame('online', $baris[0]->metode_pembayaran);
        $this->assertSame('lunas', $baris[0]->status_pembayaran);
        $this->assertTrue($baris[0]->tanggal_penjualan->isToday());
        $this->assertSame(7, $produk->fresh()->stok);

        // Verifikasi ulang tidak menggandakan penjualan maupun mengurangi stok lagi.
        $this->actingAs($pelanggan)->postJson("/pembeli/pesanan/{$kode}/verifikasi")->assertOk();
        $this->assertSame(1, Penjualan::where('kode_transaksi', $kode)->count());
        $this->assertSame(7, $produk->fresh()->stok);

        $pemilik = User::factory()->create(['role' => User::ROLE_PEMILIK]);
        $this->actingAs($pemilik)->get('/dashboard')->assertOk()->assertSee('45.000')->assertSee('15.000');
        $this->actingAs($pemilik)->get('/penjualan')->assertOk()->assertSee($kode);

        $pekerja = User::factory()->create(['role' => User::ROLE_PEKERJA]);
        $this->actingAs($pekerja)->get('/dashboard')->assertOk()->assertSee('45.000')->assertDontSee('Total keuntungan');
        $this->actingAs($pekerja)->get('/penjualan')->assertOk()->assertDontSee('"harga_beli"', false);
    }
}
