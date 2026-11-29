<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Pesanan extends Model
{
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
}