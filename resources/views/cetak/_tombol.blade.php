{{-- Print buttons for the documents of one record that can be printed yet. Needs $subjek and $kode (list of document codes). --}}
@php
    $dokumenCetak = app(\App\Services\Cetak\DokumenCetak::class);
    $bisaCetak = auth()->user() && $dokumenCetak->boleh(auth()->user(), $subjek)
        ? collect($kode)->filter(fn ($k) => $dokumenCetak->tersedia($k, $subjek))
        : collect();
@endphp
@if ($bisaCetak->isNotEmpty())
    <div class="mt-3 flex flex-wrap items-center gap-2">
        <span class="text-sm text-gray-600">Cetak:</span>
        @foreach ($bisaCetak as $k)
            <x-tombol-tautan :href="route('cetak.dokumen', [$k, $subjek->getKey()])" target="_blank" rel="noopener" ikon="printer" varian="kedua">{{ \App\Services\Cetak\DokumenCetak::JENIS[$k]['nama'] }}</x-tombol-tautan>
        @endforeach
    </div>
@endif
