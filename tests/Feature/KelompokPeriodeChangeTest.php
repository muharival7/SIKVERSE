<?php

use App\Enums\UserRole;
use App\Models\AbsensiSik;
use App\Models\AnggotaPeriodeSik;
use App\Models\InfrastrukturSik;
use App\Models\Kegiatan;
use App\Models\Kelompok;
use App\Models\KelulusanSik;
use App\Models\MataPelajaran;
use App\Models\Nilai;
use App\Models\PeriodeSik;
use App\Models\Pertemuan;
use App\Models\RekapKehadiranSik;
use App\Models\Santri;
use App\Models\SertifikatSik;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

function kelompokPeriodeFixture(): array
{
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $instruktur = InfrastrukturSik::query()->create([
        'user_id' => User::factory()->create(['role' => UserRole::InfrastrukturSik])->id,
        'nama' => 'Instruktur Kelompok',
        'status' => 'Aktif',
    ]);
    $periodeA = PeriodeSik::query()->create([
        'nama_periode' => 'Periode A',
        'tahun' => 2026,
        'tanggal_mulai' => '2026-01-01',
        'tanggal_selesai' => '2026-06-30',
        'status' => 'Aktif',
    ]);
    $periodeB = PeriodeSik::query()->create([
        'nama_periode' => 'Periode B',
        'tahun' => 2026,
        'tanggal_mulai' => '2026-07-01',
        'tanggal_selesai' => '2026-12-31',
        'status' => 'Persiapan',
    ]);
    $kelompok = Kelompok::query()->create([
        'periode_sik_id' => $periodeA->id,
        'instruktur_id' => $instruktur->id,
        'nama_kelompok' => 'Kelompok Uji',
        'status' => 'Aktif',
    ]);

    return compact('admin', 'instruktur', 'periodeA', 'periodeB', 'kelompok');
}

test('kelompok tanpa data turunan dapat dipindahkan periodenya', function () {
    $fixture = kelompokPeriodeFixture();

    $response = $this->actingAs($fixture['admin'])->put(route('kelompok.update', $fixture['kelompok']), [
        'periode_sik_id' => $fixture['periodeB']->id,
        'instruktur_id' => $fixture['instruktur']->id,
        'nama_kelompok' => 'Kelompok Uji',
        'keterangan' => null,
        'status' => 'Aktif',
    ]);

    $response->assertRedirect(route('kelompok.index'));
    expect($fixture['kelompok']->fresh()->periode_sik_id)->toBe($fixture['periodeB']->id);
});

test('kelompok dengan data turunan tidak dapat dipindahkan periodenya', function () {
    $fixture = kelompokPeriodeFixture();
    $santri = Santri::query()->create(['nama' => 'Santri Uji', 'nomor_induk' => 'NIM-KLP-1', 'status' => 'Aktif']);
    $anggota = AnggotaPeriodeSik::query()->create([
        'santri_id' => $santri->id,
        'periode_sik_id' => $fixture['periodeA']->id,
        'kelompok_id' => $fixture['kelompok']->id,
        'status' => 'Aktif',
    ]);

    $this->actingAs($fixture['admin'])->put(route('kelompok.update', $fixture['kelompok']), [
        'periode_sik_id' => $fixture['periodeB']->id,
        'instruktur_id' => $fixture['instruktur']->id,
        'nama_kelompok' => 'Kelompok Uji',
        'status' => 'Aktif',
    ])->assertSessionHasErrors('periode_sik_id');

    expect($fixture['kelompok']->fresh()->periode_sik_id)->toBe($fixture['periodeA']->id);

    $kegiatan = Kegiatan::query()->create([
        'periode_sik_id' => $fixture['periodeA']->id,
        'kelompok_id' => $fixture['kelompok']->id,
        'nama_kegiatan' => 'Kegiatan Uji',
        'jenis_kegiatan' => 'Reguler',
        'status' => 'Aktif',
    ]);
    $pertemuan = Pertemuan::query()->create([
        'kegiatan_id' => $kegiatan->id,
        'pertemuan_ke' => 1,
        'tanggal' => '2026-02-01',
        'status' => 'Terlaksana',
        'kelompok_host_id' => $fixture['kelompok']->id,
    ]);
    AbsensiSik::query()->create([
        'anggota_periode_sik_id' => $anggota->id,
        'pertemuan_id' => $pertemuan->id,
        'status' => 'Hadir',
    ]);
    RekapKehadiranSik::query()->create([
        'anggota_periode_sik_id' => $anggota->id,
        'kegiatan_id' => $kegiatan->id,
        'total_pertemuan' => 1,
        'jumlah_hadir' => 1,
        'jumlah_izin' => 0,
        'jumlah_sakit' => 0,
        'jumlah_alpha' => 0,
        'jumlah_tidak_lengkap' => 0,
        'persentase_kehadiran' => 100,
        'status_kehadiran' => 'Memenuhi',
    ]);
    $nilaiPayload = [
        'santri_id' => $santri->id,
        'semester' => 'Ganjil',
        'tahun_ajaran' => '2026/2027',
        'nilai' => 90,
        'keterangan' => 'Uji',
    ];
    if (Schema::hasColumn('nilai', 'anggota_periode_sik_id')) {
        $nilaiPayload['anggota_periode_sik_id'] = $anggota->id;
    }
    if (Schema::hasColumn('nilai', 'kegiatan_id')) {
        $nilaiPayload['kegiatan_id'] = $kegiatan->id;
    }
    if (Schema::hasColumn('nilai', 'jenis_nilai')) {
        $nilaiPayload['jenis_nilai'] = 'Ujian';
    }
    if (Schema::hasColumn('nilai', 'mata_pelajaran_id')) {
        $mataPelajaran = MataPelajaran::query()->create([
            'kode_mapel' => 'KLP-'.$fixture['kelompok']->id,
            'nama_mapel' => 'Mata Pelajaran Kelompok '.$fixture['kelompok']->id,
            'sks' => 1,
            'semester' => 1,
            'status' => true,
        ]);
        $nilaiPayload['mata_pelajaran_id'] = $mataPelajaran->id;
    }
    if (Schema::hasColumn('nilai', 'infrastruktur_sik_id')) {
        $nilaiPayload['infrastruktur_sik_id'] = $fixture['instruktur']->id;
    }
    Nilai::query()->create($nilaiPayload);
    $kelulusan = KelulusanSik::query()->create([
        'anggota_periode_sik_id' => $anggota->id,
        'status' => 'Lulus',
        'tanggal_kelulusan' => '2026-06-01',
        'keterangan' => 'Uji',
    ]);
    SertifikatSik::query()->create([
        'kelulusan_sik_id' => $kelulusan->id,
        'nomor_sertifikat' => 'SERT-001',
        'file_sertifikat' => 'sertifikat/sik/sert-001.pdf',
        'tanggal_terbit' => '2026-06-02',
        'keterangan' => 'Uji',
    ]);

    $response = $this->actingAs($fixture['admin'])->from(route('kelompok.edit', $fixture['kelompok']))
        ->put(route('kelompok.update', $fixture['kelompok']), [
            'periode_sik_id' => $fixture['periodeB']->id,
            'instruktur_id' => $fixture['instruktur']->id,
            'nama_kelompok' => 'Kelompok Uji',
            'status' => 'Aktif',
        ]);

    $response->assertRedirect(route('kelompok.edit', $fixture['kelompok']));
    $response->assertSessionHasErrors(['periode_sik_id']);
    expect($fixture['kelompok']->fresh()->periode_sik_id)->toBe($fixture['periodeA']->id);
});

test('perubahan periode kelompok ditolak jika periode tujuan tidak valid dan unique constraint tetap terjaga', function () {
    $fixture = kelompokPeriodeFixture();
    Kelompok::query()->create([
        'periode_sik_id' => $fixture['periodeB']->id,
        'instruktur_id' => $fixture['instruktur']->id,
        'nama_kelompok' => 'Kelompok Uji',
        'status' => 'Aktif',
    ]);

    $this->actingAs($fixture['admin'])->put(route('kelompok.update', $fixture['kelompok']), [
        'periode_sik_id' => 999999,
        'instruktur_id' => $fixture['instruktur']->id,
        'nama_kelompok' => 'Kelompok Uji',
        'status' => 'Aktif',
    ])->assertSessionHasErrors('periode_sik_id');

    $this->actingAs($fixture['admin'])->put(route('kelompok.update', $fixture['kelompok']), [
        'periode_sik_id' => $fixture['periodeB']->id,
        'instruktur_id' => $fixture['instruktur']->id,
        'nama_kelompok' => 'Kelompok Uji',
        'status' => 'Aktif',
    ])->assertSessionHasErrors('nama_kelompok');
});
test('sertifikat milik kelompok lain tidak memblokir perubahan periode kelompok target', function () {
    $fixture = kelompokPeriodeFixture();

    $kelompokLain = Kelompok::query()->create([
        'periode_sik_id' => $fixture['periodeA']->id,
        'instruktur_id' => $fixture['instruktur']->id,
        'nama_kelompok' => 'Kelompok Lain',
        'status' => 'Aktif',
    ]);
    $santriLain = Santri::query()->create(['nama' => 'Santri Lain', 'nomor_induk' => 'NIM-KLP-2', 'status' => 'Aktif']);
    $anggotaLain = AnggotaPeriodeSik::query()->create([
        'santri_id' => $santriLain->id,
        'periode_sik_id' => $fixture['periodeA']->id,
        'kelompok_id' => $kelompokLain->id,
        'status' => 'Aktif',
    ]);
    $kelulusanLain = KelulusanSik::query()->create([
        'anggota_periode_sik_id' => $anggotaLain->id,
        'status' => 'Lulus',
        'tanggal_kelulusan' => '2026-06-01',
        'keterangan' => 'Uji lain',
    ]);
    SertifikatSik::query()->create([
        'kelulusan_sik_id' => $kelulusanLain->id,
        'nomor_sertifikat' => 'SERT-002',
        'file_sertifikat' => 'sertifikat/sik/sert-002.pdf',
        'tanggal_terbit' => '2026-06-02',
        'keterangan' => 'Uji lain',
    ]);

    $response = $this->actingAs($fixture['admin'])->put(route('kelompok.update', $fixture['kelompok']), [
        'periode_sik_id' => $fixture['periodeB']->id,
        'instruktur_id' => $fixture['instruktur']->id,
        'nama_kelompok' => 'Kelompok Uji',
        'status' => 'Aktif',
    ]);

    $response->assertRedirect(route('kelompok.index'));
    expect($fixture['kelompok']->fresh()->periode_sik_id)->toBe($fixture['periodeB']->id)
        ->and($kelompokLain->fresh()->periode_sik_id)->toBe($fixture['periodeA']->id);
});

test('kelompok dengan kelulusan tidak dapat berpindah periode dan menampilkan error field periode', function () {
    $fixture = kelompokPeriodeFixture();
    $santri = Santri::query()->create(['nama' => 'Santri Kelulusan', 'nomor_induk' => 'NIM-KLP-3', 'status' => 'Aktif']);
    $anggota = AnggotaPeriodeSik::query()->create([
        'santri_id' => $santri->id,
        'periode_sik_id' => $fixture['periodeA']->id,
        'kelompok_id' => $fixture['kelompok']->id,
        'status' => 'Aktif',
    ]);
    KelulusanSik::query()->create([
        'anggota_periode_sik_id' => $anggota->id,
        'status' => 'Lulus',
        'tanggal_kelulusan' => '2026-06-01',
        'keterangan' => 'Uji kelulusan',
    ]);

    $response = $this->actingAs($fixture['admin'])->from(route('kelompok.edit', $fixture['kelompok']))
        ->put(route('kelompok.update', $fixture['kelompok']), [
            'periode_sik_id' => $fixture['periodeB']->id,
            'instruktur_id' => $fixture['instruktur']->id,
            'nama_kelompok' => 'Kelompok Uji',
            'status' => 'Aktif',
        ]);

    $response->assertRedirect(route('kelompok.edit', $fixture['kelompok']));
    $response->assertSessionHasErrors(['periode_sik_id']);
    expect($fixture['kelompok']->fresh()->periode_sik_id)->toBe($fixture['periodeA']->id);
});
