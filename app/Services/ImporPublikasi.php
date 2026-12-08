<?php

namespace App\Services;

use App\Models\Dosen;
use App\Models\Publikasi;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Reads publications from Crossref (by DOI) and from a lecturer's public ORCID
 * record, and turns them into the fields of the publication form.
 *
 * Both are free public APIs that need no account. A lookup is one short HTTP
 * call made while the lecturer waits, so it works on shared hosting.
 */
class ImporPublikasi
{
    /** At most this many works are imported from ORCID at once, to keep the request short. */
    public const MAKS_SEKALI_IMPOR = 20;

    /**
     * Crossref and ORCID work types this app records, and the publication type
     * each becomes. Whether a journal or conference is national or international
     * cannot be told from the record: the lecturer checks it before verification.
     */
    public const PETA_JENIS = [
        'journal-article' => 'jurnal_nasional',
        'proceedings-article' => 'prosiding_nasional',
        'conference-paper' => 'prosiding_nasional',
        'book' => 'buku',
        'monograph' => 'buku',
        'edited-book' => 'buku',
        'book-chapter' => 'bab_buku',
        'book-section' => 'bab_buku',
        'book-part' => 'bab_buku',
    ];

    public function __construct(private AlurKarya $alur) {}

    /**
     * "https://doi.org/10.1/ABC", "doi:10.1/abc" and "10.1/abc" are the same DOI.
     */
    public static function normalkanDoi(?string $doi): ?string
    {
        $doi = trim((string) $doi);
        $doi = preg_replace('#^(https?://(dx\.)?doi\.org/|doi:\s*)#i', '', $doi);

        return preg_match('#^10\.\d{4,9}/\S+$#', $doi) ? mb_strtolower($doi) : null;
    }

    /**
     * The publication already recorded under this DOI, however it was written.
     */
    public static function sudahAda(string $doi): ?Publikasi
    {
        return Publikasi::query()->whereNotNull('doi')
            ->where(fn ($q) => $q->whereRaw('LOWER(doi) = ?', [$doi])
                ->orWhereRaw('LOWER(doi) LIKE ?', ['%doi.org/'.$doi]))
            ->first();
    }

    /**
     * The form fields for one DOI, with its authors as contributor rows.
     *
     * @return array{isian: array<string, mixed>, kontributor: list<array<string, mixed>>}
     *
     * @throws ValidationException when the DOI is malformed, unknown or Crossref cannot be reached
     */
    public function dariDoi(string $masukan, Dosen $pengimpor): array
    {
        $doi = self::normalkanDoi($masukan) ?? $this->gagal('doi', 'DOI ditulis seperti 10.1234/abcd atau https://doi.org/10.1234/abcd.');
        $karya = $this->crossref($doi) ?? $this->gagal('doi', "DOI {$doi} tidak ditemukan di Crossref.");

        return $this->isianCrossref($karya, $doi, $pengimpor);
    }

    /**
     * The works on a lecturer's public ORCID record, newest first, each marked
     * when it is already recorded here or its type is not one this app keeps.
     *
     * @return Collection<int, array{kode: string, judul: string, tahun: int|null, jenis: string|null, nama_jenis: string, wadah: string|null, doi: string|null, url: string|null, sudah_ada: bool}>
     */
    public function karyaOrcid(string $orcid): Collection
    {
        try {
            $respons = $this->http()->accept('application/json')->get(rtrim(config('services.orcid.url'), '/')."/v3.0/{$orcid}/works");
        } catch (ConnectionException) {
            $this->gagal('orcid', 'ORCID tidak bisa dihubungi. Coba lagi beberapa saat lagi.');
        }
        if ($respons->status() === 404) {
            $this->gagal('orcid', "ORCID {$orcid} tidak ditemukan.");
        }
        if (! $respons->successful()) {
            $this->gagal('orcid', 'ORCID sedang tidak bisa dibaca. Coba lagi beberapa saat lagi.');
        }

        $ada = Publikasi::query()->get(['judul', 'doi']);
        $judulAda = $ada->pluck('judul')->map(fn ($j) => AlurRiwayat::normalkan($j))->flip();
        $doiAda = $ada->pluck('doi')->map(fn ($d) => self::normalkanDoi($d))->filter()->flip();

        return collect($respons->json('group', []))->map(function (array $grup) use ($judulAda, $doiAda) {
            $ringkas = $grup['work-summary'][0] ?? [];
            $doi = collect($grup['external-ids']['external-id'] ?? $ringkas['external-ids']['external-id'] ?? [])
                ->first(fn ($id) => strtolower($id['external-id-type'] ?? '') === 'doi')['external-id-value'] ?? null;
            $doi = self::normalkanDoi($doi);
            $judul = trim((string) ($ringkas['title']['title']['value'] ?? ''));
            $jenis = self::PETA_JENIS[$ringkas['type'] ?? ''] ?? null;

            return [
                'kode' => (string) ($ringkas['put-code'] ?? ''),
                'judul' => $judul,
                'tahun' => isset($ringkas['publication-date']['year']['value']) ? (int) $ringkas['publication-date']['year']['value'] : null,
                'jenis' => $jenis,
                'nama_jenis' => $jenis ? Publikasi::JENIS[$jenis] : 'Jenis lain ('.str_replace('-', ' ', $ringkas['type'] ?? '-').')',
                'wadah' => $ringkas['journal-title']['value'] ?? null,
                'doi' => $doi,
                'url' => $ringkas['url']['value'] ?? null,
                'sudah_ada' => ($doi && $doiAda->has($doi)) || $judulAda->has(AlurRiwayat::normalkan($judul)),
            ];
        })->filter(fn ($k) => $k['kode'] !== '' && $k['judul'] !== '')
            ->sortByDesc(fn ($k) => $k['tahun'] ?? 0)->values();
    }

    /**
     * Records the chosen ORCID works as the lecturer's publications, each
     * waiting for verification; a work with a DOI takes its details and
     * authors from Crossref.
     *
     * @param  list<string>  $kode  the works' ORCID put-codes
     * @return array{tersimpan: int, dilewati: list<string>}
     */
    public function imporOrcid(User $oleh, array $kode): array
    {
        $dosen = $oleh->dosen;
        $kode = array_slice(array_values(array_unique($kode)), 0, self::MAKS_SEKALI_IMPOR);
        $karya = $this->karyaOrcid($dosen->orcid)->whereIn('kode', $kode);

        $tersimpan = 0;
        $dilewati = [];
        foreach ($karya as $k) {
            if ($k['sudah_ada'] || ! $k['jenis'] || ! $k['tahun']) {
                $dilewati[] = $k['judul'];

                continue;
            }

            $data = null;
            if ($k['doi']) {
                try {
                    $dariCrossref = $this->crossref($k['doi']);
                } catch (ValidationException) {
                    $dariCrossref = null;
                }
                $data = $dariCrossref ? $this->isianCrossref($dariCrossref, $k['doi'], $dosen) : null;
            }
            $data ??= [
                'isian' => [
                    'jenis' => $k['jenis'], 'judul' => Str::limit($k['judul'], 500, ''), 'nama_wadah' => Str::limit((string) $k['wadah'], 255, '') ?: null,
                    'tahun' => $k['tahun'], 'doi' => $k['doi'], 'url' => $this->urlSah($k['url']), 'status' => 'published',
                ],
                'kontributor' => [['dosen_id' => $dosen->id, 'nama' => null, 'afiliasi' => null, 'is_korespondensi' => false]],
            ];

            $data['isian']['judul'] ??= Str::limit($k['judul'], 500, '');
            $data['isian']['tahun'] ??= $k['tahun'];
            $this->alur->simpan(new Publikasi, $data['isian'], $data['kontributor'], $oleh, beritahu: false);
            $tersimpan++;
        }

        if ($tersimpan > 0) {
            $this->alur->beritahuMenunggu('publikasi', $oleh, "{$tersimpan} publikasi dari ORCID");
        }

        return ['tersimpan' => $tersimpan, 'dilewati' => $dilewati];
    }

    /**
     * @return array<string, mixed>|null the Crossref "message", or null when the DOI is unknown
     */
    private function crossref(string $doi): ?array
    {
        try {
            $respons = $this->http()->get(rtrim(config('services.crossref.url'), '/').'/works/'.rawurlencode($doi));
        } catch (ConnectionException) {
            $this->gagal('doi', 'Crossref tidak bisa dihubungi. Coba lagi beberapa saat lagi, atau isi formulir secara manual.');
        }
        if ($respons->status() === 404) {
            return null;
        }
        if (! $respons->successful()) {
            $this->gagal('doi', 'Crossref sedang tidak bisa dibaca. Coba lagi beberapa saat lagi, atau isi formulir secara manual.');
        }

        return $respons->json('message');
    }

    /**
     * @param  array<string, mixed>  $k  a Crossref work
     * @return array{isian: array<string, mixed>, kontributor: list<array<string, mixed>>}
     */
    private function isianCrossref(array $k, string $doi, Dosen $pengimpor): array
    {
        $tanggal = $k['published-print']['date-parts'][0] ?? $k['published-online']['date-parts'][0] ?? $k['issued']['date-parts'][0] ?? [];
        $teks = fn ($v, int $maks) => filled($v) ? (Str::limit(trim(html_entity_decode(strip_tags(is_array($v) ? (string) ($v[0] ?? '') : (string) $v))), $maks, '') ?: null) : null;
        $issn = $k['ISSN'][0] ?? $k['ISBN'][0] ?? null;

        $isian = [
            'jenis' => self::PETA_JENIS[$k['type'] ?? ''] ?? 'jurnal_nasional',
            'judul' => $teks($k['title'] ?? null, 500),
            'abstrak' => $teks(preg_replace('#<jats:title>.*?</jats:title>#s', '', (string) ($k['abstract'] ?? '')), 5000),
            'nama_wadah' => $teks($k['container-title'] ?? null, 255) ?? $teks($k['publisher'] ?? null, 255),
            'issn_isbn' => $teks($issn, 30),
            'volume' => $teks($k['volume'] ?? null, 20),
            'nomor' => $teks($k['issue'] ?? null, 20),
            'halaman' => $teks($k['page'] ?? null, 30),
            'tahun' => isset($tanggal[0]) ? (int) $tanggal[0] : null,
            'tgl_terbit' => count($tanggal) === 3 ? sprintf('%04d-%02d-%02d', ...$tanggal) : null,
            'doi' => $doi,
            'url' => 'https://doi.org/'.$doi,
            'status' => 'published',
        ];

        $penulis = collect($k['author'] ?? [])->map(fn ($a) => [
            'nama' => trim(($a['given'] ?? '').' '.($a['family'] ?? $a['name'] ?? '')),
            'orcid' => filled($a['ORCID'] ?? null) ? strtoupper(preg_replace('#^https?://(www\.)?orcid\.org/#i', '', $a['ORCID'])) : null,
            'afiliasi' => $a['affiliation'][0]['name'] ?? null,
            'korespondensi' => ($a['sequence'] ?? '') === 'first',
        ])->filter(fn ($a) => $a['nama'] !== '')->values()->all();

        return ['isian' => $isian, 'kontributor' => $this->cocokkanPenulis($penulis, $pengimpor)];
    }

    /**
     * Authors become contributor rows: a lecturer here is recognised by ORCID or
     * by the same name; the importing lecturer is always among them.
     *
     * @param  list<array{nama: string, orcid: string|null, afiliasi: string|null, korespondensi: bool}>  $penulis
     * @return list<array{dosen_id: int|null, nama: string|null, afiliasi: string|null, is_korespondensi: bool}>
     */
    private function cocokkanPenulis(array $penulis, Dosen $pengimpor): array
    {
        $penulis = array_slice($penulis, 0, 30);
        $orcid = array_filter(array_column($penulis, 'orcid'));
        $nama = array_map(fn ($p) => AlurRiwayat::normalkan($p['nama']), $penulis);
        $dosen = Dosen::query()->whereIn('orcid', $orcid ?: [''])->get()
            ->merge(Dosen::query()->get(['id', 'nama', 'orcid'])->filter(fn (Dosen $d) => in_array(AlurRiwayat::normalkan($d->nama), $nama, true)));

        $baris = [];
        foreach ($penulis as $i => $p) {
            $cocok = $dosen->first(fn (Dosen $d) => ($p['orcid'] && $d->orcid === $p['orcid']) || AlurRiwayat::normalkan($d->nama) === $nama[$i]);
            $baris[] = [
                'dosen_id' => $cocok?->id,
                'nama' => $cocok ? null : Str::limit($p['nama'], 255, ''),
                'afiliasi' => $cocok ? null : (Str::limit((string) $p['afiliasi'], 255, '') ?: null),
                'is_korespondensi' => $p['korespondensi'],
            ];
        }

        if (! in_array($pengimpor->id, array_column($baris, 'dosen_id'), true)) {
            // A name written differently ("A. Lestari" for "Ani Lestari"): take the author sharing the lecturer's last name.
            $akhir = Str::afterLast(AlurRiwayat::normalkan($pengimpor->nama), ' ');
            $i = collect($penulis)->search(fn ($p, $i) => $baris[$i]['dosen_id'] === null && $akhir !== ''
                && Str::afterLast(AlurRiwayat::normalkan($p['nama']), ' ') === $akhir);
            if ($i !== false) {
                $baris[$i] = ['dosen_id' => $pengimpor->id, 'nama' => null, 'afiliasi' => null, 'is_korespondensi' => $baris[$i]['is_korespondensi']];
            } else {
                $baris[] = ['dosen_id' => $pengimpor->id, 'nama' => null, 'afiliasi' => null, 'is_korespondensi' => $baris === []];
            }
        }

        // One corresponding author at most: the first one flagged.
        $pertama = array_search(true, array_column($baris, 'is_korespondensi'), true);
        foreach ($baris as $i => &$b) {
            $b['is_korespondensi'] = $i === $pertama;
        }

        return $baris;
    }

    private function urlSah(?string $url): ?string
    {
        return $url && filter_var($url, FILTER_VALIDATE_URL) && strlen($url) <= 255 ? $url : null;
    }

    private function http(): PendingRequest
    {
        $kontak = config('mail.from.address');

        // Crossref asks clients to name themselves, with a contact address, to be served from its polite pool.
        return Http::timeout(10)->connectTimeout(5)
            ->withUserAgent(config('app.name').'/1.0 ('.config('app.url').($kontak ? "; mailto:{$kontak}" : '').')');
    }

    private function gagal(string $kunci, string $pesan): never
    {
        throw ValidationException::withMessages([$kunci => $pesan]);
    }
}
