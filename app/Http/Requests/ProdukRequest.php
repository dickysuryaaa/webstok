<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProdukRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Tambah dan hapus dijaga middleware role:pemilik. Pekerja hanya boleh mengubah stok dan gambar.
        return $this->user() !== null;
    }

    public function rules(): array
    {
        // Pekerja hanya boleh mengubah stok dan gambar. Nama dan harga tidak divalidasi
        // sehingga tidak ikut data tervalidasi, apa pun yang dikirim.
        if (! $this->user()->isPemilik()) {
            return [
                'stok' => ['required', 'integer', 'min:0', 'max:4294967295'],
                'gambar' => ['nullable', 'bail', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            ];
        }

        $unik = Rule::unique('produk', 'nama_produk');
        if ($produk = $this->route('produk')) {
            $unik->ignore($produk->id);
        }

        return [
            'nama_produk' => ['required', 'string', 'max:150', $unik],
            'stok' => ['required', 'integer', 'min:0', 'max:4294967295'],
            'harga_jual' => [
                'required', 'integer', 'min:0', 'max:4294967295',
                function (string $attribute, mixed $value, \Closure $fail) {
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
            'harga_beli' => ['required', 'integer', 'min:0', 'max:4294967295'],
        ];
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