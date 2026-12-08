<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>{{ $judul }}</title>
<style>
    @page { margin: 2cm 2cm 2cm 2.5cm; }
    body { font-family: "DejaVu Serif", serif; font-size: 10.5pt; line-height: 1.4; color: #000; }
    p { margin: 0 0 4pt; }
    h1, h2, h3, h4 { margin: 6pt 0; }
    h1 { font-size: 15pt; } h2 { font-size: 13pt; } h3 { font-size: 11.5pt; } h4 { font-size: 10.5pt; }
    ol, ul { margin: 0 0 4pt; padding-left: 18pt; }
    table { width: 100%; border-collapse: collapse; margin: 2pt 0 6pt; }
    td, th { vertical-align: top; padding: 2pt 4pt; text-align: left; }
    table.tabel-data th, table.tabel-data td { border: 0.6pt solid #000; }
    table.tabel-data th { background: #eee; }
    .ql-align-center { text-align: center; }
    .ql-align-right { text-align: right; }
    .ql-align-justify { text-align: justify; }
    @for ($i = 1; $i <= 8; $i++) .ql-indent-{{ $i }} { padding-left: {{ $i * 18 }}pt; } @endfor
    .ql-size-small { font-size: 8.5pt; } .ql-size-large { font-size: 13pt; } .ql-size-huge { font-size: 17pt; }
    .pindah-halaman { page-break-after: always; }
    table.kop { margin: 0; }
    table.kop td { vertical-align: middle; }
    .kop-logo { width: 70pt; }
    .kop-logo img { width: 62pt; }
    .kop-teks { text-align: center; }
    .kop-institusi { font-size: 14pt; font-weight: bold; text-transform: uppercase; }
    .kop-lembaga { font-size: 12pt; font-weight: bold; }
    .kop-alamat { font-size: 9pt; }
    hr.kop-garis { border: 0; border-top: 1.5pt solid #000; margin: 2pt 0 10pt; }
    .contoh { color: #555; background: #f2f2f2; }
</style>
</head>
<body>
{!! $isi !!}
</body>
</html>
