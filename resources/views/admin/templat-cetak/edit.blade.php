@php use App\Models\TemplatCetak; @endphp
<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Templat {{ $jenis['nama'] }}</h2>
        <p class="mt-1 text-sm text-gray-600"><a href="{{ route('admin.templat-cetak.index') }}" class="text-indigo-700 hover:underline">Kembali ke daftar templat</a></p>
    </x-slot>

    <div class="py-6">
        <div class="px-4 sm:px-6 lg:px-8">
            <x-pesan />
            <form method="POST" action="{{ route('admin.templat-cetak.update', $kode) }}" data-editor-templat class="grid gap-6 lg:grid-cols-3">
                @csrf
                @method('PUT')
                <div class="space-y-4 lg:col-span-2">
                    <x-kartu>
                        <div class="mb-4 grid gap-4 sm:grid-cols-2">
                            <div>
                                <x-input-label for="ukuran_kertas" value="Ukuran kertas" ikon="file" />
                                <x-select-input id="ukuran_kertas" name="ukuran_kertas" class="mt-1 block w-full">
                                    @foreach (TemplatCetak::UKURAN as $k => $v)
                                        <option value="{{ $k }}" @selected(old('ukuran_kertas', $templat->ukuran_kertas) === $k)>{{ $v }}</option>
                                    @endforeach
                                </x-select-input>
                            </div>
                            <div>
                                <x-input-label for="orientasi" value="Orientasi" ikon="rotate-cw" />
                                <x-select-input id="orientasi" name="orientasi" class="mt-1 block w-full">
                                    @foreach (TemplatCetak::ORIENTASI as $k => $v)
                                        <option value="{{ $k }}" @selected(old('orientasi', $templat->orientasi) === $k)>{{ $v }}</option>
                                    @endforeach
                                </x-select-input>
                            </div>
                        </div>
                        <div data-editor-wadah class="templat-editor bg-white" style="min-height: 32rem"></div>
                        <textarea name="isi" data-editor-isi class="hidden" aria-label="Isi templat">{{ old('isi', $templat->isi) }}</textarea>
                        <noscript><p class="mt-2 text-sm text-red-700">Editor membutuhkan JavaScript.</p></noscript>
                    </x-kartu>
                    <div class="flex flex-wrap gap-3">
                        <x-primary-button ikon="save">Simpan</x-primary-button>
                        <x-secondary-button type="submit" ikon="eye" formaction="{{ route('admin.templat-cetak.pratinjau', $kode) }}" formmethod="POST" formtarget="_blank">Pratinjau PDF</x-secondary-button>
                    </div>
                    <p class="text-sm text-gray-600">
                        {{ $adaContoh ? 'Pratinjau diisi data terbaru yang sudah bisa dicetak dokumen ini.' : 'Belum ada data yang bisa dicetak dokumen ini, jadi pratinjau menampilkan nama isian.' }}
                        Pratinjau tidak menyimpan perubahan.
                    </p>
                </div>

                <x-kartu ikon="code" judul="Isian otomatis" class="self-start">
                    <p class="mb-3 text-sm text-gray-600">Klik untuk menyisipkan di posisi kursor. Isian berawalan <em>tabel_</em> dan <em>kop_surat</em> ditaruh di baris sendiri. Tambahkan <code>|besar</code> untuk huruf kapital, misalnya <code>{{ '{'.'{' }}skema|besar{{ '}'.'}' }}</code>. Garis tabel buatan Anda hanya tampil di editor; tabel isian otomatis tetap bergaris di PDF.</p>
                    <div class="max-h-[36rem] space-y-4 overflow-y-auto text-sm">
                        @foreach ($variabel as $kelompok => $daftar)
                            <div>
                                <p class="mb-1 font-semibold text-gray-700">{{ $kelompok }}</p>
                                <ul class="space-y-1">
                                    @foreach ($daftar as $nama => $keterangan)
                                        <li>
                                            @php($tanda = '{'.'{'.$nama.'}'.'}')
                                            <button type="button" data-sisip="{{ $nama }}" class="w-full rounded px-2 py-1 text-left hover:bg-indigo-50">
                                                <code class="text-indigo-700">{{ $tanda }}</code>
                                                <span class="block text-xs text-gray-500">{{ $keterangan }}</span>
                                            </button>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @endforeach
                    </div>
                </x-kartu>
            </form>

            @if ($templat->exists)
                <form method="POST" action="{{ route('admin.templat-cetak.destroy', $kode) }}" class="mt-6" data-konfirmasi="Kembalikan templat ini ke isi bawaan? Perubahan Anda hilang.">
                    @csrf
                    @method('DELETE')
                    <x-danger-button ikon="rotate-ccw">Kembalikan ke bawaan</x-danger-button>
                </form>
            @endif
        </div>
    </div>
</x-app-layout>
