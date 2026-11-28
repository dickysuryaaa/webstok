<?php

namespace Tests\Feature;

use App\Http\Controllers\PenjualanController;
use App\Models\Penjualan;
use App\Models\Produk;
use App\Models\User;
use App\Services\PenjualanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class PenjualanQrTampilanTest extends TestCase
{
    use RefreshDatabase;

    /** Buat pesanan QR menunggu berisi 2 unit (total Rp 3.000). Mengembalikan [produk, kode]. */
    private function pesananMenunggu(): array
    {
        $produk = Produk::factory()->create([
            'nama_produk' => 'Barang Layar QR',
            'stok' => 10,
            'harga_beli' => 1000,
            'harga_jual' => 1500,
        ]);

        $kode = app(PenjualanService::class)
            ->buatPesananMenunggu(User::factory()->create(), [['produk_id' => $produk->id, 'jumlah' => 2]])
            ->first()
            ->kode_transaksi;

        return [$produk, $kode];
    }

    public function test_keranjang_punya_tombol_tunai_dan_tombol_qr(): void
    {
        $this->actingAs(User::factory()->create())->get(route('penjualan.index'))
            ->assertOk()
            ->assertSee('Simpan Penjualan')
            ->assertSee('Bayar dengan QR')
            ->assertSee('formaction="'.route('penjualan.qr.buat').'"', false);
    }

    public function test_halaman_qr_menampilkan_total_barang_dan_gambar_qr(): void
    {
        [, $kode] = $this->pesananMenunggu();
        Cache::put(PenjualanController::kunciQr($kode), 'https://contoh.test/qr.png', now()->addMinutes(15));

        $this->actingAs(User::factory()->create())->get(route('penjualan.qr', $kode))
            ->assertOk()
            ->assertSee('Rp 3.000')
            ->assertSee('Barang Layar QR')
            ->assertSee($kode)
            ->assertSee('https://contoh.test/qr.png', false);
    }

    public function test_halaman_qr_tanpa_cache_memberi_tahu_qr_kedaluwarsa(): void
    {
        [, $kode] = $this->pesananMenunggu();

        $this->actingAs(User::factory()->create())->get(route('penjualan.qr', $kode))
            ->assertOk()
            ->assertSee('sudah kedaluwarsa');
    }

    public function test_halaman_qr_tidak_menampilkan_keuntungan_untuk_siapa_pun(): void
    {
        [, $kode] = $this->pesananMenunggu();

        $this->actingAs(User::factory()->create())->get(route('penjualan.qr', $kode))
            ->assertOk()->assertDontSee('Keuntungan');

        $this->actingAs(User::factory()->pemilik()->create())->get(route('penjualan.qr', $kode))
            ->assertOk()->assertDontSee('Keuntungan');
    }

    public function test_daftar_hari_ini_menampilkan_pesanan_menunggu_dengan_tautan_lanjutkan(): void
    {
        [, $kode] = $this->pesananMenunggu();

        $this->actingAs(User::factory()->create())->get(route('penjualan.index'))
            ->assertOk()
            ->assertSee('Menunggu pembayaran')
            ->assertSee('Lanjutkan pembayaran')
            ->assertSee(route('penjualan.qr', $kode), false);
    }

    public function test_pesanan_gagal_ditandai_dan_tanpa_tautan_lanjutkan(): void
    {
        [, $kode] = $this->pesananMenunggu();
        app(PenjualanService::class)->tandaiGagal($kode);

        $this->actingAs(User::factory()->create())->get(route('penjualan.index'))
            ->assertOk()
            ->assertSee('Gagal')
            ->assertDontSee('Lanjutkan pembayaran');
    }

    public function test_pesanan_tunai_tidak_bisa_dibuka_di_halaman_qr(): void
    {
        $produk = Produk::factory()->create(['stok' => 10]);
        app(PenjualanService::class)
            ->catatBanyak(User::factory()->create(), [['produk_id' => $produk->id, 'jumlah' => 1]]);

        $kode = Penjualan::first()->kode_transaksi;

        $this->actingAs(User::factory()->create())->get(route('penjualan.qr', $kode))->assertNotFound();
    }

    public function test_tamu_diarahkan_ke_login_dari_halaman_qr(): void
    {
        $this->get(route('penjualan.qr', 'TRX-20260101-ABCDEF'))->assertRedirect(route('login'));
    }
}