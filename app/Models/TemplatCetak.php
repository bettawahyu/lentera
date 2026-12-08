<?php

namespace App\Models;

use App\Services\Cetak\TemplatBawaan;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * LPPM's wording for one printed document: HTML from the template editor with
 * {{placeholders}} that are filled in when the PDF is made.
 */
#[Fillable(['kode', 'isi', 'ukuran_kertas', 'orientasi', 'diubah_oleh'])]
class TemplatCetak extends Model
{
    public const UKURAN = ['a4' => 'A4', 'f4' => 'F4 (folio)', 'letter' => 'Letter'];

    public const ORIENTASI = ['portrait' => 'Tegak', 'landscape' => 'Mendatar'];

    protected $table = 'templat_cetak';

    /**
     * The saved template of a document, or an unsaved one holding the built-in wording.
     */
    public static function untuk(string $kode): self
    {
        return self::firstWhere('kode', $kode)
            ?? new self(['kode' => $kode, 'isi' => TemplatBawaan::isi($kode), 'ukuran_kertas' => 'a4', 'orientasi' => 'portrait']);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function pengubah(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diubah_oleh');
    }
}
