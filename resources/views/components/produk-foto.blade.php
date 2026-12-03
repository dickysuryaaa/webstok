@props(['produk'])

{{-- Foto kartu katalog: tinggi tetap, gambar tampil utuh (object-contain) tanpa memanjangkan kartu. --}}
<div {{ $attributes->merge(['class' => 'h-36 sm:h-40 w-full bg-slate-50 flex items-center justify-center p-2 overflow-hidden rounded-lg']) }}>
    @if ($produk->gambar)
        <img src="{{ asset('storage/'.$produk->gambar) }}"
             alt="{{ $produk->nama_produk }}"
             loading="lazy"
             class="max-h-full max-w-full object-contain"
             onerror="this.style.display='none';this.nextElementSibling.style.display='flex'">
        <div class="hidden items-center justify-center text-slate-300" aria-hidden="true">
            <x-icon name="box" class="h-9 w-9" />
        </div>
    @else
        <div class="flex items-center justify-center text-slate-300" aria-hidden="true">
            <x-icon name="box" class="h-9 w-9" />
        </div>
    @endif
</div>
