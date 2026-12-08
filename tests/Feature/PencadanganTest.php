<?php

use App\Models\LogAktivitas;
use App\Models\Pengaturan;
use App\Models\Role;
use App\Models\User;
use App\Services\Pencadangan;
use App\Services\TugasBerkala;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake();
    Pengaturan::simpan('cadangan.sertakan_berkas', '0');
});

function adminCadangan(): User
{
    $admin = User::factory()->create();
    $admin->assignRole(Role::ADMIN_SISTEM);

    return $admin;
}

test('a job is due once per period, from its time of day', function () {
    $tugas = app(TugasBerkala::class);
    $sekarang = Carbon::parse('2026-12-08 09:00');

    expect($tugas->jatuhTempo('harian', '07:00', null, $sekarang))->toBeTrue()
        ->and($tugas->jatuhTempo('harian', '07:00', Carbon::parse('2026-12-08 07:30'), $sekarang))->toBeFalse()
        ->and($tugas->jatuhTempo('harian', '07:00', Carbon::parse('2026-12-07 23:00'), $sekarang))->toBeTrue()
        ->and($tugas->jatuhTempo('harian', '10:00', Carbon::parse('2026-12-07 23:00'), $sekarang))->toBeFalse()
        ->and($tugas->jatuhTempo('harian', '10:00', Carbon::parse('2026-12-07 09:00'), $sekarang))->toBeTrue()
        // 8 Dec 2026 is a Tuesday: the weekly run was due from Monday 02:00.
        ->and($tugas->jatuhTempo('mingguan', '02:00', Carbon::parse('2026-12-06 03:00'), $sekarang))->toBeTrue()
        ->and($tugas->jatuhTempo('mingguan', '02:00', Carbon::parse('2026-12-07 02:30'), $sekarang))->toBeFalse()
        ->and($tugas->jatuhTempo(5, null, Carbon::parse('2026-12-08 08:56'), $sekarang))->toBeFalse()
        ->and($tugas->jatuhTempo(5, null, Carbon::parse('2026-12-08 08:55'), $sekarang))->toBeTrue()
        // Every two days counted from the last run: run on 6 Dec at 02:10, next from 8 Dec 02:00.
        ->and($tugas->jatuhTempo('hari:2', '02:00', null, $sekarang))->toBeTrue()
        ->and($tugas->jatuhTempo('hari:2', '02:00', Carbon::parse('2026-12-07 02:10'), $sekarang))->toBeFalse()
        ->and($tugas->jatuhTempo('hari:2', '02:00', Carbon::parse('2026-12-06 02:10'), $sekarang))->toBeTrue()
        ->and($tugas->jatuhTempo('hari:2', '10:00', Carbon::parse('2026-12-06 10:10'), $sekarang))->toBeFalse();
});

test('due jobs run once, and their bookkeeping stays out of the activity log', function () {
    Pengaturan::simpan('cadangan.aktif', '0');
    $tugas = app(TugasBerkala::class);

    $pertama = $tugas->jalankanYangJatuhTempo();
    expect($pertama)->toContain('pengumuman', 'bersihkan-log')->not->toContain('cadangan')
        ->and($tugas->jalankanYangJatuhTempo())->toBe([])
        ->and($tugas->hasil('pengumuman'))->toBe('berhasil')
        ->and(LogAktivitas::where('keterangan', 'like', 'tugas.%')->exists())->toBeFalse();
});

test('the automatic backup runs as a job only when switched on', function () {
    Pengaturan::simpan('cadangan.aktif', '1');
    Pengaturan::simpan('cadangan.jam', '00:00');

    expect(app(TugasBerkala::class)->jalankanYangJatuhTempo())->toContain('cadangan')
        ->and(app(Pencadangan::class)->daftar())->toHaveCount(1)
        ->and(app(Pencadangan::class)->daftar()[0]['nama'])->toEndWith('-otomatis.zip');
});

test('a backup holds the database; only the newest seven automatic ones are kept, manual ones stay', function () {
    $cadangan = app(Pencadangan::class);

    $this->travelTo(Carbon::parse('2026-11-30 10:00'));
    $manual = $cadangan->buat();
    foreach (range(1, 8) as $hari) {
        $this->travelTo(Carbon::parse('2026-12-01 02:00')->addDays(($hari - 1) * 2));
        $cadangan->buat(otomatis: true);
    }

    $daftar = $cadangan->daftar();
    expect($daftar->where('otomatis', true))->toHaveCount(Pencadangan::SIMPAN_OTOMATIS)
        ->and($daftar->pluck('nama'))->toContain($manual)->not->toContain('cadangan-20261201-020000-otomatis.zip')
        ->and($daftar[0]['nama'])->toBe('cadangan-20261215-020000-otomatis.zip');

    $zip = new ZipArchive;
    $zip->open(Storage::path('cadangan/'.$daftar[0]['nama']));
    expect($zip->locateName('database.sql'))->not->toBeFalse()
        ->and($zip->locateName('BACA-SAYA.txt'))->not->toBeFalse();
    $zip->close();
});

test('with cron chosen, visits stand aside while cron runs and take over when it stops', function () {
    $tugas = app(TugasBerkala::class);
    Pengaturan::simpan('jadwal.pemicu', 'cron');

    expect($tugas->cronHidup())->toBeFalse();
    $this->artisan('tugas:jalankan')->assertSuccessful();
    expect($tugas->cronHidup())->toBeTrue()->and($tugas->cronTerakhir())->not->toBeNull();

    $this->travel(61)->minutes();
    expect($tugas->cronHidup())->toBeFalse();
});

test('the admin sets the schedule, backs up now, downloads and deletes', function () {
    $admin = adminCadangan();

    $this->actingAs($admin)->put(route('sistem.pencadangan.update'), [
        'aktif' => '1', 'tiap_hari' => 3, 'jam' => '03:30', 'pemicu' => 'cron',
    ])->assertSessionHasNoErrors();
    $cadangan = app(Pencadangan::class);
    expect($cadangan->aktif())->toBeTrue()->and($cadangan->tiapHari())->toBe(3)
        ->and($cadangan->jam())->toBe('03:30')->and(app(TugasBerkala::class)->pemicu())->toBe('cron')
        ->and($cadangan->sertakanBerkas())->toBeFalse();

    $this->actingAs($admin)->post(route('sistem.pencadangan.store'))->assertSessionHasNoErrors();
    $nama = $cadangan->daftar()[0]['nama'];

    $this->actingAs($admin)->get(route('sistem.pencadangan.index'))->assertOk()->assertSee($nama)->assertSee('Pencadangan otomatis')
        ->assertSee('php artisan schedule:run')->assertSee('belum terdeteksi');
    $this->actingAs($admin)->get(route('sistem.pencadangan.unduh', $nama))->assertOk()->assertDownload($nama);
    $this->actingAs($admin)->get(route('sistem.pencadangan.unduh', 'lain.zip'))->assertNotFound();

    $this->actingAs($admin)->delete(route('sistem.pencadangan.destroy', $nama))->assertRedirect();
    expect($cadangan->daftar())->toBeEmpty();
});

test('only the system admin reaches backups', function () {
    $dosen = User::factory()->create();
    $dosen->assignRole(Role::DOSEN);

    $this->actingAs($dosen)->get(route('sistem.pencadangan.index'))->assertForbidden();
    $this->actingAs($dosen)->post(route('sistem.pencadangan.store'))->assertForbidden();
});
