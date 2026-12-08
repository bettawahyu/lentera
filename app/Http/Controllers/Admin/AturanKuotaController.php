<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Pengaturan;
use App\Services\KuotaKeterlibatan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * LPPM sets how many grants a lecturer may lead and join per budget year,
 * and sees who has already reached it.
 */
class AturanKuotaController extends Controller
{
    public function edit(Request $request, KuotaKeterlibatan $kuota): View
    {
        $tahun = (int) $request->integer('tahun', now()->year);

        return view('admin.kuota.edit', [
            'maksKetua' => $kuota->maksKetua(),
            'maksTotal' => $kuota->maksTotal(),
            'terpisah' => $kuota->terpisahPerJenis(),
            'tahun' => $tahun,
            'mencapaiBatas' => $kuota->mencapaiBatas($tahun),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'maks_ketua' => ['required', 'integer', 'between:1,10'],
            'maks_total' => ['required', 'integer', 'between:1,10', 'gte:maks_ketua'],
        ], [
            'maks_total.gte' => 'Maksimal keterlibatan tidak boleh lebih kecil dari maksimal sebagai ketua.',
        ]);

        Pengaturan::simpan(KuotaKeterlibatan::MAKS_KETUA, (string) $data['maks_ketua'], $request->user());
        Pengaturan::simpan(KuotaKeterlibatan::MAKS_TOTAL, (string) $data['maks_total'], $request->user());
        Pengaturan::simpan(KuotaKeterlibatan::TERPISAH_PER_JENIS, $request->boolean('terpisah_per_jenis') ? '1' : '0', $request->user());

        return redirect()->route('admin.kuota.edit')->with('status', 'Aturan kuota disimpan.');
    }
}
