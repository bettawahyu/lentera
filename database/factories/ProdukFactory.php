<?php

namespace Database\Factories;

use App\Models\Dosen;
use App\Models\Produk;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Produk>
 */
class ProdukFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'jenis' => 'prototipe',
            'judul' => fake()->sentence(5),
            'tahun' => now()->year,
            'tkt' => 4,
            'status' => 'prototipe',
        ];
    }

    public function olehDosen(Dosen $dosen): static
    {
        return $this->afterCreating(fn (Produk $karya) => $karya->pengembang()->create([
            'dosen_id' => $dosen->id, 'nama' => $dosen->nama, 'urutan' => 1,
        ]));
    }
}
