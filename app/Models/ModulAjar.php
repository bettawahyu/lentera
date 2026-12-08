<?php

namespace App\Models;

use App\Models\Concerns\MemilikiVerifikasi;
use Database\Factories\ModulAjarFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A teaching module, textbook, handout or lab guide a lecturer wrote.
 */
#[Fillable(['jenis', 'judul', 'mata_kuliah', 'tahun', 'isbn', 'penerbit', 'url', 'status', 'diinput_oleh'])]
class ModulAjar extends Model
{
    /** @use HasFactory<ModulAjarFactory> */
    use HasFactory, MemilikiVerifikasi, SoftDeletes;

    public const JENIS = [
        'modul_ajar' => 'Modul ajar',
        'buku_ajar' => 'Buku ajar',
        'diktat' => 'Diktat',
        'panduan_praktikum' => 'Panduan praktikum',
        'bahan_ajar_digital' => 'Bahan ajar digital (video, e-learning)',
    ];

    public const STATUS = [
        'draft' => 'Draf',
        'dipakai' => 'Dipakai dalam perkuliahan',
        'terbit' => 'Diterbitkan',
    ];

    protected $table = 'modul_ajar';

    /**
     * @return HasMany<ModulAjarPenyusun, $this>
     */
    public function penyusun(): HasMany
    {
        return $this->hasMany(ModulAjarPenyusun::class)->orderBy('urutan');
    }

    /**
     * @return HasMany<ModulAjarPenyusun, $this>
     */
    public function kontributor(): HasMany
    {
        return $this->penyusun();
    }

    public function namaJenis(): string
    {
        return self::JENIS[$this->jenis] ?? $this->jenis;
    }

    public function namaStatus(): string
    {
        return self::STATUS[$this->status] ?? $this->status;
    }
}
