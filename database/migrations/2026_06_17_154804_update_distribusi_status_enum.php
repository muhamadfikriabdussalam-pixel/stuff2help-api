<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE distribusi DROP CONSTRAINT IF EXISTS distribusi_status_check');
            DB::table('distribusi')->where('status', 'Terkirim')->update(['status' => 'Menunggu Verifikasi']);
            DB::statement("ALTER TABLE distribusi ADD CONSTRAINT distribusi_status_check CHECK (status IN ('Menunggu Driver', 'Driver Ditugaskan', 'Dalam Penjemputan', 'Dalam Pengiriman', 'Menunggu Verifikasi', 'Selesai', 'Dibatalkan'))");
            DB::statement("ALTER TABLE distribusi ALTER COLUMN status SET DEFAULT 'Menunggu Driver'");
        } else {
            DB::table('distribusi')->where('status', 'Terkirim')->update(['status' => 'Menunggu Verifikasi']);
            Schema::table('distribusi', function (Blueprint $table) {
                $table->string('status', 50)->default('Menunggu Driver')->change();
            });
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE distribusi DROP CONSTRAINT IF EXISTS distribusi_status_check');
        }
    }
};