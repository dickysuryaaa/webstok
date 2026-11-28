<?php

namespace Tests\Feature;

use App\Models\Penjualan;
use App\Models\Produk;
use App\Models\User;
use App\Services\PenjualanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DasborPembayaranTest extends TestCase
{
    use RefreshDatabase;

    private function produk(int $beli, int $jual): Produk
    {
        return Produk::factory()->create(['stok' => 50, 'harga_beli' => $beli, 'harga_jual' => $jual]);
    }

    public function test_dasbor_hanya_menghitung_penjualan_lunas_per_transaksi(): void
    {
        $pemilik = User::factory()->pemilik()->create();
        $kasir = User::factory()->create();
        $service = app(PenjualanService::class);

        $a = $this->produk(1000, 1500);
        $b = $this->produk(2000, 2500);
        $c = $this->produk(1000, 1234);
        $d = $this->produk(4000, 4321);
        $e = $this->produk(1000, 2000);

        // 1) Tunai lunas: 2 barang = 1 transaksi. Total Rp 5.500, untung Rp 1.500.
        $service->catatBanyak($kasir, [
            ['produk_id' => $a->id, 'jumlah' => 2],
            ['produk_id' => $b->id, 'jumlah' => 1],
        ]);

        // 2) QR lunas: Rp 2.000, untung Rp 1.000.
        $kodeLunas = $service->buatPesananMenunggu($kasir, [['produk_id' => $e->id, 'jumlah' => 1]])
            ->first()->kode_transaksi;
        $service->selesaikanPembayaran($kodeLunas);

        // 3) QR menunggu: 7 x 1.234 = Rp 8.638. Tidak boleh dihitung.
        $service->buatPesananMenunggu($kasir, [['produk_id' => $c->id, 'jumlah' => 7]]);

        // 4) QR gagal: 3 x 4.321 = Rp 12.963. Tidak boleh dihitung.
        $kodeGagal = $service->buatPesananMenunggu($kasir, [['produk_id' => $d->id, 'jumlah' => 3]])
            ->first()->kode_transaksi;
        $service->tandaiGagal($kodeGagal);

        $this->actingAs($pemilik)->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('transaksi', 2)
            ->assertViewHas('total', 7500)
            ->assertViewHas('untung', 2500)
            ->assertDontSee('8.638')
            ->assertDontSee('12.963');
    }

    public function test_penjualan_lama_tanpa_kode_dihitung_satu_per_baris(): void
    {
        $pekerja = User::factory()->create();
        $produk = Produk::factory()->create();

        Penjualan::factory()->count(2)->create([
            'produk_id' => $produk->id,
            'user_id' => $pekerja->id,
            'jumlah' => 1,
            'total_harga' => 1000,
            'keuntungan' => 100,
            'kode_transaksi' => null,
            'tanggal_penjualan' => now(),
        ]);

        $this->actingAs($pekerja)->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('transaksi', 2)
            ->assertViewHas('total', 2000);
    }

    public function test_dasbor_memberi_tahu_ada_pesanan_qr_yang_belum_dibayar(): void
    {
        $kasir = User::factory()->create();
        $produk = $this->produk(1000, 1500);

        app(PenjualanService::class)
            ->buatPesananMenunggu($kasir, [['produk_id' => $produk->id, 'jumlah' => 1]]);

        $this->actingAs($kasir)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('belum dibayar')
            ->assertSee(route('penjualan.index'), false);
    }

    public function test_dasbor_tanpa_pesanan_menunggu_tidak_menampilkan_pemberitahuan(): void
    {
        $this->actingAs(User::factory()->create())->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('belum dibayar');
    }
}