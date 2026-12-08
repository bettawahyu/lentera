<?php

namespace App\Services\Cetak;

/**
 * The built-in wording of each printed document, used until LPPM saves its
 * own in the template editor, and again after "Kembalikan ke bawaan".
 * Written in the editor's own markup so it opens there unchanged.
 */
class TemplatBawaan
{
    public static function isi(string $kode): string
    {
        return match ($kode) {
            'lembar_pengesahan' => self::lembarPengesahan(),
            'sk_penetapan' => self::sk(),
            'kontrak' => self::kontrak(),
            'penilaian_reviewer' => self::penilaianReviewer(),
            'berita_acara_monev' => self::beritaAcaraMonev(),
            'bast' => self::bast(),
            default => '<p></p>',
        };
    }

    private static function lembarPengesahan(): string
    {
        return <<<'HTML'
<p class="ql-align-center"><strong>HALAMAN PENGESAHAN</strong></p>
<p class="ql-align-center"><strong>{{jenis_kegiatan|besar}} SKEMA {{skema|besar}}</strong></p>
<p><br></p>
<table><tbody>
<tr><td data-row="1">Judul</td><td data-row="1">{{judul}}</td></tr>
<tr><td data-row="2">Ketua pelaksana</td><td data-row="2">{{ketua_nama}}</td></tr>
<tr><td data-row="3">NIDN</td><td data-row="3">{{ketua_nidn}}</td></tr>
<tr><td data-row="4">Jabatan fungsional</td><td data-row="4">{{ketua_jabatan_fungsional}}</td></tr>
<tr><td data-row="5">Program studi / fakultas</td><td data-row="5">{{ketua_prodi}} / {{ketua_fakultas}}</td></tr>
<tr><td data-row="6">Nomor HP / email</td><td data-row="6">{{ketua_hp}} / {{ketua_email}}</td></tr>
<tr><td data-row="7">Anggota dosen / mahasiswa</td><td data-row="7">{{jumlah_anggota_dosen}} orang / {{jumlah_mahasiswa}} orang</td></tr>
<tr><td data-row="8">Mitra</td><td data-row="8">{{mitra}}</td></tr>
<tr><td data-row="9">Lama kegiatan</td><td data-row="9">{{lama_kegiatan}}</td></tr>
<tr><td data-row="10">Biaya diusulkan</td><td data-row="10">{{dana_diusulkan}}</td></tr>
</tbody></table>
<p><br></p>
<p class="ql-align-right">{{kota}}, {{tgl_pengesahan}}</p>
<table><tbody>
<tr><td data-row="11">Mengetahui,</td><td data-row="11">Ketua pelaksana,</td></tr>
<tr><td data-row="12">{{pengesah_jabatan}}</td><td data-row="12"></td></tr>
<tr><td data-row="13"><br><br><br></td><td data-row="13"><br><br><br></td></tr>
<tr><td data-row="14"><strong>{{pengesah_nama}}</strong></td><td data-row="14"><strong>{{ketua_nama}}</strong></td></tr>
<tr><td data-row="15"></td><td data-row="15">NIDN {{ketua_nidn}}</td></tr>
</tbody></table>
<p><br></p>
<p class="ql-align-center">Menyetujui,</p>
<p class="ql-align-center">Ketua {{nama_lppm}}</p>
<p class="ql-align-center"><br></p>
<p class="ql-align-center"><br></p>
<p class="ql-align-center"><strong>{{ketua_lppm_nama}}</strong></p>
<p class="ql-align-center">NIP/NIDN {{ketua_lppm_nip}}</p>
HTML;
    }

    private static function sk(): string
    {
        return <<<'HTML'
<p>{{kop_surat}}</p>
<p class="ql-align-center"><strong>KEPUTUSAN {{pimpinan_jabatan|besar}} {{nama_institusi|besar}}</strong></p>
<p class="ql-align-center">NOMOR {{no_sk}}</p>
<p class="ql-align-center"><strong>TENTANG</strong></p>
<p class="ql-align-center"><strong>PENETAPAN PENERIMA HIBAH {{jenis_kegiatan|besar}} SKEMA {{skema|besar}} TAHUN ANGGARAN {{tahun_anggaran}}</strong></p>
<p><br></p>
<p><strong>Menimbang</strong>: bahwa berdasarkan hasil seleksi dan penilaian proposal {{periode}}, perlu menetapkan penerima hibah dengan keputusan {{pimpinan_jabatan}}.</p>
<p><strong>Mengingat</strong>: peraturan dan pedoman penelitian dan pengabdian kepada masyarakat yang berlaku di {{nama_institusi}}.</p>
<p class="ql-align-center"><strong>MEMUTUSKAN</strong></p>
<p><strong>Menetapkan</strong>:</p>
<p><strong>KESATU</strong>: Menetapkan {{jumlah_penerima}} proposal sebagaimana tercantum dalam lampiran keputusan ini sebagai penerima hibah {{jenis_kegiatan}} skema {{skema}} tahun anggaran {{tahun_anggaran}}.</p>
<p><strong>KEDUA</strong>: Jumlah dana yang disetujui seluruhnya {{total_dana}} ({{total_dana_terbilang}}).</p>
<p><strong>KETIGA</strong>: Keputusan ini berlaku sejak tanggal ditetapkan.</p>
<p><br></p>
<p class="ql-align-right">Ditetapkan di {{kota}}</p>
<p class="ql-align-right">pada tanggal {{tgl_sk}}</p>
<p class="ql-align-right">{{pimpinan_jabatan}},</p>
<p class="ql-align-right"><br></p>
<p class="ql-align-right"><br></p>
<p class="ql-align-right"><strong>{{pimpinan_nama}}</strong></p>
<p class="ql-align-right">NIP/NIDN {{pimpinan_nip}}</p>
<p>{{pindah_halaman}}</p>
<p><strong>LAMPIRAN</strong> Keputusan {{pimpinan_jabatan}} Nomor {{no_sk}} tanggal {{tgl_sk}}</p>
<p>{{tabel_penerima}}</p>
HTML;
    }

    private static function kontrak(): string
    {
        return <<<'HTML'
<p>{{kop_surat}}</p>
<p class="ql-align-center"><strong>KONTRAK PELAKSANAAN {{jenis_kegiatan|besar}}</strong></p>
<p class="ql-align-center"><strong>TAHUN ANGGARAN {{tahun_anggaran}}</strong></p>
<p class="ql-align-center">Nomor {{no_kontrak}}</p>
<p><br></p>
<p>Pada hari ini {{hari_kontrak}}, tanggal {{tgl_kontrak}}, yang bertanda tangan di bawah ini:</p>
<ol>
<li><strong>{{ketua_lppm_nama}}</strong>, Ketua {{nama_lppm}} {{nama_institusi}}, selanjutnya disebut <strong>PIHAK PERTAMA</strong>;</li>
<li><strong>{{ketua_nama}}</strong>, dosen {{ketua_prodi}} {{nama_institusi}}, ketua pelaksana, selanjutnya disebut <strong>PIHAK KEDUA</strong>.</li>
</ol>
<p>PIHAK PERTAMA dan PIHAK KEDUA sepakat mengikatkan diri dalam kontrak pelaksanaan {{jenis_kegiatan}} skema {{skema}} berdasarkan SK nomor {{no_sk}} tanggal {{tgl_sk}}, dengan ketentuan berikut.</p>
<p class="ql-align-center"><strong>Pasal 1 – Ruang lingkup</strong></p>
<p>PIHAK KEDUA melaksanakan kegiatan berjudul <strong>{{judul}}</strong> bersama tim berikut.</p>
<p>{{tabel_anggota}}</p>
<p class="ql-align-center"><strong>Pasal 2 – Dana</strong></p>
<p>PIHAK PERTAMA memberikan dana sebesar {{dana_disetujui}} ({{dana_disetujui_terbilang}}), dibayarkan dua termin: termin 1 sebesar {{termin_1}} ({{termin_1_persen}}) setelah kontrak ditandatangani, dan termin 2 sebesar {{termin_2}} setelah laporan kemajuan dan monitoring dinyatakan sesuai.</p>
<p class="ql-align-center"><strong>Pasal 3 – Jangka waktu</strong></p>
<p>Kegiatan dilaksanakan mulai {{tgl_mulai}} sampai dengan {{tgl_selesai}}.</p>
<p class="ql-align-center"><strong>Pasal 4 – Luaran</strong></p>
<p>PIHAK KEDUA wajib menghasilkan luaran berikut dan melaporkannya melalui aplikasi.</p>
<p>{{tabel_luaran}}</p>
<p class="ql-align-center"><strong>Pasal 5 – Laporan</strong></p>
<p>PIHAK KEDUA menyampaikan laporan kemajuan, logbook, laporan akhir, dan laporan penggunaan anggaran sesuai jadwal yang ditetapkan LPPM.</p>
<p class="ql-align-center"><strong>Pasal 6 – Sanksi</strong></p>
<p>Bila PIHAK KEDUA tidak memenuhi kewajibannya, PIHAK PERTAMA dapat menunda pencairan termin berikutnya dan PIHAK KEDUA tidak dapat mengajukan hibah pada periode berikutnya sampai kewajibannya dipenuhi.</p>
<p><br></p>
<table><tbody>
<tr><td data-row="1">PIHAK PERTAMA,</td><td data-row="1">PIHAK KEDUA,</td></tr>
<tr><td data-row="2"><br><br><br></td><td data-row="2"><br><br><br></td></tr>
<tr><td data-row="3"><strong>{{ketua_lppm_nama}}</strong></td><td data-row="3"><strong>{{ketua_nama}}</strong></td></tr>
<tr><td data-row="4">NIP/NIDN {{ketua_lppm_nip}}</td><td data-row="4">NIDN {{ketua_nidn}}</td></tr>
</tbody></table>
HTML;
    }

    private static function penilaianReviewer(): string
    {
        return <<<'HTML'
<p class="ql-align-center"><strong>LEMBAR PENILAIAN PROPOSAL</strong></p>
<p class="ql-align-center"><strong>{{jenis_kegiatan|besar}} SKEMA {{skema|besar}} TAHUN {{tahun_anggaran}}</strong></p>
<p><br></p>
<table><tbody>
<tr><td data-row="1">Judul</td><td data-row="1">{{judul}}</td></tr>
<tr><td data-row="2">Ketua pelaksana</td><td data-row="2">{{ketua_nama}}</td></tr>
<tr><td data-row="3">Program studi</td><td data-row="3">{{ketua_prodi}}</td></tr>
<tr><td data-row="4">Tahap penilaian</td><td data-row="4">{{tahap_penilaian}}</td></tr>
<tr><td data-row="5">Dana diusulkan</td><td data-row="5">{{dana_diusulkan}}</td></tr>
</tbody></table>
<p><br></p>
<p>{{tabel_nilai}}</p>
<p><br></p>
<p><strong>Rekomendasi:</strong> {{rekomendasi}}</p>
<p><strong>Rekomendasi dana:</strong> {{rekomendasi_dana}}</p>
<p><strong>Komentar untuk pengusul:</strong></p>
<p>{{komentar}}</p>
<p><br></p>
<p class="ql-align-right">{{kota}}, {{tgl_dinilai}}</p>
<p class="ql-align-right">Reviewer,</p>
<p class="ql-align-right"><br></p>
<p class="ql-align-right"><br></p>
<p class="ql-align-right"><strong>{{reviewer_nama}}</strong></p>
<p class="ql-align-right">NIDN {{reviewer_nidn}}</p>
HTML;
    }

    private static function beritaAcaraMonev(): string
    {
        return <<<'HTML'
<p>{{kop_surat}}</p>
<p class="ql-align-center"><strong>BERITA ACARA MONITORING DAN EVALUASI</strong></p>
<p class="ql-align-center"><strong>{{jenis_kegiatan|besar}} TAHUN ANGGARAN {{tahun_anggaran}}</strong></p>
<p><br></p>
<p>Pada tanggal {{tgl_dinilai}} telah dilaksanakan monitoring dan evaluasi atas kegiatan berikut.</p>
<table><tbody>
<tr><td data-row="1">Judul</td><td data-row="1">{{judul}}</td></tr>
<tr><td data-row="2">Skema</td><td data-row="2">{{skema}}</td></tr>
<tr><td data-row="3">Ketua pelaksana</td><td data-row="3">{{ketua_nama}}</td></tr>
<tr><td data-row="4">Nomor kontrak</td><td data-row="4">{{no_kontrak}}</td></tr>
<tr><td data-row="5">Dana disetujui</td><td data-row="5">{{dana_disetujui}}</td></tr>
</tbody></table>
<p><br></p>
<p>{{tabel_nilai}}</p>
<p><br></p>
<p><strong>Hasil monitoring:</strong> {{hasil_monev}}</p>
<p><strong>Catatan:</strong> {{komentar}}</p>
<p><br></p>
<p>Demikian berita acara ini dibuat untuk dipergunakan sebagaimana mestinya.</p>
<p><br></p>
<table><tbody>
<tr><td data-row="6">Ketua pelaksana,</td><td data-row="6">Reviewer/monitor,</td></tr>
<tr><td data-row="7"><br><br><br></td><td data-row="7"><br><br><br></td></tr>
<tr><td data-row="8"><strong>{{ketua_nama}}</strong></td><td data-row="8"><strong>{{reviewer_nama}}</strong></td></tr>
<tr><td data-row="9">NIDN {{ketua_nidn}}</td><td data-row="9">NIDN {{reviewer_nidn}}</td></tr>
</tbody></table>
HTML;
    }

    private static function bast(): string
    {
        return <<<'HTML'
<p>{{kop_surat}}</p>
<p class="ql-align-center"><strong>BERITA ACARA SERAH TERIMA HASIL {{jenis_kegiatan|besar}}</strong></p>
<p class="ql-align-center">Kontrak nomor {{no_kontrak}}</p>
<p><br></p>
<p>Pada tanggal {{tanggal_cetak}}, yang bertanda tangan di bawah ini:</p>
<ol>
<li><strong>{{ketua_nama}}</strong>, ketua pelaksana, selanjutnya disebut <strong>PIHAK PERTAMA</strong>;</li>
<li><strong>{{ketua_lppm_nama}}</strong>, Ketua {{nama_lppm}} {{nama_institusi}}, selanjutnya disebut <strong>PIHAK KEDUA</strong>.</li>
</ol>
<p>PIHAK PERTAMA menyerahkan kepada PIHAK KEDUA hasil kegiatan berjudul <strong>{{judul}}</strong> skema {{skema}} tahun anggaran {{tahun_anggaran}}, berupa laporan akhir dan luaran berikut.</p>
<p>{{tabel_luaran}}</p>
<p>PIHAK KEDUA menerima hasil tersebut dalam keadaan lengkap.</p>
<p><br></p>
<table><tbody>
<tr><td data-row="1">PIHAK PERTAMA,</td><td data-row="1">PIHAK KEDUA,</td></tr>
<tr><td data-row="2"><br><br><br></td><td data-row="2"><br><br><br></td></tr>
<tr><td data-row="3"><strong>{{ketua_nama}}</strong></td><td data-row="3"><strong>{{ketua_lppm_nama}}</strong></td></tr>
<tr><td data-row="4">NIDN {{ketua_nidn}}</td><td data-row="4">NIP/NIDN {{ketua_lppm_nip}}</td></tr>
</tbody></table>
HTML;
    }
}
