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
function createDaftarKehadiranFixture(): array
{
    $suffix = fake()->unique()->numerify('######');

    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $santriUser = User::factory()->create(['role' => UserRole::Santri]);
    $kaLabUser = User::factory()->create(['role' => UserRole::KaLabMutu]);

    $instructorUser = User::factory()->create(['role' => UserRole::InfrastrukturSik]);
    $instructor = InfrastrukturSik::query()->create([
        'user_id' => $instructorUser->id,
        'nama' => 'Instruktur Daftar '.$suffix,
        'status' => 'Aktif',
    ]);

    $periode = PeriodeSik::query()->create([
        'nama_periode' => 'Periode Daftar '.$suffix,
        'tahun' => 2026,
        'tanggal_mulai' => '2026-01-01',
        'tanggal_selesai' => '2026-12-31',
        'status' => 'Aktif',
    ]);
    $periodeLama = PeriodeSik::query()->create([
        'nama_periode' => 'Periode Lama Daftar '.$suffix,
        'tahun' => 2025,
        'tanggal_mulai' => '2025-01-01',
        'tanggal_selesai' => '2025-12-31',
        'status' => 'Selesai',
    ]);

    $groupA = Kelompok::query()->create([
        'periode_sik_id' => $periode->id,
        'instruktur_id' => $instructor->id,
        'nama_kelompok' => 'Kelompok Daftar A '.$suffix,
        'status' => 'Aktif',
    ]);
    $groupB = Kelompok::query()->create([
        'periode_sik_id' => $periode->id,
        'instruktur_id' => $instructor->id,
        'nama_kelompok' => 'Kelompok Daftar B '.$suffix,
        'status' => 'Aktif',
    ]);
    $groupLama = Kelompok::query()->create([
        'periode_sik_id' => $periodeLama->id,
        'instruktur_id' => $instructor->id,
        'nama_kelompok' => 'Kelompok Daftar Lama '.$suffix,
        'status' => 'Aktif',
    ]);

    $createSantri = function (string $nama, string $nim): Santri {
        return Santri::query()->create([
            'nomor_induk' => $nim,
            'nama' => $nama,
            'jenis_kelamin' => 'Laki-laki',
            'status' => 'Aktif',
        ]);
    };

    $santriA = $createSantri('Santri Daftar A '.$suffix, 'DK-A-'.$suffix);
    $santriB = $createSantri('Santri Daftar B '.$suffix, 'DK-B-'.$suffix);
    $santriLama = $createSantri('Santri Daftar Lama '.$suffix, 'DK-L-'.$suffix);

    $createAnggota = function (Santri $santri, PeriodeSik $period, Kelompok $group): AnggotaPeriodeSik {
        return AnggotaPeriodeSik::query()->create([
            'santri_id' => $santri->id,
            'periode_sik_id' => $period->id,
            'kelompok_id' => $group->id,
            'status' => 'Aktif',
        ]);
    };

    $anggotaA = $createAnggota($santriA, $periode, $groupA);
    $anggotaB = $createAnggota($santriB, $periode, $groupB);
    $anggotaLama = $createAnggota($santriLama, $periodeLama, $groupLama);

    $createKegiatan = function (PeriodeSik $period, Kelompok $group, string $nama): Kegiatan {
        return Kegiatan::query()->create([
            'periode_sik_id' => $period->id,
            'kelompok_id' => $group->id,
            'nama_kegiatan' => $nama,
            'jenis_kegiatan' => 'Kelas',
            'status' => 'Aktif',
        ]);
    };

    $kegiatanA1 = $createKegiatan($periode, $groupA, 'Kegiatan Daftar A1 '.$suffix);
    $kegiatanA2 = $createKegiatan($periode, $groupA, 'Kegiatan Daftar A2 '.$suffix);
    $kegiatanLama = $createKegiatan($periodeLama, $groupLama, 'Kegiatan Daftar Lama '.$suffix);

    $createPertemuan = function (
        Kegiatan $kegiatan,
        Kelompok $group,
        int $ke,
        string $status = 'Terlaksana',
        string $tanggal = '2026-11-20'
    ): Pertemuan {
        return Pertemuan::query()->create([
            'kegiatan_id' => $kegiatan->id,
            'pertemuan_ke' => $ke,
            'tanggal' => $tanggal,
            'status' => $status,
            'kelompok_host_id' => $group->id,
        ]);
    };

    $pertemuanHadir = $createPertemuan($kegiatanA1, $groupA, 1);
    $pertemuanIzin = $createPertemuan($kegiatanA1, $groupA, 2, 'Terlaksana', '2026-11-21');
    $pertemuanSakit = $createPertemuan($kegiatanA1, $groupA, 3, 'Terlaksana', '2026-11-22');
    $pertemuanAlpha = $createPertemuan($kegiatanA1, $groupA, 4, 'Terlaksana', '2026-11-23');
    $pertemuanTerjadwal = $createPertemuan($kegiatanA1, $groupA, 5, 'Terjadwal', '2026-11-24');
    $pertemuanKegiatanLain = $createPertemuan($kegiatanA2, $groupA, 1, 'Terlaksana', '2026-11-25');
    $pertemuanLama = $createPertemuan($kegiatanLama, $groupLama, 1, 'Terlaksana', '2025-11-20');

    $createAbsensi = function (AnggotaPeriodeSik $anggota, Pertemuan $pertemuan, string $status): AbsensiSik {
        return AbsensiSik::query()->create([
            'anggota_periode_sik_id' => $anggota->id,
            'pertemuan_id' => $pertemuan->id,
            'metode_absensi' => 'Manual',
            'status' => $status,
        ]);
    };

    $createAbsensi($anggotaA, $pertemuanHadir, 'Hadir');
    $createAbsensi($anggotaA, $pertemuanIzin, 'Izin');
    $absensiSakit = $createAbsensi($anggotaA, $pertemuanSakit, 'Sakit');
    $createAbsensi($anggotaA, $pertemuanAlpha, 'Alpha');
    $createAbsensi($anggotaA, $pertemuanTerjadwal, 'Hadir');
    $createAbsensi($anggotaA, $pertemuanKegiatanLain, 'Hadir');
    $createAbsensi($anggotaLama, $pertemuanLama, 'Hadir');

    return compact(
        'suffix',
        'admin',
        'santriUser',
        'kaLabUser',
        'instructorUser',
        'instructor',
        'periode',
        'periodeLama',
        'groupA',
        'groupB',
        'groupLama',
        'santriA',
        'santriB',
        'santriLama',
        'anggotaA',
        'anggotaB',
        'anggotaLama',
        'kegiatanA1',
        'kegiatanA2',
        'kegiatanLama',
        'pertemuanHadir',
        'absensiSakit'
    );
}

test('daftar kehadiran menampilkan satu baris per santri meskipun memiliki banyak catatan absensi', function () {
    $fixture = createDaftarKehadiranFixture();

    $this->actingAs($fixture['admin'])
        ->get(route('absensi-sik.index', [
            'periode_sik_id' => $fixture['periode']->id,
            'kelompok_id' => [$fixture['groupA']->id],
        ]))
        ->assertOk()
        ->assertViewHas('daftarKehadiran', function ($paginator) use ($fixture): bool {
            return $paginator->total() === 1
                && $paginator->getCollection()->pluck('id')->all() === [$fixture['anggotaA']->id];
        })
        ->assertViewHas('totalPertemuan', fn (array $totals): bool => ($totals[$fixture['anggotaA']->id] ?? null) === 5);
});

test('total pertemuan hanya menghitung pertemuan Terlaksana dari seluruh kegiatan anggota', function () {
    $fixture = createDaftarKehadiranFixture();

    $this->actingAs($fixture['instructorUser'])
        ->get(route('absensi-sik.detail', $fixture['anggotaA']->id))
        ->assertOk()
        ->assertSee($fixture['kegiatanA1']->nama_kegiatan)
        ->assertSee($fixture['kegiatanA2']->nama_kegiatan)
        ->assertViewHas('metric', function (array $metric): bool {
            return $metric['total_pertemuan'] === 5
                && $metric['jumlah_hadir'] === 2;
        });
});

test('detail menampilkan setiap status dan persentase sesuai aturan rekap', function () {
    $fixture = createDaftarKehadiranFixture();

    $this->actingAs($fixture['instructorUser'])
        ->get(route('absensi-sik.detail', $fixture['anggotaA']->id))
        ->assertOk()
        ->assertSee('Detail Kehadiran — '.$fixture['santriA']->nama)
        ->assertSee('Hadir')
        ->assertSee('Izin')
        ->assertSee('Sakit')
        ->assertSee('Alpha')
        ->assertSee('40%')
        ->assertViewHas('metric', function (array $metric): bool {
            return $metric['total_pertemuan'] === 5
                && $metric['jumlah_hadir'] === 2
                && $metric['jumlah_izin'] === 1
                && $metric['jumlah_sakit'] === 1
                && $metric['jumlah_alpha'] === 1
                && (float) $metric['persentase'] === 40.0;
        });
});

test('detail menampilkan pesan kosong jika santri belum memiliki riwayat absensi', function () {
    $fixture = createDaftarKehadiranFixture();

    $this->actingAs($fixture['admin'])
        ->get(route('absensi-sik.detail', $fixture['anggotaB']->id))
        ->assertOk()
        ->assertSee('Belum ada riwayat absensi untuk santri ini.')
        ->assertViewHas('riwayat', fn ($riwayat): bool => $riwayat->isEmpty())
        ->assertViewHas('metric', fn (array $metric): bool => $metric['total_pertemuan'] === 0
            && $metric['tersedia'] === false);
});

test('filter periode dan kelompok tidak mencampur anggota dari periode lain', function () {
    $fixture = createDaftarKehadiranFixture();

    $this->actingAs($fixture['admin'])
        ->get(route('absensi-sik.index', [
            'periode_sik_id' => $fixture['periode']->id,
            'kelompok_id' => [$fixture['groupA']->id],
        ]))
        ->assertOk()
        ->assertViewHas('daftarKehadiran', fn ($paginator): bool => $paginator->getCollection()
            ->pluck('id')
            ->all() === [$fixture['anggotaA']->id]);

    $this->get(route('absensi-sik.index', ['periode_sik_id' => $fixture['periodeLama']->id]))
        ->assertOk()
        ->assertViewHas('daftarKehadiran', fn ($paginator): bool => $paginator->getCollection()
            ->pluck('id')
            ->all() === [$fixture['anggotaLama']->id]);

    $this->get(route('absensi-sik.detail', [
        'anggotaPeriodeSik' => $fixture['anggotaA']->id,
        'periode_sik_id' => $fixture['periodeLama']->id,
    ]))->assertNotFound();
});

test('pengguna tanpa hak tidak dapat membuka daftar maupun detail kehadiran', function () {
    $fixture = createDaftarKehadiranFixture();

    $this->actingAs($fixture['santriUser'])
        ->get(route('absensi-sik.index'))
        ->assertForbidden();

    $this->actingAs($fixture['kaLabUser'])
        ->get(route('absensi-sik.detail', $fixture['anggotaA']->id))
        ->assertForbidden();
});

test('instruktur aktif tetap dapat mengubah status dan rekap ikut diperbarui', function () {
    $fixture = createDaftarKehadiranFixture();

    $this->actingAs($fixture['instructorUser'])
        ->put(route('absensi-sik.update', $fixture['absensiSakit']), [
            'status' => 'Hadir',
            'alasan_perubahan' => 'Koreksi status melalui halaman detail.',
        ])
        ->assertRedirect(route('absensi-sik.index'))
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('absensi_sik', [
        'id' => $fixture['absensiSakit']->id,
        'status' => 'Hadir',
    ]);
    $this->assertDatabaseHas('rekap_kehadiran_sik', [
        'anggota_periode_sik_id' => $fixture['anggotaA']->id,
        'kegiatan_id' => $fixture['kegiatanA1']->id,
        'total_pertemuan' => 4,
        'jumlah_hadir' => 2,
        'jumlah_izin' => 1,
        'jumlah_sakit' => 0,
        'jumlah_alpha' => 1,
    ]);
});
