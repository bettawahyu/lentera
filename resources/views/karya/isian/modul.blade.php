@php use App\Models\ModulAjar; @endphp
<div class="sm:col-span-2">
    <x-input-label for="judul" value="Judul" ikon="type" />
    <x-text-input id="judul" name="judul" class="mt-1 block w-full" :value="old('judul', $karya->judul)" required />
</div>
<div>
    <x-input-label for="jenis" value="Jenis" ikon="tag" />
    <x-select-input id="jenis" name="jenis" class="mt-1 block w-full">
        @foreach (ModulAjar::JENIS as $kode => $nama)
            <option value="{{ $kode }}" @selected(old('jenis', $karya->jenis) === $kode)>{{ $nama }}</option>
        @endforeach
    </x-select-input>
</div>
<div>
    <x-input-label for="status" value="Status" ikon="flag" />
    <x-select-input id="status" name="status" class="mt-1 block w-full">
        @foreach (ModulAjar::STATUS as $kode => $nama)
            <option value="{{ $kode }}" @selected(old('status', $karya->status) === $kode)>{{ $nama }}</option>
        @endforeach
    </x-select-input>
</div>
<div>
    <x-input-label for="mata_kuliah" value="Mata kuliah" ikon="book-open" />
    <x-text-input id="mata_kuliah" name="mata_kuliah" class="mt-1 block w-full" :value="old('mata_kuliah', $karya->mata_kuliah)" />
</div>
<div>
    <x-input-label for="tahun" value="Tahun" ikon="calendar" />
    <x-text-input id="tahun" name="tahun" type="number" min="1950" :max="now()->year + 1" class="mt-1 block w-full" :value="old('tahun', $karya->tahun)" />
</div>
<div>
    <x-input-label for="isbn" value="ISBN (bila ada)" ikon="hash" />
    <x-text-input id="isbn" name="isbn" class="mt-1 block w-full" :value="old('isbn', $karya->isbn)" />
</div>
<div>
    <x-input-label for="penerbit" value="Penerbit (bila ada)" ikon="home" />
    <x-text-input id="penerbit" name="penerbit" class="mt-1 block w-full" :value="old('penerbit', $karya->penerbit)" />
</div>
<div class="sm:col-span-2">
    <x-input-label for="url" value="Tautan berkas atau e-learning" ikon="link" />
    <x-text-input id="url" name="url" type="url" class="mt-1 block w-full" :value="old('url', $karya->url)" placeholder="https://" />
</div>
