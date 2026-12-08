# Rencana Refactoring prima-visit

> Dokumen kerja untuk Claude Code. Sumber: audit 23 Nov 2026 di commit `78896b0`.
> Kerjakan **satu langkah per sesi**. Contoh perintah: `Kerjakan Langkah 1 dari docs/REFACTOR_PLAN.md`.

---

## 0. Baca dulu sebelum menyentuh kode

### 0.1 Konteks proyek

- CodeIgniter 3.1.13, PHP 8.3, MySQL, Tailwind, JavaScript tanpa framework. Server dijalankan dengan Laragon di Windows dan Git Bash.
- Wajib dibaca sebelum mulai: bagian **Arsitektur** dan **Konvensi kode** di `README.md`, serta `tools/tests/README.md`.
- Pengaman regresi sudah tersedia: `bash tools/tests/run.sh baseline | compare | e2e | methods | js`.

### 0.2 Aturan wajib (berlaku untuk semua langkah)

1. **Satu langkah = satu branch = satu PR.** Nama branch: `refactor/<nomor>-<slug>`, contoh `refactor/1-wilayah-fail-closed`. Jangan menggabungkan dua langkah dalam satu PR.
2. **Gerbang setiap langkah**, dikerjakan berurutan:
   1. `git switch main && git pull`, lalu buat branch baru.
   2. `bash tools/tests/run.sh baseline` (sebelum ada perubahan kode).
   3. Ubah kode dengan commit kecil. Satu teknik refactoring = satu commit.
   4. `bash tools/tests/run.sh methods` harus lolos (kecuali setelah Langkah 6 mengubah aturannya).
   5. `bash tools/tests/run.sh compare`: **tidak boleh ada perbedaan** kecuali yang disebut di bagian "Perubahan perilaku yang disengaja" pada langkah itu.
   6. `bash tools/tests/run.sh e2e` penuh harus lolos sebelum PR dibuka.
   7. Baseline dan compare harus dijalankan **di hari yang sama**, karena data demo bergantung pada tanggal.
3. **Refactor tidak boleh mengubah perilaku**, kecuali langkah itu menyatakan sebaliknya. Kalau `compare` menunjukkan perbedaan yang tidak direncanakan, batalkan commit terakhir. Jangan "memperbaiki" test atau baseline supaya lolos.
4. **Jangan sentuh:** `system/`, file migrasi yang sudah ada (migrasi **baru** boleh), `Dummy_data.php` dan `Migrate.php` (kecuali langkah itu memintanya), serta `vendor/`.
5. **Gaya kode** mengikuti kode yang sudah ada: `array()` (bukan `[]`), indentasi tab, nama class/method/variabel dalam bahasa Inggris, pesan untuk user dalam bahasa Indonesia, dan kesalahan bisnis dilempar sebagai `Domain_exception`.
6. **Titik STOP:** Langkah yang ditandai 🛑 butuh keputusan pemilik repo. Tanyakan dulu, tunggu jawabannya, dan jangan menebak.
7. Setiap PR harus menyebut ID temuan yang diselesaikan (mis. `Menyelesaikan F1`) dan hasil `compare` serta `e2e`.

### 0.3 Keputusan yang harus dijawab pemilik repo

| ID | Pertanyaan | Dipakai di | Rekomendasi |
| --- | --- | --- | --- |
| D1 | Manager Retail **tanpa kota** sekarang bisa melihat data seluruh Indonesia. Apakah ini memang kebutuhan bisnis? | Langkah 1 | **Tidak.** Akses nasional hanya untuk Admin. MR tanpa kota tidak melihat data apa pun. |
| D2 | Apakah Admin boleh mencatat penerimaan kiriman **untuk surat jalur Produk Jual** milik BA mana pun? Saat ini boleh karena ada `is_role('admin')`. | Langkah 2 | Boleh, tapi lewat permission baru `permohonan.receive_any`, bukan hardcode role. |
| D3 | Apakah `php index.php cron harian` benar-benar terpasang di server produksi (cPanel)? | Langkah 3 | Kalau terpasang, hapus `_close_stale_visits_daily()` dari `MY_Controller`. Kalau tidak, pertahankan di controller dan hapus `tutup_kunjungan` dari Cron. |
| D4 | Jalur impor Analisis Kulit (diarsipkan, `IMPORT_OPEN = FALSE`) dihapus sekarang dan dikembalikan dari git kalau LineVu sudah siap? | Langkah 9 | Hapus jalur tulisnya; pertahankan jalur baca. |

**Jawaban pemilik repo (23 Nov 2026):**

| ID | Jawaban | Dampak ke rencana |
| --- | --- | --- |
| D1 | **MR memang memegang semua kota.** | Langkah 1 diubah: akses nasional lewat permission eksplisit `wilayah.nasional` (Admin & Manager Retail), bukan "kota kosong = semua". Celah F1 tetap ditutup. |
| D2 | **Admin boleh mencatat penerimaan kiriman.** | Langkah 2 sesuai rekomendasi: permission `permohonan.receive_any`. |
| D3 | **Saat ini hanya lewat aplikasi.** Ke depan ada API yang mengintegrasikan waktu absen & jadwal toko (permintaan API Request). **24 Nov 2026: pemilik repo memilih opsi B (cron harian)** dan minta persiapan untuk API. | Langkah 3.4 (dikerjakan): hapus `_close_stale_visits_daily()` dari `MY_Controller`; `Cron::harian` jadi satu-satunya penutup + daftar `TASKS`, isolasi kegagalan per tugas, catatan waktu berjalan & notifikasi Admin; Task Scheduler laptop; titik integrasi API didokumentasikan di `docs/OPERASIONAL.md` §5. |
| D4 | **Tetap diarsipkan** sampai alat LineVu benar-benar siap. | Langkah 9.2 (F16) **ditunda** — jalur impor tidak dihapus. |

**Fakta tambahan untuk keputusan (dicek 23 Nov 2026 di kode & database laptop):**

- **D1:** di database nyata laptop, **satu-satunya Manager Retail aktif tidak punya kota** (`kota_id` kosong), begitu juga akun Admin. Kalau D1 dijawab "Tidak", MR yang sekarang langsung **tidak melihat data apa pun** sampai Admin mengisi kotanya. Putuskan dulu: (a) MR memang memegang semua kota → perlu cara eksplisit, mis. permission `wilayah.nasional`, bukan "kota kosong = semua"; atau (b) MR per kota → isi kota MR **sebelum** Langkah 1 di-deploy. Cek juga data di server cPanel.
- **D3:** menurut catatan deploy, server cPanel **belum punya** cron `harian` (yang terpasang hanya backup DB 02:00 dan backup foto 02:30). Penutupan kunjungan saat ini hanya terjadi lewat `MY_Controller`.
- **N1–N5** berasal dari PR #48 (pengamanan 23 Nov), yang **belum** terpasang di server. Paling murah dibereskan sebelum paket cPanel dibuat, supaya server langsung menerima versi yang benar.
- **N5:** di cPanel, environment variable (`PF_APP_HOSTS`) sulit diatur tanpa Terminal. Pertimbangkan file konfigurasi lokal, mis. `application/config/app.local.php` (tidak di git, seperti `database.local.php`), sebagai sumber utama dan env sebagai cadangan.
- Path dokumen di baris 4 tertulis `docs/REFACTOR_PLAN.md`, sedangkan file ini ada di root repo.

### 0.4 Urutan pengerjaan berdasarkan prioritas

Urutan langkah di bawah (1–9) **tidak** sama dengan urutan kerja. Urutan kerja yang disarankan, dari risiko keamanan terbesar ke kerapian. Langkah yang terblokir keputusan dikerjakan setelah keputusannya ada, dan langkah lain yang tidak terblokir boleh didahulukan.

| Urutan | Pekerjaan | Temuan | Prioritas | Terblokir | Alasan urutan |
| --- | --- | --- | --- | --- | --- |
| 0 | ~~Jawab D1–D4~~ **Dijawab 23 Nov 2026** (lihat tabel jawaban) | — | — | — | — |
| **Fase A — keamanan & kebenaran (sebelum paket cPanel)** | | | | | |
| A1 | Langkah 3.1–3.3: versi sesi fail-closed, password satu tempat, password demo hanya di development | N1, N2, F20 | P2 (keamanan) | — | Kecil, tidak butuh keputusan, dan N1 menutup celah fail-open dari PR #48 sebelum PR itu sampai di server. |
| A2 | Langkah 9.5–9.7 (dimajukan): Cron memakai akun web, host lokal hanya di development, tanpa domain hardcode, `encryption_key` dari konfigurasi | N3, N4, N5, F21 | P3 → dimajukan | — | Mengubah cara konfigurasi produksi. Harus selesai **sebelum** paket cPanel, supaya panduan deploy hanya ditulis sekali. |
| A3 | Langkah 1: batas wilayah fail-closed + permission `wilayah.nasional` | F1 | **P1** | ~~D1~~ | Risiko terbesar (akses nasional karena satu isian kosong). Data MR harus dibereskan dulu, lihat fakta D1. |
| A4 | Langkah 2: `Request_policy`, admin lewat permission | F8, F2 | **P1** | ~~D2~~ | Commit A (pindah tanpa ubah perilaku) boleh dikerjakan sebelum D2 dijawab; commit B menunggu D2. |
| A5 | Langkah 3.4: tutup kunjungan di satu tempat (**cron harian**, hapus dari `MY_Controller`) | F3 | P2 | ~~D3~~ | Bila memilih cron, cron `harian` harus ikut dipasang di paket cPanel. |
| ★ | **Paket cPanel** (migrasi 044–059 + panduan) | — | — | A1–A5 | Server tertinggal sejak 9 Nov. Fase A membuat panduan deploy final. |
| **Fase B — refactor bernilai tinggi** | | | | | |
| B1 | Langkah 4: DRY mekanis (rollback foto, konstanta status, `per_page`, `$_POST`) | F9, F13, F15, N6 | P2 | — | Risiko rendah dan mengecilkan kode yang dipindah di B3/B4. |
| B2 | Langkah 7: presenter timeline surat + unit test | F14 | P2 | — | Mandiri; sekaligus menambah perintah `run.sh unit` yang berguna untuk langkah berikutnya. |
| B3 | Langkah 5: pecah `MY_Controller` (Exporter, Layout) | F5, F4 | P2 | — | Prasyarat B4 (8.1 memakai `Exporter`). |
| B4 | Langkah 8: satu penulis XLSX, `Image_store` | F11, F12 | P2/P3 | B3 | 8.1 bergantung pada `Exporter` dari Langkah 5.1. |
| **Fase C — aturan & kerapian** | | | | | |
| C1 | Langkah 6: aturan 15 baris / 140 karakter, rapikan baris panjang, inline method | F18, F6, F7 | P2/P3 | B3 | Dikerjakan **setelah** B3 dan B4, karena keduanya memindah banyak kode. Kalau lebih dulu, baseline baris panjang harus dibuat ulang. |
| C2 | Langkah 9.1, 9.3, 9.4: definisi kolom ekspor, `STEPS`, README (9.2 ditunda — D4) | F10, F17, F19 | P3 | D4 (9.2) | Paling ringan dampaknya. 9.1 lebih mudah setelah B4 (satu penulis XLSX). |

**Catatan:**

- Setiap baris = satu branch dan satu PR (aturan 0.2). Langkah 3 dan 9 dipecah: Langkah 3 → A1 dan A5, Langkah 9 → A2 dan C2.
- Migrasi baru di Langkah 2 (059) bergeser bila ada migrasi lain lebih dulu. Selalu pakai nomor berikutnya yang kosong.
- Semua langkah tetap memakai gerbang di 0.2 (baseline dan compare di hari yang sama, `methods`, E2E penuh).

---

## Langkah 1: Batas wilayah jadi fail-closed (F1) — D1 dijawab: MR nasional lewat permission

**Masalah.** `User_model::region_city_ids()` mengembalikan `NULL` (berarti semua kota) untuk Manager Retail yang `kota_id`-nya kosong. Akibatnya, satu kesalahan input admin langsung membuka akses data nasional.

**File:** `application/models/User_model.php`, `application/core/MY_Controller.php`, dan test baru `tools/tests/e2e/wilayah-fail-closed.js`.

**Langkah:**

> **Disesuaikan dengan D1 (MR memegang semua kota).** Akses nasional tidak lagi disimpulkan dari "kota kosong", tetapi dari permission eksplisit `wilayah.nasional` yang dimiliki role Admin & Manager Retail. Admin tetap bisa mencabutnya per akun lewat halaman Permission (mis. MR khusus satu kota → wilayahnya kota itu). Akun demo `sinta.mr` & `rina.admin` (keduanya tanpa kota) tetap nasional, jadi `compare` seharusnya bersih.

- [x] 1.1 **Tulis test dulu, dan pastikan test itu GAGAL di kode lama.** Buat suite E2E baru `tools/tests/e2e/wilayah-fail-closed.js` dengan pola yang sama seperti `tools/tests/e2e/smoke.js`:
  - Lewat SQL (`env.sql()`), buat akun `manager_retail` dengan `kota_id = NULL` **dan cabut `wilayah.nasional`-nya** (pengecualian di `user_permissions`).
  - Login dengan akun itu, lalu pastikan daftar customer, daftar LogBook, dan stok **kosong**, serta detail customer dari kota mana pun menghasilkan 404.
  - Pastikan juga `sinta.mr` (dengan `wilayah.nasional`) tetap melihat data semua kota, dan MR berkota tanpa `wilayah.nasional` hanya melihat kotanya.
  - Jalankan suite ini dan catat bahwa bagian fail-closed FAIL di kode lama. Commit test-nya.
- [x] 1.2 Permission baru `wilayah.nasional` ("Melihat data semua kota") di `config/access.php` untuk role `admin` (otomatis) dan `manager_retail`, plus migrasi baru (nomor kosong berikutnya) yang menambah baris `permissions` & `role_permissions` untuk kedua role itu.
- [x] 1.3 Tambahkan method publik `User_model::is_nationwide(array $user, array $perms)` yang mengembalikan `TRUE` **hanya** bila `wilayah.nasional` ada di permission efektif akun itu. Satu tempat ini menjadi satu-satunya keputusan "boleh melihat semua kota". Sesuaikan pemanggil `region_city_ids()` agar mengoper permission efektif.
- [x] 1.4 Ubah `region_city_ids()`:
  - `is_nationwide` → `NULL` (semua kota).
  - `tl` → `$user['kota_ids']` (tidak berubah; array kosong sudah fail-closed).
  - `manager_retail` tanpa `wilayah.nasional` → `$user['kota_id'] ? array($user['kota_id']) : array()`. **Array kosong, bukan `NULL`.**
  - **`ba` → tetap `NULL`.** Data BA dibatasi lewat `scope_ba` (user id) di setiap query, bukan lewat wilayah. Jangan ubah perilaku BA di langkah ini.
  - Role lain tanpa `wilayah.nasional` → `array()`.
- [x] 1.5 Periksa `ba_city_ids()` → `cities_without_team_leader(...)`: MR nasional = semua kota tanpa TL (seperti sekarang); `array()` → `where_in(..., array(0))`, hasilnya kosong. **Jangan** ubah method itu.
- [x] 1.6 Perbarui tabel "Batas wilayah" di `README.md`: akses nasional = permission `wilayah.nasional`; "kota kosong" tidak lagi berarti semua kota.
- [x] 1.7 Jalankan suite 1.1 dan pastikan sekarang PASS. Lalu jalankan gerbang lengkap.

**Perubahan perilaku yang disengaja:** hanya untuk akun tanpa `wilayah.nasional` dan tanpa kota (sekarang tidak melihat data apa pun), serta MR berkota yang memegang `wilayah.nasional` (sekarang nasional, sesuai D1). Akun demo seharusnya tidak terpengaruh. Kalau `compare` menunjukkan perbedaan pada akun demo, STOP dan laporkan.

**Catatan pelaksanaan (23 Nov 2026):**
- `is_nationwide()` dibuat `static` dan hanya menerima permission efektif (`array $perms`), karena data akun tidak dipakai.
- Uji 1.1 memakai halaman yang memang berwilayah (surat permohonan, Riwayat LogBook, Data Master Toko, detail surat). Data Customer tidak dipakai karena memang nasional untuk semua peran (keputusan pengguna).
- Role selain TL & BA tanpa `wilayah.nasional` memakai kota tugasnya (kosong → `array()`), sama seperti MR.
- Belum diubah (di luar akses data): `Request_approval_model::_covers()` masih menganggap MR tanpa kota sebagai penerima surat semua kota untuk baris "Kepada:". Tinjau bersama Langkah 2.
- Migrasi: `059_wilayah_nasional.php`; database laptop sudah versi 59.

**Commit:** `test: akun tanpa wilayah.nasional & tanpa kota tidak melihat data` → `feat(wilayah): permission wilayah.nasional untuk Admin & MR` → `fix(wilayah): kota kosong tidak lagi berarti semua kota (F1)`

---

## Langkah 2: `Request_policy` dan hapus bypass role Admin (F8, F2) 🛑 D2

**Masalah.** Aturan "siapa boleh apa terhadap satu surat" ada di dalam `Permohonan.php` (`_can_receive`, `_can_link`, `_can_edit_resi`, `_tester_data`) dan memakai `is_role('admin')` di 4 tempat (baris ±279, 292, 299, 351). Akibatnya, mencabut permission dari akun Admin tidak berpengaruh di tempat-tempat itu.

**Fakta penting:** di `config/access.php`, role `admin` secara default sudah memiliki `permohonan.approve`, `permohonan.approve_mr`, dan `permohonan.email`. Jadi untuk 3 dari 4 pengecekan, `is_role('admin')` hanya **mubazir** selama permission-nya tidak dicabut.

**File:** baru `application/libraries/Request_policy.php`; ubah `application/controllers/Permohonan.php`, `application/config/access.php`; migrasi baru `059_izin_terima_semua.php`.

**Langkah (dua commit terpisah; commit pertama tidak boleh mengubah perilaku):**

- [x] 2.1 **Commit A: pindahkan saja.** Buat `Request_policy` sebagai class PHP murni, tanpa `get_instance()` dan tanpa memuat model. Semua input diberikan lewat parameter:
  ```php
  class Request_policy {
  	public function can_receive(array $request, array $user, array $perms) { ... }
  	public function can_link(array $request, array $user, array $perms) { ... }
  	public function can_edit_resi(array $request, array $user, array $perms) { ... }
  	public function can_audit(array $user, array $perms) { ... }
  }
  ```
  Salin logikanya **persis**, termasuk `$user['role'] === 'admin'`. Controller memuat library ini lalu memanggilnya; method `_can_*` di controller dihapus. `compare` dan `e2e` harus bersih.
- [x] 2.2 **Commit B: ganti role dengan permission.**
  - `can_link`, `can_edit_resi`, `can_audit`: hapus cabang admin, karena admin sudah punya permission-nya secara default.
  - `can_receive`: ganti `admin` dengan permission baru `permohonan.receive_any` (sesuai jawaban D2).
  - Tambahkan `permohonan.receive_any` ke `$config['permissions']` di `access.php`. Role `admin` otomatis mendapatkannya, karena admin = semua permission kecuali yang dikecualikan.
  - Buat migrasi `059_izin_terima_semua.php` yang menambah baris `permissions` dan `role_permissions` untuk admin. Ikuti pola di `014_permohonan_bertingkat.php` baris ±90–110, dan naikkan `migration_version` ke 59.
- [x] 2.3 Tambahkan cek di suite E2E keamanan yang sudah ada: Admin yang `permohonan.approve_mr`-nya dicabut **tidak** bisa mengubah resi.

**Perubahan perilaku yang disengaja (commit B):** permission yang dicabut dari Admin sekarang benar-benar berlaku.

**Catatan pelaksanaan (24 Nov 2026):**
- Commit A (`318cdc6`) memindahkan aturan apa adanya; `compare` bersih, 8 suite surat lulus.
- Commit B: `can_audit(array $perms)` dan `can_edit_resi(array $request, array $perms)` tidak lagi menerima `$user` karena tidak dipakai setelah cabang admin dihapus. Migrasi `060_izin_terima_semua.php`.
- Commit C (tambahan, dari catatan Langkah 1): baris "Kepada:" surat (`Request_approval_model::_covers`) kini memakai `wilayah.nasional`, bukan "MR tanpa kota". Uji ada di `wilayah-fail-closed.js`.

**Commit:** `refactor(permohonan): Extract Class Request_policy (F8)` → `fix(permohonan): admin lewat permission, bukan role (F2)`

---

## Langkah 3: Sesi, password, dan tugas harian (N1, N2, F20, F3) 🛑 D3

**File:** `core/MY_Controller.php`, `controllers/Auth.php`, `controllers/Akun.php`, `models/User_model.php`, `models/Password_model.php`, `models/Login_model.php`, `controllers/Cron.php`.

- [x] 3.1 **N1: versi sesi wajib ada (fail-closed).**
  - `Auth::login`: tepat setelah `set_userdata('user_id', ...)`, set juga `sesi_versi` = `(int) $user['sesi_versi']`.
  - `MY_Controller::_resume_remembered_login`: setelah `set_userdata('user_id', ...)`, ambil user lalu set `sesi_versi`. Hindari query ganda; boleh mengembalikan user dari method ini kalau lebih rapi.
  - `Akun` (ganti password sendiri): setelah `change_own`, set `sesi_versi` ke nilai **baru** dari DB. Jangan sekadar `unset`.
  - `_same_session_version()`: kembalikan `$version !== NULL && (int) $version === (int) $user['sesi_versi']`. Hapus cabang yang otomatis mengadopsi versi.
  - **Perubahan perilaku yang disengaja:** sesi yang dibuat sebelum deploy akan keluar sekali. Catat ini di `docs/OPERASIONAL.md` bagian update.
- [x] 3.2 **N2: password hanya ditulis di satu tempat.**
  - Hapus penanganan `kata_sandi` dari `User_model::save()`.
  - Di `save_account()`, untuk akun **baru**: setelah `_save_with_cities()` (masih di dalam transaksi yang sama), panggil `$this->password_model->set($id, $data['password'], TRUE)`.
  - Hapus `array_diff_key(... 'password')` di baris ±126 kalau sudah tidak dibutuhkan, tapi pastikan form edit tetap mengabaikan field password.
  - `Migrate.php` **tidak** diubah, karena itu alat seed.
- [x] 3.3 **F20: password demo.** Di `Login_model::_flag_default_password`, pengecualian `PF_IZINKAN_SANDI_DEMO` hanya berlaku bila `ENVIRONMENT === 'development'`.
- [x] 3.4 **F3: tutup kunjungan otomatis di satu tempat saja** (D3 → **opsi B, 24 Nov 2026**: hanya lewat `Cron::harian`; `_close_stale_visits_daily()` dihapus, ada notifikasi Admin bila cron terlambat; titik integrasi API absen di `docs/OPERASIONAL.md` §5). Kalau cron terpasang: hapus `_close_stale_visits_daily()` dan pemanggilannya dari constructor, lalu perbarui README bagian "Alur sebuah request". Kalau tidak terpasang: hapus `tutup_kunjungan` dari `Cron::harian`.

**Commit:** satu commit per butir (3.1–3.4).

---

## Langkah 4: DRY mekanis berisiko rendah (F9, F13, F15, N6)

- [x] 4.1 **F9: rollback foto (Execute Around).** Tambahkan ke `libraries/Photo_upload.php`:
  ```php
  /** Jalankan $work; bila melempar exception, semua file di $paths dihapus lalu exception dilempar ulang */
  public function rollback_on_failure(array $paths, callable $work)
  ```
  Ganti 6 kemunculan pola ini: `Permohonan::_create_with_attachments`, `Permohonan::_save_attachments`, `Permohonan::_receive`, `Kunjungan_tl::_save_section`, `Logbook::_create_with_photo`, dan `models/master/Product_entity.php` ±baris 131. `delete()` sudah mengabaikan `NULL`, jadi `array_filter` cukup. Di `Kunjungan_tl`, penghapusan **foto lama setelah berhasil** tetap berada di luar helper.
- [x] 4.2 **F13: konstanta status.** Di `Stock_request_model` tambahkan `const PENDING = 'Menunggu'; const APPROVED = 'Disetujui'; const REJECTED = 'Ditolak';` dan susun `STATUSES` dari ketiganya. Ganti literal di `controllers/`, `models/`, dan `libraries/` (sekitar 56 kemunculan; cek dengan `grep -rn "'Menunggu'\|'Disetujui'\|'Ditolak'"`). Literal di dalam string SQL mentah juga diganti lewat konkatenasi. `Request_approval_model::DECISIONS` memakai konstanta yang sama. View boleh menyusul.
- [x] 4.3 **F15:** `views/permohonan/index.php:84` dan `views/logbook/index.php:97` menulis `'per_page' => 15` langsung. Kirim `per_page` dari controller (`self::PER_PAGE`) lewat data view.
- [x] 4.4 **N6:** `Logbook.php:68` menimpa `$_POST`. Ubah `MY_Controller::validate(array $rules, array $data = NULL)`, dengan `$data ?: $this->input->post()`. Logbook memberikan hasil `array_merge` ke `validate()` dan ke pembacaan input berikutnya, tanpa mengubah superglobal.

**Catatan pengerjaan (24 Nov 2026, branch `refactor/4-dry-mekanis`):**
- 4.1: pola rollback yang nyata ada **5**, bukan 6. `Product_entity::delete` menghapus foto *setelah* produk terhapus (bukan rollback), jadi dibiarkan. `rollback_on_failure` menangkap `Throwable` (sebelumnya sebagian hanya `Exception`/`Domain_exception`): foto selalu dibersihkan bila gagal. `_save_attachments` memanggilnya per lampiran dengan daftar foto yang sudah tersimpan.
- 4.2: model CI3 tidak punya autoloader. `Request_approval_model.php` memuat `Stock_request_model.php` dengan `require_once`, karena PHP menghitung konstanta kelas (`DECISIONS`) saat objek pertama dibuat, sebelum constructor sempat memuat model lain. `Shipment_report_model` memuat `stock_request_model` di constructor (Laporan Kiriman tidak memuat model surat lain). Yang sengaja tidak diganti: `Migrate.php` & `Dummy_data.php` (aturan 0.2 no. 4), label kolom ekspor `'Menunggu'` di `Permohonan::EXPORT_HEADER`, dan peta warna status umum di `ui_helper`.
- 4.3: `MY_Controller::paginate()` ikut mengembalikan `per_page`, sehingga nilai `self::PER_PAGE` sampai ke view lewat `+ $paging`. Selain dua view di atas, `kunjungan_tl/pantau.php` (angka 20) ikut diperbaiki.
- 4.4: callback `Logbook::_valid_district` membaca `form_validation->validation_data` (POST + profil terkunci), bukan `$this->input->post()`.

**Commit:** satu commit per butir.

---

## Langkah 5: Pecah `MY_Controller` (F5)

**Masalah.** 518 baris dan 49 method, mencakup auth, sesi, permission, wilayah, validasi, JSON, export, foto, layout, menu, dan badge.

**Target:** `MY_Controller.php` ≤ 250 baris. Controller turunan **tidak perlu diubah**: method `render()` dan `stream_xlsx()`/`xlsx()` tetap ada di `MY_Controller` sebagai pintu tipis.

- [x] 5.1 **Exporter.** Buat `libraries/Exporter.php` lalu pindahkan `xlsx`, `stream_xlsx`, `_stream_rows`, `_start_download`, `_export_too_big`, `_back_path`, dan `_log_export` ke sana. Dependensinya (user id, router, input GET) diberikan lewat parameter atau constructor. `MY_Controller::stream_xlsx()` dan `xlsx()` cukup mendelegasikan. Verifikasi dengan `compare` dan `tools/tests/regression/exports.js`.
- [x] 5.2 **Layout.** Buat `libraries/Layout.php` lalu pindahkan `render` (isinya), `_breadcrumbs`, `_menu_entry`, `_back_of`, `_layout_user`, `_layout_page`, `_quick_login_allowed`, `_menu`, `_visible_menu_items`, `_menu_badge`, dan `_pending_requests`. Muat `daily_store_model` **di dalam** Layout, sekaligus menyelesaikan F4 (temporal coupling).
- [x] 5.3 **Biarkan tetap di `MY_Controller`:** siklus constructor/`_remap`, `can`/`can_any`/`require_perm`/`require_post`, `json*`, `validate`, `paginate`, dan `date_param`. Bagian ini kecil dan dipakai semua controller, jadi memindahkannya hanya menambah lapisan (KISS).
- [x] 5.4 Perbarui README bagian "Struktur folder" (libraries baru).

**Catatan pengerjaan (24 Nov 2026, branch `refactor/5-pecah-my-controller`):**
- Konteks permintaan diberikan saat library dimuat: `Exporter` menerima `user_id`, `jenis` (controller/method), `filter` (GET); `Layout` menerima `user`, `perms`, `region`, `region_ids`. Library dimuat sekali per permintaan, di `MY_Controller::_exporter()` dan `render()`.
- `Exporter::xlsx(array $x, array $rows)` memakai array `file`/`header`/`title` (≤ 3 parameter); `MY_Controller::xlsx()` tetap dengan 4 parameter lama supaya controller tidak berubah. `EXPORT_CHUNK` → `Exporter::CHUNK`.
- F4: `daily_store_model` dimuat di `Layout::_today_store()`, tidak lagi bergantung pada `_needs_today_store()` di constructor.
- Jalur "Data terlalu banyak" (belum dicakup E2E) diuji sekali dengan `PF_EXPORT_MAX=1`: kembali ke halaman asal dengan pesan, jejak ekspor `ditolak = 1`.
- `MY_Controller`: 508 → 347 baris. Target ≤ 250 **belum tercapai**: sisanya adalah bagian yang menurut 5.3 tetap di sini (auth/sesi, wilayah, toko hari ini, izin, validasi + callback, JSON, `send_photo`). Pemangkasan lebih lanjut butuh keputusan baru, bukan bagian langkah ini.
- Commit: Exporter (`5a9d559`) lalu Layout, `compare` bersih setelah masing-masing.
- **Lanjutan 25 Nov 2026 (branch `refactor/5b-session-guard`, pemilik repo memilih "pangkas lagi"):** `MY_Controller` 347 → **252** baris.
  - `Session_guard` (baru): `user()` (sesi + versi sesi fail-closed + "ingat saya"), `enforce_password_change()`, `require_today_store()`, `current_path()`. Penolakan tamu **tetap** di `MY_Controller::_reject_guest()` karena `Tanda_tangan` menimpanya (401 teks); `_json_exit()` & `_exit_if_ajax()` jadi publik (awalan `_` = bukan URL) supaya dipakai Session_guard.
  - `Field_rules` (baru): `valid_phone` & `valid_birth_date` sebagai *named callable* form_validation (dulu callback `_valid_*` di controller); pesan galat dicek sama persis di LogBook & Data Customer.
  - `send_photo` → `Image_store::send()`.
  - Target ≤ 250 meleset 2 baris; sisanya inti yang menurut 5.3 tetap di sini.

**Commit:** satu commit per class yang diekstrak. `compare` harus bersih setelah setiap commit.

---

## Langkah 6: Revisi aturan method dan rapikan baris panjang (F18, F6, F7)

- [x] 6.1 **F18 dulu:** bersihkan `composer.json`. Ubah `"php"` menjadi `">=7.4"` (minimum realistis untuk dompdf 3), lalu hapus script `test:coverage`, `post-install-cmd`, `post-update-cmd`, dan `mikey179/vfsstream`. Hapus juga `readme.rst` dan `license.txt` bawaan framework (pertahankan lisensi CodeIgniter di `system/`). Jalankan `composer validate`.
- [x] 6.2 **Ubah `tools/tests/regression/method-stats.php`:**
  - maks. **15 baris** per method (dari sebelumnya 10);
  - maks. **140 karakter per baris** untuk file PHP di `application/` (di luar `views/`, `migrations/`, `config/`);
  - pelanggaran yang sudah ada dicatat di `tools/tests/regression/line-length-baseline.txt` (daftar `file:baris`). Pelanggaran **baru** membuat test gagal, sedangkan yang sudah tercatat cukup dilaporkan. Daftar ini hanya boleh berkurang.
- [x] 6.3 Rapikan baris panjang **per file, satu commit per file**. Mulai dari yang terburuk: `Kunjungan_tl.php:104`, `models/master/Product_entity.php` baris 81–86, `models/master/Ba_entity.php:51`, `Notification_feed_model.php:48`, `Master_model.php:10`. Teknik yang dipakai: Extract Variable dan pemecahan argumen array per baris. **Jangan** membuat method baru hanya untuk memendekkan baris. Setelah tiap file selesai, hapus entrinya dari baseline.
- [x] 6.4 **F7: inline method yang tidak menambah makna.** Kriterianya: non-publik, dipanggil tepat satu kali, isi 1–2 baris, dan namanya hanya mengulang apa yang dipanggil. Contoh: `Permohonan::_actions()` (hanya `steps_for($this->perms)`). Jangan inline method yang namanya menjelaskan aturan bisnis.
- [x] 6.5 Perbarui README bagian "Konvensi kode" sesuai aturan baru.

**Catatan pengerjaan (24 Nov 2026, branch `refactor/6-aturan-method`):**
- 6.1: `composer.lock` ikut diperbarui (hanya `mikey179/vfsstream` hilang; 5 paket produksi tidak berubah; platform PHP `>=7.4`); `composer validate` valid. Bagian `suggest` (`random_compat`, hanya untuk PHP 5) ikut dihapus. `license.txt` **dipindah** ke `system/license.txt` (tidak ada berkas lisensi lain di `system/`), `readme.rst` dihapus.
- 6.2: baseline mencatat `file:baris` + **sidik isi baris** dan dicocokkan per file & sidik, sehingga baris yang bergeser (mis. karena inline di 6.4) tidak dianggap baru. `--init-baseline` hanya membuat daftar bila belum ada; `--prune-baseline` hanya membuang entri, tidak pernah menambah. Daftar awal: 898 baris di 81 file.
- 6.3: kelima file dirapikan seluruhnya (65 baris): `Kunjungan_tl`, `Product_entity`, `Ba_entity`, `Notification_feed_model`, `Master_model`. Data form `Product_entity::fields()` dipindah ke konstanta `FIELDS` (bukan method baru) karena pemecahan per baris membuat method > 15 baris; aturan ber-callback `valid_sale_price` tetap ditambahkan di `fields()`, hasilnya dicek identik (Tahap 5 audit, 8 Des 2026: dipindah ke `rules($id, $input)` agar model tidak membaca `$this->input`). String SQL dipecah dengan penggabungan sehingga SQL-nya tetap sama. Baseline sekarang 833 entri; sisanya dirapikan bertahap (mis. saat file disentuh).
- 6.4: di-inline `Permohonan::_actions()` dan `Logbook::_form_rules()`. Dipertahankan: `Stok::_tl_visit_store()` (membungkus pemuatan model), method pesan/aturan bisnis lain, dan `Analisis_kulit::_rules()` (fitur diarsipkan, D4).
- Commit dibuat dua tahap supaya `line-length-baseline.txt` tidak masuk dua commit sekaligus: (1) 6.1 + 6.2, lalu (2) perapian, inline, pengurangan baseline, dan dokumen.

---

## Langkah 7: Presenter timeline surat (F14)

**Masalah.** `views/permohonan/lihat.php` baris 5–40 menyusun timeline persetujuan dengan cabang `if`/`elseif`. Logika ini tidak terkena aturan method dan tidak bisa diuji.

- [x] 7.1 Buat `libraries/Request_timeline.php` (PHP murni) dengan `build(array $request, array $step_labels)` yang mengembalikan array baris `judul`, `state`, `ket`. Pindahkan logikanya **persis**, termasuk format tanggal `$fmt`.
- [x] 7.2 Controller `Permohonan::_detail_data` menambahkan `'timeline' => ...`, dan view cukup melakukan `foreach`.
- [x] 7.3 Buat test PHP sederhana `tools/tests/unit/request_timeline.php` dengan gaya yang sama seperti `method-stats.php` (tanpa PHPUnit). Isinya kasus Menunggu TL, Menunggu MR, Disetujui + email terkirim, Ditolak di TL, dan surat lama tanpa approval. Tambahkan perintah `unit` di `run.sh`.
- [x] 7.4 `compare` harus bersih: HTML halaman detail surat tidak boleh berubah.

**Catatan pengerjaan (24 Nov 2026, branch `refactor/7-timeline-surat`):**
- `build(array $request, array $labels)`: parameter kedua berisi `steps` (STEP_LABELS) **plus** `recipient` (`Request_letter::recipient_label`) dan `ship` (`Request_shipping_model::label`). Kedua label itu berasal dari class CI, jadi dihitung controller (`Permohonan::_timeline_data`) supaya library tetap PHP murni.
- `$fmt` di view kini memanggil `Request_timeline::when()` (dipakai juga di luar timeline: link MR, riwayat email).
- Ringkasan status di kartu samping (`$now`, `$done`) tetap di view karena hanya membaca hasil timeline.
- Selain 5 kasus di atas, unit test menambah kasus email gagal + cara kirim, dan surat diterima dengan review (kota tanpa TL). Kesetaraan dengan kode view lama juga dicek sekali di 7.776 kombinasi data (0 beda); skrip pembandingnya tidak di-commit.
- `compare`: 63 halaman detail surat identik.

---

## Langkah 8: Konsolidasi penulis file (F11, F12)

- [x] 8.1 **F11.** Buat `Xlsx_stream` bisa menulis ke buffer (callable `$out` yang menampung string), lalu ubah `MY_Controller::xlsx()` atau `Exporter` agar memakainya. Setelah semua pemanggil `xlsx_writer` beralih, hapus `libraries/Xlsx_writer.php`. Verifikasi dengan `tools/tests/regression/exports.js` dan `compare-xlsx.php`: isi sel dan lebar kolom harus sama.
- [x] 8.2 **F12.** Pindahkan `uuid()` dari `Signature` ke `helpers/format_helper.php` (atau helper baru `file_helper.php`), sehingga `Skin_photo` tidak perlu memuat `Signature`. Buat superclass `libraries/Image_store.php` berisi `dir()`, `path()`, dan `delete()` yang selama ini identik di `Signature`, `Skin_photo`, dan `Photo_upload`, masing-masing dengan konstanta `DIR`/`PATH_PATTERN` sendiri.

**Catatan pengerjaan (24 Nov 2026, branch `refactor/8-penulis-file`):**
- 8.1: `Xlsx_stream` mewarisi `Xlsx_writer`, jadi bagian bersama (konstanta XML, sel, lebar kolom, entri ZIP) dipindah ke `Xlsx_stream`, yang kini mandiri. `build($header, $rows, $title)` menulis ke buffer dan menahan **semua** baris sebagai contoh lebar kolom (sama seperti `Xlsx_writer`) serta menulis `<dimension>`. `start()` kini mengatur ulang seluruh keadaan, sehingga satu objek aman dipakai lagi.
- 8.1 verifikasi: 9 ekspor lewat `xlsx()` ditandai BEDA oleh `compare-xlsx.php` hanya karena **urutan entri ZIP** (lembar kerja kini ditulis pertama); isi setiap entri identik (dicek sekali tanpa memedulikan urutan: 11/11 sama). Dicek juga terhadap `Xlsx_writer` lama di 24 kombinasi data acak 0–1.000 baris: 0 beda. Baseline berikutnya dibuat dari `Xlsx_stream`, jadi `compare` kembali bersih.
- 8.2: `uuid()` di `format_helper` (sudah dimuat otomatis); `Skin_photo` & `Photo_upload` tidak lagi memuat `Signature` dan tidak punya constructor. `Image_store` (abstrak) berisi `dir()`, `path()`, `delete()`, `_ensure_dir()` dan pola `UUID`; `Photo_upload` (beberapa folder) menimpa `_pattern()`. Pola path baru dicek sama persis dengan yang lama. Migrasi 022 punya `_uuid()` sendiri dan tidak disentuh (aturan 0.2 no. 4).
- Dokumen ini sempat terpotong oleh commit docs B2 (`5ca1a75`, hilang Langkah 8–9 & lampiran) dan B3 (`e4c2a68`, hilang Langkah 6–7) akibat skrip pembaruan yang lupa menyambung sisa file; dipulihkan dari `07edf88` dan `5ca1a75` di branch ini.

---

## Langkah 9: Bersih-bersih (F10, F16, F17, F19, F21, N3, N4, N5) 🛑 D4

- [x] 9.1 **F10:** gabungkan `EXPORT_HEADER` dan `_export_row` menjadi satu definisi kolom `array('Label' => function ($row) { ... })` di 9 file (`Customer`, `Kiriman`, `Kunjungan_tl`, `Laporan`, `Permohonan`, `Logbook`, `Performa`, `Stok`, `models/master/Product_entity`). Kerjakan satu file per commit dan verifikasi dengan `exports.js`.
- [ ] ~~9.2~~ **Ditunda (D4: tetap diarsipkan sampai LineVu siap).** **F16 (sesuai D4):** hapus `tambah`, `simpan`, dan jalur impor di `Analisis_kulit`, beserta method model, view, dan JS yang hanya dipakai di sana. Pertahankan `index`, `lihat`, `foto`, `customer`, dan `hapus`. Tulis hash commit penghapusan di `docs/FITUR.md` supaya mudah dikembalikan.
- [x] 9.3 **F17:** `Request_approval_model::STEPS` jadi satu daftar `array('TL', 'MR')`, dan perbarui `steps_of()`/`next_step()`.
- [x] 9.4 **F19:** README "migrations 001–039" → hapus rentang angkanya.
- [x] 9.5 **N3:** di `config/database.php`, akun migrasi hanya dipakai saat `$_SERVER['argv']` memanggil `migrate`, jadi `Cron` memakai akun web (DML).
- [x] 9.6 **N4 + N5:** di `config/config.php`, host lokal/LAN hanya diterima bila `ENVIRONMENT === 'development'`. Default `ufienterprise.com` dihapus dari kode. Kalau `PF_APP_HOSTS` kosong di production, `base_url` memakai `localhost` dan aplikasi menulis `log_message('error', 'PF_APP_HOSTS belum diisi')`. Perbarui `docs/OPERASIONAL.md` bahwa `PF_APP_HOSTS` wajib diisi.
- [x] 9.7 **F21:** isi `encryption_key` dari env `PF_ENCRYPTION_KEY` (boleh kosong selama library Encryption tidak dipakai), lalu dokumentasikan di `OPERASIONAL.md`.

**Catatan pengerjaan (25 Nov 2026, branch `refactor/9-bersih-bersih`):**
- 9.1 **diganti pengaman otomatis (keputusan pemilik repo):** definisi `'Label' => closure` untuk ekspor 14–26 kolom tidak muat aturan C1 (method ≤ 15 baris, baris ≤ 140 karakter; closure tidak bisa disimpan di konstanta), dan Laporan Penjualan / Permohonan tidak berbentuk satu baris data = satu baris Excel. Risiko F10 (judul & isi bergeser) ditutup di `Exporter::_check_columns()`: setiap baris harus berisi kolom sebanyak judulnya. Saat uji (`PF_EXPORT_STRICT=1` di `run.sh`) ekspor gagal; di produksi hanya dicatat ke log. Dibuktikan: 11 ekspor baseline lolos, sedangkan judul Performa & LogBook yang sengaja dikurangi satu langsung gagal di uji. Kode ekspor di 9 file tidak diubah.
- 9.3: `STEPS` jadi `array('TL', 'MR')`; `next_step($step)` tanpa parameter `$jalur` (pemanggil di `Request_approval_model` & `Request_shipping_model` ikut diubah).
- 9.4: README tidak lagi menyebut rentang nomor migrasi.
- Langkah 9 selesai kecuali 9.2 (ditunda, D4). Seluruh rencana refactor selesai.

---

## Lampiran A: Indeks temuan

| ID | Ringkasan | Langkah | Prioritas |
| --- | --- | --- | --- |
| F1 | Batas wilayah fail-open (MR tanpa kota = nasional) | 1 | P1 |
| F2 | `is_role('admin')` melewati permission | 2 | P1 |
| F3 | Tutup kunjungan otomatis di constructor dan di Cron | 3 | P2 |
| F4 | Temporal coupling `daily_store_model` di layout | 5 | P3 |
| F5 | `MY_Controller` god class | 5 | P2 |
| F6 | 578 baris lebih dari 150 karakter (aturan 10 baris dicurangi) | 6 | P2 |
| F7 | 311 method non-publik dipanggil sekali | 6 | P3 |
| F8 | Aturan otorisasi surat ada di controller | 2 | P2 |
| F9 | Pola rollback foto diulang 6× | 4 | P2 |
| F10 | `EXPORT_HEADER` dan `_export_row` sebagai array paralel | 9 | P3 |
| F11 | Dua penulis XLSX dengan ZIP buatan sendiri | 8 | P2 |
| F12 | Kode penyimpanan gambar terduplikasi | 8 | P3 |
| F13 | 56 literal string status | 4 | P2 |
| F14 | Logika timeline di view | 7 | P2 |
| F15 | `per_page` 15 di-hardcode di view | 4 | P3 |
| F16 | Jalur impor Analisis Kulit yang diarsipkan | 9 | P3 |
| F17 | `STEPS` dengan dua jalur identik | 9 | P3 |
| F18 | `composer.json` dan sisa framework | 6 | P3 |
| F19 | README basi (migrasi 001–039) | 9 | P3 |
| F20 | Bypass password demo lewat env | 3 | P2 |
| F21 | `encryption_key` kosong | 9 | P3 |
| N1 | Versi sesi kosong diterima (fail-open) | 3 | P2 |
| N2 | Password di-hash di dua tempat | 3 | P2 |
| N3 | Cron memakai akun DB ber-hak penuh | 9 | P3 |
| N4 | Host lokal/LAN diterima di production | 9 | P3 |
| N5 | Domain production di-hardcode sebagai default | 9 | P3 |
| N6 | `$_POST` ditimpa di `Logbook.php:68` | 4 | P3 |

## Lampiran B: Yang sengaja TIDAK dikerjakan

- **Tidak** menerapkan design pattern yang tidak dibutuhkan smell mana pun: State (alur persetujuan hanya 2 tahap), Observer (notifikasi), Singleton, Abstract Factory, Visitor, dan sejenisnya.
- **Tidak** mengejar duplikasi 0%. Duplikasi saat ini 0,69%, dan kemiripan kebetulan tidak dianggap duplikasi.
- **Tidak** memigrasikan framework (CI3 → CI4/Laravel) di rencana ini. Kalau migrasi itu diputuskan nanti, Langkah 2, 5, dan 7 (class PHP murni) sudah mengurangi biayanya.
