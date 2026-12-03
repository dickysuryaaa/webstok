@use('App\Support\Rupiah')

@php
    $ambang = (int) config('toko.stok_menipis', 5);

    // Kalau server menolak, keranjang dikembalikan dari input sebelumnya.
    $keranjangAwal = collect(old('items', []))
        ->map(fn ($i) => ['id' => (int) ($i['produk_id'] ?? 0), 'jumlah' => (int) ($i['jumlah'] ?? 1)])
        ->filter(fn ($i) => $i['id'] > 0)
        ->values();

    $pesanKeranjang = collect($errors->get('keranjang'))
        ->merge($errors->get('items'))
        ->merge(collect($errors->get('items.*'))->flatten())
        ->unique()
        ->values();
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="min-w-0">
            <h2 class="font-bold text-xl text-slate-900 leading-tight">Penjualan</h2>
            <p class="mt-0.5 text-sm text-slate-500">Pilih produk, tambahkan ke keranjang, lalu simpan sekali.</p>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6"
             @pageshow.window="kirim = false"
             x-data="{
                produk: @js($pilihan),
                keranjang: @js($keranjangAwal),
                kataKunci: '',
                rusak: {},
                selectedId: null,
                jumlah: 1,
                kirim: false,
                ambang: {{ $ambang }},
                rp(n) { return 'Rp ' + new Intl.NumberFormat('id-ID').format(n); },
                cari(id) { return this.produk.find(p => p.id === id) ?? null; },
                get terpilih() { return this.cari(this.selectedId); },
                get hasil() {
                    const k = this.kataKunci.trim().toLowerCase();
                    return this.produk.filter(p => k === '' || p.nama.toLowerCase().includes(k));
                },
                qtyKeranjang(id) { const k = this.keranjang.find(i => i.id === id); return k ? k.jumlah : 0; },
                sisa(p) { return p ? p.stok - this.qtyKeranjang(p.id) : 0; },
                pilih(p) {
                    if (this.sisa(p) < 1) { return; }
                    this.selectedId = p.id; this.jumlah = 1;
                    this.$nextTick(() => this.$refs.panel.scrollIntoView({ behavior: 'smooth', block: 'center' }));
                },
                get n() { const j = parseInt(this.jumlah, 10); return Number.isFinite(j) ? j : 0; },
                get sisaTerpilih() { return this.sisa(this.terpilih); },
                tambah() { if (this.terpilih) { this.jumlah = Math.min(this.n + 1, Math.max(this.sisaTerpilih, 1)); } },
                kurang() { this.jumlah = Math.max(this.n - 1, 1); },
                get lebih() { return this.terpilih && this.n > this.sisaTerpilih; },
                get valid() { return this.terpilih && this.n >= 1 && !this.lebih; },
                masukkan() {
                    if (!this.valid) { return; }
                    const k = this.keranjang.find(i => i.id === this.selectedId);
                    if (k) { k.jumlah += this.n; } else { this.keranjang.push({ id: this.selectedId, jumlah: this.n }); }
                    this.selectedId = null; this.jumlah = 1;
                },
                tambahItem(it) { const p = this.cari(it.id); if (p && it.jumlah < p.stok) { it.jumlah++; } },
                kurangItem(it) { if (it.jumlah > 1) { it.jumlah--; } },
                hapusItem(id) { this.keranjang = this.keranjang.filter(i => i.id !== id); },
                kosongkan() { this.keranjang = []; },
                get total() {
                    return this.keranjang.reduce((s, i) => { const p = this.cari(i.id); return s + (p ? p.harga * i.jumlah : 0); }, 0);
                },
                get jumlahBarang() { return this.keranjang.reduce((s, i) => s + i.jumlah, 0); }
             }">

            {{-- Katalog produk --}}
            <section>
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between mb-3">
                    <h3 class="font-semibold text-slate-800">Pilih Produk</h3>
                    <input type="search" x-model="kataKunci" placeholder="Cari nama produk" autocomplete="off"
                           class="block w-full sm:w-72 min-h-[44px] border-slate-300 focus:border-emerald-500 focus:ring-emerald-500 rounded-lg shadow-sm">
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3">
                    <template x-for="p in hasil" :key="p.id">
                        <button type="button" @click="pilih(p)" :disabled="sisa(p) < 1"
                                class="relative min-w-0 text-left rounded-xl border bg-white p-2 shadow-sm min-h-[44px] focus:outline-none focus:ring-2 focus:ring-emerald-500"
                                :class="(selectedId === p.id ? 'border-emerald-600 ring-2 ring-emerald-600' : 'border-slate-200')
                                    + (sisa(p) < 1 ? ' opacity-50 cursor-not-allowed' : ' hover:border-emerald-400 active:bg-emerald-50')">
                            <span x-show="selectedId === p.id" x-cloak class="absolute right-3 top-3 z-10 rounded-full bg-white text-emerald-600">
                                <x-icon name="check" class="h-5 w-5" />
                            </span>
                            <span class="flex h-36 sm:h-40 w-full items-center justify-center overflow-hidden rounded-lg bg-slate-50 p-2">
                                <img x-show="p.gambar && !rusak[p.id]" x-cloak :src="p.gambar" :alt="p.nama" loading="lazy"
                                     x-on:error="rusak[p.id] = true" class="max-h-full max-w-full object-contain">
                                <span x-show="!p.gambar || rusak[p.id]" class="flex items-center justify-center text-slate-300" aria-hidden="true">
                                    <svg class="h-9 w-9" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M20.25 7.5l-.625 10.632a2.25 2.25 0 01-2.247 2.118H6.622a2.25 2.25 0 01-2.247-2.118L3.75 7.5M10 11.25h4M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125z"/></svg>
                                </span>
                            </span>
                            <span class="mt-2 block text-sm font-semibold leading-snug text-slate-900 line-clamp-2 break-words" x-text="p.nama"></span>
                            <span class="mt-1 block text-sm text-slate-700 tabular-nums" x-text="p.harga_teks"></span>
                            <span class="mt-2 inline-block rounded-full px-2 py-0.5 text-xs font-semibold tabular-nums ring-1 ring-inset"
                                  :class="p.stok === 0 ? 'bg-rose-50 text-rose-700 ring-rose-600/20' : (p.stok <= ambang ? 'bg-amber-50 text-amber-800 ring-amber-500/30' : 'bg-emerald-50 text-emerald-700 ring-emerald-600/20')"
                                  x-text="p.stok === 0 ? 'Habis' : 'Stok ' + p.stok"></span>
                            <span x-show="qtyKeranjang(p.id) > 0" x-cloak
                                  class="mt-2 block text-xs font-semibold text-emerald-700 tabular-nums"
                                  x-text="'Di keranjang: ' + qtyKeranjang(p.id)"></span>
                        </button>
                    </template>
                </div>
                <p x-show="hasil.length === 0" x-cloak class="mt-3 text-sm text-slate-500">Produk tidak ditemukan.</p>
            </section>

            <div class="grid gap-6 lg:grid-cols-2 lg:items-start">
                {{-- Panel: atur jumlah lalu tambah ke keranjang --}}
                <div x-ref="panel" class="bg-white border border-slate-200/80 shadow-sm rounded-xl p-4 sm:p-6">
                    <p x-show="!terpilih" class="text-sm text-slate-500">Ketuk salah satu produk di atas untuk menambahkannya ke keranjang.</p>

                    <div class="space-y-4" x-show="terpilih" x-cloak>
                        <div>
                            <div class="font-semibold text-slate-900 break-words" x-text="terpilih?.nama"></div>
                            <div class="text-sm text-slate-600 tabular-nums">
                                Bisa ditambah <span x-text="sisaTerpilih"></span> item &middot; <span x-text="terpilih?.harga_teks"></span> / item
                            </div>
                        </div>

                        <div>
                            <x-input-label for="jumlah" value="Jumlah" />
                            <div class="mt-1 flex items-stretch gap-2">
                                <button type="button" @click="kurang()" :disabled="n <= 1" aria-label="Kurangi jumlah"
                                        class="inline-flex h-12 w-12 shrink-0 items-center justify-center rounded-lg border border-slate-300 bg-white text-slate-700 hover:bg-slate-50 disabled:opacity-40">
                                    <x-icon name="minus" class="h-5 w-5" />
                                </button>
                                <input id="jumlah" type="number" inputmode="numeric" min="1" step="1" x-model="jumlah"
                                       @keydown.enter.prevent="masukkan()"
                                       class="block w-full min-w-0 min-h-[48px] text-center text-lg font-semibold tabular-nums border-slate-300 focus:border-emerald-500 focus:ring-emerald-500 rounded-lg shadow-sm"
                                       :class="lebih ? 'border-rose-400 text-rose-700' : ''">
                                <button type="button" @click="tambah()" :disabled="terpilih && n >= sisaTerpilih" aria-label="Tambah jumlah"
                                        class="inline-flex h-12 w-12 shrink-0 items-center justify-center rounded-lg border border-emerald-600 bg-emerald-600 text-white hover:bg-emerald-700 disabled:opacity-40">
                                    <x-icon name="plus" class="h-5 w-5" />
                                </button>
                            </div>
                            <p x-show="lebih" x-cloak class="mt-2 flex items-center gap-2 text-sm font-medium text-rose-600">
                                <x-icon name="alert" class="h-5 w-5" /> Jumlah melebihi stok yang tersedia.
                            </p>
                        </div>

                        <div class="flex items-baseline justify-between gap-2 rounded-xl bg-slate-50 border border-slate-200 p-4">
                            <span class="font-semibold text-slate-800">Subtotal</span>
                            <span class="text-xl font-bold tabular-nums" :class="valid ? 'text-emerald-700' : 'text-slate-400'"
                                  x-text="terpilih && n > 0 ? rp(n * terpilih.harga) : 'Rp 0'"></span>
                        </div>

                        <button type="button" @click="masukkan()" :disabled="!valid"
                                class="inline-flex w-full items-center justify-center gap-2 min-h-[48px] rounded-lg border border-emerald-600 bg-white font-semibold text-emerald-700 hover:bg-emerald-50 focus:outline-none focus:ring-2 focus:ring-emerald-500 focus:ring-offset-2 disabled:cursor-not-allowed disabled:border-slate-300 disabled:text-slate-400">
                            <x-icon name="plus" class="h-5 w-5" /> Tambah ke Keranjang
                        </button>
                    </div>
                </div>

                {{-- Keranjang --}}
                <div class="bg-white border border-slate-200/80 shadow-sm rounded-xl p-4 sm:p-6">
                    <div class="flex items-center justify-between gap-2 mb-3">
                        <h3 class="font-semibold text-slate-800">
                            Keranjang
                            <span class="text-sm font-normal text-slate-500 tabular-nums" x-show="keranjang.length > 0" x-cloak
                                  x-text="'(' + jumlahBarang + ' item)'"></span>
                        </h3>
                        <button type="button" x-show="keranjang.length > 0" x-cloak @click="kosongkan()"
                                class="min-h-[44px] px-2 text-sm font-semibold text-rose-600 hover:text-rose-700">Kosongkan</button>
                    </div>

                    @if ($pesanKeranjang->isNotEmpty())
                        <div class="mb-3 rounded-lg border border-rose-200 bg-rose-50 p-3 text-sm text-rose-700 space-y-1" role="alert">
                            @foreach ($pesanKeranjang as $pesan)
                                <p>{{ $pesan }}</p>
                            @endforeach
                        </div>
                    @endif

                    <p x-show="keranjang.length === 0" class="text-sm text-slate-500">Keranjang masih kosong.</p>

                    <form method="POST" action="{{ route('penjualan.keranjang') }}" class="space-y-4"
                          @submit="setTimeout(() => kirim = true, 50)">
                        @csrf

                        <ul class="divide-y divide-slate-100" x-show="keranjang.length > 0" x-cloak>
                            <template x-for="(it, i) in keranjang" :key="it.id">
                                <li class="py-3">
                                    <input type="hidden" :name="'items[' + i + '][produk_id]'" :value="it.id">
                                    <input type="hidden" :name="'items[' + i + '][jumlah]'" :value="it.jumlah">

                                    <div class="flex items-start justify-between gap-3">
                                        <div class="min-w-0">
                                            <div class="font-medium text-slate-900 break-words" x-text="cari(it.id)?.nama ?? 'Produk tidak ditemukan'"></div>
                                            <div class="text-xs text-slate-500 tabular-nums" x-text="(cari(it.id)?.harga_teks ?? '-') + ' / item'"></div>
                                        </div>
                                        <div class="shrink-0 font-semibold text-slate-900 tabular-nums"
                                             x-text="rp((cari(it.id)?.harga ?? 0) * it.jumlah)"></div>
                                    </div>

                                    <div class="mt-2 flex items-center justify-between gap-2">
                                        <div class="flex items-center gap-1">
                                            <button type="button" @click="kurangItem(it)" :disabled="it.jumlah <= 1" aria-label="Kurangi jumlah"
                                                    class="inline-flex h-11 w-11 items-center justify-center rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-50 disabled:opacity-40">
                                                <x-icon name="minus" class="h-4 w-4" />
                                            </button>
                                            <span class="inline-flex h-11 min-w-[3rem] items-center justify-center font-semibold tabular-nums" x-text="it.jumlah"></span>
                                            <button type="button" @click="tambahItem(it)" :disabled="!cari(it.id) || it.jumlah >= cari(it.id).stok" aria-label="Tambah jumlah"
                                                    class="inline-flex h-11 w-11 items-center justify-center rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-50 disabled:opacity-40">
                                                <x-icon name="plus" class="h-4 w-4" />
                                            </button>
                                        </div>
                                        <button type="button" @click="hapusItem(it.id)" aria-label="Hapus dari keranjang"
                                                class="inline-flex h-11 w-11 items-center justify-center rounded-lg text-slate-500 hover:bg-rose-50 hover:text-rose-600">
                                            <x-icon name="trash" class="h-5 w-5" />
                                        </button>
                                    </div>
                                </li>
                            </template>
                        </ul>

                        <div class="flex items-baseline justify-between gap-2 rounded-xl bg-slate-50 border border-slate-200 p-4">
                            <span class="font-semibold text-slate-800">Total Bayar</span>
                            <span class="text-xl font-bold tabular-nums" :class="keranjang.length > 0 ? 'text-emerald-700' : 'text-slate-400'"
                                  x-text="rp(total)"></span>
                        </div>

                        <div class="grid gap-2 sm:grid-cols-2">
                            {{-- Tunai: memakai alamat form (penjualan.keranjang) --}}
                            <button type="submit" :disabled="keranjang.length === 0 || kirim"
                                    class="inline-flex w-full items-center justify-center gap-2 min-h-[52px] rounded-lg bg-emerald-600 font-semibold text-white shadow-sm hover:bg-emerald-700 focus:outline-none focus:ring-2 focus:ring-emerald-500 focus:ring-offset-2 disabled:cursor-not-allowed disabled:bg-slate-300">
                                <x-icon name="check" /> Simpan Penjualan (Tunai)
                            </button>

                            {{-- QR: formaction mengalihkan form yang sama ke alamat pembayaran QR --}}
                            <button type="submit" formaction="{{ route('penjualan.qr.buat') }}" :disabled="keranjang.length === 0 || kirim"
                                    class="inline-flex w-full items-center justify-center gap-2 min-h-[52px] rounded-lg border border-emerald-600 bg-white font-semibold text-emerald-700 hover:bg-emerald-50 focus:outline-none focus:ring-2 focus:ring-emerald-500 focus:ring-offset-2 disabled:cursor-not-allowed disabled:border-slate-300 disabled:text-slate-400">
                                <x-icon name="receipt" class="h-5 w-5" /> Bayar dengan QR
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            {{-- Daftar penjualan hari ini, dikelompokkan per transaksi --}}
            @php
                // Penjualan lama tanpa kode: setiap baris menjadi kelompok sendiri.
                $transaksi = $hariIni->groupBy(fn ($j) => $j->kode_transaksi ?? 'lama-'.$j->id);
            @endphp
            <section>
                <div class="flex items-center justify-between gap-2 mb-3">
                    <h3 class="font-semibold text-slate-800">Penjualan hari ini ({{ $transaksi->count() }} transaksi)</h3>
                    <span class="text-xs text-slate-500">{{ now()->locale('id')->translatedFormat('d F Y') }}</span>
                </div>

                @if ($transaksi->isEmpty())
                    <x-card class="p-6 flex flex-col items-center gap-2 text-center text-sm text-slate-500">
                        <x-icon name="receipt" class="h-8 w-8 text-slate-300" />
                        Belum ada penjualan hari ini.
                    </x-card>
                @else
                    <ul class="space-y-3">
                        @foreach ($transaksi as $baris)
                            @php
                                $pertama = $baris->first();
                                $statusBayar = $pertama->status_pembayaran ?? 'lunas';
                                $online = ($pertama->metode_pembayaran ?? 'tunai') === 'online';
                            @endphp
                            <li>
                                <x-card class="p-4">
                                    <div class="flex items-start justify-between gap-3">
                                        <div class="min-w-0">
                                            <div class="text-sm font-semibold text-slate-900 tabular-nums">{{ $pertama->tanggal_penjualan->format('H:i') }}</div>
                                            @if ($pertama->kode_transaksi)
                                                <div class="text-xs text-slate-500 break-all">{{ $pertama->kode_transaksi }}</div>
                                            @endif
                                            @if ($online)
                                                <div class="mt-1">
                                                    @if ($statusBayar === 'menunggu')
                                                        <span class="inline-block rounded-full bg-amber-50 px-2 py-0.5 text-xs font-semibold text-amber-800 ring-1 ring-inset ring-amber-500/30">Menunggu pembayaran</span>
                                                    @elseif ($statusBayar === 'gagal')
                                                        <span class="inline-block rounded-full bg-rose-50 px-2 py-0.5 text-xs font-semibold text-rose-700 ring-1 ring-inset ring-rose-600/20">Gagal</span>
                                                    @else
                                                        <span class="inline-block rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/20">QR &middot; Lunas</span>
                                                    @endif
                                                </div>
                                            @endif
                                        </div>
                                        <div class="shrink-0 text-right">
                                            <div class="text-xs text-slate-500">Total</div>
                                            <div class="font-bold tabular-nums {{ $statusBayar === 'gagal' ? 'text-slate-400 line-through' : 'text-slate-900' }}">{{ Rupiah::format($baris->sum('total_harga')) }}</div>
                                        </div>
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

                                    @if ($online && $statusBayar === 'menunggu' && $pertama->kode_transaksi)
                                        <a href="{{ route('penjualan.qr', $pertama->kode_transaksi) }}"
                                           class="mt-3 inline-flex w-full items-center justify-center min-h-[44px] rounded-lg border border-amber-500 bg-amber-50 text-sm font-semibold text-amber-800 hover:bg-amber-100">
                                            Lanjutkan pembayaran
                                        </a>
                                    @endif

                                    @if ($pemilik && $statusBayar === 'lunas')
                                        @php $untung = $baris->sum('keuntungan'); @endphp
                                        <div class="mt-2 flex justify-between gap-3 border-t border-slate-100 pt-2 text-xs">
                                            <span class="text-slate-500">Keuntungan</span>
                                            <span class="tabular-nums font-medium {{ $untung < 0 ? 'text-rose-600' : 'text-emerald-700' }}">{{ Rupiah::format($untung) }}</span>
                                        </div>
                                    @endif
                                </x-card>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>
    </div>
</x-app-layout>