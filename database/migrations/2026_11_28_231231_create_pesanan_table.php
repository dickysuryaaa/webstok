
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pesanan', function (Blueprint $table) {
            $table->id();

            $table->string('kode_pesanan')->unique();

            $table->foreignId('user_id')
                ->constrained('users')
                ->restrictOnDelete();

            $table->unsignedBigInteger('total_harga');

            $table->string('status_pesanan')
                ->default('menunggu_pembayaran');

            $table->string('status_pembayaran')
                ->default('pending');

            // Identitas transaksi dari Midtrans
            $table->string('midtrans_order_id')->nullable()->unique();
            $table->text('snap_token')->nullable();
            $table->text('snap_url')->nullable();

            // Waktu pembayaran dan pengurangan stok
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('stok_dikurangi_at')->nullable();
            $table->timestamp('expired_at')->nullable();

            $table->timestamps();

            $table->index('status_pembayaran');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pesanan');
    }
};
