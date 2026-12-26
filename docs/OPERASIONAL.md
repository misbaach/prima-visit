# Operasional — deploy, update, backup & pemeliharaan

Panduan menjalankan Prima Field di server dan laptop. Instalasi lokal untuk pengembangan ada di [README](../README.md#mulai-cepat-laptop--laragon).

## Daftar isi

1. [Lingkungan](#1-lingkungan)
2. [Pemasangan pertama di cPanel](#2-pemasangan-pertama-di-cpanel)
3. [Memasang update](#3-memasang-update)
4. [Migrasi database di server](#4-migrasi-database-di-server)
5. [Tugas terjadwal (cron)](#5-tugas-terjadwal-cron)
6. [Backup & pemulihan](#6-backup--pemulihan)
7. [Pengamanan server](#7-pengamanan-server)
8. [Membagikan dari laptop (tanpa hosting)](#8-membagikan-dari-laptop-tanpa-hosting)
9. [Pemecahan masalah](#9-pemecahan-masalah)

---

## 1. Lingkungan

| | Produksi | Laptop (pengembangan) |
|---|---|---|
| Server web | cPanel + LiteSpeed (CloudLinux), situs di `public_html` | Laragon (nginx) — `http://offline_primaderma.test` |
| PHP | **8.3** (PHP Selector CloudLinux) | 8.1 (Laragon); 8.3 tersedia berdampingan untuk uji |
| Database | MySQL/MariaDB cPanel, nama berawalan akun (`ufienter_…`) | MySQL 8.0 Laragon, `offline_primaderma` |
| Mode aplikasi | `production` (otomatis) | `development` hanya bila diakses dari laptop sendiri |
| Konfigurasi rahasia | `application/config/database.local.php` | `database.local.php` atau environment variable |
| Akses Terminal/SSH | **Tidak ada** — semua lewat File Manager, phpMyAdmin, Cron Jobs | — |

Mode ditentukan di `index.php`: tanpa `CI_ENV`, aplikasi berjalan `development` **hanya** bila diakses dari 127.0.0.1 dengan host `localhost` / `*.test` dan bukan lewat proxy; selain itu `production` (error disembunyikan, login cepat mati, `migrate fresh` ditolak).

---

## 2. Pemasangan pertama di cPanel

1. **PHP:** cPanel → *Select PHP Version* → **8.3**. Tab *Extensions*: `nd_mysqli` + `mysqlnd` (jangan aktifkan `mysqli` bersamaan dengan `nd_mysqli` — bentrok), `gd`, `mbstring`, `intl`, `fileinfo`, `openssl`, `dom`, `xml`, `zip`, `curl`, `exif`, **`opcache`** (wajib untuk kecepatan: tanpa OPcache setiap permintaan mengompilasi ulang seluruh kode framework — diukur ±30% lebih lambat per halaman). Pastikan *Per Domain Settings* domain mengikuti *account default*.
2. **Database:** *Manage My Databases* → buat database & user, beri **ALL PRIVILEGES**. Impor struktur lewat phpMyAdmin (hasil `php index.php migrate` + `migrate seed` yang di-dump dari laptop).
3. **File:** unggah isi repo **tanpa** `node_modules/`, `tools/`, `.git/`, `application/config/database.local.php` laptop, log, sesi, dan `uploads/signatures/`. Folder `vendor/` **wajib** ikut (hasil `composer install --no-dev`; server tidak menjalankan Composer). `assets/css/app.css` hasil `npm run build` juga wajib ikut.
4. **Kredensial:** buat `application/config/database.local.php` di server:
   ```php
   <?php
   defined('BASEPATH') OR exit('No direct script access allowed');
   $db_local = array(
       'hostname' => 'localhost',
       'database' => 'ufienter_primafield',
       'username' => 'ufienter_primafield',
       'password' => '…',
   );
   ```
   File ini dibaca `application/config/database.php`; environment variable `DB_HOST`/`DB_NAME`/`DB_USER`/`DB_PASS` (bila ada) didahulukan.

   **Wajib juga:** salin `application/config/app.local.example.php` menjadi `app.local.php` dan isi `hosts` dengan domain situs (mis. `array('ufienterprise.com', 'www.ufienterprise.com')`). Mode production hanya memakai host terdaftar untuk tautan (pengaman *Host header injection*). **Tanpa file ini semua tautan mengarah ke `localhost`** dan log mencatat `PF_APP_HOSTS belum diisi`. Kunci `encryption_key` boleh kosong (library Encryption belum dipakai). Env `PF_APP_HOSTS` / `PF_ENCRYPTION_KEY` hanya cadangan bila file tidak mengisinya.
5. **Folder bisa ditulis web server:** `application/cache/`, `application/cache/sessions/`, `application/logs/`, `uploads/`.
6. **HTTPS:** *SSL/TLS Status* → AutoSSL harus hijau **sebelum** `.htaccess` memaksa HTTPS.
7. **Login pertama:** akun Admin dari `migrate seed` (kata sandi acak, wajib diganti saat login).
8. **Cek keamanan dari luar:** alamat seperti `/application/config/database.php`, `/vendor/autoload.php`, `/database.sql`, `/.env` **tidak boleh** menampilkan isi file (403 atau diarahkan ke login).
9. Pasang [cron](#5-tugas-terjadwal-cron) dan [backup](#6-backup--pemulihan).

---

## 3. Memasang update

Server tidak memakai Git; update dikirim sebagai **zip berisi file yang berubah saja**.

### Menyiapkan paket (developer)

1. Pastikan semua uji lulus (`bash tools/tests/run.sh e2e`), semua PR sudah di-merge ke `main` (pemeriksaan GitHub ✔), dan
   `assets/css/app.css` sudah dibangun ulang (`npm run build`) bila ada perubahan view/kelas Tailwind.
2. Buat paket dengan **satu perintah** dari Git Bash (`main` terbaru):
   ```bash
   bash tools/release/paket.sh                      # selisih dari tag rilis terakhir (v*) ke HEAD
   bash tools/release/paket.sh --dari 1c0d331       # rilis pertama / server belum bertag: sebutkan commit server
   ```
   Hasil di `Documents\prima-field-cpanel\` (di luar repo):
   - `update-vYYYY.MM.N.zip` — hanya berkas aplikasi yang berubah (`application/`, `system/`, `assets/`, `index.php`), isi
     **persis commit** (`git archive`, bukan working tree), path `/` yang benar di Linux, hash commit di komentar zip;
   - `RILIS-vYYYY.MM.N.md` — daftar PR, migrasi baru & versi database, berkas yang harus **dihapus** di server, langkah manual
     yang terdeteksi (`.htaccess`, `composer.lock`/vendor, contoh `*.local.php` baru, `Cron.php` berubah), SHA-256 paket.

   Skrip **menolak** membuat paket bila ada berkas rahasia/data (`*.local.php`, dump SQL, `skin-photo.key`, log, sesi,
   unggahan) atau galat sintaks di PHP 8.3 (versi server). `tools/`, `docs/`, `.github/` tidak pernah ikut.
3. Tulis panduan pemasangan `PANDUAN-UPDATE-<versi>.md` dari catatan rilis (bahasa awam, langkah cPanel & tabel cek).
4. `.htaccess` tidak pernah ditimpa dari paket — bila berubah, kirim **isi blok lengkap** untuk ditempel.
5. **Setelah terpasang & dicek di server**, tandai versinya (perintah dicetak skrip), supaya paket berikutnya otomatis
   dihitung dari sini:
   ```bash
   git tag -a v2026.12.1 <commit> -m "Rilis v2026.12.1 (terpasang di server)" && git push origin v2026.12.1
   ```

### Memasang (di cPanel)

1. File Manager → `public_html` → cadangkan folder yang akan ditimpa (*Compress* → *Download* → hapus zip cadangan dari server).
2. *Upload* zip update → klik kanan → *Extract* → tujuan **`/public_html`** (tanpa nama folder tambahan) → hapus zip-nya.
3. Bila ada migrasi: lihat [§4](#4-migrasi-database-di-server).
4. Cek di jendela Incognito: login, halaman yang berubah, unduh PDF/Excel. CSS/JS memakai `?v=<waktu ubah file>`, jadi browser otomatis mengambil versi baru.
5. **Batal:** unggah & ekstrak zip cadangan ke `/public_html`.

### Mode perawatan (opsional, saat update besar)

Selama berkas **`application/perawatan.flag`** ada, semua halaman web menjawab **503 "Prima Field sedang diperbarui"** (permintaan
AJAX mendapat JSON). Dicek paling awal, sebelum database — jadi tetap tampil walau migrasi atau ekstrak zip belum selesai.
Perintah CLI (cron migrasi, backup, sinkron UFI/Jubelio) **tidak** terpengaruh.

1. **Nyalakan:** File Manager → `public_html/application` → *+ File* → nama **`perawatan.flag`** (isi boleh kosong) → *Create New File*.
2. Pasang update seperti di atas (langkah 1–3). Semua pengguna — termasuk Admin — melihat halaman perawatan, jadi pengecekan langkah 4 dilakukan setelah langkah 3 di bawah.
3. **Matikan:** hapus berkas `application/perawatan.flag`, lalu cek di jendela Incognito.

> Lupa menghapus berkas = aplikasi tetap tertutup. Berkas ini tidak pernah ikut paket rilis (ada di `.gitignore`).
> Di laptop letaknya sama (`application/perawatan.flag`); uji otomatis memakai folder `PF_STORAGE_DIR` sendiri.

> **Update pertama yang membawa `app.local.php` (domain situs dihapus dari kode):** buat `application/config/app.local.php` (lihat §2 langkah 4) **sebelum / bersamaan** dengan mengekstrak paket. Tanpa file itu login mengarah ke `localhost`.

> **Update pertama yang membawa versi sesi wajib (migrasi 058 + `MY_Controller::_same_session_version`):** semua pengguna **keluar sekali** setelah update dan harus login ulang, karena sesi lama belum punya versi. Beri tahu tim sebelumnya. "Ingat saya" tetap berlaku (versi ditulis saat token dipakai).

---

## 4. Migrasi database di server

Migrasi hanya bisa dijalankan dari CLI (`Migrate` menolak akses web — 404). Tanpa Terminal, jalankan **sekali** lewat Cron Jobs:

1. **Backup database dulu** (jalankan cron backup manual atau *Export* di phpMyAdmin).
2. cPanel → *Cron Jobs* → *Add New Cron Job* → *Once Per Minute*, Command:
   ```
   cd $HOME/public_html && /opt/alt/php83/usr/bin/php index.php migrate >> application/logs/migrate.log 2>&1
   ```
3. Tunggu 1–2 menit, lalu **hapus cron itu**.
4. Buka `application/logs/migrate.log` (File Manager → View): harus berakhir `Migrasi selesai (versi NN).`

Aturan menulis migrasi ada di [README → Menambah fitur](../README.md#menambah-fitur-langkah-demi-langkah). **Jangan pernah** menjalankan `migrate fresh` / `migrate demo` di server — keduanya menghapus data dan sengaja ditolak untuk database yang namanya tidak berakhiran `_test`.

---

## 5. Tugas terjadwal (cron)

`php index.php cron harian` (`Cron::harian`, CLI saja) menjalankan daftar tugas `Cron::TASKS`: **menutup kunjungan Team Leader yang lupa check-out** (status *Ditutup Otomatis*, jam 23:59:59 hari kunjungan) mencatat stok produk jual & sample menipis ke log, membuat follow up WhatsApp Retail otomatis, dan **mencoba ulang foto Mark-Vu** yang belum terunduh (`markvu_foto`, migrasi 103 — juga bisa dijalankan sendiri: `php index.php cron markvu_foto`; tidak perlu cron baru). **Wajib dipasang** (sejak 24 Nov 2026, keputusan D3 → opsi B): aplikasi web tidak lagi menutup kunjungan saat halaman dibuka.

- Tiap tugas berjalan terpisah: bila satu gagal, tugas lain tetap jalan dan kegagalannya tercatat di `application/logs/` (`[cron <tugas>]`).
- Waktu selesai dicatat di `app_settings` (`cron_harian_terakhir`). Admin mendapat notifikasi bila tugas harian **belum pernah** berjalan atau **≥ 2 hari** tidak berjalan; statusnya tampil di **Pengaturan → Kesehatan sistem** (`/pengaturan/kesehatan`; alamat lama `/pengaturan/harian` dialihkan).
- **Rotasi log** (`rapikan_log`, sejak 26 Des 2026): log aplikasi `application/logs/log-*.php` lebih dari **30 hari** dihapus; keluaran cron (`cron.log`, `ufi.log`, `jubelio.log`, `migrate.log`, …) lebih dari **1 MB** dipangkas ke **256 KB** terakhir. Batas di `config/kesehatan.php`.
- **Kesehatan sistem** (`cek_kesehatan`, terakhir, setelah waktu selesai dicatat): tujuh cek — tugas harian, sinkron data pabrik (gagal / > 3 jam), sinkron Jubelio, **backup database** (`~/backups/db-*.sql.gz`: belum ada / < 1 KB / > 30 jam), **backup foto** (`foto-*.tar.gz`), **salinan Google Drive** (`~/backups/rclone.log` basi > 30 jam atau ada `ERROR` di jalan terakhir), dan **galat aplikasi** kemarin + hari ini (galat PHP & database; 404 dan stok menipis tidak dihitung). Bila ada yang *Perlu dicek*, **semua Admin aktif menerima satu email ringkas** (SMTP yang sama dengan surat) — masalah yang sama tidak dikirim ulang di hari yang sama. Email & halaman hanya berisi judul, status dan jumlah; pesan log tidak pernah dikirim. Email hanya dikirim dari server Linux: laptop (Windows, staging) hanya menampilkan status di halaman. Bisa dijalankan sendiri: `php index.php cron cek_kesehatan`. Lembar keputusan: [2026-12-26-kesehatan-sistem](keputusan/2026-12-26-kesehatan-sistem.md).
- Memakai akun database web (hak data saja, lihat §7); hanya `migrate` yang memakai akun migrasi.

**Server (cPanel → Cron Jobs):**

```
5 0 * * *  cd $HOME/public_html && /opt/alt/php83/usr/bin/php index.php cron harian >> application/logs/cron.log 2>&1
```

**Laptop (Task Scheduler):** `powershell -NoProfile -ExecutionPolicy Bypass -File tools\cron\install-tugas-harian.ps1` — tugas "Prima Field - Tugas Harian" pukul 00:05 & 12:00 (berjalan saat laptop menyala bila jadwal terlewat).

Perintah terpisah: `php index.php cron tutup_kunjungan`, `php index.php cron cek_stok`, `php index.php cron rapikan_log`, `php index.php cron cek_kesehatan`. Di cPanel CloudLinux, path PHP 8.3 CLI adalah `/opt/alt/php83/usr/bin/php`.

### Sinkron data pabrik (API United Farmatic) — setiap jam

Data toko, karyawan, absensi & jadwal (menyusul: produk) diambil dari API pabrik, keputusan 2 Des 2026: **pabrik selalu menang**. `php index.php cron ufi` menjalankan jenis yang aktif (`Ufi_sync_model::FEEDS`, saat ini **toko, karyawan, absensi, jadwal**, berurutan); tiap jenis terpisah dan tercatat di tabel `ufi_sync_runs`. Tiap jenis = satu model yang menerapkan interface `Ufi_feed` (`endpoint`, `request_body`, `sync`, `summary`); absensi & jadwal berbagi induk `Ufi_record_model` (penautan kode pabrik, simpan per kunci, jam ke WIB). Menambah jenis baru (mis. produk) cukup membuat model `Ufi_feed` lalu mendaftarkannya di `FEEDS`. Status & tombol **Sinkron sekarang** ada di **Pengaturan → Sinkron data pabrik**.

**Server (cPanel → Cron Jobs), setiap jam:**

```
15 * * * *  cd $HOME/public_html && /usr/local/bin/php index.php cron ufi >> application/logs/ufi.log 2>&1
```

**Pengaturan API** di `application/config/app.local.php` (contoh: `app.local.example.php`; tidak masuk git & paket update):

```php
'ufi_api' => array(
	'base_url'      => 'https://ufiapi.unitedfarmatic.com/api/ba-modules-report/',
	'token'         => '',   // header BZ-TOKEN — isi bila vendor sudah mewajibkan token
	'session_token' => '',   // header sessionToken
),
```

Tanpa `ufi_api`, alamat bawaan produksi dipakai tanpa token. Uji otomatis memakai `PF_UFI_API_BASE=file://…/tools/tests/fixtures/ufi/` (berkas tiruan), tidak pernah memanggil API sungguhan.

**Aturan toko** (`Ufi_store_model::sync`):
- Cocok lewat `stores.kode_pabrik`, lalu lewat **kode** manual = kode pabrik (toko yang diinput Admin dengan kode pabrik ikut tertaut, tidak dobel). Isi kode pabrik saat menginput toko manual.
- Nama (HURUF BESAR), kota, alamat, koordinat & status pabrik (`aktif_pabrik`) mengikuti pabrik — status AKTIF di Prima Field = ada BA ditugaskan & tidak ditutup pabrik (migrasi 066, FITUR §15); **retailer tetap diatur di Data Master** (toko baru: *BELUM DITENTUKAN*). Edit nama/alamat toko pabrik di Prima Field akan tertimpa sinkron berikutnya.
- Kota yang belum ada dibuat otomatis (kode = 3 huruf awal nama) dan disebut di ringkasan — periksa kode & provinsinya di Data Master Kota.
- Toko yang hilang dari jawaban API ditandai ditutup pabrik (`aktif_pabrik = 0` → nonaktif), **kecuali** separuh atau lebih toko tertaut hilang (jawaban API diduga tidak lengkap) — penonaktifan ditahan & disebut di ringkasan. Jawaban kosong = sinkron gagal, tidak ada yang diubah.

**Aturan karyawan → akun** (`Ufi_employee_model::sync`, migrasi 062 `users.dari_pabrik` & `users.kode_pabrik`):
- Dicocokkan lewat **email** (huruf besar/kecil diabaikan). Buat akun tim dengan **email kantor yang sama dengan di sistem pabrik**; akun dengan email lain tidak tertaut, dan sinkron akan membuat akun baru untuk karyawan itu.
- Peran dari jabatan: BEAUTY ADVISOR → BA, TEAM LEADER BA → Team Leader, SALES MANAGER BA → Manager Retail. Jabatan lain, karyawan tanpa email, dan karyawan berstatus selain *Published* dilewati (dirinci di ringkasan).
- Akun baru: kata sandi acak + wajib diganti. Admin membagikannya lewat **Pengguna → Reset sandi**, dan mengatur **kota tugas** BA/TL (tidak ada di data pabrik).
- Akun lama: hanya **nama, peran & status aktif** yang mengikuti pabrik; kota, no. HP, tanda tangan & PIN tidak disentuh. **Akun Admin tidak pernah diubah atau dinonaktifkan.**
- Akun tertaut yang tidak ada lagi di pabrik dinonaktifkan (token "ingat saya" dihapus), dengan pengaman yang sama seperti toko.

**Aturan absensi** (`Ufi_absensi_model::sync`, endpoint `visit_store`, migrasi 063 tabel `ufi_absensi`, halaman **Absensi Pabrik** untuk Admin & Manager Retail):
- Tiap sinkron meminta **60 hari terakhir** (`Ufi_absensi_model::DAYS`). Kunci catatan: kode kunjungan pabrik; bila kosong, sidik kode karyawan + toko + tanggal + jam masuk. Catatan yang sama diperbarui (pabrik menang), tidak dobel. Catatan lama tidak pernah dihapus, termasuk saat jawaban kosong (kosong bukan galat).
- Disimpan **apa adanya** (kode karyawan & toko pabrik), jam diubah ke WIB. Baris tanpa kode karyawan, kode toko atau tanggal dilewati (disebut di ringkasan).
- **Penautan diulang tiap sinkron:** ke akun lewat `users.kode_pabrik`, ke toko lewat `stores.kode_pabrik`. Saat ini kode karyawan dari vendor masih kosong & kode toko berbeda (STR- vs OTL), jadi banyak catatan berlabel *belum tertaut*; begitu vendor menyeragamkan kode, catatan lama ikut tertaut otomatis.
- Halaman **Log absensi** (`absensi-pabrik`) hanya untuk pemegang `wilayah.nasional`, karena catatan yang belum tertaut belum bisa dibatasi per kota. Di menu, ia menjadi tab di **Jadwal & Kehadiran**.

**Aturan jadwal** (`Ufi_jadwal_model`, endpoint `planning_store`, migrasi 064 tabel `ufi_jadwal`, halaman **Jadwal & Kehadiran** `jadwal-pabrik`):
- **Vendor belum mengirim jadwal maupun contoh jawaban** (per 2 Des 2026 jawabannya kosong). Nama field ditebak dari pola `visit_store` dan dicocokkan longgar lewat `Ufi_jadwal_model::FIELDS` (huruf besar, spasi & tanda baca diabaikan; tiap kolom punya beberapa kemungkinan nama). Baris asli disimpan utuh di `ufi_jadwal.data_mentah`.
- Bila jadwal mulai datang tetapi **tidak satu baris pun terbaca**, sinkron Jadwal **Gagal** dengan pesan *"Format jadwal dari pabrik belum dikenali … Field yang diterima: …"* (terlihat di Pengaturan → Sinkron data pabrik, `/pengaturan/pabrik`). Perbaikannya: tambahkan nama field itu di `FIELDS`, lalu sinkron ulang. Jawaban kosong bukan galat (ringkasan: *jadwal dari pabrik masih kosong*).
- Meminta **60 hari ke belakang s.d. 30 hari ke depan**. Kunci: kode jadwal pabrik; bila kosong, sidik karyawan + toko + tanggal + jam mulai. Jadwal di jendela itu yang tidak ada lagi di jawaban API **dihapus** (jadwal batal tidak menjadi "Tidak hadir"); jawaban kosong tidak menghapus apa pun. Penautan ke akun & toko sama seperti absensi.
- **Kehadiran** dihitung saat halaman dibuka, dengan mencocokkan jadwal ke absensi lewat **kode karyawan + tanggal + kode toko** (sama-sama kode pabrik, tidak perlu tertaut): *Hadir*; *Terlambat* bila masuk lebih dari `LATE_MINUTES` (15) menit setelah jam mulai; *Tidak hadir* bila tanggal sudah lewat tanpa absensi; *Terjadwal* untuk hari ini & ke depan. Absensi karyawan yang punya jadwal tetapi tidak cocok dengan jadwal mana pun tampil sebagai *Di luar jadwal*.
- **Cakupan:** BA hanya jadwalnya sendiri; TL jadwalnya sendiri + jadwal **BA** di toko kota yang dipegangnya (bukan jadwal TL lain); Admin & Manager Retail semua, termasuk yang belum tertaut. Artinya BA & TL baru melihat jadwalnya setelah **kode pabrik akunnya terisi** (lewat sinkron karyawan) dan toko tertaut.

**Titik sambung berikutnya:** produk (butuh token). Status vendor: memori/catatan di `docs/` & PR terkait.

### Sinkron penjualan POS Primaderma Center (Jubelio) — setiap jam

Migrasi 069 (FITUR §16, `docs/RANCANGAN-PDC.md` §4): transaksi kasir **JUBELIO-POS** Primaderma Center ditarik dari API
Jubelio (hanya-baca); pesanan marketplace ditarik terpisah sesudahnya (*Pesanan online* di bawah). `php index.php cron jubelio`
(`Jubelio_sync_model::run`) membaca order
selesai **sejak sinkron sukses terakhir** (paling sedikit 31 hari ke belakang — sejak 23 Des 2026; sebelumnya 3 hari, sehingga
order yang baru ditandai *Selesai* di Jubelio lebih dari 3 hari setelah transaksi bisa terlewat) lalu **satu potong riwayat lama (31 hari)** mundur
sampai tanggal `mulai` (bawaan 2025-07-01), jadi riwayat sejak awal memakai Jubelio tertarik bertahap dalam ±17 jam pertama.
Bila sinkron sempat terhenti (server mati, cron bermasalah, kata sandi Jubelio berubah), order selama jeda itu disusul otomatis
per 31 hari pada sinkron berikutnya — ringkasannya menyebut *"Sinkron sempat terhenti: order terbaru disusul sampai …"*. Posisi
keduanya tersimpan di `jubelio_cursors` (`terbaru_sampai`, `riwayat_sampai`). Setiap jalan tercatat di `jubelio_sync_runs`;
kunci MySQL mencegah dua sinkron berjalan bersamaan. Status & tombol **Sinkron sekarang** (izin `pdc.sync`: Admin &
Admin PDC) ada di halaman **Primaderma Center**. Syarat: toko Primaderma Center sudah dibuat.
Sejak migrasi 078 sinkron juga menyimpan **penjual** tiap order; order lama disusul ≤ 100 per sinkron (ringkasan: *"Penjual order
lama disusul N, sisa M"*) — di database yang sudah berisi ±1.160 order, susulan selesai setelah ±12 sinkron.

**Kesehatan sinkron** (`Jubelio_sync_model::health`), aktif setelah sinkron pertama dicoba: kartu Jubelio **merah** bila sinkron
sukses terakhir lebih dari **3 jam** lalu (Cron berhenti / gagal terus) atau **3 sinkron terakhir gagal** berturut-turut. Admin &
Admin PDC mendapat notifikasi di lonceng (*Perlu tindakan*) sekali per masalah — kuncinya waktu sukses terakhir, jadi tidak
berulang tiap jam — dan *"Sinkron Jubelio kembali berjalan"* (Informasi, 24 jam) setelah pulih. Galat sesaat (tidak bisa
dihubungi / DNS / waktu habis, HTTP 429 / 502 / 503 / 504) **dicoba ulang sekali** setelah 5 detik (`Jubelio_api`); galat lain
(mis. login salah) langsung tercatat gagal. Sinkron yang terhenti karena galat database atau PHP berhenti mendadak (batas waktu,
memori) tetap tercatat *gagal* beserta pesannya. Laptop tanpa Cron Jubelio akan merah 3 jam setelah sinkron manual terakhir — wajar.

**Perusahaan Jubelio** (23 Des 2026): akun API Jubelio bisa punya lebih dari satu perusahaan, dan API membaca perusahaan yang
**sedang dipilih** di akun itu (menu profil → *Ganti Perusahaan*). Bila akun berpindah ke perusahaan lain, dulu sinkron tetap
"berhasil" dengan 0 order POS. Kini setiap sinkron lebih dulu membuka 2 order POS terakhir yang tersimpan; bila keduanya dijawab
**HTTP 404**, sinkron dihentikan dan tercatat *gagal* dengan petunjuk memilih perusahaan kasir Primaderma Center (kartu merah &
notifikasi mengikuti aturan kesehatan di atas). Cara paling aman: user Jubelio khusus API yang hanya punya akses ke perusahaan
Primaderma Center.

**Pesanan online Shopee & Tokopedia** (migrasi 110, FITUR §16): cron yang sama, **setelah sinkron POS berhasil**, menjalankan
`Jubelio_online_sync_model::run` — toko `kanal_online` di `config/jubelio.php`, catatan `jubelio_sync_runs.jenis = 'online'`,
posisi `online_terbaru_sampai` / `online_riwayat_sampai`, kunci MySQL sendiri. Keluaran cron bertambah satu baris
*"Sinkron online: Pesanan online baru N, diperbarui M. …"*; POS gagal = baris itu tidak muncul. Tiap pesanan baru dibaca
detailnya, maksimal **300 detail / 4 menit per jalan** (opsional `online_batas` di `jubelio.local.php`), jadi riwayat penuh
(±20 ribu pesanan sejak `mulai_online` 2025-07-01) tertarik dalam ±3 hari setelah rilis — ringkasan menyebut *"Batas pesanan per
sinkron tercapai"* / *"Pesanan 31 hari terakhir belum lengkap"* selama itu, wajar. Kartu di Pengaturan PDC → Sinkronisasi;
merah bila sukses terakhir > 3 jam / 3 gagal berturut-turut (tanpa notifikasi lonceng). **Tidak ada cron baru.**

**Server (cPanel → Cron Jobs), setiap jam:**

```
25 * * * *  cd $HOME/public_html && /usr/local/bin/php index.php cron jubelio >> application/logs/jubelio.log 2>&1
```

**Akun Jubelio** di `application/config/jubelio.local.php` — salin dari `jubelio.local.example.php` lalu ketik email & kata
sandi akun Jubelio **sendiri** (laptop: editor; server: File Manager). Berkas ini tidak masuk git & paket update; jangan
dikirim lewat chat. Opsional di berkas yang sama: `mulai` (awal riwayat) dan `kanal` (bawaan `JUBELIO-POS`).

**Sebelum sinkron pertama**, jalankan cek hanya-baca: `php index.php cron jubelio_cek`. Keluarannya hanya nama kolom, jumlah,
nama kanal, dan jenis nomor (valid / tersamar / kosong) — tanpa nama atau nomor pelanggan, tanpa menyimpan apa pun. Pastikan:
login berhasil, "di luar rentang 0" (filter tanggal dipakai API), kanal `JUBELIO-POS` muncul, dan kolom `qty_in_base` ada di
barang. Bila filter tanggal tidak dipakai API, sinkron tetap benar (baris di luar rentang diabaikan) tetapi membaca semua halaman.

**Aturan** (`Jubelio_map`, `Jubelio_order_model`, keputusan 11 Des 2026):
- Customer hanya dari pembeli POS dengan **nomor HP valid** (dinormalisasi ke 08…); nomor tersamar/tidak valid → order tetap
  tersimpan tanpa customer. Nomor dibaca dari order (`customer_phone`), bila kosong dari kontak Jubelio (`contacts/{id}`,
  disimpan di `jubelio_contacts`; kontak tanpa nomor valid dibaca ulang setelah 30 hari). Order *pembeli umum* (order lama
  Jubelio memakai `contact_id = -1`, "PELANGGAN UMUM") disimpan tanpa kontak & tanpa customer.
- **1 nomor = 1 customer**: customer yang sudah ada (mis. dari LogBook) hanya dilengkapi kolom yang **kosong** (nama, gender,
  tanggal lahir); kode & data lain tidak berubah. Customer baru: nama HURUF BESAR, kode **SDA-PDC-000001** dst., bergabung via
  *Jubelio* di toko PDC, tanggal bergabung = transaksi POS pertamanya.
- Setiap order menambah **kunjungan +1** dan **belanja + grand total** di ringkasan customer **per toko PDC** (`customer_toko`).
  Angka `kunjungan`, `total_belanja` & `terakhir_datang` di `customers` hanya aktivitas retail dan tidak disentuh (migrasi 070,
  keputusan 12 Des 2026). Sinkron ulang tidak menghitung dua kali (`jubelio_orders.dihitung`); order yang berubah di Jubelio
  menyesuaikan selisihnya.
- Barang dari `qty_in_base` (Jubelio POS mengirim `qty = 0`); disimpan dengan **kode & nama barang Jubelio** apa adanya
  (mis. SKU `PD003101-K00083`). Katalog PDC berbeda dari Master Produk retail, jadi barang PDC tidak ditautkan ke `products`.
- Customer PDC tampil di **Data Customer** untuk semua peran (buku customer bersama, migrasi 071; hanya lihat, ubah data hanya
  Admin), dengan angka kunjungan & belanja PDC terpisah dari angka retail dan riwayat belanja PDC di halaman detail.

---

### Cek koneksi Mark-Vu (Analisis Kulit Retail) — sekali

Sebelum Analisis Kulit Mark-Vu dibangun (keputusan 24 Des 2026, Tahap 0), pastikan server bisa membuka situs laporan Mark-Vu
(port 8861), API datanya (port 8871), dan server fotonya. Perintah `php index.php cron markvu_cek` hanya membuka alamat tanpa
data customer dan mencetak status HTTP, lama, dan bentuk jawaban — tidak menyimpan apa pun. Di cPanel → **Cron Jobs**, pasang
sekali (*Once Per Minute*), tunggu ±2 menit, lalu **hapus** cron-nya:

```
cd $HOME/public_html && /usr/local/bin/php index.php cron markvu_cek >> application/logs/markvu-cek.log 2>&1
```

Buka `application/logs/markvu-cek.log` di File Manager. Baris *OK — HTTP …* (termasuk 403 dari server foto) berarti terhubung;
*GAGAL* berarti port itu ditutup hosting → bagian itu nanti diambil lewat tablet BA. Hapus berkas log setelah dibaca.

## 6. Backup & pemulihan

### Server (cPanel) — harian

Cron **`0 2 * * *`** (02:00 waktu server):

```
mysqldump --defaults-extra-file=$HOME/.my.cnf --single-transaction --no-tablespaces ufienter_primafield | gzip > $HOME/backups/db-$(date +\%F).sql.gz && find $HOME/backups -name 'db-*.sql.gz' -mtime +14 -delete
```

- Kredensial di `$HOME/.my.cnf` (izin **600**, isi `[client] user=… password="…"`) — tidak tertulis di perintah cron.
- Hasil di `/home/<akun>/backups/` (di luar `public_html`), disimpan 14 hari. Backup gagal menghasilkan file ±20 byte dan email error ke alamat *Cron Email*.
- Opsional, tanda tangan: `tar -czf $HOME/backups/ttd-$(date +\%F).tar.gz -C $HOME/public_html uploads` (+ `find … -mtime +14 -delete`).
- Unduh salinan ke luar server (laptop/cloud) secara berkala.

### Laptop — harian

Dipasang dengan `tools\backup\install-backup.ps1` (aman dijalankan ulang):

- **Jadwal:** Task Scheduler *Prima Field - Backup Database*, tiap hari 12:00 & 16:00; bila laptop mati saat jadwal, berjalan begitu menyala. Satu backup per hari. Backup gagal bila MySQL Laragon sedang mati — tercatat di `backup.log`.
- **Lokasi:** `C:\laragon\backup\offline_primaderma\offline_primaderma_<tanggal>_<jam>.sql.gz` — folder hanya bisa dibuka akun Windows pemilik, SYSTEM, dan Administrators (dump berisi data customer). Backup sebelum migrasi ada di subfolder `pre-migrasi\`.
- **Rotasi:** backup lebih dari 14 hari dihapus, tetapi 7 backup terbaru selalu disimpan.
- **Akun MySQL `prima_backup`:** baca-saja, hanya database aplikasi; kata sandinya di `.backup.cnf` di folder backup (hanya bisa dibaca akun pemilik), tidak pernah tertulis di skrip.
- **Pemeriksaan:** dump harus berakhir `-- Dump completed`; hasil & kegagalan di `backup.log`.
- **Manual / sebelum migrasi:** `powershell -NoProfile -ExecutionPolicy Bypass -File tools\backup\backup-db.ps1 -Force`
- **Salinan di luar laptop (opsional):** tulis path folder tujuan di satu baris file `C:\laragon\backup\offline_primaderma\salinan-ke.txt` (tidak masuk git), mis. folder Google Drive **pribadi** yang tersinkron atau flashdisk. Setiap backup, semua `.sql.gz` yang belum ada di sana ikut disalin (mengejar ketertinggalan bila drive sempat tidak tersedia), ukurannya dicek, dan folder itu dirotasi dengan aturan yang sama. Bila drive tidak ada / penyalinan gagal, `backup.log` mencatat `PERINGATAN` dan backup lokal tetap sah. Jangan arahkan ke folder bersama atau akun kantor, karena dump berisi data customer.

### Memulihkan

Selalu coba dulu ke **database terpisah**, periksa isinya, baru pulihkan ke database aplikasi.

```bash
# laptop
mysql -uroot -h127.0.0.1 -e "CREATE DATABASE pf_restore CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
gzip -dc /c/laragon/backup/offline_primaderma/offline_primaderma_<tanggal>.sql.gz | mysql -uroot -h127.0.0.1 pf_restore
```

Di server: buat database `…_restoretest` (beri akses user aplikasi) → phpMyAdmin → *Import* file `db-….sql.gz` → periksa → hapus. Pemulihan sungguhan: salin dulu database aktif (*Operations → Copy database to*), *Drop* semua tabel, lalu *Import* backup.

### Uji pemulihan (laptop) — minimal sebulan sekali & sebelum update besar

`tools\backup\uji-pulihkan.ps1` membuktikan backup **benar-benar bisa dipulihkan dan dipakai kode terbaru**, tanpa menyentuh
database aplikasi: file diperiksa utuh (gzip & `-- Dump completed`) → dipulihkan ke database sementara
`offline_primaderma_pulih_test` → dinaikkan ke versi kode sekarang (`migrate`, sama seperti saat update di server) →
struktur (tabel, kolom, tipe, indeks) dibandingkan dengan database acuan yang dibuat dari nol (`migrate fresh`) dan harus
identik → kedua database sementara dihapus. Yang ditampilkan hanya angka (versi, jumlah tabel & baris), tanpa isi data.
Hasil di `C:\laragon\backup\offline_primaderma\uji-pulihkan.log`.

```powershell
# backup laptop terbaru
powershell -NoProfile -ExecutionPolicy Bypass -File tools\backup\uji-pulihkan.ps1
# backup server (salinan rclone di Google Drive pribadi) — MariaDB dipulihkan ke MySQL 8 laptop
powershell -NoProfile -ExecutionPolicy Bypass -File tools\backup\uji-pulihkan.ps1 -File "G:\My Drive\Backup Prima Field - Server\db-<tanggal>.sql.gz"
# arsip foto server: dibaca utuh & dihitung jumlah filenya
powershell -NoProfile -ExecutionPolicy Bypass -File tools\backup\uji-pulihkan.ps1 -File "G:\My Drive\Backup Prima Field - Server\foto-<tanggal>.tar.gz"
```

Hasil yang benar: `LULUS db-….sql.gz: dipulihkan (versi …); naik ke versi …; struktur identik dengan database yang dibuat
dari nol`. `GAGAL …` = backup itu tidak bisa diandalkan — periksa cron backup server / `backup.log` laptop. Tambahan `-Keep`
menyimpan database sementara untuk diperiksa (hapus sendiri sesudahnya). Uji pertama 14 Des 2026: backup laptop (versi 72→73)
dan semua backup server yang ada (versi 67→73) lulus.

---

## 7. Pengamanan server

Ringkasan lapisan yang aktif (detail aplikasi di [README → Keamanan](../README.md#keamanan)):

- **Hanya `index.php` & `assets/` yang disajikan.** `.htaccess` root: semua path lain diteruskan ke `index.php` (isi file sensitif tidak pernah terkirim), HTTPS + domain tanpa `www` dipaksa, cache aset (CSS/JS 1 tahun, font/gambar 30 hari), file sensitif (`.sql`, `.zip`, `.env`, `.log`, `.md`, dotfile) ditolak, dan **hanya `index.php` yang boleh dijalankan sebagai PHP** (lapis kedua bila mod_rewrite tidak aktif). `application/`, `system/`, `uploads/` juga punya `.htaccess` penolak sendiri.
- **Laptop (nginx Laragon):** `C:\laragon\etc\nginx\sites-enabled\offline_primaderma.test.conf` hanya mendengar 127.0.0.1, tanpa autoindex, dan hanya menyajikan `index.php` & `assets/` (nginx tidak membaca `.htaccess`). MySQL Laragon `bind-address=127.0.0.1,::1`. Aplikasi web memakai akun MySQL `prima_app` (hanya SELECT/INSERT/UPDATE/DELETE di database aplikasi), migrasi memakai `prima_migrate`; `root` belum berkata sandi karena dipakai proyek Laragon lain (hanya bisa dihubungi dari laptop itu sendiri).
- **Apache dengan `AllowOverride None`** mengabaikan `.htaccess` — blokir `application/`, `system/`, `vendor/` di virtual host:
  ```apache
  <DirectoryMatch "/(application|system|vendor)/">
      Require all denied
  </DirectoryMatch>
  ```
- **Dua akun database (sejak 23 Nov 2026):**
  - **Akun web** di `application/config/database.local.php` — hak **SELECT, INSERT, UPDATE, DELETE** saja. Laptop: `prima_app`.
  - **Akun migrasi** di `application/config/database.migrate.local.php` (contoh: `database.migrate.local.example.php`) — hak penuh atas database aplikasi, **hanya dipakai perintah migrasi** (`php index.php migrate …`). Cron harian & perintah CLI lain memakai akun web. Laptop: `prima_migrate`. Tanpa file ini, migrasi memakai akun web (migrasi yang mengubah tabel akan ditolak).
  - cPanel → *Manage My Databases*: buat user baru, *Add User To Database* dengan centang hanya SELECT, INSERT, UPDATE, DELETE → isi ke `database.local.php`; user lama (ALL PRIVILEGES) pindah ke `database.migrate.local.php`. Kedua file: izin 600 di File Manager (*Permissions*).
- **Akun cPanel & dashboard hosting:** aktifkan 2FA — akses cPanel = akses penuh ke kode & database. *Remote MySQL* dibiarkan kosong (database hanya bisa dihubungi dari server sendiri); aktifkan *ModSecurity* bila tersedia.
- **Jangan simpan dump database di folder web.**

---

## 8. Membagikan dari laptop (tanpa hosting)

Untuk mencoba dari beberapa perangkat. Laptop harus menyala dan MySQL Laragon berjalan.

1. Jalankan `tools\bagikan.bat` (dobel-klik). Aplikasi berjalan di port 8080 dalam **mode production** lewat `tools/router.php`: tombol masuk cepat mati, error tidak ditampilkan, dan hanya `assets/` yang disajikan langsung (server bawaan PHP tidak membaca `.htaccess`, jadi router memblokir `application/`, `system/`, `vendor/`, file tanda tangan, dll.).
2. Pilih salah satu:
   - **Wi-Fi yang sama:** `tools\bagikan-wifi.bat` (= `bagikan.bat lan`), lalu buka `http://IP-LAPTOP:8080`. Profil Wi-Fi laptop harus **Private** dan PHP diizinkan di Windows Firewall (*Private networks*).
   - **Dari mana saja:** `tools\bagikan.bat ngrok nama-anda.ngrok-free.app`, lalu di jendela lain `C:\laragon\bin\ngrok\ngrok.exe http --url=nama-anda.ngrok-free.app 8080` dan bagikan alamat `https://nama-anda.ngrok-free.app`.
3. Tutup jendelanya untuk berhenti berbagi.

Di belakang tunnel, `base_url` dan cookie otomatis memakai HTTPS (`X-Forwarded-Proto`). Pastikan semua akun sudah mengganti kata sandi awal sebelum alamat dibagikan.

Mode production hanya menerima host terdaftar, jadi `bagikan.bat` mengisi `PF_APP_HOSTS` sendiri: `localhost` & `127.0.0.1`, ditambah IP laptop (`lan`) atau domain ngrok (`bagikan.bat ngrok nama-anda.ngrok-free.app` — pakai domain statis gratis dari dashboard ngrok supaya alamatnya tetap).

---

## 9. Pemecahan masalah

| Gejala | Penyebab umum | Tindakan |
|---|---|---|
| Halaman **500 "Layanan sedang bermasalah"** | Exception/fatal error di produksi (mis. database tidak bisa dihubungi, ekstensi PHP belum aktif) | Lihat `application/logs/log-<tanggal>.php`; cek kredensial `database.local.php`; cek ekstensi di PHP Selector (`nd_mysqli`) |
| Halaman **503 "Prima Field sedang diperbarui"** terus tampil | Berkas `application/perawatan.flag` belum dihapus setelah update | Hapus berkas itu di File Manager ([§3](#mode-perawatan-opsional-saat-update-besar)) |
| Halaman **419 "Halaman kedaluwarsa"** | Formulir dibiarkan terbuka > 2 jam (token keamanan CSRF habis) atau cookie diblokir | Kembali, muat ulang halaman, kirim lagi; bila selalu terjadi, cek cookie browser diizinkan |
| Form masuk menampilkan **"Akun dikunci sementara"** + hitung mundur | 5× salah kata sandi per email (atau 30× per IP: "dari jaringan ini") dalam 15 menit | Tunggu sampai hitung mundur habis; reset kata sandi oleh Admin langsung membuka kunci akun itu |
| Halaman putih / error setelah update | Zip diekstrak ke folder yang salah, atau file belum lengkap | Pastikan tidak ada folder baru bernama zip di `public_html`; ekstrak ulang ke `/public_html`; bila perlu pulihkan zip cadangan |
| Tampilan belum berubah setelah update | Cache PHP/browser | Tunggu 1–2 menit, buka di Incognito, tekan Ctrl+F5 |
| Situs mengalihkan terus / error redirect | AutoSSL belum aktif tetapi `.htaccess` memaksa HTTPS | Aktifkan SSL dulu; sementara kembalikan `.htaccess` lama |
| Peringatan *"Creation of dynamic property … is deprecated"* | `system/` diganti versi CodeIgniter asli (tanpa tambalan) | Tambal ulang `#[\AllowDynamicProperties]` di kelas `CI_*` — lihat README → Kompatibilitas |
| Sinkron pabrik / Jubelio gagal *"… tidak bisa dihubungi (DNS gagal): getaddrinfo …"* | Server hosting tidak bisa mencari alamat domain luar (14 Des 2026: berlaku untuk semua domain, termasuk google.com) | Bukan masalah aplikasi/akun: kirim tiket ke penyedia hosting (resolver DNS / `/etc/resolv.conf` CageFS). Keterangan lain: *waktu habis* / *koneksi ditolak* = firewall hosting; *sertifikat HTTPS* = CA server (jangan matikan pemeriksaan sertifikat). Data tersusul otomatis lewat Cron setelah pulih |
| Backup cPanel berukuran ±20 byte | `mysqldump` gagal login | Periksa user/kata sandi di `~/.my.cnf` dan email error cron |
| Login terkunci 15 menit | 5× salah kata sandi per email (atau 30× per IP) | Tunggu 15 menit; reset kata sandi oleh Admin membuka kunci akun itu |
| Uji otomatis gagal *"Can't connect to MySQL"* | MySQL Laragon mati | *Start All* di Laragon |
| Email surat tidak terkirim (status *Disimpan*) | SMTP belum diatur — email disimpan sebagai `.eml` | Buka `application/cache/outbox/`; di server unggah `application/config/email.local.php` (contoh `email.local.example.php`), lalu Pengaturan → Email & SMTP → *Kirim email uji* |
| Email uji / surat berstatus *Gagal* | Akun SMTP salah, port diblokir, atau pengirim beda dengan akun | Baca pesan galat di riwayat email; cek akun di cPanel → Email Accounts → Connect Devices (port 465 SSL / 587 TLS) |
