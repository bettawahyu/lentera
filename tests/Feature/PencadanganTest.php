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
        ->and($tugas->jatuhTempo(5, null, Carbon::parse('2026-12-08 08:55'), $sekarang))->toBeTrue();
});

test('due jobs run once, and their bookkeeping stays out of the activity log', function () {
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

test('a backup holds the database and only the newest are kept', function () {
    Pengaturan::simpan('cadangan.simpan', '2');
    $cadangan = app(Pencadangan::class);

    foreach (['2026-12-01 02:00', '2026-12-02 02:00', '2026-12-03 02:00'] as $waktu) {
        $this->travelTo(Carbon::parse($waktu));
        $cadangan->buat();
    }

    $daftar = $cadangan->daftar();
    expect($daftar->pluck('nama')->all())->toBe(['cadangan-20261203-020000.zip', 'cadangan-20261202-020000.zip']);

    $zip = new ZipArchive;
    $zip->open(Storage::path('cadangan/cadangan-20261203-020000.zip'));
    expect($zip->locateName('database.sql'))->not->toBeFalse()
        ->and($zip->locateName('BACA-SAYA.txt'))->not->toBeFalse();
    $zip->close();
});

test('the admin sets the schedule, backs up now, downloads and deletes', function () {
    $admin = adminCadangan();

    $this->actingAs($admin)->put(route('sistem.pencadangan.update'), [
        'aktif' => '1', 'frekuensi' => 'mingguan', 'jam' => '03:30', 'simpan' => 5,
    ])->assertSessionHasNoErrors();
    $cadangan = app(Pencadangan::class);
    expect($cadangan->aktif())->toBeTrue()->and($cadangan->frekuensi())->toBe('mingguan')
        ->and($cadangan->jam())->toBe('03:30')->and($cadangan->jumlahDisimpan())->toBe(5)
        ->and($cadangan->sertakanBerkas())->toBeFalse();

    $this->actingAs($admin)->post(route('sistem.pencadangan.store'))->assertSessionHasNoErrors();
    $nama = $cadangan->daftar()[0]['nama'];

    $this->actingAs($admin)->get(route('sistem.pencadangan.index'))->assertOk()->assertSee($nama)->assertSee('Pencadangan otomatis');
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
