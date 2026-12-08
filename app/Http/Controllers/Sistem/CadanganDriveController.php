<?php

namespace App\Http\Controllers\Sistem;

use App\Http\Controllers\Controller;
use App\Services\CadanganDrive;
use App\Services\Pencadangan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * The system admin connects a Google account so each backup is also copied
 * to Google Drive, and can send an older backup there by hand.
 */
class CadanganDriveController extends Controller
{
    private const KUNCI_STATE = 'gdrive-oauth-state';

    public function __construct(private CadanganDrive $drive) {}

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'client_id' => ['nullable', 'string', 'max:255'],
            'client_secret' => ['nullable', 'string', 'max:255'],
        ], [], ['client_id' => 'Client ID', 'client_secret' => 'Client secret']);

        // An empty secret field keeps the saved one; it is never shown back.
        $this->drive->simpanKlien($data['client_id'] ?? null, $data['client_secret'] ?? null, $request->user());

        return $this->kembali()->with('status', 'Klien OAuth Google disimpan.'.($this->drive->siap() && ! $this->drive->terhubung() ? ' Sekarang klik Hubungkan akun Google.' : ''));
    }

    public function hubungkan(Request $request): RedirectResponse
    {
        if (! $this->drive->siap()) {
            return $this->kembali()->withErrors(['drive' => 'Isi Client ID dan Client secret dulu.']);
        }
        $state = Str::random(40);
        $request->session()->put(self::KUNCI_STATE, $state);

        return redirect()->away($this->drive->urlOtorisasi($state));
    }

    public function kembaliDariGoogle(Request $request): RedirectResponse
    {
        $state = $request->session()->pull(self::KUNCI_STATE);
        if (! is_string($state) || ! hash_equals($state, (string) $request->query('state'))) {
            return $this->kembali()->withErrors(['drive' => 'Sesi menghubungkan Google Drive sudah tidak berlaku. Coba lagi.']);
        }
        if ($request->filled('error')) {
            return $this->kembali()->withErrors(['drive' => 'Akses Google Drive tidak diberikan ('.Str::limit((string) $request->query('error'), 60).').']);
        }

        try {
            $this->drive->sambungkan((string) $request->query('code'), $request->user());
        } catch (RuntimeException $e) {
            return $this->kembali()->withErrors(['drive' => 'Gagal menghubungkan Google Drive: '.$e->getMessage()]);
        }

        return $this->kembali()->with('status', 'Google Drive terhubung. Cadangan berikutnya ikut disalin ke folder "'.CadanganDrive::NAMA_FOLDER.'".');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $this->drive->putuskan($request->user());

        return $this->kembali()->with('status', 'Google Drive diputuskan. Salinan yang sudah ada di Drive tidak dihapus.');
    }

    public function kirim(Pencadangan $cadangan, string $nama): RedirectResponse
    {
        abort_if($cadangan->path($nama) === null, 404);

        try {
            $this->drive->kirim($nama);
        } catch (RuntimeException $e) {
            return $this->kembali()->withErrors(['drive' => "Cadangan {$nama} gagal dikirim: ".$e->getMessage()]);
        }

        return $this->kembali()->with('status', "Cadangan {$nama} disalin ke Google Drive.");
    }

    private function kembali(): RedirectResponse
    {
        return redirect()->route('sistem.pencadangan.index');
    }
}
