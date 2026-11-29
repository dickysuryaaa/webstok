<?php

namespace Tests\Feature;

use App\Models\Produk;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AlurDinamisTest extends TestCase
{
    use RefreshDatabase;

    public function test_form_penjualan_memakai_keranjang_dengan_method_action_csrf_dan_field(): void
    {
        $html = $this->actingAs(User::factory()->create())
            ->get(route('penjualan.index'))->assertOk()->getContent();

        $this->assertStringContainsString('method="POST" action="'.route('penjualan.keranjang').'"', $html);
        $this->assertStringContainsString('name="_token"', $html);
        $this->assertStringContainsString('items[', $html);
        $this->assertStringContainsString('][produk_id]', $html);
        $this->assertStringContainsString('][jumlah]', $html);
        $this->assertStringContainsString('Tambah ke Keranjang', $html);
        $this->assertStringContainsString('Simpan Penjualan', $html);
    }

    public function test_pekerja_mencatat_penjualan_dan_tampil_di_daftar_hari_ini(): void
    {
        $pekerja = User::factory()->create();
        $produk = Produk::factory()->create(['nama_produk' => 'Barang Tampil', 'stok' => 10, 'harga_beli' => 1000, 'harga_jual' => 1500]);

        $this->actingAs($pekerja)->post(route('penjualan.store'), ['produk_id' => $produk->id, 'jumlah' => 3])
            ->assertRedirect(route('penjualan.index'))->assertSessionHas('status');

        $this->assertSame(7, $produk->fresh()->stok);
        $this->actingAs($pekerja)->get(route('penjualan.index'))->assertSee('Barang Tampil')->assertSee('Rp 4.500');
    }

    public function test_tombol_tambah_dan_ubah_terlihat_untuk_semua_tapi_hapus_hanya_untuk_pemilik(): void
    {
        Produk::factory()->create();

        // 'Hapus produk?' adalah judul jendela konfirmasi hapus, yang hanya dirender untuk pemilik.
        $this->actingAs(User::factory()->pemilik()->create())->get(route('produk.index'))
            ->assertSee('Tambah Produk')->assertSee('Ubah')->assertSee('Hapus produk?');

        $this->actingAs(User::factory()->create())->get(route('produk.index'))
            ->assertSee('Tambah Produk')->assertSee('Ubah')->assertDontSee('Hapus produk?');
    }

    public function test_form_ubah_memuat_nilai_lama(): void
    {
        $produk = Produk::factory()->create(['nama_produk' => 'Nilai Lama', 'stok' => 42, 'harga_beli' => 1111, 'harga_jual' => 2222]);

        $this->actingAs(User::factory()->pemilik()->create())->get(route('produk.edit', $produk))
            ->assertOk()->assertSee('value="Nilai Lama"', false)->assertSee('value="42"', false)
            ->assertSee('1111')->assertSee('2222');
    }

    public function test_harga_jual_di_bawah_beli_perlu_konfirmasi(): void
    {
        $pemilik = User::factory()->pemilik()->create();
        $data = ['nama_produk' => 'Barang Rugi', 'stok' => 5, 'harga_beli' => 2000, 'harga_jual' => 1500];

        $this->actingAs($pemilik)->post(route('produk.store'), $data)->assertSessionHasErrors('harga_jual');
        $this->assertDatabaseMissing('produk', ['nama_produk' => 'Barang Rugi']);

        $this->actingAs($pemilik)->post(route('produk.store'), [...$data, 'konfirmasi_rugi' => '1'])
            ->assertRedirect(route('produk.index'));
        $this->assertDatabaseHas('produk', ['nama_produk' => 'Barang Rugi', 'harga_jual' => 1500]);
    }

    public function test_hapus_produk_bersejarah_mengarsipkan_bukan_menghapus_permanen(): void
    {
        $pemilik = User::factory()->pemilik()->create();
        $produk = Produk::factory()->create(['stok' => 5]);
        $this->actingAs($pemilik)->post(route('penjualan.store'), ['produk_id' => $produk->id, 'jumlah' => 1]);

        $this->actingAs($pemilik)->delete(route('produk.destroy', $produk))
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'diarsipkan'));
        $this->assertSoftDeleted('produk', ['id' => $produk->id]);
    }

    public function test_pesan_sukses_memuat_sisa_stok_dan_dasbor_punya_tombol_catat(): void
    {
        $pekerja = User::factory()->create();
        $produk = Produk::factory()->create(['nama_produk' => 'Barang Sisa', 'stok' => 10]);

        $this->actingAs($pekerja)->post(route('penjualan.store'), ['produk_id' => $produk->id, 'jumlah' => 4])
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'Barang Sisa') && str_contains($m, 'Sisa stok: 6 unit'));

        $this->actingAs($pekerja)->get(route('dashboard'))->assertSee('Catat Penjualan')->assertSee(route('penjualan.index'));
        $this->actingAs($pekerja)->get(route('penjualan.index'))->assertDontSee('Keuntungan');
    }
}