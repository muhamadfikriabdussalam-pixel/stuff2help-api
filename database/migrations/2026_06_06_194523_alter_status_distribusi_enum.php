<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            // Hapus CHECK lama sebelum konversi data
            DB::statement("ALTER TABLE distribusi DROP CONSTRAINT IF EXISTS distribusi_status_check");

            // Konversi data lama jika ada
            DB::table('distribusi')->where('status', 'Dijadwalkan')->update(['status' => 'Menunggu Driver']);
            DB::table('distribusi')->where('status', 'Diambil')->update(['status' => 'Dalam Penjemputan']);
            DB::table('distribusi')->where('status', 'Dikirim')->update(['status' => 'Dalam Pengiriman']);

            // Tambah CHECK baru dan perbarui default
            DB::statement("
                ALTER TABLE distribusi
                ADD CONSTRAINT distribusi_status_check
                CHECK (
                    status IN (
                        'Menunggu Driver',
                        'Driver Ditugaskan',
                        'Dalam Penjemputan',
                        'Dalam Pengiriman',
                        'Terkirim',
                        'Selesai',
                        'Dibatalkan'
                    )
                )
            ");
            DB::statement("ALTER TABLE distribusi ALTER COLUMN status SET DEFAULT 'Menunggu Driver'");
        } else {
            Schema::table('distribusi', function (Blueprint $table) {
                $table->string('status', 50)->default('Menunggu Driver')->change();
            });

            DB::table('distribusi')->where('status', 'Dijadwalkan')->update(['status' => 'Menunggu Driver']);
            DB::table('distribusi')->where('status', 'Diambil')->update(['status' => 'Dalam Penjemputan']);
            DB::table('distribusi')->where('status', 'Dikirim')->update(['status' => 'Dalam Pengiriman']);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE distribusi DROP CONSTRAINT IF EXISTS distribusi_status_check");

            DB::table('distribusi')->where('status', 'Menunggu Driver')->update(['status' => 'Dijadwalkan']);
            DB::table('distribusi')->where('status', 'Dalam Penjemputan')->update(['status' => 'Diambil']);
            DB::table('distribusi')->where('status', 'Dalam Pengiriman')->update(['status' => 'Dikirim']);

            DB::statement("
                ALTER TABLE distribusi
                ADD CONSTRAINT distribusi_status_check
                CHECK (
                    status IN (
                        'Dijadwalkan',
                        'Diambil',
                        'Dikirim',
                        'Selesai',
                        'Dibatalkan'
                    )
                )
            ");
            DB::statement("ALTER TABLE distribusi ALTER COLUMN status SET DEFAULT 'Dijadwalkan'");
        } else {
            DB::table('distribusi')->where('status', 'Menunggu Driver')->update(['status' => 'Dijadwalkan']);
            DB::table('distribusi')->where('status', 'Dalam Penjemputan')->update(['status' => 'Diambil']);
            DB::table('distribusi')->where('status', 'Dalam Pengiriman')->update(['status' => 'Dikirim']);

            Schema::table('distribusi', function (Blueprint $table) {
                $table->string('status', 50)->default('Dijadwalkan')->change();
            });
        }
    }
};