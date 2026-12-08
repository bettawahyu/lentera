<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['dosen_id', 'nama', 'afiliasi', 'urutan'])]
class ModulAjarPenyusun extends Model
{
    protected $table = 'modul_ajar_penyusun';

    /**
     * @return BelongsTo<ModulAjar, $this>
     */
    public function modulAjar(): BelongsTo
    {
        return $this->belongsTo(ModulAjar::class);
    }

    /**
     * @return BelongsTo<Dosen, $this>
     */
    public function dosen(): BelongsTo
    {
        return $this->belongsTo(Dosen::class);
    }
}
