@props(['produk'])

@if ($produk->gambar)
    <img src="{{ asset('storage/'.$produk->gambar) }}"
         alt="{{ $produk->nama_produk }}"
         class="h-12 w-12 shrink-0 rounded-lg border border-slate-200 bg-slate-50 object-contain">
@else
    <span class="inline-flex h-12 w-12 shrink-0 items-center justify-center rounded-lg bg-emerald-100 text-lg font-bold text-emerald-700"
          aria-hidden="true">
        {{ mb_strtoupper(mb_substr($produk->nama_produk, 0, 1)) }}
    </span>
@endif