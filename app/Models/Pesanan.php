<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Pesanan extends Model
{
    /** Batas waktu pembayaran sejak pesanan dibuat (jam). */
    public const BATAS_BAYAR_JAM = 24;

    protected $table = 'pesanan';

    protected $fillable = [
        'kode_pesanan',
        'user_id',
        'total_harga',
        'status_pesanan',
        'status_pembayaran',
        'midtrans_order_id',
        'snap_token',
        'snap_url',
        'paid_at',
        'stok_dikurangi_at',
        'expired_at',
        'midtrans_transaction_id',
        'qr_url',
    ];

    public function getRouteKeyName(): string
    {
        return 'kode_pesanan';
    }

    protected function casts(): array
    {
        return [
            'total_harga' => 'integer',
            'paid_at' => 'datetime',
            'stok_dikurangi_at' => 'datetime',
            'expired_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function detailPesanan(): HasMany
    {
        return $this->hasMany(DetailPesanan::class);
    }

    public function batasBayar(): Carbon
    {
        return $this->created_at->copy()->addHours(self::BATAS_BAYAR_JAM);
    }

    public function menungguPembayaran(): bool
    {
        return $this->status_pesanan === 'menunggu_pembayaran';
    }

    /**
     * Membatalkan semua pesanan milik satu akun yang masih menunggu
     * pembayaran dan sudah melewati batas 24 jam. Stok baru dikurangi saat
     * pembayaran berhasil, jadi pesanan ini tidak pernah memotong stok
     * maupun tercatat di penjualan. Jika stok sempat dikurangi, stok
     * dikembalikan di dalam transaksi.
     *
     * @return int jumlah pesanan yang dibatalkan
     */
    public static function batalkanKedaluwarsaMilik(int $userId, ?int $pesananId = null): int
    {
        $kandidat = static::where('user_id', $userId)
            ->where('status_pesanan', 'menunggu_pembayaran')
            ->where('created_at', '<=', now()->subHours(self::BATAS_BAYAR_JAM))
            ->when($pesananId, fn ($q) => $q->whereKey($pesananId))
            ->pluck('id');

        $jumlah = 0;

        foreach ($kandidat as $id) {
            $jumlah += DB::transaction(function () use ($id) {
                $order = static::whereKey($id)->lockForUpdate()->first();

                if (
                    ! $order ||
                    ! $order->menungguPembayaran() ||
                    ! $order->batasBayar()->isPast()
                ) {
                    return 0;
                }

                if ($order->stok_dikurangi_at !== null) {
                    $detail = $order->detailPesanan;
                    $produk = Produk::withTrashed()
                        ->whereIn('id', $detail->pluck('produk_id')->unique()->sort()->values())
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get()
                        ->keyBy('id');

                    foreach ($detail as $item) {
                        $produk->get($item->produk_id)?->increment('stok', $item->jumlah);
                    }

                    $order->stok_dikurangi_at = null;
                }

                $order->status_pesanan = 'dibatalkan';
                $order->status_pembayaran = 'expire';
                $order->expired_at = now();
                $order->save();

                return 1;
            });
        }

        return $jumlah;
    }
}
