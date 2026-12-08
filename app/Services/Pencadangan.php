<?php

namespace App\Services;

use App\Models\Pengaturan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Backups as one zip in storage/app/private/cadangan: the database as an SQL
 * dump (for MySQL/MariaDB one that phpMyAdmin can import) and, when chosen,
 * the uploaded files. Automatic backups run every few days (two by default)
 * counted from the first one, as a TugasBerkala job, and only the newest
 * seven are kept; backups made with the button stay until deleted. When a
 * Google account is connected, each backup is also copied to Google Drive.
 */
class Pencadangan
{
    public const FOLDER = 'cadangan';

    /** Automatic backups kept; older automatic ones are deleted. */
    public const SIMPAN_OTOMATIS = 7;

    /** The system admin is reminded when no backup has left the server for this long. */
    public const INGATKAN_SETELAH_HARI = 7;

    private const BARIS_PER_INSERT = 100;

    public function aktif(): bool
    {
        return Pengaturan::nilai('cadangan.aktif', '1') === '1';
    }

    /** Days between automatic backups. */
    public function tiapHari(): int
    {
        return min(30, max(1, (int) Pengaturan::nilai('cadangan.tiap_hari', '2')));
    }

    public function jam(): string
    {
        $nilai = (string) Pengaturan::nilai('cadangan.jam', '02:00');

        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $nilai) ? $nilai : '02:00';
    }

    public function sertakanBerkas(): bool
    {
        return Pengaturan::nilai('cadangan.sertakan_berkas', '1') === '1';
    }

    /**
     * Makes a backup and removes the oldest beyond the number kept.
     *
     * @return string the zip's file name
     *
     * @throws RuntimeException when the server lacks the zip extension or the database cannot be read
     */
    public function buat(bool $otomatis = false): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('Ekstensi PHP zip belum aktif di server; minta penyedia hosting mengaktifkannya.');
        }
        @set_time_limit(0);

        $nama = 'cadangan-'.now()->format('Ymd-His').($otomatis ? '-otomatis' : '').'.zip';
        $sementara = storage_path('app/cadangan-'.Str::random(12));
        File::ensureDirectoryExists($sementara);
        Storage::makeDirectory(self::FOLDER);
        $tujuan = Storage::path(self::FOLDER.'/'.$nama);

        try {
            $berkasDb = $this->salinDatabase($sementara);

            $zip = new ZipArchive;
            if ($zip->open($tujuan, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Berkas cadangan tidak bisa dibuat di folder storage.');
            }
            $zip->addFile($berkasDb, basename($berkasDb));
            $zip->addFromString('BACA-SAYA.txt', $this->petunjuk());
            if ($this->sertakanBerkas()) {
                $this->tambahFolder($zip, storage_path('app/private'), 'berkas/private', [self::FOLDER]);
                $this->tambahFolder($zip, storage_path('app/public'), 'berkas/public');
            }
            if (! $zip->close()) {
                throw new RuntimeException('Berkas cadangan gagal ditulis; periksa sisa ruang disk.');
            }
        } catch (\Throwable $e) {
            File::delete($tujuan);
            Pengaturan::simpan('cadangan.hasil_terakhir', 'gagal: '.mb_substr($e->getMessage(), 0, 200));
            throw $e instanceof RuntimeException ? $e : new RuntimeException($e->getMessage(), previous: $e);
        } finally {
            File::deleteDirectory($sementara);
        }

        Pengaturan::simpan('cadangan.hasil_terakhir', 'berhasil: '.$nama);
        Log::info("Cadangan dibuat: {$nama}");
        $drive = app(CadanganDrive::class);
        if ($drive->terhubung()) {
            try {
                $drive->kirim($nama);
            } catch (RuntimeException) {
                // Noted on the backup page; the backup on the server stands.
            }
        }
        if ($otomatis) {
            $this->buangYangLama();
        }

        return $nama;
    }

    /**
     * The backups on the server, newest first.
     *
     * @return Collection<int, array{nama: string, ukuran: int, waktu: Carbon, otomatis: bool}>
     */
    public function daftar(): Collection
    {
        return collect(Storage::files(self::FOLDER))
            ->filter(fn ($p) => str_ends_with($p, '.zip'))
            ->map(fn ($p) => ['nama' => basename($p), 'ukuran' => Storage::size($p), 'waktu' => now()->setTimestamp(Storage::lastModified($p)),
                'otomatis' => str_ends_with($p, '-otomatis.zip')])
            ->sortByDesc('nama')
            ->values();
    }

    /** A size in bytes as "12,5 MB", without needing the intl extension. */
    public static function ukuran(int $bita): string
    {
        $satuan = ['B', 'KB', 'MB', 'GB'];
        $i = 0;
        $nilai = (float) $bita;
        while ($nilai >= 1024 && $i < count($satuan) - 1) {
            $nilai /= 1024;
            $i++;
        }

        return number_format($nilai, $i === 0 ? 0 : 1, ',', '.').' '.$satuan[$i];
    }

    /** The stored path of a backup listed by daftar(), or null for any other name. */
    public function path(string $nama): ?string
    {
        return $this->daftar()->contains('nama', $nama) ? self::FOLDER.'/'.$nama : null;
    }

    /** Deletes a backup from the server; a copy on Google Drive stays there. */
    public function hapus(string $nama): bool
    {
        $path = $this->path($nama);
        if ($path === null || ! Storage::delete($path)) {
            return false;
        }
        app(CadanganDrive::class)->lupakanBerkas($nama);

        return true;
    }

    /** Called when a backup is downloaded or copied to Google Drive. */
    public function tandaiDisalinKeluar(): void
    {
        Pengaturan::simpan('cadangan.terakhir_keluar', now()->toIso8601String());
    }

    public function terakhirDisalinKeluar(): ?Carbon
    {
        $nilai = Pengaturan::nilai('cadangan.terakhir_keluar');

        return $nilai ? Carbon::parse($nilai) : null;
    }

    /**
     * True when backups exist but none has been downloaded or copied to
     * Google Drive for INGATKAN_SETELAH_HARI days, so losing the server
     * would lose them all.
     */
    public function perluDiingatkan(): bool
    {
        $terakhir = $this->terakhirDisalinKeluar();
        if ($terakhir !== null && $terakhir->gt(now()->subDays(self::INGATKAN_SETELAH_HARI))) {
            return false;
        }

        return $this->daftar()->isNotEmpty();
    }

    /** Old automatic backups go, from the server and from Google Drive alike. */
    private function buangYangLama(): void
    {
        $drive = app(CadanganDrive::class);
        $this->daftar()->filter(fn ($c) => $c['otomatis'])->slice(self::SIMPAN_OTOMATIS)
            ->each(function ($c) use ($drive) {
                Storage::delete(self::FOLDER.'/'.$c['nama']);
                $drive->hapus($c['nama']);
            });
    }

    private function salinDatabase(string $folder): string
    {
        $koneksi = DB::connection();

        return match ($koneksi->getDriverName()) {
            'mysql', 'mariadb' => $this->dumpMysql($folder.'/database.sql'),
            'sqlite' => $this->dumpSqlite($folder.'/database.sql'),
            default => throw new RuntimeException("Pencadangan basis data {$koneksi->getDriverName()} belum didukung; gunakan alat cadangan dari penyedia hosting."),
        };
    }

    /**
     * Structure and rows of the SQLite database as SQL, restorable with
     * `sqlite3 database.sqlite < database.sql`.
     */
    private function dumpSqlite(string $berkas): string
    {
        $pdo = DB::connection()->getPdo();
        $tulis = fopen($berkas, 'w');
        fwrite($tulis, '-- Cadangan basis data '.config('app.name').', '.now()->toDateTimeString()."\nPRAGMA foreign_keys=OFF;\nBEGIN TRANSACTION;\n\n");

        $objek = DB::select("SELECT type, name, sql FROM sqlite_master WHERE sql IS NOT NULL AND name NOT LIKE 'sqlite_%' ORDER BY CASE type WHEN 'table' THEN 0 ELSE 1 END, name");
        foreach ($objek as $o) {
            fwrite($tulis, "{$o->sql};\n");
            if ($o->type === 'table') {
                $this->tulisBaris($tulis, $o->name, '"'.str_replace('"', '""', $o->name).'"', '"', $pdo);
            }
        }

        fwrite($tulis, "COMMIT;\n");
        fclose($tulis);

        return $berkas;
    }

    /**
     * Structure and rows of every table as SQL, written row by row so a large
     * database does not have to fit in memory.
     */
    private function dumpMysql(string $berkas): string
    {
        $pdo = DB::connection()->getPdo();
        $tulis = fopen($berkas, 'w');
        fwrite($tulis, '-- Cadangan basis data '.config('app.name').', '.now()->toDateTimeString()."\n");
        fwrite($tulis, "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n\n");

        $tabel = collect(DB::select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'"))->map(fn ($b) => array_values((array) $b)[0]);
        foreach ($tabel as $nama) {
            $kutip = '`'.str_replace('`', '``', $nama).'`';
            $buat = array_values((array) DB::selectOne("SHOW CREATE TABLE {$kutip}"))[1];
            fwrite($tulis, "DROP TABLE IF EXISTS {$kutip};\n{$buat};\n\n");

            $this->tulisBaris($tulis, $nama, $kutip, '`', $pdo);
        }

        fwrite($tulis, "SET FOREIGN_KEY_CHECKS=1;\n");
        fclose($tulis);

        return $berkas;
    }

    /**
     * The table's rows as INSERT statements of up to BARIS_PER_INSERT rows each.
     *
     * @param  resource  $tulis
     */
    private function tulisBaris($tulis, string $tabel, string $kutip, string $tanda, \PDO $pdo): void
    {
        $kolom = null;
        $nilai = [];
        foreach (DB::table($tabel)->cursor() as $baris) {
            $baris = (array) $baris;
            $kolom ??= implode(', ', array_map(fn ($k) => $tanda.str_replace($tanda, $tanda.$tanda, $k).$tanda, array_keys($baris)));
            $nilai[] = '('.implode(', ', array_map(fn ($v) => match (true) {
                $v === null => 'NULL',
                is_int($v), is_float($v) => (string) $v,
                default => $pdo->quote((string) $v),
            }, $baris)).')';
            if (count($nilai) >= self::BARIS_PER_INSERT) {
                fwrite($tulis, "INSERT INTO {$kutip} ({$kolom}) VALUES\n".implode(",\n", $nilai).";\n");
                $nilai = [];
            }
        }
        if ($nilai !== []) {
            fwrite($tulis, "INSERT INTO {$kutip} ({$kolom}) VALUES\n".implode(",\n", $nilai).";\n");
        }
        fwrite($tulis, "\n");
    }

    /**
     * @param  list<string>  $kecuali  top-level folders left out
     */
    private function tambahFolder(ZipArchive $zip, string $asal, string $awalan, array $kecuali = []): void
    {
        if (! is_dir($asal)) {
            return;
        }
        foreach (File::allFiles($asal, true) as $berkas) {
            $relatif = str_replace('\\', '/', $berkas->getRelativePathname());
            if (in_array(explode('/', $relatif)[0], $kecuali, true) || $berkas->getFilename() === '.gitignore') {
                continue;
            }
            $zip->addFile($berkas->getPathname(), $awalan.'/'.$relatif);
        }
    }

    private function petunjuk(): string
    {
        return <<<'TXT'
        Cadangan Sisfotabmas

        Isi:
        - database.sql     basis data. MySQL/MariaDB: pulihkan lewat phpMyAdmin (menu Import)
                           atau: mysql -u USER -p NAMA_DB < database.sql
                           SQLite: sqlite3 database.sqlite < database.sql
        - berkas/private   salin isinya ke storage/app/private di server.
        - berkas/public    salin isinya ke storage/app/public di server.

        Berkas .env (berisi APP_KEY) TIDAK ikut dicadangkan. Simpan salinannya sendiri
        di tempat aman: tanpa APP_KEY yang sama, data terenkripsi (mis. kata sandi API
        SINTA) tidak bisa dibaca setelah dipulihkan.
        TXT;
    }
}
