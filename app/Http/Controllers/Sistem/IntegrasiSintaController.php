<?php

namespace App\Http\Controllers\Sistem;

use App\Http\Controllers\Controller;
use App\Models\Pengaturan;
use App\Services\Sinta;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\View\View;
use RuntimeException;

/**
 * The system admin fills in the API account the SINTA team issued the campus,
 * and checks that it logs in. Until then syncing reads the public profile page.
 */
class IntegrasiSintaController extends Controller
{
    public function edit(): View
    {
        $tersimpan = Pengaturan::whereIn('kunci', Sinta::PENGATURAN_API)->pluck('nilai', 'kunci');

        return view('sistem.sinta.edit', [
            'api' => Sinta::api(),
            'tersimpan' => $tersimpan,
            'aktif' => Sinta::aktif(),
            'bawaanUrl' => config('services.sinta.api.url'),
            'bawaanEnv' => config('services.sinta.api.env'),
            'adaPassword' => filled(Sinta::api()['password']),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'url' => ['nullable', 'url:http,https', 'max:255'],
            'env' => ['nullable', 'in:prod,dev'],
            'uniq' => ['nullable', 'string', 'max:255'],
            'username' => ['nullable', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'max:255'],
            'hapus_password' => ['boolean'],
        ], [], ['uniq' => 'kode unik', 'username' => 'nama pengguna', 'password' => 'kata sandi']);

        foreach (['url', 'env', 'uniq', 'username'] as $bagian) {
            Pengaturan::simpan(Sinta::PENGATURAN_API[$bagian], $data[$bagian] ?? null, $request->user());
        }
        // An empty password field keeps the saved one; it is never shown back.
        if ($request->boolean('hapus_password')) {
            Pengaturan::simpan(Sinta::PENGATURAN_API['password'], null, $request->user());
        } elseif (filled($data['password'] ?? null)) {
            Pengaturan::simpan(Sinta::PENGATURAN_API['password'], Crypt::encryptString($data['password']), $request->user());
        }

        return redirect()->route('sistem.sinta.edit')->with('status', 'Pengaturan API SINTA disimpan.');
    }

    public function uji(Sinta $sinta): RedirectResponse
    {
        try {
            $sinta->ujiKoneksi();
        } catch (RuntimeException $e) {
            return redirect()->route('sistem.sinta.edit')->withErrors(['uji' => 'Uji koneksi gagal: '.$e->getMessage()]);
        }

        return redirect()->route('sistem.sinta.edit')->with('status', 'Uji koneksi berhasil: aplikasi bisa masuk ke API SINTA.');
    }
}
