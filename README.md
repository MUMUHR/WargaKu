<p align="center">
  <img src="public/Logo_WargaKu.png" width="84" alt="Logo WargaKu">
</p>

<h1 align="center">WargaKu</h1>

<p align="center">
  Aplikasi web pengelolaan data kependudukan, pengumuman, iuran bulanan, dan surat pengantar untuk lingkungan RT 04.
  <br>
  Proyek PBL-TRPL102, Program Studi Teknologi Rekayasa Perangkat Lunak, Politeknik Negeri Batam.
</p>

<p align="center">
  <img src="https://img.shields.io/badge/PHP-8.2%2B-777BB4?style=flat-square&logo=php&logoColor=white" alt="PHP 8.2+">
  <img src="https://img.shields.io/badge/Laravel-12-FF2D20?style=flat-square&logo=laravel&logoColor=white" alt="Laravel 12">
  <img src="https://img.shields.io/badge/MySQL-InnoDB-4479A1?style=flat-square&logo=mysql&logoColor=white" alt="MySQL InnoDB">
  <img src="https://img.shields.io/badge/CSS-Vanilla_Tokens-15803D?style=flat-square" alt="Vanilla CSS">
</p>

<p align="center">
  <img src="public/images/preview-wargaku.jpg" alt="Tampilan Halaman Utama WargaKu" width="100%">
</p>

## Tentang Proyek

WargaKu dibangun untuk menggantikan pencatatan manual di tingkat RT (buku kas, data KK di spreadsheet terpisah, dan pengajuan surat pengantar lewat pesan singkat) ke dalam satu aplikasi web dengan dua peran: Warga dan Admin RT.

Satu akun login mewakili satu Kartu Keluarga (KK) menggunakan 16 digit NIK pemilik akun aktif. Seluruh anggota dalam KK tersebut dapat melihat data keluarga, mengajukan surat pengantar, dan memantau riwayat iuran 12 bulan dari akun yang sama. Pengumuman berstatus `publish` tetap bisa dibaca langsung di halaman utama tanpa login.

## Modul Utama

| Modul | Sisi Warga | Sisi Admin RT |
| :--- | :--- | :--- |
| Pengumuman | Membaca pengumuman berstatus `publish` di halaman utama dan halaman `/pengumuman` tanpa login. | Menambah, menyunting, menghapus, mengunggah thumbnail, serta mengatur status `publish` atau `draft`. |
| Data Warga & KK | Melihat daftar anggota KK, mengajukan perubahan biodata, pindah KK, atau tambah anggota baru disertai unggah berkas bukti. | Mengelola seluruh KK dan anggota, memverifikasi pengajuan warga, menangani mutasi `pindah_kk`, dan mereset sandi akun KK. |
| Iuran Bulanan | Memantau tabel status iuran 12 bulan (Lunas, Belum Lunas, atau N/A untuk bulan sebelum KK terdaftar). | Mencatat pelunasan, menyaring tunggakan per bulan dan status ekonomi, serta mengubah tarif standar iuran bulanan. |
| Surat Pengantar | Mengajukan surat untuk anggota dalam satu KK (biodata terisi otomatis dari data master) dan mengunduh PDF setelah disetujui. | Melihat pratinjau surat A4, menyetujui dengan penomoran otomatis, atau menolak disertai alasan. |

## Aturan Bisnis yang Diterapkan

- **Satu akun bersama per KK:** Seluruh anggota keluarga terhubung ke satu `user_id` dengan `username` berupa NIK pemilik akun aktif.
- **Transfer akun otomatis:** Jika pemilik akun keluar dari status `hidup` (meninggal, pindah rumah, atau pindah KK), kepemilikan akun otomatis dialihkan ke anggota hidup lain berdasarkan urutan Kepala Keluarga, Pasangan, Anak usia 17 tahun ke atas, lalu anggota tertua tanpa mengubah kata sandi. Jika tidak ada anggota hidup tersisa, akun dihapus.
- **Penomoran surat sekuensial:** Surat yang disetujui mendapat nomor resmi berformat `NNN/SP/RT04/BULAN_ROMAWI/TAHUN` dan kembali ke `001` setiap awal tahun. Surat yang sudah disetujui bersifat arsip permanen dan tidak dapat dibatalkan.
- **Lazy generation iuran 12 bulan:** Tagihan tahun berjalan dibuat otomatis untuk KK aktif mulai dari bulan pendaftaran KK tersebut. Bulan sebelum pendaftaran ditampilkan sebagai `N/A` tanpa membuat baris kosong di database.
- **Mutasi pindah KK tanpa duplikasi:** Warga yang pecah KK diubah statusnya menjadi `pindah_kk`, lalu dipindahkan ke `keluarga_id` baru saat mendaftar KK baru atau ditambahkan oleh Admin RT.
- **Berkas bukti privat:** Dokumen pendukung pengajuan warga disimpan pada disk privat `storage/app/private/bukti` dan tidak dapat diakses langsung melalui URL publik.

## Arsitektur & Teknologi

WargaKu memakai arsitektur MVC Laravel 12 dengan pemisahan logika bisnis ke dalam Service Layer agar controller tetap ringkas:

- `app/Services/KependudukanService.php` menangani pengelolaan KK, koreksi data master warga, mutasi `pindah_kk`, dan reset kata sandi.
- `app/Services/PengajuanPerubahanService.php` menangani perbandingan data lama vs data baru (JSON), penyimpanan bukti privat, dan verifikasi dua fase.
- `app/Services/IuranService.php` menangani pembentukan tagihan tahun berjalan, pencatatan pelunasan, dan pembaruan tarif standar.

Bagian antarmuka memakai Blade Templates dan Vanilla CSS dengan design tokens (`public/css/tokens.css`, `base.css`, `components.css`) serta Boxicons tanpa bergantung pada framework CSS eksternal. Basis data menggunakan MySQL (InnoDB) dengan 7 tabel inti (`users`, `keluargas`, `wargas`, `riwayat__perubahans`, `surats`, `iurans`, `pengumumen`) berstandar kunci `INT UNSIGNED`.

## Instalasi Lokal

Pastikan di komputer sudah terpasang PHP 8.2+, Composer 2.x, dan MySQL/MariaDB (misalnya lewat XAMPP).

```bash
git clone <url-repositori> WargaKu
cd WargaKu
composer install
```

Salin file konfigurasi lingkungan lalu sesuaikan koneksi MySQL (buat database kosong `wargaku_db` terlebih dahulu):

```bash
cp .env.example .env
```

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=wargaku_db
DB_USERNAME=root
DB_PASSWORD=
```

Jalankan setup kunci aplikasi, migrasi, seeder, tautan penyimpanan gambar, lalu nyalakan server lokal:

```bash
php artisan key:generate
php artisan migrate:fresh --seed
php artisan storage:link
php artisan serve
```

Buka `http://127.0.0.1:8000` di browser.

### Akun Bawaan Seeder

| Peran | Username / NIK | Kata Sandi |
| :--- | :--- | :--- |
| Admin RT 04 | `adminrt` | `admin123` |
| Warga (KK Budi Santoso) | `3271048809920001` | `3271048809920001` |

Jika hanya ingin membuat ulang akun admin tanpa menghapus data warga, jalankan:

```bash
php artisan db:seed --class=AdminSeeder
```

## Pengujian

Pengujian fitur dan unit ditulis menggunakan Pest PHP 3. Jalankan seluruh suite dengan:

```bash
php artisan test
```

## Tim Pengembang

**Manajer Proyek:** Iqbal Afif, A.Md.Kom (`NIK: 222332`)

| Nama Anggota | NIM | Peran |
| :--- | :--- | :--- |
| Teuku Azman Muharsyah | 4342601012 | Ketua Tim, Back-end & Integrasi |
| Anders Pether Johnston Bantara | 4342601009 | Back-end & Pengelolaan Data |
| Affan M Faqih | 4342601006 | Front-end & Modul Iuran |
| Jacksan Chandra Wijaya | 4342601010 | Desain UI/UX & Front-end |
| Jesisca Stefany Parapat | 4342601011 | Analisis Kebutuhan (SRS) & Dokumentasi |
| Aira Hutagalung | 4342601008 | Desain UI/UX & Pengujian |
