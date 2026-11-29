
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("
            ALTER TABLE users
            MODIFY role ENUM('pemilik', 'pekerja', 'pelanggan', 'pembeli')
            NOT NULL DEFAULT 'pekerja'
        ");
    }

    public function down(): void
    {
        DB::statement("
            ALTER TABLE users
            MODIFY role ENUM('pemilik', 'pekerja', 'pelanggan')
            NOT NULL DEFAULT 'pekerja'
        ");
    }
};
