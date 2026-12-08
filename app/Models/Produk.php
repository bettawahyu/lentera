<?php

namespace App\Models;

use App\Models\Concerns\MemilikiVerifikasi;
use Database\Factories\ProdukFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A product or prototype a lecturer built: a device, appropriate technology,
 * software, a model or a design, with its readiness level (TKT).
 */
#[Fillable(['jenis', 'judul', 'deskripsi', 'tahun', 'tkt', 'mitra_pengguna', 'url', 'status', 'diinput_oleh'])]
class Produk extends Model
{
    /** @use HasFactory<ProdukFactory> */
    use HasFactory, MemilikiVerifikasi, SoftDeletes;

    public const JENIS = [
        'prototipe' => 'Prototipe',
        'teknologi_tepat_guna' => 'Teknologi tepat guna',
        'perangkat_lunak' => 'Aplikasi atau perangkat lunak',
        'alat' => 'Alat atau mesin',
        'model' => 'Model, rekayasa sosial, atau kebijakan',
        'desain' => 'Desain produk',
        'produk_lain' => 'Produk lain',
    ];

    public const STATUS = [
        'pengembangan' => 'Dalam pengembangan',
        'prototipe' => 'Prototipe jadi',
        'uji_coba' => 'Uji coba di mitra',
        'diterapkan' => 'Diterapkan atau dipakai mitra',
        'komersial' => 'Dikomersialkan',
    ];

    protected $table = 'produk';

    /**
     * @return HasMany<ProdukPengembang, $this>
     */
    public function pengembang(): HasMany
    {
        return $this->hasMany(ProdukPengembang::class)->orderBy('urutan');
    }

    /**
     * @return HasMany<ProdukPengembang, $this>
     */
    public function kontributor(): HasMany
    {
        return $this->pengembang();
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
