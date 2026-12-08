<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of the activity log. Written by App\Services\PencatatAktivitas,
 * read by the system admin, and pruned after a year.
 */
#[Fillable(['user_id', 'aksi', 'subjek_type', 'subjek_id', 'keterangan', 'perubahan', 'ip', 'user_agent', 'created_at'])]
class LogAktivitas extends Model
{
    use Prunable;

    public const UPDATED_AT = null;

    /** How long lines are kept. */
    public const SIMPAN_BULAN = 12;

    /**
     * @var array<string, string>
     */
    public const AKSI = [
        'masuk' => 'Masuk',
        'keluar' => 'Keluar',
        'gagal_masuk' => 'Gagal masuk',
        'terkunci' => 'Terkunci sementara',
        'reset_password' => 'Atur ulang kata sandi',
        'dibuat' => 'Tambah data',
        'diubah' => 'Ubah data',
        'dihapus' => 'Hapus data',
        'dipulihkan' => 'Pulihkan data',
    ];

    protected $table = 'log_aktivitas';

    protected function casts(): array
    {
        return [
            'perubahan' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function labelAksi(): string
    {
        return self::AKSI[$this->aksi] ?? $this->aksi;
    }

    /** The record's kind in plain words, from its class name ("ProposalAnggota" → "Proposal Anggota"). */
    public function labelSubjek(): ?string
    {
        return $this->subjek_type === null ? null : self::labelJenis($this->subjek_type);
    }

    public static function labelJenis(string $kelas): string
    {
        return trim(preg_replace('/(?<!^)[A-Z]/', ' $0', class_basename($kelas)));
    }

    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subMonths(self::SIMPAN_BULAN));
    }
}
