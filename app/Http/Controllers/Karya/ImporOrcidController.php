<?php

namespace App\Http\Controllers\Karya;

use App\Http\Controllers\Controller;
use App\Services\ImporPublikasi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * A lecturer picks works from their public ORCID record to record as publications.
 */
class ImporOrcidController extends Controller
{
    public function index(Request $request, ImporPublikasi $impor): View
    {
        $dosen = $request->user()->dosen;
        $karya = collect();
        $galat = null;

        if ($dosen?->orcid) {
            try {
                $karya = $impor->karyaOrcid($dosen->orcid);
            } catch (ValidationException $e) {
                $galat = collect($e->errors())->flatten()->first();
            }
        }

        return view('karya.orcid', ['dosen' => $dosen, 'karya' => $karya, 'galat' => $galat]);
    }

    public function store(Request $request, ImporPublikasi $impor): RedirectResponse
    {
        abort_unless($request->user()->dosen?->orcid, 403);
        $data = $request->validate([
            'kode' => ['required', 'array', 'max:'.ImporPublikasi::MAKS_SEKALI_IMPOR],
            'kode.*' => ['string', 'max:20'],
        ], [
            'kode.required' => 'Pilih minimal satu karya.',
            'kode.max' => 'Pilih paling banyak '.ImporPublikasi::MAKS_SEKALI_IMPOR.' karya sekali impor.',
        ]);

        $hasil = $impor->imporOrcid($request->user(), $data['kode']);
        if ($hasil['tersimpan'] === 0) {
            return back()->withErrors(['kode' => 'Tidak ada karya yang bisa diimpor: semuanya sudah tercatat atau jenisnya tidak didukung.']);
        }

        return redirect()->route('karya.publikasi.index')->with('status',
            "{$hasil['tersimpan']} publikasi diimpor dari ORCID dan menunggu verifikasi LPPM. Periksa jenis (nasional atau internasional) dan peringkatnya."
            .($hasil['dilewati'] ? ' '.count($hasil['dilewati']).' karya dilewati.' : ''));
    }
}
