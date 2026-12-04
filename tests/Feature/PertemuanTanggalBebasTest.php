<?php

use App\Enums\UserRole;
use App\Models\InfrastrukturSik;
use App\Models\Kegiatan;
use App\Models\Kelompok;
use App\Models\PeriodeSik;
use App\Models\Pertemuan;
use App\Models\User;

function pertemuanTanggalFixture(): array
{
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $instruktur = InfrastrukturSik::query()->create([
        'user_id' => User::factory()->create(['role' => UserRole::InfrastrukturSik])->id,
        'nama' => 'Instruktur Pertemuan',
        'status' => 'Aktif',
    ]);
    $periode = PeriodeSik::query()->create([
        'nama_periode' => 'Periode Uji',
        'tahun' => 2026,
        'tanggal_mulai' => '2026-11-01',
        'tanggal_selesai' => '2026-11-01',
        'status' => 'Aktif',
    ]);
    $kelompok = Kelompok::query()->create([
        'periode_sik_id' => $periode->id,
        'instruktur_id' => $instruktur->id,
        'nama_kelompok' => 'Kelompok Pertemuan',
        'status' => 'Aktif',
    ]);
    $kegiatan = Kegiatan::query()->create([
        'periode_sik_id' => $periode->id,
        'kelompok_id' => $kelompok->id,
        'nama_kegiatan' => 'Kegiatan Pertemuan',
        'jenis_kegiatan' => 'Reguler',
        'status' => 'Aktif',
    ]);

    return compact('admin', 'periode', 'kelompok', 'kegiatan');
}

test('pertemuan dapat disimpan dengan tanggal di luar rentang periode', function () {
    $fixture = pertemuanTanggalFixture();

    $response = $this->actingAs($fixture['admin'])->post(route('pertemuan.store'), [
        'kegiatan_id' => $fixture['kegiatan']->id,
        'pertemuan_ke' => 1,
        'tanggal' => '2027-03-15',
        'instruktur_pengganti_id' => null,
        'kelompok_host_id' => $fixture['kelompok']->id,
        'waktu_mulai' => '08:00',
        'waktu_selesai' => '10:00',
        'status' => 'Terjadwal',
        'materi' => 'Materi uji',
        'catatan' => null,
    ]);

    $response->assertRedirect(route('pertemuan.index'));
    $pertemuan = Pertemuan::query()->firstOrFail();
    expect($pertemuan->tanggal->toDateString())->toBe('2027-03-15')
        ->and((int) $pertemuan->kegiatan->periode_sik_id)->toBe((int) $fixture['periode']->id);
});

test('tanggal pertemuan yang tidak valid tetap ditolak', function () {
    $fixture = pertemuanTanggalFixture();

    $this->actingAs($fixture['admin'])->post(route('pertemuan.store'), [
        'kegiatan_id' => $fixture['kegiatan']->id,
        'pertemuan_ke' => 1,
        'tanggal' => 'bukan-tanggal',
        'kelompok_host_id' => $fixture['kelompok']->id,
        'status' => 'Terjadwal',
    ])->assertSessionHasErrors('tanggal');
});
