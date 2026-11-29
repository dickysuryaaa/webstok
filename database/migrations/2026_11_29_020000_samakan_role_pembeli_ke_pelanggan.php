<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Enum sementara memuat kedua nilai agar data bisa dipindahkan.
        DB::statement("
            ALTER TABLE users
            MODIFY role ENUM('pemilik', 'pekerja', 'pelanggan', 'pembeli')
            NOT NULL DEFAULT 'pekerja'
        ");

        DB::table('users')->where('role', 'pembeli')->update(['role' => 'pelanggan']);

        DB::statement("
            ALTER TABLE users
            MODIFY role ENUM('pemilik', 'pekerja', 'pelanggan')
            NOT NULL DEFAULT 'pekerja'
        ");
    }

    public function down(): void
    {
        // Tidak dikembalikan ke 'pembeli': nama role resmi adalah 'pelanggan'.
    }
};
