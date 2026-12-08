@php use App\Models\Produk; @endphp
<div class="sm:col-span-2">
    <x-input-label for="judul" value="Nama produk atau prototipe" ikon="type" />
    <x-text-input id="judul" name="judul" class="mt-1 block w-full" :value="old('judul', $karya->judul)" required />
</div>
<div>
    <x-input-label for="jenis" value="Jenis" ikon="tag" />
    <x-select-input id="jenis" name="jenis" class="mt-1 block w-full">
        @foreach (Produk::JENIS as $kode => $nama)
            <option value="{{ $kode }}" @selected(old('jenis', $karya->jenis) === $kode)>{{ $nama }}</option>
        @endforeach
    </x-select-input>
</div>
<div>
    <x-input-label for="status" value="Tahap" ikon="flag" />
    <x-select-input id="status" name="status" class="mt-1 block w-full">
        @foreach (Produk::STATUS as $kode => $nama)
            <option value="{{ $kode }}" @selected(old('status', $karya->status) === $kode)>{{ $nama }}</option>
        @endforeach
    </x-select-input>
</div>
<div>
    <x-input-label for="tahun" value="Tahun" ikon="calendar" />
    <x-text-input id="tahun" name="tahun" type="number" min="1950" :max="now()->year + 1" class="mt-1 block w-full" :value="old('tahun', $karya->tahun)" />
</div>
<div>
    <x-input-label for="tkt" value="Tingkat Kesiapterapan Teknologi (TKT)" ikon="bar-chart-2" />
    <x-select-input id="tkt" name="tkt" class="mt-1 block w-full">
        <option value="">Belum diukur</option>
        @foreach (range(1, 9) as $tkt)
            <option value="{{ $tkt }}" @selected((int) old('tkt', $karya->tkt) === $tkt)>TKT {{ $tkt }}</option>
        @endforeach
    </x-select-input>
</div>
<div class="sm:col-span-2">
    <x-input-label for="mitra_pengguna" value="Mitra atau pengguna" ikon="briefcase" />
    <x-text-input id="mitra_pengguna" name="mitra_pengguna" class="mt-1 block w-full" :value="old('mitra_pengguna', $karya->mitra_pengguna)" />
</div>
<div class="sm:col-span-2">
    <x-input-label for="deskripsi" value="Deskripsi dan manfaat" ikon="align-left" />
    <textarea id="deskripsi" name="deskripsi" rows="4" maxlength="5000" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">{{ old('deskripsi', $karya->deskripsi) }}</textarea>
</div>
<div class="sm:col-span-2">
    <x-input-label for="url" value="Tautan foto, video, demo, atau repositori" ikon="link" />
    <x-text-input id="url" name="url" type="url" class="mt-1 block w-full" :value="old('url', $karya->url)" placeholder="https://" />
</div>
