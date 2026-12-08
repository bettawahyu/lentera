<?php

use App\Models\Pengaturan;
use App\Models\Role;
use App\Models\User;
use App\Services\CadanganDrive;
use App\Services\Pencadangan;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake();
    Pengaturan::simpan('cadangan.sertakan_berkas', '0');
    $this->admin = User::factory()->create();
    $this->admin->assignRole(Role::ADMIN_SISTEM);
});

/** A connected Drive with Google faked: every upload gets the next id; a refresh token "basi" is refused. */
function driveTerhubung(string $token = 'segar'): void
{
    Pengaturan::simpan('gdrive.client_id', 'klien.apps.googleusercontent.com');
    Pengaturan::simpan('gdrive.client_secret', Crypt::encryptString('rahasia'));
    Pengaturan::simpan('gdrive.refresh_token', Crypt::encryptString($token));
    Pengaturan::simpan('gdrive.folder_id', 'folder-1');
    Pengaturan::simpan('gdrive.akun', 'lppm@kampus.ac.id');

    $nomor = 0;
    Http::fake([
        'oauth2.googleapis.com/token' => fn (Request $r) => $r['refresh_token'] === 'basi'
            ? Http::response(['error' => 'invalid_grant'], 400)
            : Http::response(['access_token' => 'akses', 'expires_in' => 3600]),
        'www.googleapis.com/upload/drive/v3/files*' => Http::response('', 200, ['Location' => 'https://www.googleapis.com/upload/sesi/1']),
        'www.googleapis.com/upload/sesi/*' => function () use (&$nomor) {
            return Http::response(['id' => 'berkas-'.(++$nomor)]);
        },
        'www.googleapis.com/drive/v3/files/*' => Http::response('', 204),
    ]);
}

test('the admin connects a Google account through OAuth', function () {
    Http::fake([
        'oauth2.googleapis.com/token' => Http::response(['access_token' => 'akses', 'refresh_token' => 'segar', 'expires_in' => 3600]),
        'www.googleapis.com/drive/v3/about*' => Http::response(['user' => ['emailAddress' => 'lppm@kampus.ac.id']]),
        'www.googleapis.com/drive/v3/files*' => Http::response(['id' => 'folder-baru']),
    ]);

    $this->actingAs($this->admin)->get(route('sistem.pencadangan.index'))->assertOk()
        ->assertSee('Salinan ke Google Drive')->assertSee(route('sistem.pencadangan.drive.kembali'))
        ->assertSee('Tidak tersedia')->assertSee('akun email institusi')->assertDontSee('Hubungkan akun Google');
    expect(app(CadanganDrive::class)->status())->toBe('tidak_tersedia');

    $this->actingAs($this->admin)->put(route('sistem.pencadangan.drive.update'), ['client_id' => 'klien.apps.googleusercontent.com', 'client_secret' => 'rahasia'])
        ->assertSessionHasNoErrors();
    expect(Pengaturan::nilai('gdrive.client_secret'))->not->toBe('rahasia');

    $arah = $this->actingAs($this->admin)->get(route('sistem.pencadangan.drive.hubungkan'))->assertRedirect()->headers->get('Location');
    parse_str(parse_url($arah, PHP_URL_QUERY), $q);
    expect($arah)->toStartWith('https://accounts.google.com/o/oauth2/v2/auth?')
        ->and($q)->toMatchArray(['scope' => CadanganDrive::SCOPE, 'access_type' => 'offline', 'client_id' => 'klien.apps.googleusercontent.com']);

    $this->actingAs($this->admin)->get(route('sistem.pencadangan.drive.kembali', ['state' => 'palsu', 'code' => 'x']))->assertSessionHasErrors('drive');
    $this->actingAs($this->admin)->get(route('sistem.pencadangan.drive.hubungkan'));
    $state = session('gdrive-oauth-state');
    $this->actingAs($this->admin)->get(route('sistem.pencadangan.drive.kembali', ['state' => $state, 'code' => 'kode-1']))
        ->assertRedirect(route('sistem.pencadangan.index'))->assertSessionHasNoErrors();

    $drive = app(CadanganDrive::class);
    expect($drive->status())->toBe('terhubung')->and($drive->akun())->toBe('lppm@kampus.ac.id')
        ->and(Pengaturan::nilai('gdrive.folder_id'))->toBe('folder-baru');
    Http::assertSent(fn (Request $r) => $r->url() === 'https://oauth2.googleapis.com/token' && $r['code'] === 'kode-1' && $r['client_secret'] === 'rahasia');

    $this->actingAs($this->admin)->delete(route('sistem.pencadangan.drive.destroy'));
    expect($drive->terhubung())->toBeFalse()->and($drive->clientId())->toBe('klien.apps.googleusercontent.com');
});

test('each backup is copied to Drive, and pruned automatic ones leave Drive too', function () {
    driveTerhubung();
    $cadangan = app(Pencadangan::class);
    $drive = app(CadanganDrive::class);

    $this->travelTo(Carbon::parse('2026-11-30 10:00'));
    $manual = $cadangan->buat();
    foreach (range(1, 8) as $hari) {
        $this->travelTo(Carbon::parse('2026-12-01 02:00')->addDays(($hari - 1) * 2));
        $cadangan->buat(otomatis: true);
    }

    expect($drive->berkas())->toHaveCount(Pencadangan::SIMPAN_OTOMATIS + 1)
        ->toHaveKey($manual)->not->toHaveKey('cadangan-20261201-020000-otomatis.zip')
        ->and($drive->hasilTerakhir())->toStartWith('berhasil')
        ->and($cadangan->terakhirDisalinKeluar())->not->toBeNull();
    Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/files/berkas-2'));
    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'uploadType=resumable') && $r['parents'] === ['folder-1'] && $r->hasHeader('X-Upload-Content-Length'));

    // Deleting from the server keeps the Drive copy but stops tracking it.
    $cadangan->hapus($manual);
    expect($drive->berkas())->not->toHaveKey($manual);
    Http::assertNotSent(fn (Request $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/files/berkas-1'));
});

test('a failed upload keeps the backup, is shown, and can be sent again by hand', function () {
    driveTerhubung('basi');

    $nama = app(Pencadangan::class)->buat();
    expect(app(Pencadangan::class)->daftar())->toHaveCount(1)
        ->and(app(CadanganDrive::class)->hasilTerakhir())->toStartWith('gagal')->toContain('Hubungkan ulang')
        // A token Google no longer honours leaves Drive not connected.
        ->and(app(CadanganDrive::class)->status())->toBe('tidak_terhubung');
    $this->actingAs($this->admin)->get(route('sistem.pencadangan.index'))->assertSee('Tidak terhubung')->assertSee('Hubungkan akun Google');

    Pengaturan::simpan('gdrive.refresh_token', Crypt::encryptString('segar'));
    $this->actingAs($this->admin)->post(route('sistem.pencadangan.drive.kirim', $nama))->assertSessionHasNoErrors();
    expect(app(CadanganDrive::class)->berkas())->toHaveKey($nama);
    $this->actingAs($this->admin)->get(route('sistem.pencadangan.index'))->assertSee('di Drive')->assertDontSee('Kirim ke Drive');
    $this->actingAs($this->admin)->post(route('sistem.pencadangan.drive.kirim', 'lain.zip'))->assertNotFound();
});

test('the system admin is reminded when no backup has left the server for a week', function () {
    $cadangan = app(Pencadangan::class);
    expect($cadangan->perluDiingatkan())->toBeFalse();

    $nama = $cadangan->buat();
    expect($cadangan->perluDiingatkan())->toBeTrue();
    $this->actingAs($this->admin)->get(route('profile.edit'))->assertSee('tidak ada cadangan yang disalin keluar server');

    $this->actingAs($this->admin)->get(route('sistem.pencadangan.unduh', $nama));
    expect($cadangan->perluDiingatkan())->toBeFalse();
    $this->actingAs($this->admin)->get(route('profile.edit'))->assertDontSee('tidak ada cadangan yang disalin keluar server');

    $this->travel(8)->days();
    expect($cadangan->perluDiingatkan())->toBeTrue();
});

test('only the system admin reaches the Drive settings', function () {
    $dosen = User::factory()->create();
    $dosen->assignRole(Role::DOSEN);

    $this->actingAs($dosen)->put(route('sistem.pencadangan.drive.update'), ['client_id' => 'x'])->assertForbidden();
    $this->actingAs($dosen)->get(route('sistem.pencadangan.drive.hubungkan'))->assertForbidden();
    $this->actingAs($dosen)->get(route('profile.edit'))->assertDontSee('disalin keluar server');
});

test('a connection is saved only once its folder exists on Drive', function () {
    Http::fake([
        'oauth2.googleapis.com/token' => Http::response(['access_token' => 'akses', 'refresh_token' => 'segar']),
        'www.googleapis.com/drive/v3/about*' => Http::response(['user' => ['emailAddress' => 'lppm@kampus.ac.id']]),
        'www.googleapis.com/drive/v3/files*' => Http::response(['error' => ['message' => 'Rate limit']], 500),
    ]);
    Pengaturan::simpan('gdrive.client_id', 'klien');
    Pengaturan::simpan('gdrive.client_secret', Crypt::encryptString('rahasia'));

    expect(fn () => app(CadanganDrive::class)->sambungkan('kode', null))->toThrow(RuntimeException::class, 'Rate limit');
    expect(app(CadanganDrive::class)->status())->toBe('tidak_terhubung')->and(app(CadanganDrive::class)->akun())->toBeNull();
});

test('a temporary failure on Drive keeps it connected', function () {
    Http::fake([
        'oauth2.googleapis.com/token' => Http::response(['access_token' => 'akses']),
        'www.googleapis.com/upload/drive/v3/files*' => Http::response(['error' => ['message' => 'Server sibuk']], 503),
    ]);
    Pengaturan::simpan('gdrive.client_id', 'klien');
    Pengaturan::simpan('gdrive.client_secret', Crypt::encryptString('rahasia'));
    Pengaturan::simpan('gdrive.refresh_token', Crypt::encryptString('segar'));
    Pengaturan::simpan('gdrive.folder_id', 'folder-1');

    app(Pencadangan::class)->buat();
    expect(app(CadanganDrive::class)->status())->toBe('terhubung')
        ->and(app(CadanganDrive::class)->hasilTerakhir())->toStartWith('gagal')->toContain('Server sibuk');
});
