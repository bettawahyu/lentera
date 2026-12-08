<?php

namespace App\Services;

use App\Models\LogAktivitas;
use App\Models\Pengaturan;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The app's recurring jobs, run without needing a cron job: after a page has
 * been sent, a visit checks (at most once a minute) which jobs are due and
 * runs them. Each job remembers when it last ran, so it runs once per period
 * whoever triggers it, and a server cron calling `schedule:run` works the same.
 */
class TugasBerkala
{
    private const KUNCI_KUNJUNGAN = 'tugas-berkala-cek';

    private const KUNCI_KUNCI = 'tugas-berkala-jalan';

    public const PEMICU = [
        'kunjungan' => 'Kunjungan pengguna (shared hosting, tanpa cron)',
        'cron' => 'Cron server (VPS), menjalankan schedule:run tiap menit',
    ];

    /** With cron chosen, visits take over again when cron has not run for this long. */
    private const CRON_DIANGGAP_MATI_MENIT = 60;

    public function __construct(private Pencadangan $cadangan) {}

    /**
     * Every job with its label, the earliest time of day it may run, and how
     * often: 'harian', 'mingguan', 'hari:N' (every N days counted from the
     * last run), or a number of minutes.
     *
     * @return array<string, array{label: string, jam: ?string, tiap: string|int, jalankan: Closure(): void}>
     */
    public function daftar(): array
    {
        return [
            'proposal-lewat-batas' => ['label' => 'Tutup proposal yang lewat batas perbaikan', 'jam' => '00:10', 'tiap' => 'harian',
                'jalankan' => fn () => Artisan::call('proposal:tutup-lewat-batas')],
            'pengumuman' => ['label' => 'Kirim notifikasi pengumuman terjadwal', 'jam' => null, 'tiap' => 5,
                'jalankan' => fn () => Artisan::call('pengumuman:kirim-notifikasi')],
            'ingat-review' => ['label' => 'Ingatkan reviewer', 'jam' => '07:00', 'tiap' => 'harian',
                'jalankan' => fn () => Artisan::call('review:ingatkan')],
            'ingat-laporan' => ['label' => 'Ingatkan ketua soal batas laporan', 'jam' => '07:05', 'tiap' => 'harian',
                'jalankan' => fn () => Artisan::call('laporan:ingatkan')],
            'bersihkan-log' => ['label' => 'Hapus log aktivitas lebih dari setahun', 'jam' => '01:00', 'tiap' => 'harian',
                'jalankan' => fn () => Artisan::call('model:prune', ['--model' => [LogAktivitas::class]])],
            'cadangan' => ['label' => 'Pencadangan otomatis', 'jam' => $this->cadangan->jam(), 'tiap' => 'hari:'.$this->cadangan->tiapHari(),
                'jalankan' => fn () => $this->cadangan->buat(otomatis: true)],
        ];
    }

    /**
     * Called after a page is sent. Checks at most once a minute.
     */
    public function setelahKunjungan(): void
    {
        if ($this->pemicu() === 'cron' && $this->cronHidup()) {
            return;
        }
        if (! Cache::add(self::KUNCI_KUNJUNGAN, true, 60)) {
            return;
        }
        $this->jalankanYangJatuhTempo();
    }

    /**
     * Runs every due job once, unless another visit is running them already.
     *
     * @return list<string> the jobs that ran
     */
    public function jalankanYangJatuhTempo(): array
    {
        $kunci = Cache::lock(self::KUNCI_KUNCI, 1800);
        if (! $kunci->get()) {
            return [];
        }

        $jalan = [];
        try {
            ignore_user_abort(true);
            foreach ($this->daftar() as $nama => $tugas) {
                if ($nama === 'cadangan' && ! $this->cadangan->aktif()) {
                    continue;
                }
                if (! $this->jatuhTempo($tugas['tiap'], $tugas['jam'], $this->terakhir($nama))) {
                    continue;
                }
                // Marked first, so a job that keeps failing is not retried on every visit.
                Pengaturan::simpan("tugas.{$nama}.terakhir_at", now()->toIso8601String());
                try {
                    $tugas['jalankan']();
                    Pengaturan::simpan("tugas.{$nama}.hasil", 'berhasil');
                } catch (Throwable $e) {
                    Log::error("Tugas berkala {$nama} gagal: {$e->getMessage()}", ['exception' => $e]);
                    Pengaturan::simpan("tugas.{$nama}.hasil", 'gagal: '.mb_substr($e->getMessage(), 0, 200));
                }
                $jalan[] = $nama;
            }
        } finally {
            $kunci->release();
        }

        return $jalan;
    }

    public function pemicu(): string
    {
        $nilai = Pengaturan::nilai('jadwal.pemicu', 'kunjungan');

        return array_key_exists($nilai, self::PEMICU) ? $nilai : 'kunjungan';
    }

    /**
     * Called by the `tugas:jalankan` command, which the server's cron runs through schedule:run.
     */
    public function dariCron(): array
    {
        Cache::put('tugas-berkala-cron-terakhir', now()->toIso8601String(), now()->addDays(7));

        return $this->jalankanYangJatuhTempo();
    }

    public function cronTerakhir(): ?Carbon
    {
        $nilai = Cache::get('tugas-berkala-cron-terakhir');

        return $nilai ? Carbon::parse($nilai)->setTimezone(config('app.timezone')) : null;
    }

    public function cronHidup(): bool
    {
        return $this->cronTerakhir()?->gt(now()->subMinutes(self::CRON_DIANGGAP_MATI_MENIT)) ?? false;
    }

    public function terakhir(string $nama): ?Carbon
    {
        $nilai = Pengaturan::nilai("tugas.{$nama}.terakhir_at");

        return $nilai ? Carbon::parse($nilai)->setTimezone(config('app.timezone')) : null;
    }

    public function hasil(string $nama): ?string
    {
        return Pengaturan::nilai("tugas.{$nama}.hasil");
    }

    /**
     * Due when it never ran, or when the period's start (today at the given
     * time, this week's Monday for weekly jobs, or N days after the last run)
     * has passed since it last ran.
     */
    public function jatuhTempo(string|int $tiap, ?string $jam, ?Carbon $terakhir, ?Carbon $sekarang = null): bool
    {
        $sekarang ??= now();
        if (is_int($tiap)) {
            return $terakhir === null || $terakhir->lte($sekarang->copy()->subMinutes($tiap));
        }

        [$h, $m] = array_map('intval', explode(':', $jam ?? '00:00'));
        if (str_starts_with($tiap, 'hari:')) {
            // Every N days from the last run, at the set time; the first run waits only for that time of day.
            $berikut = $terakhir === null
                ? $sekarang->copy()->setTime($h, $m)
                : $terakhir->copy()->setTimezone($sekarang->getTimezone())->startOfDay()->addDays((int) substr($tiap, 5))->setTime($h, $m);

            return $sekarang->gte($berikut);
        }

        $mulai = $sekarang->copy()->setTime($h, $m);
        if ($tiap === 'mingguan') {
            $mulai = $mulai->startOfWeek()->setTime($h, $m);
        }
        if ($mulai->gt($sekarang)) {
            $mulai = $tiap === 'mingguan' ? $mulai->subWeek() : $mulai->subDay();
        }

        return $terakhir === null || $terakhir->lt($mulai);
    }
}
