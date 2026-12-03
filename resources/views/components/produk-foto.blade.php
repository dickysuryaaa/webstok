@props(['produk'])

{{-- Foto kartu katalog: tinggi tetap, gambar tidak pernah memanjangkan kartu. --}}
<div {{ $attributes->merge(['class' => 'h-28 sm:h-32 w-full overflow-hidden rounded-lg bg-slate-100']) }}>
    @if ($produk->gambar)
        <img src="{{ asset('storage/'.$produk->gambar) }}"
             alt="{{ $produk->nama_produk }}"
             loading="lazy"
             class="w-full h-full object-cover"
             onerror="this.style.display='none';this.nextElementSibling.style.display='flex'">
        <div class="hidden h-28 sm:h-32 w-full items-center justify-center text-slate-300" aria-hidden="true">
            <x-icon name="box" class="h-9 w-9" />
        </div>
    @else
        <div class="flex h-28 sm:h-32 w-full items-center justify-center text-slate-300" aria-hidden="true">
            <x-icon name="box" class="h-9 w-9" />
        </div>
    @endif
</div>
