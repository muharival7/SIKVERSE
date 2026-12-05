<?php

use App\Enums\RuangBelajar;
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
use App\Services\AttendanceRecapService;
use Illuminate\Support\Facades\DB;

function createPertemuanFixture(array $overrides = []): array
{
    $suffix = fake()->unique()->numerify('######');

    $admin = User::factory()->create(['role' => UserRole::Admin]);

    $periode = PeriodeSik::create([
        'nama_periode' => 'Periode Pertemuan '.$suffix,
        'tahun' => 2026,
        'tanggal_mulai' => '2026-01-01',
        'tanggal_selesai' => '2026-12-31',
        'status' => 'Aktif',
    ]);

    $instrukturUser = User::factory()->create(['role' => UserRole::InfrastrukturSik]);
    $instruktur = InfrastrukturSik::create([
        'user_id' => $instrukturUser->id,
        'nama' => 'Instruktur Uji '.$suffix,
        'status' => 'Aktif',
    ]);

    $kelompok = Kelompok::create([
        'periode_sik_id' => $periode->id,
        'instruktur_id' => $instruktur->id,
        'nama_kelompok' => 'Kelompok Uji '.$suffix,
        'status' => 'Aktif',
    ]);

    $kegiatan = Kegiatan::create([
        'periode_sik_id' => $periode->id,
        'kelompok_id' => null,
        'nama_kegiatan' => 'Kegiatan Uji '.$suffix,
        'jenis_kegiatan' => 'Aula',
        'status' => 'Aktif',
    ]);

    $pertemuan = Pertemuan::create([
        'kegiatan_id' => $kegiatan->id,
        'pertemuan_ke' => 1,
        'tanggal' => '2026-06-15',
        'status' => 'Terjadwal',
        'kelompok_host_id' => $kelompok->id,
    ]);

    return array_merge(compact('admin', 'periode', 'instruktur', 'kelompok', 'kegiatan', 'pertemuan'), $overrides);
}

function createAbsensiForPertemuan(array $fixture): void
{
    $suffix = fake()->unique()->numerify('######');

    $santriUser = User::factory()->create(['role' => UserRole::Santri]);
    $santri = Santri::create([
        'user_id' => $santriUser->id,
        'nomor_induk' => 'PERT-'.$suffix,
        'nama' => 'Santri Pertemuan Uji',
        'jenis_kelamin' => 'Laki-laki',
        'status' => 'Aktif',
    ]);

    $anggota = AnggotaPeriodeSik::create([
        'santri_id' => $santri->id,
        'periode_sik_id' => $fixture['periode']->id,
        'kelompok_id' => $fixture['kelompok']->id,
        'status' => 'Aktif',
    ]);

    AbsensiSik::create([
        'anggota_periode_sik_id' => $anggota->id,
        'pertemuan_id' => $fixture['pertemuan']->id,
        'metode_absensi' => 'Manual',
        'status' => 'Hadir',
        'dicatat_oleh' => $fixture['instruktur']->id,
    ]);
}

test('pertemuan dengan tanggal dalam rentang periode berhasil dibuat', function () {
    $fixture = createPertemuanFixture();

    $this->actingAs($fixture['admin'])
        ->post(route('pertemuan.store'), [
            'kegiatan_id' => $fixture['kegiatan']->id,
            'pertemuan_ke' => 2,
            'tanggal' => '2026-06-15',
            'status' => 'Terjadwal',
            'kelompok_host_id' => $fixture['kelompok']->id,
        ])
        ->assertRedirect(route('pertemuan.index'))
        ->assertSessionHas('success');

    $this->assertTrue(DB::table('pertemuan')
        ->where('kegiatan_id', $fixture['kegiatan']->id)
        ->where('pertemuan_ke', 2)
        ->whereDate('tanggal', '2026-06-15')
        ->exists());
});

test('pertemuan dengan tanggal sebelum rentang periode dapat dibuat', function () {
    $fixture = createPertemuanFixture();

    $this->actingAs($fixture['admin'])
        ->post(route('pertemuan.store'), [
            'kegiatan_id' => $fixture['kegiatan']->id,
            'pertemuan_ke' => 2,
            'tanggal' => '2025-12-31',
            'status' => 'Terjadwal',
            'kelompok_host_id' => $fixture['kelompok']->id,
        ])
        ->assertRedirect(route('pertemuan.index'))
        ->assertSessionHas('success');

    $this->assertTrue(DB::table('pertemuan')
        ->where('kegiatan_id', $fixture['kegiatan']->id)
        ->where('pertemuan_ke', 2)
        ->whereDate('tanggal', '2025-12-31')
        ->exists());
});

test('pertemuan dengan tanggal setelah rentang periode dapat dibuat', function () {
    $fixture = createPertemuanFixture();

    $this->actingAs($fixture['admin'])
        ->post(route('pertemuan.store'), [
            'kegiatan_id' => $fixture['kegiatan']->id,
            'pertemuan_ke' => 2,
            'tanggal' => '2027-01-01',
            'status' => 'Terjadwal',
            'kelompok_host_id' => $fixture['kelompok']->id,
        ])
        ->assertRedirect(route('pertemuan.index'))
        ->assertSessionHas('success');

    $this->assertTrue(DB::table('pertemuan')
        ->where('kegiatan_id', $fixture['kegiatan']->id)
        ->where('pertemuan_ke', 2)
        ->whereDate('tanggal', '2027-01-01')
        ->exists());
});

test('tanggal pertemuan yang sudah memiliki absensi tetap terkunci saat diupdate', function () {
    $fixture = createPertemuanFixture();
    createAbsensiForPertemuan($fixture);

    $this->assertDatabaseHas('absensi_sik', ['pertemuan_id' => $fixture['pertemuan']->id]);

    $this->actingAs($fixture['admin'])
        ->put(route('pertemuan.update', $fixture['pertemuan']), [
            'kegiatan_id' => $fixture['kegiatan']->id,
            'pertemuan_ke' => 1,
            'tanggal' => '2026-07-01',
            'status' => 'Terjadwal',
            'kelompok_host_id' => $fixture['kelompok']->id,
        ])
        ->assertSessionHasErrors('kegiatan_id');

    $this->assertTrue(DB::table('pertemuan')
        ->where('id', $fixture['pertemuan']->id)
        ->whereDate('tanggal', '2026-06-15')
        ->exists());
});

test('pertemuan tanpa absensi dapat diupdate tanggalnya', function () {
    $fixture = createPertemuanFixture();

    $this->assertDatabaseCount('absensi_sik', 0);

    $this->actingAs($fixture['admin'])
        ->put(route('pertemuan.update', $fixture['pertemuan']), [
            'kegiatan_id' => $fixture['kegiatan']->id,
            'pertemuan_ke' => 1,
            'tanggal' => '2026-07-01',
            'status' => 'Terjadwal',
            'kelompok_host_id' => $fixture['kelompok']->id,
        ])
        ->assertRedirect(route('pertemuan.index'))
        ->assertSessionHas('success');

    $this->assertTrue(DB::table('pertemuan')
        ->where('id', $fixture['pertemuan']->id)
        ->whereDate('tanggal', '2026-07-01')
        ->exists());
});

test('nomor pertemuan di atas batas kolom ditolak', function (int $pertemuanKe) {
    $fixture = createPertemuanFixture();

    $this->actingAs($fixture['admin'])
        ->post(route('pertemuan.store'), [
            'kegiatan_id' => $fixture['kegiatan']->id,
            'pertemuan_ke' => $pertemuanKe,
            'tanggal' => '2026-06-15',
            'status' => 'Terjadwal',
            'kelompok_host_id' => $fixture['kelompok']->id,
        ])
        ->assertRedirect()
        ->assertSessionHasErrors('pertemuan_ke');

    $this->assertDatabaseMissing('pertemuan', [
        'kegiatan_id' => $fixture['kegiatan']->id,
        'pertemuan_ke' => $pertemuanKe,
    ]);
})->with([
    'satu di atas batas' => 256,
    'nilai pada log error' => 1231,
]);

test('nomor pertemuan pada batas kolom berhasil dibuat', function () {
    $fixture = createPertemuanFixture();

    $this->actingAs($fixture['admin'])
        ->post(route('pertemuan.store'), [
            'kegiatan_id' => $fixture['kegiatan']->id,
            'pertemuan_ke' => 255,
            'tanggal' => '2026-06-15',
            'status' => 'Terjadwal',
            'kelompok_host_id' => $fixture['kelompok']->id,
        ])
        ->assertRedirect(route('pertemuan.index'))
        ->assertSessionHas('success');

    $this->assertDatabaseHas('pertemuan', [
        'kegiatan_id' => $fixture['kegiatan']->id,
        'pertemuan_ke' => 255,
    ]);
});

test('kegagalan sinkronisasi rekap membatalkan penyimpanan pertemuan', function () {
    $fixture = createPertemuanFixture();

    $this->mock(AttendanceRecapService::class, function ($mock): void {
        $mock->shouldReceive('syncForPertemuan')
            ->once()
            ->andThrow(new RuntimeException('Sinkronisasi rekap gagal.'));
    });

    $this->withoutExceptionHandling();

    try {
        $this->actingAs($fixture['admin'])
            ->post(route('pertemuan.store'), [
                'kegiatan_id' => $fixture['kegiatan']->id,
                'pertemuan_ke' => 2,
                'tanggal' => '2026-06-15',
                'status' => 'Terjadwal',
                'kelompok_host_id' => $fixture['kelompok']->id,
            ]);

        $this->fail('Kegagalan sinkronisasi seharusnya diteruskan sebagai exception.');
    } catch (RuntimeException $exception) {
        expect($exception->getMessage())->toBe('Sinkronisasi rekap gagal.');
    }

    $this->assertDatabaseMissing('pertemuan', [
        'kegiatan_id' => $fixture['kegiatan']->id,
        'pertemuan_ke' => 2,
    ]);
});

test('status pertemuan dapat diubah melalui formulir', function () {
    $fixture = createPertemuanFixture();

    $this->actingAs($fixture['admin'])
        ->put(route('pertemuan.update', $fixture['pertemuan']), [
            'kegiatan_id' => $fixture['kegiatan']->id,
            'pertemuan_ke' => 1,
            'tanggal' => '2026-06-15',
            'status' => 'Terlaksana',
            'kelompok_host_id' => $fixture['kelompok']->id,
        ])
        ->assertRedirect(route('pertemuan.index'))
        ->assertSessionHas('success');

    $this->assertDatabaseHas('pertemuan', [
        'id' => $fixture['pertemuan']->id,
        'status' => 'Terlaksana',
    ]);
});

test('pertemuan tanpa absensi dapat dihapus', function () {
    $fixture = createPertemuanFixture();

    $this->actingAs($fixture['admin'])
        ->delete(route('pertemuan.destroy', $fixture['pertemuan']))
        ->assertRedirect(route('pertemuan.index'))
        ->assertSessionHas('success');

    $this->assertDatabaseMissing('pertemuan', [
        'id' => $fixture['pertemuan']->id,
    ]);
});

test('form tambah pertemuan menampilkan pilihan ruang belajar', function () {
    $fixture = createPertemuanFixture();

    $this->actingAs($fixture['admin'])
        ->get(route('pertemuan.create'))
        ->assertOk()
        ->assertSee('Ruang Belajar')
        ->assertSee(RuangBelajar::C102->label())
        ->assertSee(RuangBelajar::J203->label())
        ->assertSee('Pilih ruang belajar');
});

test('ruang belajar pertemuan tersimpan saat dibuat', function () {
    $fixture = createPertemuanFixture();

    $this->actingAs($fixture['admin'])
        ->post(route('pertemuan.store'), [
            'kegiatan_id' => $fixture['kegiatan']->id,
            'ruang_belajar' => RuangBelajar::C102->value,
            'pertemuan_ke' => 2,
            'tanggal' => '2026-06-16',
            'status' => 'Terjadwal',
            'kelompok_host_id' => $fixture['kelompok']->id,
        ])
        ->assertRedirect(route('pertemuan.index'))
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('pertemuan', [
        'kegiatan_id' => $fixture['kegiatan']->id,
        'pertemuan_ke' => 2,
        'ruang_belajar' => RuangBelajar::C102->value,
    ]);
});

test('form edit pertemuan memilih ruang belajar yang tersimpan', function () {
    $fixture = createPertemuanFixture();

    $fixture['pertemuan']->update(['ruang_belajar' => RuangBelajar::J203->value]);

    $this->actingAs($fixture['admin'])
        ->get(route('pertemuan.edit', $fixture['pertemuan']))
        ->assertOk()
        ->assertSee('<option value="'.RuangBelajar::J203->value.'" selected>', false);
});

test('ruang belajar pertemuan dapat diperbarui', function () {
    $fixture = createPertemuanFixture();

    $fixture['pertemuan']->update(['ruang_belajar' => RuangBelajar::C102->value]);

    $this->actingAs($fixture['admin'])
        ->put(route('pertemuan.update', $fixture['pertemuan']), [
            'kegiatan_id' => $fixture['kegiatan']->id,
            'ruang_belajar' => RuangBelajar::J203->value,
            'pertemuan_ke' => 1,
            'tanggal' => '2026-06-15',
            'status' => 'Terjadwal',
            'kelompok_host_id' => $fixture['kelompok']->id,
        ])
        ->assertRedirect(route('pertemuan.index'))
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('pertemuan', [
        'id' => $fixture['pertemuan']->id,
        'ruang_belajar' => RuangBelajar::J203->value,
    ]);
});

test('validasi menolak ruang belajar pertemuan di luar daftar resmi', function () {
    $fixture = createPertemuanFixture();

    $this->actingAs($fixture['admin'])
        ->post(route('pertemuan.store'), [
            'kegiatan_id' => $fixture['kegiatan']->id,
            'ruang_belajar' => 'C.1.03.I',
            'pertemuan_ke' => 2,
            'tanggal' => '2026-06-16',
            'status' => 'Terjadwal',
            'kelompok_host_id' => $fixture['kelompok']->id,
        ])
        ->assertSessionHasErrors('ruang_belajar');
});

test('daftar pertemuan menampilkan ruang belajar tiap pertemuan', function () {
    $fixture = createPertemuanFixture();

    $fixture['pertemuan']->update(['ruang_belajar' => RuangBelajar::C102->value]);

    $secondKegiatan = Kegiatan::create([
        'periode_sik_id' => $fixture['periode']->id,
        'kelompok_id' => $fixture['kelompok']->id,
        'nama_kegiatan' => 'Kegiatan Ruang Kedua',
        'jenis_kegiatan' => null,
        'status' => 'Aktif',
    ]);

    Pertemuan::create([
        'kegiatan_id' => $secondKegiatan->id,
        'ruang_belajar' => RuangBelajar::J203->value,
        'pertemuan_ke' => 1,
        'tanggal' => '2026-06-16',
        'status' => 'Terjadwal',
        'kelompok_host_id' => $fixture['kelompok']->id,
    ]);

    $this->actingAs($fixture['admin'])
        ->get(route('pertemuan.index'))
        ->assertOk()
        ->assertSee('Ruang Belajar')
        ->assertSee(RuangBelajar::C102->label())
        ->assertSee(RuangBelajar::J203->label());
});

test('daftar pertemuan memakai ruang belajar kegiatan lama sebagai cadangan', function () {
    $fixture = createPertemuanFixture();

    $fixture['kegiatan']->update(['jenis_kegiatan' => RuangBelajar::C102->value]);

    $this->actingAs($fixture['admin'])
        ->get(route('pertemuan.index'))
        ->assertOk()
        ->assertSee(RuangBelajar::C102->label());
});
