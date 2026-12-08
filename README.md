<p align="center"> <img width="312" height="312" align="center" alt="lentera logo" src="https://github.com/user-attachments/assets/8cc8cd5d-e898-43cb-94d1-32d12599c1b4" /> </p>

LENTERA merupakan sistem informasi penelitian dan pengabdian kepada masyarakat (PkM) dosen. Aplikasi ini mendata profil dosen, publikasi, HKI, paten, produk dan prototipe, modul ajar, serta riwayat penelitian dan PkM di luar hibah, dan menjalankan seluruh alur hibah LPPM: pengumuman, pengajuan proposal, pengesahan, seleksi, review, penetapan dan SK, kontrak, pencairan dana, logbook, monitoring dan evaluasi (monev), sampai laporan akhir.

Dibangun dengan Laravel 13, Blade (Breeze), Tailwind CSS, dan Pest. Bisa dipasang di shared hosting tanpa cron.
<br>

<img width="1366" height="643" alt="LENTERA-WEB" src="https://github.com/user-attachments/assets/1a41d577-c2ee-4553-987f-0f578c7e0eb7" />

## Daftar isi

- [Fitur](#fitur)
- [Menjalankan secara lokal](#menjalankan-secara-lokal)
- [Menjalankan di server produksi](#menjalankan-di-server-produksi)
- [Alur hibah](#alur-hibah)
- [Perintah terjadwal](#perintah-terjadwal)
- [Integrasi luar](#integrasi-luar)
- [Peran](#peran)
- [Tampilan](#tampilan)
- [Riwayat penambahan fitur](#riwayat-penambahan-fitur)
- [Tes](#tes)
- [Donasi](#donasi)

## Fitur

### Dosen

| Area | Yang bisa dilakukan |
| --- | --- |
| Profil Dosen | Dosen melengkapi NIDN atau NUPTK, prodi, jabatan, riwayat pendidikan, data diri, foto, serta ID SINTA, Google Scholar, dan ORCID. Kartu Metrik SINTA menampilkan skor SINTA, h-index, dan sitasi beserta sumber dan tanggalnya (lihat [Integrasi luar](#integrasi-luar)). |
| Akun | Setiap pengguna melihat email login dan mengganti kata sandinya. Akun tidak bisa dihapus sendiri. |
| Pengajuan proposal | Dosen mengisi identitas, tim (dosen, mahasiswa, pihak luar), mitra untuk PkM, RAB, luaran, dan substansi PDF. Anggota dosen mengonfirmasi lewat undangan. Sistem memeriksa kelengkapan, plafon, batas honor, kuota keterlibatan, dan larangan mengajukan di skema yang sama sebelum proposal dikirim. |
| Pelaksanaan | Ketua dan anggota dosen mengisi logbook. Ketua mengirim laporan kemajuan dengan laporan keuangan termin 1, melaporkan capaian luaran, lalu mengirim laporan akhir dengan laporan keuangan 100%. |
| Publikasi, HKI, dan paten | Dosen mencatat publikasi, HKI, dan paten beserta penulis, pencipta, atau inventornya (termasuk pihak luar). Publikasi bisa diisi otomatis dari DOI (Crossref) atau diimpor dari profil ORCID. Admin LPPM atau operator memverifikasinya di menu Karya Dosen. |
| Produk & Prototipe, Modul Ajar | Menu terpisah untuk produk atau prototipe (jenis, TKT 1 sampai 9, mitra pengguna, status) dan modul ajar (mata kuliah, ISBN, penerbit), diverifikasi seperti publikasi. |
| Riwayat Penelitian dan Riwayat PkM | Dosen mencatat kegiatan mandiri atau berdana luar: sumber dana, tim, mitra, lokasi, SK, dan laporan akhir. PkM punya isian sasaran, dokumentasi, surat keterangan mitra, dan catatan dampak. Hibah LPPM tampil otomatis. Entri diverifikasi admin LPPM atau operator, dan ada peringatan bila judulnya mirip data lain. Bisa diunduh ke Excel. |
| Luaran | Ketua proposal menautkan capaian luaran ke publikasi, HKI, paten, produk, atau modul ajar yang sudah dicatat. |
| Cetak dokumen | Tim proposal mencetak PDF lembar pengesahan, kontrak, dan BAST proposalnya bila sudah berlaku. |

### LPPM, pimpinan, dan pengelola

| Area | Yang bisa dilakukan |
| --- | --- |
| Pengumuman | Admin LPPM dan operator menerbitkan pengumuman dengan gambar unggulan, bisa dijadwalkan dan ditujukan ke peran tertentu. Pembaca diberi notifikasi saat pengumuman terbit. |
| Templat dokumen | Admin mengunggah templat proposal, laporan kemajuan, laporan keuangan, laporan akhir, dan logbook per skema dan tahun. |
| Skema dan periode hibah | Admin mengatur skema beserta syarat pengusul, periode tahunan (jadwal, plafon, aturan honor, persentase termin), dan rubrik penilaian seleksi serta monev. |
| Aturan kuota | Bawaannya tiap dosen maksimal 1 kali sebagai ketua dan 2 keterlibatan per tahun anggaran, dihitung terpisah untuk penelitian dan PkM (bisa digabung). Halaman ini juga menampilkan dosen yang sudah mencapai batas. Ketua yang kegiatannya masih berjalan di suatu skema tidak bisa mengajukan lagi di skema itu. |
| Pengesahan | Kaprodi atau dekan mengesahkan proposal dari unitnya sendiri. Admin menetapkan prodi atau fakultas tiap pimpinan di menu Unit Pimpinan. |
| Seleksi administrasi | Admin meloloskan, mengembalikan dengan batas perbaikan, atau menolak proposal. |
| Review | Admin menugaskan dua reviewer per proposal, dengan peringatan bila reviewer satu prodi dengan ketua. Reviewer menilai tanpa melihat identitas tim, dengan skor berbobot 0 sampai 100. |
| Penetapan dan SK | Admin melihat peringkat (rata-rata dua reviewer), menetapkan proposal yang didanai sesuai kuota, lalu mencatat nomor SK. Ketua bisa membaca komentar reviewer tanpa nama. |
| Kontrak dan pencairan | Admin mencatat kontrak. Bagian keuangan mencatat termin 1 (bawaan 80%) dan termin 2 (sisanya) beserta bukti transfer. Admin LPPM hanya bisa melihat. |
| Monev | Admin menugaskan satu reviewer monev. Reviewer menilai laporan kemajuan dan logbook tanpa identitas tim, dengan hasil Sesuai rencana, Perlu tindak lanjut, atau Bermasalah. |
| Verifikasi | Operator memverifikasi atau mengembalikan laporan akhir, dan memvalidasi atau menolak capaian luaran. |
| Pemantauan | Operator dan admin melihat logbook yang tidak diisi 14 hari, laporan kemajuan atau akhir yang terlambat, dan monev yang belum ada hasilnya. |
| Templat cetak | Admin LPPM menyunting templat PDF (lembar pengesahan, SK dengan lampiran penerima, kontrak, lembar penilaian reviewer, berita acara monev, BAST) di editor aplikasi, dengan placeholder, pratinjau, pilihan kertas, dan kop surat. PDF dibuat dengan dompdf, tanpa LibreOffice. |
| Karya Dosen dan Riwayat Dosen | Admin LPPM dan operator memvalidasi karya dan riwayat semua dosen, mencatat riwayat untuk dosen, serta mengimpor riwayat dari templat Excel. Kaprodi hanya melihat dosen di prodinya. |
| Mitra | Admin LPPM dan operator mengelola data master mitra, termasuk menerima atau menolak mitra baru yang ditambahkan dosen. |
| Data Dosen | Admin LPPM, operator, dan kaprodi (prodinya saja) melihat detail kualifikasi dosen dan mengunduhnya ke Excel. Admin LPPM bisa mengaktifkan atau menonaktifkan akun dosen. |
| Rekap Penelitian & PkM | Rekap per tahun, sumber dana, prodi, dan dosen, serta sebaran mitra dan lokasi untuk PkM, dengan unduhan Excel. Kaprodi hanya melihat prodinya. |
| Unduh Data | Admin LPPM, operator, keuangan, pimpinan, dan kaprodi mengunduh data proposal dan karya dosen ke Excel. |
| Ringkasan pimpinan | Pimpinan LPPM atau institusi melihat jumlah usulan dan yang didanai, dana disetujui dan dicairkan, serta luaran per tahun anggaran, dirinci per status, periode, dan fakultas. Hanya lihat. |
| Notifikasi | Setiap langkah alur mengirim notifikasi di aplikasi, dan juga lewat email bila diaktifkan di Sistem > Email. |

### Admin sistem

| Area | Yang bisa dilakukan |
| --- | --- |
| Pengguna dan peran | Membuat akun satu per satu atau mengimpornya dari templat Excel, mengubah nama, email, dan kata sandi, mengatur peran, serta mengaktifkan atau menonaktifkan akun. Tidak ada hapus akun; akun nonaktif tidak bisa masuk. |
| Data master | Unit (fakultas dan prodi, bisa diimpor), rumpun ilmu, bidang fokus, jenis luaran, dan peringkat jurnal. |
| Identitas aplikasi | Nama, logo, gambar landing, sakelar pendaftaran mandiri, dan batas domain email yang boleh mendaftar. |
| Email | Server SMTP, alamat pengirim, sakelar notifikasi email, dan tombol kirim email uji. |
| Integrasi SINTA | Akun API resmi SINTA (kata sandi disimpan terenkripsi) dengan tombol uji koneksi. |
| Log aktivitas | Catatan masuk, keluar, gagal masuk, serta setiap tambah, ubah, dan hapus data, lengkap dengan nilai lama dan baru. Kata sandi dan rahasia tidak pernah dicatat. Disimpan 12 bulan. |
| Pencadangan | Cadangan basis data (dan berkas unggahan bila dipilih) secara manual atau otomatis, unduh cadangan, salinan ke Google Drive, dan status tugas berkala. |

## Menjalankan secara lokal

Butuh PHP 8.4+, Composer, dan Node 22.

```sh
composer install
npm install && npm run build
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

Jalankan `php artisan schedule:work` di terminal lain agar perintah terjadwal ikut berjalan. Untuk mengulang data dari awal, jalankan `php artisan migrate:fresh --seed`.

### Akun contoh

Semua akun memakai kata sandi `password`, dan setiap akun wajib mengganti kata sandi saat pertama kali masuk.

| Email | Peran |
| --- | --- |
| `admin@example.com` | admin_lppm |
| `dosen@example.com`, `dosen2@example.com` | dosen, profil sudah lengkap |
| `reviewer@example.com` | reviewer |
| `kaprodi@example.com` | pimpinan_unit untuk prodi Teknik Informatika |
| `operator@example.com` | operator |
| `keuangan@example.com` | keuangan |
| `pimpinan@example.com` | pimpinan |
| `sistem@example.com` | admin_sistem |

Seeder juga membuat satu periode hibah Penelitian Dosen Pemula yang sedang dibuka. Sebelum menugaskan reviewer, isi dulu rubrik seleksi dan monev di halaman periode hibah (Admin > Periode hibah).

### Email

Notifikasi selalu tampil di aplikasi. Server email (host SMTP, port, enkripsi, akun dan kata sandi email, alamat dan nama pengirim) serta pilihan mengirim notifikasi lewat email diatur admin sistem di menu **Sistem > Email**, lengkap dengan tombol kirim email uji. Kata sandi disimpan terenkripsi dengan `APP_KEY`, jadi isi ulang bila `APP_KEY` berganti. Isian di aplikasi menimpa `MAIL_*` dan `NOTIFIKASI_EMAIL` di `.env`; selama host SMTP belum diisi di mana pun, bawaannya `MAIL_MAILER=log`, jadi email hanya ditulis ke `storage/logs`. Bila email notifikasi gagal terkirim (misalnya pengaturan SMTP salah), aksinya tetap berjalan, notifikasi tetap tampil di aplikasi, dan kegagalannya dicatat di `storage/logs/laravel.log`. Email verifikasi dan reset kata sandi tetap menampilkan galat bila gagal.

Admin sistem bisa menutup pendaftaran mandiri di halaman Identitas Aplikasi, lalu membuat akun satu per satu atau mengimpornya dari templat Excel di menu Pengguna. Templat impor berisi kolom kata sandi awal, yang wajib diganti pengguna saat pertama kali masuk; hapus file itu setelah diimpor.

Akun yang mendaftar sendiri harus membuka tautan verifikasi di emailnya sebelum bisa memakai aplikasi. Selama server email belum diatur, tautan itu ada di `storage/logs/laravel.log`.

## Menjalankan di server produksi

Ubah `.env` dari contoh lokal:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://alamat-aplikasi-kampus
LOG_LEVEL=warning
SESSION_SECURE_COOKIE=true
```

Setelah masuk sebagai admin sistem, atur server email di **Sistem > Email** dan kirim email uji, karena pendaftaran butuh email verifikasi. Jalankan aplikasi hanya lewat HTTPS dan arahkan web server ke folder `public/`.

```sh
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan key:generate   # hanya sekali, saat pertama memasang
php artisan migrate --force
php artisan optimize
```

Cron tidak wajib: pengingat, notifikasi pengumuman, pembersihan log, dan pencadangan otomatis dijalankan oleh kunjungan ke aplikasi (lihat **Perintah terjadwal**). Bila server punya cron, boleh tambahkan `* * * * * cd /path/aplikasi && php artisan schedule:run`.

Jika menjalankan `php artisan db:seed --force` untuk membuat akun contoh, segera masuk dengan setiap akun contoh dan ganti kata sandinya, atau nonaktifkan akun yang tidak dipakai. Sebelum diganti, siapa pun yang tahu kata sandi `password` bisa masuk dan menggantinya lebih dulu.

## Alur hibah

1. **Pengajuan.** Dosen membuat proposal di menu Proposal, lalu mengirimnya untuk pengesahan setelah semua anggota dosen mengonfirmasi.
2. **Pengesahan.** Kaprodi atau dekan dari unit ketua mengesahkan atau mengembalikan di menu Pengesahan. Proposal lalu berstatus Diajukan.
3. **Seleksi administrasi.** Admin meloloskan (status Direview), mengembalikan dengan batas perbaikan (Dikembalikan), atau menolak.
4. **Review.** Admin menugaskan dua reviewer di Admin > Penugasan reviewer. Reviewer mengisi penilaian di menu Review.
5. **Penetapan.** Di Admin > Penetapan dan SK, admin menetapkan proposal yang didanai beserta dananya (Disetujui), sisanya Tidak didanai, lalu mencatat nomor SK.
6. **Kontrak.** Admin mencatat kontrak di Admin > Kontrak (Didanai), dan keuangan diberi tahu.
7. **Termin 1.** Keuangan mencatat pencairan termin 1 di menu Pencairan (Berjalan).
8. **Pelaksanaan.** Tim mengisi logbook di halaman pelaksanaan proposal. Ketua mengirim laporan kemajuan dan laporan keuangan termin 1 (Dimonev).
9. **Monev.** Admin menugaskan reviewer monev di Admin > Monev. Hasilnya dikirim ke ketua tanpa nama reviewer.
10. **Laporan akhir dan luaran.** Setelah hasil monev keluar, ketua melaporkan capaian luaran dan mengirim laporan akhir. Operator memeriksanya di menu Verifikasi.
11. **Termin 2.** Keuangan mencatat termin 2 bila laporan akhir sudah diverifikasi, setiap luaran wajib tervalidasi minimal submitted, dan hasil monev tidak Bermasalah. Proposal lalu Selesai.

Aturan tambahan:

- Ketua yang menunggak laporan kemajuan atau laporan akhir tidak bisa mengirim proposal baru.
- Usulan tahun berikutnya pada skema multitahun butuh hasil monev tahun sebelumnya yang tidak Bermasalah.
- Proposal yang lewat batas perbaikan ditutup otomatis.

Di kode, perpindahan status melewati `App\Services\AlurProposal` dan tercatat di `proposal_status_log`. Tiap tahap punya layanannya sendiri: `AlurReview`, `AlurPenetapan`, `AlurPencairan`, dan `AlurPelaksanaan`. Notifikasi dikirim lewat `App\Services\Pemberitahu`.

## Perintah terjadwal

| Perintah | Jadwal | Fungsi |
| --- | --- | --- |
| `proposal:tutup-lewat-batas` | setiap hari 00.10 | Menandai proposal yang lewat batas perbaikan sebagai Tidak didanai. |
| `pengumuman:kirim-notifikasi` | setiap 5 menit | Mengirim notifikasi pengumuman terjadwal yang sudah terbit. |
| `review:ingatkan` | setiap hari 07.00 | Mengingatkan reviewer tiga hari sebelum batas seleksi. |
| `laporan:ingatkan` | setiap hari 07.05 | Mengingatkan ketua 14, 7, dan 1 hari sebelum batas laporan kemajuan dan laporan akhir. |
| `model:prune` (log aktivitas) | setiap hari 01.00 | Menghapus log aktivitas yang lebih dari 12 bulan. |
| `cadangan:buat` | sesuai Sistem › Pencadangan | Mencadangkan basis data (dan berkas unggahan bila dipilih). |

Semua jadwal diatur di `App\Services\TugasBerkala`. **Tanpa cron** (shared hosting): setelah halaman terkirim, kunjungan ke aplikasi memeriksa paling sering sekali semenit tugas mana yang jatuh tempo lalu menjalankannya. Tiap tugas mencatat waktu terakhirnya, sehingga tetap berjalan sekali per periode walau jam tepatnya terlewat. **Dengan cron** (VPS): pasang `* * * * * cd /path/aplikasi && php artisan schedule:run`, lalu pilih pemicu *Cron server* di Sistem › Pencadangan. `schedule:run` memanggil `tugas:jalankan` tiap menit dengan hasil yang sama; bila cron tidak berjalan lebih dari satu jam, kunjungan kembali memicu tugas agar tidak terlewat. `TUGAS_LEWAT_KUNJUNGAN=false` mematikan pemicu kunjungan sepenuhnya. Pencadangan otomatis berjalan tiap 2 hari (bisa diubah) dihitung dari cadangan otomatis terakhir dan menyimpan 7 cadangan otomatis terbaru; cadangan manual tidak dihapus otomatis. Status tiap tugas terlihat di Sistem › Pencadangan.

**Salinan ke Google Drive.** Di Sistem › Pencadangan, admin sistem mengisi Client ID dan Client secret dari OAuth client (jenis *Web application*) di Google Cloud Console, dengan Google Drive API aktif dan redirect URI yang ditampilkan di halaman itu, lalu mengklik *Hubungkan akun Google*. Setelah itu setiap cadangan ikut diunggah ke folder *Cadangan Sisfotabmas* di Drive akun tersebut (izin `drive.file`, jadi aplikasi hanya melihat berkas buatannya sendiri). Cadangan otomatis yang dipangkas dari server juga dihapus dari Drive. Dengan akun Gmail pribadi, OAuth client bisa dibuat sendiri; dengan akun email institusi (Google Workspace), pembuatan proyek Google Cloud atau izin aplikasinya biasanya diatur admin Workspace, jadi hubungi pengelola akun institusi. Bila layar persetujuan OAuth berjenis *External*, ubah statusnya ke *In production*: izin berstatus *Testing* kedaluwarsa setelah 7 hari. Bila tidak ada cadangan yang diunduh atau terkirim ke Drive selama 7 hari, admin sistem melihat pengingat di setiap halaman.

## Integrasi luar

Semua integrasi bersifat opsional; aplikasi tetap berjalan tanpa koneksinya.

| Layanan | Dipakai untuk | Pengaturan |
| --- | --- | --- |
| SINTA | Skor SINTA, h-index, dan sitasi dosen. Bila akun API resmi diisi, tombol *Perbarui dari SINTA* di Profil Dosen memakai API. Bila belum, aplikasi membaca halaman profil publik SINTA paling sering sebulan sekali per dosen dengan User-Agent bot yang jujur. Dosen juga bisa menempelkan teks halaman SINTA-nya, atau mengisi dan mengoreksi metrik secara manual. | Sistem › Integrasi SINTA, atau `SINTA_API_*` dan `SINTA_USER_AGENT` di `.env`. Isian di aplikasi menimpa `.env`. |
| Crossref | Mengisi data publikasi dari DOI dan melengkapi karya hasil impor ORCID. | `services.crossref.url` |
| ORCID | Menampilkan karya di profil ORCID dosen untuk dipilih dan diimpor (maksimal 20 sekaligus, status Menunggu verifikasi). | `services.orcid.url` |
| Google Drive | Menyalin setiap cadangan ke folder *Cadangan Sisfotabmas*. | Sistem › Pencadangan (lihat di atas). |
| SMTP | Email verifikasi, reset kata sandi, dan notifikasi. | Sistem › Email, atau `MAIL_*` di `.env`. |

## Peran

Peran disimpan di tabel `roles` dan `user_roles`, sehingga satu akun bisa punya beberapa peran. Pendaftaran mandiri otomatis mendapat peran `dosen`; peran lain diberikan admin sistem.

| Kode | Untuk |
| --- | --- |
| `dosen` | Mengajukan proposal, mengisi logbook dan laporan. |
| `reviewer` | Menilai proposal saat seleksi dan laporan saat monev. |
| `pimpinan_unit` | Kaprodi atau dekan yang mengesahkan proposal dari unitnya. |
| `admin_lppm` | Mengelola skema, periode, seleksi, review, penetapan, kontrak, dan monev. |
| `operator` | Mengelola pengumuman, memverifikasi laporan akhir dan luaran, memantau pelaksanaan. |
| `keuangan` | Mencatat pencairan termin 1 dan termin 2. |
| `pimpinan` | Pimpinan LPPM atau institusi; membaca ringkasan di menu Ringkasan. |
| `admin_sistem` | Administrator aplikasi; mengelola akun dan peran di menu Pengguna. |

Batasi rute dengan middleware `role`, misalnya `->middleware('role:admin_lppm,reviewer')`. Di kode, gunakan `$user->hasRole(Role::REVIEWER)` dan `$user->assignRole(Role::DOSEN)`.

## Tampilan

Tata letak meniru [Dash UI TailwindCSS](https://github.com/codescandy/dashui-tailwindcss) dari Codescandy (lisensi MIT): menu samping gelap, bilah atas dengan notifikasi dan foto profil, palet abu-abu dan indigo Dash UI, serta ikon [Feather](https://feathericons.com). Komponen Blade yang dipakai ulang:

- `<x-ikon nama="calendar" />` menampilkan ikon Feather.
- `<x-kartu judul="..." ikon="..." />`, `<x-input-label ... ikon="..." />`, `<x-primary-button ikon="save">`, dan `<x-tombol-tautan ikon="plus">` menerima ikon opsional.
- `<x-avatar :user="$user" />` menampilkan foto profil, atau inisial nama bila belum ada foto. Foto diunggah di halaman Profil dan disimpan di disk bawaan (privat), lalu disajikan lewat rute `foto-profil.show` untuk pengguna yang masuk.
- Tabel daftar diberi atribut `data-tabel-data` agar memakai [DataTables](https://datatables.net) (cari, urut, dan halaman di peramban). Kolom tanpa judul (aksi) tidak bisa diurutkan; baris "belum ada data" dari `@forelse` dipakai sebagai pesan tabel kosong.

## Riwayat penambahan fitur

- **#49 sampai #50** Server email diatur di aplikasi (Sistem > Email) dengan email uji; email notifikasi yang gagal hanya dicatat dan alur tetap berjalan.
- **#47 sampai #48** Salinan cadangan ke Google Drive, status koneksi Drive, dan pengingat bila cadangan tidak diunduh atau dikirim selama 7 hari.
- **#46** Cetak PDF dari templat yang disunting di aplikasi.
- **#45** Impor publikasi lewat DOI (Crossref) dan ORCID.
- **#44** Menu sendiri untuk Produk & Prototipe dan Modul Ajar.
- **#43** Pencadangan otomatis dan tugas berkala tanpa cron, dengan pilihan cron untuk VPS.
- **#42** Log aktivitas sistem.
- **#41** Batas domain email pendaftaran dan pengaturan API SINTA di aplikasi.
- **#40** Kuota keterlibatan per tahun dan larangan mengajukan di skema yang sama.
- **#32, #38, #39** Metrik SINTA dari API resmi, halaman profil sebulan sekali, tempel teks, atau isi manual.
- **#33 sampai #37** Riwayat Penelitian dan Riwayat PkM, master mitra dan wilayah, Rekap Penelitian & PkM, impor dan ekspor Excel riwayat, serta tata letak dua kolom Profil Dosen.
- **#28 sampai #31** Menu Data Dosen, Akun dan Profil Dosen, aktif atau nonaktif akun, verifikasi karya oleh LPPM atau operator, dan halaman error kustom.
- **#22 sampai #27** Identitas aplikasi, sidebar yang bisa diciutkan, verifikasi email dan ganti kata sandi saat login pertama, sakelar pendaftaran, impor pengguna dari Excel, tombol tampilkan kata sandi, serta notifikasi dan modal konfirmasi.
- **#18 sampai #21** Tampilan Dash UI, DataTables, ikon, foto profil, data master, menu berkelompok, riwayat pendidikan, dan unduh Excel.
- **#11 sampai #17** Halaman pimpinan dan admin sistem, publikasi, HKI, dan paten, serta menu Pelaksanaan.
- **#10** Laporan akhir dengan laporan keuangan 100%, capaian dan validasi luaran, menu Verifikasi, pencairan termin 2, pengingat batas laporan, blokir pengusul yang menunggak laporan, dan syarat monev untuk usulan multitahun.
- **#9** Logbook, laporan kemajuan, monev oleh satu reviewer tanpa identitas tim, dan menu Pemantauan untuk operator.
- **#8** Pencatatan kontrak, pencairan termin 1 oleh keuangan, dan pengesahan yang dibatasi ke unit tiap kaprodi atau dekan.
- **#7** Pengumuman dan templat dokumen, notifikasi di setiap langkah alur, penugasan dua reviewer dengan penilaian tanpa identitas tim, peringkat, penetapan pendanaan, dan SK.
- **Sebelumnya** Rancangan basis data, peran pengguna, profil dosen, pengajuan proposal, pengesahan, dan seleksi administrasi.

## Tes

```sh
php artisan test
vendor/bin/pint --test
```

## Donasi

LENTERA gratis dipakai dengan lisensi MIT. Bila aplikasi ini bermanfaat bagi kampus Anda dan ingin mendukung pengembangannya, donasi sukarela bisa dikirim ke:

| Bank | Nomor rekening | Atas nama |
| --- | --- | --- |
| BCA | `011-511-5281` | Betta Wahyu R.M |

Pastikan nama penerima yang muncul saat transfer adalah **Betta Wahyu R.M**. Pengembang tidak pernah meminta kata sandi, kode OTP, atau data akun bank Anda, dan donasi tidak ditukar dengan akses atau fitur khusus. Saya ucapkan terima kasih atas dukungannya.
