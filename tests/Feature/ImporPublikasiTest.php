<?php

use App\Models\Dosen;
use App\Models\Publikasi;
use App\Models\Role;
use App\Models\User;
use App\Notifications\Pemberitahuan;
use App\Services\ImporPublikasi;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

/**
 * A Crossref "message" for a journal article.
 *
 * @return array<string, mixed>
 */
function karyaCrossref(array $ubah = []): array
{
    return $ubah + [
        'DOI' => '10.1234/jti.2025.7',
        'type' => 'journal-article',
        'title' => ['Deteksi <i>hama</i> padi dengan citra drone'],
        'container-title' => ['Jurnal Teknologi Informasi'],
        'ISSN' => ['2301-1234'],
        'volume' => '12',
        'issue' => '2',
        'page' => '101-110',
        'published-print' => ['date-parts' => [[2025, 6, 15]]],
        'abstract' => '<jats:title>Abstract</jats:title><jats:p>Kami mendeteksi hama.</jats:p>',
        'author' => [
            ['given' => 'Rina', 'family' => 'Hartati', 'sequence' => 'first', 'affiliation' => [['name' => 'Universitas Lain']]],
            ['given' => 'A.', 'family' => 'Lestari', 'sequence' => 'additional'],
            ['given' => 'Budi', 'family' => 'Santoso', 'ORCID' => 'https://orcid.org/0000-0002-0000-0001', 'sequence' => 'additional'],
        ],
    ];
}

beforeEach(function () {
    config(['services.crossref.url' => 'https://crossref.test', 'services.orcid.url' => 'https://orcid.test']);
    $this->ani = Dosen::factory()->create(['nama' => 'Ani Lestari', 'orcid' => '0000-0001-1111-2222']);
    $this->budi = Dosen::factory()->create(['nama' => 'Budi S.', 'orcid' => '0000-0002-0000-0001']);
});

test('DOIs are recognised however they are written', function () {
    expect(ImporPublikasi::normalkanDoi('https://doi.org/10.1234/ABC.1'))->toBe('10.1234/abc.1')
        ->and(ImporPublikasi::normalkanDoi('doi: 10.1234/abc.1'))->toBe('10.1234/abc.1')
        ->and(ImporPublikasi::normalkanDoi('bukan doi'))->toBeNull();
});

test('a DOI fills the publication form from Crossref, matching lecturers by ORCID and last name', function () {
    Http::fake(['crossref.test/works/*' => Http::response(['status' => 'ok', 'message' => karyaCrossref()])]);
    $this->actingAs($this->ani->user)->get(route('karya.publikasi.index'))->assertSee(route('karya.publikasi.orcid'), false);
    $this->actingAs($this->ani->user)->get(route('karya.publikasi.create'))->assertSee('Isi otomatis dari DOI');
    $this->actingAs($this->ani->user)->get(route('karya.hki.create'))->assertDontSee('Isi otomatis dari DOI');

    $this->actingAs($this->ani->user)->get(route('karya.publikasi.create', ['doi' => 'https://doi.org/10.1234/JTI.2025.7']))
        ->assertOk()
        ->assertSee('value="Deteksi hama padi dengan citra drone"', false)
        ->assertSee('value="Jurnal Teknologi Informasi"', false)
        ->assertSee('value="101-110"', false)
        ->assertSee('value="10.1234/jti.2025.7"', false)
        ->assertSee('value="Rina Hartati"', false)
        ->assertSee('Periksa jenis');

    Http::assertSent(fn ($r) => $r->url() === 'https://crossref.test/works/10.1234%2Fjti.2025.7' && str_contains($r->header('User-Agent')[0], 'mailto:'));

    $hasil = app(ImporPublikasi::class)->dariDoi('10.1234/jti.2025.7', $this->ani);
    expect($hasil['isian'])->toMatchArray(['jenis' => 'jurnal_nasional', 'tahun' => 2025, 'tgl_terbit' => '2025-06-15', 'nomor' => '2', 'abstrak' => 'Kami mendeteksi hama.'])
        ->and(array_column($hasil['kontributor'], 'dosen_id'))->toBe([null, $this->ani->id, $this->budi->id])
        ->and(array_column($hasil['kontributor'], 'is_korespondensi'))->toBe([true, false, false])
        ->and($hasil['kontributor'][0]['afiliasi'])->toBe('Universitas Lain');
});

test('an unknown, malformed or already recorded DOI is explained', function () {
    Http::fake(['crossref.test/works/*' => Http::response(['message' => 'Resource not found.'], 404)]);
    $user = $this->ani->user;

    $this->actingAs($user)->get(route('karya.publikasi.create', ['doi' => '10.9999/tidak.ada']))
        ->assertRedirect(route('karya.publikasi.create'))->assertSessionHasErrors(['doi' => 'DOI 10.9999/tidak.ada tidak ditemukan di Crossref.']);
    $this->actingAs($user)->get(route('karya.publikasi.create', ['doi' => 'abc']))->assertSessionHasErrors('doi');

    Publikasi::factory()->olehDosen($this->budi)->create(['judul' => 'Sudah ada', 'doi' => 'https://doi.org/10.1234/JTI.2025.7']);
    $this->actingAs($user)->get(route('karya.publikasi.create', ['doi' => '10.1234/jti.2025.7']))
        ->assertSessionHasErrors(['doi' => 'DOI ini sudah tercatat sebagai "Sudah ada". Bila Anda salah satu penulisnya, minta penginputnya mencantumkan nama Anda.']);
    Http::assertSentCount(1);
});

test('a lecturer imports chosen works from their ORCID record', function () {
    Notification::fake();
    $operator = User::factory()->create();
    $operator->assignRole(Role::OPERATOR);
    Publikasi::factory()->olehDosen($this->ani)->create(['judul' => 'Karya Lama Yang Sudah Dicatat']);

    $grup = fn (int $kode, string $judul, string $tipe, ?string $doi = null, ?int $tahun = 2024) => [
        'external-ids' => ['external-id' => $doi ? [['external-id-type' => 'doi', 'external-id-value' => $doi]] : []],
        'work-summary' => [[
            'put-code' => $kode, 'type' => $tipe, 'title' => ['title' => ['value' => $judul]],
            'journal-title' => ['value' => 'Prosiding Semnas'], 'publication-date' => $tahun ? ['year' => ['value' => (string) $tahun]] : null,
        ]],
    ];
    Http::fake([
        'orcid.test/v3.0/0000-0001-1111-2222/works' => Http::response(['group' => [
            $grup(1, 'Deteksi hama padi', 'journal-article', '10.1234/jti.2025.7', 2025),
            $grup(2, 'Sistem antrean klinik', 'conference-paper'),
            $grup(3, 'Karya lama yang sudah dicatat', 'journal-article'),
            $grup(4, 'Data curah hujan', 'data-set'),
        ]]),
        'crossref.test/works/*' => Http::response(['message' => karyaCrossref()]),
    ]);

    $this->actingAs($this->ani->user)->get(route('karya.publikasi.orcid'))->assertOk()
        ->assertSee('Sistem antrean klinik')->assertSee('Sudah tercatat')->assertSee('Jenis tidak didukung')
        ->assertSee('value="2"', false);

    $this->actingAs($this->ani->user)->post(route('karya.publikasi.orcid.impor'), ['kode' => ['1', '2', '3', '4']])
        ->assertRedirect(route('karya.publikasi.index'))->assertSessionHas('status');

    $baru = Publikasi::where('judul', '!=', 'Karya Lama Yang Sudah Dicatat')->orderBy('id')->get();
    expect($baru->pluck('judul')->all())->toBe(['Deteksi hama padi dengan citra drone', 'Sistem antrean klinik'])
        ->and($baru[0]->penulis->pluck('dosen_id')->all())->toBe([null, $this->ani->id, $this->budi->id])
        ->and($baru[1])->jenis->toBe('prosiding_nasional')->tahun->toBe(2024)->nama_wadah->toBe('Prosiding Semnas')
        ->and($baru[1]->penulis->pluck('dosen_id')->all())->toBe([$this->ani->id])
        ->and($baru->pluck('status_verifikasi')->unique()->all())->toBe([Publikasi::MENUNGGU]);
    Notification::assertSentToTimes($operator, Pemberitahuan::class, 1);

    $this->actingAs($this->ani->user)->post(route('karya.publikasi.orcid.impor'), ['kode' => ['1']])->assertSessionHasErrors('kode');
    expect(Publikasi::count())->toBe(3);
});

test('without an ORCID the lecturer is sent to their profile, and ORCID being down is explained', function () {
    $tanpa = Dosen::factory()->create(['orcid' => null]);
    $this->actingAs($tanpa->user)->get(route('karya.publikasi.orcid'))->assertOk()->assertSee(route('profil-dosen.edit'), false);
    $this->actingAs($tanpa->user)->post(route('karya.publikasi.orcid.impor'), ['kode' => ['1']])->assertForbidden();

    Http::fake(['orcid.test/*' => Http::response('', 503)]);
    $this->actingAs($this->ani->user)->get(route('karya.publikasi.orcid'))->assertOk()->assertSee('ORCID sedang tidak bisa dibaca');
});
