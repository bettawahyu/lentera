<?php

use App\Models\Dosen;
use App\Models\Role;
use App\Models\User;
use App\Services\Sinta;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;

function dosenSinta(array $isi = []): User
{
    $user = User::factory()->create();
    $user->assignRole(Role::DOSEN);
    Dosen::factory()->create($isi + ['user_id' => $user->id, 'sinta_id' => '6012345']);

    return $user;
}

function halamanSinta(): string
{
    return file_get_contents(base_path('tests/Fixtures/sinta-profil.html'));
}

function aktifkanApiSinta(): void
{
    config(['services.sinta.api' => [
        'url' => 'http://apisinta.contoh.test',
        'env' => 'prod',
        'uniq' => 'kampus123',
        'username' => 'lppm',
        'password' => 'rahasia',
    ]]);
}

/** An author profile answer; the manual shows no fields, so these names are a guess the mapper must cope with. */
function jawabanProfilSinta(): array
{
    return ['data' => [
        'sinta_id' => 6012345,
        'name' => 'Ani Lestari',
        'sinta_score_v3_overall' => 1234.5,
        'sinta_score_v3_3yr' => 456,
        'affil_score_v3' => 789,
        'scopus' => ['h_index' => 5, 'citation' => 87, 'cited_document' => 9],
        'gscholar' => ['h_index' => 17, 'citation' => 1502],
        'wos' => ['h_index' => 2],
    ]];
}

test('author figures are found in the API answer whatever their nesting', function () {
    expect(Sinta::petakan(jawabanProfilSinta()))->toBe([
        'skor_sinta' => 1234.5,
        'h_index_scopus' => 5,
        'h_index_scholar' => 17,
        'sitasi_scopus' => 87,
        'sitasi_scholar' => 1502,
    ])->and(Sinta::petakan(['gs_h_index' => '8', 'gs_citation' => '40', 'scopus_h_index' => '3', 'scopus_citation' => '12', 'sinta_score_overall' => '50']))->toBe([
        'skor_sinta' => 50.0,
        'h_index_scopus' => 3,
        'h_index_scholar' => 8,
        'sitasi_scopus' => 12,
        'sitasi_scholar' => 40,
    ]);
});

test('the SINTA profile page gives the score, h-index and citations of Scopus and Scholar', function () {
    expect(app(Sinta::class)->bacaProfil(halamanSinta()))->toBe([
        'skor_sinta' => 1234.5,
        'h_index_scopus' => 5,
        'h_index_scholar' => 17,
        'sitasi_scopus' => 87,
        'sitasi_scholar' => 1502,
    ]);
});

test('a page without the profile figures is refused rather than read as zeros', function () {
    app(Sinta::class)->bacaProfil('<html><body><p>Maintenance</p></body></html>');
})->throws(RuntimeException::class);

test('without the API account a lecturer reads their profile page as a named bot, once a month', function () {
    config(['app.name' => 'Sisfotabmas', 'app.url' => 'https://lppm.kampus.test']);
    Http::fake(['https://sinta.kemdiktisaintek.go.id/authors/profile/6012345' => Http::response(halamanSinta())]);
    $user = dosenSinta();

    $this->actingAs($user)->get(route('profil-dosen.edit'))->assertOk()->assertSee('Perbarui dari SINTA');
    $this->actingAs($user)->post(route('profil-dosen.sinkron-sinta'))
        ->assertRedirect(route('profil-dosen.edit'))->assertSessionHas('status');

    $dosen = $user->dosen->fresh();
    expect((float) $dosen->skor_sinta)->toBe(1234.5)
        ->and($dosen->h_index_scholar)->toBe(17)
        ->and($dosen->sitasi_scholar)->toBe(1502)
        ->and($dosen->sumber_metrik)->toBe('crawling')
        ->and($dosen->metrik_diperbarui_at)->not->toBeNull()
        ->and($dosen->keteranganMetrik())->toStartWith('halaman profil SINTA, ');

    Http::assertSent(function (ClientRequest $r) {
        $ua = $r->header('User-Agent')[0];

        return $r->method() === 'GET' && $ua === 'SisfotabmasBot/1.0 (+https://lppm.kampus.test; sinkron metrik dosen, maksimal 1x per bulan per dosen)'
            && ! str_contains($ua, 'Mozilla');
    });

    $this->actingAs($user)->get(route('profil-dosen.edit'))->assertDontSee('Perbarui dari SINTA')
        ->assertSee('Ambil dari SINTA tersedia lagi mulai')->assertSee('Sumber data: halaman profil SINTA');
    $this->actingAs($user)->post(route('profil-dosen.sinkron-sinta'))->assertSessionHas('peringatan');
    Http::assertSentCount(1);

    $this->travel(27)->days();
    $this->actingAs($user)->post(route('profil-dosen.sinkron-sinta'))->assertSessionHas('peringatan');
    $this->travel(5)->days();
    $this->actingAs($user)->get(route('profil-dosen.edit'))->assertSee('Perbarui dari SINTA');
});

test('a refused page is reported once, not retried, and still counts for the month', function (int $kode) {
    Http::fake(['*' => Http::response('Forbidden', $kode)]);
    $user = dosenSinta(['skor_sinta' => 100, 'h_index_scholar' => 4, 'sumber_metrik' => 'manual']);

    $this->actingAs($user)->post(route('profil-dosen.sinkron-sinta'))
        ->assertSessionHas('gagal', fn ($pesan) => str_contains($pesan, "kode {$kode}") && str_contains($pesan, 'secara manual'));
    Http::assertSentCount(1);

    $dosen = $user->dosen->fresh();
    expect((float) $dosen->skor_sinta)->toBe(100.0)
        ->and($dosen->h_index_scholar)->toBe(4)
        ->and($dosen->sumber_metrik)->toBe('manual')
        ->and($dosen->sinkronSintaBerikutnya())->not->toBeNull();

    $this->actingAs($user)->post(route('profil-dosen.sinkron-sinta'))->assertSessionHas('peringatan');
    Http::assertSentCount(1);
})->with([403, 429, 503]);

test('a lecturer types in and corrects their own figures', function () {
    $user = dosenSinta(['skor_sinta' => 100, 'h_index_scholar' => 4, 'sumber_metrik' => 'crawling', 'sinkron_terakhir_at' => now()]);

    $this->actingAs($user)->put(route('profil-dosen.metrik-sinta'), [
        'skor_sinta' => '250.75', 'h_index_scopus' => '3', 'h_index_scholar' => '6', 'sitasi_scopus' => '', 'sitasi_scholar' => '120',
    ])->assertRedirect(route('profil-dosen.edit'))->assertSessionHas('status');

    $dosen = $user->dosen->fresh();
    expect((float) $dosen->skor_sinta)->toBe(250.75)
        ->and($dosen->h_index_scholar)->toBe(6)
        ->and($dosen->sitasi_scopus)->toBeNull()
        ->and($dosen->sitasi_scholar)->toBe(120)
        ->and($dosen->sumber_metrik)->toBe('manual')
        ->and($dosen->keteranganMetrik())->toStartWith('isian dosen, ')
        // Typing figures in does not open another sync this month.
        ->and($dosen->sinkronSintaBerikutnya())->not->toBeNull();

    $this->actingAs($user)->put(route('profil-dosen.metrik-sinta'), ['h_index_scholar' => '-1', 'skor_sinta' => 'abc'])
        ->assertSessionHasErrorsIn('metrik', ['h_index_scholar', 'skor_sinta']);
});

test('manual figures stay when the SINTA ID is filled in or changed', function () {
    $user = dosenSinta(['sinta_id' => null, 'h_index_scholar' => 9, 'sumber_metrik' => 'manual']);

    $this->actingAs($user)->put(route('profil-dosen.update'), ['nama' => 'Ani', 'sinta_id' => '6011111'])->assertSessionHasNoErrors();
    $this->actingAs($user)->put(route('profil-dosen.update'), ['nama' => 'Ani', 'sinta_id' => '6022222'])->assertSessionHasNoErrors();

    expect($user->dosen->fresh()->h_index_scholar)->toBe(9);
});

test('LPPM sees the figures with their source but cannot change them', function () {
    $lppm = User::factory()->create();
    $lppm->assignRole(Role::ADMIN_LPPM);
    dosenSinta(['skor_sinta' => 321, 'sumber_metrik' => 'manual', 'metrik_diperbarui_at' => '2026-12-01 10:00:00']);

    $this->actingAs($lppm)->get(route('data-dosen.index'))->assertOk()->assertSee('isian dosen, 01 Desember 2026');
    $this->actingAs($lppm)->put(route('profil-dosen.metrik-sinta'), ['skor_sinta' => 1])->assertForbidden();
});

test('with the API account a lecturer syncs through the SINTA API and waits a month for the next sync', function () {
    aktifkanApiSinta();
    Http::fake([
        '*/consumer/login' => Http::response(['status' => true, 'data' => ['token' => 'tok-1']]),
        '*/v3/prod/kampus123/author/profile/id/6012345' => Http::response(jawabanProfilSinta()),
    ]);
    $user = dosenSinta();

    $this->actingAs($user)->get(route('profil-dosen.edit'))->assertSee('Perbarui dari SINTA');
    $this->actingAs($user)->post(route('profil-dosen.sinkron-sinta'))
        ->assertRedirect(route('profil-dosen.edit'))->assertSessionHas('status');

    $dosen = $user->dosen->fresh();
    expect((float) $dosen->skor_sinta)->toBe(1234.5)
        ->and($dosen->h_index_scopus)->toBe(5)
        ->and($dosen->h_index_scholar)->toBe(17)
        ->and($dosen->sitasi_scopus)->toBe(87)
        ->and($dosen->sitasi_scholar)->toBe(1502)
        ->and($dosen->sumber_metrik)->toBe('api')
        ->and($dosen->sinkron_terakhir_at)->not->toBeNull();

    Http::assertNotSent(fn (ClientRequest $r) => str_contains($r->url(), '/authors/profile/'));
    Http::assertSent(fn (ClientRequest $r) => $r->url() === 'http://apisinta.contoh.test/consumer/login'
        && $r['username'] === 'lppm' && $r['password'] === 'rahasia');
    Http::assertSent(fn (ClientRequest $r) => str_ends_with($r->url(), '/author/profile/id/6012345')
        && $r->method() === 'POST' && $r->header('Authorization')[0] === 'Bearer tok-1');

    $this->actingAs($user)->get(route('profil-dosen.edit'))->assertDontSee('Perbarui dari SINTA')
        ->assertSee('Ambil dari SINTA tersedia lagi mulai')->assertSee('Sumber data: API SINTA');
    $this->actingAs($user)->post(route('profil-dosen.sinkron-sinta'))->assertSessionHas('peringatan');
    Http::assertSentCount(2);

    $this->travel(1)->months();
    $this->actingAs($user)->get(route('profil-dosen.edit'))->assertSee('Perbarui dari SINTA');
});

test('an expired token is renewed once', function () {
    aktifkanApiSinta();
    Http::fake([
        '*/consumer/login' => Http::sequence()->push(['token' => 'lama'])->push(['token' => 'baru']),
        '*/author/profile/*' => Http::sequence()->push([], 401)->push(jawabanProfilSinta()),
    ]);

    expect(app(Sinta::class)->ambilMetrik('6012345')['h_index_scholar'])->toBe(17);
    Http::assertSent(fn (ClientRequest $r) => str_contains($r->url(), '/author/profile/') && $r->header('Authorization')[0] === 'Bearer baru');
});

test('a refused or unreadable API answer keeps the figures already stored', function (int $kode, array $isi) {
    aktifkanApiSinta();
    Http::fake([
        '*/consumer/login' => Http::response(['token' => 'tok']),
        '*/author/profile/*' => Http::response($isi, $kode),
    ]);
    $user = dosenSinta(['skor_sinta' => 100, 'h_index_scholar' => 4]);

    $this->actingAs($user)->post(route('profil-dosen.sinkron-sinta'))->assertSessionHas('gagal');

    $dosen = $user->dosen->fresh();
    expect((float) $dosen->skor_sinta)->toBe(100.0)
        ->and($dosen->h_index_scholar)->toBe(4);
})->with([
    'IP not registered' => [403, []],
    'quota used up' => [429, []],
    'no known figures' => [200, ['data' => ['name' => 'Ani']]],
]);

test('a failed login is reported, not stored as a token', function () {
    aktifkanApiSinta();
    Http::fake(['*/consumer/login' => Http::response(['message' => 'invalid'], 401)]);

    app(Sinta::class)->ambilMetrik('6012345');
})->throws(RuntimeException::class, 'Login ke API SINTA gagal');

test('a lecturer without a SINTA ID is asked to fill it in and SINTA is not called', function () {
    Http::fake();
    $user = dosenSinta(['sinta_id' => null]);

    $this->actingAs($user)->get(route('profil-dosen.edit'))->assertDontSee('Perbarui dari SINTA');
    $this->actingAs($user)->post(route('profil-dosen.sinkron-sinta'))->assertSessionHas('gagal');
    Http::assertNothingSent();
});

test('only lecturers sync; LPPM only sees the figures', function () {
    $lppm = User::factory()->create();
    $lppm->assignRole(Role::ADMIN_LPPM);

    $this->actingAs($lppm)->post(route('profil-dosen.sinkron-sinta'))->assertForbidden();
});

test('a pasted SINTA profile link is stored as its ID, and a new ID clears the old figures', function () {
    $user = dosenSinta(['skor_sinta' => 100, 'sinkron_terakhir_at' => now()]);

    $this->actingAs($user)->put(route('profil-dosen.update'), [
        'nama' => 'Ani', 'sinta_id' => 'https://sinta.kemdiktisaintek.go.id/authors/profile/6099999',
    ])->assertSessionHasNoErrors();

    $dosen = $user->dosen->fresh();
    expect($dosen->sinta_id)->toBe('6099999')
        ->and($dosen->skor_sinta)->toBeNull()
        ->and($dosen->sinkron_terakhir_at)->toBeNull();

    $this->actingAs($user)->put(route('profil-dosen.update'), ['nama' => 'Ani', 'sinta_id' => 'abc'])
        ->assertSessionHasErrors('sinta_id');
});

test('a page whose table labels are not recognised keeps the figures already stored', function () {
    Http::fake(['*' => Http::response('<table class="stat-table"><tbody><tr><td>Lainnya</td><td>1</td><td>2</td></tr></tbody></table>')]);
    $user = dosenSinta(['h_index_scholar' => 4]);

    $this->actingAs($user)->post(route('profil-dosen.sinkron-sinta'))->assertSessionHas('gagal');

    expect($user->dosen->fresh()->h_index_scholar)->toBe(4);
});

test('a sync waiting for its slot is refused without calling SINTA', function () {
    Http::fake();
    $user = dosenSinta();
    // Another request took the slot after this one loaded the lecturer.
    Dosen::whereKey($user->dosen->id)->update(['sinkron_terakhir_at' => now()]);

    $this->actingAs($user)->post(route('profil-dosen.sinkron-sinta'))->assertSessionHas('peringatan');
    Http::assertNothingSent();
});

/** The page text as a browser copies it with select all: tabs between cells, the score above its label. */
function teksSalinanSinta(string $id = '6012345'): string
{
    return "SINTA\r\nAuthors\r\nANI LESTARI\r\nPoliteknik Contoh\r\nS1 - Informatika\r\nSINTA ID : {$id}\r\n"
        ."1,234.5\r\nSINTA Score Overall\r\n456\r\nSINTA Score 3Yr\r\n789\r\nAffil Score\r\n"
        ."\tScopus\tGScholar\tWOS\r\nArticle\t12\t48\t3\r\nCitation\t87\t1,502\t20\r\nCited Document\t9\t40\t2\r\n"
        ."H-Index\t5\t17\t2\r\ni10-Index\t3\t25\t0\r\nG-Index\t1\t1\t0\r\n";
}

test('figures are read from the text of a profile page copied in the browser', function () {
    expect(Sinta::bacaTeks(teksSalinanSinta(), '6012345'))->toBe([
        'skor_sinta' => 1234.5,
        'h_index_scopus' => 5,
        'h_index_scholar' => 17,
        'sitasi_scopus' => 87,
        'sitasi_scholar' => 1502,
    ]);

    // Cells copied one per line, and columns in another order, are read too.
    expect(Sinta::bacaTeks("GScholar Scopus\nH-Index\n17\n5\nCitation\n-\n87\n"))->toMatchArray([
        'h_index_scopus' => 5,
        'h_index_scholar' => 17,
        'sitasi_scopus' => 87,
        'sitasi_scholar' => null,
    ]);
});

test('a lecturer pastes their SINTA page without the app calling SINTA', function () {
    Http::fake();
    $user = dosenSinta(['sinkron_terakhir_at' => now()]);

    $this->actingAs($user)->get(route('profil-dosen.edit'))->assertSee('Tempel dari halaman SINTA');
    $this->actingAs($user)->post(route('profil-dosen.metrik-sinta.tempel'), ['teks_sinta' => teksSalinanSinta()])
        ->assertRedirect(route('profil-dosen.edit'))->assertSessionHas('status');

    $dosen = $user->dosen->fresh();
    expect((float) $dosen->skor_sinta)->toBe(1234.5)
        ->and($dosen->sitasi_scholar)->toBe(1502)
        ->and($dosen->sumber_metrik)->toBe('tempel')
        ->and($dosen->keteranganMetrik())->toStartWith('salinan halaman SINTA dari dosen, ');
    Http::assertNothingSent();
});

test('pasted text of another profile or without figures is refused and nothing changes', function (string $teks) {
    $user = dosenSinta(['h_index_scholar' => 4]);

    $this->actingAs($user)->post(route('profil-dosen.metrik-sinta.tempel'), ['teks_sinta' => $teks])
        ->assertSessionHasErrorsIn('tempel', 'teks_sinta');

    expect($user->dosen->fresh()->h_index_scholar)->toBe(4);
})->with([
    'another author' => [teksSalinanSinta('6099999')],
    'no figures' => ['Halaman tidak ditemukan'],
    'empty' => [''],
]);
