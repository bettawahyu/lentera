<?php

use App\Enums\StatusProposal;
use App\Enums\TipeAnggota;
use App\Models\Dosen;
use App\Models\Pengaturan;
use App\Models\PeriodeHibah;
use App\Models\Proposal;
use App\Models\Role;
use App\Models\SkemaHibah;
use App\Models\User;
use App\Services\KuotaKeterlibatan;

function kuota(): KuotaKeterlibatan
{
    return app(KuotaKeterlibatan::class);
}

/**
 * A sent proposal in a call of its own (so of its own scheme), this year unless said.
 */
function proposalTerkirim(Dosen $ketua, array $atribut = [], ?PeriodeHibah $periode = null): Proposal
{
    return Proposal::factory()->create($atribut + [
        'ketua_id' => $ketua->id,
        'periode_id' => ($periode ?? PeriodeHibah::factory()->create())->id,
        'status' => StatusProposal::Diajukan,
        'dikirim_at' => now(),
    ]);
}

function jadikanAnggota(Proposal $proposal, Dosen $dosen): void
{
    $proposal->anggota()->create(['tipe' => TipeAnggota::Dosen, 'dosen_id' => $dosen->id, 'nama' => $dosen->nama]);
}

test('a lecturer may lead one and join one in a year', function () {
    $dosen = Dosen::factory()->create();
    proposalTerkirim($dosen);
    $periode = PeriodeHibah::factory()->create();

    expect(kuota()->kekuranganAnggota($dosen, $periode))->toBe([])
        ->and(kuota()->kekuranganKetua($dosen, $periode))->toHaveCount(1)
        ->and(kuota()->kekuranganKetua($dosen, $periode)[0])->toContain('sudah menjadi ketua di 1 proposal Penelitian tahun '.now()->year.' (maksimal 1)');

    jadikanAnggota(proposalTerkirim(Dosen::factory()->create()), $dosen);

    expect(kuota()->kekuranganAnggota($dosen, $periode))->toHaveCount(1)
        ->and(kuota()->kekuranganAnggota($dosen, $periode)[0])->toContain('sudah terlibat di 2 proposal');
});

test('a lecturer in two teams can no longer lead', function () {
    $dosen = Dosen::factory()->create();
    jadikanAnggota(proposalTerkirim(Dosen::factory()->create()), $dosen);
    $periode = PeriodeHibah::factory()->create();

    expect(kuota()->kekuranganKetua($dosen, $periode))->toBe([]);

    jadikanAnggota(proposalTerkirim(Dosen::factory()->create()), $dosen);

    expect(kuota()->kekuranganKetua($dosen, $periode)[0])->toContain('sudah terlibat di 2 proposal');
});

test('drafts, unfunded proposals, declined invitations and other years do not count', function () {
    $dosen = Dosen::factory()->create();
    Proposal::factory()->create(['ketua_id' => $dosen->id]);
    proposalTerkirim($dosen, ['status' => StatusProposal::TidakDidanai]);
    proposalTerkirim($dosen, [], PeriodeHibah::factory()->create(['tahun_anggaran' => now()->year - 1]));
    $lain = proposalTerkirim(Dosen::factory()->create());
    $lain->anggota()->create(['tipe' => TipeAnggota::Dosen, 'dosen_id' => $dosen->id, 'nama' => $dosen->nama])->forceFill(['ditolak_at' => now()])->save();

    expect(kuota()->keterlibatan($dosen, PeriodeHibah::factory()->create()))->toBeEmpty();
});

test('a multi-year grant from last year counts until its next year is proposed', function () {
    $dosen = Dosen::factory()->create();
    $lalu = proposalTerkirim($dosen, ['lama_tahun' => 2, 'status' => StatusProposal::Berjalan],
        PeriodeHibah::factory()->create(['tahun_anggaran' => now()->year - 1]));
    $periode = PeriodeHibah::factory()->create();

    expect(kuota()->keterlibatan($dosen, $periode))->toHaveCount(1);

    $lalu->forceFill(['status' => StatusProposal::Selesai])->save();
    expect(kuota()->keterlibatan($dosen, $periode))->toBeEmpty();
    $lalu->forceFill(['status' => StatusProposal::Berjalan])->save();

    $lanjutan = proposalTerkirim($dosen, ['proposal_induk_id' => $lalu->id, 'tahun_ke' => 2, 'lama_tahun' => 2]);

    expect(kuota()->keterlibatan($dosen, $periode)->pluck('proposal.id')->all())->toBe([$lanjutan->id]);
});

test('research and community service quotas are separate unless LPPM joins them', function () {
    $dosen = Dosen::factory()->create();
    proposalTerkirim($dosen);
    $pkm = PeriodeHibah::factory()->for(SkemaHibah::factory()->pkm(), 'skema')->create();

    expect(kuota()->kekuranganKetua($dosen, $pkm))->toBe([]);

    Pengaturan::simpan(KuotaKeterlibatan::TERPISAH_PER_JENIS, '0');

    expect(kuota()->kekuranganKetua($dosen, $pkm)[0])->toContain('sudah menjadi ketua di 1 proposal tahun '.now()->year);
});

test('a lead with an unfinished grant cannot propose again under the same scheme', function () {
    $dosen = Dosen::factory()->create();
    $skema = SkemaHibah::factory()->create();
    $lama = proposalTerkirim($dosen, ['status' => StatusProposal::Berjalan],
        PeriodeHibah::factory()->for($skema, 'skema')->create(['tahun_anggaran' => now()->year - 1]));
    $baru = PeriodeHibah::factory()->for($skema, 'skema')->create();

    expect(kuota()->kekuranganKetua($dosen, $baru))->toHaveCount(1)
        ->and(kuota()->kekuranganKetua($dosen, $baru)[0])->toContain("\"{$lama->judul}\"")
        ->and(kuota()->kekuranganKetua($dosen, $baru)[0])->toContain('setelah kegiatan tersebut selesai');

    $lama->forceFill(['status' => StatusProposal::Selesai])->save();

    expect(kuota()->kekuranganKetua($dosen, $baru))->toBe([]);
});

test('the call list shows the reason in the modal, and a draft is carried on', function () {
    $dosen = Dosen::factory()->create();
    $skema = SkemaHibah::factory()->create();
    proposalTerkirim($dosen, ['status' => StatusProposal::Didanai],
        PeriodeHibah::factory()->for($skema, 'skema')->create(['tahun_anggaran' => now()->year - 1]));
    $periode = PeriodeHibah::factory()->for($skema, 'skema')->create();

    $this->actingAs($dosen->user)->get(route('proposal.index'))
        ->assertOk()->assertSee('Belum bisa mengajukan')->assertSee('Proposal baru di skema ini bisa diajukan setelah kegiatan tersebut selesai.');
    $this->actingAs($dosen->user)->get(route('proposal.create', $periode))->assertRedirect(route('proposal.index'));

    $lain = Dosen::factory()->create();
    $periodeLain = PeriodeHibah::factory()->create();
    $draf = Proposal::factory()->create(['ketua_id' => $lain->id, 'periode_id' => $periodeLain->id]);

    $this->actingAs($lain->user)->get(route('proposal.index'))->assertSee('Lanjutkan draf');
    $this->actingAs($lain->user)->get(route('proposal.create', $periodeLain))->assertRedirect(route('proposal.show', $draf));
});

test('a lead cannot invite a lecturer who reached the quota, nor can they accept', function () {
    $penuh = Dosen::factory()->create();
    jadikanAnggota(proposalTerkirim(Dosen::factory()->create()), $penuh);
    jadikanAnggota(proposalTerkirim(Dosen::factory()->create()), $penuh);
    $proposal = Proposal::factory()->create();

    $this->actingAs($proposal->ketua->user)->post(route('proposal.anggota.store', $proposal), ['tipe' => 'dosen', 'nidn' => $penuh->nidn])
        ->assertSessionHasErrors('nidn');
    expect($proposal->anggota()->count())->toBe(0);

    $undangan = $proposal->anggota()->create(['tipe' => TipeAnggota::Dosen, 'dosen_id' => $penuh->id, 'nama' => $penuh->nama, 'token_undangan' => 'token-uji']);
    $this->actingAs($penuh->user)->post(route('undangan.jawab', 'token-uji'), ['jawaban' => 'terima'])
        ->assertSessionHasErrors('jawaban');
    expect($undangan->fresh()->dikonfirmasi_at)->toBeNull();
});

test('LPPM sets the quota and sees who reached it', function () {
    $admin = User::factory()->create();
    $admin->assignRole(Role::ADMIN_LPPM);
    $dosen = Dosen::factory()->create(['nama' => 'Siti Penuh']);
    proposalTerkirim($dosen);

    $this->actingAs($admin)->get(route('admin.kuota.edit'))->assertOk()->assertSee('Siti Penuh');

    $this->actingAs($admin)->put(route('admin.kuota.update'), ['maks_ketua' => 2, 'maks_total' => 1])->assertSessionHasErrors('maks_total');
    $this->actingAs($admin)->put(route('admin.kuota.update'), ['maks_ketua' => 2, 'maks_total' => 3, 'terpisah_per_jenis' => '1'])->assertRedirect();

    expect(kuota()->maksKetua())->toBe(2)->and(kuota()->maksTotal())->toBe(3)->and(kuota()->terpisahPerJenis())->toBeTrue();
    $this->actingAs($admin)->get(route('admin.kuota.edit'))->assertDontSee('Siti Penuh');
    $this->actingAs($dosen->user)->get(route('admin.kuota.edit'))->assertForbidden();
});
