<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProdukGambarRequest;
use App\Http\Requests\ProdukRequest;
use App\Models\Produk;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class ProdukController extends Controller
{
    public function index(Request $request): View
    {
        $pemilik = $request->user()->isPemilik();
        $q = trim((string) $request->query('q', ''));

        // Pekerja tidak pernah memuat kolom harga_beli.
        // Kolom gambar aman dilihat semua peran, jadi ikut dimuat.
        $kolom = $pemilik
            ? ['id', 'nama_produk', 'stok', 'harga_beli', 'harga_jual', 'gambar']
            : ['id', 'nama_produk', 'stok', 'harga_jual', 'gambar'];

        $ambang = (int) config('toko.stok_menipis', 5);

        // Filter cepat status stok: semua (default), menipis (1..ambang), habis (0).
        $status = (string) $request->query('status', '');
        if (! in_array($status, ['menipis', 'habis'], true)) {
            $status = '';
        }

        $produk = Produk::query()
            ->select($kolom)
            ->when($q !== '', fn ($query) => $query->where('nama_produk', 'like', '%'.addcslashes($q, '%_\\').'%'))
            ->when($status === 'menipis', fn ($query) => $query->whereBetween('stok', [1, $ambang]))
            ->when($status === 'habis', fn ($query) => $query->where('stok', 0))
            ->orderBy('nama_produk')
            ->paginate(20)
            ->withQueryString();

        return view('produk.index', [
            'produk' => $produk,
            'q' => $q,
            'status' => $status,
            'pemilik' => $pemilik,
            'ambang' => $ambang,
        ]);
    }

    public function create(): View
    {
        return view('produk.create', ['produk' => new Produk(['stok' => 0])]);
    }

    public function store(ProdukRequest $request): RedirectResponse
    {
        $data = $request->safe()->only(['nama_produk', 'stok', 'harga_beli', 'harga_jual']);

        // Simpan file gambar (kalau ada), lalu catat alamatnya di database.
        if ($request->hasFile('gambar')) {
            $data['gambar'] = $request->file('gambar')->store('produk', 'public');
        }

        Produk::create($data);

        return redirect()->route('produk.index')->with('status', 'Produk berhasil ditambahkan.');
    }

    public function edit(Produk $produk): View
    {
        return view('produk.edit', ['produk' => $produk]);
    }

    public function update(ProdukRequest $request, Produk $produk): RedirectResponse
    {
        // Pekerja hanya boleh mengubah nama, stok, harga jual, dan gambar.
        // Harga beli hanya disimpan kalau yang mengubah adalah pemilik.
        $kolom = ['nama_produk', 'stok', 'harga_jual'];
        if ($request->user()->isPemilik()) {
            $kolom[] = 'harga_beli';
        }

        $data = $request->safe()->only($kolom);

        // Kalau ada gambar baru, hapus gambar lama lalu simpan yang baru.
        if ($request->hasFile('gambar')) {
            if ($produk->gambar) {
                Storage::disk('public')->delete($produk->gambar);
            }
            $data['gambar'] = $request->file('gambar')->store('produk', 'public');
        }

        $produk->update($data);

        return redirect()->route('produk.index')->with('status', 'Produk berhasil diperbarui.');
    }

    public function destroy(Produk $produk): RedirectResponse
    {
        // Produk yang punya riwayat kasir (penjualan) atau pesanan online (detail_pesanan)
        // hanya diarsipkan: hilang dari katalog dan kasir, tetapi riwayatnya tetap utuh.
        if ($produk->penjualan()->exists() || $produk->detailPesanan()->exists()) {
            $produk->delete();

            return redirect()->route('produk.index')->with(
                'status',
                'Produk "'.$produk->nama_produk.'" memiliki riwayat, jadi diarsipkan: tidak tampil lagi di katalog dan kasir, riwayat penjualannya tetap tersimpan.'
            );
        }

        // Hapus file gambarnya juga supaya folder tidak menumpuk.
        if ($produk->gambar) {
            Storage::disk('public')->delete($produk->gambar);
        }

        $produk->forceDelete();

        return redirect()->route('produk.index')->with('status', 'Produk berhasil dihapus.');
    }

    public function editGambar(Produk $produk): View
    {
        return view('produk.gambar', [
            'produk' => $produk,
        ]);
    }

    /**
     * Menyimpan atau mengganti gambar produk.
     */
    public function updateGambar(
        ProdukGambarRequest $request,
        Produk $produk
    ): RedirectResponse {

        $gambarBaru = $request->file('gambar')
            ->store('produk', 'public');

        // Menghapus gambar lama jika tersedia.
        if ($produk->gambar) {
            Storage::disk('public')->delete($produk->gambar);
        }

        // Memperbarui lokasi gambar di database.
        $produk->update([
            'gambar' => $gambarBaru,
        ]);

        return redirect()
            ->route('produk.index')
            ->with('status', 'Gambar produk berhasil diperbarui.');
    }
}