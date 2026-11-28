<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Kolom gambar sudah dibuat oleh 2026_11_28_120320_add_gambar_to_produk_table.
    // Migrasi ini dibuat di branch lain, jadi dibuat aman agar tidak membuat kolom ganda.
    public function up(): void
    {
        if (Schema::hasColumn('produk', 'gambar')) {
            return;
        }

        Schema::table('produk', function (Blueprint $table) {
            $table->string('gambar')
                ->nullable()
                ->after('harga_jual');
        });
    }

    public function down(): void
    {
        // Kolom dimiliki migrasi 120320; down di sana yang menghapusnya.
    }
};
