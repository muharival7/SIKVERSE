<?php

use App\Enums\UserRole;
use App\Models\AbsensiDosen;
use App\Models\InfrastrukturSik;
use App\Models\RiwayatPerubahanAbsensi;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;

function instructorManagementAdmin(): User
{
    return User::factory()->create(['role' => UserRole::Admin]);
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function instructorManagementPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Instruktur Baru',
        'email' => 'instruktur.baru@example.test',
    ], $overrides);
}

/**
 * @param  array<string, mixed>  $payload
 */
function instructorManagementStore(User $admin, array $payload): TestResponse
{
    return test()->actingAs($admin)->post(route('users.store'), $payload);
}

test('admin dapat membuka form tambah instruktur', function () {
    $admin = instructorManagementAdmin();

    $this->actingAs($admin)
        ->get(route('users.create'))
        ->assertOk()
        ->assertSee('Tambah Instruktur');
});

test('form tambah instruktur tidak menampilkan NIP atau NIDN', function () {
    $admin = instructorManagementAdmin();

    $this->actingAs($admin)
        ->get(route('users.create'))
        ->assertOk()
        ->assertDontSee('NIP')
        ->assertDontSee('NIDN');
});

test('form tambah instruktur tidak menampilkan program studi', function () {
    $admin = instructorManagementAdmin();

    $this->actingAs($admin)
        ->get(route('users.create'))
        ->assertOk()
        ->assertDontSee('Program Studi');
});

test('form tambah instruktur hanya memakai nama, kode otomatis, dan email', function () {
    $admin = instructorManagementAdmin();

    $this->actingAs($admin)
        ->get(route('users.create'))
        ->assertOk()
        ->assertSee('name="name"', false)
        ->assertSee('name="email"', false)
        ->assertSee('Kode Instruktur')
        ->assertSee('readonly', false)
        ->assertDontSee('name="nip"', false)
        ->assertDontSee('name="program_studi"', false);
});

test('kode instruktur dibuat otomatis dengan format INS diikuti empat digit', function () {
    config()->set('sik.auth.require_email_verification', false);
    $admin = instructorManagementAdmin();

    instructorManagementStore($admin, instructorManagementPayload())
        ->assertRedirect(route('users.index'));

    $profile = InfrastrukturSik::query()->sole();

    expect($profile->nip)->toMatch('/^INS-\d{4}$/')
        ->and($profile->nip)->toBe('INS-0001');
});

test('kode instruktur yang dibuat tidak duplikat dan melewati kode yang sudah terpakai', function () {
    config()->set('sik.auth.require_email_verification', false);
    $admin = instructorManagementAdmin();

    $existingUser = User::factory()->create(['role' => UserRole::InfrastrukturSik]);
    InfrastrukturSik::query()->create([
        'user_id' => $existingUser->id,
        'nama' => $existingUser->name,
        'nip' => 'INS-0001',
        'status' => 'Aktif',
    ]);

    instructorManagementStore($admin, instructorManagementPayload())
        ->assertRedirect(route('users.index'));

    $createdProfile = InfrastrukturSik::query()
        ->where('user_id', '!=', $existingUser->id)
        ->sole();

    expect($createdProfile->nip)->toBe('INS-0002')
        ->and(InfrastrukturSik::query()->where('nip', 'INS-0001')->count())->toBe(1)
        ->and(InfrastrukturSik::query()->distinct()->count('nip'))->toBe(2);
});

test('kode instruktur tetap unik dan berkembang setelah urutan melewati 9999', function () {
    config()->set('sik.auth.require_email_verification', false);
    $admin = instructorManagementAdmin();

    $existingUser = User::factory()->create(['role' => UserRole::InfrastrukturSik]);
    InfrastrukturSik::query()->create([
        'user_id' => $existingUser->id,
        'nama' => $existingUser->name,
        'nip' => 'INS-9999',
        'status' => 'Aktif',
    ]);

    instructorManagementStore($admin, instructorManagementPayload())
        ->assertRedirect(route('users.index'));

    $createdProfile = InfrastrukturSik::query()
        ->where('user_id', '!=', $existingUser->id)
        ->sole();

    expect($createdProfile->nip)->toBe('INS-10000')
        ->and(InfrastrukturSik::query()->where('nip', 'INS-10000')->count())->toBe(1);
});

test('nama lengkap instruktur tersimpan dengan benar', function () {
    config()->set('sik.auth.require_email_verification', false);
    $admin = instructorManagementAdmin();

    instructorManagementStore($admin, instructorManagementPayload([
        'name' => 'Ustadz Ahmad Fauzi',
    ]))->assertRedirect(route('users.index'));

    $this->assertDatabaseHas('users', ['name' => 'Ustadz Ahmad Fauzi']);
    $this->assertDatabaseHas('infrastruktur_siks', ['nama' => 'Ustadz Ahmad Fauzi']);
});

test('email instruktur tersimpan dengan benar pada akun dan profil', function () {
    config()->set('sik.auth.require_email_verification', false);
    $admin = instructorManagementAdmin();

    instructorManagementStore($admin, instructorManagementPayload([
        'email' => 'ahmad.fauzi@example.test',
    ]))->assertRedirect(route('users.index'));

    $this->assertDatabaseHas('users', ['email' => 'ahmad.fauzi@example.test']);
    $this->assertDatabaseHas('infrastruktur_siks', ['email' => 'ahmad.fauzi@example.test']);
});

test('kode instruktur tersimpan pada kolom kode yang digunakan profil instruktur', function () {
    config()->set('sik.auth.require_email_verification', false);
    $admin = instructorManagementAdmin();

    instructorManagementStore($admin, instructorManagementPayload())
        ->assertRedirect(route('users.index'));

    $user = User::query()->where('email', 'instruktur.baru@example.test')->sole();

    $this->assertDatabaseHas('infrastruktur_siks', [
        'user_id' => $user->id,
        'nip' => 'INS-0001',
    ]);
});

test('password sementara instruktur tersimpan dalam bentuk hash', function () {
    config()->set('sik.auth.require_email_verification', false);
    $admin = instructorManagementAdmin();

    $response = instructorManagementStore($admin, instructorManagementPayload())
        ->assertRedirect(route('users.index'))
        ->assertSessionHas('account_created');

    $account = session('account_created');
    $user = User::query()->where('email', 'instruktur.baru@example.test')->sole();

    expect($user->password)->not->toBe($account['password'])
        ->and(Hash::check($account['password'], $user->password))->toBeTrue()
        ->and($user->must_change_password)->toBeTrue();
});

test('role instruktur tersimpan dengan benar dan role dari request diabaikan', function () {
    config()->set('sik.auth.require_email_verification', false);
    $admin = instructorManagementAdmin();

    instructorManagementStore($admin, instructorManagementPayload([
        'role' => UserRole::Admin->value,
    ]))->assertRedirect(route('users.index'));

    $user = User::query()->where('email', 'instruktur.baru@example.test')->sole();

    expect($user->resolvedRole())->toBe(UserRole::InfrastrukturSik);
});

test('email duplikat ditolak dengan pesan bahasa Indonesia', function () {
    $admin = instructorManagementAdmin();
    User::factory()->create(['email' => 'sudah.ada@example.test']);

    instructorManagementStore($admin, instructorManagementPayload([
        'email' => 'sudah.ada@example.test',
    ]))->assertSessionHasErrors([
        'email' => 'Email sudah terdaftar pada akun lain.',
    ]);

    expect(User::query()->where('email', 'sudah.ada@example.test')->count())->toBe(1);
});

test('email duplikat yang mengandung teks nip tetap dikenali sebagai bentrok email', function () {
    $admin = instructorManagementAdmin();
    User::factory()->create(['email' => 'nip@example.test']);

    instructorManagementStore($admin, instructorManagementPayload([
        'email' => 'nip@example.test',
    ]))->assertSessionHasErrors([
        'email' => 'Email sudah terdaftar pada akun lain.',
    ]);

    expect(User::query()->where('email', 'nip@example.test')->count())->toBe(1);
});

test('nama lengkap kosong ditolak dengan pesan bahasa Indonesia', function () {
    $admin = instructorManagementAdmin();

    instructorManagementStore($admin, instructorManagementPayload([
        'name' => '',
        'email' => 'tanpa.nama@example.test',
    ]))->assertSessionHasErrors([
        'name' => 'Nama lengkap wajib diisi.',
    ]);

    $this->assertDatabaseMissing('users', ['email' => 'tanpa.nama@example.test']);
});

test('email dengan format tidak valid ditolak dengan pesan bahasa Indonesia', function () {
    $admin = instructorManagementAdmin();

    instructorManagementStore($admin, instructorManagementPayload([
        'email' => 'bukan-email',
    ]))->assertSessionHasErrors([
        'email' => 'Format email tidak valid.',
    ]);

    $this->assertDatabaseMissing('users', ['name' => 'Instruktur Baru']);
});

test('email kosong ditolak dengan pesan bahasa Indonesia', function () {
    $admin = instructorManagementAdmin();

    instructorManagementStore($admin, instructorManagementPayload([
        'email' => '',
    ]))->assertSessionHasErrors([
        'email' => 'Email wajib diisi.',
    ]);

    $this->assertDatabaseMissing('users', ['name' => 'Instruktur Baru']);
});

test('email huruf kapital pada tambah instruktur dinormalisasi menjadi huruf kecil', function () {
    config()->set('sik.auth.require_email_verification', false);
    $admin = instructorManagementAdmin();

    instructorManagementStore($admin, instructorManagementPayload([
        'email' => 'AkhiarFuad@Gmail.com',
    ]))->assertRedirect(route('users.index'))
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('users', ['email' => 'akhiarfuad@gmail.com']);
    $this->assertDatabaseHas('infrastruktur_siks', ['email' => 'akhiarfuad@gmail.com']);
});

test('email dengan spasi di awal dan akhir pada tambah instruktur dirapikan', function () {
    config()->set('sik.auth.require_email_verification', false);
    $admin = instructorManagementAdmin();

    instructorManagementStore($admin, instructorManagementPayload([
        'email' => '  AkhiarFuad@Gmail.com  ',
    ]))->assertRedirect(route('users.index'))
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('users', ['email' => 'akhiarfuad@gmail.com']);
    $this->assertDatabaseHas('infrastruktur_siks', ['email' => 'akhiarfuad@gmail.com']);
});

test('email duplikat dengan perbedaan kapitalisasi ditolak saat tambah instruktur', function () {
    $admin = instructorManagementAdmin();
    User::factory()->create(['email' => 'sudah.ada@example.test']);

    instructorManagementStore($admin, instructorManagementPayload([
        'email' => 'SUDAH.ADA@EXAMPLE.TEST',
    ]))->assertSessionHasErrors([
        'email' => 'Email sudah terdaftar pada akun lain.',
    ]);

    expect(User::query()->where('email', 'sudah.ada@example.test')->count())->toBe(1);
});

test('email duplikat terhadap data lama campur kapitalisasi tetap ditolak', function () {
    $admin = instructorManagementAdmin();
    User::factory()->create(['email' => 'Legacy.Mixed@Example.Test']);

    instructorManagementStore($admin, instructorManagementPayload([
        'email' => 'legacy.mixed@example.test',
    ]))->assertSessionHasErrors([
        'email' => 'Email sudah terdaftar pada akun lain.',
    ]);

    expect(User::query()->where('email', 'Legacy.Mixed@Example.Test')->count())->toBe(1);
});

test('email huruf kapital pada edit instruktur dinormalisasi menjadi huruf kecil', function () {
    config()->set('sik.auth.require_email_verification', false);
    $admin = instructorManagementAdmin();

    instructorManagementStore($admin, instructorManagementPayload([
        'email' => 'awal@example.test',
    ]))->assertRedirect(route('users.index'));

    $user = User::query()->where('email', 'awal@example.test')->sole();

    $this->actingAs($admin)
        ->put(route('users.update', $user), [
            'name' => 'Nama Diperbarui',
            'email' => '  DiPerbarui@Example.Test ',
            'status' => 'Aktif',
        ])
        ->assertRedirect(route('users.index'))
        ->assertSessionHasNoErrors();

    expect($user->fresh()->email)->toBe('diperbarui@example.test');
    $this->assertDatabaseHas('infrastruktur_siks', ['email' => 'diperbarui@example.test']);
});

test('email sendiri dengan kapitalisasi berbeda tetap dapat disimpan saat edit', function () {
    config()->set('sik.auth.require_email_verification', false);
    $admin = instructorManagementAdmin();
    $user = User::factory()->create([
        'email' => 'campur.kapital@example.test',
        'role' => UserRole::InfrastrukturSik,
    ]);

    $this->actingAs($admin)
        ->put(route('users.update', $user), [
            'name' => $user->name,
            'email' => 'Campur.Kapital@Example.Test',
            'status' => 'Aktif',
        ])
        ->assertRedirect(route('users.index'))
        ->assertSessionHasNoErrors();

    expect($user->fresh()->email)->toBe('campur.kapital@example.test');
});

test('email duplikat dengan perbedaan kapitalisasi ditolak saat edit instruktur', function () {
    $admin = instructorManagementAdmin();
    $user = User::factory()->create([
        'email' => 'milik.sendiri@example.test',
        'role' => UserRole::InfrastrukturSik,
    ]);
    User::factory()->create(['email' => 'sudah.ada@example.test']);

    $this->actingAs($admin)
        ->put(route('users.update', $user), [
            'name' => $user->name,
            'email' => 'SUDAH.ADA@EXAMPLE.TEST',
            'status' => 'Aktif',
        ])
        ->assertSessionHasErrors([
            'email' => 'Email sudah terdaftar pada akun lain.',
        ]);

    expect($user->fresh()->email)->toBe('milik.sendiri@example.test');
});

test('kode instruktur tidak dapat dimanipulasi melalui request manual', function () {
    config()->set('sik.auth.require_email_verification', false);
    $admin = instructorManagementAdmin();

    instructorManagementStore($admin, instructorManagementPayload([
        'nip' => 'INS-9999',
        'kode' => 'INS-8888',
        'program_studi' => 'Program Studi Palsu',
    ]))->assertRedirect(route('users.index'));

    $profile = InfrastrukturSik::query()->sole();

    expect($profile->nip)->toBe('INS-0001')
        ->and($profile->program_studi)->toBeNull();
});

test('edit nama dan email tidak mengubah kode instruktur', function () {
    config()->set('sik.auth.require_email_verification', false);
    $admin = instructorManagementAdmin();

    instructorManagementStore($admin, instructorManagementPayload([
        'name' => 'Nama Awal',
        'email' => 'awal@example.test',
    ]))->assertRedirect(route('users.index'));

    $user = User::query()->where('email', 'awal@example.test')->sole();
    $profile = $user->infrastrukturSik;
    $originalCode = $profile->nip;

    $this->actingAs($admin)
        ->put(route('users.update', $user), [
            'name' => 'Nama Diperbarui',
            'email' => 'diperbarui@example.test',
            'status' => 'Aktif',
            'nip' => 'INS-7777',
        ])
        ->assertRedirect(route('users.index'));

    expect($user->fresh()->name)->toBe('Nama Diperbarui')
        ->and($user->fresh()->email)->toBe('diperbarui@example.test')
        ->and($profile->fresh()->nip)->toBe($originalCode);
});

test('edit email menggunakan email sendiri tetap berhasil', function () {
    config()->set('sik.auth.require_email_verification', false);
    $admin = instructorManagementAdmin();

    instructorManagementStore($admin, instructorManagementPayload())
        ->assertRedirect(route('users.index'));

    $user = User::query()->where('email', 'instruktur.baru@example.test')->sole();

    $this->actingAs($admin)
        ->put(route('users.update', $user), [
            'name' => $user->name,
            'email' => $user->email,
            'status' => 'Aktif',
        ])
        ->assertRedirect(route('users.index'))
        ->assertSessionHasNoErrors();

    expect($user->fresh()->email)->toBe('instruktur.baru@example.test');
});

test('status instruktur dapat diubah menjadi tidak aktif', function () {
    config()->set('sik.auth.require_email_verification', false);
    $admin = instructorManagementAdmin();

    instructorManagementStore($admin, instructorManagementPayload())
        ->assertRedirect(route('users.index'));

    $user = User::query()->where('email', 'instruktur.baru@example.test')->sole();

    $this->actingAs($admin)
        ->put(route('users.update', $user), [
            'name' => $user->name,
            'email' => $user->email,
            'status' => 'Tidak Aktif',
        ])
        ->assertRedirect(route('users.index'));

    $this->assertDatabaseHas('infrastruktur_siks', [
        'user_id' => $user->id,
        'status' => 'Tidak Aktif',
    ]);
});

test('edit instruktur tidak menghapus kode lama dan program studi yang tidak ditampilkan', function () {
    config()->set('sik.auth.require_email_verification', false);
    $admin = instructorManagementAdmin();
    $user = User::factory()->create([
        'name' => 'Instruktur Lama',
        'email' => 'lama@example.test',
        'role' => UserRole::InfrastrukturSik,
    ]);
    $profile = InfrastrukturSik::query()->create([
        'user_id' => $user->id,
        'nama' => $user->name,
        'nip' => 'NIP-LAMA-1',
        'program_studi' => 'Sistem Informasi',
        'email' => $user->email,
        'status' => 'Aktif',
    ]);

    $this->actingAs($admin)
        ->get(route('users.edit', $user))
        ->assertOk()
        ->assertDontSee('Program Studi')
        ->assertDontSee('Sistem Informasi')
        ->assertSee('NIP-LAMA-1');

    $this->actingAs($admin)
        ->put(route('users.update', $user), [
            'name' => 'Instruktur Lama Diperbarui',
            'email' => 'lama.diperbarui@example.test',
            'status' => 'Aktif',
            'nip' => 'INS-7777',
            'program_studi' => 'Program Studi Baru',
        ])
        ->assertRedirect(route('users.index'));

    $this->assertDatabaseHas('infrastruktur_siks', [
        'id' => $profile->id,
        'nip' => 'NIP-LAMA-1',
        'program_studi' => 'Sistem Informasi',
    ]);
});

test('pencarian instruktur memakai kode, nama lengkap, dan email', function () {
    config()->set('sik.auth.require_email_verification', false);
    $admin = instructorManagementAdmin();

    foreach ([
        ['name' => 'Alpha Instruktur', 'email' => 'alpha@example.test'],
        ['name' => 'Beta Instruktur', 'email' => 'beta@example.test'],
        ['name' => 'Gamma Instruktur', 'email' => 'gamma@example.test'],
    ] as $payload) {
        instructorManagementStore($admin, instructorManagementPayload($payload))
            ->assertRedirect(route('users.index'));
    }

    // Habiskan flash account_created dari store terakhir agar teks flash
    // tidak terbaca sebagai hasil pencarian pada request GET berikutnya.
    $this->actingAs($admin)->get(route('users.index'))->assertOk();

    $this->actingAs($admin)
        ->get(route('users.index', ['search' => 'INS-0002']))
        ->assertOk()
        ->assertSee('Beta Instruktur')
        ->assertDontSee('Alpha Instruktur')
        ->assertDontSee('Gamma Instruktur');

    $this->actingAs($admin)
        ->get(route('users.index', ['search' => 'Alpha']))
        ->assertOk()
        ->assertSee('Alpha Instruktur')
        ->assertDontSee('Beta Instruktur')
        ->assertDontSee('Gamma Instruktur');

    $this->actingAs($admin)
        ->get(route('users.index', ['search' => 'gamma@example.test']))
        ->assertOk()
        ->assertSee('Gamma Instruktur')
        ->assertDontSee('Alpha Instruktur')
        ->assertDontSee('Beta Instruktur');
});

test('akun instruktur dengan data absensi dosen tidak dapat dihapus', function () {
    $admin = instructorManagementAdmin();
    $user = User::factory()->create(['role' => UserRole::InfrastrukturSik]);
    $profile = InfrastrukturSik::query()->create([
        'user_id' => $user->id,
        'nama' => $user->name,
        'nip' => 'NIP-LAMA-1',
        'status' => 'Aktif',
    ]);

    AbsensiDosen::query()->create([
        'infrastruktur_sik_id' => $profile->id,
        'tanggal' => '2026-10-01',
        'status' => 'Hadir',
        'dicatat_oleh' => $admin->id,
    ]);

    $this->actingAs($admin)
        ->delete(route('users.destroy', $user))
        ->assertRedirect()
        ->assertSessionHas('error');

    $this->assertDatabaseHas('users', ['id' => $user->id]);
    $this->assertDatabaseHas('infrastruktur_siks', ['id' => $profile->id]);
});

test('akun instruktur dengan riwayat perubahan absensi tidak dapat dihapus', function () {
    $admin = instructorManagementAdmin();
    $user = User::factory()->create(['role' => UserRole::InfrastrukturSik]);
    $profile = InfrastrukturSik::query()->create([
        'user_id' => $user->id,
        'nama' => $user->name,
        'nip' => 'NIP-LAMA-1',
        'status' => 'Aktif',
    ]);

    RiwayatPerubahanAbsensi::query()->create([
        'jenis_perubahan' => RiwayatPerubahanAbsensi::JENIS_STATUS_ABSENSI,
        'instruktur_id' => $profile->id,
    ]);

    $this->actingAs($admin)
        ->delete(route('users.destroy', $user))
        ->assertRedirect()
        ->assertSessionHas('error');

    $this->assertDatabaseHas('users', ['id' => $user->id]);
    $this->assertDatabaseHas('infrastruktur_siks', ['id' => $profile->id]);
});

test('akun instruktur tanpa data operasional dapat dihapus', function () {
    $admin = instructorManagementAdmin();
    $user = User::factory()->create(['role' => UserRole::InfrastrukturSik]);
    $profile = InfrastrukturSik::query()->create([
        'user_id' => $user->id,
        'nama' => $user->name,
        'nip' => 'NIP-LAMA-1',
        'status' => 'Aktif',
    ]);

    $this->actingAs($admin)
        ->delete(route('users.destroy', $user))
        ->assertRedirect(route('users.index'))
        ->assertSessionHas('success');

    $this->assertDatabaseMissing('users', ['id' => $user->id]);
    $this->assertDatabaseMissing('infrastruktur_siks', ['id' => $profile->id]);
});

test('akun instruktur berkode INS tidak dapat dihapus agar kode tidak digunakan ulang', function () {
    $admin = instructorManagementAdmin();
    $user = User::factory()->create(['role' => UserRole::InfrastrukturSik]);
    $profile = InfrastrukturSik::query()->create([
        'user_id' => $user->id,
        'nama' => $user->name,
        'nip' => 'INS-0001',
        'status' => 'Aktif',
    ]);

    $this->actingAs($admin)
        ->delete(route('users.destroy', $user))
        ->assertRedirect()
        ->assertSessionHas('error');

    $this->assertDatabaseHas('users', ['id' => $user->id]);
    $this->assertDatabaseHas('infrastruktur_siks', ['id' => $profile->id, 'nip' => 'INS-0001']);
});

test('akun instruktur yang dibuat dapat digunakan untuk login sesuai mekanisme aplikasi', function () {
    config()->set('sik.auth.require_email_verification', false);
    $admin = instructorManagementAdmin();

    instructorManagementStore($admin, instructorManagementPayload([
        'email' => 'login.instruktur@example.test',
    ]))->assertRedirect(route('users.index'));

    $account = session('account_created');
    $user = User::query()->where('email', 'login.instruktur@example.test')->sole();

    $this->actingAs($admin)->post(route('logout'))->assertRedirect(route('login'));

    $this->post(route('login'), [
        'login' => 'login.instruktur@example.test',
        'password' => $account['password'],
    ])->assertRedirect(route('dashboard.infrastruktur_sik'));

    $this->assertAuthenticatedAs($user);
});

test('pengguna tanpa hak akses tidak dapat mengelola data instruktur', function (UserRole $role) {
    $user = User::factory()->create(['role' => $role]);

    $this->actingAs($user)->get(route('users.index'))->assertForbidden();
    $this->actingAs($user)->get(route('users.create'))->assertForbidden();
    $this->actingAs($user)->post(route('users.store'))->assertForbidden();
})->with([
    'santri' => [UserRole::Santri],
    'instruktur SIK' => [UserRole::InfrastrukturSik],
    'Ka-Lab Mutu' => [UserRole::KaLabMutu],
]);
