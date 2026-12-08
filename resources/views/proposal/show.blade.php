@php
    use App\Enums\JenisKegiatan;
    use App\Enums\KategoriRab;
    use App\Enums\StatusProposal;
    use App\Enums\TipeAnggota;
    use App\Models\Role;

    $periode = $proposal->periode;
    $isPkm = $periode->skema->jenis_kegiatan === JenisKegiatan::Pkm;
    $user = auth()->user();
    $kategoriRab = collect(KategoriRab::cases())->reject(fn ($k) => $k === KategoriRab::Honorarium && ! $periode->honor_diizinkan);
    $catatanTerakhir = $proposal->riwayatStatus->first();
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ $proposal->judul }}</h2>
            <x-status-proposal :proposal="$proposal" />
        </div>
        <p class="mt-1 text-sm text-gray-600">{{ $periode->nama }} · {{ $periode->skema->jenis_kegiatan->label() }} · Ketua {{ $proposal->ketua->namaLengkap() }}</p>
        @include('cetak._tombol', ['subjek' => $proposal, 'kode' => ['lembar_pengesahan', 'kontrak', 'bast']])
    </x-slot>

    <div class="py-6">
        <div class="max-w-5xl px-4 sm:px-6 lg:px-8 space-y-6">
            <x-pesan />

            @if ($proposal->status === StatusProposal::Dikembalikan)
                <div class="rounded-md bg-yellow-50 p-4 text-sm text-yellow-800">
                    Dikembalikan oleh LPPM untuk diperbaiki paling lambat {{ $proposal->batas_perbaikan_at?->translatedFormat('d M Y H:i') }}.
                    @if ($catatanTerakhir?->catatan)
                        <br>Catatan: {{ $catatanTerakhir->catatan }}
                    @endif
                </div>
            @endif

            @if ($bisaDiubah)
                <x-kartu ikon="check-square" judul="Kelengkapan sebelum dikirim">
                    @if ($kekurangan === [])
                        <p class="text-sm text-green-700">Semua syarat terpenuhi.</p>
                    @else
                        <ul class="list-disc ps-5 text-sm text-gray-700 space-y-1">
                            @foreach ($kekurangan as $item)
                                <li>{{ $item }}</li>
                            @endforeach
                        </ul>
                    @endif
                    <div class="mt-4 flex flex-wrap gap-3">
                        <form method="POST" action="{{ route('proposal.kirim', $proposal) }}">
                            @csrf
                            <x-primary-button :disabled="$kekurangan !== []" class="disabled:opacity-50" ikon="send">
                                {{ $proposal->status === StatusProposal::Dikembalikan ? 'Kirim perbaikan ke LPPM' : 'Kirim untuk pengesahan' }}
                            </x-primary-button>
                        </form>
                        @can('delete', $proposal)
                            <form method="POST" action="{{ route('proposal.destroy', $proposal) }}" data-konfirmasi="Hapus draf ini?">
                                @csrf
                                @method('DELETE')
                                <x-danger-button ikon="trash-2">Hapus draf</x-danger-button>
                            </form>
                        @endcan
                    </div>
                </x-kartu>
            @endif

            @if ($proposal->menungguPengesahan() && $user->bolehMengesahkan($proposal))
                <x-kartu ikon="pen-tool" judul="Pengesahan">
                    <div class="flex flex-wrap items-start gap-6">
                        <form method="POST" action="{{ route('pengesahan.sahkan', $proposal) }}">
                            @csrf
                            <x-primary-button ikon="check-circle">Sahkan</x-primary-button>
                        </form>
                        <form method="POST" action="{{ route('pengesahan.tolak', $proposal) }}" class="flex flex-1 flex-wrap gap-3">
                            @csrf
                            <x-text-input name="catatan" placeholder="Alasan dikembalikan ke ketua" class="flex-1" required />
                            <x-danger-button ikon="corner-up-left">Kembalikan ke ketua</x-danger-button>
                        </form>
                    </div>
                </x-kartu>
            @endif

            @if ($proposal->status === StatusProposal::Ditinjau && $user->hasRole(Role::ADMIN_LPPM))
                <div class="rounded-md bg-indigo-50 p-4 text-sm text-indigo-800">
                    Proposal ini sedang dinilai reviewer. <a href="{{ route('admin.review.show', $proposal) }}" class="font-medium underline">Atur reviewer dan lihat nilainya</a>.
                </div>
            @endif

            @if ($proposal->status === StatusProposal::Diajukan && $user->hasRole(Role::ADMIN_LPPM))
                <x-kartu ikon="filter" judul="Seleksi administrasi">
                    <div class="space-y-4">
                        <form method="POST" action="{{ route('admin.seleksi.lolos', $proposal) }}" class="flex flex-wrap gap-3">
                            @csrf
                            <x-text-input name="catatan" placeholder="Catatan (opsional)" class="flex-1" />
                            <x-primary-button ikon="check-circle">Lolos administrasi</x-primary-button>
                        </form>
                        <form method="POST" action="{{ route('admin.seleksi.kembalikan', $proposal) }}" class="flex flex-wrap gap-3">
                            @csrf
                            <x-text-input name="catatan" placeholder="Yang harus diperbaiki" class="flex-1" required />
                            <x-text-input name="batas_perbaikan" type="date" required />
                            <x-secondary-button type="submit" ikon="corner-up-left">Kembalikan</x-secondary-button>
                        </form>
                        <form method="POST" action="{{ route('admin.seleksi.tolak', $proposal) }}" class="flex flex-wrap gap-3">
                            @csrf
                            <x-text-input name="catatan" placeholder="Alasan ditolak" class="flex-1" required />
                            <x-danger-button ikon="x-circle">Tolak</x-danger-button>
                        </form>
                    </div>
                </x-kartu>
            @endif

            @if ($proposal->nilai_akhir !== null && in_array($proposal->status, [StatusProposal::Disetujui, StatusProposal::Didanai, StatusProposal::Berjalan, StatusProposal::Dimonev, StatusProposal::Selesai, StatusProposal::TidakDidanai], true))
                <x-kartu ikon="star" judul="Hasil penilaian">
                    <dl class="grid gap-3 text-sm sm:grid-cols-3">
                        <div><dt class="text-gray-500">Nilai akhir</dt><dd class="text-lg font-semibold">{{ number_format($proposal->nilai_akhir, 2, ',', '.') }}</dd></div>
                        <div><dt class="text-gray-500">Keputusan</dt><dd>{{ $proposal->status === StatusProposal::TidakDidanai ? 'Tidak didanai' : 'Didanai' }}</dd></div>
                        @if ($proposal->dana_disetujui)
                            <div><dt class="text-gray-500">Dana disetujui</dt><dd><x-rupiah :nilai="$proposal->dana_disetujui" /></dd></div>
                        @endif
                        @if ($proposal->no_sk)
                            <div class="sm:col-span-3"><dt class="text-gray-500">SK</dt><dd>{{ $proposal->no_sk }} · {{ $proposal->tgl_sk->translatedFormat('j F Y') }}</dd></div>
                        @endif
                    </dl>
                    @foreach ($proposal->penilaian as $pen)
                        <div class="mt-4 border-t border-gray-100 pt-4 text-sm">
                            <p class="font-medium text-gray-900">Komentar reviewer {{ $pen->urutan_reviewer }}</p>
                            <p class="mt-1 whitespace-pre-line text-gray-700">{{ $pen->komentar_untuk_pengusul }}</p>
                        </div>
                    @endforeach
                </x-kartu>
            @endif

            @if ($proposal->no_kontrak)
                <x-kartu ikon="file-plus" judul="Kontrak dan pencairan">
                    <dl class="grid gap-3 text-sm sm:grid-cols-3">
                        <div><dt class="text-gray-500">Nomor kontrak</dt><dd>{{ $proposal->no_kontrak }}</dd></div>
                        <div><dt class="text-gray-500">Tanggal kontrak</dt><dd>{{ $proposal->tgl_kontrak->translatedFormat('j F Y') }}</dd></div>
                        <div><dt class="text-gray-500">Masa kegiatan</dt><dd>{{ $proposal->tgl_mulai->translatedFormat('j M Y') }} sampai {{ $proposal->tgl_selesai->translatedFormat('j M Y') }}</dd></div>
                    </dl>
                    <ul class="mt-4 space-y-1 text-sm">
                        @foreach ([1, 2] as $termin)
                            @php($cair = $proposal->pencairan->firstWhere('termin_ke', $termin))
                            <li>Termin {{ $termin }}:
                                @if ($cair)
                                    <x-rupiah :nilai="$cair->jumlah" /> dicairkan {{ $cair->tgl_cair->translatedFormat('j M Y') }}
                                @else
                                    <span class="text-gray-500">{{ $termin === 1 ? 'menunggu pencairan oleh keuangan' : 'dicairkan setelah laporan akhir dan luaran wajib diverifikasi' }}</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </x-kartu>
            @endif

            @if (in_array($proposal->status, [StatusProposal::Berjalan, StatusProposal::Dimonev, StatusProposal::Selesai], true))
                <x-kartu ikon="activity" judul="Pelaksanaan">
                    <p class="text-sm text-gray-600">Termin 1 sudah dicairkan, jadi logbook, laporan, dan capaian luaran kegiatan ini dikelola di menu Pelaksanaan.</p>
                    <a href="{{ route('pelaksanaan.show', $proposal) }}" class="mt-3 inline-block text-sm font-medium text-indigo-700 hover:underline">Buka di menu Pelaksanaan</a>
                </x-kartu>
            @endif

            <x-kartu ikon="info" judul="Identitas">
                @if ($bisaDiubah)
                    <form method="POST" action="{{ route('proposal.update', $proposal) }}" class="space-y-6">
                        @csrf
                        @method('PUT')
                        @include('proposal.partials.identitas-form', ['periode' => $periode])
                        <x-primary-button ikon="save">Simpan identitas</x-primary-button>
                    </form>
                @else
                    <dl class="grid gap-3 text-sm sm:grid-cols-2">
                        <div class="sm:col-span-2"><dt class="text-gray-500">Ringkasan</dt><dd class="whitespace-pre-line">{{ $proposal->ringkasan }}</dd></div>
                        <div><dt class="text-gray-500">Rumpun ilmu</dt><dd>{{ $proposal->cabangIlmu?->jalur() ?? '-' }}</dd></div>
                        <div><dt class="text-gray-500">Bidang fokus</dt><dd>{{ $proposal->bidangFokus?->nama ?? '-' }}</dd></div>
                        <div><dt class="text-gray-500">Kata kunci</dt><dd>{{ $proposal->kata_kunci ?: '-' }}</dd></div>
                        <div><dt class="text-gray-500">TKT</dt><dd>{{ $proposal->tkt_awal ?? '-' }} ke {{ $proposal->tkt_target ?? '-' }}</dd></div>
                        <div><dt class="text-gray-500">Lama kegiatan</dt><dd>{{ $proposal->lama_tahun }} tahun</dd></div>
                        <div><dt class="text-gray-500">Dana diusulkan</dt><dd><x-rupiah :nilai="$proposal->dana_diusulkan" /></dd></div>
                    </dl>
                @endif
            </x-kartu>

            <x-kartu ikon="file-text" judul="Substansi proposal (PDF)">
                @if ($proposal->berkasSubstansi)
                    <p class="text-sm"><a class="text-indigo-700 underline" href="{{ route('proposal.substansi.show', $proposal) }}">{{ $proposal->berkasSubstansi->nama_asli }}</a>
                        <span class="text-gray-500">· diunggah {{ $proposal->berkasSubstansi->created_at->translatedFormat('d M Y H:i') }}</span></p>
                @else
                    <p class="text-sm text-gray-600">Belum diunggah.</p>
                @endif
                @if ($bisaDiubah)
                    <form method="POST" action="{{ route('proposal.substansi.store', $proposal) }}" enctype="multipart/form-data" class="mt-4 flex flex-wrap items-center gap-3">
                        @csrf
                        <input type="file" name="berkas" accept="application/pdf" required class="text-sm">
                        <x-secondary-button type="submit" ikon="upload">Unggah</x-secondary-button>
                    </form>
                    <p class="mt-2 text-xs text-gray-500">Gunakan templat dari LPPM. PDF, maksimal 10 MB.</p>
                @endif
                @if ($templat->isNotEmpty())
                    <div class="mt-4 text-sm">
                        <p class="text-gray-500">Templat dari LPPM:</p>
                        <ul class="mt-1 list-disc ps-5">
                            @foreach ($templat as $t)
                                <li><a class="text-indigo-700 underline" href="{{ route('templat.unduh', $t) }}">{{ $t->nama }}</a> <span class="text-gray-500">({{ $t->namaJenis() }})</span></li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </x-kartu>

            <x-kartu ikon="users" judul="Tim">
                <table class="min-w-full text-sm">
                    <thead><tr class="text-left text-gray-500 border-b"><th class="py-2 pe-4 font-medium">Nama</th><th class="py-2 pe-4 font-medium">Jenis</th><th class="py-2 pe-4 font-medium">Peran</th><th class="py-2 pe-4 font-medium">Konfirmasi</th><th></th></tr></thead>
                    <tbody>
                        <tr class="border-b border-gray-100"><td class="py-2 pe-4">{{ $proposal->ketua->namaLengkap() }}</td><td class="py-2 pe-4">Dosen</td><td class="py-2 pe-4">Ketua</td><td class="py-2 pe-4">-</td><td></td></tr>
                        @foreach ($proposal->anggota as $anggota)
                            <tr class="border-b border-gray-100 last:border-0">
                                <td class="py-2 pe-4">{{ $anggota->nama }}@if ($anggota->nim) <span class="text-gray-500">({{ $anggota->nim }})</span>@endif</td>
                                <td class="py-2 pe-4">{{ $anggota->tipe->label() }}</td>
                                <td class="py-2 pe-4">{{ $anggota->peran ?: 'Anggota' }}</td>
                                <td class="py-2 pe-4">{{ $anggota->statusKonfirmasi() }}</td>
                                <td class="py-2 text-end">
                                    @if ($bisaDiubah)
                                        <form method="POST" action="{{ route('proposal.anggota.destroy', [$proposal, $anggota]) }}" data-konfirmasi="Hapus anggota ini dari tim?">
                                            @csrf
                                            @method('DELETE')
                                            <button class="text-red-600 hover:underline">Hapus</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                @if ($bisaDiubah)
                    <form method="POST" action="{{ route('proposal.anggota.store', $proposal) }}" class="mt-6 grid gap-3 sm:grid-cols-3" x-data="{ tipe: @js(old('tipe', 'dosen')) }">
                        @csrf
                        <x-select-input name="tipe" x-model="tipe">
                            @foreach (TipeAnggota::cases() as $tipe)
                                <option value="{{ $tipe->value }}">{{ $tipe->label() }}</option>
                            @endforeach
                        </x-select-input>
                        <x-text-input name="nidn" placeholder="NIDN / NUPTK dosen" x-show="tipe === 'dosen'" :value="old('nidn')" />
                        <x-text-input name="nama" placeholder="Nama" x-show="tipe !== 'dosen'" :value="old('nama')" />
                        <x-text-input name="nim" placeholder="NIM" x-show="tipe === 'mahasiswa'" :value="old('nim')" />
                        <x-text-input name="institusi" placeholder="Institusi" x-show="tipe === 'eksternal'" :value="old('institusi')" />
                        <x-text-input name="peran" placeholder="Peran" :value="old('peran')" />
                        <x-text-input name="uraian_tugas" placeholder="Uraian tugas" class="sm:col-span-2" :value="old('uraian_tugas')" />
                        <div><x-secondary-button type="submit" ikon="plus">Tambah anggota</x-secondary-button></div>
                    </form>
                    <p class="mt-2 text-xs text-gray-500">Anggota dosen menerima undangan di halaman Proposal Saya dan harus menyatakan bersedia sebelum proposal dikirim.</p>
                @endif
            </x-kartu>

            @if ($isPkm)
                <x-kartu ikon="briefcase" judul="Mitra">
                    @forelse ($proposal->mitra as $mitra)
                        <div class="flex items-center justify-between border-b border-gray-100 py-2 text-sm last:border-0">
                            <div><span class="font-medium">{{ $mitra->nama_mitra }}</span> <span class="text-gray-500">· {{ $mitra->jenis_mitra }} · {{ $mitra->alamat }}</span></div>
                            @if ($bisaDiubah)
                                <form method="POST" action="{{ route('proposal.mitra.destroy', [$proposal, $mitra]) }}" data-konfirmasi="Hapus mitra ini?">
                                    @csrf
                                    @method('DELETE')
                                    <button class="text-red-600 hover:underline">Hapus</button>
                                </form>
                            @endif
                        </div>
                    @empty
                        <p class="text-sm text-gray-600">Belum ada mitra.</p>
                    @endforelse
                    @if ($bisaDiubah)
                        <form method="POST" action="{{ route('proposal.mitra.store', $proposal) }}" class="mt-6 grid gap-3 sm:grid-cols-3" x-data="{ mitra: @js((string) old('mitra_id', '')) }">
                            @csrf
                            <x-select-input name="mitra_id" x-model="mitra" class="sm:col-span-2" aria-label="Mitra">
                                <option value="">Mitra baru (belum ada di daftar)</option>
                                @foreach ($pilihanMitra as $m)
                                    <option value="{{ $m->id }}">{{ $m->nama }}{{ $m->bidang ? ' ('.$m->bidang.')' : '' }}{{ $m->status === \App\Models\Mitra::USULAN ? ' · usulan' : '' }}</option>
                                @endforeach
                            </x-select-input>
                            <x-select-input name="jenis_mitra" required aria-label="Jenis mitra">
                                @foreach (['Kelompok masyarakat', 'UMKM', 'Sekolah', 'Pemerintah daerah', 'Industri'] as $jenis)
                                    <option>{{ $jenis }}</option>
                                @endforeach
                            </x-select-input>
                            <template x-if="! mitra">
                                <div class="contents">
                                    <x-text-input name="nama_mitra" placeholder="Nama mitra" :value="old('nama_mitra')" />
                                    <x-text-input name="bidang" placeholder="Bergerak di bidang" :value="old('bidang')" />
                                    <x-text-input name="alamat" placeholder="Alamat" :value="old('alamat')" />
                                    <x-text-input name="kontak" placeholder="Telepon atau email" :value="old('kontak')" />
                                </div>
                            </template>
                            <x-text-input name="dana_pendamping" type="number" min="0" placeholder="Dana pendamping (Rp)" />
                            <div><x-secondary-button type="submit" ikon="plus">Tambah mitra</x-secondary-button></div>
                            <p class="sm:col-span-3 text-xs text-gray-500">Pilih dari data master mitra LPPM. Bila belum ada, isi data mitra baru; mitra itu langsung tercantum di proposal ini dan diusulkan ke LPPM untuk masuk data master.</p>
                        </form>
                    @endif
                </x-kartu>
            @endif

            <x-kartu ikon="dollar-sign" judul="Rencana anggaran belanja (RAB)">
                <p class="mb-4 text-sm text-gray-600">Plafon <x-rupiah :nilai="$periode->dana_maksimal" />.
                    @if ($periode->honor_diizinkan)
                        Honorarium diizinkan{{ $periode->batas_honor_persen ? ', maksimal '.$periode->batas_honor_persen.'% dari total' : '' }}.
                    @else
                        Honorarium tidak diizinkan di periode ini.
                    @endif
                </p>
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead><tr class="text-left text-gray-500 border-b">
                            @if ($proposal->lama_tahun > 1)<th class="py-2 pe-4 font-medium">Tahun</th>@endif
                            <th class="py-2 pe-4 font-medium">Kategori</th><th class="py-2 pe-4 font-medium">Uraian</th><th class="py-2 pe-4 font-medium text-end">Volume</th><th class="py-2 pe-4 font-medium text-end">Harga satuan</th><th class="py-2 pe-4 font-medium text-end">Total</th><th></th>
                        </tr></thead>
                        <tbody>
                            @foreach ($proposal->rab->sortBy(['tahun_ke', fn ($a, $b) => strcmp($a->kategori->value, $b->kategori->value)]) as $item)
                                <tr class="border-b border-gray-100">
                                    @if ($proposal->lama_tahun > 1)<td class="py-2 pe-4">{{ $item->tahun_ke }}</td>@endif
                                    <td class="py-2 pe-4">{{ $item->kategori->label() }}</td>
                                    <td class="py-2 pe-4">{{ $item->uraian }}</td>
                                    <td class="py-2 pe-4 text-end">{{ rtrim(rtrim($item->volume, '0'), '.') }} {{ $item->satuan }}</td>
                                    <td class="py-2 pe-4 text-end"><x-rupiah :nilai="$item->harga_satuan" /></td>
                                    <td class="py-2 pe-4 text-end"><x-rupiah :nilai="$item->total" /></td>
                                    <td class="py-2 text-end">
                                        @if ($bisaDiubah)
                                            <form method="POST" action="{{ route('proposal.rab.destroy', [$proposal, $item]) }}" data-konfirmasi="Hapus item anggaran ini?">
                                                @csrf
                                                @method('DELETE')
                                                <button class="text-red-600 hover:underline">Hapus</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                            <tr class="font-medium">
                                <td colspan="{{ $proposal->lama_tahun > 1 ? 5 : 4 }}" class="py-2 pe-4 text-end">Total</td>
                                <td class="py-2 pe-4 text-end"><x-rupiah :nilai="$proposal->totalRab()" /></td>
                                <td></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                @if ($bisaDiubah)
                    <form method="POST" action="{{ route('proposal.rab.store', $proposal) }}" class="mt-6 grid gap-3 sm:grid-cols-3">
                        @csrf
                        <x-select-input name="kategori" required>
                            @foreach ($kategoriRab as $kategori)
                                <option value="{{ $kategori->value }}" @selected(old('kategori') === $kategori->value)>{{ $kategori->label() }}</option>
                            @endforeach
                        </x-select-input>
                        <x-text-input name="uraian" placeholder="Uraian" class="sm:col-span-2" :value="old('uraian')" required />
                        <x-text-input name="volume" type="number" step="0.01" min="0" placeholder="Volume" :value="old('volume')" required />
                        <x-text-input name="satuan" placeholder="Satuan (OH, paket, unit)" :value="old('satuan')" required />
                        <x-text-input name="harga_satuan" type="number" min="1" placeholder="Harga satuan (Rp)" :value="old('harga_satuan')" required />
                        @if ($proposal->lama_tahun > 1)
                            <x-text-input name="tahun_ke" type="number" min="1" :max="$proposal->lama_tahun" placeholder="Tahun ke-" :value="old('tahun_ke', 1)" />
                        @endif
                        <div><x-secondary-button type="submit" ikon="plus">Tambah item</x-secondary-button></div>
                    </form>
                @endif
            </x-kartu>

            <x-kartu ikon="target" judul="Target luaran">
                @forelse ($proposal->luaran as $luaran)
                    <div class="flex items-center justify-between border-b border-gray-100 py-2 text-sm last:border-0">
                        <div><span class="font-medium">{{ $luaran->namaJenis() }}</span> <span class="text-gray-500">· {{ $luaran->kategori }}{{ $luaran->target_keterangan ? ' · '.$luaran->target_keterangan : '' }}</span></div>
                        @if ($bisaDiubah)
                            <form method="POST" action="{{ route('proposal.luaran.destroy', [$proposal, $luaran]) }}" data-konfirmasi="Hapus luaran ini?">
                                @csrf
                                @method('DELETE')
                                <button class="text-red-600 hover:underline">Hapus</button>
                            </form>
                        @endif
                    </div>
                @empty
                    <p class="text-sm text-gray-600">Belum ada target luaran.</p>
                @endforelse
                @if ($periode->skema->jenisLuaranWajib->isNotEmpty())
                    <p class="mt-3 text-xs text-gray-500">Luaran wajib skema ini: {{ $periode->skema->jenisLuaranWajib->map(fn ($j) => $j->pivot->jumlah_min.' '.$j->nama)->join(', ') }}.</p>
                @endif
                @if ($periode->skema->luaran_wajib)
                    <p class="mt-1 text-xs text-gray-500">Catatan luaran: {{ $periode->skema->luaran_wajib }}</p>
                @endif
                @if ($bisaDiubah)
                    <form method="POST" action="{{ route('proposal.luaran.store', $proposal) }}" class="mt-6 grid gap-3 sm:grid-cols-4">
                        @csrf
                        <x-select-input name="kategori">
                            <option value="wajib">Wajib</option>
                            <option value="tambahan">Tambahan</option>
                        </x-select-input>
                        <x-select-input name="jenis">
                            @foreach ($jenisLuaran as $jenis)
                                <option value="{{ $jenis->kode }}">{{ $jenis->nama }}</option>
                            @endforeach
                        </x-select-input>
                        <x-text-input name="target_keterangan" placeholder="Target, misalnya jurnal Sinta 2" />
                        <div><x-secondary-button type="submit" ikon="plus">Tambah luaran</x-secondary-button></div>
                    </form>
                @endif
            </x-kartu>

            <x-kartu ikon="clock" judul="Riwayat status">
                @forelse ($proposal->riwayatStatus as $log)
                    <div class="border-b border-gray-100 py-2 text-sm last:border-0">
                        <span class="text-gray-500">{{ $log->created_at->translatedFormat('d M Y H:i') }}</span>
                        · {{ $log->status_ke->label() }}
                        · {{ $log->pelaku?->name ?? 'Sistem' }}
                        @if ($log->catatan)
                            <span class="text-gray-600">· {{ $log->catatan }}</span>
                        @endif
                    </div>
                @empty
                    <p class="text-sm text-gray-600">Belum ada perubahan status.</p>
                @endforelse
            </x-kartu>
        </div>
    </div>
</x-app-layout>
