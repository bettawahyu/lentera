<?php

namespace App\Http\Controllers;

use App\Enums\TipeAnggota;
use App\Models\BidangFokus;
use App\Models\Dosen;
use App\Models\JenisLuaran;
use App\Models\Mitra;
use App\Models\Penilaian;
use App\Models\PeriodeHibah;
use App\Models\Proposal;
use App\Models\RumpunIlmu;
use App\Models\TemplateDokumen;
use App\Services\AlurProposal;
use App\Services\KuotaKeterlibatan;
use App\Services\SyaratSkema;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProposalController extends Controller
{
    /**
     * The lecturer's own proposals, as lead or member, plus open calls.
     */
    public function index(Request $request, SyaratSkema $syarat, KuotaKeterlibatan $kuota): View
    {
        $dosen = $request->user()->dosen;
        $periodeDibuka = PeriodeHibah::sedangDibuka()->with('skema.jenisLuaranWajib')->orderBy('tgl_tutup')->get();

        return view('proposal.index', [
            'dosen' => $dosen,
            'periodeDibuka' => $periodeDibuka,
            // Per call: the scheme's requirements, what keeps this lecturer from
            // leading one, and a draft of theirs to carry on with.
            'syarat' => $periodeDibuka->mapWithKeys(fn (PeriodeHibah $p) => [$p->id => [
                'ringkasan' => $syarat->ringkasan($p->skema),
                'kekurangan' => $this->kekuranganKetua($dosen, $p, $syarat, $kuota),
                'draf' => $dosen ? $kuota->drafDiPeriode($dosen, $p) : null,
            ]]),
            'sebagaiKetua' => $dosen?->proposalSebagaiKetua()->with('periode.skema')->latest()->get() ?? collect(),
            'sebagaiAnggota' => $dosen
                ? Proposal::whereHas('anggota', fn ($q) => $q->where('tipe', TipeAnggota::Dosen)->where('dosen_id', $dosen->id))
                    ->with(['periode.skema', 'ketua', 'anggota' => fn ($q) => $q->where('dosen_id', $dosen->id)])
                    ->latest()->get()
                : collect(),
        ]);
    }

    public function create(Request $request, PeriodeHibah $periode): View|RedirectResponse
    {
        if ($redirect = $this->butuhProfil($request)) {
            return $redirect;
        }
        abort_unless($periode->menerimaPengajuan(), 404);
        if ($redirect = $this->belumMemenuhiSyarat($request, $periode)) {
            return $redirect;
        }

        return view('proposal.create', [
            'periode' => $periode->load('skema'),
            'bidangFokus' => $this->bidangFokus($periode),
            'cabangIlmu' => $this->cabangIlmu(),
        ]);
    }

    public function store(Request $request, PeriodeHibah $periode): RedirectResponse
    {
        if ($redirect = $this->butuhProfil($request)) {
            return $redirect;
        }
        abort_unless($periode->menerimaPengajuan(), 404);
        if ($redirect = $this->belumMemenuhiSyarat($request, $periode)) {
            return $redirect;
        }

        $data = $this->validasiIdentitas($request, $periode);
        $data['lama_tahun'] = $periode->skema->is_multitahun ? ($data['lama_tahun'] ?? 1) : 1;

        $proposal = $periode->proposal()->create($data + ['ketua_id' => $request->user()->dosen->id]);

        return redirect()->route('proposal.show', $proposal)->with('status', 'Draf proposal dibuat. Lengkapi anggota, RAB, luaran, dan substansi.');
    }

    public function show(Request $request, Proposal $proposal, AlurProposal $alur): View
    {
        Gate::authorize('view', $proposal);

        $proposal->load(['periode.skema', 'ketua', 'bidangFokus', 'cabangIlmu.induk.induk', 'anggota.dosen', 'mitra', 'rab', 'luaran.jenisLuaran', 'berkasSubstansi', 'riwayatStatus.pelaku', 'pencairan',
            'penilaian' => fn ($q) => $q->where('tahap', Penilaian::SELEKSI)->where('status', Penilaian::SELESAI)->orderBy('urutan_reviewer')]);

        return view('proposal.show', [
            'proposal' => $proposal,
            'bisaDiubah' => Gate::allows('update', $proposal),
            'kekurangan' => Gate::allows('update', $proposal) ? $alur->kekurangan($proposal) : [],
            'bidangFokus' => $this->bidangFokus($proposal->periode),
            'cabangIlmu' => $this->cabangIlmu(),
            'pilihanMitra' => Mitra::bisaDipilih($request->user())->orderBy('nama')->get(['id', 'nama', 'bidang', 'status']),
            'jenisLuaran' => JenisLuaran::aktif()->untukKegiatan($proposal->periode->skema->jenis_kegiatan)->berurutan()->get(),
            // Report templates belong on the report pages, not next to the substance upload.
            'templat' => TemplateDokumen::berlakuUntuk($proposal->periode->skema_id, $proposal->periode->tahun_anggaran)
                ->where('jenis', TemplateDokumen::SUBSTANSI)
                ->whereHas('berkasTerbaru')->get(),
        ]);
    }

    public function update(Request $request, Proposal $proposal): RedirectResponse
    {
        Gate::authorize('update', $proposal);

        $data = $this->validasiIdentitas($request, $proposal->periode);
        $data['lama_tahun'] = $proposal->periode->skema->is_multitahun ? ($data['lama_tahun'] ?? 1) : 1;
        $proposal->update($data);

        return back()->with('status', 'Identitas proposal tersimpan.');
    }

    public function destroy(Proposal $proposal): RedirectResponse
    {
        Gate::authorize('delete', $proposal);

        $proposal->delete();

        return redirect()->route('proposal.index')->with('status', 'Draf proposal dihapus.');
    }

    public function kirim(Request $request, Proposal $proposal, AlurProposal $alur): RedirectResponse
    {
        Gate::authorize('update', $proposal);

        $alur->kirim($proposal, $request->user());

        return back()->with('status', 'Proposal terkirim.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validasiIdentitas(Request $request, PeriodeHibah $periode): array
    {
        return $request->validate([
            'judul' => ['required', 'string', 'max:500'],
            'ringkasan' => ['required', 'string', 'max:5000'],
            'kata_kunci' => ['nullable', 'string', 'max:255'],
            'cabang_ilmu_id' => ['nullable', Rule::exists('rumpun_ilmu', 'id')->where('tingkat', RumpunIlmu::CABANG)],
            'bidang_fokus_id' => ['nullable', 'exists:bidang_fokus,id'],
            'tkt_awal' => ['nullable', 'integer', 'between:1,9'],
            'tkt_target' => ['nullable', 'integer', 'between:1,9', 'gte:tkt_awal'],
            'lama_tahun' => ['nullable', 'integer', 'between:1,'.$periode->skema->lama_maks_tahun],
        ]);
    }

    private function bidangFokus(PeriodeHibah $periode)
    {
        return BidangFokus::where('jenis_kegiatan', $periode->skema->jenis_kegiatan)->where('is_active', true)->orderBy('nama')->get();
    }

    private function cabangIlmu()
    {
        return RumpunIlmu::cabangAktif()->with('induk.induk')->get()->sortBy(fn (RumpunIlmu $cabang) => $cabang->jalur())->values();
    }

    private function belumMemenuhiSyarat(Request $request, PeriodeHibah $periode): ?RedirectResponse
    {
        $dosen = $request->user()->dosen;
        $kuota = app(KuotaKeterlibatan::class);
        if ($draf = $kuota->drafDiPeriode($dosen, $periode)) {
            return redirect()->route('proposal.show', $draf)->with('status', 'Anda sudah punya draf di periode ini. Lanjutkan draf ini.');
        }
        $kekurangan = $this->kekuranganKetua($dosen, $periode, app(SyaratSkema::class), $kuota);

        return $kekurangan ? redirect()->route('proposal.index')->withErrors($kekurangan) : null;
    }

    /**
     * The scheme's lead requirements, an unfinished grant under the same scheme,
     * and the yearly quota.
     *
     * @return list<string>
     */
    private function kekuranganKetua(?Dosen $dosen, PeriodeHibah $periode, SyaratSkema $syarat, KuotaKeterlibatan $kuota): array
    {
        return [
            ...$syarat->kekuranganKetua($dosen, $periode->skema),
            ...($dosen ? $kuota->kekuranganKetua($dosen, $periode) : []),
        ];
    }

    private function butuhProfil(Request $request): ?RedirectResponse
    {
        return $request->user()->dosen
            ? null
            : redirect()->route('profil-dosen.edit')->with('status', 'Lengkapi profil dosen sebelum membuat proposal.');
    }
}
