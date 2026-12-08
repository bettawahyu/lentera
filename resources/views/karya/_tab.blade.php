@php
    use App\Services\AlurKarya;

    $tabKarya = collect(AlurKarya::MENU[$jenis]['jenis'])->mapWithKeys(fn ($slug) => [$slug => AlurKarya::LABEL[$slug]])->map(fn ($label, $slug) => [
        'label' => $label,
        'ikon' => AlurKarya::IKON[$slug],
        'href' => route('karya.'.$slug.'.index'),
        'aktif' => $slug === $jenis,
    ])->values()->all();
@endphp
@if (count($tabKarya) > 1)
    <x-tab class="mb-4" :daftar="$tabKarya" />
@endif
