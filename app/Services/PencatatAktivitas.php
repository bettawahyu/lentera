<?php

namespace App\Services;

use App\Models\LogAktivitas;
use App\Models\Pengaturan;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Writes the activity log: sign-ins and every app record added, changed or
 * deleted, with who, when and from where. Passwords, tokens and other secrets
 * are never written. A failure here is logged and never stops the user's action.
 */
class PencatatAktivitas
{
    /** Columns whose value is never logged, only that it changed. */
    private const RAHASIA = ['password', 'token', 'secret', 'two_factor', 'remember'];

    /** Columns whose change alone is not worth a line. */
    private const ABAIKAN = ['updated_at', 'created_at', 'remember_token'];

    private const PANJANG_MAKS = 300;

    /**
     * The latest changes logged in this request, so a record saved twice with
     * the same change (as when a "saved" hook saves it again before its
     * originals are synced) is logged once.
     */
    /** @var list<string> */
    private array $terakhir = [];

    public function catatModel(string $aksi, Model $model): void
    {
        if ($model instanceof LogAktivitas || ! str_starts_with($model::class, 'App\\Models\\')) {
            return;
        }
        // The recurring jobs' own bookkeeping, written every few minutes.
        if ($model instanceof Pengaturan && Str::startsWith((string) $model->kunci, ['tugas.', 'cadangan.hasil_terakhir'])) {
            return;
        }

        $perubahan = match ($aksi) {
            'diubah' => $this->perubahan($model),
            'dibuat' => ['baru' => $this->bersihkan($model, $model->getAttributes())],
            'dihapus' => ['lama' => $this->bersihkan($model, $model->getAttributes())],
            default => null,
        };
        if ($aksi === 'diubah' && $perubahan === null) {
            return;
        }
        $sidik = $aksi.'|'.$model::class.'|'.$model->getKey().'|'.json_encode($perubahan);
        if (in_array($sidik, $this->terakhir, true)) {
            return;
        }
        $this->terakhir = array_slice([...$this->terakhir, $sidik], -20);

        $this->tulis([
            'aksi' => $aksi,
            'subjek_type' => $model::class,
            'subjek_id' => is_numeric($model->getKey()) ? $model->getKey() : null,
            'keterangan' => $this->judul($model),
            'perubahan' => $perubahan,
        ]);
    }

    /**
     * A change to a user's roles, written as a change to the user.
     *
     * @param  list<string>  $lama
     * @param  list<string>  $baru
     */
    public function catatPeran(User $user, array $lama, array $baru): void
    {
        $this->tulis([
            'aksi' => 'diubah',
            'subjek_type' => User::class,
            'subjek_id' => $user->id,
            'keterangan' => $user->name,
            'perubahan' => ['lama' => ['peran' => implode(', ', $lama)], 'baru' => ['peran' => implode(', ', $baru)]],
        ]);
    }

    public function catat(string $aksi, ?User $user = null, ?string $keterangan = null): void
    {
        $this->tulis(['aksi' => $aksi, 'keterangan' => $keterangan], $user);
    }

    /**
     * @param  array<string, mixed>  $baris
     */
    private function tulis(array $baris, ?User $user = null): void
    {
        $request = app()->bound('request') ? request() : null;

        try {
            LogAktivitas::create($baris + [
                'user_id' => $user?->id ?? Auth::id(),
                'ip' => $request?->ip(),
                'user_agent' => $request ? Str::limit((string) $request->userAgent(), 250, '') : null,
                'created_at' => now(),
            ]);
        } catch (QueryException $e) {
            Log::warning('Log aktivitas tidak tersimpan: '.$e->getMessage());
        }
    }

    /**
     * Old and new value of each changed column, or null when only bookkeeping changed.
     *
     * @return array{lama: array<string, mixed>, baru: array<string, mixed>}|null
     */
    private function perubahan(Model $model): ?array
    {
        $baru = array_diff_key($model->getChanges(), array_flip(self::ABAIKAN));
        if ($baru === []) {
            return null;
        }
        $lama = array_intersect_key($model->getOriginal(), $baru);

        return ['lama' => $this->bersihkan($model, $lama), 'baru' => $this->bersihkan($model, $baru)];
    }

    /**
     * @param  array<string, mixed>  $nilai
     * @return array<string, mixed>
     */
    private function bersihkan(Model $model, array $nilai): array
    {
        $tersembunyi = $model->getHidden();
        $rahasiaPengaturan = $model instanceof Pengaturan && Str::contains((string) $model->kunci, self::RAHASIA);

        $hasil = [];
        foreach (array_diff_key($nilai, array_flip(self::ABAIKAN)) as $kolom => $isi) {
            if (in_array($kolom, $tersembunyi, true) || Str::contains($kolom, self::RAHASIA) || ($rahasiaPengaturan && $kolom === 'nilai')) {
                $hasil[$kolom] = '(disembunyikan)';

                continue;
            }
            if ($isi instanceof \BackedEnum) {
                $isi = $isi->value;
            } elseif ($isi instanceof \DateTimeInterface) {
                $isi = $isi->format('Y-m-d H:i:s');
            } elseif (! is_scalar($isi) && $isi !== null) {
                $isi = json_encode($isi);
            }
            $hasil[$kolom] = is_string($isi) ? Str::limit($isi, self::PANJANG_MAKS) : $isi;
        }

        return $hasil;
    }

    /** A readable name for the record: its title, name or key, whichever it has. */
    private function judul(Model $model): ?string
    {
        foreach (['judul', 'nama', 'name', 'nama_mitra', 'kunci', 'email', 'kode'] as $kolom) {
            $isi = $model->getAttribute($kolom);
            if (is_string($isi) && $isi !== '') {
                return Str::limit($isi, 200);
            }
        }

        return null;
    }
}
