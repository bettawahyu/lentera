<?php

namespace App\Http\Controllers\Sistem;

use App\Http\Controllers\Controller;
use App\Models\Pengaturan;
use App\Services\CadanganDrive;
use App\Services\Pencadangan;
use App\Services\TugasBerkala;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The system admin sets the automatic backup, makes one now, and downloads
 * or deletes the ones on the server. Also shows when each recurring job last ran.
 */
class PencadanganController extends Controller
{
    public function __construct(private Pencadangan $cadangan) {}

    public function index(TugasBerkala $tugas, CadanganDrive $drive): View
    {
        return view('sistem.pencadangan.index', [
            'cadangan' => $this->cadangan,
            'drive' => $drive,
            'diDrive' => $drive->berkas(),
            'daftar' => $this->cadangan->daftar(),
            'tugas' => collect($tugas->daftar())->map(fn ($t, $nama) => [
                'label' => $t['label'],
                'terakhir' => $tugas->terakhir($nama),
                'hasil' => $tugas->hasil($nama),
            ]),
            'hasilTerakhir' => Pengaturan::nilai('cadangan.hasil_terakhir'),
            'pemicu' => $tugas->pemicu(),
            'cronTerakhir' => $tugas->cronTerakhir(),
            'cronHidup' => $tugas->cronHidup(),
            'zipAda' => class_exists(\ZipArchive::class),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'tiap_hari' => ['required', 'integer', 'between:1,30'],
            'jam' => ['required', 'date_format:H:i'],
            'pemicu' => ['required', 'in:'.implode(',', array_keys(TugasBerkala::PEMICU))],
        ]);

        Pengaturan::simpan('cadangan.aktif', $request->boolean('aktif') ? '1' : '0', $request->user());
        Pengaturan::simpan('cadangan.tiap_hari', (string) $data['tiap_hari'], $request->user());
        Pengaturan::simpan('cadangan.jam', $data['jam'], $request->user());
        Pengaturan::simpan('jadwal.pemicu', $data['pemicu'], $request->user());
        Pengaturan::simpan('cadangan.sertakan_berkas', $request->boolean('sertakan_berkas') ? '1' : '0', $request->user());

        return redirect()->route('sistem.pencadangan.index')->with('status', 'Pengaturan pencadangan disimpan.');
    }

    public function store(): RedirectResponse
    {
        try {
            $nama = $this->cadangan->buat();
        } catch (RuntimeException $e) {
            return redirect()->route('sistem.pencadangan.index')->withErrors(['cadangan' => 'Pencadangan gagal: '.$e->getMessage()]);
        }

        return redirect()->route('sistem.pencadangan.index')->with('status', "Cadangan {$nama} dibuat.");
    }

    public function unduh(string $nama): StreamedResponse
    {
        $path = $this->cadangan->path($nama);
        abort_if($path === null, 404);
        $this->cadangan->tandaiDisalinKeluar();

        return Storage::download($path, $nama);
    }

    public function destroy(string $nama): RedirectResponse
    {
        abort_unless($this->cadangan->hapus($nama), 404);

        return redirect()->route('sistem.pencadangan.index')->with('status', "Cadangan {$nama} dihapus.");
    }
}
