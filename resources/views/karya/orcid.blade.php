@php use App\Services\ImporPublikasi; @endphp
<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Impor Publikasi dari ORCID</h2>
        <p class="mt-1 text-sm text-gray-600"><a href="{{ route('karya.publikasi.index') }}" class="text-indigo-700 hover:underline">Kembali ke daftar</a></p>
    </x-slot>

    <div class="py-6">
        <div class="px-4 sm:px-6 lg:px-8">
            <x-pesan />
            <x-kartu>
                @if (! $dosen?->orcid)
                    <p class="text-sm text-gray-600">Isi ORCID Anda dulu di <a href="{{ route('profil-dosen.edit') }}" class="text-indigo-700 hover:underline">Profil Dosen</a>, lalu kembali ke halaman ini.</p>
                @elseif ($galat)
                    <p class="text-sm text-red-700" role="alert">{{ $galat }}</p>
                @elseif ($karya->isEmpty())
                    <p class="text-sm text-gray-600">Belum ada karya yang terbuka untuk umum di ORCID {{ $dosen->orcid }}.</p>
                @else
                    <p class="mb-4 text-sm text-gray-600">
                        Karya publik di ORCID <a href="https://orcid.org/{{ $dosen->orcid }}" target="_blank" rel="noopener" class="text-indigo-700 hover:underline">{{ $dosen->orcid }}</a>.
                        Karya ber-DOI dilengkapi dari Crossref, termasuk daftar penulisnya. Jurnal dan prosiding tercatat sebagai nasional: ubah bila internasional, lalu isi peringkatnya.
                        Pilih paling banyak {{ ImporPublikasi::MAKS_SEKALI_IMPOR }} karya sekali impor.
                    </p>
                    <form method="POST" action="{{ route('karya.publikasi.orcid.impor') }}">
                        @csrf
                        <div class="overflow-x-auto">
                            <table class="min-w-full text-sm">
                                <thead><tr class="text-left text-gray-500 border-b"><th class="py-2 pe-4"><span class="sr-only">Pilih</span></th><th class="py-2 pe-4 font-medium">Judul</th><th class="py-2 pe-4 font-medium">Jenis</th><th class="py-2 pe-4 font-medium">Tahun</th><th class="py-2 pe-4 font-medium">Keterangan</th></tr></thead>
                                <tbody>
                                    @foreach ($karya as $k)
                                        @php($bisa = ! $k['sudah_ada'] && $k['jenis'] && $k['tahun'])
                                        <tr class="border-b border-gray-100 last:border-0 align-top {{ $bisa ? '' : 'text-gray-500' }}">
                                            <td class="py-2 pe-4">
                                                <input type="checkbox" name="kode[]" value="{{ $k['kode'] }}" @checked($bisa && in_array($k['kode'], old('kode', []), true)) @disabled(! $bisa)
                                                       class="rounded border-gray-300" aria-label="Pilih {{ $k['judul'] }}">
                                            </td>
                                            <td class="py-2 pe-4">
                                                <p class="font-medium">{{ $k['judul'] }}</p>
                                                <p class="text-gray-500">{{ collect([$k['wadah'], $k['doi'] ? 'DOI '.$k['doi'] : null])->filter()->join(' · ') }}</p>
                                            </td>
                                            <td class="py-2 pe-4">{{ $k['nama_jenis'] }}</td>
                                            <td class="py-2 pe-4">{{ $k['tahun'] ?? '-' }}</td>
                                            <td class="py-2 pe-4">
                                                @if ($k['sudah_ada']) Sudah tercatat
                                                @elseif (! $k['jenis']) Jenis tidak didukung
                                                @elseif (! $k['tahun']) Tahun tidak ada di ORCID
                                                @else Bisa diimpor
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <x-primary-button class="mt-4" ikon="download">Impor yang dipilih</x-primary-button>
                    </form>
                @endif
            </x-kartu>
        </div>
    </div>
</x-app-layout>
