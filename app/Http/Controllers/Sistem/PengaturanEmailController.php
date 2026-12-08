<?php

namespace App\Http\Controllers\Sistem;

use App\Http\Controllers\Controller;
use App\Services\PengaturanEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

/**
 * The system admin sets the campus mail server and the sender here instead of
 * MAIL_* in .env, and sends a test email to check it.
 */
class PengaturanEmailController extends Controller
{
    public function edit(Request $request, PengaturanEmail $email): View
    {
        return view('sistem.email.edit', [
            'tersimpan' => $email->tersimpan(),
            'bawaan' => $email->bawaan(),
            'dariAplikasi' => $email->dariAplikasi(),
            'adaPassword' => $email->adaPassword(),
            'mailer' => config('mail.default'),
            'notifikasi' => (bool) config('sisfotabmas.notifikasi_email'),
            'tujuanUji' => $request->user()->email,
        ]);
    }

    public function update(Request $request, PengaturanEmail $email): RedirectResponse
    {
        $data = $request->validate([
            'host' => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9.\-]+$/'],
            'port' => ['nullable', 'integer', 'between:1,65535'],
            'enkripsi' => ['nullable', Rule::in(array_keys(PengaturanEmail::ENKRIPSI))],
            'username' => ['nullable', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'max:255'],
            'hapus_password' => ['boolean'],
            'dari_alamat' => ['nullable', 'email', 'max:255'],
            'dari_nama' => ['nullable', 'string', 'max:255'],
            'notifikasi' => ['boolean'],
        ], [
            'host.regex' => 'Host SMTP cukup nama server, misalnya smtp.gmail.com, tanpa http:// atau garis miring.',
        ], [
            'host' => 'host SMTP', 'username' => 'nama pengguna', 'password' => 'kata sandi',
            'dari_alamat' => 'alamat pengirim', 'dari_nama' => 'nama pengirim',
        ]);

        $email->simpan($data + [
            'hapus_password' => $request->boolean('hapus_password'),
            'notifikasi' => $request->boolean('notifikasi'),
        ], $request->user());

        return redirect()->route('sistem.email.edit')->with('status', 'Pengaturan email disimpan.');
    }

    public function uji(Request $request): RedirectResponse
    {
        $data = $request->validate(['tujuan' => ['required', 'email', 'max:255']], [], ['tujuan' => 'alamat tujuan']);

        try {
            Mail::raw(
                'Email ini dikirim dari halaman Sistem > Email di '.config('app.name').' untuk menguji pengaturan email. '
                .'Bila email ini sampai, pengaturan sudah benar.',
                fn (Message $pesan) => $pesan->to($data['tujuan'])->subject('Uji kirim email '.config('app.name')),
            );
        } catch (Throwable $e) {
            Log::warning('Uji kirim email gagal', ['galat' => $e->getMessage()]);

            return redirect()->route('sistem.email.edit')->withInput()
                ->withErrors(['uji' => 'Uji kirim gagal: '.Str::limit($e->getMessage(), 300)]);
        }

        $catatan = config('mail.default') === 'smtp' ? '' : ' Pengiriman masih memakai mode "'.config('mail.default').'", jadi email tidak benar-benar dikirim. Isi host SMTP agar terkirim.';

        return redirect()->route('sistem.email.edit')
            ->with('status', 'Email uji diserahkan ke server email untuk '.$data['tujuan'].'. Periksa kotak masuk (dan folder spam).'.$catatan);
    }
}
