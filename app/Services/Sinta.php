<?php

namespace App\Services;

use App\Models\Pengaturan;
use DOMDocument;
use DOMXPath;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * A lecturer's metrics from SINTA. Once the SINTA team has issued the campus an
 * API account (manual V3) and it is filled in (Sistem › Integrasi SINTA, or
 * SINTA_API_* in .env), the official API is used. Until then the public profile page is read, as an openly named bot
 * (see userAgent()): the app never poses as a browser, and when SINTA refuses
 * it the lecturer is told and nothing is retried.
 */
class Sinta
{
    private const CACHE_TOKEN = 'sinta-api-token';

    /** Columns of the Scopus / GScholar / WoS table on the profile page, in SINTA's usual order. */
    private const KOLOM = ['scopus', 'scholar', 'wos'];

    public static function urlProfil(string $sintaId): string
    {
        return rtrim(config('services.sinta.url'), '/').'/authors/profile/'.$sintaId;
    }

    /**
     * The profile ID, from a bare ID or a pasted profile link.
     */
    public static function idDari(?string $isian): ?string
    {
        $isian = trim((string) $isian);
        if (preg_match('#/authors/profile/(\d+)#', $isian, $m)) {
            return $m[1];
        }

        return $isian === '' ? null : $isian;
    }

    /**
     * How a sync reads SINTA now: "api" once the API account is filled in, else "crawling".
     */
    public static function sumber(): string
    {
        return self::aktif() ? 'api' : 'crawling';
    }

    /**
     * The name the app gives SINTA when reading a profile page: who it is and
     * where to find it, so SINTA can tell it is a bot and contact the campus.
     */
    public static function userAgent(): string
    {
        return config('services.sinta.user_agent')
            ?: sprintf('%sBot/1.0 (+%s; sinkron metrik dosen, maksimal 1x per bulan per dosen)',
                preg_replace('/[^A-Za-z0-9]/', '', (string) config('app.name')) ?: 'Sisfotabmas', config('app.url'));
    }

    /** Settings keys of the API account, as saved by the system admin. */
    public const PENGATURAN_API = [
        'url' => 'sinta.api_url',
        'env' => 'sinta.api_env',
        'uniq' => 'sinta.api_uniq',
        'username' => 'sinta.api_username',
        'password' => 'sinta.api_password',
    ];

    /**
     * The API account: what the system admin saved in the app, else SINTA_API_*
     * from the server's .env. The password is stored encrypted.
     *
     * @return array{url: ?string, env: ?string, uniq: ?string, username: ?string, password: ?string}
     */
    public static function api(): array
    {
        $env = config('services.sinta.api');
        try {
            $tersimpan = Pengaturan::whereIn('kunci', self::PENGATURAN_API)->pluck('nilai', 'kunci');
        } catch (QueryException) {
            $tersimpan = collect();
        }

        $api = [];
        foreach (self::PENGATURAN_API as $bagian => $kunci) {
            $nilai = $tersimpan[$kunci] ?? null;
            if (filled($nilai) && $bagian === 'password') {
                try {
                    $nilai = Crypt::decryptString($nilai);
                } catch (DecryptException) {
                    $nilai = null;
                }
            }
            $api[$bagian] = filled($nilai) ? $nilai : ($env[$bagian] ?? null);
        }

        return $api;
    }

    /**
     * Logs in to the API with a fresh token, for the admin's "test connection" button.
     *
     * @throws RuntimeException with the reason when the account is incomplete or refused
     */
    public function ujiKoneksi(): void
    {
        if (! self::aktif()) {
            throw new RuntimeException('Akun API SINTA belum lengkap: isi kode unik, nama pengguna, dan kata sandi.');
        }
        $this->token(true);
    }

    /**
     * Whether the SINTA team's API account is filled in.
     */
    public static function aktif(): bool
    {
        $api = self::api();

        return filled($api['uniq']) && filled($api['username']) && filled($api['password']);
    }

    /**
     * The metrics stored on the lecturer, through the API when it is set up, else from the profile page.
     *
     * @return array{skor_sinta: float|null, h_index_scopus: int|null, h_index_scholar: int|null, sitasi_scopus: int|null, sitasi_scholar: int|null}
     *
     * @throws RuntimeException when SINTA cannot be reached, refuses, or does not know the author
     */
    public function ambilMetrik(string $sintaId): array
    {
        return self::aktif() ? $this->dariApi($sintaId) : $this->dariHalaman($sintaId);
    }

    /**
     * One GET of the public profile page. A refusal is reported as it is, never retried or worked around.
     *
     * @return array{skor_sinta: float|null, h_index_scopus: int|null, h_index_scholar: int|null, sitasi_scopus: int|null, sitasi_scholar: int|null}
     */
    public function dariHalaman(string $sintaId): array
    {
        try {
            $respons = Http::timeout(20)->withUserAgent(self::userAgent())->accept('text/html')->get(self::urlProfil($sintaId));
        } catch (ConnectionException $e) {
            throw new RuntimeException('Halaman SINTA tidak dapat dihubungi.', previous: $e);
        }

        return match (true) {
            $respons->successful() => $this->bacaProfil($respons->body()),
            $respons->status() === 404 => throw new RuntimeException('Profil SINTA dengan ID ini tidak ditemukan.'),
            in_array($respons->status(), [401, 403], true) => throw new RuntimeException("SINTA menolak permintaan dari aplikasi ini (kode {$respons->status()})."),
            $respons->status() === 429 => throw new RuntimeException('SINTA meminta aplikasi mengurangi permintaan (kode 429).'),
            default => throw new RuntimeException("SINTA menjawab dengan kode {$respons->status()}."),
        };
    }

    /**
     * Reads the score and the Scopus / GScholar table from a profile page.
     *
     * @return array{skor_sinta: float|null, h_index_scopus: int|null, h_index_scholar: int|null, sitasi_scopus: int|null, sitasi_scholar: int|null}
     *
     * @throws RuntimeException when the page has neither the score nor the metrics table
     */
    public function bacaProfil(string $html): array
    {
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET);
        $xpath = new DOMXPath($dom);

        // The first score is "SINTA Score Overall"; the others are 3-year and affiliation scores.
        $skor = $xpath->query("//*[contains(concat(' ', normalize-space(@class), ' '), ' stat-profile ')]//*[contains(concat(' ', normalize-space(@class), ' '), ' pr-num ')]");

        // Columns are found by their headings, falling back to SINTA's usual order.
        $statTable = "//table[contains(concat(' ', normalize-space(@class), ' '), ' stat-table ')]";
        $kolom = self::KOLOM;
        $judul = $xpath->query($statTable.'//thead//th');
        if ($judul->length > 1) {
            $dariJudul = [];
            foreach ($judul as $i => $th) {
                $teks = strtolower($th->textContent);
                $nama = str_contains($teks, 'scopus') ? 'scopus' : (str_contains($teks, 'scholar') ? 'scholar' : (str_contains($teks, 'wos') ? 'wos' : null));
                if ($nama !== null) {
                    $dariJudul[$i - 1] = $nama;
                }
            }
            if (in_array('scopus', $dariJudul, true) && in_array('scholar', $dariJudul, true)) {
                $kolom = $dariJudul;
            }
        }

        $tabel = [];
        foreach ($xpath->query($statTable.'//tbody/tr') as $tr) {
            $sel = $xpath->query('./td', $tr);
            if ($sel->length < 3) {
                continue;
            }
            $label = strtolower(preg_replace('/[^a-z0-9]/i', '', $sel->item(0)->textContent));
            foreach ($kolom as $i => $nama) {
                $tabel[$label][$nama] = $sel->item($i + 1) ? self::bilangan($sel->item($i + 1)->textContent) : null;
            }
        }

        if ($skor->length === 0 && $tabel === []) {
            throw new RuntimeException('Data metrik tidak ditemukan di halaman SINTA. Periksa ID SINTA Anda; bila sudah benar, tampilan SINTA mungkin berubah.');
        }

        $metrik = [
            'skor_sinta' => $skor->length > 0 ? self::bilangan($skor->item(0)->textContent, desimal: true) : null,
            'h_index_scopus' => $tabel['hindex']['scopus'] ?? null,
            'h_index_scholar' => $tabel['hindex']['scholar'] ?? null,
            'sitasi_scopus' => $tabel['citation']['scopus'] ?? $tabel['citations']['scopus'] ?? null,
            'sitasi_scholar' => $tabel['citation']['scholar'] ?? $tabel['citations']['scholar'] ?? null,
        ];

        // A table whose labels changed would otherwise be stored as empty figures over good ones.
        if (array_filter($metrik, fn ($n) => $n !== null) === []) {
            throw new RuntimeException('Metrik di halaman SINTA tidak dikenali; tampilan SINTA mungkin berubah.');
        }

        return $metrik;
    }

    /**
     * Reads the figures from the text of a profile page that the lecturer opened in their own
     * browser and copied (select all, copy). The app sends nothing to SINTA for this.
     *
     * @param  string|null  $sintaId  the lecturer's SINTA ID, to refuse another author's page
     * @return array{skor_sinta: float|null, h_index_scopus: int|null, h_index_scholar: int|null, sitasi_scopus: int|null, sitasi_scholar: int|null}
     *
     * @throws RuntimeException when the text holds no figures, or is another author's profile
     */
    public static function bacaTeks(string $teks, ?string $sintaId = null): array
    {
        $teks = str_replace(["\r\n", "\r", "\u{00A0}"], ["\n", "\n", ' '], $teks);
        $angka = '(-|[\d][\d.,]*)';

        if ($sintaId !== null && preg_match('/SINTA\s*ID\s*:?\s*(\d+)/i', $teks, $m) && $m[1] !== $sintaId) {
            throw new RuntimeException("Teks yang ditempel adalah profil SINTA ID {$m[1]}, bukan ID SINTA Anda ({$sintaId}).");
        }

        // The score sits just before its label ("1,234.5 SINTA Score Overall"), or just after it.
        $skor = preg_match('/'.$angka.'\s*SINTA\s+Score\s+Overall/i', $teks, $m)
            || preg_match('/SINTA\s+Score\s+Overall\s*:?\s*'.$angka.'/i', $teks, $m)
            ? self::bilangan($m[1], desimal: true) : null;

        // Columns in the order of the heading row, else SINTA's usual Scopus, GScholar, WOS.
        $kolom = self::KOLOM;
        if (preg_match('/^.*scopus.*scholar.*$|^.*scholar.*scopus.*$/im', $teks, $m)) {
            $posisi = array_filter([
                'scopus' => stripos($m[0], 'scopus'),
                'scholar' => stripos($m[0], 'scholar'),
                'wos' => stripos($m[0], 'wos'),
            ], fn ($p) => $p !== false);
            asort($posisi);
            $kolom = array_keys($posisi);
        }

        $baris = function (string $label) use ($teks, $angka, $kolom): array {
            if (! preg_match('/(?:^|\n)[ \t]*'.$label.'[ \t]*:?\s+'.$angka.'(?:\s+'.$angka.')?(?:\s+'.$angka.')?/i', $teks, $m)) {
                return [];
            }
            $nilai = [];
            foreach ($kolom as $i => $nama) {
                $nilai[$nama] = isset($m[$i + 1]) && $m[$i + 1] !== '' ? self::bilangan($m[$i + 1]) : null;
            }

            return $nilai;
        };
        $hIndex = $baris('H-?\s?Index');
        $sitasi = $baris('Citations?');

        $metrik = [
            'skor_sinta' => $skor,
            'h_index_scopus' => $hIndex['scopus'] ?? null,
            'h_index_scholar' => $hIndex['scholar'] ?? null,
            'sitasi_scopus' => $sitasi['scopus'] ?? null,
            'sitasi_scholar' => $sitasi['scholar'] ?? null,
        ];

        if (array_filter($metrik, fn ($n) => $n !== null) === []) {
            throw new RuntimeException('Skor atau h-index tidak ditemukan di teks yang ditempel. Buka profil SINTA Anda, tekan Ctrl+A lalu Ctrl+C, dan tempel semuanya.');
        }

        return $metrik;
    }

    /**
     * A number as SINTA prints it, such as "1,234" or "-" for none.
     */
    private static function bilangan(string $teks, bool $desimal = false): int|float|null
    {
        $teks = str_replace(',', '', trim($teks));
        if (! is_numeric($teks)) {
            return null;
        }

        return $desimal ? round((float) $teks, 2) : (int) $teks;
    }

    /**
     * The author's profile from the SINTA API.
     *
     * @return array{skor_sinta: float|null, h_index_scopus: int|null, h_index_scholar: int|null, sitasi_scopus: int|null, sitasi_scholar: int|null}
     */
    public function dariApi(string $sintaId): array
    {
        $profil = $this->kirim("/author/profile/id/{$sintaId}");
        $metrik = self::petakan($profil->json() ?? []);

        if (array_filter($metrik, fn ($n) => $n !== null) === []) {
            // The manual shows no response fields, so log what came back to fix the mapping.
            Log::warning('Jawaban API SINTA tanpa metrik yang dikenali', ['sinta_id' => $sintaId, 'kunci' => array_keys(Arr::dot($profil->json() ?? []))]);

            throw new RuntimeException('Jawaban API SINTA tidak berisi skor atau h-index yang dikenali.');
        }

        return $metrik;
    }

    /**
     * Finds the figures in an author response. The manual names the endpoints
     * but not the fields, so keys are matched by what they contain, such as
     * "scopus" with "h index", whatever their exact spelling or nesting.
     *
     * @param  array<mixed>  $jawaban
     * @return array{skor_sinta: float|null, h_index_scopus: int|null, h_index_scholar: int|null, sitasi_scopus: int|null, sitasi_scholar: int|null}
     */
    public static function petakan(array $jawaban): array
    {
        $nilai = [];
        foreach (Arr::dot($jawaban) as $kunci => $isi) {
            if (is_numeric($isi)) {
                $nilai[strtolower(preg_replace('/[^a-z0-9]/i', '', (string) $kunci))] = $isi;
            }
        }

        $cari = function (array $harus, array $salahSatu = [], array $bukan = []) use ($nilai) {
            foreach ($nilai as $kunci => $isi) {
                $cocok = collect($harus)->every(fn ($k) => str_contains($kunci, $k))
                    && ($salahSatu === [] || collect($salahSatu)->contains(fn ($k) => str_contains($kunci, $k)))
                    && ! collect($bukan)->contains(fn ($k) => str_contains($kunci, $k));
                if ($cocok) {
                    return $isi;
                }
            }

            return null;
        };

        $scholar = ['google', 'scholar', 'gs'];
        $skor = $cari(['score'], ['overall', 'all', 'total'], ['3y', '3yr', '3year', 'affil'])
            ?? $cari(['sinta', 'score'], [], ['3y', '3yr', '3year', 'affil']);

        return [
            'skor_sinta' => $skor === null ? null : round((float) $skor, 2),
            'h_index_scopus' => self::bulat($cari(['scopus', 'hindex'])),
            'h_index_scholar' => self::bulat($cari(['hindex'], $scholar, ['scopus', 'wos'])),
            'sitasi_scopus' => self::bulat($cari(['scopus'], ['citation', 'cited', 'sitasi'], ['document', 'doc'])),
            'sitasi_scholar' => self::bulat($cari([], array_merge(...array_map(fn ($s) => [$s.'citation', $s.'cited', $s.'sitasi', 'citation'.$s, 'cited'.$s], $scholar)), ['document', 'doc'])),
        ];
    }

    private static function bulat(mixed $isi): ?int
    {
        return $isi === null ? null : (int) $isi;
    }

    /**
     * POSTs to /v3/{env}/{uniq}{path} with the token, logging in again once if it expired.
     */
    private function kirim(string $path, array $isi = []): Response
    {
        $api = self::api();
        $url = rtrim($api['url'], '/')."/v3/{$api['env']}/{$api['uniq']}{$path}";

        for ($ulang = 0; $ulang < 2; $ulang++) {
            try {
                $respons = Http::timeout(20)->acceptJson()->withToken($this->token($ulang > 0))->post($url, $isi);
            } catch (ConnectionException $e) {
                throw new RuntimeException('API SINTA tidak dapat dihubungi.', previous: $e);
            }
            if ($respons->status() !== 401) {
                break;
            }
        }

        return match (true) {
            $respons->successful() => $respons,
            $respons->status() === 404 => throw new RuntimeException('Profil SINTA dengan ID ini tidak ditemukan.'),
            $respons->status() === 403 => throw new RuntimeException('API SINTA menolak akses; pastikan IP server sudah didaftarkan ke tim SINTA.'),
            $respons->status() === 429 => throw new RuntimeException('Kuota harian API SINTA sudah habis.'),
            default => throw new RuntimeException("API SINTA menjawab dengan kode {$respons->status()}."),
        };
    }

    private function token(bool $baru = false): string
    {
        if ($baru) {
            Cache::forget(self::CACHE_TOKEN);
        }

        return Cache::remember(self::CACHE_TOKEN, now()->addMinutes(50), function () {
            $api = self::api();
            try {
                $respons = Http::timeout(20)->acceptJson()->post(rtrim($api['url'], '/').'/consumer/login', [
                    'username' => $api['username'],
                    'password' => $api['password'],
                ]);
            } catch (ConnectionException $e) {
                throw new RuntimeException('API SINTA tidak dapat dihubungi.', previous: $e);
            }

            $token = $respons->successful() ? self::tokenDari($respons->json() ?? []) : null;
            if ($token === null) {
                throw new RuntimeException('Login ke API SINTA gagal; periksa akun API di menu Sistem › Integrasi SINTA.');
            }

            return $token;
        });
    }

    /**
     * The token from the login answer, wherever it sits ("token", "data.token", "access_token", ...).
     */
    private static function tokenDari(array $jawaban): ?string
    {
        foreach (Arr::dot($jawaban) as $kunci => $isi) {
            if (is_string($isi) && $isi !== '' && str_contains(strtolower((string) $kunci), 'token')) {
                return $isi;
            }
        }

        return null;
    }
}
