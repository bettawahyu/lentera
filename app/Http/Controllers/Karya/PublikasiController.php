<?php

namespace App\Http\Controllers\Karya;

use App\Models\Publikasi;
use App\Services\ImporPublikasi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PublikasiController extends KaryaController
{
    protected string $jenis = 'publikasi';

    /**
     * With ?doi=..., the form starts filled from Crossref, for the lecturer to check and save.
     */
    public function create(Request $request): View|RedirectResponse
    {
        if (! $request->filled('doi')) {
            return parent::create($request);
        }

        $doi = (string) $request->query('doi');
        try {
            $normal = ImporPublikasi::normalkanDoi($doi);
            if ($normal && ($ada = ImporPublikasi::sudahAda($normal))) {
                throw ValidationException::withMessages(['doi' => "DOI ini sudah tercatat sebagai \"{$ada->judul}\". Bila Anda salah satu penulisnya, minta penginputnya mencantumkan nama Anda."]);
            }
            abort_if($request->user()->dosen === null, 403);
            $hasil = app(ImporPublikasi::class)->dariDoi($doi, $request->user()->dosen);
        } catch (ValidationException $e) {
            return redirect()->route('karya.publikasi.create')->withErrors($e->errors())->withInput(['doi' => $doi]);
        }

        session()->now('status', 'Data diisi dari Crossref. Periksa jenis (nasional atau internasional), peringkat, dan nama penulis sebelum menyimpan.');

        return $this->form(new Publikasi($hasil['isian']), $request, $hasil['kontributor']);
    }

    protected function aturan(?int $id): array
    {
        return [
            'jenis' => ['required', Rule::in(array_keys(Publikasi::JENIS))],
            'judul' => ['required', 'string', 'max:500'],
            'abstrak' => ['nullable', 'string', 'max:5000'],
            'nama_wadah' => ['nullable', 'string', 'max:255'],
            'issn_isbn' => ['nullable', 'string', 'max:30'],
            'volume' => ['nullable', 'string', 'max:20'],
            'nomor' => ['nullable', 'string', 'max:20'],
            'halaman' => ['nullable', 'string', 'max:30'],
            'tahun' => ['required', 'integer', 'between:1950,'.(now()->year + 1)],
            'tgl_terbit' => ['nullable', 'date'],
            'doi' => ['nullable', 'string', 'max:255', Rule::unique('publikasi', 'doi')->ignore($id)],
            'url' => ['nullable', 'url', 'max:255'],
            'peringkat' => ['nullable', Rule::exists('peringkat_jurnal', 'kode')],
            'status' => ['required', Rule::in(array_keys(Publikasi::STATUS))],
        ];
    }
}
