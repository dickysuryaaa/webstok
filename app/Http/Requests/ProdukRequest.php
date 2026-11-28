<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProdukRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Pemilik dan pekerja boleh tambah/ubah. Hapus dijaga middleware role:pemilik.
        return $this->user() !== null;
    }

    /** Pekerja yang sedang MENGUBAH produk (bukan menambah). */
    private function pekerjaMengubah(): bool
    {
        return ! $this->user()->isPemilik() && $this->route('produk') !== null;
    }

    public function rules(): array
    {
        $unik = Rule::unique('produk', 'nama_produk');
        if ($produk = $this->route('produk')) {
            $unik->ignore($produk->id);
        }

        $rules = [
            'nama_produk' => ['required', 'string', 'max:150', $unik],
            'stok' => ['required', 'integer', 'min:0', 'max:4294967295'],
            'harga_jual' => [
                'required', 'integer', 'min:0', 'max:4294967295',
                function (string $attribute, mixed $value, \Closure $fail) {
                    if ($this->pekerjaMengubah()) {
                        // Pekerja tidak mengirim harga beli: bandingkan dengan yang tersimpan,
                        // tapi pesan tidak menyebut angkanya.
                        $beli = $this->route('produk')->harga_beli;
                        if (is_numeric($value) && (int) $value < (int) $beli) {
                            $fail('Harga jual terlalu rendah. Hubungi pemilik toko untuk mengubahnya.');
                        }

                        return;
                    }

                    $beli = $this->input('harga_beli');
                    if (is_numeric($beli) && is_numeric($value)
                        && (int) $value < (int) $beli
                        && ! $this->boolean('konfirmasi_rugi')) {
                        $fail('Harga jual lebih rendah dari harga beli. Centang konfirmasi jual rugi jika memang disengaja.');
                    }
                },
            ],
            'konfirmasi_rugi' => ['nullable', 'boolean'],
            'gambar' => ['nullable', 'bail', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ];

        // Harga beli: wajib untuk tambah (semua peran) dan ubah oleh pemilik.
        // Pekerja yang mengubah tidak punya aturan ini, jadi nilainya tidak ikut data tervalidasi.
        if (! $this->pekerjaMengubah()) {
            $rules['harga_beli'] = ['required', 'integer', 'min:0', 'max:4294967295'];
        }

        return $rules;
    }

    public function attributes(): array
    {
        return [
            'nama_produk' => 'nama produk',
            'harga_beli' => 'harga beli',
            'harga_jual' => 'harga jual',
            'gambar' => 'gambar produk',
        ];
    }
}