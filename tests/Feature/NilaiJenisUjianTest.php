<?php

use App\Enums\UserRole;
use App\Models\AbsensiSik;
use App\Models\AnggotaPeriodeSik;
use App\Models\InfrastrukturSik;
use App\Models\Kegiatan;
use App\Models\Kelompok;
use App\Models\PeriodeSik;
use App\Models\Pertemuan;
use App\Models\Santri;
use App\Models\User;

/** @return array<string, mixed> */
function createNilaiUjianFixture(int $jumlahHadir): array
{
    $suffix = fake()->unique()->numerify('######');

    $instructorUser = User::factory()->create(['role' => UserRole::InfrastrukturSik]);
    $instructor = InfrastrukturSik::query()->create([
        'user_id' => $instructorUser->id,
        'nama' => 'Instruktur Nilai Ujian '.$suffix,
        'status' => 'Aktif',
    ]);
    $periode = PeriodeSik::query()->create([
        'nama_periode' => 'Periode Nilai Ujian '.$suffix,
        'tahun' => 2026,
        'tanggal_mulai' => '2026-01-01',
        'tanggal_selesai' => '2026-12-31',
        'status' => 'Aktif',
    ]);
    $kelompok = Kelompok::query()->create([
        'periode_sik_id' => $periode->id,
        'instruktur_id' => $instructor->id,
        'nama_kelompok' => 'Kelompok Nilai Ujian '.$suffix,
        'status' => 'Aktif',
    ]);
    $kegiatan = Kegiatan::query()->create([
        'periode_sik_id' => $periode->id,
        'kelompok_id' => $kelompok->id,
        'nama_kegiatan' => 'Kegiatan Nilai Ujian '.$suffix,
        'jenis_kegiatan' => 'Kelas',
        'status' => 'Aktif',
    ]);
    $santri = Santri::query()->create([
        'nomor_induk' => 'NJU-'.$suffix,
        'nama' => 'Santri Nilai Ujian '.$suffix,
        'jenis_kelamin' => 'Laki-laki',
        'status' => 'Aktif',
    ]);
    $anggota = AnggotaPeriodeSik::query()->create([
        'santri_id' => $santri->id,
        'periode_sik_id' => $periode->id,
        'kelompok_id' => $kelompok->id,
        'status' => 'Aktif',
    ]);

    for ($pertemuanKe = 1; $pertemuanKe <= 20; $pertemuanKe++) {
        $pertemuan = Pertemuan::query()->create([
            'kegiatan_id' => $kegiatan->id,
            'pertemuan_ke' => $pertemuanKe,
            'tanggal' => now()->startOfYear()->addDays($pertemuanKe - 1)->toDateString(),
            'status' => 'Terlaksana',
        ]);

        AbsensiSik::query()->create([
            'anggota_periode_sik_id' => $anggota->id,
            'pertemuan_id' => $pertemuan->id,
            'metode_absensi' => 'Manual',
            'status' => $pertemuanKe <= $jumlahHadir ? 'Hadir' : 'Alpha',
        ]);
    }

    return compact(
        'suffix',
        'instructorUser',
        'instructor',
        'periode',
        'kelompok',
        'kegiatan',
        'santri',
        'anggota'
    );
}

/** @param array<string, mixed> $fixture
 * @param  array<string, mixed>  $overrides
 */
function nilaiUjianPayload(array $fixture, array $overrides = []): array
{
    return array_merge([
        'santri_id' => $fixture['santri']->id,
        'jenis_nilai' => 'Ujian',
        'semester' => '1',
        'tahun_ajaran' => '2026/2027',
        'nilai' => 88,
        'keterangan' => 'Ujian akhir',
    ], $overrides);
}

test('halaman nilai tidak lagi menampilkan pilihan jenis nilai manual', function () {
    $fixture = createNilaiUjianFixture(17);

    $this->actingAs($fixture['instructorUser'])
        ->get(route('nilai.index'))
        ->assertOk()
        ->assertSee('Kelayakan Ujian Santri')
        ->assertDontSee('Jenis nilai')
        ->assertDontSee('<option value="Ujian"', false)
        ->assertDontSee('<option value="Harian"', false)
        ->assertDontSee('Harian');
});

test('nilai ujian pada kehadiran tepat 85 persen berhasil disimpan', function () {
    $fixture = createNilaiUjianFixture(17);

    $this->actingAs($fixture['instructorUser'])
        ->post(route('nilai.store'), nilaiUjianPayload($fixture))
        ->assertRedirect(route('nilai.index'))
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('nilai', [
        'santri_id' => $fixture['santri']->id,
        'jenis_nilai' => 'Ujian',
        'nilai' => 88,
        'keterangan' => 'Ujian akhir',
    ]);
});

test('nilai default adalah ujian ketika jenis nilai tidak dikirim', function () {
    $fixture = createNilaiUjianFixture(17);
    $payload = nilaiUjianPayload($fixture);
    unset($payload['jenis_nilai']);

    $this->actingAs($fixture['instructorUser'])
        ->post(route('nilai.store'), $payload)
        ->assertRedirect(route('nilai.index'))
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('nilai', [
        'santri_id' => $fixture['santri']->id,
        'jenis_nilai' => 'Ujian',
        'nilai' => 88,
    ]);
});

test('request manual dengan jenis nilai harian ditolak backend', function () {
    $fixture = createNilaiUjianFixture(17);

    $this->actingAs($fixture['instructorUser'])
        ->post(route('nilai.store'), nilaiUjianPayload($fixture, [
            'jenis_nilai' => 'Harian',
        ]))
        ->assertSessionHasErrors('jenis_nilai');

    $this->assertDatabaseMissing('nilai', [
        'santri_id' => $fixture['santri']->id,
        'jenis_nilai' => 'Harian',
    ]);
});

test('nilai ujian ditolak bila kehadiran di bawah ambang 85 persen', function () {
    $fixture = createNilaiUjianFixture(16);

    $this->actingAs($fixture['instructorUser'])
        ->post(route('nilai.store'), nilaiUjianPayload($fixture))
        ->assertSessionHasErrors('jenis_nilai');

    $this->assertDatabaseMissing('nilai', [
        'santri_id' => $fixture['santri']->id,
        'jenis_nilai' => 'Ujian',
    ]);
});
