<?php

use App\Enums\UserRole;
use App\Models\AbsensiSik;
use App\Models\AnggotaPeriodeSik;
use App\Models\InfrastrukturSik;
use App\Models\Kegiatan;
use App\Models\Kelompok;
use App\Models\MataPelajaran;
use App\Models\Nilai;
use App\Models\PeriodeSik;
use App\Models\Pertemuan;
use App\Models\Santri;
use App\Models\User;

function createNilaiFixture(): array
{
    $suffix = fake()->unique()->numerify('######');

    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $instructorUser = User::factory()->create(['role' => UserRole::InfrastrukturSik]);
    $instructor = InfrastrukturSik::query()->create([
        'user_id' => $instructorUser->id,
        'nama' => 'Instruktur Nilai '.$suffix,
        'status' => 'Aktif',
    ]);
    $otherInstructorUser = User::factory()->create(['role' => UserRole::InfrastrukturSik]);
    $otherInstructor = InfrastrukturSik::query()->create([
        'user_id' => $otherInstructorUser->id,
        'nama' => 'Instruktur Lain '.$suffix,
        'status' => 'Aktif',
    ]);

    $period = PeriodeSik::query()->create([
        'nama_periode' => 'Periode Nilai '.$suffix,
        'tahun' => 2026,
        'tanggal_mulai' => '2026-01-01',
        'tanggal_selesai' => '2026-12-31',
        'status' => 'Aktif',
    ]);
    $group = Kelompok::query()->create([
        'periode_sik_id' => $period->id,
        'instruktur_id' => $instructor->id,
        'nama_kelompok' => 'Kelompok Nilai '.$suffix,
        'status' => 'Aktif',
    ]);
    $otherGroup = Kelompok::query()->create([
        'periode_sik_id' => $period->id,
        'instruktur_id' => $otherInstructor->id,
        'nama_kelompok' => 'Kelompok Lain '.$suffix,
        'status' => 'Aktif',
    ]);
    $kegiatan = Kegiatan::query()->create([
        'periode_sik_id' => $period->id,
        'kelompok_id' => $group->id,
        'nama_kegiatan' => 'Kegiatan Nilai '.$suffix,
        'jenis_kegiatan' => 'Kelas',
        'status' => 'Aktif',
    ]);

    $santri = Santri::query()->create([
        'nomor_induk' => 'NIL-'.$suffix,
        'nama' => 'Santri Nilai '.$suffix,
        'jenis_kelamin' => 'Laki-laki',
        'status' => 'Aktif',
    ]);
    $otherSantri = Santri::query()->create([
        'nomor_induk' => 'NIL-O-'.$suffix,
        'nama' => 'Santri Lain '.$suffix,
        'jenis_kelamin' => 'Perempuan',
        'status' => 'Aktif',
    ]);

    $anggota = AnggotaPeriodeSik::query()->create([
        'santri_id' => $santri->id,
        'periode_sik_id' => $period->id,
        'kelompok_id' => $group->id,
        'status' => 'Aktif',
    ]);

    $pertemuan = Pertemuan::query()->create([
        'kegiatan_id' => $kegiatan->id,
        'pertemuan_ke' => 1,
        'tanggal' => '2026-01-01',
        'status' => 'Terlaksana',
        'kelompok_host_id' => $group->id,
    ]);

    AbsensiSik::query()->create([
        'anggota_periode_sik_id' => $anggota->id,
        'pertemuan_id' => $pertemuan->id,
        'metode_absensi' => 'Manual',
        'status' => 'Hadir',
    ]);

    AnggotaPeriodeSik::query()->create([
        'santri_id' => $otherSantri->id,
        'periode_sik_id' => $period->id,
        'kelompok_id' => $otherGroup->id,
        'status' => 'Aktif',
    ]);

    $activeMapel = MataPelajaran::query()->create([
        'kode_mapel' => 'MTA-'.$suffix,
        'nama_mapel' => 'Mapel Aktif '.$suffix,
        'sks' => 2,
        'semester' => 1,
        'status' => true,
    ]);
    $legacyMapel = MataPelajaran::query()->create([
        'kode_mapel' => 'MTL-'.$suffix,
        'nama_mapel' => 'Mapel Lama '.$suffix,
        'sks' => 2,
        'semester' => 2,
        'status' => false,
    ]);

    // Baris historis non-ujian: tetap tersimpan, tidak ikut alur nilai ujian.
    $legacyNilai = Nilai::query()->create([
        'santri_id' => $santri->id,
        'mata_pelajaran_id' => $legacyMapel->id,
        'infrastruktur_sik_id' => $instructor->id,
        'semester' => '2',
        'tahun_ajaran' => '2026',
        'nilai' => 80,
        'jenis_nilai' => 'Harian',
    ]);

    return compact(
        'admin',
        'instructorUser',
        'instructor',
        'otherInstructorUser',
        'otherInstructor',
        'period',
        'group',
        'otherGroup',
        'santri',
        'otherSantri',
        'kegiatan',
        'activeMapel',
        'legacyMapel',
        'legacyNilai'
    );
}

/** @return array<string, mixed> */
function nilaiPayload(array $fixture, array $overrides = []): array
{
    return array_merge([
        'santri_id' => $fixture['santri']->id,
        'jenis_nilai' => 'Ujian',
        'semester' => '1',
        'tahun_ajaran' => '2026',
        'nilai' => 92,
        'keterangan' => 'Nilai audit',
    ], $overrides);
}

test('instruktur menyimpan nilai ujian kelompoknya lalu admin membaca catatan yang sama', function () {
    $fixture = createNilaiFixture();

    $this->actingAs($fixture['instructorUser'])
        ->post(route('nilai.store'), nilaiPayload($fixture))
        ->assertRedirect(route('nilai.index'))
        ->assertSessionHas('success');

    $nilai = Nilai::query()
        ->where('santri_id', $fixture['santri']->id)
        ->where('jenis_nilai', 'Ujian')
        ->firstOrFail();

    $this->assertDatabaseHas('nilai', [
        'id' => $nilai->id,
        'infrastruktur_sik_id' => $fixture['instructor']->id,
        'jenis_nilai' => 'Ujian',
        'nilai' => 92,
    ]);

    $this->actingAs($fixture['admin'])
        ->get(route('nilai.index', ['q' => $fixture['santri']->nama]))
        ->assertOk()
        ->assertSee($fixture['santri']->nama)
        ->assertSee('92,00')
        ->assertViewHas('nilai', fn ($paginator): bool => $paginator->getCollection()
            ->pluck('id')
            ->all() === [$nilai->id]);
});

test('perubahan nilai ujian instruktur langsung tampil pada halaman admin', function () {
    $fixture = createNilaiFixture();

    $this->actingAs($fixture['instructorUser'])
        ->post(route('nilai.store'), nilaiPayload($fixture));

    $nilai = Nilai::query()
        ->where('santri_id', $fixture['santri']->id)
        ->where('jenis_nilai', 'Ujian')
        ->firstOrFail();

    $this->actingAs($fixture['instructorUser'])
        ->put(route('nilai.update', $nilai), nilaiPayload($fixture, ['nilai' => 97]))
        ->assertRedirect(route('nilai.index'))
        ->assertSessionHas('success');

    $this->actingAs($fixture['admin'])
        ->get(route('nilai.index', ['q' => $fixture['santri']->nama]))
        ->assertOk()
        ->assertSee('97,00')
        ->assertDontSee('92,00');
});

test('instruktur tidak dapat menilai santri kelompok lain atau nilai milik instruktur lain', function () {
    $fixture = createNilaiFixture();
    $otherNilai = Nilai::query()->create([
        'santri_id' => $fixture['otherSantri']->id,
        'mata_pelajaran_id' => $fixture['activeMapel']->id,
        'infrastruktur_sik_id' => $fixture['otherInstructor']->id,
        'jenis_nilai' => 'Ujian',
        'semester' => '1',
        'tahun_ajaran' => '2026',
        'nilai' => 70,
    ]);

    $this->actingAs($fixture['instructorUser'])
        ->post(route('nilai.store'), nilaiPayload($fixture, [
            'santri_id' => $fixture['otherSantri']->id,
            'semester' => '2',
        ]))
        ->assertForbidden();
    $this->assertDatabaseMissing('nilai', [
        'santri_id' => $fixture['otherSantri']->id,
        'nilai' => 92,
    ]);

    $this->actingAs($fixture['instructorUser'])
        ->put(route('nilai.update', $otherNilai), nilaiPayload($fixture, [
            'santri_id' => $fixture['otherSantri']->id,
            'nilai' => 95,
        ]))
        ->assertForbidden();
    $this->assertDatabaseHas('nilai', [
        'id' => $otherNilai->id,
        'nilai' => 70,
        'infrastruktur_sik_id' => $fixture['otherInstructor']->id,
    ]);
});

test('nilai lama non-ujian tetap tersimpan tetapi tidak tampil pada alur nilai ujian', function () {
    $fixture = createNilaiFixture();

    $this->actingAs($fixture['instructorUser'])
        ->get(route('nilai.index'))
        ->assertOk()
        ->assertDontSee($fixture['legacyMapel']->nama_mapel);

    $this->actingAs($fixture['admin'])
        ->get(route('nilai.index'))
        ->assertOk()
        ->assertDontSee($fixture['legacyMapel']->nama_mapel)
        ->assertDontSee($fixture['santri']->nama);

    $this->actingAs($fixture['instructorUser'])
        ->put(route('nilai.update', $fixture['legacyNilai']), nilaiPayload($fixture, [
            'semester' => '2',
            'nilai' => 85,
        ]))
        ->assertForbidden();

    $this->assertDatabaseHas('nilai', [
        'id' => $fixture['legacyNilai']->id,
        'mata_pelajaran_id' => $fixture['legacyMapel']->id,
        'jenis_nilai' => 'Harian',
        'nilai' => 80,
    ]);
});

test('nilai ujian memakai satu master mata pelajaran khusus ujian tanpa duplikasi', function () {
    $fixture = createNilaiFixture();
    $jumlahMapelAwal = MataPelajaran::query()->count();

    $this->actingAs($fixture['instructorUser'])
        ->post(route('nilai.store'), nilaiPayload($fixture, ['semester' => '1']))
        ->assertRedirect(route('nilai.index'))
        ->assertSessionHasNoErrors();

    $this->post(route('nilai.store'), nilaiPayload($fixture, ['semester' => '3', 'nilai' => 95]))
        ->assertRedirect(route('nilai.index'))
        ->assertSessionHasNoErrors();

    expect(MataPelajaran::query()->count())->toBe($jumlahMapelAwal + 1);

    $mapelUjian = MataPelajaran::query()->where('nama_mapel', 'Nilai Ujian')->firstOrFail();

    expect(Nilai::query()
        ->where('santri_id', $fixture['santri']->id)
        ->where('jenis_nilai', 'Ujian')
        ->where('mata_pelajaran_id', $mapelUjian->id)
        ->count())->toBe(2);
});

test('nilai ujian ganda untuk semester dan tahun ajaran yang sama ditolak', function () {
    $fixture = createNilaiFixture();

    $this->actingAs($fixture['instructorUser'])
        ->post(route('nilai.store'), nilaiPayload($fixture))
        ->assertRedirect(route('nilai.index'));

    $this->post(route('nilai.store'), nilaiPayload($fixture))
        ->assertSessionHasErrors('jenis_nilai');

    expect(Nilai::query()
        ->where('santri_id', $fixture['santri']->id)
        ->where('jenis_nilai', 'Ujian')
        ->count())->toBe(1);
});

test('nilai di luar rentang 0 sampai 100 ditolak', function (float $nilai) {
    $fixture = createNilaiFixture();

    $this->actingAs($fixture['instructorUser'])
        ->post(route('nilai.store'), nilaiPayload($fixture, ['nilai' => $nilai]))
        ->assertSessionHasErrors('nilai');

    $this->assertDatabaseMissing('nilai', [
        'santri_id' => $fixture['santri']->id,
        'jenis_nilai' => 'Ujian',
    ]);
})->with([
    'negatif' => [-1],
    'lebih dari 100' => [101],
]);

test('admin dapat memfilter daftar nilai ujian berdasarkan kelompok dan nama santri', function () {
    $fixture = createNilaiFixture();
    $suffix = fake()->unique()->numerify('######');
    Nilai::query()->create([
        'santri_id' => $fixture['santri']->id,
        'mata_pelajaran_id' => $fixture['activeMapel']->id,
        'infrastruktur_sik_id' => $fixture['instructor']->id,
        'jenis_nilai' => 'Ujian',
        'semester' => '1',
        'tahun_ajaran' => '2026',
        'nilai' => 91,
    ]);
    Nilai::query()->create([
        'santri_id' => $fixture['otherSantri']->id,
        'mata_pelajaran_id' => $fixture['activeMapel']->id,
        'infrastruktur_sik_id' => $fixture['otherInstructor']->id,
        'jenis_nilai' => 'Ujian',
        'semester' => '1',
        'tahun_ajaran' => '2026',
        'nilai' => 77,
    ]);

    $this->actingAs($fixture['admin'])
        ->get(route('nilai.index', [
            'kelompok_id' => $fixture['group']->id,
            'q' => $fixture['santri']->nama,
        ]))
        ->assertOk()
        ->assertSee($fixture['santri']->nama)
        ->assertSee('91,00')
        ->assertDontSee($fixture['otherSantri']->nama)
        ->assertViewHas('nilai', fn ($paginator): bool => $paginator->getCollection()
            ->pluck('santri_id')
            ->unique()
            ->all() === [$fixture['santri']->id]);

    $this->get(route('nilai.index', ['periode_sik_id' => 999999]))
        ->assertSessionHasErrors('periode_sik_id');

    $periodeLain = PeriodeSik::query()->create([
        'nama_periode' => 'Periode Filter Nilai '.$suffix,
        'tahun' => 2026,
        'tanggal_mulai' => '2026-01-01',
        'tanggal_selesai' => '2026-12-31',
        'status' => 'Aktif',
    ]);

    $this->get(route('nilai.index', [
        'periode_sik_id' => $periodeLain->id,
        'kelompok_id' => $fixture['group']->id,
    ]))
        ->assertOk()
        ->assertViewHas('nilai', fn ($paginator): bool => $paginator->isEmpty());
});

test('peran tanpa akses ditolak pada halaman dan penyimpanan nilai', function (UserRole $role) {
    $fixture = createNilaiFixture();
    $user = User::factory()->create(['role' => $role]);

    $this->actingAs($user)
        ->get(route('nilai.index'))
        ->assertForbidden();

    $this->post(route('nilai.store'), nilaiPayload($fixture))
        ->assertForbidden();
})->with([
    'santri' => [UserRole::Santri],
    'ka lab mutu' => [UserRole::KaLabMutu],
]);

test('admin dapat membaca nilai ujian tetapi tidak dapat menulisnya', function () {
    $fixture = createNilaiFixture();
    $nilai = Nilai::query()->create([
        'santri_id' => $fixture['santri']->id,
        'mata_pelajaran_id' => $fixture['activeMapel']->id,
        'infrastruktur_sik_id' => $fixture['instructor']->id,
        'jenis_nilai' => 'Ujian',
        'semester' => '1',
        'tahun_ajaran' => '2026',
        'nilai' => 88,
    ]);

    $this->actingAs($fixture['admin'])
        ->get(route('nilai.index'))
        ->assertOk()
        ->assertSee($fixture['santri']->nama)
        ->assertSee('88,00');

    $this->post(route('nilai.store'), nilaiPayload($fixture))
        ->assertForbidden();

    $this->put(route('nilai.update', $nilai), nilaiPayload($fixture, ['nilai' => 90]))
        ->assertForbidden();
});

test('admin melihat tombol Rekap Nilai Santri pada halaman Data Santri', function () {
    $fixture = createNilaiFixture();

    $this->actingAs($fixture['admin'])
        ->get(route('santris.index'))
        ->assertOk()
        ->assertSee('Rekap Nilai Santri')
        ->assertSee(route('nilai.index'));
});

test('halaman rekap nilai admin hanya menampilkan statistik dan kolom nilai ujian', function () {
    $fixture = createNilaiFixture();

    $this->actingAs($fixture['admin'])
        ->get(route('nilai.index'))
        ->assertOk()
        ->assertSee('Total Catatan Nilai')
        ->assertSee('Santri Dinilai')
        ->assertSee('Rata-rata Nilai')
        ->assertDontSee('>Materi<', false)
        ->assertSee('Nilai Ujian')
        ->assertSee('Instruktur');

    $this->get(route('nilai.index', ['q' => 'Tidak Ada Santri Ini']))
        ->assertOk()
        ->assertSee('Belum ada nilai ujian yang sesuai dengan filter.');
});

test('statistik admin hanya menghitung nilai ujian yang valid', function () {
    $fixture = createNilaiFixture();
    Nilai::query()->create([
        'santri_id' => $fixture['santri']->id,
        'mata_pelajaran_id' => $fixture['activeMapel']->id,
        'infrastruktur_sik_id' => $fixture['instructor']->id,
        'jenis_nilai' => 'Ujian',
        'semester' => '1',
        'tahun_ajaran' => '2026',
        'nilai' => 90,
    ]);

    $this->actingAs($fixture['admin'])
        ->get(route('nilai.index'))
        ->assertOk()
        ->assertViewHas('summary', fn (array $summary): bool => $summary['total_nilai'] === 1
            && $summary['total_santri'] === 1
            && $summary['rata_rata'] === 90.0);
});
