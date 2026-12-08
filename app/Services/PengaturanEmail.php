<?php

namespace App\Services;

use App\Models\Pengaturan;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;

/**
 * The campus mail server, kept by the system admin in Sistem › Email. What is
 * filled in there overrides MAIL_* and NOTIFIKASI_EMAIL from .env; a field
 * left empty keeps the .env value. The password is stored encrypted.
 */
class PengaturanEmail
{
    public const PENGATURAN = [
        'host' => 'email.smtp_host',
        'port' => 'email.smtp_port',
        'enkripsi' => 'email.smtp_enkripsi',
        'username' => 'email.smtp_username',
        'password' => 'email.smtp_password',
        'dari_alamat' => 'email.dari_alamat',
        'dari_nama' => 'email.dari_nama',
        'notifikasi' => 'email.notifikasi',
    ];

    /** STARTTLS when the server offers it (usually port 587), or SSL/TLS from the start (usually port 465). */
    public const ENKRIPSI = ['otomatis' => 'STARTTLS (biasanya port 587)', 'ssl' => 'SSL/TLS (biasanya port 465)'];

    private const CACHE = 'pengaturan-email';

    /** The .env values, kept before the first override so a cleared field falls back to them. */
    private ?array $bawaan = null;

    /** @return array<string, string|null> what was saved in the app, password still encrypted */
    public function tersimpan(): array
    {
        try {
            $nilai = Cache::rememberForever(self::CACHE, fn () => Pengaturan::whereIn('kunci', self::PENGATURAN)
                ->pluck('nilai', 'kunci')->all());
        } catch (QueryException) {
            // Before the first migration there is no table yet: keep .env.
            $nilai = [];
        }

        $hasil = [];
        foreach (self::PENGATURAN as $bagian => $kunci) {
            $hasil[$bagian] = filled($nilai[$kunci] ?? null) ? (string) $nilai[$kunci] : null;
        }

        return $hasil;
    }

    /** @return array{mailer: string, url: ?string, host: ?string, port: ?string, scheme: ?string, username: ?string, password: ?string, dari_alamat: ?string, dari_nama: ?string, notifikasi: bool} */
    public function bawaan(): array
    {
        if ($this->bawaan !== null) {
            return $this->bawaan;
        }

        // MAIL_URL, when used, holds the server, port and account in one line.
        $url = config('mail.mailers.smtp.url');
        $dariUrl = filled($url) ? (parse_url((string) $url) ?: []) : [];

        return $this->bawaan = [
            'mailer' => (string) config('mail.default'),
            'url' => $url,
            'host' => config('mail.mailers.smtp.host'),
            'port' => isset($dariUrl['port']) ? (string) $dariUrl['port']
                : (filled(config('mail.mailers.smtp.port')) ? (string) config('mail.mailers.smtp.port') : null),
            'scheme' => config('mail.mailers.smtp.scheme'),
            'username' => isset($dariUrl['user']) ? rawurldecode($dariUrl['user']) : config('mail.mailers.smtp.username'),
            'password' => isset($dariUrl['pass']) ? rawurldecode($dariUrl['pass']) : config('mail.mailers.smtp.password'),
            'dari_alamat' => config('mail.from.address'),
            'dari_nama' => config('mail.from.name'),
            'notifikasi' => (bool) config('sisfotabmas.notifikasi_email'),
        ];
    }

    /** Whether the mail server comes from this page rather than .env. */
    public function dariAplikasi(): bool
    {
        return filled($this->tersimpan()['host']);
    }

    public function adaPassword(): bool
    {
        return filled($this->password());
    }

    /** Puts the saved values into the mail config, for every request. */
    public function terapkanKeConfig(): void
    {
        $bawaan = $this->bawaan();
        $simpan = $this->tersimpan();

        if (filled($simpan['host'])) {
            $port = (int) ($simpan['port'] ?? $bawaan['port'] ?? 587);
            config([
                'mail.default' => 'smtp',
                'mail.mailers.smtp.url' => null,
                'mail.mailers.smtp.host' => $simpan['host'],
                'mail.mailers.smtp.port' => $port,
                'mail.mailers.smtp.scheme' => $this->scheme($simpan['enkripsi'], $port),
                'mail.mailers.smtp.username' => $simpan['username'] ?? $bawaan['username'],
                'mail.mailers.smtp.password' => $this->password() ?? $bawaan['password'],
            ]);
        } else {
            config([
                'mail.default' => $bawaan['mailer'],
                'mail.mailers.smtp.url' => $bawaan['url'],
                'mail.mailers.smtp.host' => $bawaan['host'],
                'mail.mailers.smtp.port' => $bawaan['port'],
                'mail.mailers.smtp.scheme' => $bawaan['scheme'],
                'mail.mailers.smtp.username' => $bawaan['username'],
                'mail.mailers.smtp.password' => $bawaan['password'],
            ]);
        }

        config([
            'mail.from.address' => $simpan['dari_alamat'] ?? $bawaan['dari_alamat'],
            'mail.from.name' => $simpan['dari_nama'] ?? $bawaan['dari_nama'],
            'sisfotabmas.notifikasi_email' => $simpan['notifikasi'] !== null ? $simpan['notifikasi'] === '1' : $bawaan['notifikasi'],
        ]);

        // A mailer built before this call would keep the old server.
        if (app()->resolved('mail.manager')) {
            Mail::forgetMailers();
        }
    }

    /**
     * @param  array{host?: ?string, port?: int|string|null, enkripsi?: ?string, username?: ?string, password?: ?string, hapus_password?: bool, dari_alamat?: ?string, dari_nama?: ?string, notifikasi?: bool}  $data
     */
    public function simpan(array $data, ?User $oleh): void
    {
        foreach (['host', 'port', 'enkripsi', 'username', 'dari_alamat', 'dari_nama'] as $bagian) {
            $nilai = $data[$bagian] ?? null;
            Pengaturan::simpan(self::PENGATURAN[$bagian], filled($nilai) ? trim((string) $nilai) : null, $oleh);
        }
        Pengaturan::simpan(self::PENGATURAN['notifikasi'], ! empty($data['notifikasi']) ? '1' : '0', $oleh);

        // An empty password field keeps the saved one; it is never shown back.
        if (! empty($data['hapus_password'])) {
            Pengaturan::simpan(self::PENGATURAN['password'], null, $oleh);
        } elseif (filled($data['password'] ?? null)) {
            Pengaturan::simpan(self::PENGATURAN['password'], Crypt::encryptString($data['password']), $oleh);
        }

        Cache::forget(self::CACHE);
        $this->terapkanKeConfig();
    }

    private function password(): ?string
    {
        $nilai = $this->tersimpan()['password'];
        if (blank($nilai)) {
            return null;
        }
        try {
            return Crypt::decryptString($nilai);
        } catch (DecryptException) {
            // Saved under another APP_KEY: treat it as not set.
            return null;
        }
    }

    private function scheme(?string $enkripsi, int $port): string
    {
        return $enkripsi === 'ssl' || ($enkripsi === null && $port === 465) ? 'smtps' : 'smtp';
    }
}
