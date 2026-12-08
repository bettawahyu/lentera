<?php

namespace App\Http\Controllers;

use App\Models\ProposalAnggota;
use App\Services\KuotaKeterlibatan;
use App\Services\Pemberitahu;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * A lecturer invited to a proposal team confirms or declines.
 */
class UndanganController extends Controller
{
    public function show(Request $request, string $token): View
    {
        $anggota = $this->undanganMilik($request, $token);

        return view('proposal.undangan', ['anggota' => $anggota->load('proposal.ketua', 'proposal.periode.skema')]);
    }

    public function jawab(Request $request, string $token, Pemberitahu $pemberitahu, KuotaKeterlibatan $kuota): RedirectResponse
    {
        $anggota = $this->undanganMilik($request, $token);
        abort_unless($anggota->proposal->bisaDiubah(), 403);

        $bersedia = $request->validate(['jawaban' => ['required', 'in:terima,tolak']])['jawaban'] === 'terima';
        if ($bersedia && ($penuh = $kuota->kekuranganAnggota($anggota->dosen, $anggota->proposal->periode, $anggota->proposal))) {
            return back()->withErrors(['jawaban' => $penuh[0].' Undangan ini belum bisa diterima.']);
        }
        $anggota->forceFill([
            'dikonfirmasi_at' => $bersedia ? now() : null,
            'ditolak_at' => $bersedia ? null : now(),
        ])->save();

        $pemberitahu->keKetua($anggota->proposal,
            $bersedia ? 'Undangan anggota diterima' : 'Undangan anggota ditolak',
            "{$anggota->nama} ".($bersedia ? 'bersedia menjadi' : 'menolak menjadi')." anggota proposal \"{$anggota->proposal->judul}\".");

        return redirect()->route('proposal.index')
            ->with('status', $bersedia ? 'Anda bergabung di tim proposal.' : 'Undangan ditolak.');
    }

    private function undanganMilik(Request $request, string $token): ProposalAnggota
    {
        $anggota = ProposalAnggota::where('token_undangan', $token)->firstOrFail();
        abort_unless($request->user()->dosen?->id === $anggota->dosen_id, 403);

        return $anggota;
    }
}
