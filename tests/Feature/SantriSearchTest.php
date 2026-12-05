<?php

use App\Enums\UserRole;
use App\Models\Santri;
use App\Models\User;
use Illuminate\Support\Facades\File;

function createSantriSearchFixture(): array
{
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $matchingByNomorInduk = Santri::query()->create([
        'nomor_induk' => 'SIK-SEARCH-001',
        'nama' => 'Santri Nomor Induk',
        'jenis_kelamin' => 'Laki-laki',
        'status' => 'Aktif',
    ]);
    $matchingByNama = Santri::query()->create([
        'nomor_induk' => 'SIK-SEARCH-002',
        'nama' => 'Santri Nama Cocok',
        'jenis_kelamin' => 'Perempuan',
        'status' => 'Aktif',
    ]);
    $emailOnly = User::factory()->create([
        'role' => UserRole::Santri,
        'email' => 'unik-cari-santri@example.test',
        'name' => 'Pemilik Email',
    ]);
    $excludedByEmail = Santri::query()->create([
        'user_id' => $emailOnly->id,
        'nomor_induk' => 'SIK-SEARCH-003',
        'nama' => 'Santri Email Saja',
        'jenis_kelamin' => 'Laki-laki',
        'status' => 'Aktif',
    ]);

    return compact('admin', 'matchingByNomorInduk', 'matchingByNama', 'excludedByEmail');
}

test('pencarian santri mencocokkan nomor induk', function () {
    $fixture = createSantriSearchFixture();

    $this->actingAs($fixture['admin'])
        ->get(route('santris.index', ['search' => 'SIK-SEARCH-001']))
        ->assertOk()
        ->assertSee($fixture['matchingByNomorInduk']->nama)
        ->assertDontSee($fixture['matchingByNama']->nama)
        ->assertDontSee($fixture['excludedByEmail']->nama);
});

test('pencarian santri mencocokkan nama', function () {
    $fixture = createSantriSearchFixture();

    $this->actingAs($fixture['admin'])
        ->get(route('santris.index', ['search' => 'Nama Cocok']))
        ->assertOk()
        ->assertSee($fixture['matchingByNama']->nama)
        ->assertDontSee($fixture['matchingByNomorInduk']->nama)
        ->assertDontSee($fixture['excludedByEmail']->nama);
});

test('pencarian santri tidak mencocokkan email', function () {
    $fixture = createSantriSearchFixture();

    $this->actingAs($fixture['admin'])
        ->get(route('santris.index', ['search' => 'unik-cari-santri@example.test']))
        ->assertOk()
        ->assertDontSee($fixture['excludedByEmail']->nama)
        ->assertSee('Tidak ada data santri yang cocok');
});

test('kata kunci pencarian santri dibatasi maksimal 100 karakter', function () {
    $fixture = createSantriSearchFixture();

    $this->actingAs($fixture['admin'])
        ->from(route('santris.index'))
        ->get(route('santris.index', ['search' => str_repeat('a', 101)]))
        ->assertRedirect(route('santris.index'))
        ->assertSessionHasErrors('search');
});

test('toolbar data santri menampilkan aksi utama, aksi pendukung, dan css responsif', function () {
    $fixture = createSantriSearchFixture();

    $this->actingAs($fixture['admin'])
        ->get(route('santris.index'))
        ->assertOk()
        ->assertSee('santri-toolbar', false)
        ->assertSee('Tambah Santri')
        ->assertSee('Import Excel')
        ->assertSee(route('santris.create'), false)
        ->assertSee(route('santris.import'), false)
        ->assertSee(route('kelompok.index'), false)
        ->assertSee(route('anggota-periode-sik.create'), false)
        ->assertSee(route('periode-sik.index'), false)
        ->assertSee(route('nilai.index'), false)
        ->assertSee('Css/santri.css', false);

    $css = File::get(public_path('Css/santri.css'));

    expect($css)
        ->toContain('.santri-toolbar')
        ->toContain('.santri-btn--primary')
        ->toContain('.santri-btn--import')
        ->toContain('.santri-btn--support')
        ->toContain('@media (max-width: 767.98px)')
        ->toContain('@media (max-width: 575.98px)');
});
