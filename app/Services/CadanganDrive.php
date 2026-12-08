<?php

namespace App\Services;

use App\Models\Pengaturan;
use App\Models\User;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Copies backups to a folder in the campus Google Drive, so a backup survives
 * the server. The system admin fills in an OAuth client from Google Cloud and
 * connects a Google account once; the app keeps only that account's refresh
 * token (encrypted) and, with the drive.file scope, sees only the files it
 * made itself. Uploads are resumable and sent in chunks, so a large backup
 * needs neither much memory nor anything beyond PHP on shared hosting.
 */
class CadanganDrive
{
    public const NAMA_FOLDER = 'Cadangan Sisfotabmas';

    public const SCOPE = 'https://www.googleapis.com/auth/drive.file';

    /** A multiple of 256 KiB, as Google requires for every chunk but the last. */
    private const UKURAN_POTONGAN = 8 * 1024 * 1024;

    public const PENGATURAN = [
        'client_id' => 'gdrive.client_id',
        'client_secret' => 'gdrive.client_secret',
        'refresh_token' => 'gdrive.refresh_token',
        'folder_id' => 'gdrive.folder_id',
        'akun' => 'gdrive.akun',
        'hasil' => 'gdrive.hasil_terakhir',
        'berkas' => 'gdrive.berkas',
    ];

    public const STATUS = [
        'tidak_tersedia' => 'Tidak tersedia',
        'tidak_terhubung' => 'Tidak terhubung',
        'terhubung' => 'Terhubung',
    ];

    /**
     * Not available until an OAuth client is filled in (then the admin is only
     * reminded to download), not connected until an account is connected or
     * after Google stops honouring it, connected otherwise.
     */
    public function status(): string
    {
        return match (true) {
            ! $this->siap() => 'tidak_tersedia',
            ! $this->terhubung() => 'tidak_terhubung',
            default => 'terhubung',
        };
    }

    /** Client ID and secret are filled in. */
    public function siap(): bool
    {
        return filled($this->clientId()) && filled($this->clientSecret());
    }

    /** A Google account is connected. */
    public function terhubung(): bool
    {
        return $this->siap() && filled($this->rahasia('refresh_token'));
    }

    public function clientId(): ?string
    {
        return Pengaturan::nilai(self::PENGATURAN['client_id']);
    }

    public function akun(): ?string
    {
        return Pengaturan::nilai(self::PENGATURAN['akun']);
    }

    public function hasilTerakhir(): ?string
    {
        return Pengaturan::nilai(self::PENGATURAN['hasil']);
    }

    public function urlKembali(): string
    {
        return route('sistem.pencadangan.drive.kembali');
    }

    public function simpanKlien(?string $clientId, ?string $clientSecret, ?User $oleh): void
    {
        $lamaId = $this->clientId();
        Pengaturan::simpan(self::PENGATURAN['client_id'], $clientId, $oleh);
        if (filled($clientSecret)) {
            Pengaturan::simpan(self::PENGATURAN['client_secret'], Crypt::encryptString($clientSecret), $oleh);
        }
        // A token is tied to the client that issued it.
        if ($lamaId !== $clientId) {
            $this->lupakanAkun($oleh);
        }
    }

    public function urlOtorisasi(string $state): string
    {
        return config('services.google_drive.auth_url').'?'.http_build_query([
            'client_id' => $this->clientId(),
            'redirect_uri' => $this->urlKembali(),
            'response_type' => 'code',
            'scope' => self::SCOPE,
            'access_type' => 'offline',
            // Always ask, so Google sends a refresh token even on a second connect.
            'prompt' => 'consent',
            'include_granted_scopes' => 'true',
            'state' => $state,
        ]);
    }

    /**
     * Finishes connecting: trades the code Google sent back for tokens, notes
     * which account it is, and makes the backup folder.
     *
     * @throws RuntimeException
     */
    public function sambungkan(string $kode, ?User $oleh): void
    {
        $token = $this->mintaToken([
            'grant_type' => 'authorization_code',
            'code' => $kode,
            'redirect_uri' => $this->urlKembali(),
        ]);
        if (blank($token['refresh_token'] ?? null)) {
            throw new RuntimeException('Google tidak mengirim refresh token. Cabut akses aplikasi di myaccount.google.com/permissions lalu hubungkan lagi.');
        }

        $akses = $token['access_token'];
        $akun = $this->periksa(Http::withToken($akses)->acceptJson()->timeout(30)
            ->get(config('services.google_drive.api_url').'/about', ['fields' => 'user(emailAddress)']))
            ->json('user.emailAddress');

        // Everything Google has to answer comes first, so a failure saves nothing.
        $folder = $this->buatFolder($akses);

        Pengaturan::simpan(self::PENGATURAN['folder_id'], $folder, $oleh);
        Pengaturan::simpan(self::PENGATURAN['akun'], $akun, $oleh);
        Pengaturan::simpan(self::PENGATURAN['refresh_token'], Crypt::encryptString($token['refresh_token']), $oleh);
        Pengaturan::simpan(self::PENGATURAN['berkas'], null, $oleh);
        Pengaturan::simpan(self::PENGATURAN['hasil'], null, $oleh);
    }

    /** Disconnects the account, asking Google to revoke the token too. */
    public function putuskan(?User $oleh): void
    {
        $token = $this->rahasia('refresh_token');
        if (filled($token)) {
            try {
                Http::asForm()->timeout(15)->post(config('services.google_drive.revoke_url'), ['token' => $token]);
            } catch (Throwable) {
                // The token is forgotten here either way.
            }
        }
        $this->lupakanAkun($oleh);
    }

    /**
     * Uploads one backup from the server to the Drive folder.
     *
     * @return string the Drive file id
     *
     * @throws RuntimeException
     */
    public function kirim(string $nama): string
    {
        $path = Pencadangan::FOLDER.'/'.$nama;
        if (! $this->terhubung()) {
            throw new RuntimeException('Google Drive belum dihubungkan.');
        }
        if (! Storage::exists($path)) {
            throw new RuntimeException("Cadangan {$nama} tidak ada di server.");
        }

        try {
            $akses = $this->tokenAkses();
            $sesi = $this->mulaiUnggah($akses, $nama, Storage::size($path));
            $id = $this->unggahPotongan($akses, $sesi, Storage::path($path), Storage::size($path));
        } catch (Throwable $e) {
            Pengaturan::simpan(self::PENGATURAN['hasil'], 'gagal ('.now()->format('d-m-Y H:i').'): '.mb_substr($e->getMessage(), 0, 200));
            Log::warning("Cadangan {$nama} gagal dikirim ke Google Drive: {$e->getMessage()}");
            throw $e instanceof RuntimeException ? $e : new RuntimeException($e->getMessage(), previous: $e);
        }

        $berkas = $this->berkas();
        $berkas[$nama] = $id;
        Pengaturan::simpan(self::PENGATURAN['berkas'], json_encode($berkas));
        Pengaturan::simpan(self::PENGATURAN['hasil'], 'berhasil ('.now()->format('d-m-Y H:i').'): '.$nama);
        app(Pencadangan::class)->tandaiDisalinKeluar();

        return $id;
    }

    /** Deletes the Drive copy of a backup, if one was sent. Never throws. */
    public function hapus(string $nama): void
    {
        $berkas = $this->berkas();
        $id = $berkas[$nama] ?? null;
        if ($id === null) {
            return;
        }
        try {
            $jawaban = Http::withToken($this->tokenAkses())->timeout(30)
                ->delete(config('services.google_drive.api_url').'/files/'.rawurlencode($id));
            if ($jawaban->failed() && $jawaban->status() !== 404) {
                Log::warning("Salinan Drive {$nama} gagal dihapus: HTTP {$jawaban->status()}");

                return;
            }
        } catch (Throwable $e) {
            Log::warning("Salinan Drive {$nama} gagal dihapus: {$e->getMessage()}");

            return;
        }
        $this->lupakanBerkas($nama);
    }

    /** Stops tracking a Drive copy, leaving the file itself on Drive. */
    public function lupakanBerkas(string $nama): void
    {
        $berkas = $this->berkas();
        if (array_key_exists($nama, $berkas)) {
            unset($berkas[$nama]);
            Pengaturan::simpan(self::PENGATURAN['berkas'], $berkas === [] ? null : json_encode($berkas));
        }
    }

    /**
     * The backups sent, as file name => Drive file id.
     *
     * @return array<string, string>
     */
    public function berkas(): array
    {
        $isi = json_decode((string) Pengaturan::nilai(self::PENGATURAN['berkas']), true);

        return is_array($isi) ? $isi : [];
    }

    private function lupakanAkun(?User $oleh): void
    {
        foreach (['refresh_token', 'akun', 'folder_id', 'berkas', 'hasil'] as $bagian) {
            Pengaturan::simpan(self::PENGATURAN[$bagian], null, $oleh);
        }
    }

    private function clientSecret(): ?string
    {
        return $this->rahasia('client_secret');
    }

    private function rahasia(string $bagian): ?string
    {
        $nilai = Pengaturan::nilai(self::PENGATURAN[$bagian]);
        if (blank($nilai)) {
            return null;
        }
        try {
            return Crypt::decryptString($nilai);
        } catch (Throwable) {
            // Saved under another APP_KEY: as good as empty.
            return null;
        }
    }

    private function tokenAkses(): string
    {
        return $this->mintaToken(['grant_type' => 'refresh_token', 'refresh_token' => $this->rahasia('refresh_token')])['access_token'];
    }

    /**
     * @param  array<string, string|null>  $isian
     * @return array<string, mixed>
     */
    private function mintaToken(array $isian): array
    {
        $jawaban = Http::asForm()->acceptJson()->timeout(30)->post(config('services.google_drive.token_url'), $isian + [
            'client_id' => $this->clientId(),
            'client_secret' => $this->clientSecret(),
        ]);
        if ($jawaban->json('error') === 'invalid_grant') {
            if (($isian['grant_type'] ?? null) === 'refresh_token') {
                // Revoked or expired for good: show Drive as not connected.
                Pengaturan::simpan(self::PENGATURAN['refresh_token'], null);
            }
            throw new RuntimeException('Izin Google Drive sudah tidak berlaku (dicabut, atau aplikasi OAuth masih berstatus Testing sehingga kedaluwarsa 7 hari). Hubungkan ulang akun Google.');
        }
        if ($jawaban->failed() || blank($jawaban->json('access_token'))) {
            throw new RuntimeException('Google menolak permintaan token: '.($jawaban->json('error_description') ?? $jawaban->json('error') ?? 'HTTP '.$jawaban->status()).'. Periksa Client ID dan Client secret.');
        }

        return $jawaban->json();
    }

    private function buatFolder(string $akses): string
    {
        return $this->periksa(Http::withToken($akses)->acceptJson()->timeout(30)
            ->post(config('services.google_drive.api_url').'/files?fields=id', [
                'name' => self::NAMA_FOLDER,
                'mimeType' => 'application/vnd.google-apps.folder',
            ]))->json('id');
    }

    /** Opens a resumable upload; makes the folder again if it was deleted on Drive. */
    private function mulaiUnggah(string $akses, string $nama, int $ukuran, bool $ulang = false): string
    {
        $jawaban = Http::withToken($akses)->timeout(30)
            ->withHeaders(['X-Upload-Content-Type' => 'application/zip', 'X-Upload-Content-Length' => (string) $ukuran])
            ->post(config('services.google_drive.upload_url').'/files?uploadType=resumable&fields=id', [
                'name' => $nama,
                'parents' => [Pengaturan::nilai(self::PENGATURAN['folder_id'])],
            ]);
        if ($jawaban->status() === 404 && ! $ulang) {
            Pengaturan::simpan(self::PENGATURAN['folder_id'], $this->buatFolder($akses));

            return $this->mulaiUnggah($akses, $nama, $ukuran, true);
        }
        $sesi = $this->periksa($jawaban)->header('Location');
        if (blank($sesi)) {
            throw new RuntimeException('Google Drive tidak membuka sesi unggah.');
        }

        return $sesi;
    }

    private function unggahPotongan(string $akses, string $sesi, string $berkas, int $ukuran): string
    {
        $baca = fopen($berkas, 'rb');
        try {
            $awal = 0;
            $macet = 0;
            do {
                $potongan = $ukuran === 0 ? '' : fread($baca, self::UKURAN_POTONGAN);
                $akhir = $awal + strlen($potongan) - 1;
                $rentang = $ukuran === 0 ? 'bytes */0' : "bytes {$awal}-{$akhir}/{$ukuran}";
                $jawaban = Http::withToken($akses)->timeout(300)
                    ->withHeaders(['Content-Range' => $rentang])
                    ->withBody($potongan, 'application/zip')
                    ->put($sesi);

                if ($jawaban->status() === 308) {
                    // Google says how much it has; carry on from there.
                    $diterima = preg_match('/bytes=0-(\d+)/', (string) $jawaban->header('Range'), $m) ? (int) $m[1] + 1 : 0;
                    if ($diterima <= $awal && ++$macet >= 3) {
                        throw new RuntimeException('Unggahan ke Google Drive tidak maju.');
                    }
                    fseek($baca, $diterima);
                    $awal = $diterima;

                    continue;
                }

                return $this->periksa($jawaban)->json('id');
            } while ($awal < $ukuran);
        } finally {
            fclose($baca);
        }

        throw new RuntimeException('Unggahan ke Google Drive tidak selesai.');
    }

    private function periksa(Response $jawaban): Response
    {
        if ($jawaban->failed()) {
            $pesan = $jawaban->json('error.message') ?? 'HTTP '.$jawaban->status();
            throw new RuntimeException("Google Drive menolak permintaan: {$pesan}");
        }

        return $jawaban;
    }
}
