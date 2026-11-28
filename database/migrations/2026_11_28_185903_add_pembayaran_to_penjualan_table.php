<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('penjualan', function (Blueprint $table) {
            // Mengelompokkan beberapa barang dalam satu pembelian. Kosong untuk data lama.
            $table->string('kode_transaksi', 30)->nullable()->index()->after('id');

            // 'tunai' atau 'online'. Data lama dianggap tunai.
            $table->string('metode_pembayaran', 10)->default('tunai')->after('keuntungan');

            // 'menunggu', 'lunas', atau 'gagal'. Data lama dianggap lunas.
            $table->string('status_pembayaran', 10)->default('lunas')->after('metode_pembayaran');
        });
    }

    public function down(): void
    {
        Schema::table('penjualan', function (Blueprint $table) {
            $table->dropIndex(['kode_transaksi']);
            $table->dropColumn(['kode_transaksi', 'metode_pembayaran', 'status_pembayaran']);
        });
    }
};