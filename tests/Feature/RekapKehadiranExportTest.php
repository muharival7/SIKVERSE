<?php

use App\Enums\UserRole;
use App\Models\AbsensiSik;
use App\Models\AnggotaPeriodeSik;
use App\Models\InfrastrukturSik;
use App\Models\Kegiatan;
use App\Models\Kelompok;
use App\Models\PeriodeSik;
use App\Models\Pertemuan;
use App\Models\RekapKehadiranSik;
use App\Models\Santri;
use App\Models\User;

test('admin can export the attendance recap for the selected period as an Excel-compatible CSV', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $instructorUser = User::factory()->create(['role' => UserRole::InfrastrukturSik]);
    $instructor = InfrastrukturSik::query()->create([
        'user_id' => $instructorUser->id,
        'nama' => 'Instruktur Uji',
        'nip' => 'NIP-EXPORT-001',
        'program_studi' => 'Sistem Informasi',
        'email' => $instructorUser->email,
        'status' => 'Aktif',
    ]);

    $periods = [];
    foreach ([['ganjil_2026', 2026, 'Santri Ganjil'], ['genap_2027', 2027, 'Santri Genap']] as [$periodName, $year, $studentName]) {
        $period = PeriodeSik::query()->create([
            'nama_periode' => $periodName,
            'tahun' => $year,
            'tanggal_mulai' => "{$year}-01-01",
            'tanggal_selesai' => "{$year}-06-30",
            'status' => 'Aktif',
        ]);
        $periods[] = $period;

        $group = Kelompok::query()->create([
            'periode_sik_id' => $period->id,
            'instruktur_id' => $instructor->id,
            'nama_kelompok' => 'Teknologi',
            'status' => 'Aktif',
        ]);
        $santri = Santri::query()->create([
            'nomor_induk' => $periodName,
            'nama' => $studentName,
            'jenis_kelamin' => 'Perempuan',
            'status' => 'Aktif',
        ]);
        $membership = AnggotaPeriodeSik::query()->create([
            'santri_id' => $santri->id,
            'periode_sik_id' => $period->id,
            'kelompok_id' => $group->id,
            'status' => 'Aktif',
        ]);
        $activity = Kegiatan::query()->create([
            'periode_sik_id' => $period->id,
            'kelompok_id' => $group->id,
            'nama_kegiatan' => 'Kegiatan '.$periodName,
            'jenis_kegiatan' => 'Kelas',
            'status' => 'Aktif',
        ]);
        RekapKehadiranSik::query()->create([
            'anggota_periode_sik_id' => $membership->id,
            'kegiatan_id' => $activity->id,
            'total_pertemuan' => 16,
            'jumlah_hadir' => 14,
            'jumlah_izin' => 1,
            'jumlah_sakit' => 1,
            'jumlah_alpha' => 0,
            'jumlah_tidak_lengkap' => 0,
            'persentase_kehadiran' => 87.5,
            'status_kehadiran' => 'Memenuhi',
        ]);
    }

    $query = ['periode_sik_id' => $periods[0]->id];

    $this->actingAs($admin)
        ->get(route('rekap-kehadiran-sik.index', $query))
        ->assertOk()
        ->assertSee('Santri Ganjil')
        ->assertDontSee('Santri Genap');

    $response = $this->get(route('rekap-kehadiran-sik.export', $query));

    $response->assertOk()
        ->assertHeader('content-type', 'text/csv; charset=UTF-8');

    expect($response->streamedContent())
        ->toContain('ganjil_2026')
        ->toContain('Santri Ganjil')
        ->not->toContain('genap_2027')
        ->not->toContain('Santri Genap');
});

test('export menghasilkan satu baris per mahasiswa dengan angka gabungan seluruh aktivitas', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $instructorUser = User::factory()->create(['role' => UserRole::InfrastrukturSik]);
    $instructor = InfrastrukturSik::query()->create([
        'user_id' => $instructorUser->id,
        'nama' => 'Instruktur Multi Aktivitas',
        'status' => 'Aktif',
    ]);
    $period = PeriodeSik::query()->create([
        'nama_periode' => 'ganjil_multi_aktivitas',
        'tahun' => 2026,
        'tanggal_mulai' => '2026-01-01',
        'tanggal_selesai' => '2026-06-30',
        'status' => 'Aktif',
    ]);
    $group = Kelompok::query()->create([
        'periode_sik_id' => $period->id,
        'instruktur_id' => $instructor->id,
        'nama_kelompok' => 'Kelompok Multi',
        'status' => 'Aktif',
    ]);
    $santri = Santri::query()->create([
        'nomor_induk' => 'SIK-MULTI-001',
        'nama' => 'Santri Multi Aktivitas',
        'jenis_kelamin' => 'Perempuan',
        'status' => 'Aktif',
    ]);
    $member = AnggotaPeriodeSik::query()->create([
        'santri_id' => $santri->id,
        'periode_sik_id' => $period->id,
        'kelompok_id' => $group->id,
        'status' => 'Aktif',
    ]);

    $activities = [
        ['nama' => 'Teknologi', 'statuses' => ['Hadir', 'Hadir']],
        ['nama' => 'Rabu Mengaji', 'statuses' => ['Hadir', 'Izin']],
    ];

    foreach ($activities as $activityData) {
        $activity = Kegiatan::query()->create([
            'periode_sik_id' => $period->id,
            'kelompok_id' => $activityData['nama'] === 'Rabu Mengaji' ? null : $group->id,
            'nama_kegiatan' => $activityData['nama'],
            'jenis_kegiatan' => 'Kelas',
            'status' => 'Aktif',
        ]);

        foreach ($activityData['statuses'] as $index => $status) {
            $meeting = Pertemuan::query()->create([
                'kegiatan_id' => $activity->id,
                'pertemuan_ke' => $index + 1,
                'tanggal' => '2026-02-'.str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT),
                'status' => 'Terlaksana',
            ]);
            AbsensiSik::query()->create([
                'anggota_periode_sik_id' => $member->id,
                'pertemuan_id' => $meeting->id,
                'metode_absensi' => 'Manual',
                'status' => $status,
            ]);
        }
    }

    $csv = $this->actingAs($admin)
        ->get(route('rekap-kehadiran-sik.export'))
        ->streamedContent();

    $lines = array_values(array_filter(preg_split('/\r\n|\n|\r/', trim($csv))));
    expect($lines)->toHaveCount(2);

    $row = str_getcsv($lines[1]);
    expect($row[2])->toBe('Santri Multi Aktivitas')
        ->and($row[5])->toBe('Teknologi, Rabu Mengaji')
        ->and((int) $row[6])->toBe(4)
        ->and((int) $row[7])->toBe(3)
        ->and((int) $row[8])->toBe(1)
        ->and($row[12])->toBe('75%');

    $indexResponse = $this->actingAs($admin)
        ->get(route('rekap-kehadiran-sik.index'))
        ->assertOk();

    expect(substr_count($indexResponse->getContent(), e($santri->nama)))->toBe(1);
});

test('santri cannot access the attendance recap export', function () {
    $santri = User::factory()->create(['role' => UserRole::Santri]);

    $this->actingAs($santri)
        ->get(route('rekap-kehadiran-sik.export'))
        ->assertForbidden();
});
