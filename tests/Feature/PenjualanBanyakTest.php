<?php

namespace Tests\Feature;

use App\Models\Penjualan;
use App\Models\Produk;
use App\Models\User;
use App\Services\PenjualanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PenjualanBanyakTest extends TestCase
{
    use RefreshDatabase;

    private function service(): PenjualanService
    {
        return app(PenjualanService::class);
    }

    public function test_beberapa_barang_dicatat_dengan_kode_transaksi_sama_dan_stok_berkurang(): void
    {
        $pekerja = User::factory()->create();
        $a = Produk::factory()->create(['stok' => 10, 'harga_beli' => 1000, 'harga_jual' => 1500]);
        $b = Produk::factory()->create(['stok' => 5, 'harga_beli' => 2000, 'harga_jual' => 2500]);

        $hasil = $this->service()->catatBanyak($pekerja, [
            ['produk_id' => $a->id, 'jumlah' => 3],
            ['produk_id' => $b->id, 'jumlah' => 2],
        ]);

        $this->assertCount(2, $hasil);
        $this->assertSame(7, $a->fresh()->stok);
        $this->assertSame(3, $b->fresh()->stok);

        $kode = $hasil->first()->kode_transaksi;
        $this->assertStringStartsWith('TRX-', $kode);
        $this->assertCount(1, $hasil->pluck('kode_transaksi')->unique());

        $barisA = Penjualan::where('produk_id', $a->id)->firstOrFail();
        $this->assertSame(4500, $barisA->total_harga);
        $this->assertSame(1500, $barisA->keuntungan);
        $this->assertSame('tunai', $barisA->metode_pembayaran);
        $this->assertSame('lunas', $barisA->status_pembayaran);
        $this->assertSame($pekerja->id, $barisA->user_id);
    }

    public function test_produk_yang_sama_dua_kali_digabung_jadi_satu_baris(): void
    {
        $a = Produk::factory()->create(['stok' => 10, 'harga_jual' => 1000, 'harga_beli' => 500]);

        $hasil = $this->service()->catatBanyak(User::factory()->create(), [
            ['produk_id' => $a->id, 'jumlah' => 2],
            ['produk_id' => $a->id, 'jumlah' => 3],
        ]);

        $this->assertCount(1, $hasil);
        $this->assertSame(5, $hasil->first()->jumlah);
        $this->assertSame(5, $a->fresh()->stok);
    }

    public function test_satu_barang_kurang_stok_membatalkan_seluruh_pembelian(): void
    {
        $a = Produk::factory()->create(['stok' => 5]);
        $b = Produk::factory()->create(['stok' => 1]);

        try {
            $this->service()->catatBanyak(User::factory()->create(), [
                ['produk_id' => $a->id, 'jumlah' => 2],
                ['produk_id' => $b->id, 'jumlah' => 3],
            ]);
            $this->fail('Seharusnya melempar ValidationException.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('keranjang', $e->errors());
        }

        $this->assertSame(5, $a->fresh()->stok);
        $this->assertSame(1, $b->fresh()->stok);
        $this->assertSame(0, Penjualan::count());
    }

    public function test_semua_barang_bermasalah_dilaporkan_sekaligus(): void
    {
        $a = Produk::factory()->create(['nama_produk' => 'Barang A', 'stok' => 1]);
        $b = Produk::factory()->create(['nama_produk' => 'Barang B', 'stok' => 0]);

        try {
            $this->service()->catatBanyak(User::factory()->create(), [
                ['produk_id' => $a->id, 'jumlah' => 5],
                ['produk_id' => $b->id, 'jumlah' => 1],
            ]);
            $this->fail('Seharusnya melempar ValidationException.');
        } catch (ValidationException $e) {
            $this->assertCount(2, $e->errors()['keranjang']);
        }
    }

    public function test_keranjang_kosong_ditolak(): void
    {
        try {
            $this->service()->catatBanyak(User::factory()->create(), []);
            $this->fail('Seharusnya melempar ValidationException.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('keranjang', $e->errors());
        }

        $this->assertSame(0, Penjualan::count());
    }

    public function test_produk_tidak_ditemukan_ditolak(): void
    {
        $a = Produk::factory()->create(['stok' => 5]);

        try {
            $this->service()->catatBanyak(User::factory()->create(), [
                ['produk_id' => $a->id, 'jumlah' => 1],
                ['produk_id' => 999999, 'jumlah' => 1],
            ]);
            $this->fail('Seharusnya melempar ValidationException.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('keranjang', $e->errors());
        }

        $this->assertSame(5, $a->fresh()->stok);
        $this->assertSame(0, Penjualan::count());
    }

    public function test_jumlah_nol_ditolak(): void
    {
        $a = Produk::factory()->create(['stok' => 5]);

        try {
            $this->service()->catatBanyak(User::factory()->create(), [
                ['produk_id' => $a->id, 'jumlah' => 0],
            ]);
            $this->fail('Seharusnya melempar ValidationException.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('keranjang', $e->errors());
        }

        $this->assertSame(0, Penjualan::count());
    }

    public function test_dua_pembelian_memakai_kode_transaksi_berbeda(): void
    {
        $a = Produk::factory()->create(['stok' => 10]);
        $pekerja = User::factory()->create();

        $satu = $this->service()->catatBanyak($pekerja, [['produk_id' => $a->id, 'jumlah' => 1]]);
        $dua = $this->service()->catatBanyak($pekerja, [['produk_id' => $a->id, 'jumlah' => 1]]);

        $this->assertNotSame($satu->first()->kode_transaksi, $dua->first()->kode_transaksi);
    }
}