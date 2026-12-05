<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pertemuan', function (Blueprint $table) {
            // Ruang belajar kini dikelola per pertemuan.
            $table->string('ruang_belajar', 50)->nullable();
        });

        // Kolom lama pada kegiatan dipertahankan sebagai data historis. Nilai
        // dibuat nullable agar kegiatan baru dapat dibuat tanpa memilih ruang
        // di halaman Kelola Kegiatan. Baris lama tidak diubah.
        Schema::table('kegiatan', function (Blueprint $table) {
            $table->string('jenis_kegiatan', 50)->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::table('kegiatan')->whereNull('jenis_kegiatan')->exists()) {
            throw new RuntimeException(
                'Rollback dihentikan: sebagian kegiatan belum memiliki jenis_kegiatan. '
                .'Lengkapi data tersebut sebelum mengembalikan kolom menjadi NOT NULL.'
            );
        }

        Schema::table('kegiatan', function (Blueprint $table) {
            $table->string('jenis_kegiatan', 50)->nullable(false)->change();
        });

        Schema::table('pertemuan', function (Blueprint $table) {
            $table->dropColumn('ruang_belajar');
        });
    }
};
