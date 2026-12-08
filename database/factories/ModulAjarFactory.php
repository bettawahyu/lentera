<?php

namespace Database\Factories;

use App\Models\Dosen;
use App\Models\ModulAjar;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ModulAjar>
 */
class ModulAjarFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'jenis' => 'modul_ajar',
            'judul' => fake()->sentence(5),
            'mata_kuliah' => 'Pemrograman Web',
            'tahun' => now()->year,
            'status' => 'dipakai',
        ];
    }

    public function olehDosen(Dosen $dosen): static
    {
        return $this->afterCreating(fn (ModulAjar $karya) => $karya->penyusun()->create([
            'dosen_id' => $dosen->id, 'nama' => $dosen->nama, 'urutan' => 1,
        ]));
    }
}
