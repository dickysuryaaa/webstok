@use('App\Support\Rupiah')

<x-app-layout>
    <x-slot name="header">
        <div class="min-w-0">
            <h2 class="font-bold text-xl text-slate-900 leading-tight">Pembayaran QR</h2>
            <p class="mt-0.5 text-xs text-slate-500 break-all">{{ $kode }}</p>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="max-w-xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4"
             x-data="{
                status: @js($status),
                galat: false,
                urlStatus: @js(route('penjualan.qr.status', $kode)),
                mulai() { if (this.status === 'menunggu') { this.periksa(); } },
                async periksa() {
                    try {
                        const r = await fetch(this.urlStatus, {
                            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                            credentials: 'same-origin'
                        });
                        if (!r.ok) { throw new Error('http'); }
                        const d = await r.json();
                        this.galat = d.status === 'galat';
                        if (!this.galat) { this.status = d.status; }
                    } catch (e) {
                        this.galat = true;
                    }
                    if (this.status === 'menunggu') { setTimeout(() => this.periksa(), 4000); }
                }
             }"
             x-init="mulai()">

            {{-- Ringkasan pesanan --}}
            <x-card class="p-5">
                <div class="flex items-baseline justify-between gap-2">
                    <span class="font-semibold text-slate-800">Total Bayar</span>
                    <span class="text-2xl font-bold tabular-nums text-emerald-700">{{ Rupiah::format($total) }}</span>
                </div>

                <ul class="mt-3 divide-y divide-slate-100 text-sm">
                    @foreach ($baris as $j)
                        <li class="flex items-baseline justify-between gap-3 py-2">
                            <span class="min-w-0 break-words text-slate-800">
                                {{ $j->produk->nama_produk }}
                                <span class="text-slate-500 tabular-nums">x {{ $j->jumlah }}</span>
                            </span>
                            <span class="shrink-0 tabular-nums text-slate-700">{{ Rupiah::format($j->total_harga) }}</span>
                        </li>
                    @endforeach
                </ul>
            </x-card>

            {{-- Status pembayaran --}}
            <x-card class="p-5 text-center">
                {{-- Menunggu --}}
                <div x-show="status === 'menunggu'" x-cloak class="space-y-3">
                    @if ($qrUrl)
                        <img src="{{ $qrUrl }}" alt="Kode QR pembayaran"
                             class="mx-auto h-64 w-64 max-w-full rounded-lg border border-slate-200 bg-white p-2">
                        <p class="text-sm text-slate-600">
                            Minta pembeli memindai QR ini dengan GoPay atau aplikasi pembayaran yang mendukung QRIS.
                        </p>
                    @else
                        <div class="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-800">
                            QR di halaman ini sudah kedaluwarsa, tetapi halaman tetap memeriksa pembayaran.
                            Kalau pembeli belum membayar, kembali ke kasir dan buat pesanan baru.
                        </div>
                    @endif

                    <p class="flex items-center justify-center gap-2 text-sm font-medium text-slate-700">
                        <span class="h-2 w-2 animate-pulse rounded-full bg-amber-500"></span>
                        Menunggu pembayaran...
                    </p>
                    <p x-show="galat" x-cloak class="text-xs text-amber-700">
                        Status belum bisa diperiksa, mencoba lagi...
                    </p>
                </div>

                {{-- Lunas --}}
                <div x-show="status === 'lunas'" x-cloak class="space-y-3">
                    <div class="rounded-lg border border-emerald-300 bg-emerald-50 p-4 text-emerald-800" role="status">
                        <p class="font-semibold">Pembayaran berhasil.</p>
                        <p class="mt-1 text-sm">Penjualan tercatat dan stok sudah diperbarui.</p>
                    </div>
                    <a href="{{ route('penjualan.index') }}"
                       class="inline-flex w-full items-center justify-center min-h-[48px] rounded-lg bg-emerald-600 font-semibold text-white hover:bg-emerald-700">
                        Penjualan baru
                    </a>
                </div>

                {{-- Stok habis saat pembayaran masuk --}}
                <div x-show="status === 'stok_habis'" x-cloak class="space-y-3">
                    <div class="rounded-lg border border-rose-300 bg-rose-50 p-4 text-rose-800" role="alert">
                        <p class="font-semibold">Pembayaran masuk, tetapi stok ada yang habis.</p>
                        <p class="mt-1 text-sm">
                            Penjualan tidak dicatat dan stok tidak berubah. Kembalikan uang pembeli secara manual
                            (kode: {{ $kode }}).
                        </p>
                    </div>
                    <a href="{{ route('penjualan.index') }}"
                       class="inline-flex w-full items-center justify-center min-h-[48px] rounded-lg border border-slate-300 font-semibold text-slate-700 hover:bg-slate-50">
                        Kembali ke kasir
                    </a>
                </div>

                {{-- Gagal atau kedaluwarsa --}}
                <div x-show="status === 'gagal'" x-cloak class="space-y-3">
                    <div class="rounded-lg border border-rose-300 bg-rose-50 p-4 text-rose-800" role="alert">
                        <p class="font-semibold">Pembayaran gagal atau kedaluwarsa.</p>
                        <p class="mt-1 text-sm">Tidak ada stok yang berubah. Buat pesanan baru dari halaman kasir.</p>
                    </div>
                    <a href="{{ route('penjualan.index') }}"
                       class="inline-flex w-full items-center justify-center min-h-[48px] rounded-lg border border-slate-300 font-semibold text-slate-700 hover:bg-slate-50">
                        Kembali ke kasir
                    </a>
                </div>
            </x-card>

            <p x-show="status === 'menunggu'" x-cloak class="text-center text-xs text-slate-500">
                Halaman ini bisa ditinggalkan. Pesanan yang belum dibayar tetap ada di daftar penjualan hari ini
                dengan tombol &ldquo;Lanjutkan pembayaran&rdquo;.
            </p>
        </div>
    </div>
</x-app-layout>