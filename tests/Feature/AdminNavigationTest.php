<?php

use App\Enums\UserRole;
use App\Models\User;

test('sidebar admin tidak lagi menampilkan kelola kegiatan tetapi tetap menampilkan kelola pertemuan', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);

    $this->actingAs($admin)
        ->get(route('pertemuan.index'))
        ->assertOk()
        ->assertSee('Kelola Pertemuan')
        ->assertDontSee('Kelola Kegiatan');
});
