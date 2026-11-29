@php
    $warna = [
        'menunggu_pembayaran' => 'bg-amber-50 text-amber-700 ring-amber-600/20',
        'dibayar' => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
        'dibatalkan' => 'bg-slate-100 text-slate-600 ring-slate-500/20',
        'perlu_penanganan' => 'bg-red-50 text-red-700 ring-red-600/20',
    ];
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="min-w-0">
            <h2 class="font-bold text-xl text-slate-900 leading-tight">Pesanan Online</h2>
            <p class="mt-0.5 text-sm text-slate-500">Pesanan yang dibuat pelanggan lewat checkout QR.</p>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4">

            @if ($perluPenanganan > 0)
                <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                    Ada <strong>{{ $perluPenanganan }}</strong> pesanan yang perlu penanganan: pembayaran sudah masuk,
                    tetapi stok tidak mencukupi atau pesanan sudah dibatalkan. Hubungi pelanggan atau kembalikan dana
                    lewat dashboard Midtrans.
                </div>
            @endif

            <form method="GET" class="flex flex-wrap items-center gap-2">
                <label for="status" class="text-sm text-slate-600">Status</label>
                <select id="status" name="status" onchange="this.form.submit()"
                        class="rounded-lg border-slate-300 text-sm">
                    <option value="">Semua</option>
                    @foreach ($daftarStatus as $kode => $label)
                        <option value="{{ $kode }}" @selected($status === $kode)>{{ $label }}</option>
                    @endforeach
                </select>
            </form>

            <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                <table class="min-w-full text-sm">
                    <thead class="bg-slate-50 text-left text-slate-600">
                        <tr>
                            <th class="px-4 py-3 font-semibold">Kode</th>
                            <th class="px-4 py-3 font-semibold">Pelanggan</th>
                            <th class="px-4 py-3 font-semibold">Barang</th>
                            <th class="px-4 py-3 font-semibold text-right">Total</th>
                            <th class="px-4 py-3 font-semibold">Status</th>
                            <th class="px-4 py-3 font-semibold">Dibuat</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($pesanan as $p)
                            <tr>
                                <td class="px-4 py-3 font-mono text-xs">{{ $p->kode_pesanan }}</td>
                                <td class="px-4 py-3">{{ $p->user->name ?? '-' }}</td>
                                <td class="px-4 py-3">
                                    @foreach ($p->detailPesanan as $d)
                                        <div>{{ $d->nama_produk }} x {{ $d->jumlah }}</div>
                                    @endforeach
                                </td>
                                <td class="px-4 py-3 text-right tabular-nums">Rp {{ number_format($p->total_harga, 0, ',', '.') }}</td>
                                <td class="px-4 py-3">
                                    <span class="inline-block rounded-full px-2 py-0.5 text-xs font-semibold ring-1 ring-inset {{ $warna[$p->status_pesanan] ?? 'bg-slate-100 text-slate-600 ring-slate-500/20' }}">
                                        {{ $daftarStatus[$p->status_pesanan] ?? $p->status_pesanan }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap text-slate-500">{{ $p->created_at->format('d/m/Y H:i') }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-4 py-10 text-center text-slate-500">Belum ada pesanan online.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{ $pesanan->links() }}
        </div>
    </div>
</x-app-layout>
