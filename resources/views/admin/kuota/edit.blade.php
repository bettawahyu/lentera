<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Aturan Kuota</h2>
    </x-slot>

    <div class="py-6">
        <div class="max-w-4xl space-y-6 px-4 sm:px-6 lg:px-8">
            <x-pesan />
            <x-kartu ikon="sliders" judul="Batas keterlibatan dosen per tahun anggaran">
                <p class="text-sm text-gray-600">Dihitung dari proposal yang sudah dikirim dan belum dinyatakan tidak didanai, termasuk hibah multitahun yang masih berjalan di tahun itu. Draf tidak dihitung. Dengan 1 dan 2, dosen bisa menjadi 1 ketua dan 1 anggota, atau 2 anggota.</p>
                <form method="POST" action="{{ route('admin.kuota.update') }}" class="mt-4 grid gap-4 sm:grid-cols-2">
                    @csrf
                    @method('PUT')
                    <div>
                        <x-input-label for="maks_ketua" value="Maks. sebagai ketua" ikon="user" />
                        <x-text-input id="maks_ketua" name="maks_ketua" type="number" min="1" max="10" class="mt-1 block w-full" :value="old('maks_ketua', $maksKetua)" required />
                    </div>
                    <div>
                        <x-input-label for="maks_total" value="Maks. keterlibatan (ketua + anggota)" ikon="users" />
                        <x-text-input id="maks_total" name="maks_total" type="number" min="1" max="10" class="mt-1 block w-full" :value="old('maks_total', $maksTotal)" required />
                    </div>
                    <label class="flex items-start gap-2 text-sm text-gray-700 sm:col-span-2">
                        <input type="checkbox" name="terpisah_per_jenis" value="1" @checked(old('terpisah_per_jenis', $terpisah)) class="mt-0.5 rounded border-gray-300">
                        <span>Hitung terpisah untuk penelitian dan PkM (dosen bisa memakai kuota penelitian dan kuota PkM di tahun yang sama)</span>
                    </label>
                    <p class="text-sm text-gray-600 sm:col-span-2">Selain kuota ini, ketua yang hibahnya di suatu skema belum selesai tidak bisa mengajukan lagi di skema yang sama.</p>
                    <div class="sm:col-span-2"><x-primary-button ikon="save">Simpan</x-primary-button></div>
                </form>
            </x-kartu>

            <x-kartu ikon="alert-circle" judul="Dosen yang sudah mencapai batas">
                <form method="GET" action="{{ route('admin.kuota.edit') }}" class="mb-4 flex items-end gap-3">
                    <div>
                        <x-input-label for="tahun" value="Tahun anggaran" ikon="calendar" />
                        <x-text-input id="tahun" name="tahun" type="number" min="2000" max="2100" class="mt-1 block w-32" :value="$tahun" />
                    </div>
                    <x-secondary-button type="submit" ikon="filter">Tampilkan</x-secondary-button>
                </form>
                @if ($mencapaiBatas->isEmpty())
                    <p class="text-sm text-gray-600">Belum ada dosen yang mencapai batas di tahun {{ $tahun }}.</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-sm" data-tabel-data>
                            <thead><tr class="text-left text-gray-500 border-b"><th class="py-2 pe-4 font-medium">Dosen</th>@if ($terpisah)<th class="py-2 pe-4 font-medium">Jenis</th>@endif<th class="py-2 pe-4 font-medium text-end">Ketua</th><th class="py-2 pe-4 font-medium text-end">Anggota</th></tr></thead>
                            <tbody>
                                @foreach ($mencapaiBatas as $baris)
                                    <tr class="border-b border-gray-100">
                                        <td class="py-2 pe-4">{{ $baris['dosen']->namaLengkap() }}</td>
                                        @if ($terpisah)<td class="py-2 pe-4">{{ $baris['jenis']?->label() }}</td>@endif
                                        <td class="py-2 pe-4 text-end">{{ $baris['ketua'] }}</td>
                                        <td class="py-2 pe-4 text-end">{{ $baris['anggota'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-kartu>
        </div>
    </div>
</x-app-layout>
