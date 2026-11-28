<?php

namespace Tests\Feature;

use App\Http\Controllers\PenjualanController;
use App\Models\Penjualan;
use App\Models\Produk;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PenjualanQrAlurTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'midtrans.server_key' => 'SB-Mid-server-contoh',
            'midtrans.is_production' => false,
        ]);
    }

    /** Balasan palsu Midtrans: QR berhasil dibuat, dan status sesuai parameter. */
    private function fakeMidtrans(string $statusTransaksi = 'pending', string $jumlah = '3000.00', int $httpStatus = 200, ?array $isiStatus = null): void
    {
        Http::fake([
            'api.sandbox.midtrans.com/v2/charge' => Http::response([
                'status_code' => '201',
                'transaction_id' => 'abc-123',
                'transaction_status' => 'pending',
                'actions' => [
                    ['name' => 'generate-qr-code', 'method' => 'GET', 'url' => 'https://contoh.test/qr.png'],
                ],
            ], 201),
            'api.sandbox.midtrans.com/v2/*/status' => Http::response($isiStatus ?? [
                'status_code' => '200',
                'transaction_status' => $statusTransaksi,
                'gross_amount' => $jumlah,
            ], $httpStatus),
        ]);
    }

    /** Buat pesanan QR berisi 2 unit (total Rp 3.000). Mengembalikan [produk, pengguna, kode]. */
    private function buatPesanan(): array
    {
        $produk = Produk::factory()->create(['stok' => 10, 'harga_beli' => 1000, 'harga_jual' => 1500]);
        $pekerja = User::factory()->create();

        $this->actingAs($pekerja)->post(route('penjualan.qr.buat'), [
            'items' => [['produk_id' => $produk->id, 'jumlah' => 2]],
        ]);

        return [$produk, $pekerja, Penjualan::first()->kode_transaksi];
    }

    public function test_pekerja_membuat_pesanan_qr_menunggu_dan_diarahkan_ke_halaman_qr(): void
    {
        $this->fakeMidtrans();
        $produk = Produk::factory()->create(['stok' => 10, 'harga_beli' => 1000, 'harga_jual' => 1500]);

        $respons = $this->actingAs(User::factory()->create())->post(route('penjualan.qr.buat'), [
            'items' => [['produk_id' => $produk->id, 'jumlah' => 2]],
        ]);

        $baris = Penjualan::first();
        $kode = $baris->kode_transaksi;

        $respons->assertRedirect(route('penjualan.qr', $kode));
        $this->assertSame('online', $baris->metode_pembayaran);
        $this->assertSame('menunggu', $baris->status_pembayaran);
        $this->assertSame(10, $produk->fresh()->stok);
        $this->assertSame('https://contoh.test/qr.png', Cache::get(PenjualanController::kunciQr($kode)));

        Http::assertSent(fn (Request $r) => $r->url() === 'https://api.sandbox.midtrans.com/v2/charge'
            && $r['transaction_details']['order_id'] === $kode
            && $r['transaction_details']['gross_amount'] === 3000);
    }

    public function test_gagal_membuat_qr_menutup_pesanan_dan_kembali_dengan_pesan(): void
    {
        Http::fake([
            'api.sandbox.midtrans.com/v2/charge' => Http::response([
                'status_code' => '401',
                'status_message' => 'Access denied',
            ], 401),
        ]);
        $produk = Produk::factory()->create(['stok' => 10]);

        $this->actingAs(User::factory()->create())->post(route('penjualan.qr.buat'), [
            'items' => [['produk_id' => $produk->id, 'jumlah' => 2]],
        ])->assertSessionHasErrors('keranjang');

        $this->assertSame(10, $produk->fresh()->stok);
        $this->assertSame(0, Penjualan::where('status_pembayaran', 'menunggu')->count());
        $this->assertSame(1, Penjualan::where('status_pembayaran', 'gagal')->count());
    }

    public function test_stok_kurang_ditolak_tanpa_menghubungi_midtrans(): void
    {
        Http::fake();
        $produk = Produk::factory()->create(['stok' => 1]);

        $this->actingAs(User::factory()->create())->post(route('penjualan.qr.buat'), [
            'items' => [['produk_id' => $produk->id, 'jumlah' => 5]],
        ])->assertSessionHasErrors('keranjang');

        Http::assertNothingSent();
        $this->assertSame(0, Penjualan::count());
    }

    public function test_tamu_tidak_bisa_membuat_qr(): void
    {
        $produk = Produk::factory()->create(['stok' => 10]);

        $this->post(route('penjualan.qr.buat'), [
            'items' => [['produk_id' => $produk->id, 'jumlah' => 1]],
        ])->assertRedirect(route('login'));

        $this->assertSame(0, Penjualan::count());
    }

    public function test_status_settlement_membuat_lunas_dan_mengurangi_stok(): void
    {
        $this->fakeMidtrans('settlement', '3000.00');
        [$produk, $pekerja, $kode] = $this->buatPesanan();

        $this->actingAs($pekerja)->get(route('penjualan.qr.status', $kode))
            ->assertOk()
            ->assertJson(['status' => 'lunas']);

        $this->assertSame(8, $produk->fresh()->stok);
        $this->assertSame('lunas', Penjualan::first()->status_pembayaran);
    }

    public function test_status_pending_tetap_menunggu(): void
    {
        $this->fakeMidtrans('pending');
        [$produk, $pekerja, $kode] = $this->buatPesanan();

        $this->actingAs($pekerja)->get(route('penjualan.qr.status', $kode))
            ->assertOk()
            ->assertJson(['status' => 'menunggu']);

        $this->assertSame(10, $produk->fresh()->stok);
    }

    public function test_midtrans_error_mengembalikan_galat_dan_pesanan_tetap_menunggu(): void
    {
        $this->fakeMidtrans(isiStatus: ['status_code' => '500', 'status_message' => 'Internal error'], httpStatus: 500);
        [$produk, $pekerja, $kode] = $this->buatPesanan();

        $this->actingAs($pekerja)->get(route('penjualan.qr.status', $kode))
            ->assertOk()
            ->assertJson(['status' => 'galat']);

        $this->assertSame(10, $produk->fresh()->stok);
        $this->assertSame('menunggu', Penjualan::first()->status_pembayaran);
    }

    public function test_pesanan_tunai_tidak_bisa_dibuka_lewat_alamat_qr(): void
    {
        $produk = Produk::factory()->create(['stok' => 10]);
        $pekerja = User::factory()->create();

        $this->actingAs($pekerja)->post(route('penjualan.keranjang'), [
            'items' => [['produk_id' => $produk->id, 'jumlah' => 1]],
        ]);

        $kode = Penjualan::first()->kode_transaksi;

        $this->actingAs($pekerja)->get(route('penjualan.qr.status', $kode))->assertNotFound();
    }

    public function test_kode_yang_tidak_ada_menghasilkan_404(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('penjualan.qr.status', 'TRX-20260101-ABCDEF'))
            ->assertNotFound();
    }
}