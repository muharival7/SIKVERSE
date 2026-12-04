<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kegiatan', function (Blueprint $table) {
            // Sebelumnya enum('Kelas','Aula'); kini menyimpan kode ruang belajar.
            // Nilai lama tidak diubah: 'Kelas' dan 'Aula' tetap tersimpan apa adanya.
            $table->string('jenis_kegiatan', 50)->change();
        });
    }

    public function down(): void
    {
        $menyimpanRuangBelajar = DB::table('kegiatan')
            ->whereNotIn('jenis_kegiatan', ['Kelas', 'Aula'])
            ->exists();

        if ($menyimpanRuangBelajar) {
            throw new RuntimeException(
                'Rollback dihentikan: kegiatan sudah menyimpan kode ruang belajar. '
                .'Ubah data secara manual sebelum mengembalikan kolom ke enum.'
            );
        }

        Schema::table('kegiatan', function (Blueprint $table) {
            $table->enum('jenis_kegiatan', ['Kelas', 'Aula'])->change();
        });
    }
};
