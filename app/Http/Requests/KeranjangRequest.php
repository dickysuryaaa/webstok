<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class KeranjangRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.produk_id' => ['required', 'integer'],
            'items.*.jumlah' => ['required', 'integer', 'min:1', 'max:4294967295'],
        ];
    }

    public function messages(): array
    {
        return [
            'items.required' => 'Keranjang masih kosong. Tambahkan minimal satu barang.',
            'items.array' => 'Isi keranjang tidak valid.',
            'items.min' => 'Keranjang masih kosong. Tambahkan minimal satu barang.',
            'items.max' => 'Keranjang maksimal 50 barang.',
            'items.*.produk_id.required' => 'Pilih produk untuk setiap barang.',
            'items.*.jumlah.required' => 'Isi jumlah untuk setiap barang.',
            'items.*.jumlah.min' => 'Jumlah setiap barang minimal 1.',
        ];
    }
}