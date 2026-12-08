<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Integrasi SINTA</h2>
    </x-slot>

    <div class="py-6">
        <div class="max-w-3xl space-y-6 px-4 sm:px-6 lg:px-8">
            <x-pesan />

            <x-kartu judul="Status" ikon="activity">
                @if ($aktif)
                    <p class="text-sm text-gray-700">Akun API terisi. Sinkron metrik dosen memakai <strong>API resmi SINTA</strong>.</p>
                @else
                    <p class="text-sm text-gray-700">Akun API belum lengkap. Sinkron metrik dosen membaca <strong>halaman profil publik SINTA</strong> (paling sering sebulan sekali per dosen), dan dosen tetap bisa menempel teks profilnya atau mengisi manual.</p>
                @endif
                <form method="POST" action="{{ route('sistem.sinta.uji') }}" class="mt-4">
                    @csrf
                    <x-secondary-button type="submit" ikon="zap">Uji koneksi</x-secondary-button>
                </form>
            </x-kartu>

            <x-kartu judul="Akun API SINTA" ikon="key">
                <p class="text-sm text-gray-600">Diisi dengan akun dari tim SINTA (API V3). Biasanya tim SINTA juga meminta alamat IP server didaftarkan. Isian yang kosong memakai nilai SINTA_API_* di berkas .env server bila ada.</p>
                <form method="POST" action="{{ route('sistem.sinta.update') }}" class="mt-4 grid gap-4 sm:grid-cols-2">
                    @csrf
                    @method('PUT')
                    <div class="sm:col-span-2">
                        <x-input-label for="url" value="Alamat API" ikon="link" />
                        <x-text-input id="url" name="url" class="mt-1 block w-full" :value="old('url', $tersimpan[\App\Services\Sinta::PENGATURAN_API['url']] ?? '')" :placeholder="$bawaanUrl" />
                        <x-input-error :messages="$errors->get('url')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="env" value="Lingkungan" ikon="server" />
                        <x-select-input id="env" name="env" class="mt-1 block w-full">
                            <option value="">Bawaan ({{ $bawaanEnv }})</option>
                            @foreach (['prod' => 'prod (produksi)', 'dev' => 'dev (uji coba)'] as $nilai => $label)
                                <option value="{{ $nilai }}" @selected(old('env', $tersimpan[\App\Services\Sinta::PENGATURAN_API['env']] ?? '') === $nilai)>{{ $label }}</option>
                            @endforeach
                        </x-select-input>
                    </div>
                    <div>
                        <x-input-label for="uniq" value="Kode unik (uniq)" ikon="hash" />
                        <x-text-input id="uniq" name="uniq" class="mt-1 block w-full" :value="old('uniq', $tersimpan[\App\Services\Sinta::PENGATURAN_API['uniq']] ?? '')" autocomplete="off" />
                    </div>
                    <div>
                        <x-input-label for="username" value="Nama pengguna" ikon="user" />
                        <x-text-input id="username" name="username" class="mt-1 block w-full" :value="old('username', $tersimpan[\App\Services\Sinta::PENGATURAN_API['username']] ?? '')" autocomplete="off" />
                    </div>
                    <div>
                        <x-input-label for="password" value="Kata sandi" ikon="lock" />
                        <x-text-input id="password" name="password" type="password" class="mt-1 block w-full" autocomplete="new-password" :placeholder="$adaPassword ? 'Tersimpan; kosongkan bila tidak diganti' : ''" />
                        @if ($tersimpan[\App\Services\Sinta::PENGATURAN_API['password']] ?? null)
                            <label class="mt-2 inline-flex items-center gap-2 text-sm text-gray-700">
                                <input type="checkbox" name="hapus_password" value="1" class="rounded border-gray-300"> Hapus kata sandi tersimpan
                            </label>
                        @endif
                    </div>
                    <p class="text-xs text-gray-500 sm:col-span-2">Kata sandi disimpan terenkripsi dan tidak pernah ditampilkan kembali.</p>
                    <div class="sm:col-span-2"><x-primary-button ikon="save">Simpan</x-primary-button></div>
                </form>
            </x-kartu>
        </div>
    </div>
</x-app-layout>
