<?php

use App\Models\Dosen;
use App\Models\LogAktivitas;
use App\Models\Pengaturan;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;

function adminLog(): User
{
    $admin = User::factory()->create(['name' => 'Admin Sistem']);
    $admin->assignRole(Role::ADMIN_SISTEM);

    return $admin;
}

test('adding, changing and deleting a record is logged with who did it', function () {
    $admin = adminLog();
    $this->actingAs($admin);

    $dosen = Dosen::factory()->create(['nama' => 'Ani Lestari']);
    $dosen->update(['nama' => 'Ani Lestari Putri']);
    $dosen->delete();

    $log = LogAktivitas::where('subjek_type', Dosen::class)->where('subjek_id', $dosen->id)->orderBy('id')->get();
    expect($log->pluck('aksi')->all())->toBe(['dibuat', 'diubah', 'dihapus'])
        ->and($log->pluck('user_id')->unique()->all())->toBe([$admin->id])
        ->and($log[1]->perubahan)->toBe(['lama' => ['nama' => 'Ani Lestari'], 'baru' => ['nama' => 'Ani Lestari Putri']])
        ->and($log[1]->keterangan)->toBe('Ani Lestari Putri');
});

test('passwords, tokens and secret settings are never written', function () {
    $user = User::factory()->create();
    $user->update(['password' => 'rahasia-baru-123']);
    Pengaturan::simpan('sinta.api_password', 'terenkripsi-xyz');

    $isi = LogAktivitas::pluck('perubahan')->toJson();
    expect($isi)->not->toContain('rahasia-baru-123')
        ->not->toContain('terenkripsi-xyz')
        ->not->toContain($user->getAttributes()['password'])
        ->toContain('(disembunyikan)');
});

test('a change to bookkeeping columns alone is not logged', function () {
    $user = User::factory()->create();
    $sebelum = LogAktivitas::count();

    $user->forceFill(['remember_token' => 'abc'])->save();

    expect(LogAktivitas::count())->toBe($sebelum);
});

test('granting or revoking a role is logged as a change to the user', function () {
    $admin = adminLog();
    $user = User::factory()->create(['name' => 'Budi Operator']);
    $user->assignRole(Role::DOSEN);

    $this->actingAs($admin)->put(route('sistem.pengguna.update', $user), [
        'name' => 'Budi Operator', 'email' => $user->email, 'peran' => [Role::DOSEN, Role::OPERATOR],
    ])->assertSessionHasNoErrors();
    $user->assignRole(Role::OPERATOR);

    $log = LogAktivitas::where('subjek_type', User::class)->where('subjek_id', $user->id)
        ->where('perubahan', 'like', '%peran%')->orderBy('id')->get();
    expect($log)->toHaveCount(2)
        ->and($log[1]->perubahan)->toBe(['lama' => ['peran' => Role::DOSEN], 'baru' => ['peran' => Role::DOSEN.', '.Role::OPERATOR]])
        ->and($log[1]->user_id)->toBe($admin->id)
        ->and($log[1]->keterangan)->toBe('Budi Operator');
});

test('sign-ins, failed sign-ins and sign-outs are logged', function () {
    $user = User::factory()->create(['email' => 'ani@kampus.ac.id']);

    $this->post('/login', ['email' => 'ani@kampus.ac.id', 'password' => 'salah']);
    $this->post('/login', ['email' => 'ani@kampus.ac.id', 'password' => 'password']);
    $this->post('/logout');

    $aksi = LogAktivitas::whereIn('aksi', ['gagal_masuk', 'masuk', 'keluar'])->orderBy('id')->get();
    expect($aksi->pluck('aksi')->all())->toBe(['gagal_masuk', 'masuk', 'keluar'])
        ->and($aksi[0]->keterangan)->toBe('Email: ani@kampus.ac.id')
        ->and($aksi->pluck('user_id')->unique()->all())->toBe([$user->id])
        ->and($aksi[1]->ip)->toBe('127.0.0.1');
});

test('only the system admin reads the log, filtered', function () {
    $admin = adminLog();
    Dosen::factory()->create(['nama' => 'Budi Santoso']);
    $this->actingAs($admin)->post('/logout');

    $this->actingAs($admin)->get(route('sistem.log-aktivitas.index'))->assertOk()->assertSee('Budi Santoso')->assertSee('Keluar');
    $this->actingAs($admin)->get(route('sistem.log-aktivitas.index', ['aksi' => 'keluar']))->assertOk()->assertDontSee('Budi Santoso');
    $this->actingAs($admin)->get(route('sistem.log-aktivitas.index', ['jenis' => Dosen::class]))->assertOk()->assertSee('Budi Santoso');

    $dosen = User::factory()->create();
    $dosen->assignRole(Role::DOSEN);
    $this->actingAs($dosen)->get(route('sistem.log-aktivitas.index'))->assertForbidden();
});

test('lines older than a year are pruned', function () {
    $lama = LogAktivitas::create(['aksi' => 'masuk', 'created_at' => now()->subMonths(13)]);
    $baru = LogAktivitas::create(['aksi' => 'masuk', 'created_at' => now()->subMonths(11)]);

    Artisan::call('model:prune', ['--model' => [LogAktivitas::class]]);

    expect(LogAktivitas::find($lama->id))->toBeNull()->and(LogAktivitas::find($baru->id))->not->toBeNull();
});
