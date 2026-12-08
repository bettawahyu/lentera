<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Pengaturan;
use App\Models\TemplatCetak;
use App\Services\Cetak\DokumenCetak;
use App\Services\Cetak\PembersihHtml;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * LPPM writes the wording of each printed document in an editor, previews
 * it as a PDF, and keeps the letterhead and signatories in one place.
 */
class TemplatCetakController extends Controller
{
    public function index(DokumenCetak $dokumen): View
    {
        return view('admin.templat-cetak.index', [
            'templat' => TemplatCetak::with('pengubah')->get()->keyBy('kode'),
            'pengaturan' => collect(DokumenCetak::PENGATURAN)->mapWithKeys(fn ($label, $kunci) => [$kunci => $dokumen->pengaturan($kunci)]),
        ]);
    }

    public function edit(string $kode, DokumenCetak $dokumen): View
    {
        return view('admin.templat-cetak.edit', [
            'kode' => $kode,
            'jenis' => DokumenCetak::JENIS[$kode],
            'templat' => TemplatCetak::untuk($kode),
            'variabel' => $dokumen->variabel($kode),
            'adaContoh' => $dokumen->contoh($kode) !== null,
        ]);
    }

    public function update(Request $request, string $kode, PembersihHtml $pembersih): RedirectResponse
    {
        $data = $this->validasi($request);

        TemplatCetak::updateOrCreate(['kode' => $kode], [
            'isi' => $pembersih->bersihkan($data['isi']),
            'ukuran_kertas' => $data['ukuran_kertas'],
            'orientasi' => $data['orientasi'],
            'diubah_oleh' => $request->user()->id,
        ]);

        return redirect()->route('admin.templat-cetak.edit', $kode)->with('status', 'Templat '.mb_strtolower(DokumenCetak::JENIS[$kode]['nama']).' disimpan.');
    }

    /**
     * The PDF of the template as it stands in the editor, unsaved, filled with the newest matching record.
     */
    public function pratinjau(Request $request, string $kode, DokumenCetak $dokumen): Response
    {
        $data = $this->validasi($request);
        $templat = new TemplatCetak(['kode' => $kode] + $data);

        return $dokumen->pdf($kode, $dokumen->contoh($kode), $templat);
    }

    public function destroy(string $kode): RedirectResponse
    {
        TemplatCetak::where('kode', $kode)->delete();

        return redirect()->route('admin.templat-cetak.edit', $kode)->with('status', 'Templat dikembalikan ke bawaan.');
    }

    public function pengaturan(Request $request): RedirectResponse
    {
        $data = $request->validate(collect(DokumenCetak::PENGATURAN)
            ->mapWithKeys(fn ($label, $kunci) => [str_replace('.', '__', $kunci) => ['nullable', 'string', 'max:255']])->all());

        foreach (DokumenCetak::PENGATURAN as $kunci => $label) {
            Pengaturan::simpan($kunci, $data[str_replace('.', '__', $kunci)] ?? null, $request->user());
        }

        return redirect()->route('admin.templat-cetak.index')->with('status', 'Kop surat dan penanda tangan disimpan.');
    }

    /**
     * @return array{isi: string, ukuran_kertas: string, orientasi: string}
     */
    private function validasi(Request $request): array
    {
        return $request->validate([
            'isi' => ['required', 'string', 'max:200000'],
            'ukuran_kertas' => ['required', Rule::in(array_keys(TemplatCetak::UKURAN))],
            'orientasi' => ['required', Rule::in(array_keys(TemplatCetak::ORIENTASI))],
        ], ['isi.required' => 'Isi templat masih kosong.']);
    }
}
