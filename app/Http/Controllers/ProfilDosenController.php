<?php

namespace App\Http\Controllers;

use App\Enums\JabatanFungsional;
use App\Models\Dosen;
use App\Models\ProgramStudi;
use App\Services\Sinta;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

class ProfilDosenController extends Controller
{
    public function edit(Request $request): View
    {
        $dosen = $request->user()->dosen?->load('riwayatPendidikan');

        return view('dosen.profil', [
            'dosen' => $dosen,
            'prodi' => ProgramStudi::aktifAtau($dosen?->prodi_id)->with('fakultas')->orderBy('nama')->get(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $id = $user->dosen?->id;

        // Accept a full profile URL as well as a bare ID; only the ID is stored.
        $scholar = trim((string) $request->input('google_scholar_id'));
        if (preg_match('/[?&]user=([^&#]+)/', $scholar, $m)) {
            $scholar = $m[1];
        }
        // ORCID is also often pasted as its full https://orcid.org/... link.
        $orcid = preg_replace('#^https?://(www\.)?orcid\.org/#i', '', trim((string) $request->input('orcid')));
        $request->merge([
            'sinta_id' => Sinta::idDari($request->input('sinta_id')),
            'google_scholar_id' => $scholar === '' ? null : $scholar,
            'orcid' => $orcid === '' ? null : strtoupper($orcid),
            'sertifikasi_dosen' => $request->boolean('sertifikasi_dosen'),
            'pekerti' => $request->boolean('pekerti'),
            'applied_approach' => $request->boolean('applied_approach'),
        ]);

        $data = $request->validate([
            'nama' => ['required', 'string', 'max:255'],
            'gelar_depan' => ['nullable', 'string', 'max:50'],
            'gelar_belakang' => ['nullable', 'string', 'max:100'],
            'nidn' => ['nullable', 'string', 'max:20', Rule::unique('dosen')->ignore($id)],
            'nuptk' => ['nullable', 'string', 'max:20', Rule::unique('dosen')->ignore($id)],
            'sinta_id' => ['nullable', 'digits_between:1,20'],
            'google_scholar_id' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9_-]+$/'],
            // A programme switched off is no longer offered, but a lecturer already in it keeps it.
            'prodi_id' => ['nullable', Rule::exists('program_studi', 'id')
                ->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $user->dosen?->prodi_id))],
            'jabatan_fungsional' => ['nullable', Rule::enum(JabatanFungsional::class)],
            'orcid' => ['nullable', 'regex:/^\d{4}-\d{4}-\d{4}-\d{3}[\dX]$/'],
            'bidang_keahlian' => ['nullable', 'string', 'max:255'],
            'tmt_dosen' => ['nullable', 'date', 'before_or_equal:today'],
            'sertifikasi_dosen' => ['boolean'],
            'no_serdos' => ['nullable', 'required_if:sertifikasi_dosen,true', 'string', 'max:30'],
            'tahun_serdos' => ['nullable', 'required_if:sertifikasi_dosen,true', 'integer', 'between:1990,'.now()->year],
            'pekerti' => ['boolean'],
            'tahun_pekerti' => ['nullable', 'integer', 'between:1980,'.now()->year],
            'applied_approach' => ['boolean'],
            'tahun_applied_approach' => ['nullable', 'integer', 'between:1980,'.now()->year],
            'alamat' => ['nullable', 'string', 'max:500'],
            'no_hp' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+()\-\s]+$/'],
            'tempat_lahir' => ['nullable', 'string', 'max:100'],
            'tgl_lahir' => ['nullable', 'date', 'before:today'],
            'jenis_kelamin' => ['nullable', Rule::in(array_keys(Dosen::JENIS_KELAMIN))],
            'status_pernikahan' => ['nullable', Rule::in(array_keys(Dosen::STATUS_PERNIKAHAN))],
        ], [
            'no_hp.regex' => 'Nomor telepon hanya berisi angka, spasi, +, -, atau tanda kurung.',
            'orcid.regex' => 'ORCID ditulis 0000-0000-0000-0000.',
            'sinta_id.digits_between' => 'ID SINTA berupa angka, atau tempel tautan profil SINTA.',
            'no_serdos.required_if' => 'Isi nomor sertifikat pendidik bila sudah tersertifikasi.',
            'tahun_serdos.required_if' => 'Isi tahun sertifikasi bila sudah tersertifikasi.',
        ]);

        // A status set back to "belum" drops the details that went with it.
        if (! $data['sertifikasi_dosen']) {
            $data['no_serdos'] = $data['tahun_serdos'] = null;
        }
        if (! $data['pekerti']) {
            $data['tahun_pekerti'] = null;
        }
        if (! $data['applied_approach']) {
            $data['tahun_applied_approach'] = null;
        }

        // Synced figures of another SINTA profile no longer apply, and the new one may be synced at once.
        // Figures the lecturer typed in are theirs, so they stay.
        $lama = $user->dosen;
        if ($lama !== null && $lama->sinta_id !== $data['sinta_id']) {
            $data['sinkron_terakhir_at'] = null;
            if ($lama->sinta_id !== null && $lama->sumber_metrik !== 'manual') {
                $data += array_fill_keys(Dosen::METRIK_SINTA, null) + ['sumber_metrik' => null, 'metrik_diperbarui_at' => null];
            }
        }

        // Saving the lecturer also renames the account (Dosen::booted).
        $user->dosen()->updateOrCreate([], $data);

        return redirect()->route('profil-dosen.edit')->with('status', 'Profil dosen tersimpan.');
    }

    /**
     * The lecturer's own entry of their SINTA figures, also to correct a sync.
     * It does not change when they may next sync.
     */
    public function updateMetrik(Request $request): RedirectResponse
    {
        $dosen = $request->user()->dosen;
        if ($dosen === null) {
            return redirect()->route('profil-dosen.edit')->with('gagal', 'Simpan profil dosen terlebih dahulu.');
        }

        $data = $request->validateWithBag('metrik', [
            'skor_sinta' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'h_index_scopus' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'h_index_scholar' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'sitasi_scopus' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'sitasi_scholar' => ['nullable', 'integer', 'min:0', 'max:10000000'],
        ], [], [
            'skor_sinta' => 'skor SINTA',
            'h_index_scopus' => 'h-index Scopus',
            'h_index_scholar' => 'h-index Scholar',
            'sitasi_scopus' => 'sitasi Scopus',
            'sitasi_scholar' => 'sitasi Scholar',
        ]);

        $dosen->fill($data);
        if ($dosen->isDirty(Dosen::METRIK_SINTA)) {
            $dosen->fill(['sumber_metrik' => 'manual', 'metrik_diperbarui_at' => now()])->save();
        }

        return redirect()->route('profil-dosen.edit')->with('status', 'Metrik SINTA tersimpan.');
    }

    /**
     * Reads the figures from the text of the SINTA profile page that the lecturer opened and
     * copied in their own browser. Nothing is sent to SINTA, so it is not limited to once a month.
     */
    public function tempelMetrik(Request $request): RedirectResponse
    {
        $dosen = $request->user()->dosen;
        $kembali = redirect()->route('profil-dosen.edit');
        if ($dosen === null) {
            return $kembali->with('gagal', 'Simpan profil dosen terlebih dahulu.');
        }

        $request->validateWithBag('tempel', ['teks_sinta' => ['required', 'string', 'max:200000']], [
            'teks_sinta.required' => 'Tempel teks halaman profil SINTA Anda terlebih dahulu.',
        ]);

        try {
            $metrik = Sinta::bacaTeks($request->input('teks_sinta'), $dosen->sinta_id);
        } catch (RuntimeException $e) {
            return $kembali->withErrors(['teks_sinta' => $e->getMessage()], 'tempel')->withInput();
        }

        $dosen->update($metrik + ['sumber_metrik' => 'tempel', 'metrik_diperbarui_at' => now()]);

        return $kembali->with('status', 'Metrik SINTA diambil dari teks yang ditempel. Periksa angkanya; bila ada yang keliru, koreksi lewat isian manual.');
    }

    /**
     * Copies the score, h-index and citations from the lecturer's SINTA profile: through the
     * SINTA API once it is set up, else by reading the public profile page once, as a named bot.
     * Lecturers sync their own profile at most once a month (Dosen::JEDA_SINKRON_SINTA_BULAN),
     * and a refused request counts too, so SINTA is never asked again sooner. A failed sync
     * keeps the figures already stored.
     */
    public function sinkronSinta(Request $request, Sinta $sinta): RedirectResponse
    {
        $dosen = $request->user()->dosen;
        $kembali = redirect()->route('profil-dosen.edit');

        if ($dosen?->sinta_id === null) {
            return $kembali->with('gagal', 'Isi dan simpan ID SINTA terlebih dahulu.');
        }
        // The month's slot is taken before asking, in one conditional update, so a refusal, an
        // error or a second request sent at the same moment cannot reach SINTA again this month.
        $sekarang = now();
        $diambil = Dosen::whereKey($dosen->id)
            ->where(fn ($q) => $q->whereNull('sinkron_terakhir_at')
                ->orWhere('sinkron_terakhir_at', '<=', $sekarang->copy()->subMonthsNoOverflow(Dosen::JEDA_SINKRON_SINTA_BULAN)))
            ->update(['sinkron_terakhir_at' => $sekarang]);
        $dosen->refresh();
        if ($diambil === 0) {
            return $kembali->with('peringatan', 'Sinkron SINTA berikutnya tersedia mulai '.$dosen->sinkronSintaBerikutnya()?->translatedFormat('d F Y').'.');
        }

        $sumber = Sinta::sumber();

        try {
            $metrik = $sinta->ambilMetrik($dosen->sinta_id);
        } catch (RuntimeException $e) {
            Log::warning('Sinkron SINTA gagal', ['dosen_id' => $dosen->id, 'sinta_id' => $dosen->sinta_id, 'sumber' => $sumber, 'pesan' => $e->getMessage()]);

            return $kembali->with('gagal', 'Sinkron SINTA gagal: '.$e->getMessage().' Data sebelumnya tetap tersimpan. '
                .'Anda dapat memakai "Tempel dari halaman SINTA" atau mengisi metrik secara manual; sinkron berikutnya tersedia mulai '
                .$dosen->sinkronSintaBerikutnya()->translatedFormat('d F Y').'.');
        }

        $dosen->update($metrik + ['sumber_metrik' => $sumber, 'metrik_diperbarui_at' => now()]);

        return $kembali->with('status', 'Data SINTA diperbarui.');
    }
}
