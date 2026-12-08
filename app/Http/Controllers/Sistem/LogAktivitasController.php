<?php

namespace App\Http\Controllers\Sistem;

use App\Http\Controllers\Controller;
use App\Models\LogAktivitas;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The system admin reads who did what and when, newest first.
 */
class LogAktivitasController extends Controller
{
    public function index(Request $request): View
    {
        $filter = $request->validate([
            'pengguna' => ['nullable', 'string', 'max:100'],
            'aksi' => ['nullable', 'in:'.implode(',', array_keys(LogAktivitas::AKSI))],
            'jenis' => ['nullable', 'string', 'max:255'],
            'dari' => ['nullable', 'date'],
            'sampai' => ['nullable', 'date'],
        ]);
        $pengguna = trim((string) ($filter['pengguna'] ?? ''));

        return view('sistem.log-aktivitas.index', [
            'filter' => $filter,
            'daftarJenis' => LogAktivitas::query()->whereNotNull('subjek_type')->distinct()->orderBy('subjek_type')->pluck('subjek_type')
                ->mapWithKeys(fn ($k) => [$k => LogAktivitas::labelJenis($k)]),
            'log' => LogAktivitas::with('user')
                ->when($pengguna !== '', fn ($q) => $q->where(fn ($q) => $q
                    ->whereHas('user', fn ($u) => $u->where('name', 'like', "%{$pengguna}%")->orWhere('email', 'like', "%{$pengguna}%"))
                    ->orWhere('keterangan', 'like', "%{$pengguna}%")
                    ->orWhere('ip', $pengguna)))
                ->when($filter['aksi'] ?? null, fn ($q, $aksi) => $q->where('aksi', $aksi))
                ->when($filter['jenis'] ?? null, fn ($q, $jenis) => $q->where('subjek_type', $jenis))
                ->when($filter['dari'] ?? null, fn ($q, $dari) => $q->whereDate('created_at', '>=', $dari))
                ->when($filter['sampai'] ?? null, fn ($q, $sampai) => $q->whereDate('created_at', '<=', $sampai))
                ->latest('id')
                ->paginate(50)
                ->withQueryString(),
        ]);
    }
}
