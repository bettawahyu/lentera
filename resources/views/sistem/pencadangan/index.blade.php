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
                <p class="text-sm text-gray-600">Tidak perlu cron. Setelah jamnya lewat, pengunjung pertama yang membuka aplikasi memicu pencadangan di latar belakang, sesudah halamannya selesai dikirim. Bila server punya cron yang menjalankan <code>php artisan schedule:run</code> tiap menit, cara itu juga bisa dipakai.</p>
                <form method="POST" action="{{ route('sistem.pencadangan.update') }}" class="mt-4 grid gap-4 sm:grid-cols-3">
                    @csrf
                    @method('PUT')
                    <label class="flex items-center gap-2 text-sm text-gray-800 sm:col-span-3">
                        <input type="checkbox" name="aktif" value="1" @checked(old('aktif', $cadangan->aktif())) class="rounded border-gray-300"> Aktifkan pencadangan otomatis
                    </label>
                    <div>
                        <x-input-label for="frekuensi" value="Frekuensi" ikon="repeat" />
                        <x-select-input id="frekuensi" name="frekuensi" class="mt-1 block w-full">
                            @foreach (\App\Services\Pencadangan::FREKUENSI as $kode => $label)
                                <option value="{{ $kode }}" @selected(old('frekuensi', $cadangan->frekuensi()) === $kode)>{{ $label }}</option>
                            @endforeach
                        </x-select-input>
                    </div>
                    <div>
                        <x-input-label for="jam" value="Mulai pukul" ikon="clock" />
                        <x-text-input id="jam" name="jam" type="time" class="mt-1 block w-full" :value="old('jam', $cadangan->jam())" required />
                    </div>
                    <div>
                        <x-input-label for="simpan" value="Jumlah cadangan disimpan" ikon="archive" />
                        <x-text-input id="simpan" name="simpan" type="number" min="1" max="60" class="mt-1 block w-full" :value="old('simpan', $cadangan->jumlahDisimpan())" required />
                    </div>
                    <label class="flex items-start gap-2 text-sm text-gray-800 sm:col-span-3">
                        <input type="checkbox" name="sertakan_berkas" value="1" @checked(old('sertakan_berkas', $cadangan->sertakanBerkas())) class="mt-0.5 rounded border-gray-300">
                        <span>Sertakan berkas unggahan (proposal, laporan, foto). Ukuran cadangan bisa jauh lebih besar; pastikan kuota disk hosting cukup.</span>
                    </label>
                    <div class="sm:col-span-3"><x-primary-button ikon="save">Simpan pengaturan</x-primary-button></div>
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
                <p class="mt-2 text-xs text-amber-700">Cadangan yang hanya ada di server ikut hilang bila server rusak. Unduh cadangan secara berkala dan simpan di tempat lain. Berkas .env (APP_KEY) tidak ikut dicadangkan, simpan salinannya sendiri.</p>
                @if ($daftar->isEmpty())
                    <p class="mt-4 text-sm text-gray-600">Belum ada cadangan.</p>
                @else
                    <div class="mt-4 overflow-x-auto">
                        <table class="min-w-full text-sm">
                            <thead><tr class="text-left text-gray-500 border-b"><th class="py-2 pe-4 font-medium">Berkas</th><th class="py-2 pe-4 font-medium">Waktu</th><th class="py-2 pe-4 font-medium text-end">Ukuran</th><th></th></tr></thead>
                            <tbody>
                                @foreach ($daftar as $c)
                                    <tr class="border-b border-gray-100">
                                        <td class="py-2 pe-4">{{ $c['nama'] }}</td>
                                        <td class="py-2 pe-4">{{ $c['waktu']->translatedFormat('d M Y H:i') }}</td>
                                        <td class="py-2 pe-4 text-end">{{ \App\Services\Pencadangan::ukuran($c['ukuran']) }}</td>
                                        <td class="py-2 text-end whitespace-nowrap">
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

            <x-kartu judul="Tugas berkala" ikon="activity">
                <p class="text-sm text-gray-600">Pengingat, notifikasi pengumuman, pembersihan log, dan pencadangan dijalankan dengan cara yang sama, tanpa cron.</p>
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
