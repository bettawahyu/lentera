<?php

use App\Enums\StatusProposal;
use App\Models\Dosen;
use App\Models\Pengaturan;
use App\Models\Penilaian;
use App\Models\Role;
use App\Models\TemplatCetak;
use App\Services\Cetak\DokumenCetak;
use App\Services\Cetak\PembersihHtml;
use App\Services\Cetak\Terbilang;
use Illuminate\Support\Facades\Storage;

function dokumen(): DokumenCetak
{
    return app(DokumenCetak::class);
}

test('amounts are written in Indonesian words', function () {
    expect(Terbilang::dari(0))->toBe('nol')
        ->and(Terbilang::dari(11))->toBe('sebelas')
        ->and(Terbilang::dari(115))->toBe('seratus lima belas')
        ->and(Terbilang::dari(1_000))->toBe('seribu')
        ->and(Terbilang::dari(25_750_000))->toBe('dua puluh lima juta tujuh ratus lima puluh ribu')
        ->and(Terbilang::dari(1_200_000_000))->toBe('satu miliar dua ratus juta');
});

test('a template keeps the editor\'s formatting and loses anything that could run', function () {
    $bersih = app(PembersihHtml::class)->bersihkan(
        '<p class="ql-align-center evil" onclick="x()">Judul <a href="javascript:x()">tautan</a></p>'
        .'<script>alert(1)</script><img src="x" onerror="y()"><table><tr><td colspan="2" style="color:red">A</td></tr></table>'
    );

    expect($bersih)->toContain('<p class="ql-align-center">Judul tautan</p>')
        ->toContain('<td colspan="2">A</td>')
        ->not->toContain('script')->not->toContain('onclick')->not->toContain('<img')
        ->not->toContain('<a ')->not->toContain('style')->not->toContain('evil');
});

test('placeholders are filled with escaped values, blocks replace their paragraph, unknown ones stay visible', function () {
    $proposal = proposalBerjalan();
    $proposal->forceFill(['judul' => 'Irigasi <b>pintar</b>', 'dana_disetujui' => 12_500_000])->save();
    Pengaturan::simpan('cetak.ketua_lppm_nama', 'Dr. Siti Aminah');

    $isi = dokumen()->isi('kontrak', $proposal->fresh(), '<p>{{ judul }} oleh {{ketua_nama}}</p><p>{{tabel_anggota}}</p><p>{{dana_disetujui}} ({{dana_disetujui_terbilang}}), {{ketua_lppm_nama}}, {{tidak_ada}}, {{ ketua_lppm_nama | besar }}</p>');

    expect($isi)->toContain('Irigasi &lt;b&gt;pintar&lt;/b&gt; oleh '.e($proposal->ketua->namaLengkap()))
        ->toContain('<table class="tabel-data">')->not->toContain('<p><table')
        ->toContain('Rp 12.500.000 (Dua belas juta lima ratus ribu rupiah)')
        ->toContain('Dr. Siti Aminah')->toContain('DR. SITI AMINAH')
        ->toContain('{{tidak_ada}}');
});

test('the team prints a proposal\'s documents once they apply, others cannot', function () {
    $proposal = proposalBerjalan();
    $ketua = $proposal->ketua->user;

    foreach (['lembar_pengesahan', 'kontrak'] as $kode) {
        $this->actingAs($ketua)->get(route('cetak.dokumen', [$kode, $proposal->id]))
            ->assertOk()->assertHeader('content-type', 'application/pdf');
    }
    $this->actingAs($ketua)->get(route('cetak.dokumen', ['bast', $proposal->id]))->assertNotFound();
    $this->actingAs(Dosen::factory()->create()->user)->get(route('cetak.dokumen', ['kontrak', $proposal->id]))->assertForbidden();

    $this->actingAs($ketua)->get(route('proposal.show', $proposal))->assertOk()
        ->assertSee(route('cetak.dokumen', ['kontrak', $proposal->id]), false)
        ->assertDontSee(route('cetak.dokumen', ['bast', $proposal->id]), false);

    $proposal->forceFill(['status' => StatusProposal::Selesai])->save();
    $this->actingAs($ketua)->get(route('cetak.dokumen', ['bast', $proposal->id]))->assertOk();
});

test('a reviewer prints their own submitted review, LPPM prints any', function () {
    $proposal = proposalBerjalan();
    $penilaian = Penilaian::factory()->create(['proposal_id' => $proposal->id, 'tahap' => Penilaian::SELEKSI]);
    $reviewer = $penilaian->reviewer;

    $this->actingAs($reviewer)->get(route('cetak.dokumen', ['penilaian_reviewer', $penilaian->id]))->assertNotFound();

    $penilaian->forceFill(['status' => Penilaian::SELESAI, 'nilai_total' => 82.5, 'rekomendasi' => 'didanai', 'dinilai_at' => now()])->save();
    $this->actingAs($reviewer)->get(route('cetak.dokumen', ['penilaian_reviewer', $penilaian->id]))->assertOk();
    $this->actingAs(pengguna(Role::ADMIN_LPPM))->get(route('cetak.dokumen', ['penilaian_reviewer', $penilaian->id]))->assertOk();
    $this->actingAs($proposal->ketua->user)->get(route('cetak.dokumen', ['penilaian_reviewer', $penilaian->id]))->assertForbidden();
    $this->actingAs($reviewer)->get(route('cetak.dokumen', ['berita_acara_monev', $penilaian->id]))->assertNotFound();

    expect(dokumen()->isi('penilaian_reviewer', $penilaian, '<p>{{rekomendasi}} {{nilai_total}}</p>'))->toBe('<p>Layak didanai 82,50</p>');
});

test('LPPM prints the SK of a call with its recipients attached', function () {
    $proposal = proposalBerjalan();
    $proposal->forceFill(['no_sk' => '12/SK/LPPM/2026', 'tgl_sk' => '2026-03-02', 'dana_disetujui' => 10_000_000])->save();
    $admin = pengguna(Role::ADMIN_LPPM);

    $this->actingAs($admin)->get(route('cetak.dokumen', ['sk_penetapan', $proposal->periode_id]))->assertOk();
    $this->actingAs($proposal->ketua->user)->get(route('cetak.dokumen', ['sk_penetapan', $proposal->periode_id]))->assertForbidden();

    $isi = dokumen()->isi('sk_penetapan', $proposal->periode, '<p>{{no_sk}} {{tgl_sk}} {{jumlah_penerima}}</p><p>{{tabel_penerima}}</p>');
    expect($isi)->toContain('12/SK/LPPM/2026 2 Maret 2026 1')->toContain(e($proposal->judul))->toContain('Rp 10.000.000');
});

test('LPPM edits, previews and resets a template; only LPPM may', function () {
    Storage::fake();
    $admin = pengguna(Role::ADMIN_LPPM);

    $this->actingAs($admin)->get(route('admin.templat-cetak.index'))->assertOk()->assertSee('Kontrak pelaksanaan')->assertSee('Bawaan');
    $this->actingAs($admin)->get(route('admin.templat-cetak.edit', 'kontrak'))->assertOk()
        ->assertSee('data-editor-templat', false)->assertSee('{{no_kontrak}}')->assertSee('KONTRAK PELAKSANAAN');

    $isian = ['isi' => '<p class="ql-align-center">Kontrak {{no_kontrak}}</p><script>x()</script>', 'ukuran_kertas' => 'f4', 'orientasi' => 'portrait'];
    $this->actingAs($admin)->post(route('admin.templat-cetak.pratinjau', 'kontrak'), $isian)
        ->assertOk()->assertHeader('content-type', 'application/pdf');
    expect(TemplatCetak::count())->toBe(0);

    $this->actingAs($admin)->put(route('admin.templat-cetak.update', 'kontrak'), $isian)->assertRedirect(route('admin.templat-cetak.edit', 'kontrak'));
    expect(TemplatCetak::untuk('kontrak'))->isi->toBe('<p class="ql-align-center">Kontrak {{no_kontrak}}</p>')->ukuran_kertas->toBe('f4');

    $this->actingAs($admin)->delete(route('admin.templat-cetak.destroy', 'kontrak'));
    expect(TemplatCetak::untuk('kontrak')->exists)->toBeFalse();

    $this->actingAs($admin)->put(route('admin.templat-cetak.pengaturan'), ['cetak__kota' => 'Yogyakarta', 'cetak__ketua_lppm_nama' => 'Dr. Siti Aminah'])->assertSessionHasNoErrors();
    expect(dokumen()->pengaturan('cetak.kota'))->toBe('Yogyakarta')
        ->and(dokumen()->pengaturan('cetak.nama_lppm'))->toBe('Lembaga Penelitian dan Pengabdian kepada Masyarakat');

    $this->actingAs(pengguna(Role::OPERATOR))->get(route('admin.templat-cetak.index'))->assertForbidden();
});

test('every built-in template prints, with or without data', function () {
    $proposal = proposalBerjalan();
    foreach (array_keys(DokumenCetak::JENIS) as $kode) {
        $html = dokumen()->html($kode, null, TemplatCetak::untuk($kode));
        expect($html)->not->toContain('{{')->when($kode === 'kontrak', fn ($e) => $e->toContain('[Nomor kontrak]'));
    }
    $html = dokumen()->html('kontrak', $proposal, TemplatCetak::untuk('kontrak'));
    expect($html)->toContain('045/KONTRAK/2026')->not->toContain('{{');
});
