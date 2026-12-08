<?php

namespace App\Http\Controllers\Karya;

use App\Models\ModulAjar;
use Illuminate\Validation\Rule;

class ModulAjarController extends KaryaController
{
    protected string $jenis = 'modul';

    protected function aturan(?int $id): array
    {
        return [
            'jenis' => ['required', Rule::in(array_keys(ModulAjar::JENIS))],
            'judul' => ['required', 'string', 'max:500'],
            'mata_kuliah' => ['nullable', 'string', 'max:255'],
            'tahun' => ['nullable', 'integer', 'between:1950,'.(now()->year + 1)],
            'isbn' => ['nullable', 'string', 'max:30'],
            'penerbit' => ['nullable', 'string', 'max:255'],
            'url' => ['nullable', 'url', 'max:255'],
            'status' => ['required', Rule::in(array_keys(ModulAjar::STATUS))],
        ];
    }
}
