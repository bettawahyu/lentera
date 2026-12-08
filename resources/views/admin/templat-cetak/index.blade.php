@php use App\Services\Cetak\DokumenCetak; @endphp
<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Templat Cetak</h2>
    </x-slot>

    <div class="py-6">
        <div class="max-w-5xl space-y-6 px-4 sm:px-6 lg:px-8">
            <x-pesan />
            <x-kartu ikon="printer" judul="Dokumen yang dicetak">
                <p class="mb-4 text-sm text-gray-600">Ubah isi tiap dokumen di editor. Kata dalam kurung kurawal ganda, misalnya <code>@{{judul}}</code>, diisi otomatis dari data proposal saat dicetak. Dokumen yang belum diubah memakai templat bawaan.</p>
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead><tr class="text-left text-gray-500 border-b"><th class="py-2 pe-4 font-medium">Dokumen</th><th class="py-2 pe-4 font-medium">Dicetak</th><th class="py-2 pe-4 font-medium">Templat</th><th></th></tr></thead>
                        <tbody>
                            @foreach (DokumenCetak::JENIS as $kode => $j)
                                <tr class="border-b border-gray-100 last:border-0 align-top">
                                    <td class="py-2 pe-4 font-medium">{{ $j['nama'] }}</td>
                                    <td class="py-2 pe-4 text-gray-600">{{ $j['keterangan'] }}</td>
                                    <td class="py-2 pe-4 text-gray-600">
                                        @if ($t = $templat->get($kode))
                                            Diubah {{ $t->updated_at->translatedFormat('j F Y') }}{{ $t->pengubah ? ' oleh '.$t->pengubah->name : '' }}
                                        @else
                                            Bawaan
                                        @endif
                                    </td>
                                    <td class="py-2 text-end"><x-tombol-tautan :href="route('admin.templat-cetak.edit', $kode)" ikon="edit-2" varian="kedua">Ubah</x-tombol-tautan></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-kartu>

            <x-kartu ikon="award" judul="Kop surat dan penanda tangan">
                <p class="mb-4 text-sm text-gray-600">Dipakai semua dokumen. Logo dan nama institusi diambil dari menu Identitas Aplikasi.</p>
                <form method="POST" action="{{ route('admin.templat-cetak.pengaturan') }}" class="grid gap-4 sm:grid-cols-2">
                    @csrf
                    @method('PUT')
                    @foreach (DokumenCetak::PENGATURAN as $kunci => $label)
                        @php($nama = str_replace('.', '__', $kunci))
                        <div>
                            <x-input-label :for="$nama" :value="$label" />
                            <x-text-input :id="$nama" :name="$nama" class="mt-1 block w-full" :value="old($nama, $pengaturan[$kunci])" />
                        </div>
                    @endforeach
                    <div class="sm:col-span-2"><x-primary-button ikon="save">Simpan</x-primary-button></div>
                </form>
            </x-kartu>
        </div>
    </div>
</x-app-layout>
