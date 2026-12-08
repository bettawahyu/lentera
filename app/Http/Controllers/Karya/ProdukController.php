<?php

namespace App\Http\Controllers\Karya;

use App\Models\Produk;
use Illuminate\Validation\Rule;

class ProdukController extends KaryaController
{
    protected string $jenis = 'produk';

    protected function aturan(?int $id): array
    {
        return [
            'jenis' => ['required', Rule::in(array_keys(Produk::JENIS))],
            'judul' => ['required', 'string', 'max:500'],
            'deskripsi' => ['nullable', 'string', 'max:5000'],
            'tahun' => ['nullable', 'integer', 'between:1950,'.(now()->year + 1)],
            'tkt' => ['nullable', 'integer', 'between:1,9'],
            'mitra_pengguna' => ['nullable', 'string', 'max:255'],
            'url' => ['nullable', 'url', 'max:255'],
            'status' => ['required', Rule::in(array_keys(Produk::STATUS))],
        ];
    }
}
