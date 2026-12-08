<?php

use App\Services\AlurPelaksanaan;
use App\Services\AlurProposal;
use App\Services\AlurReview;
use App\Services\Pencadangan;
use App\Services\SiaranPengumuman;
use App\Services\TugasBerkala;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('proposal:tutup-lewat-batas', function (AlurProposal $alur) {
    $this->info($alur->tutupYangLewatBatas().' proposal ditutup karena batas perbaikan lewat.');
})->purpose('Tandai proposal yang dikembalikan dan lewat batas perbaikan sebagai tidak didanai');

Artisan::command('pengumuman:kirim-notifikasi', function (SiaranPengumuman $siaran) {
    $this->info($siaran->kirimYangTerbit().' pengumuman dikirim ke pembacanya.');
})->purpose('Kirim notifikasi untuk pengumuman terjadwal yang sudah terbit');

Artisan::command('review:ingatkan', function (AlurReview $review) {
    $this->info($review->ingatkanBatasSeleksi().' reviewer diingatkan.');
})->purpose('Ingatkan reviewer yang belum mengirim penilaian tiga hari sebelum batas seleksi');

Artisan::command('laporan:ingatkan', function (AlurPelaksanaan $pelaksanaan) {
    $this->info($pelaksanaan->ingatkanTenggat().' ketua diingatkan.');
})->purpose('Ingatkan ketua 14, 7, dan 1 hari sebelum batas laporan kemajuan dan laporan akhir');

Artisan::command('cadangan:buat', function (Pencadangan $cadangan) {
    $this->info('Cadangan dibuat: '.$cadangan->buat());
})->purpose('Buat cadangan basis data dan berkas unggahan sekarang');

Artisan::command('tugas:jalankan', function (TugasBerkala $tugas) {
    $jalan = $tugas->jalankanYangJatuhTempo();
    $this->info($jalan === [] ? 'Tidak ada tugas yang jatuh tempo.' : 'Dijalankan: '.implode(', ', $jalan));
})->purpose('Jalankan tugas berkala yang jatuh tempo (pengingat, pengumuman, pembersihan log, pencadangan)');

// Every recurring job, with its own time and period, lives in TugasBerkala.
// Visits run them when there is no cron; with a cron calling schedule:run,
// this does the same, and each job still runs once per period.
Schedule::command('tugas:jalankan')->everyMinute()->withoutOverlapping();
