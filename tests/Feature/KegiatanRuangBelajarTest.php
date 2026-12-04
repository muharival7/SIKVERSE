<?php

use App\Enums\RuangBelajar;
use App\Enums\UserRole;
use App\Models\InfrastrukturSik;
use App\Models\Kegiatan;
use App\Models\Kelompok;
use App\Models\PeriodeSik;
use App\Models\User;

/**
 * @return array{admin: User, periode: PeriodeSik, kelompok: Kelompok}
 */
function createRuangBelajarFixture(): array
{
    $suffix = fake()->unique()->numerify('######');

    $admin = User::factory()->create(['role' => UserRole::Admin]);

    $instrukturUser = User::factory()->create(['role' => UserRole::InfrastrukturSik]);
    $instruktur = InfrastrukturSik::create([
        'user_id' => $instrukturUser->id,
        'nama' => 'Instruktur Ruang '.$suffix,
        'status' => 'Aktif',
    ]);

    $periode = PeriodeSik::create([
        'nama_periode' => 'ruang_'.$suffix,
        'tahun' => 2026,
        'tanggal_mulai' => '2026-01-01',
        'tanggal_selesai' => '2026-12-31',
        'status' => 'Aktif',
    ]);

    $kelompok = Kelompok::create([
        'periode_sik_id' => $periode->id,
        'instruktur_id' => $instruktur->id,
        'nama_kelompok' => 'Kelompok Ruang '.$suffix,
        'status' => 'Aktif',
    ]);

    return compact('admin', 'periode', 'kelompok');
}

test('form tambah kegiatan menampilkan seluruh ruang belajar resmi', function () {
    $fixture = createRuangBelajarFixture();

    $response = $this->actingAs($fixture['admin'])
        ->get(route('kegiatan.create'))
        ->assertOk()
        ->assertSee('Ruang Belajar')
        ->assertDontSee('Jenis Kegiatan');

    foreach (RuangBelajar::cases() as $ruang) {
        $response->assertSee($ruang->label());
    }
});

test('ruang belajar yang dipilih benar-benar tersimpan', function () {
    $fixture = createRuangBelajarFixture();

    $this->actingAs($fixture['admin'])
        ->post(route('kegiatan.store'), [
            'nama_kegiatan' => 'Kegiatan Ruang C',
            'jenis_kegiatan' => 'C.1.01.I',
            'periode_sik_id' => $fixture['periode']->id,
            'kelompok_id' => $fixture['kelompok']->id,
            'status' => 'Aktif',
        ])
        ->assertRedirect(route('kegiatan.index'))
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('kegiatan', [
        'nama_kegiatan' => 'Kegiatan Ruang C',
        'jenis_kegiatan' => 'C.1.01.I',
    ]);
});

test('validasi menolak ruang belajar di luar daftar resmi', function () {
    $fixture = createRuangBelajarFixture();

    $this->actingAs($fixture['admin'])
        ->post(route('kegiatan.store'), [
            'nama_kegiatan' => 'Kegiatan Ruang Salah',
            'jenis_kegiatan' => 'C.1.03.I',
            'periode_sik_id' => $fixture['periode']->id,
            'kelompok_id' => $fixture['kelompok']->id,
            'status' => 'Aktif',
        ])
        ->assertSessionHasErrors('jenis_kegiatan');

    $this->assertDatabaseMissing('kegiatan', [
        'nama_kegiatan' => 'Kegiatan Ruang Salah',
    ]);
});

test('ruang kelas mewajibkan kelompok sedangkan aula tidak', function () {
    $fixture = createRuangBelajarFixture();

    $this->actingAs($fixture['admin'])
        ->post(route('kegiatan.store'), [
            'nama_kegiatan' => 'Kegiatan Tanpa Kelompok',
            'jenis_kegiatan' => 'C.1.02.I',
            'periode_sik_id' => $fixture['periode']->id,
            'status' => 'Aktif',
        ])
        ->assertSessionHasErrors('kelompok_id');

    $this->actingAs($fixture['admin'])
        ->post(route('kegiatan.store'), [
            'nama_kegiatan' => 'Kegiatan Aula',
            'jenis_kegiatan' => 'Aula',
            'periode_sik_id' => $fixture['periode']->id,
            'status' => 'Aktif',
        ])
        ->assertRedirect(route('kegiatan.index'))
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('kegiatan', [
        'nama_kegiatan' => 'Kegiatan Aula',
        'jenis_kegiatan' => 'Aula',
        'kelompok_id' => null,
    ]);
});

test('form edit otomatis memilih ruang belajar tersimpan', function () {
    $fixture = createRuangBelajarFixture();

    $kegiatan = Kegiatan::create([
        'periode_sik_id' => $fixture['periode']->id,
        'kelompok_id' => $fixture['kelompok']->id,
        'nama_kegiatan' => 'Kegiatan Edit Ruang',
        'jenis_kegiatan' => 'J.2.03.I',
        'status' => 'Aktif',
    ]);

    $response = $this->actingAs($fixture['admin'])
        ->get(route('kegiatan.edit', $kegiatan))
        ->assertOk()
        ->assertSee('J.2.03.I — Imam Al Biruni');

    $response->assertSee('<option value="J.2.03.I" selected>', false);
});

test('perubahan ruang belajar tersimpan dan tampil di daftar kegiatan', function () {
    $fixture = createRuangBelajarFixture();

    $kegiatan = Kegiatan::create([
        'periode_sik_id' => $fixture['periode']->id,
        'kelompok_id' => $fixture['kelompok']->id,
        'nama_kegiatan' => 'Kegiatan Ganti Ruang',
        'jenis_kegiatan' => 'C.1.06.I',
        'status' => 'Aktif',
    ]);

    $this->actingAs($fixture['admin'])
        ->put(route('kegiatan.update', $kegiatan), [
            'nama_kegiatan' => 'Kegiatan Ganti Ruang',
            'jenis_kegiatan' => 'C.1.08.I',
            'periode_sik_id' => $fixture['periode']->id,
            'kelompok_id' => $fixture['kelompok']->id,
            'status' => 'Aktif',
        ])
        ->assertRedirect(route('kegiatan.index'))
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('kegiatan', [
        'id' => $kegiatan->id,
        'jenis_kegiatan' => 'C.1.08.I',
    ]);

    $this->actingAs($fixture['admin'])
        ->get(route('kegiatan.index'))
        ->assertOk()
        ->assertSee('Ruang Belajar')
        ->assertSee('C.1.08.I — Imam Al Zahrawi');
});

test('data lama kelas dan aula tetap tampil tanpa konversi', function () {
    $fixture = createRuangBelajarFixture();

    $legacyKelas = Kegiatan::create([
        'periode_sik_id' => $fixture['periode']->id,
        'kelompok_id' => $fixture['kelompok']->id,
        'nama_kegiatan' => 'Kegiatan Lama Kelas',
        'jenis_kegiatan' => 'Kelas',
        'status' => 'Aktif',
    ]);

    Kegiatan::create([
        'periode_sik_id' => $fixture['periode']->id,
        'nama_kegiatan' => 'Kegiatan Lama Aula',
        'jenis_kegiatan' => 'Aula',
        'status' => 'Aktif',
    ]);

    $this->actingAs($fixture['admin'])
        ->get(route('kegiatan.index'))
        ->assertOk()
        ->assertSee('Kegiatan Lama Kelas')
        ->assertSee('Kegiatan Lama Aula');

    $this->actingAs($fixture['admin'])
        ->get(route('kegiatan.edit', $legacyKelas))
        ->assertOk()
        ->assertSee('Kelas (data lama)');

    $this->actingAs($fixture['admin'])
        ->put(route('kegiatan.update', $legacyKelas), [
            'nama_kegiatan' => 'Kegiatan Lama Kelas',
            'jenis_kegiatan' => 'Kelas',
            'periode_sik_id' => $fixture['periode']->id,
            'kelompok_id' => $fixture['kelompok']->id,
            'status' => 'Aktif',
        ])
        ->assertRedirect(route('kegiatan.index'))
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('kegiatan', [
        'id' => $legacyKelas->id,
        'jenis_kegiatan' => 'Kelas',
    ]);
});
