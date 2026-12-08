<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Pencadangan</h2>
    </x-slot>

    <div class="py-6">
        <div class="max-w-5xl space-y-6 px-4 sm:px-6 lg:px-8">
            <x-pesan />
            @unless ($zipAda)
                <div class="rounded-md border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">Ekstensi PHP <strong>zip</strong> belum aktif di server, jadi cadangan belum bisa dibuat. Minta penyedia hosting mengaktifkannya (biasanya lewat menu "Select PHP Version" di cPanel).</div>
            @endunless

            <x-kartu judul="Cadangan otomatis" ikon="clock">
                <p class="text-sm text-gray-600">Cadangan otomatis dibuat setiap beberapa hari, dihitung dari cadangan otomatis terakhir, setelah jam yang dipilih. Yang disimpan hanya {{ \App\Services\Pencadangan::SIMPAN_OTOMATIS }} cadangan otomatis terbaru. Cadangan dari tombol <em>Cadangkan sekarang</em> tidak ikut dihapus otomatis.</p>
                <form method="POST" action="{{ route('sistem.pencadangan.update') }}" class="mt-4 grid gap-4 sm:grid-cols-2">
                    @csrf
                    @method('PUT')
                    <label class="flex items-center gap-2 text-sm text-gray-800 sm:col-span-2">
                        <input type="checkbox" name="aktif" value="1" @checked(old('aktif', $cadangan->aktif())) class="rounded border-gray-300"> Aktifkan pencadangan otomatis
                    </label>
                    <div>
                        <x-input-label for="tiap_hari" value="Setiap berapa hari" ikon="repeat" />
                        <x-text-input id="tiap_hari" name="tiap_hari" type="number" min="1" max="30" class="mt-1 block w-full" :value="old('tiap_hari', $cadangan->tiapHari())" required />
                    </div>
                    <div>
                        <x-input-label for="jam" value="Mulai pukul" ikon="clock" />
                        <x-text-input id="jam" name="jam" type="time" class="mt-1 block w-full" :value="old('jam', $cadangan->jam())" required />
                    </div>
                    <label class="flex items-start gap-2 text-sm text-gray-800 sm:col-span-2">
                        <input type="checkbox" name="sertakan_berkas" value="1" @checked(old('sertakan_berkas', $cadangan->sertakanBerkas())) class="mt-0.5 rounded border-gray-300">
                        <span>Sertakan berkas unggahan (proposal, laporan, foto). Ukuran cadangan bisa jauh lebih besar; pastikan kuota disk hosting cukup.</span>
                    </label>
                    <fieldset class="sm:col-span-2">
                        <legend class="text-sm font-medium text-gray-700">Pemicu pencadangan dan pengingat</legend>
                        @foreach (\App\Services\TugasBerkala::PEMICU as $kode => $label)
                            <label class="mt-2 flex items-start gap-2 text-sm text-gray-800">
                                <input type="radio" name="pemicu" value="{{ $kode }}" @checked(old('pemicu', $pemicu) === $kode) class="mt-0.5 border-gray-300">
                                <span>{{ $label }}</span>
                            </label>
                        @endforeach
                        <p class="mt-2 text-xs text-gray-600">
                            Kunjungan: setelah jamnya lewat, pengunjung pertama yang membuka aplikasi memicu tugas di latar belakang, sesudah halamannya selesai dikirim.
                            Cron: tambahkan baris ini di crontab server, lalu pilih Cron.
                        </p>
                        <pre class="mt-1 overflow-x-auto rounded bg-gray-100 p-2 text-xs">* * * * * cd {{ base_path() }} && php artisan schedule:run >> /dev/null 2>&1</pre>
                        <p class="mt-1 text-xs {{ $pemicu === 'cron' && ! $cronHidup ? 'text-amber-700' : 'text-gray-600' }}">
                            Cron terakhir berjalan: {{ $cronTerakhir?->translatedFormat('d M Y H:i') ?? 'belum terdeteksi' }}.
                            @if ($pemicu === 'cron' && ! $cronHidup) Selama cron belum berjalan, kunjungan pengguna tetap memicu tugas agar tidak terlewat. @endif
                        </p>
                    </fieldset>
                    <div class="sm:col-span-2"><x-primary-button ikon="save">Simpan pengaturan</x-primary-button></div>
                </form>
            </x-kartu>

            <x-kartu judul="Cadangan di server" ikon="hard-drive">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <p class="text-sm text-gray-600">Hasil terakhir: {{ $hasilTerakhir ?? 'belum pernah' }}</p>
                    <form method="POST" action="{{ route('sistem.pencadangan.store') }}">
                        @csrf
                        <x-secondary-button type="submit" ikon="download-cloud" :disabled="! $zipAda">Cadangkan sekarang</x-secondary-button>
                    </form>
                </div>
                <p class="mt-2 text-xs text-amber-700">Cadangan yang hanya ada di server ikut hilang bila server rusak. Hubungkan Google Drive di bawah, atau unduh cadangan secara berkala dan simpan di tempat lain. Berkas .env (APP_KEY) tidak ikut dicadangkan, simpan salinannya sendiri.</p>
                <p class="mt-1 text-xs text-gray-600">Terakhir disalin keluar server (diunduh atau ke Google Drive): {{ $cadangan->terakhirDisalinKeluar()?->translatedFormat('d M Y H:i') ?? 'belum pernah' }}.</p>
                @if ($daftar->isEmpty())
                    <p class="mt-4 text-sm text-gray-600">Belum ada cadangan.</p>
                @else
                    <div class="mt-4 overflow-x-auto">
                        <table class="min-w-full text-sm">
                            <thead><tr class="text-left text-gray-500 border-b"><th class="py-2 pe-4 font-medium">Berkas</th><th class="py-2 pe-4 font-medium">Waktu</th><th class="py-2 pe-4 font-medium text-end">Ukuran</th><th></th></tr></thead>
                            <tbody>
                                @foreach ($daftar as $c)
                                    <tr class="border-b border-gray-100">
                                        <td class="py-2 pe-4">{{ $c['nama'] }} <span class="text-xs text-gray-500">{{ $c['otomatis'] ? 'otomatis' : 'manual' }}</span>
                                            @if (isset($diDrive[$c['nama']]))<span class="ms-1 rounded bg-green-50 px-1.5 py-0.5 text-xs text-green-700">di Drive</span>@endif
                                        </td>
                                        <td class="py-2 pe-4">{{ $c['waktu']->translatedFormat('d M Y H:i') }}</td>
                                        <td class="py-2 pe-4 text-end">{{ \App\Services\Pencadangan::ukuran($c['ukuran']) }}</td>
                                        <td class="py-2 text-end whitespace-nowrap">
                                            @if ($drive->terhubung() && ! isset($diDrive[$c['nama']]))
                                                <form method="POST" action="{{ route('sistem.pencadangan.drive.kirim', $c['nama']) }}" class="me-3 inline">
                                                    @csrf
                                                    <button type="submit" class="text-indigo-700 hover:underline">Kirim ke Drive</button>
                                                </form>
                                            @endif
                                            <a href="{{ route('sistem.pencadangan.unduh', $c['nama']) }}" class="text-indigo-700 hover:underline">Unduh</a>
                                            <form method="POST" action="{{ route('sistem.pencadangan.destroy', $c['nama']) }}" class="ms-3 inline" onsubmit="return confirm('Hapus cadangan ini?')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="text-red-700 hover:underline">Hapus</button>
                                            </form>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-kartu>

            <x-kartu judul="Salinan ke Google Drive" ikon="upload-cloud">
                @php($statusDrive = $drive->status())
                <p class="mb-3 text-sm text-gray-700">Status:
                    <span @class(['ms-1 rounded px-2 py-0.5 text-xs font-semibold',
                        'bg-green-50 text-green-700' => $statusDrive === 'terhubung',
                        'bg-amber-50 text-amber-800' => $statusDrive === 'tidak_terhubung',
                        'bg-gray-100 text-gray-700' => $statusDrive === 'tidak_tersedia'])>{{ \App\Services\CadanganDrive::STATUS[$statusDrive] }}</span>
                    @if ($statusDrive === 'tidak_tersedia')
                        <span class="ms-1 text-xs text-gray-600">Client ID dan Client secret belum diisi; admin cukup diingatkan untuk mengunduh cadangan.</span>
                    @elseif ($statusDrive === 'tidak_terhubung')
                        <span class="ms-1 text-xs text-gray-600">Klien OAuth sudah diisi, tetapi belum ada akun Google yang terhubung.</span>
                    @endif
                </p>
                @if ($statusDrive === 'tidak_terhubung' && str_starts_with((string) $drive->hasilTerakhir(), 'gagal'))
                    <p class="mb-3 text-sm text-red-700">{{ $drive->hasilTerakhir() }}</p>
                @endif
                @if ($drive->terhubung())
                    <p class="text-sm text-gray-800">Terhubung dengan akun <strong>{{ $drive->akun() ?? 'Google' }}</strong>. Setiap cadangan baru ikut disalin ke folder <em>{{ \App\Services\CadanganDrive::NAMA_FOLDER }}</em> di Drive akun itu. Cadangan otomatis lama yang dihapus dari server juga dihapus dari Drive, jadi Drive menyimpan {{ \App\Services\Pencadangan::SIMPAN_OTOMATIS }} cadangan otomatis terbaru; salinan cadangan manual tetap ada.</p>
                    <p class="mt-2 text-sm {{ str_starts_with((string) $drive->hasilTerakhir(), 'gagal') ? 'text-red-700' : 'text-gray-600' }}">Pengiriman terakhir: {{ $drive->hasilTerakhir() ?? 'belum ada' }}</p>
                    <form method="POST" action="{{ route('sistem.pencadangan.drive.destroy') }}" class="mt-3" onsubmit="return confirm('Putuskan Google Drive? Salinan yang sudah ada di Drive tidak dihapus.')">
                        @csrf
                        @method('DELETE')
                        <x-secondary-button type="submit" ikon="x-circle">Putuskan Google Drive</x-secondary-button>
                    </form>
                @else
                    <p class="text-sm text-gray-600">Agar cadangan tetap aman bila server rusak, salin otomatis ke Google Drive kampus. Langkah sekali saja:</p>
                    <ol class="mt-2 list-decimal space-y-1 ps-5 text-sm text-gray-700">
                        <li>Di <a href="https://console.cloud.google.com/" target="_blank" rel="noopener" class="text-indigo-700 hover:underline">Google Cloud Console</a>, buat proyek, lalu aktifkan <strong>Google Drive API</strong>.</li>
                        <li>Di <em>Google Auth Platform</em>, atur layar persetujuan. Untuk akun Google Workspace kampus pilih <strong>Internal</strong>; bila <strong>External</strong>, ubah status publikasinya ke <strong>In production</strong>, karena izin aplikasi berstatus <em>Testing</em> kedaluwarsa setelah 7 hari.</li>
                        <li>Buat <em>OAuth client ID</em> jenis <strong>Web application</strong> dengan <em>Authorized redirect URI</em> berikut, lalu salin Client ID dan Client secret ke sini.</li>
                    </ol>
                    <pre class="mt-2 overflow-x-auto rounded bg-gray-100 p-2 text-xs">{{ $drive->urlKembali() }}</pre>
                    <p class="mt-2 rounded-md border border-sky-200 bg-sky-50 p-3 text-xs text-sky-900"><strong>Akun mana yang dipakai?</strong> Dengan akun Gmail pribadi, Client ID dan Client secret bisa dibuat sendiri di Google Cloud Console. Dengan akun email institusi (Google Workspace kampus), pembuatan proyek Google Cloud atau pemberian akses aplikasi biasanya diatur admin Google Workspace, jadi hubungi pihak TI/pengelola akun institusi untuk dibuatkan atau diizinkan. Cadangan tersimpan di Drive akun yang dihubungkan.</p>
                    <p class="mt-1 text-xs text-gray-600">Aplikasi hanya meminta izin <code>drive.file</code>: ia hanya bisa melihat berkas yang dibuatnya sendiri, bukan isi Drive lainnya.</p>
                @endif

                <form method="POST" action="{{ route('sistem.pencadangan.drive.update') }}" class="mt-4 grid gap-4 sm:grid-cols-2">
                    @csrf
                    @method('PUT')
                    <div>
                        <x-input-label for="client_id" value="Client ID" ikon="key" />
                        <x-text-input id="client_id" name="client_id" class="mt-1 block w-full" :value="old('client_id', $drive->clientId())" autocomplete="off" />
                    </div>
                    <div>
                        <x-input-label for="client_secret" value="Client secret" ikon="lock" />
                        <x-text-input id="client_secret" name="client_secret" type="password" class="mt-1 block w-full" autocomplete="new-password"
                            :placeholder="$drive->siap() ? 'Tersimpan; kosongkan bila tidak diganti' : ''" />
                    </div>
                    <div class="flex flex-wrap items-center gap-3 sm:col-span-2">
                        <x-primary-button ikon="save">Simpan klien</x-primary-button>
                        @if ($drive->siap() && ! $drive->terhubung())
                            <a href="{{ route('sistem.pencadangan.drive.hubungkan') }}" class="inline-flex items-center gap-2 rounded-md border border-indigo-600 px-4 py-2 text-sm font-semibold text-indigo-700 hover:bg-indigo-50">
                                <x-ikon nama="link" class="h-4 w-4" /> Hubungkan akun Google
                            </a>
                        @endif
                    </div>
                </form>
            </x-kartu>

            <x-kartu judul="Tugas berkala" ikon="activity">
                <p class="text-sm text-gray-600">Pengingat, notifikasi pengumuman, pembersihan log, dan pencadangan dijalankan dengan pemicu yang dipilih di atas. Tiap tugas tercatat waktu terakhirnya, jadi tetap berjalan sekali per periode.</p>
                <table class="mt-3 min-w-full text-sm">
                    <thead><tr class="text-left text-gray-500 border-b"><th class="py-2 pe-4 font-medium">Tugas</th><th class="py-2 pe-4 font-medium">Terakhir jalan</th><th class="py-2 pe-4 font-medium">Hasil</th></tr></thead>
                    <tbody>
                        @foreach ($tugas as $t)
                            <tr class="border-b border-gray-100">
                                <td class="py-2 pe-4">{{ $t['label'] }}</td>
                                <td class="py-2 pe-4">{{ $t['terakhir']?->translatedFormat('d M Y H:i') ?? 'belum pernah' }}</td>
                                <td class="py-2 pe-4">{{ $t['hasil'] ?? '-' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </x-kartu>
        </div>
    </div>
</x-app-layout>
