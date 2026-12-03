@php
    $label = [
        'menunggu_pembayaran' => 'Menunggu pembayaran',
        'dibayar' => 'Dibayar',
        'dibatalkan' => 'Dibatalkan',
        'perlu_penanganan' => 'Sedang ditangani toko',
    ];
    $warna = [
        'dibayar' => 'bg-emerald-100 text-emerald-800',
        'dibatalkan' => 'bg-rose-100 text-rose-800',
        'menunggu_pembayaran' => 'bg-amber-100 text-amber-800',
        'perlu_penanganan' => 'bg-slate-100 text-slate-700',
    ];
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="min-w-0">
            <h2 class="font-bold text-xl text-slate-900 leading-tight">Riwayat Pemesanan</h2>
            <p class="mt-0.5 text-sm text-slate-500">Daftar pesanan Anda, dari yang terbaru.</p>
        </div>
    </x-slot>

    <script>
        window.riwayatPesanan = function () {
            return {
                csrf: document.querySelector('meta[name="csrf-token"]').content,
                base: @js(url('/pembeli/pesanan')),
                pesan: {},
                async cek(kode) {
                    this.pesan[kode] = 'Memeriksa...';
                    const r = await fetch(this.base + '/' + kode + '/verifikasi', {
                        method: 'POST',
                        headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrf },
                    });
                    const d = await r.json().catch(() => ({}));
                    this.pesan[kode] = d.message || 'Status belum dapat diperiksa.';
                    if (d.status_pesanan && d.status_pesanan !== 'menunggu_pembayaran') {
                        setTimeout(() => location.reload(), 1200);
                    }
                },
            };
        };
    </script>

    <div class="py-6" x-data="riwayatPesanan()">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4">

            @forelse ($pesanan as $p)
                <div class="rounded-xl border border-slate-200 bg-white p-5 space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <div class="font-mono text-xs text-slate-500">{{ $p->kode_pesanan }}</div>
                            <div class="text-sm text-slate-500">{{ $p->created_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</div>
                        </div>
                        <span class="rounded-full px-3 py-1 text-xs font-semibold {{ $warna[$p->status_pesanan] ?? 'bg-slate-100 text-slate-700' }}">
                            {{ $label[$p->status_pesanan] ?? $p->status_pesanan }}
                        </span>
                    </div>

                    <ul class="text-sm text-slate-700 space-y-1">
                        @foreach ($p->detailPesanan as $d)
                            <li class="flex justify-between gap-3">
                                <span>{{ $d->nama_produk }} x {{ $d->jumlah }}</span>
                                <span class="tabular-nums">Rp {{ number_format($d->subtotal, 0, ',', '.') }}</span>
                            </li>
                        @endforeach
                    </ul>

                    <div class="flex justify-between border-t border-slate-100 pt-3 font-semibold text-slate-900">
                        <span>Total</span>
                        <span class="tabular-nums">Rp {{ number_format($p->total_harga, 0, ',', '.') }}</span>
                    </div>

                    @if ($p->status_pesanan === 'menunggu_pembayaran')
                        <div class="space-y-2">
                            @if ($p->qr_url)
                                <img src="{{ $p->qr_url }}" alt="QR pembayaran" class="h-48 w-48">
                            @endif
                            <p class="text-sm font-medium text-amber-700">Bayar sebelum {{ $p->batasBayar()->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB (batas pembayaran 24 jam). Setelah itu pesanan dibatalkan otomatis.</p>
                            <button type="button" @click="cek(@js($p->kode_pesanan))"
                                    class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">
                                Periksa status pembayaran
                            </button>
                            <p class="text-sm text-slate-600" x-text="pesan[@js($p->kode_pesanan)]"></p>
                        </div>
                    @elseif ($p->status_pesanan === 'perlu_penanganan')
                        <p class="text-sm text-red-700">Pembayaran Anda sudah diterima, tetapi pesanan perlu dicek toko. Kami akan menghubungi Anda.</p>
                    @endif
                </div>
            @empty
                <div class="rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center text-slate-500">
                    Belum ada pesanan.
                    <a href="{{ route('dashboard') }}" class="text-emerald-700 underline">Lihat katalog</a>
                </div>
            @endforelse

            {{ $pesanan->links() }}
        </div>
    </div>
</x-app-layout>
