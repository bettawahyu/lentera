<?php

namespace App\Services;

use App\Enums\JenisKegiatan;
use App\Enums\StatusProposal;
use App\Enums\TipeAnggota;
use App\Models\Dosen;
use App\Models\Pengaturan;
use App\Models\PeriodeHibah;
use App\Models\Proposal;
use App\Models\SkemaHibah;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * How many grants a lecturer takes part in per budget year, and whether they
 * still run one under the same scheme. With the default 1 and 2 a lecturer may
 * lead one and join one, or join two, as DRTPM rules have it.
 */
class KuotaKeterlibatan
{
    public const MAKS_KETUA = 'kuota.maks_ketua';

    public const MAKS_TOTAL = 'kuota.maks_total';

    public const TERPISAH_PER_JENIS = 'kuota.terpisah_per_jenis';

    /**
     * Statuses under which a grant has not finished yet.
     *
     * @var list<StatusProposal>
     */
    private const BELUM_SELESAI = [
        StatusProposal::Diajukan, StatusProposal::Ditinjau, StatusProposal::Dikembalikan,
        StatusProposal::Disetujui, StatusProposal::Didanai, StatusProposal::Berjalan, StatusProposal::Dimonev,
    ];

    public function maksKetua(): int
    {
        return (int) Pengaturan::nilai(self::MAKS_KETUA, '1');
    }

    public function maksTotal(): int
    {
        return (int) Pengaturan::nilai(self::MAKS_TOTAL, '2');
    }

    public function terpisahPerJenis(): bool
    {
        return Pengaturan::nilai(self::TERPISAH_PER_JENIS, '1') === '1';
    }

    /**
     * The proposals the lecturer counts in for the call's year, each with the
     * role held: 'ketua' or 'anggota'.
     *
     * @return Collection<int, array{proposal: Proposal, peran: string}>
     */
    public function keterlibatan(Dosen $dosen, PeriodeHibah $periode, ?Proposal $kecuali = null): Collection
    {
        $periode->loadMissing('skema');

        return $this->proposalTerhitung($periode->tahun_anggaran, $periode->skema->jenis_kegiatan)
            ->where(fn ($q) => $q->where('ketua_id', $dosen->id)
                ->orWhereHas('anggota', fn ($a) => $a->where('tipe', TipeAnggota::Dosen)->where('dosen_id', $dosen->id)->whereNull('ditolak_at')))
            ->when($kecuali, fn ($q) => $q->whereKeyNot($kecuali->id))
            ->orderBy('id')
            ->get()
            ->map(fn (Proposal $p) => ['proposal' => $p, 'peran' => $p->ketua_id === $dosen->id ? 'ketua' : 'anggota']);
    }

    /**
     * Proposals that count toward the year's quota: sent, not turned down, and
     * of that year (or a multi-year grant still running then). With the quota
     * kept per kind of activity, only that kind.
     *
     * @return Builder<Proposal>
     */
    public function proposalTerhitung(int $tahun, JenisKegiatan $jenis): Builder
    {
        return Proposal::query()
            ->tap(fn ($q) => $this->terhitung($q))
            ->tap(fn ($q) => $this->berlakuDiTahun($q, $tahun))
            ->when($this->terpisahPerJenis(), fn ($q) => $q->whereHas('periode.skema', fn ($s) => $s->where('jenis_kegiatan', $jenis)))
            ->with('periode.skema');
    }

    /**
     * Lecturers who reached the lead or the total limit in the year, for LPPM.
     *
     * @return Collection<int, array{dosen: Dosen, jenis: ?JenisKegiatan, ketua: int, anggota: int}>
     */
    public function mencapaiBatas(int $tahun): Collection
    {
        $daftarJenis = $this->terpisahPerJenis() ? JenisKegiatan::cases() : [JenisKegiatan::cases()[0]];
        $hasil = collect();

        foreach ($daftarJenis as $jenis) {
            $hitung = [];
            $this->proposalTerhitung($tahun, $jenis)
                ->with(['anggota' => fn ($a) => $a->where('tipe', TipeAnggota::Dosen)->whereNull('ditolak_at')])
                ->get()
                ->each(function (Proposal $p) use (&$hitung) {
                    $hitung[$p->ketua_id]['ketua'] = ($hitung[$p->ketua_id]['ketua'] ?? 0) + 1;
                    foreach ($p->anggota as $a) {
                        $hitung[$a->dosen_id]['anggota'] = ($hitung[$a->dosen_id]['anggota'] ?? 0) + 1;
                    }
                });

            $penuh = collect($hitung)->filter(fn ($h, $id) => $id
                && (($h['ketua'] ?? 0) >= $this->maksKetua() || ($h['ketua'] ?? 0) + ($h['anggota'] ?? 0) >= $this->maksTotal()));
            $dosen = Dosen::whereIn('id', $penuh->keys())->get()->keyBy('id');

            foreach ($penuh as $id => $h) {
                if ($dosen->has($id)) {
                    $hasil->push([
                        'dosen' => $dosen[$id],
                        'jenis' => $this->terpisahPerJenis() ? $jenis : null,
                        'ketua' => $h['ketua'] ?? 0,
                        'anggota' => $h['anggota'] ?? 0,
                    ]);
                }
            }
        }

        return $hasil->sortBy(fn ($h) => $h['dosen']->nama)->values();
    }

    /**
     * What keeps the lecturer from leading one more proposal in this call.
     *
     * @return list<string>
     */
    public function kekuranganKetua(Dosen $dosen, PeriodeHibah $periode, ?Proposal $kecuali = null): array
    {
        $masalah = [];

        $aktif = $this->hibahBelumSelesai($dosen, $periode->skema, $kecuali);
        if ($aktif !== null) {
            $masalah[] = "Anda masih menjadi ketua proposal \"{$aktif->judul}\" pada skema {$periode->skema->nama} (status: {$aktif->status->label()}). "
                .'Proposal baru di skema ini bisa diajukan setelah kegiatan tersebut selesai.';
        }

        $terlibat = $this->keterlibatan($dosen, $periode, $kecuali);
        $ketua = $terlibat->where('peran', 'ketua')->count();
        $lingkup = $this->lingkup($periode);
        if ($ketua >= $this->maksKetua()) {
            $masalah[] = "Anda sudah menjadi ketua di {$ketua} proposal {$lingkup} (maksimal {$this->maksKetua()}): ".$this->daftarJudul($terlibat->where('peran', 'ketua')).'.';
        } elseif ($terlibat->count() >= $this->maksTotal()) {
            $masalah[] = "Anda sudah terlibat di {$terlibat->count()} proposal {$lingkup} (maksimal {$this->maksTotal()} sebagai ketua atau anggota): ".$this->daftarJudul($terlibat).'.';
        }

        return $masalah;
    }

    /**
     * What keeps the lecturer from joining one more proposal in this call as a member.
     *
     * @return list<string>
     */
    public function kekuranganAnggota(Dosen $dosen, PeriodeHibah $periode, ?Proposal $kecuali = null): array
    {
        $terlibat = $this->keterlibatan($dosen, $periode, $kecuali);
        if ($terlibat->count() < $this->maksTotal()) {
            return [];
        }

        return ["{$dosen->namaLengkap()} sudah terlibat di {$terlibat->count()} proposal {$this->lingkup($periode)} (maksimal {$this->maksTotal()} sebagai ketua atau anggota)."];
    }

    /**
     * Every quota breach in the proposal's team, checked when the lead sends it.
     *
     * @return list<string>
     */
    public function pelanggaran(Proposal $proposal): array
    {
        $proposal->loadMissing(['periode.skema', 'ketua', 'anggota.dosen']);
        $periode = $proposal->periode;

        $masalah = $this->kekuranganKetua($proposal->ketua, $periode, $proposal);
        foreach ($proposal->anggota->where('tipe', TipeAnggota::Dosen)->whereNull('ditolak_at') as $anggota) {
            if ($anggota->dosen !== null) {
                array_push($masalah, ...$this->kekuranganAnggota($anggota->dosen, $periode, $proposal));
            }
        }

        return $masalah;
    }

    /**
     * An unfinished grant the lecturer leads under the scheme, if any. A
     * follow-up year of a multi-year grant may still be proposed.
     */
    public function hibahBelumSelesai(Dosen $dosen, SkemaHibah $skema, ?Proposal $kecuali = null): ?Proposal
    {
        return Proposal::where('ketua_id', $dosen->id)
            ->whereHas('periode', fn ($q) => $q->where('skema_id', $skema->id))
            ->when($kecuali, fn ($q) => $q->whereKeyNot($kecuali->id)->when(
                $kecuali->proposal_induk_id, fn ($q) => $q->whereKeyNot($kecuali->proposal_induk_id)))
            ->where(fn ($q) => $q->whereIn('status', self::BELUM_SELESAI)
                ->orWhere(fn ($d) => $d->where('status', StatusProposal::Draft)->whereNotNull('dikirim_at')))
            ->oldest()
            ->first();
    }

    /**
     * The lecturer's unsent draft in this call, to carry on instead of starting another.
     */
    public function drafDiPeriode(Dosen $dosen, PeriodeHibah $periode): ?Proposal
    {
        return Proposal::where('ketua_id', $dosen->id)->where('periode_id', $periode->id)
            ->where('status', StatusProposal::Draft)->whereNull('dikirim_at')
            ->latest()->first();
    }

    /**
     * Sent proposals that are not turned down. Drafts and unfunded ones do not count.
     */
    private function terhitung(Builder $query): void
    {
        $query->where(fn ($q) => $q->whereNotNull('dikirim_at')->orWhere('status', '!=', StatusProposal::Draft))
            ->where('status', '!=', StatusProposal::TidakDidanai);
    }

    /**
     * Proposals of that budget year, plus unfinished multi-year grants from
     * earlier years still planned to run that year whose next year has not been
     * proposed yet.
     */
    private function berlakuDiTahun(Builder $query, int $tahun): void
    {
        $query->where(fn ($q) => $q
            ->whereHas('periode', fn ($p) => $p->where('tahun_anggaran', $tahun))
            ->orWhere(fn ($m) => $m
                ->whereIn('status', self::BELUM_SELESAI)
                ->whereHas('periode', fn ($p) => $p->where('tahun_anggaran', '<', $tahun)
                    ->whereRaw('periode_hibah.tahun_anggaran + proposal.lama_tahun - proposal.tahun_ke >= ?', [$tahun]))
                ->whereNotExists(fn ($s) => $s->selectRaw('1')->from('proposal as lanjutan')
                    ->whereColumn('lanjutan.proposal_induk_id', 'proposal.id'))));
    }

    private function lingkup(PeriodeHibah $periode): string
    {
        return $this->terpisahPerJenis()
            ? "{$periode->skema->jenis_kegiatan->label()} tahun {$periode->tahun_anggaran}"
            : "tahun {$periode->tahun_anggaran}";
    }

    /**
     * @param  Collection<int, array{proposal: Proposal, peran: string}>  $terlibat
     */
    private function daftarJudul(Collection $terlibat): string
    {
        return $terlibat->map(fn ($t) => "\"{$t['proposal']->judul}\"")->implode(', ');
    }
}
