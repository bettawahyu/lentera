<?php

namespace App\Services\Cetak;

use App\Enums\StatusProposal;
use App\Enums\TipeAnggota;
use App\Models\Pengaturan;
use App\Models\Penilaian;
use App\Models\PeriodeHibah;
use App\Models\Proposal;
use App\Models\Role;
use App\Models\TemplatCetak;
use App\Models\User;
use App\Services\IdentitasAplikasi;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Symfony\Component\HttpFoundation\Response;

/**
 * The printed documents: which record each is printed for, the placeholders
 * its template may use, their values for one record, and the PDF itself.
 *
 * A template is HTML from the editor with {{placeholders}}. Each placeholder
 * becomes escaped text, or a block the app builds itself (the letterhead and
 * the tables), so a template can never inject markup or code.
 */
class DokumenCetak
{
    /**
     * @var array<string, array{nama: string, subjek: 'proposal'|'penilaian'|'periode', keterangan: string}>
     */
    public const JENIS = [
        'lembar_pengesahan' => ['nama' => 'Lembar pengesahan', 'subjek' => 'proposal', 'keterangan' => 'Dicetak dari halaman proposal setelah proposal dikirim.'],
        'sk_penetapan' => ['nama' => 'SK penetapan penerima hibah', 'subjek' => 'periode', 'keterangan' => 'Dicetak dari halaman Penetapan & SK setelah nomor SK dicatat.'],
        'kontrak' => ['nama' => 'Kontrak pelaksanaan', 'subjek' => 'proposal', 'keterangan' => 'Dicetak dari halaman proposal setelah nomor kontrak dicatat.'],
        'penilaian_reviewer' => ['nama' => 'Lembar penilaian reviewer', 'subjek' => 'penilaian', 'keterangan' => 'Dicetak reviewer atau LPPM setelah penilaian dikirim.'],
        'berita_acara_monev' => ['nama' => 'Berita acara monitoring dan evaluasi', 'subjek' => 'penilaian', 'keterangan' => 'Dicetak reviewer atau LPPM setelah hasil monev dikirim.'],
        'bast' => ['nama' => 'Berita acara serah terima hasil', 'subjek' => 'proposal', 'keterangan' => 'Dicetak dari halaman proposal setelah kegiatan selesai.'],
    ];

    /** Letterhead and signatory settings, with their labels. */
    public const PENGATURAN = [
        'cetak.nama_lppm' => 'Nama lembaga',
        'cetak.alamat' => 'Alamat',
        'cetak.kontak' => 'Telepon, email, atau laman',
        'cetak.kota' => 'Kota tempat tanda tangan',
        'cetak.ketua_lppm_nama' => 'Nama ketua LPPM',
        'cetak.ketua_lppm_nip' => 'NIP/NIDN ketua LPPM',
        'cetak.pimpinan_jabatan' => 'Jabatan pimpinan penanda tangan SK',
        'cetak.pimpinan_nama' => 'Nama pimpinan penanda tangan SK',
        'cetak.pimpinan_nip' => 'NIP/NIDN pimpinan',
    ];

    private const BAWAAN_PENGATURAN = [
        'cetak.nama_lppm' => 'Lembaga Penelitian dan Pengabdian kepada Masyarakat',
        'cetak.pimpinan_jabatan' => 'Rektor',
    ];

    private const BLOK = ['kop_surat', 'pindah_halaman', 'tabel_anggota', 'tabel_mitra', 'tabel_luaran', 'tabel_rab', 'tabel_nilai', 'tabel_penerima'];

    public function __construct(private IdentitasAplikasi $identitas, private PembersihHtml $pembersih) {}

    /**
     * The placeholders a document's template may use, with what each holds.
     *
     * @return array<string, array<string, string>> grouped for the editor's picker
     */
    public function variabel(string $kode): array
    {
        $umum = [
            'kop_surat' => 'Kop surat: logo, nama institusi, lembaga, alamat',
            'nama_institusi' => 'Nama institusi',
            'nama_lppm' => 'Nama lembaga (LPPM)',
            'kota' => 'Kota tempat tanda tangan',
            'tanggal_cetak' => 'Tanggal hari ini, contoh 8 Desember 2026',
            'ketua_lppm_nama' => 'Nama ketua LPPM',
            'ketua_lppm_nip' => 'NIP/NIDN ketua LPPM',
            'pimpinan_jabatan' => 'Jabatan pimpinan (contoh Rektor)',
            'pimpinan_nama' => 'Nama pimpinan',
            'pimpinan_nip' => 'NIP/NIDN pimpinan',
            'pindah_halaman' => 'Mulai halaman baru',
        ];

        $proposal = [
            'judul' => 'Judul proposal',
            'jenis_kegiatan' => 'Penelitian atau Pengabdian kepada Masyarakat',
            'skema' => 'Nama skema',
            'periode' => 'Nama periode hibah',
            'tahun_anggaran' => 'Tahun anggaran',
            'lama_kegiatan' => 'Lama kegiatan, contoh 1 tahun',
            'tahun_ke' => 'Tahun ke berapa (multitahun)',
            'ketua_nama' => 'Nama ketua dengan gelar',
            'ketua_nidn' => 'NIDN ketua',
            'ketua_nip' => 'NIP ketua',
            'ketua_jabatan_fungsional' => 'Jabatan fungsional ketua',
            'ketua_prodi' => 'Program studi ketua',
            'ketua_fakultas' => 'Fakultas ketua',
            'ketua_hp' => 'Nomor HP ketua',
            'ketua_email' => 'Email ketua',
            'jumlah_anggota_dosen' => 'Jumlah anggota dosen',
            'jumlah_mahasiswa' => 'Jumlah mahasiswa terlibat',
            'mitra' => 'Nama mitra, dipisah koma',
            'dana_diusulkan' => 'Dana diusulkan (Rp)',
            'dana_disetujui' => 'Dana disetujui (Rp)',
            'dana_disetujui_terbilang' => 'Dana disetujui dalam kata',
            'termin_1' => 'Jumlah termin 1 (Rp)',
            'termin_2' => 'Jumlah termin 2 (Rp)',
            'termin_1_persen' => 'Persentase termin 1',
            'no_sk' => 'Nomor SK pendanaan',
            'tgl_sk' => 'Tanggal SK',
            'no_kontrak' => 'Nomor kontrak',
            'tgl_kontrak' => 'Tanggal kontrak',
            'hari_kontrak' => 'Hari kontrak, contoh Senin',
            'tgl_mulai' => 'Tanggal mulai kegiatan',
            'tgl_selesai' => 'Tanggal selesai kegiatan',
            'pengesah_nama' => 'Nama kaprodi/dekan yang mengesahkan',
            'pengesah_jabatan' => 'Jabatan pengesah',
            'tgl_pengesahan' => 'Tanggal disahkan',
            'tabel_anggota' => 'Tabel ketua dan anggota tim',
            'tabel_mitra' => 'Tabel mitra',
            'tabel_luaran' => 'Tabel luaran dan capaiannya',
            'tabel_rab' => 'Tabel ringkasan anggaran per kategori',
        ];

        $penilaian = [
            'reviewer_nama' => 'Nama reviewer',
            'reviewer_nidn' => 'NIDN reviewer',
            'tahap_penilaian' => 'Tahap: seleksi, presentasi, monev, atau akhir',
            'tgl_dinilai' => 'Tanggal penilaian dikirim',
            'nilai_total' => 'Nilai total',
            'rekomendasi' => 'Rekomendasi reviewer',
            'hasil_monev' => 'Hasil monev',
            'komentar' => 'Komentar untuk pengusul',
            'rekomendasi_dana' => 'Rekomendasi dana (Rp)',
            'tabel_nilai' => 'Tabel kriteria, bobot, skor, dan nilai',
        ];

        $periode = [
            'periode' => 'Nama periode hibah',
            'skema' => 'Nama skema',
            'jenis_kegiatan' => 'Penelitian atau Pengabdian kepada Masyarakat',
            'tahun_anggaran' => 'Tahun anggaran',
            'no_sk' => 'Nomor SK',
            'tgl_sk' => 'Tanggal SK',
            'jumlah_penerima' => 'Jumlah proposal didanai',
            'total_dana' => 'Total dana disetujui (Rp)',
            'total_dana_terbilang' => 'Total dana dalam kata',
            'tabel_penerima' => 'Tabel lampiran: judul, ketua, prodi, dana',
        ];

        return ['Umum' => $umum] + match (self::JENIS[$kode]['subjek']) {
            'proposal' => ['Proposal' => $proposal],
            'penilaian' => ['Penilaian' => $penilaian, 'Proposal' => $proposal],
            'periode' => ['SK' => $periode],
        };
    }

    /**
     * Whether a document can be printed for the record yet.
     */
    public function tersedia(string $kode, Model $subjek): bool
    {
        return match ($kode) {
            'lembar_pengesahan' => $subjek instanceof Proposal && $subjek->status !== StatusProposal::Draft,
            'kontrak' => $subjek instanceof Proposal && filled($subjek->no_kontrak),
            'bast' => $subjek instanceof Proposal && $subjek->status === StatusProposal::Selesai,
            'penilaian_reviewer' => $subjek instanceof Penilaian && $subjek->terkirim() && $subjek->tahap !== Penilaian::MONEV,
            'berita_acara_monev' => $subjek instanceof Penilaian && $subjek->terkirim() && $subjek->tahap === Penilaian::MONEV,
            'sk_penetapan' => $subjek instanceof PeriodeHibah && $this->penerimaSk($subjek)->isNotEmpty(),
            default => false,
        };
    }

    /**
     * Who may print a document for the record.
     */
    public function boleh(User $user, Model $subjek): bool
    {
        $lppm = $user->hasRole(Role::ADMIN_LPPM, Role::OPERATOR);

        return match (true) {
            $subjek instanceof Proposal => $user->can('view', $subjek),
            $subjek instanceof Penilaian => $lppm || $subjek->reviewer_id === $user->id,
            $subjek instanceof PeriodeHibah => $lppm,
            default => false,
        };
    }

    /**
     * The record a document is printed for, by its id.
     */
    public function cariSubjek(string $kode, int $id): Model
    {
        return match (self::JENIS[$kode]['subjek']) {
            'proposal' => Proposal::findOrFail($id),
            'penilaian' => Penilaian::findOrFail($id),
            'periode' => PeriodeHibah::findOrFail($id),
        };
    }

    /**
     * A record to preview a template with: the newest one the document is
     * available for, or none, in which case placeholders show their names.
     */
    public function contoh(string $kode): ?Model
    {
        $kandidat = match (self::JENIS[$kode]['subjek']) {
            'proposal' => Proposal::query()->where('status', '!=', StatusProposal::Draft)
                ->when($kode === 'kontrak', fn ($q) => $q->whereNotNull('no_kontrak'))
                ->when($kode === 'bast', fn ($q) => $q->where('status', StatusProposal::Selesai))
                ->latest('id')->limit(1)->get(),
            'penilaian' => Penilaian::query()->where('status', Penilaian::SELESAI)
                ->where('tahap', $kode === 'berita_acara_monev' ? '=' : '!=', Penilaian::MONEV)->latest('id')->limit(1)->get(),
            'periode' => PeriodeHibah::query()->whereHas('proposal', fn ($q) => $q->whereNotNull('no_sk'))->latest('id')->limit(1)->get(),
        };

        return $kandidat->first();
    }

    /**
     * The PDF of a document, from its saved template or the given unsaved one.
     */
    public function pdf(string $kode, ?Model $subjek, ?TemplatCetak $templat = null, bool $unduh = false): Response
    {
        $templat ??= TemplatCetak::untuk($kode);
        $pdf = Pdf::loadHTML($this->html($kode, $subjek, $templat))
            ->setPaper($templat->ukuran_kertas === 'f4' ? [0, 0, 609.45, 935.43] : $templat->ukuran_kertas, $templat->orientasi)
            ->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'isJavascriptEnabled' => false, 'defaultFont' => 'DejaVu Serif']);

        $nama = str_replace('_', '-', $kode).($subjek ? '-'.$subjek->getKey() : '-contoh').'.pdf';

        return $unduh ? $pdf->download($nama) : $pdf->stream($nama);
    }

    /**
     * The whole HTML page the PDF is drawn from.
     */
    public function html(string $kode, ?Model $subjek, TemplatCetak $templat): string
    {
        $isi = $this->isi($kode, $subjek, $templat->isi);

        return view('cetak.dokumen', ['judul' => self::JENIS[$kode]['nama'], 'isi' => new HtmlString($isi)])->render();
    }

    /**
     * The template's body with every placeholder filled in.
     */
    public function isi(string $kode, ?Model $subjek, string $templat): string
    {
        $nilai = $subjek ? $this->nilai($kode, $subjek) : null;
        $diketahui = collect($this->variabel($kode))->collapse();
        $html = $this->pembersih->bersihkan($templat);

        $isi = function (string $nama) use ($nilai, $diketahui): ?string {
            if (! $diketahui->has($nama)) {
                return null;
            }
            if ($nilai === null) {
                return in_array($nama, ['kop_surat', 'pindah_halaman'], true)
                    ? $this->blokUmum($nama)
                    : '<span class="contoh">['.e($diketahui[$nama]).']</span>';
            }
            $v = $nilai[$nama] ?? '';

            return $v instanceof HtmlString ? $v->toHtml() : e((string) $v);
        };

        // A block placeholder alone in its paragraph replaces the paragraph, so a table is not nested in a <p>.
        $html = preg_replace_callback('#<p[^>]*>\s*\{\{\s*([a-z0-9_]+)\s*\}\}\s*</p>#', function ($m) use ($isi) {
            return in_array($m[1], self::BLOK, true) && ($blok = $isi($m[1])) !== null ? $blok : $m[0];
        }, $html);

        // {{nama|besar}} writes the value in capitals, as titles and headings often are.
        return preg_replace_callback('#\{\{\s*([a-z0-9_]+)\s*(\|\s*besar\s*)?\}\}#', function ($m) use ($isi) {
            $v = $isi($m[1]);
            if ($v === null) {
                return $m[0];
            }

            if (empty($m[2]) || in_array($m[1], self::BLOK, true)) {
                return $v;
            }

            return e(mb_strtoupper(html_entity_decode($v, ENT_QUOTES)));
        }, $html);
    }

    /**
     * Placeholder values for one record: escaped later unless an HtmlString.
     *
     * @return array<string, string|HtmlString>
     */
    public function nilai(string $kode, Model $subjek): array
    {
        $nilai = $this->nilaiUmum();

        if ($subjek instanceof Penilaian) {
            $nilai = $this->nilaiPenilaian($subjek) + $this->nilaiProposal($subjek->proposal) + $nilai;
        } elseif ($subjek instanceof Proposal) {
            $nilai = $this->nilaiProposal($subjek) + $nilai;
        } elseif ($subjek instanceof PeriodeHibah) {
            $nilai = $this->nilaiPeriode($subjek) + $nilai;
        }

        return $nilai;
    }

    public function pengaturan(string $kunci): ?string
    {
        return Pengaturan::nilai($kunci, self::BAWAAN_PENGATURAN[$kunci] ?? null);
    }

    /**
     * @return array<string, string|HtmlString>
     */
    private function nilaiUmum(): array
    {
        return [
            'kop_surat' => new HtmlString($this->blokUmum('kop_surat')),
            'pindah_halaman' => new HtmlString($this->blokUmum('pindah_halaman')),
            'nama_institusi' => $this->identitas->nama(),
            'nama_lppm' => (string) $this->pengaturan('cetak.nama_lppm'),
            'kota' => (string) $this->pengaturan('cetak.kota'),
            'tanggal_cetak' => self::tanggal(now()),
            'ketua_lppm_nama' => (string) $this->pengaturan('cetak.ketua_lppm_nama'),
            'ketua_lppm_nip' => (string) $this->pengaturan('cetak.ketua_lppm_nip'),
            'pimpinan_jabatan' => (string) $this->pengaturan('cetak.pimpinan_jabatan'),
            'pimpinan_nama' => (string) $this->pengaturan('cetak.pimpinan_nama'),
            'pimpinan_nip' => (string) $this->pengaturan('cetak.pimpinan_nip'),
        ];
    }

    private function blokUmum(string $nama): string
    {
        if ($nama === 'pindah_halaman') {
            return '<div class="pindah-halaman"></div>';
        }

        $logo = $this->logoDataUri();
        $baris = collect([
            '<div class="kop-institusi">'.e($this->identitas->nama()).'</div>',
            '<div class="kop-lembaga">'.e((string) $this->pengaturan('cetak.nama_lppm')).'</div>',
            filled($a = $this->pengaturan('cetak.alamat')) ? '<div class="kop-alamat">'.e($a).'</div>' : null,
            filled($k = $this->pengaturan('cetak.kontak')) ? '<div class="kop-alamat">'.e($k).'</div>' : null,
        ])->filter()->implode('');

        return '<table class="kop"><tr>'
            .($logo ? '<td class="kop-logo"><img src="'.$logo.'" alt=""></td>' : '')
            .'<td class="kop-teks">'.$baris.'</td></tr></table><hr class="kop-garis">';
    }

    /**
     * The logo as a data URI, so the PDF never fetches anything. PNG needs GD
     * in dompdf, so without it only a JPEG logo is used.
     */
    private function logoDataUri(): ?string
    {
        $path = $this->identitas->berkas('logo');
        if ($path === null || ! Storage::exists($path)) {
            return null;
        }
        $mime = Storage::mimeType($path);
        $didukung = $mime === 'image/jpeg' || (extension_loaded('gd') && in_array($mime, ['image/png', 'image/gif'], true));

        return $didukung ? 'data:'.$mime.';base64,'.base64_encode(Storage::get($path)) : null;
    }

    /**
     * @return array<string, string|HtmlString>
     */
    private function nilaiProposal(Proposal $p): array
    {
        $p->loadMissing(['periode.skema', 'ketua.prodi.fakultas', 'ketua.user', 'anggota.dosen.prodi', 'mitra', 'luaran', 'rab', 'pengesahan.pengesah.dosen']);
        $ketua = $p->ketua;
        $skema = $p->periode->skema;
        $pengesahan = $p->pengesahan->where('keputusan', 'disetujui')->sortByDesc('created_at')->first();
        $dana = $p->dana_disetujui;
        $persen = (int) $p->periode->termin_pertama_persen;
        $termin1 = $dana ? intdiv($dana * $persen, 100) : null;

        return [
            'judul' => $p->judul,
            'jenis_kegiatan' => $skema->jenis_kegiatan->label(),
            'skema' => $skema->nama,
            'periode' => $p->periode->nama,
            'tahun_anggaran' => (string) $p->periode->tahun_anggaran,
            'lama_kegiatan' => $p->lama_tahun.' tahun',
            'tahun_ke' => (string) $p->tahun_ke,
            'ketua_nama' => $ketua->namaLengkap(),
            'ketua_nidn' => (string) $ketua->nidn,
            'ketua_nip' => (string) $ketua->nip,
            'ketua_jabatan_fungsional' => (string) $ketua->jabatan_fungsional?->label(),
            'ketua_prodi' => (string) $ketua->prodi?->nama,
            'ketua_fakultas' => (string) $ketua->prodi?->fakultas?->nama,
            'ketua_hp' => (string) $ketua->no_hp,
            'ketua_email' => (string) $ketua->user?->email,
            'jumlah_anggota_dosen' => (string) $p->anggota->where('tipe', TipeAnggota::Dosen)->count(),
            'jumlah_mahasiswa' => (string) $p->anggota->where('tipe', TipeAnggota::Mahasiswa)->count(),
            'mitra' => $p->mitra->pluck('nama_mitra')->filter()->implode(', '),
            'dana_diusulkan' => self::rupiah($p->dana_diusulkan),
            'dana_disetujui' => $dana ? self::rupiah($dana) : '',
            'dana_disetujui_terbilang' => $dana ? ucfirst(Terbilang::dari($dana)).' rupiah' : '',
            'termin_1' => $termin1 !== null ? self::rupiah($termin1) : '',
            'termin_2' => $termin1 !== null ? self::rupiah($dana - $termin1) : '',
            'termin_1_persen' => $persen.'%',
            'no_sk' => (string) $p->no_sk,
            'tgl_sk' => self::tanggal($p->tgl_sk),
            'no_kontrak' => (string) $p->no_kontrak,
            'tgl_kontrak' => self::tanggal($p->tgl_kontrak),
            'hari_kontrak' => (string) $p->tgl_kontrak?->translatedFormat('l'),
            'tgl_mulai' => self::tanggal($p->tgl_mulai),
            'tgl_selesai' => self::tanggal($p->tgl_selesai),
            'pengesah_nama' => (string) ($pengesahan?->pengesah?->dosen?->namaLengkap() ?? $pengesahan?->pengesah?->name),
            'pengesah_jabatan' => $this->jabatanPengesah($pengesahan?->pengesah),
            'tgl_pengesahan' => self::tanggal($pengesahan?->created_at ?? $p->disahkan_at),
            'tabel_anggota' => new HtmlString($this->tabelAnggota($p)),
            'tabel_mitra' => new HtmlString($this->tabel(['No', 'Nama mitra', 'Jenis', 'Alamat'],
                $p->mitra->values()->map(fn ($m, $i) => [$i + 1, $m->nama_mitra, $m->jenis_mitra, $m->alamat])->all(), 'Tidak ada mitra.')),
            'tabel_luaran' => new HtmlString($this->tabel(['No', 'Kategori', 'Jenis luaran', 'Target', 'Capaian'],
                $p->luaran->values()->map(fn ($l, $i) => [$i + 1, ucfirst($l->kategori), $l->namaJenis(), $l->target_keterangan, $l->namaCapaian()])->all(), 'Belum ada luaran.')),
            'tabel_rab' => new HtmlString($this->tabelRab($p)),
        ];
    }

    private function jabatanPengesah(?User $user): string
    {
        $peran = $user?->roles->firstWhere('kode', Role::PIMPINAN_UNIT);

        return match (true) {
            $peran?->pivot->prodi_id !== null => 'Ketua Program Studi',
            $peran?->pivot->fakultas_id !== null => 'Dekan',
            default => $peran ? 'Pimpinan Unit' : '',
        };
    }

    /**
     * @return array<string, string|HtmlString>
     */
    private function nilaiPenilaian(Penilaian $n): array
    {
        $n->loadMissing(['reviewer.dosen', 'nilai.kriteria']);

        return [
            'reviewer_nama' => $n->reviewer->dosen?->namaLengkap() ?? $n->reviewer->name,
            'reviewer_nidn' => (string) $n->reviewer->dosen?->nidn,
            'tahap_penilaian' => ucfirst($n->tahap),
            'tgl_dinilai' => self::tanggal($n->dinilai_at),
            'nilai_total' => $n->nilai_total !== null ? number_format((float) $n->nilai_total, 2, ',', '.') : '',
            'rekomendasi' => (string) $n->namaRekomendasi(),
            'hasil_monev' => (string) (Penilaian::HASIL_MONEV[$n->rekomendasi] ?? ''),
            'komentar' => (string) $n->komentar_untuk_pengusul,
            'rekomendasi_dana' => $n->rekomendasi_dana ? self::rupiah($n->rekomendasi_dana) : '',
            'tabel_nilai' => new HtmlString($this->tabel(['No', 'Kriteria', 'Bobot', 'Skor', 'Nilai', 'Catatan'],
                $n->nilai->sortBy(fn ($v) => $v->kriteria?->urutan)->values()->map(fn ($v, $i) => [
                    $i + 1, $v->kriteria?->nama, $v->kriteria?->bobot, $v->skor.($v->kriteria ? ' / '.$v->kriteria->skala_maks : ''),
                    $v->kriteria ? number_format($v->skor / $v->kriteria->skala_maks * $v->kriteria->bobot, 2, ',', '.') : '', $v->catatan,
                ])->push(['', 'Nilai total', '', '', $n->nilai_total !== null ? number_format((float) $n->nilai_total, 2, ',', '.') : '', ''])->all(), 'Belum ada nilai.')),
        ];
    }

    /**
     * @return array<string, string|HtmlString>
     */
    private function nilaiPeriode(PeriodeHibah $periode): array
    {
        $periode->loadMissing('skema');
        $penerima = $this->penerimaSk($periode);
        $total = (int) $penerima->sum('dana_disetujui');
        $pertama = $penerima->first();

        return [
            'periode' => $periode->nama,
            'skema' => $periode->skema->nama,
            'jenis_kegiatan' => $periode->skema->jenis_kegiatan->label(),
            'tahun_anggaran' => (string) $periode->tahun_anggaran,
            'no_sk' => (string) $pertama?->no_sk,
            'tgl_sk' => self::tanggal($pertama?->tgl_sk),
            'jumlah_penerima' => (string) $penerima->count(),
            'total_dana' => self::rupiah($total),
            'total_dana_terbilang' => ucfirst(Terbilang::dari($total)).' rupiah',
            'tabel_penerima' => new HtmlString($this->tabel(['No', 'Judul', 'Ketua', 'Program studi', 'Dana disetujui'],
                $penerima->values()->map(fn ($p, $i) => [$i + 1, $p->judul, $p->ketua->namaLengkap(), $p->ketua->prodi?->nama, self::rupiah($p->dana_disetujui)])
                    ->push(['', 'Jumlah', '', '', self::rupiah($total)])->all(), 'Belum ada penerima.')),
        ];
    }

    /**
     * Funded proposals of a call that carry an SK number, in ranking order.
     *
     * @return Collection<int, Proposal>
     */
    public function penerimaSk(PeriodeHibah $periode): Collection
    {
        return $periode->proposal()->whereNotNull('no_sk')->whereNotNull('dana_disetujui')
            ->with('ketua.prodi')->orderBy('peringkat')->orderBy('judul')->get();
    }

    private function tabelAnggota(Proposal $p): string
    {
        $baris = [[1, $p->ketua->namaLengkap(), 'Ketua', $p->ketua->nidn, $p->ketua->prodi?->nama]];
        foreach ($p->anggota->values() as $i => $a) {
            $baris[] = [
                $i + 2,
                $a->dosen?->namaLengkap() ?? $a->nama,
                match ($a->tipe) {
                    TipeAnggota::Dosen => 'Anggota dosen',
                    TipeAnggota::Mahasiswa => 'Mahasiswa',
                    default => 'Anggota eksternal',
                },
                $a->dosen?->nidn ?? $a->nim,
                $a->dosen?->prodi?->nama ?? $a->institusi,
            ];
        }

        return $this->tabel(['No', 'Nama', 'Peran', 'NIDN/NIM', 'Prodi/instansi'], $baris, '');
    }

    private function tabelRab(Proposal $p): string
    {
        $perKategori = $p->rab->groupBy(fn ($r) => $r->kategori->label())->map->sum('total');
        $baris = $perKategori->keys()->values()->map(fn ($k, $i) => [$i + 1, $k, self::rupiah((int) $perKategori[$k])])->all();
        $baris[] = ['', 'Jumlah', self::rupiah((int) $perKategori->sum())];

        return $this->tabel(['No', 'Kategori biaya', 'Jumlah'], $baris, 'Belum ada anggaran.');
    }

    /**
     * @param  list<string>  $kepala
     * @param  list<list<mixed>>  $baris
     */
    private function tabel(array $kepala, array $baris, string $kosong): string
    {
        $html = '<table class="tabel-data"><thead><tr>'.collect($kepala)->map(fn ($k) => '<th>'.e($k).'</th>')->implode('').'</tr></thead><tbody>';
        if ($baris === []) {
            $html .= '<tr><td colspan="'.count($kepala).'">'.e($kosong).'</td></tr>';
        }
        foreach ($baris as $b) {
            $html .= '<tr>'.collect($b)->map(fn ($v) => '<td>'.e((string) $v).'</td>')->implode('').'</tr>';
        }

        return $html.'</tbody></table>';
    }

    public static function tanggal(?CarbonInterface $tanggal): string
    {
        return $tanggal ? $tanggal->locale('id')->translatedFormat('j F Y') : '';
    }

    public static function rupiah(int|float|null $angka): string
    {
        return 'Rp '.number_format((float) $angka, 0, ',', '.');
    }
}
