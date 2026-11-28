<?php

namespace Tests\Feature;

use App\Models\Penjualan;
use App\Models\Produk;
use App\Models\User;
use App\Services\MidtransService;
use App\Services\PenjualanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

class PenjualanQrTest extends TestCase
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

    private function service(): PenjualanService
    {
        return app(PenjualanService::class);
    }

    private function produk(string $nama, int $stok, int $beli = 5000, int $jual = 7000): Produk
    {
        return Produk::create([
            'nama_produk' => $nama,
            'stok' => $stok,
            'harga_beli' => $beli,
            'harga_jual' => $jual,
        ]);
    }

    /** Buat satu pesanan menunggu berisi 2 unit produk, lalu kembalikan kodenya. */
    private function pesanan(Produk $produk, int $jumlah = 2): string
    {
        return $this->service()
            ->buatPesananMenunggu(User::factory()->create(), [
                ['produk_id' => $produk->id, 'jumlah' => $jumlah],
            ])
            ->first()
            ->kode_transaksi;
    }

    private function fakeStatus(string $status, string $jumlah): void
    {
        Http::fake([
            'api.sandbox.midtrans.com/v2/*/status' => Http::response([
                'status_code' => '200',
                'transaction_status' => $status,
                'gross_amount' => $jumlah,
            ], 200),
        ]);
    }

    public function test_pesanan_qr_disimpan_menunggu_tanpa_mengurangi_stok(): void
    {
        $a = $this->produk('Barang A', 10, 5000, 7000);
        $b = $this->produk('Barang B', 5, 2000, 2500);

        $hasil = $this->service()->buatPesananMenunggu(User::factory()->create(), [
            ['produk_id' => $a->id, 'jumlah' => 2],
            ['produk_id' => $b->id, 'jumlah' => 1],
        ]);

        $this->assertCount(2, $hasil);
        $this->assertCount(1, $hasil->pluck('kode_transaksi')->unique());

        foreach ($hasil as $baris) {
            $this->assertSame('online', $baris->metode_pembayaran);
            $this->assertSame('menunggu', $baris->status_pembayaran);
        }

        $this->assertSame(14000, $hasil->firstWhere('produk_id', $a->id)->total_harga);
        $this->assertSame(10, $a->fresh()->stok);
        $this->assertSame(5, $b->fresh()->stok);
    }

    public function test_pesanan_qr_ditolak_kalau_stok_kurang(): void
    {
        $a = $this->produk('Barang A', 1);

        try {
            $this->service()->buatPesananMenunggu(User::factory()->create(), [
                ['produk_id' => $a->id, 'jumlah' => 2],
            ]);
            $this->fail('Pesanan seharusnya ditolak karena stok kurang.');
        } catch (ValidationException) {
            // diharapkan
        }

        $this->assertSame(0, Penjualan::count());
        $this->assertSame(1, $a->fresh()->stok);
    }

    public function test_pesanan_qr_dengan_keranjang_kosong_ditolak(): void
    {
        $this->expectException(ValidationException::class);

        $this->service()->buatPesananMenunggu(User::factory()->create(), []);
    }

    public function test_pembayaran_lunas_mengurangi_stok_dan_menandai_lunas(): void
    {
        $a = $this->produk('Barang A', 10);
        $kode = $this->pesanan($a, 2);

        $hasil = $this->service()->selesaikanPembayaran($kode);

        $this->assertSame('lunas', $hasil);
        $this->assertSame(8, $a->fresh()->stok);
        $this->assertSame(1, Penjualan::where('status_pembayaran', 'lunas')->count());
        $this->assertSame(0, Penjualan::where('status_pembayaran', 'menunggu')->count());
    }

    public function test_menyelesaikan_dua_kali_tidak_mengurangi_stok_dua_kali(): void
    {
        $a = $this->produk('Barang A', 10);
        $kode = $this->pesanan($a, 2);

        $this->service()->selesaikanPembayaran($kode);
        $kedua = $this->service()->selesaikanPembayaran($kode);

        $this->assertSame('lunas', $kedua);
        $this->assertSame(8, $a->fresh()->stok);
    }

    public function test_stok_habis_saat_bayar_menandai_gagal_dan_tidak_mengurangi_stok(): void
    {
        $a = $this->produk('Barang A', 3);
        $b = $this->produk('Barang B', 2);

        $kode = $this->service()->buatPesananMenunggu(User::factory()->create(), [
            ['produk_id' => $a->id, 'jumlah' => 2],
            ['produk_id' => $b->id, 'jumlah' => 2],
        ])->first()->kode_transaksi;

        // Pembeli lain mengambil stok Barang A lebih dulu.
        $a->update(['stok' => 1]);

        $hasil = $this->service()->selesaikanPembayaran($kode);

        $this->assertSame('stok_habis', $hasil);
        $this->assertSame(1, $a->fresh()->stok);
        $this->assertSame(2, $b->fresh()->stok); // tidak ada yang dikurangi sebagian
        $this->assertSame(2, Penjualan::where('status_pembayaran', 'gagal')->count());
    }

    public function test_tandai_gagal_hanya_untuk_yang_masih_menunggu(): void
    {
        $a = $this->produk('Barang A', 10);
        $b = $this->produk('Barang B', 10);

        $kodeLunas = $this->pesanan($a, 2);
        $kodeMenunggu = $this->pesanan($b, 2);

        $this->service()->selesaikanPembayaran($kodeLunas);

        $this->service()->tandaiGagal($kodeLunas);
        $this->service()->tandaiGagal($kodeMenunggu);

        $this->assertSame('lunas', Penjualan::where('kode_transaksi', $kodeLunas)->first()->status_pembayaran);
        $this->assertSame('gagal', Penjualan::where('kode_transaksi', $kodeMenunggu)->first()->status_pembayaran);
        $this->assertSame(10, $b->fresh()->stok);
    }

    public function test_periksa_pembayaran_settlement_menjadi_lunas(): void
    {
        $a = $this->produk('Barang A', 10, 5000, 7000);
        $kode = $this->pesanan($a, 2); // total 14.000
        $this->fakeStatus('settlement', '14000.00');

        $hasil = $this->service()->periksaPembayaran($kode, app(MidtransService::class));

        $this->assertSame('lunas', $hasil);
        $this->assertSame(8, $a->fresh()->stok);
    }

    public function test_periksa_pembayaran_pending_tetap_menunggu(): void
    {
        $a = $this->produk('Barang A', 10);
        $kode = $this->pesanan($a, 2);
        $this->fakeStatus('pending', '14000.00');

        $hasil = $this->service()->periksaPembayaran($kode, app(MidtransService::class));

        $this->assertSame('menunggu', $hasil);
        $this->assertSame(10, $a->fresh()->stok);
        $this->assertSame('menunggu', Penjualan::where('kode_transaksi', $kode)->first()->status_pembayaran);
    }

    public function test_periksa_pembayaran_expire_menjadi_gagal(): void
    {
        $a = $this->produk('Barang A', 10);
        $kode = $this->pesanan($a, 2);
        $this->fakeStatus('expire', '14000.00');

        $hasil = $this->service()->periksaPembayaran($kode, app(MidtransService::class));

        $this->assertSame('gagal', $hasil);
        $this->assertSame(10, $a->fresh()->stok);
    }

    public function test_jumlah_pembayaran_yang_tidak_cocok_ditolak(): void
    {
        $a = $this->produk('Barang A', 10, 5000, 7000);
        $kode = $this->pesanan($a, 2); // total 14.000
        $this->fakeStatus('settlement', '1000.00');

        try {
            $this->service()->periksaPembayaran($kode, app(MidtransService::class));
            $this->fail('Seharusnya melempar pengecualian karena jumlah tidak cocok.');
        } catch (RuntimeException) {
            // diharapkan
        }

        $this->assertSame(10, $a->fresh()->stok);
        $this->assertSame('menunggu', Penjualan::where('kode_transaksi', $kode)->first()->status_pembayaran);
    }

    public function test_pesanan_yang_sudah_lunas_tidak_menghubungi_midtrans_lagi(): void
    {
        $a = $this->produk('Barang A', 10);
        $kode = $this->pesanan($a, 2);
        $this->service()->selesaikanPembayaran($kode);

        Http::fake();

        $hasil = $this->service()->periksaPembayaran($kode, app(MidtransService::class));

        $this->assertSame('lunas', $hasil);
        Http::assertNothingSent();
    }
}