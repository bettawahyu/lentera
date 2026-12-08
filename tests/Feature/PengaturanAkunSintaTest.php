<?php

use App\Models\Pengaturan;
use App\Models\Role;
use App\Models\User;
use App\Services\Sinta;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;

function adminSistem(): User
{
    $admin = User::factory()->create();
    $admin->assignRole(Role::ADMIN_SISTEM);

    return $admin;
}

function daftar(string $email)
{
    return test()->post('/register', ['name' => 'Calon Dosen', 'email' => $email, 'password' => 'password', 'password_confirmation' => 'password']);
}

test('any email may register while no domain is set', function () {
    daftar('calon@gmail.com')->assertSessionHasNoErrors();

    $this->assertAuthenticated();
});

test('with a domain set, only that domain and its subdomains may register', function () {
    $this->actingAs(adminSistem())->put(route('sistem.identitas.update'), [
        'nama' => 'Sisfotabmas', 'domain_email' => "@Kampus.ac.id,\n poltek.ac.id",
    ])->assertSessionHasNoErrors();
    expect(Pengaturan::nilai('akun.domain_email'))->toBe("kampus.ac.id\npoltek.ac.id");
    auth()->logout();

    $this->get('/register')->assertSee('@kampus.ac.id, @poltek.ac.id');
    daftar('calon@gmail.com')->assertSessionHasErrors(['email' => 'Pendaftaran hanya menerima email @kampus.ac.id, @poltek.ac.id.']);
    daftar('calon@bukankampus.ac.id')->assertSessionHasErrors('email');
    $this->assertGuest();

    daftar('calon@dosen.kampus.ac.id')->assertSessionHasNoErrors();
    $this->assertAuthenticated();
});

test('a wrongly written domain is refused', function () {
    $this->actingAs(adminSistem())->put(route('sistem.identitas.update'), ['nama' => 'Sisfotabmas', 'domain_email' => 'kampus'])
        ->assertSessionHasErrors('domain_email');
});

test('the system admin saves the SINTA API account, the password encrypted and kept when left empty', function () {
    $admin = adminSistem();
    expect(Sinta::aktif())->toBeFalse();

    $this->actingAs($admin)->put(route('sistem.sinta.update'), ['uniq' => 'kampus123', 'username' => 'lppm', 'password' => 'rahasia'])
        ->assertSessionHasNoErrors();

    $tersimpan = Pengaturan::nilai('sinta.api_password');
    expect($tersimpan)->not->toBe('rahasia')
        ->and(Sinta::api()['password'])->toBe('rahasia')
        ->and(Sinta::api()['url'])->toBe(config('services.sinta.api.url'))
        ->and(Sinta::aktif())->toBeTrue();

    $this->actingAs($admin)->put(route('sistem.sinta.update'), ['uniq' => 'kampus123', 'username' => 'lppm2', 'password' => '']);
    expect(Sinta::api()['password'])->toBe('rahasia')->and(Sinta::api()['username'])->toBe('lppm2');

    $this->actingAs($admin)->get(route('sistem.sinta.edit'))->assertOk()->assertDontSee('rahasia')->assertSee('API resmi SINTA');

    $this->actingAs($admin)->put(route('sistem.sinta.update'), ['uniq' => 'kampus123', 'username' => 'lppm2', 'hapus_password' => '1']);
    expect(Sinta::aktif())->toBeFalse();
});

test('the connection test logs in and reports the result', function () {
    $admin = adminSistem();
    $this->actingAs($admin)->post(route('sistem.sinta.uji'))->assertSessionHasErrors(['uji']);

    $this->actingAs($admin)->put(route('sistem.sinta.update'), ['url' => 'http://apisinta.contoh.test', 'uniq' => 'kampus123', 'username' => 'lppm', 'password' => 'rahasia']);
    Http::fake(['*/consumer/login' => Http::sequence()
        ->push(['data' => ['token' => 'tok-1']])
        ->push(['message' => 'invalid'], 401)]);

    $this->actingAs($admin)->post(route('sistem.sinta.uji'))->assertSessionHasNoErrors()->assertSessionHas('status');
    Http::assertSent(fn (ClientRequest $r) => $r->url() === 'http://apisinta.contoh.test/consumer/login' && $r['password'] === 'rahasia');

    $this->actingAs($admin)->post(route('sistem.sinta.uji'))->assertSessionHasErrors(['uji']);
});

test('only the system admin opens the SINTA settings', function () {
    $dosen = User::factory()->create();
    $dosen->assignRole(Role::DOSEN);

    $this->actingAs($dosen)->get(route('sistem.sinta.edit'))->assertForbidden();
});
