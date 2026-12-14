# Prima Field

Aplikasi web lapangan **Primaderma** untuk tim penjualan di toko: LogBook customer Beauty Advisor, stok toko & kondisi tester, target & performa, analisis kulit, serta surat permohonan produk dengan persetujuan bertingkat dan tanda tangan digital.

Repository: **`prima-visit`** · Dibangun dengan **CodeIgniter 3.1.13 · PHP 8.3 · MySQL · Tailwind CSS 3.4 · JavaScript tanpa framework**

---

## Daftar isi

- [Sekilas aplikasi](#sekilas-aplikasi)
- [Mulai cepat (laptop / Laragon)](#mulai-cepat-laptop--laragon)
- [Konfigurasi](#konfigurasi)
- [Arsitektur](#arsitektur)
- [Konvensi kode](#konvensi-kode)
- [Menambah fitur (langkah demi langkah)](#menambah-fitur-langkah-demi-langkah)
- [Pengujian](#pengujian)
- [Deploy](#deploy)
- [Keamanan](#keamanan)
- [Kompatibilitas & pemeliharaan](#kompatibilitas--pemeliharaan)
- [Dokumentasi lain](#dokumentasi-lain)

---

## Sekilas aplikasi

| Role | Kegiatan utama di aplikasi |
|---|---|
| **Beauty Advisor (BA)** | Pilih toko tempat bertugas, isi LogBook per customer (produk dicobakan, sample, pembelian), catat kondisi tester, ajukan surat permohonan produk |
| **Team Leader (TL)** | Atur target BA di kotanya, pantau performa, setujui surat tahap pertama, catat kunjungan TL ke toko |
| **Manager Retail (MR)** | Setujui surat tahap kedua, pantau kunjungan TL, pantau BA di kota yang belum punya TL, kelola kota/retailer/toko |
| **Admin** | Data master, akun & hak akses, Pengaturan email surat, barang masuk & stok opname, semua laporan |
| **BA / Supervisor / Admin PDC** | Tim Primaderma Center (migrasi 068): unit terpisah dari lapangan, beranda toko & tim PDC; fitur PDC menyusul ([docs/RANCANGAN-PDC.md](docs/RANCANGAN-PDC.md)) |

Konsep yang perlu dipahami sejak awal:

- **Hak akses berbasis permission**, bukan berbasis nama role. Setiap fitur punya kode permission (mis. `stok.manage`); default per role ada di `application/config/access.php` dan bisa diubah Admin di menu *Permission*.
- **Batas wilayah otomatis.** Data TL dan MR dibatasi ke kota tugasnya di level query (`MY_Model::where_kota()` dkk.), sehingga controller tidak perlu memfilter manual.
- **Pengguna utama memakai HP.** Semua halaman dirancang mobile-first (BA di HP, TL sering di tablet).

Aturan bisnis lengkap per modul ada di **[docs/FITUR.md](docs/FITUR.md)**. Siapa boleh melihat/mengubah apa: **[docs/ATURAN-AKSES.md](docs/ATURAN-AKSES.md)**.

---

## Mulai cepat (laptop / Laragon)

### Kebutuhan

| Perangkat | Versi | Untuk |
|---|---|---|
| PHP | 8.1 – 8.3 (ekstensi `mysqli`, `gd`, `mbstring`, `intl`, `fileinfo`, `zip`, `dom`) | Aplikasi |
| MySQL / MariaDB | MySQL 8.0 / MariaDB 10.x | Database |
| Composer | 2.x | Library PDF (`dompdf`) di `vendor/` |
| Node.js | 18+ | Build CSS & uji otomatis (tidak dibutuhkan di server) |
| Google Chrome | terbaru | Uji otomatis |

Di Windows paling mudah memakai **[Laragon](https://laragon.org)** (Apache/nginx + PHP + MySQL). Perintah di bawah dijalankan dari **Git Bash** di folder proyek.

### Langkah

```bash
# 1. Ambil kode & dependensi
git clone https://github.com/misbaach/prima-visit.git offline_primaderma
cd offline_primaderma
composer install            # dompdf → vendor/
npm install                 # Tailwind, Playwright, axe-core
npm run build               # → assets/css/app.css   (saat mengubah tampilan: npm run dev)

# 2. Database
mysql -uroot -e "CREATE DATABASE offline_primaderma CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
php index.php migrate        # skema + wilayah Indonesia + katalog produk
php index.php migrate seed   # role & permission + 1 akun Admin (kata sandi acak, tampil sekali)
```

3. Buka `http://offline_primaderma.test` (Laragon membuat host ini otomatis dari nama folder) dan login dengan akun Admin yang ditampilkan `migrate seed` (`admin@primaderma.id`, atau `PF_ADMIN_EMAIL` bila diisi). Kata sandi wajib diganti saat login pertama.

Koneksi database default: `root` tanpa kata sandi ke `offline_primaderma` di `localhost`. Ubah lewat [konfigurasi](#konfigurasi).

### Mencoba dengan data contoh

Database aplikasi sengaja dimulai kosong. Untuk melihat aplikasi berisi data (15 akun, 10 toko, ±1.700 LogBook, surat permohonan), jalankan server uji:

```bash
bash tools/tests/run.sh serve     # → http://127.0.0.1:8099  (Ctrl+C untuk berhenti)
```

Server uji memakai database terpisah `offline_primaderma_test`, dibuat ulang setiap kali. Semua akun berkata sandi `Primaderma123`:

| Role | Email |
|---|---|
| Admin | `rina.admin@primaderma.id` |
| Manager Retail | `sinta.mr@primaderma.id` |
| Team Leader (Kediri) | `bayu.tl@primaderma.id` |
| Beauty Advisor (Kediri) | `ayu.ba@primaderma.id` |

> Data demo (`migrate fresh` / `migrate demo`) **hanya** bisa dibuat di database yang namanya berakhiran `_test` — perintah itu menolak berjalan di database lain. Jangan jalankan `migrate fresh` di database yang dipakai tim.

---

## Konfigurasi

Rahasia tidak pernah ditulis di kode. Nilainya dibaca dari **environment variable**, atau di hosting tanpa environment variable (cPanel) dari **`application/config/database.local.php`** — file ini ada di `.gitignore` dan tidak boleh di-commit.

| Variabel | Kegunaan | Default |
|---|---|---|
| `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS` | Koneksi database | `localhost`, `offline_primaderma`, `root`, kosong |
| `SMTP_HOST`, `SMTP_PORT`, `SMTP_USER`, `SMTP_PASS`, `SMTP_CRYPTO` | Pengiriman email surat ke distributor | kosong → email disimpan sebagai `.eml` di `application/cache/outbox/` |
| `MAIL_FROM`, `MAIL_FROM_NAME` | Pengirim email | `no-reply@primaderma.id` |
| `SIGNATURE_BASE_URL` | Base URL gambar tanda tangan | base URL aplikasi |
| `PF_UPLOAD_DIR` | Lokasi folder unggahan (tanda tangan) | `uploads/` |
| `PF_STORAGE_DIR` | Lokasi data tulis (unggahan, outbox) — dipakai uji otomatis | `application/` |
| `CI_ENV` | Paksa mode `production`/`development` | otomatis (lihat [Keamanan](#keamanan)) |
| `PF_APP_HOSTS` | Domain situs yang sah, pisahkan koma — **wajib di server** (lebih mudah lewat `app.local.php` → `hosts`). Mode development juga menerima localhost / `*.test` / IP privat | kosong → production memakai `localhost` + error di log |
| `PF_ENCRYPTION_KEY` | Kunci library Encryption (belum dipakai) — atau `app.local.php` → `encryption_key` | kosong |
| `PF_IZINKAN_SANDI_DEMO` | Akun demo boleh memakai kata sandi bawaan tanpa wajib ganti — **hanya** berlaku di mode development atau di database `*_test` (uji otomatis); tidak berpengaruh di server produksi | kosong |
| `PF_ADMIN_EMAIL`, `PF_ADMIN_NAME` | Akun Admin pertama saat `migrate seed` | `admin@primaderma.id` |

Isi `database.local.php` (env var tetap didahulukan):

```php
<?php
defined('BASEPATH') OR exit('No direct script access allowed');
$db_local = array('hostname' => 'localhost', 'database' => '…', 'username' => '…', 'password' => '…');
```

Konfigurasi aplikasi lain di `application/config/`:

| Berkas | Isi |
|---|---|
| `access.php` | Daftar role, 28 permission, dan hak default tiap role |
| `menu.php` | Menu (kelompok, ikon, label pendek untuk HP, permission yang dibutuhkan) |
| `routes.php` | Rute khusus (`login`, `logout`, `tanda-tangan/<file>`, `kunjungan-tl/…`) |
| `signature.php` | Aturan unggah tanda tangan (tipe, ukuran maks.) |
| `email.php` | SMTP & pengirim (environment variable, lalu `email.local.php` — tidak masuk git; contoh `email.local.example.php`) |
| `icons.php` | Path ikon SVG (dipakai helper `icon()`) |
| `hooks.php` | Hook `pre_system`: header keamanan & halaman error produksi |
| `migration.php` | Versi migrasi terbaru |

---

## Arsitektur

### Struktur folder

```
application/
  config/        konfigurasi (lihat tabel di atas)
  controllers/   satu controller per menu/halaman — tipis: input, permission, panggil model, render/JSON. Menu besar dipecah per halaman
                 dengan URL tetap lewat routes.php (Stok → Stok_massal, Selisih_stok, Rekap_stok; toko yang boleh dibuka: libraries/Stock_stores)
  core/          MY_Controller (permission, wilayah, JSON, validasi; login, render & ekspor didelegasikan), MY_Model (batas wilayah, transaksi), Domain_exception
  models/        aturan bisnis & query; models/master/ = entitas Data Master (kota, retailer, toko, produk, BA)
  libraries/     Session_guard (login, versi sesi, wajib ganti sandi, toko hari ini), Field_rules (aturan validasi bersama), Ufi_api (API data pabrik),
                 Layout (kerangka halaman, menu, jejak navigasi), Exporter (ekspor Excel + jejak ekspor), Xlsx_stream (penulis .xlsx),
                 Image_store (induk Signature / Skin_photo / Photo_upload), Request_letter (HTML/PDF/email surat),
                 Request_timeline (timeline detail surat), Remember ("Ingat saya"), Dummy_data (data demo untuk database uji)
  helpers/       ui_helper (komponen UI_*, icon(), status_badge(), page_header(), …), format_helper (tanggal, rupiah, HP)
  hooks/         Security_headers (CSP & header), Error_page (halaman 500 ramah di produksi)
  migrations/    berkas bernomor urut (001_…, 002_…); versi aktif di config/migration.php
  views/         HTML + PHP (tanpa JavaScript inline)
assets/
  css/app.css    hasil build Tailwind (di-commit; server tidak menjalankan Node)
  src/app.css    sumber CSS: satu-satunya CSS kustom
  js/            app.js (umum) + satu berkas per halaman (stok.js, logbook-tambah.js, …)
  fonts/         Plus Jakarta Sans (di-host sendiri)
system/          CodeIgniter 3.1.13 (sudah ditambal untuk PHP 8.2+ — lihat Kompatibilitas)
uploads/         tanda tangan (uploads/signatures/<uuid>.png) — tidak di-commit, tidak bisa diakses langsung dari web
tools/           tests/ (uji otomatis & ukur kecepatan), release/ (paket update cPanel), backup/ (backup laptop), router.php & bagikan.bat (berbagi dari laptop)
design-system/   panduan desain (MASTER.md)
docs/            FITUR.md (aturan bisnis), ATURAN-AKSES.md (siapa melihat apa), OPERASIONAL.md (deploy, backup, troubleshooting),
                 RANCANGAN-PDC.md, templates/ (lembar keputusan)
```

### Alur sebuah request

1. `.htaccess` (Apache/LiteSpeed) atau nginx meneruskan semua URL ke `index.php`, kecuali file di `assets/`.
2. `index.php` menentukan mode (`development` hanya untuk akses dari laptop sendiri) lalu menjalankan CodeIgniter.
3. Hook `pre_system`: header keamanan (CSP, dll.) dan penangkap error produksi.
4. `MY_Controller::__construct()`, berurutan:
   - pengguna belum login → ke `/login` (AJAX: JSON 401);
   - wajib ganti kata sandi → hanya halaman ganti kata sandi yang terbuka;
   - hitung permission efektif (role + pengecualian per akun);
   - pasang **batas wilayah** untuk semua query (`MY_Model::set_wilayah()`);
   - BA wajib memilih toko hari ini.

   Tidak ada tugas latar di jalur permintaan: penutupan kunjungan TL yang lupa check-out berjalan di **`php index.php cron harian`** (Cron cPanel / Task Scheduler laptop, lihat [OPERASIONAL §5](docs/OPERASIONAL.md#5-tugas-terjadwal-cron)).
5. `MY_Controller::_remap()` memanggil method controller. Method hanya bisa dipanggil lewat URL bila `public` dan tidak diawali `_`.
6. Controller memeriksa permission (`require_perm()`), memvalidasi input, lalu memanggil model.
7. Model melempar **`Domain_exception`** bila aturan bisnis dilanggar. `_remap()` mengubahnya menjadi JSON `{ok:false, message, errors}` dengan status HTTP yang sesuai.
8. Respons berupa halaman (`$this->render(view, data, page)` → layout + view) atau JSON (`json_ok()`), yang ditangani `app.js` (toast, error per kolom, muat ulang).

### Batas wilayah

Kebijakan wilayah per akun ada di `core/Region_scope.php` (fungsi murni, uji unit `tools/tests/unit/region_scope.php`); `MY_Controller` memasang hasilnya ke `MY_Model`, yang menyimpan daftar kota yang boleh diakses pengguna (`NULL` = semua). Model memakai `where_kota('kolom_kota')`, `where_store('kolom_toko')`, atau `where_ba('kolom_ba')`, sehingga data di luar wilayah dianggap **tidak ada** (404/ditolak), tidak sekadar disembunyikan di tampilan.

| Role | Wilayah |
|---|---|
| Pemegang permission `wilayah.nasional` (bawaan: Admin & Manager Retail, migrasi 059) | Semua (`NULL`) — satu sumber keputusan: `Region_scope::is_nationwide()` (`core/Region_scope.php`) |
| TL | Kota-kota tugasnya (`user_cities`) |
| MR / role lain tanpa `wilayah.nasional` | Kota tugasnya; **tanpa kota = tidak ada data** (fail-closed, bukan "semua kota") |
| BA | Tidak dibatasi wilayah — data dibatasi per akun (`scope_ba`) |
| BA / Supervisor / Admin PDC | **Tidak ada data lapangan** (`array()`), walau diberi `wilayah.nasional`; toko PDC (`stores.unit = 'pdc'`) tidak tampil di daftar toko lapangan |
| MR di halaman pemantauan BA | Hanya kota yang belum punya TL aktif (`protected $ba_monitoring = TRUE` di controller) |

---

## Konvensi kode

- **Controller tipis, model tebal.** Controller hanya mengurus request (input, permission, respons); perhitungan & aturan bisnis ada di model agar bisa dipakai ulang (mis. halaman & ekspor Excel memakai method model yang sama).
- **Penamaan.** Kelas, method, properti & variabel PHP berbahasa **Inggris** (`Stock_request_model::create()`); bahasa **Indonesia** hanya untuk URL/aksi controller (`permohonan/buat`) dan kolom database (`tanggal`, `status_aktif`). Satu kelas per berkas, tanpa penutup `?>`.
- **Method pendek:** maks. 15 baris (dicek `run.sh methods`; pengecualian `Migrate` & `Dummy_data`). Pecah menjadi method `_bernama_jelas` bila bagiannya punya makna sendiri — jangan membuat method hanya untuk memendekkan baris, dan jangan membungkus satu panggilan dengan nama yang hanya mengulangnya. Parameter yang selalu berjalan bersama dikirim sebagai satu array (`$period`, `$slot`).
- **Baris ≤ 140 karakter** (tab dihitung 4) di `controllers/`, `core/`, `helpers/`, `hooks/`, `libraries/`, `models/`. Baris panjang lama tercatat di `tools/tests/regression/line-length-baseline.txt` dan hanya boleh berkurang: setelah merapikan, jalankan `php tools/tests/regression/method-stats.php --prune-baseline`. Teknik: Extract Variable, argumen array per baris, data statis ke konstanta.
- **Kesalahan aturan bisnis = `Domain_exception`:**
  ```php
  throw new Domain_exception('Pesan untuk pengguna', array('field' => 'pesan per kolom'), array(), 409);
  ```
  Jangan memakai properti `$error` atau mengembalikan `FALSE` untuk kesalahan bisnis.
- **Query Builder** untuk semua query; SQL mentah hanya untuk potongan agregat (`MY_Model::SQL_*`) dan `FOR UPDATE`. **Perangkap:** jalankan query lain **sebelum** merangkai `$this->db->where(...)->update(...)` — query di tengah rangkaian menghapus WHERE yang sedang disusun sehingga UPDATE mengenai semua baris.
- **Data Master polimorfik:** tiap jenis data adalah turunan `Master_entity` di `models/master/` (kolom, form, validasi, simpan); controller `Master` tanpa `switch`.
- **View tanpa JavaScript inline** (CSP `script-src 'self'`):
  - skrip halaman di `assets/js/<halaman>.js`, dimuat dengan `page_script('nama')`;
  - data PHP untuk JS lewat `page_data('id', $data)` atau atribut `data-*`;
  - perilaku umum lewat atribut: `data-ajax-form` (form AJAX + error per kolom), `data-confirm` (dialog konfirmasi), `data-autosubmit`, `data-combobox` (select yang bisa dicari).
- **Sanitasi output:** teks dari data selalu `html_escape()` di view; data untuk JS memakai `page_data()`/`js_json()`; HTML yang dirakit JS memakai `escapeHtml()`.
- **Tampilan:** pakai konstanta & helper di `ui_helper.php` (`UI_CARD`, `UI_BTN`, `UI_BTN_PRIMARY`, `UI_INPUT`, `UI_TABLE_WRAP`, `page_header()`, `empty_state()`, `status_badge()`, `icon()`), warna dari token Tailwind (bukan hex mentah), area sentuh ≥ 44 px di semua perangkat sentuh (ukuran ringkas desktop ditulis `mouse:lg:…`, bukan `lg:…`). Panduan lengkap: [design-system/primaderma/MASTER.md](design-system/primaderma/MASTER.md).
- **Kode peran & status lewat konstanta, bukan teks:** `Role::BA`, `Role::TL`, `Role::ADMIN`, `Role::MANAGER_RETAIL` (`core/Role.php`); status surat `Stock_request_model::PENDING/APPROVED/REJECTED`, kondisi terima `Request_receipt_model::OK/SHORT/DAMAGED`, kunjungan TL `Tl_visit_model::RUNNING/DONE/AUTO_CLOSED`, verifikasi selisih `Stock_discrepancy_model::PENDING/OK/NOT_OK`. Hak akses tetap lewat permission; kode peran hanya untuk perilaku yang memang khusus satu peran.
- **Format di helper / presenter, bukan closure di view:** angka `angka()`, jam `jam()`, tanggal + jam `waktu_singkat()` (`format_helper.php`); urutan, ringkasan & label stok di `libraries/Stock_presenter.php`; label alasan selisih dari `Stock_discrepancy_model::reason_labels()`.
- **Autoload seperlunya:** hanya `database`, `session`, helper `url`/`ui`/`format` yang global; model lain dimuat di constructor yang memakainya.

---

## Menambah fitur (langkah demi langkah)

Contoh nyata untuk ditiru: modul **Kunjungan TL** (`controllers/Kunjungan_tl.php`, `models/Tl_visit_model.php`, `views/kunjungan_tl/`, `migrations/023_kunjungan_tl.php`, `tools/tests/e2e/team-leader-visits.js`).

1. **Tabel/kolom baru → migrasi.** Buat `application/migrations/0NN_nama.php` (nomor berikutnya) dengan `up()` dan `down()`, lalu naikkan `$config['migration_version']` di `config/migration.php`. Jalankan `php index.php migrate`.
2. **Permission baru:**
   - tambahkan ke `$config['permissions']` dan default role di `config/access.php` (untuk instalasi baru);
   - di migrasi yang sama, sisipkan ke tabel `permissions` & `role_permissions` (untuk database yang sudah berjalan) — lewati bila tabel `permissions` masih kosong (instalasi baru diisi seeder). Lihat `023_kunjungan_tl.php`.
3. **Model** turunan `MY_Model`: query + aturan bisnis; pakai `where_kota()`/`where_store()` bila data berwilayah; lempar `Domain_exception` untuk pelanggaran aturan; pakai `$this->_transaction(...)` untuk perubahan beberapa tabel.
4. **Controller** turunan `MY_Controller`: `require_perm('kode.permission')` di setiap aksi, `require_post()` untuk aksi tulis, `validate($rules)` untuk input, `render()` atau `json_ok()`.
5. **Menu:** tambahkan item di `config/menu.php` (key, label, label pendek HP, ikon, url, `perm`). Item otomatis tersembunyi bagi yang tidak berhak.
6. **Rute** (hanya bila URL memakai tanda hubung, mis. `kunjungan-tl`): `config/routes.php`.
7. **View** di `application/views/<modul>/`: komponen `UI_*`, `html_escape()` untuk semua data, form tulis dengan `data-ajax-form`.
8. **JavaScript** (bila perlu) di `assets/js/<modul>.js` + `page_script('<modul>')` di view.
9. **CSS:** `npm run build` (Tailwind memindai kelas di `application/views`, `helpers`, `controllers`, `models`, `core`, dan `assets/js`) — commit `assets/css/app.css`.
10. **Uji:** tambah suite `tools/tests/e2e/<modul>.js` (salin pola `smoke.js`), lalu jalankan `run.sh methods` dan `run.sh e2e`.
11. **Dokumentasi:** tambahkan aturan bisnisnya di [docs/FITUR.md](docs/FITUR.md); bila menyentuh hak akses, ubah juga tabel di [docs/ATURAN-AKSES.md](docs/ATURAN-AKSES.md).

---

## Pengujian

Semua uji lewat satu skrip (Git Bash, folder proyek). Uji **hanya** memakai database berakhiran `_test` dan folder data sendiri — database & tanda tangan asli tidak tersentuh.

```bash
bash tools/tests/run.sh e2e                          # 17 suite, ±580 cek, ±15 menit
bash tools/tests/run.sh e2e smoke security           # suite tertentu
bash tools/tests/run.sh methods                      # konvensi panjang method
bash tools/tests/run.sh unit                         # unit test PHP murni (tanpa database, beberapa detik)
PF_BROWSER=firefox bash tools/tests/run.sh e2e       # browser lain: chrome | edge | firefox | webkit
PHP_BIN=/c/laragon/bin/php/php-8.3.36-Win32-vs16-x64/php.exe bash tools/tests/run.sh e2e   # versi PHP lain
bash tools/tests/run.sh baseline                     # sebelum mengubah kode …
bash tools/tests/run.sh compare                      # … sesudahnya: tampilan & ekspor tidak berubah tanpa sengaja
bash tools/tests/run.sh perf                         # ukur kecepatan semua halaman per role
```

Cakupan suite: alur surat permohonan (semua jalur), keamanan (login, brute force, CSRF, IDOR, header), serangan injeksi (SQL, XSS, path traversal, open redirect), stok & filter, LogBook & ekspor, tanda tangan, kunjungan TL, Admin Wilayah, Manager Retail, UI responsif & aksesibilitas (axe). Rincian: [tools/tests/README.md](tools/tests/README.md).

**Sebelum membuat Pull Request:** `run.sh methods`, `run.sh unit`, dan `run.sh e2e` harus lulus semua.

**Di GitHub:** tiap push ke `main` dan tiap Pull Request otomatis diperiksa ([.github/workflows/cek.yml](.github/workflows/cek.yml)): sintaks semua berkas PHP di PHP 8.1 (laptop) & 8.3 (server), `unit`, dan `methods`. Tanda ✔/✘ muncul di halaman PR — jangan merge bila ✘. Uji E2E (butuh MySQL & browser) tetap dijalankan di laptop.

---

## Deploy

Produksi berjalan di **cPanel (LiteSpeed, PHP 8.3)** tanpa akses Terminal. Ringkasnya:

- Update dikirim sebagai **zip berisi file yang berubah** lalu diekstrak di `public_html` (server tidak memakai Git).
- `vendor/` dan `assets/css/app.css` ikut dikirim (server tidak menjalankan Composer/Node).
- Migrasi dijalankan sekali lewat Cron Jobs (CLI), bukan dari browser.
- **Jangan pernah** mengunggah `database.local.php` milik laptop atau menjalankan `migrate fresh` di server.

Langkah lengkap — pemasangan pertama, update, migrasi tanpa Terminal, cron, backup harian, pemulihan, dan pemecahan masalah — ada di **[docs/OPERASIONAL.md](docs/OPERASIONAL.md)**.

---

## Keamanan

| Lapisan | Penerapan |
|---|---|
| Akses file | Server hanya menyajikan `index.php` & `assets/`; `application/`, `system/`, `vendor/`, `uploads/`, dump `.sql`, `.env` tidak bisa dibuka; hanya `index.php` yang boleh dijalankan sebagai PHP |
| Transport | HTTPS dipaksa, HSTS, cookie `secure` + `HttpOnly` + `SameSite` |
| Login | `password_hash()`; dikunci 15 menit setelah 5× gagal per email / 30× per IP (`login_attempts`, tahan hapus-cookie); waktu respons sama untuk email tak terdaftar |
| Kata sandi | Wajib ganti untuk akun baru/hasil reset/kata sandi bawaan; min. 8 karakter, huruf besar+kecil+angka, tidak memuat nama/email |
| "Ingat saya" | Selector + token acak, database hanya menyimpan hash, token sekali pakai & dicabut saat logout/ganti sandi/akun nonaktif |
| Sesi | ID sesi diganti saat login; **sesi di perangkat lain otomatis keluar saat kata sandi diganti / direset Admin** (`users.sesi_versi`, migrasi 058); habis setelah 2 jam tanpa aktivitas |
| Host | Base URL hanya memakai host terdaftar (`app.local.php` → `hosts` / `PF_APP_HOSTS`; host lokal/LAN hanya di mode development; domain tidak ditulis di kode) — header `Host` palsu tidak bisa membelokkan tautan (*Host header injection*) |
| Database | Akun web hanya `SELECT, INSERT, UPDATE, DELETE`; hanya perintah migrasi (`php index.php migrate`) memakai akun terpisah ber-hak penuh dari `database.migrate.local.php` — Cron harian tetap akun web — celah di web tidak bisa menghapus / mengubah struktur tabel |
| Otorisasi | Setiap aksi memeriksa permission di server; data di luar wilayah dianggap tidak ada |
| Input & output | CSRF di semua POST; Query Builder (tanpa SQL mentah dari input — potongan SQL manual hanya berisi angka `(int)` / nilai `escape()`); input array tak terduga diabaikan (`input_str()`); `html_escape()`; CSP `script-src 'self'` tanpa inline; ekspor Excel menulis teks (anti formula injection) |
| Unggahan | Tanda tangan divalidasi (ekstensi, ukuran, isi gambar asli), dibuat ulang oleh GD, disimpan dengan nama UUID, hanya bisa dibaca setelah login |
| PDF | Dompdf dikunci: tanpa unduhan remote, tanpa PHP/JS tertanam |
| Mode | `development` (error lengkap, login cepat) hanya dari laptop sendiri; selain itu `production` — error disembunyikan, halaman "gangguan sementara", `X-Robots-Tag: noindex` |
| Header | CSP, `X-Frame-Options: DENY`, `nosniff`, `Referrer-Policy`, `Permissions-Policy`, `Cache-Control: no-store` |

Uji keamanan otomatis: `tools/tests/e2e/security.js`, `injection.js`, `output-sanitization.js`, dan `keamanan-lanjut.js` (Host header, sesi setelah ganti sandi, IDOR lintas wilayah, mass assignment, unggahan SVG, XSS lewat URL, file sensitif, TRACE, CORS, input array). Laporkan temuan keamanan langsung ke pemilik repo, bukan lewat issue publik.

---

## Kompatibilitas & pemeliharaan

- **CodeIgniter 3.1.13 di PHP 8.2+.** CI3 menempelkan properti dinamis ke objek (`$this->load`, `$this->db`), yang memicu peringatan *deprecated* sejak PHP 8.2. Semua kelas `CI_*` di `system/` sudah diberi `#[\AllowDynamicProperties]` (aman di PHP 8.1, dianggap komentar). **Bila `system/` diganti dengan rilis CodeIgniter asli, tambalan ini harus dipasang ulang.** Teruji: 580 cek lulus di PHP 8.1 & 8.3.
- **Rencana jangka panjang:** CI3 tidak lagi aktif dikembangkan. Aplikasi aman di PHP 8.3/8.4; migrasi ke CodeIgniter 4 perlu direncanakan sebelum PHP 9 (properti dinamis menjadi error).
- **Pemeriksaan library:** cek advisory keamanan untuk `dompdf/dompdf` dan dependensinya secara berkala (`composer audit`).
- **Kecepatan:** median halaman ±70 ms di server, ±0,4 detik tampil di HP 4G lambat. Ukur ulang dengan `run.sh perf` dan bandingkan dengan [baseline](tools/tests/perf/BASELINE-2026-10-21.md).

---

## Dokumentasi lain

| Dokumen | Isi |
|---|---|
| [docs/FITUR.md](docs/FITUR.md) | Aturan bisnis per modul: peran & wilayah, surat permohonan, stok, LogBook & toko BA, target, performa, ekspor |
| [docs/ATURAN-AKSES.md](docs/ATURAN-AKSES.md) | Siapa melihat & mengubah apa per peran (retail, PDC, Admin), batas wilayah, Data Customer bersama |
| [docs/templates/LEMBAR-KEPUTUSAN.md](docs/templates/LEMBAR-KEPUTUSAN.md) | Templat lembar keputusan sebelum aturan bisnis/akses diubah |
| [docs/OPERASIONAL.md](docs/OPERASIONAL.md) | Deploy cPanel, update, migrasi di server, cron, backup & pemulihan, pemecahan masalah |
| [design-system/primaderma/MASTER.md](design-system/primaderma/MASTER.md) | Sistem desain: warna, tipografi, komponen, pola interaksi, responsif |
| [tools/tests/README.md](tools/tests/README.md) | Detail alat uji otomatis |
| [tools/tests/perf/BASELINE-2026-10-21.md](tools/tests/perf/BASELINE-2026-10-21.md) | Baseline kecepatan & cara mengukur ulang |
| [prd.md](prd.md) | Spesifikasi produk awal |
