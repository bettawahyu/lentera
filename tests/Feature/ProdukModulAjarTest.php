<?php

use App\Models\Dosen;
use App\Models\Fakultas;
use App\Models\Luaran;
use App\Models\ModulAjar;
use App\Models\Produk;
use App\Models\Role;
use App\Services\AlurRiwayat;
use App\Services\UnduhData;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $teknik = Fakultas::create(['kode' => 'FT', 'nama' => 'Fakultas Teknik']);
    $this->informatika = $teknik->programStudi()->create(['kode' => 'TI', 'nama' => 'Informatika', 'jenjang' => 'S1']);
    $this->dosen = Dosen::factory()->create(['prodi_id' => $this->informatika->id]);
});

test('products and teaching modules each have their own menu, outside publications', function () {
    $user = $this->dosen->user;

    $this->actingAs($user)->get(route('dashboard'))->assertOk()
        ->assertSee(route('karya.produk.index'), false)
        ->assertSee(route('karya.modul.index'), false)
        ->assertSee('Produk &amp; Prototipe', false)
        ->assertSee('Modul Ajar');

    $this->actingAs($user)->get(route('karya.produk.index'))->assertOk()
        ->assertSee('Produk &amp; Prototipe', false)
        ->assertDontSee('role="tablist"', false);
    $this->actingAs($user)->get(route('karya.publikasi.index'))->assertOk()
        ->assertSee('role="tablist"', false);
});

test('a lecturer records a prototype with an outside developer, and edits it', function () {
    $user = $this->dosen->user;

    $this->actingAs($user)->get(route('karya.produk.create'))->assertOk()->assertSee('Pengembang')->assertSee('TKT');
    $this->actingAs($user)->post(route('karya.produk.store'), [
        'jenis' => 'prototipe', 'judul' => 'Alat penyiram otomatis tenaga surya', 'tahun' => now()->year,
        'tkt' => 6, 'mitra_pengguna' => 'Kelompok Tani Makmur', 'status' => 'uji_coba',
        'kontributor' => [['dosen_id' => $this->dosen->id], ['nama' => 'Rudi Hartono', 'afiliasi' => 'CV Mitra Tani']],
    ])->assertSessionHasNoErrors()->assertRedirect(route('karya.produk.index'));

    $produk = Produk::sole();
    expect($produk->diinput_oleh)->toBe($user->id)
        ->and($produk->status_verifikasi)->toBe(Produk::MENUNGGU)
        ->and($produk->pengembang->pluck('nama')->all())->toBe([$this->dosen->namaLengkap(), 'Rudi Hartono']);

    $this->actingAs($user)->get(route('karya.produk.index'))->assertOk()
        ->assertSee($produk->judul)->assertSee('Rudi Hartono')->assertSee('Uji coba di mitra');

    $this->actingAs($user)->post(route('karya.produk.store'), ['jenis' => 'prototipe', 'judul' => 'X', 'status' => 'prototipe', 'tkt' => 12,
        'kontributor' => [['dosen_id' => $this->dosen->id]]])->assertSessionHasErrors('tkt');
});

test('a teaching module is verified by LPPM like a publication', function () {
    $this->actingAs($this->dosen->user)->post(route('karya.modul.store'), [
        'jenis' => 'buku_ajar', 'judul' => 'Pemrograman Web Dasar', 'mata_kuliah' => 'Pemrograman Web',
        'tahun' => now()->year, 'isbn' => '978-623-00-1234-5', 'status' => 'terbit',
        'kontributor' => [['dosen_id' => $this->dosen->id]],
    ])->assertSessionHasNoErrors()->assertRedirect(route('karya.modul.index'));
    $modul = ModulAjar::sole();
    $operator = pengguna(Role::OPERATOR);

    $this->actingAs($operator)->get(route('karya-dosen.index', ['tab' => 'modul']))->assertOk()
        ->assertSee($modul->judul)->assertSee('Pemrograman Web');
    $this->actingAs($operator)->post(route('karya-dosen.verifikasi', ['modul', $modul->id]), ['aksi' => 'setujui'])
        ->assertSessionHasNoErrors();

    expect($modul->fresh()->status_verifikasi)->toBe(ModulAjar::VALID);
    $this->actingAs($this->dosen->user)->delete(route('karya.modul.destroy', $modul))->assertSessionHasErrors('karya');
});

test('another lecturer cannot touch the entry', function () {
    $lain = Dosen::factory()->create();
    $produk = Produk::factory()->olehDosen($lain)->create(['diinput_oleh' => $lain->user_id]);

    $this->actingAs($this->dosen->user)->get(route('karya.produk.edit', $produk))->assertForbidden();
    $this->actingAs($this->dosen->user)->get(route('karya.produk.index'))->assertDontSee($produk->judul);
});

test('a proposal output of type product links to the lead\'s product', function () {
    Storage::fake();
    $proposal = proposalBerjalan();
    $ketua = $proposal->ketua;
    $luaran = $proposal->luaran()->create(['kategori' => 'tambahan', 'jenis' => 'produk_prototipe', 'target_keterangan' => 'Prototipe alat']);
    $produk = Produk::factory()->olehDosen($ketua)->create(['judul' => 'Sensor debit irigasi']);

    $this->actingAs($ketua->user)->get(route('pelaksanaan.show', $proposal))->assertOk()->assertSee($produk->judul);
    $this->actingAs($ketua->user)->put(route('pelaksanaan.luaran.update', [$proposal, $luaran]), ['status_capaian' => 'terbit', 'karya_id' => $produk->id])
        ->assertSessionHasNoErrors();

    expect($luaran->fresh())->produk_id->toBe($produk->id)->status_validasi->toBe(Luaran::MENUNGGU);
    $this->actingAs($ketua->user)->delete(route('karya.produk.destroy', $produk))->assertSessionHasErrors('karya');
});

test('a past activity may link a teaching module of its team', function () {
    $modul = ModulAjar::factory()->olehDosen($this->dosen)->create();
    $lain = ModulAjar::factory()->olehDosen(Dosen::factory()->create())->create();

    $pilihan = AlurRiwayat::pilihanKarya([$this->dosen->id]);
    expect($pilihan['modul']->pluck('id')->all())->toBe([$modul->id])
        ->and($pilihan['modul']->pluck('id')->all())->not->toContain($lain->id)
        ->and($pilihan)->toHaveKey('produk');
});

test('products and modules are in the Excel download', function () {
    Produk::factory()->olehDosen($this->dosen)->create(['judul' => 'Aplikasi presensi', 'tahun' => 2025]);
    ModulAjar::factory()->olehDosen($this->dosen)->create(['judul' => 'Modul Basis Data', 'tahun' => 2024]);

    $semua = app(UnduhData::class)->karya([]);
    expect($semua)->toHaveKeys(['Produk & Prototipe', 'Modul Ajar'])
        ->and($semua['Produk & Prototipe'][0]['Judul'])->toBe('Aplikasi presensi')
        ->and($semua['Produk & Prototipe'][0]['Program studi'])->toBe('Informatika')
        ->and($semua['Modul Ajar'][0]['Mata kuliah'])->toBe('Pemrograman Web');

    $tahun2025 = app(UnduhData::class)->karya(['tahun' => 2025, 'jenis' => 'modul']);
    expect(array_keys($tahun2025))->toBe(['Modul Ajar'])->and($tahun2025['Modul Ajar'])->toBeEmpty();

    $this->actingAs(pengguna(Role::ADMIN_LPPM))->get(route('unduh-data.karya', ['jenis' => 'produk:prototipe']))->assertOk();
});
