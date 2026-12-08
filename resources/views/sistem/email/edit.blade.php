<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Pengaturan Email</h2>
    </x-slot>

    <div class="py-6">
        <div class="max-w-3xl space-y-6 px-4 sm:px-6 lg:px-8">
            <x-pesan />

            <x-kartu judul="Status" ikon="activity">
                <dl class="grid gap-2 text-sm text-gray-700 sm:grid-cols-[12rem_1fr]">
                    <dt class="text-gray-500">Server email</dt>
                    <dd>
                        @if ($mailer === 'smtp')
                            {{ config('mail.mailers.smtp.host') }}:{{ config('mail.mailers.smtp.port') }}
                            <span class="text-gray-500">({{ $dariAplikasi ? 'diatur di halaman ini' : 'dari berkas .env server' }})</span>
                        @else
                            <strong>Belum diatur.</strong> Email tidak dikirim, hanya ditulis ke log server (mode "{{ $mailer }}"). Isi host SMTP di bawah.
                        @endif
                    </dd>
                    <dt class="text-gray-500">Pengirim</dt>
                    <dd>{{ config('mail.from.name') }} &lt;{{ config('mail.from.address') }}&gt;</dd>
                    <dt class="text-gray-500">Notifikasi lewat email</dt>
                    <dd>{{ $notifikasi ? 'Aktif' : 'Tidak aktif (notifikasi hanya tampil di aplikasi)' }}</dd>
                </dl>
                <p class="mt-3 text-xs text-gray-500">Email verifikasi pendaftaran dan reset kata sandi selalu dikirim lewat server ini, apa pun pilihan notifikasi.</p>
            </x-kartu>

            <x-kartu judul="Server email (SMTP)" ikon="mail">
                <p class="text-sm text-gray-600">Isi dengan akun email yang dipakai aplikasi untuk mengirim, misalnya email LPPM di server kampus atau Google Workspace. Untuk Gmail atau Google Workspace: host <code>smtp.gmail.com</code>, port 587, STARTTLS, dan kata sandi berupa <em>sandi aplikasi</em> (App Password) 16 huruf dari pengaturan keamanan akun Google, bukan kata sandi login biasa. Isian yang kosong memakai nilai MAIL_* di berkas .env server bila ada.</p>
                <form method="POST" action="{{ route('sistem.email.update') }}" class="mt-4 grid gap-4 sm:grid-cols-2">
                    @csrf
                    @method('PUT')
                    <div class="sm:col-span-2">
                        <x-input-label for="host" value="Host SMTP" ikon="server" />
                        <x-text-input id="host" name="host" class="mt-1 block w-full" :value="old('host', $tersimpan['host'])" placeholder="smtp.kampus.ac.id" autocomplete="off" />
                        <x-input-error :messages="$errors->get('host')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="port" value="Port" ikon="hash" />
                        <x-text-input id="port" name="port" type="number" min="1" max="65535" class="mt-1 block w-full" :value="old('port', $tersimpan['port'])" placeholder="587" />
                        <x-input-error :messages="$errors->get('port')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="enkripsi" value="Enkripsi" ikon="shield" />
                        <x-select-input id="enkripsi" name="enkripsi" class="mt-1 block w-full">
                            <option value="">Otomatis menurut port</option>
                            @foreach (\App\Services\PengaturanEmail::ENKRIPSI as $nilai => $label)
                                <option value="{{ $nilai }}" @selected(old('enkripsi', $tersimpan['enkripsi']) === $nilai)>{{ $label }}</option>
                            @endforeach
                        </x-select-input>
                    </div>
                    <div>
                        <x-input-label for="username" value="Nama pengguna (akun email)" ikon="user" />
                        <x-text-input id="username" name="username" class="mt-1 block w-full" :value="old('username', $tersimpan['username'])" placeholder="lppm@kampus.ac.id" autocomplete="off" />
                        <x-input-error :messages="$errors->get('username')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="password" value="Kata sandi / sandi aplikasi" ikon="lock" />
                        <x-text-input id="password" name="password" type="password" class="mt-1 block w-full" autocomplete="new-password" :placeholder="$tersimpan['password'] ? 'Tersimpan; kosongkan bila tidak diganti' : ''" />
                        @if ($tersimpan['password'])
                            <label class="mt-2 inline-flex items-center gap-2 text-sm text-gray-700">
                                <input type="checkbox" name="hapus_password" value="1" class="rounded border-gray-300"> Hapus kata sandi tersimpan
                            </label>
                        @endif
                    </div>
                    <div>
                        <x-input-label for="dari_alamat" value="Alamat pengirim" ikon="at-sign" />
                        <x-text-input id="dari_alamat" name="dari_alamat" type="email" class="mt-1 block w-full" :value="old('dari_alamat', $tersimpan['dari_alamat'])" :placeholder="$bawaan['dari_alamat']" />
                        <x-input-error :messages="$errors->get('dari_alamat')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="dari_nama" value="Nama pengirim" ikon="type" />
                        <x-text-input id="dari_nama" name="dari_nama" class="mt-1 block w-full" :value="old('dari_nama', $tersimpan['dari_nama'])" :placeholder="$bawaan['dari_nama']" />
                    </div>
                    <p class="text-xs text-gray-500 sm:col-span-2">Banyak server (termasuk Gmail) hanya mengizinkan alamat pengirim yang sama dengan akun email di atas. Kata sandi disimpan terenkripsi dan tidak pernah ditampilkan kembali.</p>
                    <label class="flex items-start gap-2 text-sm text-gray-700 sm:col-span-2">
                        <input type="hidden" name="notifikasi" value="0">
                        <input type="checkbox" name="notifikasi" value="1" @checked(old('notifikasi', $tersimpan['notifikasi'] !== null ? $tersimpan['notifikasi'] === '1' : $bawaan['notifikasi'])) class="mt-0.5 rounded border-gray-300">
                        <span>Kirim juga notifikasi alur (proposal, review, pengumuman, dan lainnya) lewat email. Notifikasi di aplikasi tetap tampil.</span>
                    </label>
                    <div class="sm:col-span-2"><x-primary-button ikon="save">Simpan</x-primary-button></div>
                </form>
            </x-kartu>

            <x-kartu judul="Uji kirim email" ikon="send">
                <p class="text-sm text-gray-600">Simpan pengaturan dulu, lalu kirim email uji untuk memastikan server dan akun email benar.</p>
                <form method="POST" action="{{ route('sistem.email.uji') }}" class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-end">
                    @csrf
                    <div class="flex-1">
                        <x-input-label for="tujuan" value="Kirim ke" ikon="mail" />
                        <x-text-input id="tujuan" name="tujuan" type="email" class="mt-1 block w-full" :value="old('tujuan', $tujuanUji)" required />
                        <x-input-error :messages="$errors->get('tujuan')" class="mt-1" />
                    </div>
                    <x-secondary-button type="submit" ikon="send">Kirim email uji</x-secondary-button>
                </form>
            </x-kartu>
        </div>
    </div>
</x-app-layout>
