<?php

namespace Tests\Feature;

use App\Models\Penjualan;
use App\Models\Produk;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProdukAksesTest extends TestCase
{
    use RefreshDatabase;

    private function dataProduk(): array
    {
        return [
            'nama_produk' => 'Produk Baru',
            'stok' => 10,
            'harga_beli' => 1000,
            'harga_jual' => 1500,
        ];
    }

    /** Gambar PNG 1x1 piksel, dibuat dari teks supaya tidak butuh ekstensi GD. */
    private function fotoPng(string $nama = 'foto.png'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            $nama,
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==')
        );
    }

    // ---------------------------------------------------------------
    // Hak akses pekerja dan pemilik
    // ---------------------------------------------------------------

    public function test_pekerja_tidak_bisa_menghapus_produk(): void
    {
        $pekerja = User::factory()->create();
        $produk = Produk::factory()->create();

        $this->actingAs($pekerja)->delete(route('produk.destroy', $produk))->assertForbidden();

        $this->assertDatabaseHas('produk', ['id' => $produk->id]);
    }

    public function test_pekerja_bisa_membuka_form_tambah_tanpa_kotak_keuntungan(): void
    {
        $this->actingAs(User::factory()->create())->get(route('produk.create'))
            ->assertOk()
            ->assertSee('Harga beli')
            ->assertDontSee('Keuntungan per item');
    }

    public function test_pekerja_bisa_menambah_produk_dengan_harga_beli(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('produk.store'), $this->dataProduk())
            ->assertRedirect(route('produk.index'));

        $this->assertDatabaseHas('produk', [
            'nama_produk' => 'Produk Baru',
            'harga_beli' => 1000,
            'harga_jual' => 1500,
        ]);
    }

    public function test_pekerja_bisa_mengubah_nama_stok_dan_harga_jual_tapi_harga_beli_tetap(): void
    {
        $produk = Produk::factory()->create([
            'nama_produk' => 'Barang Lama', 'stok' => 10, 'harga_beli' => 13579, 'harga_jual' => 24680,
        ]);

        // Pekerja sengaja mencoba menyelipkan harga_beli: harus diabaikan.
        $this->actingAs(User::factory()->create())
            ->put(route('produk.update', $produk), [
                'nama_produk' => 'Barang Diubah',
                'stok' => 33,
                'harga_jual' => 30000,
                'harga_beli' => 1,
            ])
            ->assertRedirect(route('produk.index'));

        $produk->refresh();
        $this->assertSame('Barang Diubah', $produk->nama_produk);
        $this->assertSame(33, $produk->stok);
        $this->assertSame(30000, $produk->harga_jual);
        $this->assertSame(13579, $produk->harga_beli);
    }

    public function test_form_ubah_untuk_pekerja_tidak_memuat_harga_beli(): void
    {
        $produk = Produk::factory()->create(['harga_beli' => 13579, 'harga_jual' => 24680]);

        $this->actingAs(User::factory()->create())->get(route('produk.edit', $produk))
            ->assertOk()
            ->assertSee('value="24680"', false)
            ->assertDontSee('13579')
            ->assertDontSee('13.579')
            ->assertDontSee('name="harga_beli"', false)
            ->assertDontSee('Keuntungan per item');
    }

    public function test_pekerja_tidak_bisa_menjual_di_bawah_harga_beli_tersimpan(): void
    {
        $produk = Produk::factory()->create(['harga_beli' => 13579, 'harga_jual' => 24680]);

        $this->actingAs(User::factory()->create())
            ->put(route('produk.update', $produk), [
                'nama_produk' => $produk->nama_produk,
                'stok' => $produk->stok,
                'harga_jual' => 100,
            ])
            ->assertSessionHasErrors(['harga_jual' => 'Harga jual terlalu rendah. Hubungi pemilik toko untuk mengubahnya.']);

        $this->assertSame(24680, $produk->fresh()->harga_jual);
    }

    public function test_pemilik_bisa_tambah_ubah_hapus_produk(): void
    {
        $pemilik = User::factory()->pemilik()->create();

        $this->actingAs($pemilik)->post(route('produk.store'), $this->dataProduk())
            ->assertRedirect(route('produk.index'));
        $produk = Produk::where('nama_produk', 'Produk Baru')->firstOrFail();

        $this->actingAs($pemilik)->put(route('produk.update', $produk), [...$this->dataProduk(), 'stok' => 25])
            ->assertRedirect(route('produk.index'));
        $this->assertSame(25, $produk->fresh()->stok);

        $this->actingAs($pemilik)->delete(route('produk.destroy', $produk))
            ->assertRedirect(route('produk.index'));
        $this->assertDatabaseMissing('produk', ['id' => $produk->id]);
    }

    public function test_pemilik_bisa_mengubah_harga_beli(): void
    {
        $produk = Produk::factory()->create(['harga_beli' => 1000, 'harga_jual' => 2000]);

        $this->actingAs(User::factory()->pemilik()->create())
            ->put(route('produk.update', $produk), [
                'nama_produk' => $produk->nama_produk,
                'stok' => $produk->stok,
                'harga_beli' => 1500,
                'harga_jual' => 2000,
            ])
            ->assertRedirect(route('produk.index'));

        $this->assertSame(1500, $produk->fresh()->harga_beli);
    }

    // ---------------------------------------------------------------
    // Gambar produk
    // ---------------------------------------------------------------

    public function test_unggah_gambar_valid_tersimpan(): void
    {
        Storage::fake('public');

        $this->actingAs(User::factory()->pemilik()->create())
            ->post(route('produk.store'), [...$this->dataProduk(), 'nama_produk' => 'Produk Foto', 'gambar' => $this->fotoPng()])
            ->assertRedirect(route('produk.index'));

        $produk = Produk::where('nama_produk', 'Produk Foto')->firstOrFail();
        $this->assertNotNull($produk->gambar);
        Storage::disk('public')->assertExists($produk->gambar);
    }

    public function test_pekerja_bisa_mengganti_gambar_dan_gambar_lama_terhapus(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('produk/lama.png', 'isi lama');
        $produk = Produk::factory()->create(['gambar' => 'produk/lama.png']);

        $this->actingAs(User::factory()->create())
            ->put(route('produk.update', $produk), [
                'nama_produk' => $produk->nama_produk,
                'stok' => $produk->stok,
                'harga_jual' => $produk->harga_jual,
                'gambar' => $this->fotoPng('baru.png'),
            ])
            ->assertRedirect(route('produk.index'));

        $baru = $produk->fresh()->gambar;
        $this->assertNotSame('produk/lama.png', $baru);
        Storage::disk('public')->assertMissing('produk/lama.png');
        Storage::disk('public')->assertExists($baru);
    }

    public function test_file_bukan_gambar_ditolak_dengan_pesan_indonesia(): void
    {
        app()->setLocale('id');
        Storage::fake('public');

        $this->actingAs(User::factory()->pemilik()->create())
            ->post(route('produk.store'), [
                ...$this->dataProduk(),
                'nama_produk' => 'Produk Dokumen',
                'gambar' => UploadedFile::fake()->create('dokumen.pdf', 100, 'application/pdf'),
            ])
            ->assertSessionHasErrors('gambar');

        $this->assertStringNotContainsString('validation.', session('errors')->first('gambar'));
        $this->assertDatabaseMissing('produk', ['nama_produk' => 'Produk Dokumen']);
    }

    public function test_format_gambar_yang_tidak_diizinkan_ditolak_dengan_pesan_indonesia(): void
    {
        app()->setLocale('id');
        Storage::fake('public');

        $this->actingAs(User::factory()->pemilik()->create())
            ->post(route('produk.store'), [
                ...$this->dataProduk(),
                'nama_produk' => 'Produk Gif',
                'gambar' => UploadedFile::fake()->create('animasi.gif', 100, 'image/gif'),
            ])
            ->assertSessionHasErrors('gambar');

        $this->assertStringNotContainsString('validation.', session('errors')->first('gambar'));
        $this->assertDatabaseMissing('produk', ['nama_produk' => 'Produk Gif']);
    }

    public function test_gambar_lebih_dari_2_mb_ditolak_dengan_pesan_indonesia(): void
    {
        app()->setLocale('id');
        Storage::fake('public');

        $this->actingAs(User::factory()->pemilik()->create())
            ->post(route('produk.store'), [
                ...$this->dataProduk(),
                'nama_produk' => 'Produk Besar',
                'gambar' => $this->fotoPng('besar.png')->size(3000),
            ])
            ->assertSessionHasErrors('gambar');

        $this->assertStringNotContainsString('validation.', session('errors')->first('gambar'));
        $this->assertDatabaseMissing('produk', ['nama_produk' => 'Produk Besar']);
    }

    public function test_menghapus_produk_ikut_menghapus_file_gambarnya(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('produk/hapus-saya.png', 'isi');
        $produk = Produk::factory()->create(['gambar' => 'produk/hapus-saya.png']);

        $this->actingAs(User::factory()->pemilik()->create())
            ->delete(route('produk.destroy', $produk))
            ->assertRedirect(route('produk.index'));

        Storage::disk('public')->assertMissing('produk/hapus-saya.png');
    }

    // ---------------------------------------------------------------
    // Harga beli dan keuntungan tidak bocor ke pekerja
    // ---------------------------------------------------------------

    public function test_pekerja_tidak_melihat_harga_beli_dan_keuntungan_di_daftar_produk(): void
    {
        Produk::factory()->create(['nama_produk' => 'Barang Uji', 'stok' => 20, 'harga_beli' => 12345, 'harga_jual' => 23456]);

        $respons = $this->actingAs(User::factory()->create())->get(route('produk.index'));

        $respons->assertOk()->assertSee('Barang Uji')->assertSee('23.456');
        $respons->assertDontSee('12.345');
        $respons->assertDontSee('11.111');
        $respons->assertDontSee('Harga beli');
        $respons->assertDontSee('Keuntungan');
    }

    public function test_pemilik_melihat_harga_beli_dan_keuntungan_di_daftar_produk(): void
    {
        Produk::factory()->create(['nama_produk' => 'Barang Uji', 'stok' => 20, 'harga_beli' => 12345, 'harga_jual' => 23456]);

        $this->actingAs(User::factory()->pemilik()->create())->get(route('produk.index'))
            ->assertOk()->assertSee('12.345')->assertSee('11.111')->assertSee('Harga beli');
    }

    public function test_pekerja_tidak_melihat_keuntungan_di_dasbor_tetapi_melihat_total(): void
    {
        $pekerja = User::factory()->create();
        $produk = Produk::factory()->create(['stok' => 10, 'harga_beli' => 1000, 'harga_jual' => 3333]);
        Penjualan::factory()->create([
            'produk_id' => $produk->id, 'user_id' => $pekerja->id, 'jumlah' => 3,
            'total_harga' => 9999, 'keuntungan' => 7777, 'tanggal_penjualan' => now(),
        ]);

        $respons = $this->actingAs($pekerja)->get(route('dashboard'));

        $respons->assertOk()->assertSee('Jumlah transaksi')->assertSee('Total penjualan')->assertSee('9.999');
        $respons->assertDontSee('7.777');
        $respons->assertDontSee('Keuntungan');
    }

    public function test_pemilik_melihat_keuntungan_di_dasbor(): void
    {
        $pemilik = User::factory()->pemilik()->create();
        $produk = Produk::factory()->create();
        Penjualan::factory()->create([
            'produk_id' => $produk->id, 'user_id' => $pemilik->id, 'jumlah' => 3,
            'total_harga' => 9999, 'keuntungan' => 7777, 'tanggal_penjualan' => now(),
        ]);

        $this->actingAs($pemilik)->get(route('dashboard'))
            ->assertOk()->assertSee('Total keuntungan')->assertSee('7.777');
    }

    public function test_pekerja_tidak_melihat_keuntungan_di_halaman_penjualan(): void
    {
        $pekerja = User::factory()->create();
        $produk = Produk::factory()->create(['harga_beli' => 12345, 'harga_jual' => 23456]);
        Penjualan::factory()->create([
            'produk_id' => $produk->id, 'user_id' => $pekerja->id, 'jumlah' => 1,
            'total_harga' => 23456, 'keuntungan' => 11111, 'tanggal_penjualan' => now(),
        ]);

        $this->actingAs($pekerja)->get(route('penjualan.index'))
            ->assertOk()->assertDontSee('12.345')->assertDontSee('11.111');
    }
}