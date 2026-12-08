<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Log Aktivitas</h2>
    </x-slot>

    <div class="py-6">
        <div class="max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            <x-pesan />
            <x-kartu>
                <form method="GET" action="{{ route('sistem.log-aktivitas.index') }}" class="grid gap-3 sm:grid-cols-6">
                    <div class="sm:col-span-2">
                        <x-input-label for="pengguna" value="Pengguna, email, atau IP" ikon="search" />
                        <x-text-input id="pengguna" name="pengguna" class="mt-1 block w-full" :value="$filter['pengguna'] ?? ''" />
                    </div>
                    <div>
                        <x-input-label for="aksi" value="Aksi" ikon="activity" />
                        <x-select-input id="aksi" name="aksi" class="mt-1 block w-full">
                            <option value="">Semua</option>
                            @foreach (\App\Models\LogAktivitas::AKSI as $kode => $label)
                                <option value="{{ $kode }}" @selected(($filter['aksi'] ?? '') === $kode)>{{ $label }}</option>
                            @endforeach
                        </x-select-input>
                    </div>
                    <div>
                        <x-input-label for="jenis" value="Jenis data" ikon="database" />
                        <x-select-input id="jenis" name="jenis" class="mt-1 block w-full">
                            <option value="">Semua</option>
                            @foreach ($daftarJenis as $kelas => $label)
                                <option value="{{ $kelas }}" @selected(($filter['jenis'] ?? '') === $kelas)>{{ $label }}</option>
                            @endforeach
                        </x-select-input>
                    </div>
                    <div>
                        <x-input-label for="dari" value="Dari" ikon="calendar" />
                        <x-text-input id="dari" name="dari" type="date" class="mt-1 block w-full" :value="$filter['dari'] ?? ''" />
                    </div>
                    <div>
                        <x-input-label for="sampai" value="Sampai" ikon="calendar" />
                        <x-text-input id="sampai" name="sampai" type="date" class="mt-1 block w-full" :value="$filter['sampai'] ?? ''" />
                    </div>
                    <div class="flex gap-3 sm:col-span-6">
                        <x-primary-button ikon="filter">Tampilkan</x-primary-button>
                        <a href="{{ route('sistem.log-aktivitas.index') }}" class="self-center text-sm text-gray-600 hover:underline">Hapus filter</a>
                    </div>
                </form>
                <p class="mt-3 text-xs text-gray-500">Log disimpan {{ \App\Models\LogAktivitas::SIMPAN_BULAN }} bulan. Kata sandi dan token tidak pernah dicatat.</p>
            </x-kartu>

            <x-kartu>
                @if ($log->isEmpty())
                    <p class="text-sm text-gray-600">Belum ada aktivitas yang cocok.</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-sm">
                            <thead><tr class="text-left text-gray-500 border-b"><th class="py-2 pe-4 font-medium">Waktu</th><th class="py-2 pe-4 font-medium">Pengguna</th><th class="py-2 pe-4 font-medium">Aksi</th><th class="py-2 pe-4 font-medium">Data</th><th class="py-2 pe-4 font-medium">IP</th></tr></thead>
                            <tbody>
                                @foreach ($log as $baris)
                                    <tr class="border-b border-gray-100 align-top">
                                        <td class="py-2 pe-4 whitespace-nowrap">{{ $baris->created_at->translatedFormat('d M Y H:i:s') }}</td>
                                        <td class="py-2 pe-4">{{ $baris->user?->name ?? 'Sistem' }}@if ($baris->user)<div class="text-xs text-gray-500">{{ $baris->user->email }}</div>@endif</td>
                                        <td class="py-2 pe-4 whitespace-nowrap">{{ $baris->labelAksi() }}</td>
                                        <td class="py-2 pe-4">
                                            @if ($baris->subjek_type)
                                                <span class="text-gray-500">{{ $baris->labelSubjek() }} #{{ $baris->subjek_id }}</span>
                                            @endif
                                            {{ $baris->keterangan }}
                                            @if ($baris->perubahan)
                                                <details class="mt-1">
                                                    <summary class="cursor-pointer text-xs text-indigo-700">Rincian</summary>
                                                    <dl class="mt-1 space-y-0.5 text-xs">
                                                        @foreach (array_unique([...array_keys($baris->perubahan['lama'] ?? []), ...array_keys($baris->perubahan['baru'] ?? [])]) as $kolom)
                                                            <div class="break-all"><dt class="inline font-medium text-gray-700">{{ $kolom }}:</dt>
                                                                <dd class="inline text-gray-600">
                                                                    @if (array_key_exists($kolom, $baris->perubahan['lama'] ?? []))<span class="text-red-700 line-through">{{ json_encode($baris->perubahan['lama'][$kolom], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</span>@endif
                                                                    @if (array_key_exists($kolom, $baris->perubahan['baru'] ?? [])) <span class="text-green-700">{{ json_encode($baris->perubahan['baru'][$kolom], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</span>@endif
                                                                </dd></div>
                                                        @endforeach
                                                    </dl>
                                                </details>
                                            @endif
                                        </td>
                                        <td class="py-2 pe-4 whitespace-nowrap text-gray-500">{{ $baris->ip ?? '-' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="mt-4">{{ $log->links() }}</div>
                @endif
            </x-kartu>
        </div>
    </div>
</x-app-layout>
