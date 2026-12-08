<?php

use App\Models\LogAktivitas;
use App\Models\Pengaturan;
use App\Models\Role;
use App\Models\User;
use App\Services\Pemberitahu;
use App\Services\PengaturanEmail;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;

function adminSistemEmail(): User
{
    $admin = User::factory()->create();
    $admin->assignRole(Role::ADMIN_SISTEM);

    return $admin;
}

test('only the system admin opens the email settings', function () {
    $dosen = User::factory()->create();
    $this->actingAs($dosen)->get(route('sistem.email.edit'))->assertForbidden();

    $this->actingAs(adminSistemEmail())->get(route('sistem.email.edit'))
        ->assertOk()->assertSee('Server email (SMTP)')->assertSee('Belum diatur');
});

test('saved settings override .env, the password encrypted and kept when left empty', function () {
    config(['mail.default' => 'log', 'sisfotabmas.notifikasi_email' => false]);
    $admin = adminSistemEmail();

    $this->actingAs($admin)->put(route('sistem.email.update'), [
        'host' => 'smtp.gmail.com', 'port' => 587, 'enkripsi' => 'otomatis',
        'username' => 'lppm@kampus.ac.id', 'password' => 'abcd efgh ijkl mnop',
        'dari_alamat' => 'lppm@kampus.ac.id', 'dari_nama' => 'LPPM Kampus', 'notifikasi' => '1',
    ])->assertSessionHasNoErrors();

    expect(Pengaturan::nilai('email.smtp_password'))->not->toBe('abcd efgh ijkl mnop')
        ->and(config('mail.default'))->toBe('smtp')
        ->and(config('mail.mailers.smtp.host'))->toBe('smtp.gmail.com')
        ->and(config('mail.mailers.smtp.port'))->toBe(587)
        ->and(config('mail.mailers.smtp.scheme'))->toBe('smtp')
        ->and(config('mail.mailers.smtp.username'))->toBe('lppm@kampus.ac.id')
        ->and(config('mail.mailers.smtp.password'))->toBe('abcd efgh ijkl mnop')
        ->and(config('mail.from.address'))->toBe('lppm@kampus.ac.id')
        ->and(config('mail.from.name'))->toBe('LPPM Kampus')
        ->and(config('sisfotabmas.notifikasi_email'))->toBeTrue();

    // The password is never shown back, and an empty field keeps it.
    $this->actingAs($admin)->get(route('sistem.email.edit'))->assertDontSee('abcd efgh ijkl mnop')->assertSee('Tersimpan');
    $this->actingAs($admin)->put(route('sistem.email.update'), [
        'host' => 'smtp.kampus.ac.id', 'port' => 465, 'username' => 'lppm@kampus.ac.id',
    ])->assertSessionHasNoErrors();
    expect(config('mail.mailers.smtp.password'))->toBe('abcd efgh ijkl mnop')
        ->and(config('mail.mailers.smtp.scheme'))->toBe('smtps')
        ->and(config('sisfotabmas.notifikasi_email'))->toBeFalse();

    $this->actingAs($admin)->put(route('sistem.email.update'), ['host' => 'smtp.kampus.ac.id', 'hapus_password' => '1']);
    expect(Pengaturan::nilai('email.smtp_password'))->toBeNull();
});

test('a new request picks up the saved server, and an empty host falls back to .env', function () {
    $env = [config('mail.default'), config('mail.mailers.smtp.host')];
    $email = app(PengaturanEmail::class);
    $email->simpan(['host' => 'smtp.kampus.ac.id', 'port' => '587', 'password' => 'rahasia'], null);
    expect(config('mail.default'))->toBe('smtp');

    // A later request starts again from .env, then applies what was saved.
    config(['mail.default' => 'log', 'mail.mailers.smtp.host' => '127.0.0.1']);
    (new PengaturanEmail)->terapkanKeConfig();
    expect(config('mail.default'))->toBe('smtp')->and(config('mail.mailers.smtp.host'))->toBe('smtp.kampus.ac.id');

    $email->simpan(['host' => null], null);
    expect([config('mail.default'), config('mail.mailers.smtp.host')])->toBe($env);
});

test('the password is left out of the activity log', function () {
    $this->actingAs(adminSistemEmail())->put(route('sistem.email.update'), ['host' => 'smtp.kampus.ac.id', 'password' => 'rahasia']);

    $log = LogAktivitas::query()->get()->toJson();
    expect($log)->not->toContain(Pengaturan::nilai('email.smtp_password'));
});

test('a wrongly written host or sender is refused', function () {
    $this->actingAs(adminSistemEmail())->put(route('sistem.email.update'), [
        'host' => 'https://smtp.kampus.ac.id/', 'dari_alamat' => 'bukan-email',
    ])->assertSessionHasErrors(['host', 'dari_alamat']);
});

test('the test button sends an email to the given address', function () {
    Mail::fake();

    $this->actingAs(adminSistemEmail())->post(route('sistem.email.uji'), ['tujuan' => 'kuro@kampus.ac.id'])
        ->assertSessionHasNoErrors()->assertSessionHas('status');
});

test('a failing mail server is reported, not thrown', function () {
    app(PengaturanEmail::class)->simpan(['host' => '127.0.0.1', 'port' => '1'], null);

    $this->actingAs(adminSistemEmail())->post(route('sistem.email.uji'), ['tujuan' => 'kuro@kampus.ac.id'])
        ->assertSessionHasErrors('uji');
});

test('a flow notification whose email fails is logged, and the in-app notification is kept', function () {
    config(['sisfotabmas.notifikasi_email' => true]);
    app(PengaturanEmail::class)->simpan(['host' => '127.0.0.1', 'port' => '1', 'notifikasi' => true], null);
    $dosen = User::factory()->create();
    Log::spy();

    app(Pemberitahu::class)->keUser($dosen, 'Proposal disetujui', 'Selamat.');

    expect($dosen->notifications()->count())->toBe(1);
    Log::shouldHaveReceived('warning')->withArgs(fn ($pesan) => str_contains($pesan, 'Email notifikasi gagal dikirim'))->once();
});

test('account emails such as password reset still report a failing server', function () {
    app(PengaturanEmail::class)->simpan(['host' => '127.0.0.1', 'port' => '1'], null);
    $user = User::factory()->create();

    expect(fn () => $user->sendPasswordResetNotification('token'))->toThrow(TransportException::class);
});

test('fields left empty take the account from MAIL_URL', function () {
    config(['mail.mailers.smtp.url' => 'smtp://lppm%40kampus.ac.id:rahasia@smtp.lama.ac.id:2525']);
    $email = new PengaturanEmail;
    $email->simpan(['host' => 'smtp.kampus.ac.id'], null);

    expect(config('mail.mailers.smtp.url'))->toBeNull()
        ->and(config('mail.mailers.smtp.port'))->toBe(2525)
        ->and(config('mail.mailers.smtp.username'))->toBe('lppm@kampus.ac.id')
        ->and(config('mail.mailers.smtp.password'))->toBe('rahasia');

    $email->simpan(['host' => null], null);
    expect(config('mail.mailers.smtp.url'))->toBe('smtp://lppm%40kampus.ac.id:rahasia@smtp.lama.ac.id:2525');
});
