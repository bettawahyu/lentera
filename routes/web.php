<?php

use App\Http\Controllers\Admin\AturanKuotaController;
use App\Http\Controllers\Admin\KontrakController;
use App\Http\Controllers\Admin\KriteriaPenilaianController;
use App\Http\Controllers\Admin\MonevController;
use App\Http\Controllers\Admin\PenetapanController;
use App\Http\Controllers\Admin\PenugasanReviewerController;
use App\Http\Controllers\Admin\PeriodeHibahController;
use App\Http\Controllers\Admin\PimpinanUnitController;
use App\Http\Controllers\Admin\SeleksiController;
use App\Http\Controllers\Admin\SkemaHibahController;
use App\Http\Controllers\Admin\TemplatCetakController;
use App\Http\Controllers\Admin\TemplateDokumenController as KelolaTemplateController;
use App\Http\Controllers\CetakController;
use App\Http\Controllers\DataDosenController;
use App\Http\Controllers\Kelola\PengumumanController as KelolaPengumumanController;
use App\Http\Controllers\NotifikasiController;
use App\Http\Controllers\PelaksanaanController;
use App\Http\Controllers\PemantauanController;
use App\Http\Controllers\PencairanController;
use App\Http\Controllers\PengesahanController;
use App\Http\Controllers\PengumumanController;
use App\Http\Controllers\PimpinanController;
use App\Http\Controllers\ProfilDosenController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProposalBagianController;
use App\Http\Controllers\ProposalController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\RiwayatPendidikanController;
use App\Http\Controllers\Sistem\BidangFokusController;
use App\Http\Controllers\Sistem\CadanganDriveController;
use App\Http\Controllers\Sistem\FakultasController;
use App\Http\Controllers\Sistem\IdentitasAplikasiController;
use App\Http\Controllers\Sistem\ImporController;
use App\Http\Controllers\Sistem\IntegrasiSintaController;
use App\Http\Controllers\Sistem\JenisLuaranController;
use App\Http\Controllers\Sistem\LogAktivitasController;
use App\Http\Controllers\Sistem\PencadanganController;
use App\Http\Controllers\Sistem\PengaturanEmailController;
use App\Http\Controllers\Sistem\PenggunaController;
use App\Http\Controllers\Sistem\PeringkatJurnalController;
use App\Http\Controllers\Sistem\ProgramStudiController;
use App\Http\Controllers\Sistem\RumpunIlmuController;
use App\Http\Controllers\TemplateDokumenController;
use App\Http\Controllers\UndanganController;
use App\Http\Controllers\UnduhDataController;
use App\Http\Controllers\VerifikasiController;
use App\Models\Pengumuman;
use App\Models\Role;
use App\Services\Cetak\DokumenCetak;
use App\Services\IdentitasAplikasi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Logo, favicon and landing background are public: the landing and login pages use them.
Route::get('/identitas/{jenis}', [IdentitasAplikasiController::class, 'berkas'])
    ->whereIn('jenis', array_keys(IdentitasAplikasi::BERKAS))->name('identitas.berkas');

Route::get('/dashboard', function (Request $request) {
    return view('dashboard', [
        'pengumuman' => Pengumuman::tampil()->untuk($request->user())->limit(5)->get(),
    ]);
})->middleware(['auth', 'verified'])->name('dashboard');

// The account page (login email and password) stays open before the email is verified.
// Users cannot delete their own account; admins switch accounts off instead.
Route::middleware('auth')->group(function () {
    Route::get('/akun', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::redirect('/profile', '/akun', 301);
    Route::post('/profile/foto', [ProfileController::class, 'updateFoto'])->name('profile.foto.update');
    Route::delete('/profile/foto', [ProfileController::class, 'destroyFoto'])->name('profile.foto.destroy');
    Route::get('/foto-profil/{user}', [ProfileController::class, 'foto'])->name('foto-profil.show');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/pengumuman', [PengumumanController::class, 'index'])->name('pengumuman.index');
    Route::get('/pengumuman/{pengumuman}', [PengumumanController::class, 'show'])->name('pengumuman.show');
    Route::get('/pengumuman/{pengumuman}/lampiran', [PengumumanController::class, 'lampiran'])->name('pengumuman.lampiran');
    Route::get('/pengumuman/{pengumuman}/gambar', [PengumumanController::class, 'gambar'])->name('pengumuman.gambar');

    Route::get('/templat/{template}/unduh', [TemplateDokumenController::class, 'unduh'])->name('templat.unduh');

    Route::get('/notifikasi', [NotifikasiController::class, 'index'])->name('notifikasi.index');
    Route::get('/notifikasi/{id}', [NotifikasiController::class, 'buka'])->name('notifikasi.buka');
    Route::post('/notifikasi/baca-semua', [NotifikasiController::class, 'bacaSemua'])->name('notifikasi.baca-semua');
});

// Announcements are kept by LPPM admins and operators.
Route::middleware(['auth', 'verified', 'can:kelola-pengumuman'])->prefix('kelola')->name('kelola.')->group(function () {
    Route::resource('pengumuman', KelolaPengumumanController::class)->except('show')
        ->parameters(['pengumuman' => 'pengumuman']);
});

// Excel downloads of proposals and of publications, HKI and patents.
Route::middleware(['auth', 'verified', 'can:unduh-data'])->prefix('unduh-data')->name('unduh-data.')->controller(UnduhDataController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/proposal', 'proposal')->name('proposal');
    Route::get('/publikasi-ki', 'karya')->name('karya');
});

// Lecturers' full qualifications; unit heads see only their unit's lecturers.
Route::middleware(['auth', 'verified', 'can:lihat-data-dosen'])->prefix('data-dosen')->name('data-dosen.')->controller(DataDosenController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/unduh', 'unduh')->name('unduh');
    Route::get('/unduh-semua', 'unduhSemua')->name('unduh-semua');
    Route::patch('/{dosen}/aktif', 'aktif')->middleware('role:'.Role::ADMIN_LPPM)->name('aktif');
});

Route::middleware(['auth', 'verified', 'role:'.Role::DOSEN])->group(function () {
    Route::get('/profil-dosen', [ProfilDosenController::class, 'edit'])->name('profil-dosen.edit');
    Route::put('/profil-dosen', [ProfilDosenController::class, 'update'])->name('profil-dosen.update');
    Route::post('/profil-dosen/sinkron-sinta', [ProfilDosenController::class, 'sinkronSinta'])->name('profil-dosen.sinkron-sinta');
    Route::put('/profil-dosen/metrik-sinta', [ProfilDosenController::class, 'updateMetrik'])->name('profil-dosen.metrik-sinta');
    Route::post('/profil-dosen/metrik-sinta/tempel', [ProfilDosenController::class, 'tempelMetrik'])->name('profil-dosen.metrik-sinta.tempel');
    Route::resource('profil-dosen/pendidikan', RiwayatPendidikanController::class)->only(['store', 'edit', 'update', 'destroy'])
        ->parameters(['pendidikan' => 'riwayat'])->names('profil-dosen.pendidikan');

    Route::get('/proposal', [ProposalController::class, 'index'])->name('proposal.index');
    Route::get('/hibah/{periode}/proposal/buat', [ProposalController::class, 'create'])->name('proposal.create');
    Route::post('/hibah/{periode}/proposal', [ProposalController::class, 'store'])->name('proposal.store');
    Route::put('/proposal/{proposal}', [ProposalController::class, 'update'])->name('proposal.update');
    Route::delete('/proposal/{proposal}', [ProposalController::class, 'destroy'])->name('proposal.destroy');
    Route::post('/proposal/{proposal}/kirim', [ProposalController::class, 'kirim'])->name('proposal.kirim');

    Route::controller(ProposalBagianController::class)->prefix('/proposal/{proposal}')->name('proposal.')->group(function () {
        Route::post('/anggota', 'tambahAnggota')->name('anggota.store');
        Route::delete('/anggota/{anggota}', 'hapusAnggota')->name('anggota.destroy');
        Route::post('/mitra', 'tambahMitra')->name('mitra.store');
        Route::delete('/mitra/{mitra}', 'hapusMitra')->name('mitra.destroy');
        Route::post('/rab', 'tambahRab')->name('rab.store');
        Route::delete('/rab/{rab}', 'hapusRab')->name('rab.destroy');
        Route::post('/luaran', 'tambahLuaran')->name('luaran.store');
        Route::delete('/luaran/{luaran}', 'hapusLuaran')->name('luaran.destroy');
        Route::post('/substansi', 'unggahSubstansi')->name('substansi.store');
    });

    Route::get('/pelaksanaan', [PelaksanaanController::class, 'index'])->name('pelaksanaan.index');

    Route::get('/undangan/{token}', [UndanganController::class, 'show'])->name('undangan.show');
    Route::post('/undangan/{token}', [UndanganController::class, 'jawab'])->name('undangan.jawab');
});

// The proposal page is shared by the team, LPPM and faculty heads; ProposalPolicy decides.
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/proposal/{proposal}', [ProposalController::class, 'show'])->name('proposal.show');
    Route::get('/proposal/{proposal}/substansi', [ProposalBagianController::class, 'unduhSubstansi'])->name('proposal.substansi.show');

    // The team writes the logbook and reports; AlurPelaksanaan checks who.
    Route::controller(PelaksanaanController::class)->prefix('/pelaksanaan/{proposal}')->name('pelaksanaan.')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::post('/logbook', 'storeLogbook')->name('logbook.store');
        Route::delete('/logbook/{logbook}', 'destroyLogbook')->name('logbook.destroy');
        Route::post('/laporan-kemajuan', 'storeLaporanKemajuan')->name('laporan-kemajuan.store');
        Route::post('/laporan-akhir', 'storeLaporanAkhir')->name('laporan-akhir.store');
        Route::put('/luaran/{luaran}', 'updateLuaran')->name('luaran.update');
        Route::get('/berkas/{berkas}', 'berkas')->name('berkas');
    });
    Route::redirect('/proposal/{proposal}/pelaksanaan', '/pelaksanaan/{proposal}', 301);
});

Route::middleware(['auth', 'verified', 'role:'.Role::OPERATOR.','.Role::ADMIN_LPPM])->group(function () {
    Route::get('/pemantauan', [PemantauanController::class, 'index'])->name('pemantauan.index');
    Route::get('/verifikasi', [VerifikasiController::class, 'index'])->name('verifikasi.index');
    Route::post('/verifikasi/laporan/{laporan}', [VerifikasiController::class, 'laporan'])->name('verifikasi.laporan');
    Route::post('/verifikasi/luaran/{luaran}', [VerifikasiController::class, 'luaran'])->name('verifikasi.luaran');
});

Route::middleware(['auth', 'verified', 'role:'.Role::REVIEWER])->prefix('review')->name('review.')->group(function () {
    Route::get('/', [ReviewController::class, 'index'])->name('index');
    Route::get('/{penilaian}', [ReviewController::class, 'show'])->name('show');
    Route::put('/{penilaian}', [ReviewController::class, 'update'])->name('update');
    Route::get('/{penilaian}/substansi', [ReviewController::class, 'substansi'])->name('substansi');
    Route::get('/{penilaian}/laporan/{berkas}', [ReviewController::class, 'laporan'])->name('laporan');
});

// Finance records tranches; LPPM admins only look.
Route::middleware(['auth', 'verified', 'role:'.Role::KEUANGAN.','.Role::ADMIN_LPPM])->prefix('pencairan')->name('pencairan.')->group(function () {
    Route::get('/', [PencairanController::class, 'index'])->name('index');
    Route::post('/{proposal}/termin-1', [PencairanController::class, 'store'])->name('store');
    Route::post('/{proposal}/termin-2', [PencairanController::class, 'storeTermin2'])->name('termin-2.store');
    Route::get('/bukti/{pencairan}', [PencairanController::class, 'bukti'])->name('bukti');
});

Route::middleware(['auth', 'verified', 'role:'.Role::PIMPINAN_UNIT])->prefix('pengesahan')->name('pengesahan.')->group(function () {
    Route::get('/', [PengesahanController::class, 'index'])->name('index');
    Route::post('/{proposal}/sahkan', [PengesahanController::class, 'sahkan'])->name('sahkan');
    Route::post('/{proposal}/tolak', [PengesahanController::class, 'tolak'])->name('tolak');
});

// The LPPM or institution head only reads the summary.
Route::middleware(['auth', 'verified', 'role:'.Role::PIMPINAN])->prefix('pimpinan')->name('pimpinan.')->group(function () {
    Route::get('/', [PimpinanController::class, 'index'])->name('index');
});

Route::middleware(['auth', 'verified', 'role:'.Role::ADMIN_SISTEM])->prefix('sistem')->name('sistem.')->group(function () {
    Route::redirect('/', '/sistem/pengguna')->name('dashboard');
    Route::resource('pengguna', PenggunaController::class)->except(['show', 'destroy'])
        ->parameters(['pengguna' => 'pengguna']);
    // Accounts are switched off, never deleted.
    Route::patch('pengguna/{pengguna}/aktif', [PenggunaController::class, 'aktif'])->name('pengguna.aktif');

    // Reference data is switched off rather than deleted, so there is no destroy.
    Route::resource('unit', FakultasController::class)->except(['show', 'destroy'])
        ->names('fakultas')->parameters(['unit' => 'fakultas']);
    Route::resource('prodi', ProgramStudiController::class)->except(['index', 'show', 'destroy']);
    Route::resource('rumpun-ilmu', RumpunIlmuController::class)->except(['show', 'destroy']);
    Route::resource('bidang-fokus', BidangFokusController::class)->except(['show', 'destroy'])
        ->parameters(['bidang-fokus' => 'bidang_fokus']);
    Route::resource('peringkat-jurnal', PeringkatJurnalController::class)->except(['show', 'destroy']);
    Route::resource('jenis-luaran', JenisLuaranController::class)->except(['show', 'destroy']);

    Route::get('log-aktivitas', [LogAktivitasController::class, 'index'])->name('log-aktivitas.index');

    Route::controller(PencadanganController::class)->prefix('pencadangan')->name('pencadangan.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::put('/', 'update')->name('update');
        Route::post('/', 'store')->middleware('throttle:3,1')->name('store');
        Route::controller(CadanganDriveController::class)->prefix('drive')->name('drive.')->group(function () {
            Route::put('/', 'update')->name('update');
            Route::delete('/', 'destroy')->name('destroy');
            Route::get('/hubungkan', 'hubungkan')->name('hubungkan');
            Route::get('/kembali', 'kembaliDariGoogle')->name('kembali');
            Route::post('/{nama}', 'kirim')->where('nama', '[A-Za-z0-9._-]+\.zip')->middleware('throttle:6,1')->name('kirim');
        });
        Route::get('/{nama}', 'unduh')->where('nama', '[A-Za-z0-9._-]+\.zip')->name('unduh');
        Route::delete('/{nama}', 'destroy')->where('nama', '[A-Za-z0-9._-]+\.zip')->name('destroy');
    });

    Route::controller(PengaturanEmailController::class)->prefix('email')->name('email.')->group(function () {
        Route::get('/', 'edit')->name('edit');
        Route::put('/', 'update')->name('update');
        Route::post('/uji', 'uji')->middleware('throttle:6,1')->name('uji');
    });

    Route::controller(IntegrasiSintaController::class)->prefix('sinta')->name('sinta.')->group(function () {
        Route::get('/', 'edit')->name('edit');
        Route::put('/', 'update')->name('update');
        Route::post('/uji', 'uji')->middleware('throttle:6,1')->name('uji');
    });

    Route::controller(IdentitasAplikasiController::class)->prefix('identitas')->name('identitas.')->group(function () {
        Route::get('/', 'edit')->name('edit');
        Route::put('/', 'update')->name('update');
        Route::delete('/{jenis}', 'hapusBerkas')->whereIn('jenis', array_keys(IdentitasAplikasi::BERKAS))->name('berkas.destroy');
    });

    Route::controller(ImporController::class)->prefix('impor/{jenis}')->name('impor.')
        ->whereIn('jenis', ['prodi', 'rumpun-ilmu', 'pengguna'])->group(function () {
            Route::get('/', 'create')->name('create');
            Route::get('/templat', 'templat')->name('templat');
            Route::post('/periksa', 'periksa')->name('periksa');
            Route::post('/simpan', 'simpan')->name('simpan');
        });
});

Route::middleware(['auth', 'verified', 'role:'.Role::ADMIN_LPPM])->prefix('admin')->name('admin.')->group(function () {
    Route::view('/', 'admin.dashboard')->name('dashboard');

    Route::resource('skema', SkemaHibahController::class)->except(['show', 'destroy']);
    Route::resource('periode', PeriodeHibahController::class)->except(['show', 'destroy']);
    Route::resource('template', KelolaTemplateController::class)->except(['show', 'destroy']);
    Route::get('/kuota', [AturanKuotaController::class, 'edit'])->name('kuota.edit');
    Route::put('/kuota', [AturanKuotaController::class, 'update'])->name('kuota.update');

    Route::controller(TemplatCetakController::class)->prefix('templat-cetak')->name('templat-cetak.')
        ->whereIn('kode', array_keys(DokumenCetak::JENIS))->group(function () {
            Route::get('/', 'index')->name('index');
            Route::put('/pengaturan', 'pengaturan')->name('pengaturan');
            Route::get('/{kode}', 'edit')->name('edit');
            Route::put('/{kode}', 'update')->name('update');
            Route::match(['post', 'put'], '/{kode}/pratinjau', 'pratinjau')->name('pratinjau');
            Route::delete('/{kode}', 'destroy')->name('destroy');
        });

    Route::post('/periode/{periode}/kriteria', [KriteriaPenilaianController::class, 'store'])->name('periode.kriteria.store');
    Route::delete('/periode/{periode}/kriteria/{kriteria}', [KriteriaPenilaianController::class, 'destroy'])->name('periode.kriteria.destroy');

    Route::get('/seleksi', [SeleksiController::class, 'index'])->name('seleksi.index');
    Route::post('/seleksi/{proposal}/lolos', [SeleksiController::class, 'lolos'])->name('seleksi.lolos');
    Route::post('/seleksi/{proposal}/kembalikan', [SeleksiController::class, 'kembalikan'])->name('seleksi.kembalikan');
    Route::post('/seleksi/{proposal}/tolak', [SeleksiController::class, 'tolak'])->name('seleksi.tolak');

    Route::controller(PenetapanController::class)->prefix('penetapan')->name('penetapan.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{periode}', 'show')->name('show');
        Route::post('/{periode}', 'store')->name('store');
        Route::post('/{periode}/sk', 'sk')->name('sk');
    });

    Route::get('/pimpinan-unit', [PimpinanUnitController::class, 'index'])->name('pimpinan-unit.index');
    Route::put('/pimpinan-unit/{user}', [PimpinanUnitController::class, 'update'])->name('pimpinan-unit.update');

    Route::get('/kontrak', [KontrakController::class, 'index'])->name('kontrak.index');
    Route::post('/kontrak/{proposal}', [KontrakController::class, 'store'])->name('kontrak.store');

    Route::controller(MonevController::class)->prefix('monev')->name('monev.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/{proposal}', 'store')->name('store');
        Route::delete('/{proposal}/penilaian/{penilaian}', 'destroy')->name('destroy');
        Route::post('/{proposal}/penilaian/{penilaian}/buka', 'bukaKembali')->name('buka');
    });

    Route::controller(PenugasanReviewerController::class)->prefix('review')->name('review.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{proposal}', 'show')->name('show');
        Route::post('/{proposal}', 'store')->name('store');
        Route::delete('/{proposal}/penilaian/{penilaian}', 'destroy')->name('destroy');
        Route::post('/{proposal}/penilaian/{penilaian}/buka', 'bukaKembali')->name('buka');
    });
});

require __DIR__.'/karya.php';
require __DIR__.'/riwayat.php';
require __DIR__.'/auth.php';

// Printed documents (PDF) for a proposal, a review or a call, each from its template.
Route::get('/cetak/{kode}/{id}', [CetakController::class, 'show'])->middleware(['auth', 'verified'])
    ->whereIn('kode', array_keys(DokumenCetak::JENIS))->whereNumber('id')->name('cetak.dokumen');
