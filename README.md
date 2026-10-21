# Prima Field — aplikasi lapangan Beauty Advisor Primaderma

Repository: **`prima-visit`**

**Prima Field** (by Primaderma): kunjungan toko, LogBook customer, stok toko, dan surat permohonan produk untuk Beauty Advisor, Team Leader, Manager Retail, Admin Wilayah, dan Admin.

Aplikasi web (CodeIgniter 3 + MySQL + Tailwind CSS 3) untuk mencatat kunjungan harian Beauty Advisor, LogBook customer, stok toko & kondisi tester, jadwal tim, dan laporan. Spesifikasi lengkap ada di [prd.md](prd.md).

## Kebutuhan

- PHP 7.4 – 8.1 (ekstensi `mysqli`)
- MySQL 5.7+ / 8.0
- Node.js (hanya untuk build CSS)

## Instalasi (lokal / Laragon)

```bash
# 1. Buat database
mysql -uroot -e "CREATE DATABASE offline_primaderma CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"

# 2. Buat tabel & data awal
php index.php migrate          # skema + wilayah Indonesia (38 provinsi, 514 kab/kota, 7.285 kecamatan) + katalog produk
php index.php migrate seed     # role & permission + satu akun Admin (kata sandi acak, tampil sekali)

# 3. Build CSS
npm install
npm run build                  # atau `npm run dev` saat mengubah tampilan
```

Buka `http://offline_primaderma.test/` (atau `http://localhost/offline_primaderma/`).

Koneksi database default: `root` tanpa kata sandi ke `offline_primaderma` di `localhost`. Di server, atur lewat environment variable `DB_HOST`, `DB_USER`, `DB_PASS`, `DB_NAME` (lihat `application/config/database.php`).

### Data awal

- **Katalog produk** (migrasi `020_katalog_produk`): 22 produk jual (SKU resmi `K0xxxx`, HNA/harga jual **termasuk PPN**, data Oktober 2026), 12 tester (`TS-xxx`), 16 sample (`SM-xxx`). Ubah / tambah lewat *Data Master → Produk*.
- **Hak akses** (`application/config/access.php`): 5 role dan 26 permission bawaan; atur lebih lanjut di menu *Permission*.
- **Akun Admin** dari `migrate seed`: email `admin@primaderma.id` (atau `PF_ADMIN_EMAIL` / `PF_ADMIN_NAME` saat menjalankan seed), kata sandi acak yang ditampilkan sekali dan wajib diganti saat login pertama.
- Kota, retailer, toko, dan akun tim (TL, BA, Admin Wilayah, Manager Retail) dibuat Admin lewat *Data Master* dan *Pengguna & Role*.

**Data demo** (kota, toko, 15 akun demo berkata sandi `Primaderma123`, jadwal, kunjungan, LogBook, stok, surat) hanya untuk database uji: `php index.php migrate fresh` / `migrate demo` menolak berjalan bila nama database tidak berakhiran `_test`. Uji otomatis (`tools/tests`) memakainya. Tombol **masuk cepat** per role di halaman login dan pemilih *Dev* di topbar juga hanya muncul saat development, diakses dari laptop sendiri, **dan** memakai database uji.

### Membagikan dari laptop (tanpa hosting)

Untuk dicoba beberapa perangkat sebelum ada hosting. Laptop harus menyala dan MySQL Laragon berjalan.

1. Jalankan `tools\bagikan.bat` (dobel-klik). Aplikasi berjalan di port 8080 dalam **mode production** lewat `tools/router.php`: tombol masuk cepat mati, error tidak ditampilkan, dan hanya `assets/` yang disajikan langsung (server bawaan PHP tidak membaca `.htaccess`, jadi router memblokir `application/`, `system/`, `vendor/`, file tanda tangan, dll.).
2. Pilih salah satu:
   - **Wi-Fi yang sama:** dobel-klik `tools\bagikan-wifi.bat` (= `bagikan.bat lan`), lalu buka `http://IP-LAPTOP:8080` dari perangkat lain. Profil Wi-Fi laptop harus **Private** dan PHP diizinkan di Windows Firewall (centang *Private networks*).
   - **Dari mana saja:** di jendela lain jalankan `C:\laragon\bin\ngrok\ngrok.exe http 8080`, lalu bagikan alamat `https://….ngrok-free.app` yang muncul. Pengunjung pertama kali akan melihat halaman peringatan ngrok → klik *Visit Site*.
3. Tutup jendelanya untuk berhenti berbagi.

Di belakang tunnel, `base_url` dan cookie otomatis memakai HTTPS (`X-Forwarded-Proto`). Pastikan semua akun sudah mengganti kata sandi awalnya sebelum alamatnya dibagikan.

### Reset / rollback database

```bash
php index.php migrate fresh       # KHUSUS database uji (*_test): hapus semua tabel → migrate + hak akses + data demo
php index.php migrate version 2   # turun/naik ke versi migrasi tertentu
```

> `migrate fresh` menghapus semua data — **jangan** dijalankan pada database yang sudah dipakai tim. Sebelum migrasi skema baru, buat backup dulu: `powershell -NoProfile -ExecutionPolicy Bypass -File tools\backup\backup-db.ps1 -Force`.

## Backup database

Backup otomatis harian (dipasang dengan `tools\backup\install-backup.ps1`, aman dijalankan ulang):

- **Jadwal:** Task Scheduler *Prima Field - Backup Database*, tiap hari 12:00 & 16:00; bila laptop mati saat jadwal, berjalan begitu menyala. Hanya satu backup per hari.
- **Lokasi:** `C:\laragon\backup\offline_primaderma\offline_primaderma_<tanggal>_<jam>.sql.gz` — folder hanya bisa dibuka akun Windows pemilik, SYSTEM, dan Administrators (dump berisi data customer). Backup sebelum migrasi lama ada di subfolder `pre-migrasi\`.
- **Rotasi:** backup lebih dari 14 hari dihapus, tetapi 7 backup terbaru selalu disimpan.
- **Akun MySQL `prima_backup`:** baca-saja, hanya database aplikasi. Kata sandinya acak, tersimpan di `.backup.cnf` di folder backup (hanya bisa dibaca akun pemilik) — tidak pernah tertulis di skrip.
- **Pemeriksaan:** dump harus berakhir `-- Dump completed`; hasil & kegagalan tercatat di `backup.log` (kode keluar ≠ 0 bila gagal — terlihat di Task Scheduler, kolom *Last Run Result*).
- **Backup manual:** `powershell -NoProfile -ExecutionPolicy Bypass -File tools\backup\backup-db.ps1 -Force`

**Memulihkan** (selalu coba dulu ke database terpisah, lalu periksa isinya):

```bash
mysql -uroot -h127.0.0.1 -e "CREATE DATABASE pf_restore CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
gzip -dc /c/laragon/backup/offline_primaderma/offline_primaderma_2026-10-12_0714.sql.gz | mysql -uroot -h127.0.0.1 pf_restore
# bila benar: hentikan pemakaian aplikasi, backup kondisi sekarang (-Force), lalu pulihkan ke offline_primaderma
```

Salin folder `C:\laragon\backup\offline_primaderma\` secara berkala ke tempat lain (disk eksternal / cloud) — satu salinan di luar laptop melindungi dari laptop rusak atau hilang.

## Uji otomatis

Uji end-to-end (Chrome), snapshot regresi semua halaman & ekspor Excel, cek error JS/CSP, audit SQL, dan konvensi panjang method ada di **`tools/tests/`** — panduan lengkap di [`tools/tests/README.md`](tools/tests/README.md).

```bash
npm install                        # sekali
bash tools/tests/run.sh e2e        # 13 suite, ±450 cek, ±5 menit
bash tools/tests/run.sh baseline   # sebelum mengubah kode …
bash tools/tests/run.sh compare    # … sesudahnya: tampilan & ekspor tidak berubah tanpa sengaja
```

Uji memakai database `offline_primaderma_test` dan folder data sendiri (`tools/tests/.storage`, lewat environment variable `PF_STORAGE_DIR`) — database, tanda tangan, dan outbox aplikasi yang dipakai tidak tersentuh.

## Surat permohonan produk

Menu **Permohonan Produk**. BA (permission `permohonan.create`) mengajukan surat permohonan **Tester, Sample, dan Produk Jual** untuk toko di kota tugasnya. Validasinya bertingkat (migrasi 014); jalurnya ditentukan otomatis dari isi surat:

| Jalur | Isi surat | Tahap validasi |
|---|---|---|
| Standar | hanya Tester / Sample | BA → **Team Leader** → **Manager Retail** → selesai |
| Produk Jual | memuat minimal satu Produk Jual | BA → **Team Leader** → **Manager Retail** → **Admin Wilayah** → **TTD Toko** → email ke distributor |

| Tahap | Permission | Default | Cakupan |
|---|---|---|---|
| Team Leader | `permohonan.approve` | TL, Admin | TL: kota tugasnya |
| Manager Retail | `permohonan.approve_mr` | Manager Retail, Admin | MR tanpa kota = **nasional**; MR berkota = kota itu |
| Admin Wilayah | `permohonan.approve_aw` | Admin Wilayah, Admin | semua kota di provinsinya |
| TTD Toko | — | BA pemilik surat (Admin bisa mewakili) | — |

- **Kota tanpa Team Leader** (migrasi 021): bila kota toko belum punya akun Team Leader aktif saat surat dibuat, tahap Team Leader **dilewati otomatis** — surat langsung ke Manager Retail (`stock_requests.tanpa_tl = 1`). Form, halaman surat, surat/PDF, dan email menyebutkannya, dan blok tanda tangan Team Leader tidak dicetak. Begitu Admin membuat akun Team Leader untuk kota itu, surat **berikutnya** kembali melewati Team Leader; surat lama tetap seperti saat dibuat.
- Tiap tahap hanya bisa diputuskan oleh pemegang tahap yang sedang berjalan (tidak bisa melompat / dua kali). **Tolak** di tahap mana pun wajib dengan alasan dan menghentikan surat. Admin bisa mewakili tahap mana pun (mis. kota yang belum punya TL / Admin Wilayah).
- Riwayat tiap tahap (penyetuju, waktu, tanda tangan, alasan tolak) disimpan di `stock_request_approvals`; halaman surat menampilkan **linimasa tahap**, dan surat (web & PDF) memuat blok tanda tangan semua tahap.
- **Tanda tangan pemohon & penyetuju** (menu *Tanda Tangan*): BA (pemohon), TL, Manager Retail, dan Admin Wilayah membuat tanda tangan dengan **menggambar langsung di layar** (kanvas, tab default — cocok di HP) atau **mengunggah foto**. Gambar diproses ulang di server (latar terang → transparan, tepi dipotong, maks. 600×220 px).
  - **Penyimpanan** (migrasi 022): file fisik PNG di `uploads/signatures/<uuid>.png` (nama UUID v4 — tidak bertabrakan & tidak bisa ditebak); database hanya menyimpan **path relatif** di `users.tanda_tangan_url` (mis. `signatures/3f2a…-….png`), bukan BLOB. Folder bisa dipindah lewat env `PF_UPLOAD_DIR`.
  - **Unggah** — `POST akun/simpan_ttd` (multipart, field `ttd`; atau `ttd_kanvas` = gambar kanvas). Validasi: ekstensi `.jpg/.jpeg/.png`, maks. **2 MB**, dan **isi file** harus PNG/JPEG asli (tanda tangan byte lewat `getimagesize` + tipe MIME lewat `fileinfo` harus cocok, lalu dibaca ulang dengan GD) — skrip/berkas lain yang disamarkan ekstensinya ditolak. Pengaturan di `application/config/signature.php`.
  - **Membaca file** — `GET /tanda-tangan/<uuid>.png` (`controllers/Tanda_tangan.php`) **wajib login**; tamu mendapat 401, nama tidak sah 404, respons `no-store`. Folder `uploads/` tidak pernah disajikan langsung oleh web server (nginx & `.htaccess` hanya menyajikan `assets/`; `uploads/.htaccess` menolak semua). Halaman web memakai URL ini; **PDF & email** menanam gambarnya (dibuka di luar sesi login).
  - **Base URL** gambar dari env **`SIGNATURE_BASE_URL`** (kosong = base URL aplikasi). Harus satu domain dengan aplikasi karena file dikirim berdasarkan cookie sesi login.
  - **TTD Toko**: pihak toko tidak punya akun — tanda tangannya digambar di HP BA yang sedang login (kanvas), disimpan dengan cara yang sama di `stock_requests.ttd_toko_file`, dan hanya bisa dilihat pengguna yang login.
  - **BA wajib bertanda tangan sebelum mengirim surat** (migrasi 015). Di form *Buat Surat* ada kartu "Tanda tangan pemohon"; bila belum ada, BA bisa menggambarnya di modal tanpa meninggalkan form (isi form tetap). Tanda tangan dibubuhkan di blok **Pemohon** pada surat (web & PDF).
  - Penyetuju **wajib** punya tanda tangan untuk menyetujui.
  - Path tanda tangan **disalin ke surat** saat diajukan (`stock_requests.ttd_pemohon_file`) / disetujui (`stock_request_approvals.ttd_file`), jadi surat lama tidak berubah bila tanda tangan diganti/dihapus. File lama yang tidak dipakai surat mana pun langsung dibuang dari disk.
- **Isi surat**: identitas toko cukup **nama toko + lokasi toko** (alamat toko, ditambah kota bila belum tertulis) — tanpa nama retailer. **Kode barang hanya untuk Produk Jual**: kolom *Kode* muncul bila surat memuat Produk Jual; Tester & Sample tanpa kode (di form, surat, PDF, dan email).
- **TTD Toko (kanvas)**: setelah Admin Wilayah menyetujui, BA membuka surat di HP dan menekan *Minta tanda tangan toko* — pihak toko mengisi nama & jabatan lalu tanda tangan langsung di layar (jari / stylus / mouse). Gambar divalidasi & diproses ulang di server seperti tanda tangan unggahan.
- **Email otomatis**: saat TTD Toko selesai, PDF surat dikirim ke **email distributor** kota toko (*Data Master → Kota*, boleh beberapa, dipisah koma) dan **email Admin Wilayah** kota itu. Riwayat pengiriman tampil di halaman surat (`email_log`); Admin Wilayah/Admin bisa **Kirim ulang**. Distributor lalu mengirim barang, dan **hanya Admin Wilayah** yang mencatat *Barang masuk* di Stok Toko.
  - Pengaturan SMTP lewat environment variable: `SMTP_HOST`, `SMTP_PORT` (587), `SMTP_USER`, `SMTP_PASS`, `SMTP_CRYPTO` (`tls`/`ssl`), `MAIL_FROM`, `MAIL_FROM_NAME` (lihat `application/config/email.php`).
  - Bila SMTP belum diatur (mis. di laptop), email **disimpan** sebagai file `.eml` (lengkap dengan PDF) di `application/cache/outbox/` dan dicatat berstatus *Disimpan* — bisa dibuka dengan Outlook/Thunderbird. Kota tanpa penerima dicatat *Gagal* dengan alasannya.
- Nomor surat otomatis: `PMH/<kode kota>/<tahun>/<bulan>/<id>`. Produk yang sama dalam satu surat digabung; maksimal 50 produk.
- **Notifikasi & badge menu**: penyetuju — jumlah surat yang menunggu validasinya (tab *Perlu tindakan*); BA — surat yang menunggu tanda tangan toko, serta surat disetujui / ditolak beserta alasannya (14 hari terakhir).
- **Ekspor PDF** (dompdf, A4) bisa dilakukan BA pemilik surat dan semua penyetuju yang berhak melihatnya.
- Persetujuan tidak menambah stok otomatis — Admin Wilayah mencatat *Barang masuk* saat barang dari distributor diterima.

### Role Manager Retail

Akun demo: `sinta.mr@primaderma.id` (nasional). MR tanpa kota = semua wilayah; MR berkota = kota itu. Hak bawaan (migrasi 023):

- **Validasi surat permohonan** (tahap setelah Team Leader, atau tahap pertama di kota tanpa TL) — `permohonan.approve_mr`, cakupan penuh wilayahnya.
- **Memantau Team Leader** — menu *Kunjungan TL* (`kunjungan_tl.view`, juga dimiliki Admin): posisi tiap TL hari ini, rekap per TL (jumlah kunjungan, toko berbeda, rata-rata durasi, lupa check-out, kunjungan terakhir), dan detail kunjungan beserta catatannya; filter tanggal/TL/toko/status. Dashboard MR & Admin menampilkan kartu *Kunjungan Team Leader hari ini*.
- **Memantau BA di kota tanpa Team Leader** — Jadwal Tim, Target & KPI, Performa BA, Riwayat LogBook, Riwayat Kunjungan, ringkasan tim di dashboard, dan notifikasi "ditutup otomatis" hanya mencakup **kota yang belum punya TL aktif** (`User_model::ba_city_ids`, sama dengan aturan surat tanpa TL). Begitu Admin membuat/mengaktifkan akun TL untuk sebuah kota, kota itu **otomatis** pindah ke TL; bila TL dinonaktifkan, kota kembali ke MR — tidak perlu mengubah permission. Header halaman tersebut menampilkan "Wilayah kota tanpa TL".
- **Data Master Kota, Retailer, Toko** (`master.kota`, `master.toko`) — tambah, ubah, nonaktifkan seperti Admin; hapus tetap ditolak bila data masih dipakai (toko, pengguna, jadwal, stok, surat, kunjungan TL).

Implementasi cakupan: controller pemantauan BA memasang `protected $ba_monitoring = TRUE;` (Jadwal, Logbook, Performa, Target, Riwayat); `MY_Controller` lalu mempersempit wilayah MR ke kota tanpa TL, sedangkan layout (menu, badge, notifikasi surat) tetap memakai cakupan penuh lewat `MY_Model::within()`.

### Kunjungan Team Leader (migrasi 023)

Menu **Kunjungan Toko** (`kunjungan_tl.record`, TL): pilih toko aktif di kota tugasnya → *Check-in* saat tiba → *Selesai & Check-out* dengan **catatan wajib** (5–1.000 karakter: temuan, kondisi BA/display/stok, tindak lanjut). Tanpa jadwal; hanya satu kunjungan berjalan per TL. Kunjungan yang lupa di-check-out ditutup otomatis keesokan hari (status *Ditutup Otomatis*, jam 23:59:59), bersamaan dengan penutupan kunjungan BA. Data di tabel `tl_visits`; ekspor Excel di halaman pantau untuk role dengan `laporan.export`.

## Wilayah Team Leader

Setiap Team Leader hanya melihat dan mengelola data **wilayahnya** = *kota tugas* di akunnya (Pengguna & Role → kolom Kota). Admin tetap melihat semua wilayah; BA tetap dibatasi pada datanya sendiri.

- Berlaku di semua menu TL: dashboard, notifikasi & badge, Jadwal Tim, Stok Toko, Performa BA, Riwayat LogBook/Kunjungan, Target & KPI, Laporan Penjualan, Data Master Produk, pencarian, dan semua ekspor Excel.
- Role **Admin Wilayah** berskala **provinsi** (migrasi 016): di Pengguna & Role diisi *Provinsi* (wajib, bukan kota), dan ia melihat & mengelola **semua kota di provinsi itu** — stok toko (barang masuk & stok opname), surat permohonan tahap Admin Wilayah, serta menerima email surat yang selesai. Provinsi tiap kota diatur di **Data Master → Kota** (wajib); mengubah provinsi kota langsung mengubah wilayah Admin Wilayah. Migrasi 016 mengisi provinsi kota otomatis dari nama kota (data Kepmendagri) dan mengubah kota tugas Admin Wilayah lama menjadi provinsinya.
- **Dashboard Admin Wilayah hanya berisi stok** (tanpa kunjungan, LogBook, dan jadwal BA): ringkasan (toko aktif, produk jual menipis, habis, surat yang menunggu validasinya), *Stok Perlu Perhatian* per toko (tautan langsung ke Stok Toko), antrean surat produk jual, dan *Pergerakan Stok Terbaru* — sumbernya ditulis dari sudut pandang stok (*Barang masuk*, *Stok opname*, *Terjual*), penjualan tanpa nama BA.
- Implementasi: batas wilayah = **daftar kota** (`MY_Model::set_wilayah(array)`); TL & Manager Retail berkota = satu kota, Admin Wilayah = kota-kota di provinsinya, NULL = semua.
- Role **Manager Retail**: kota tugas kosong = nasional; bila diisi, dibatasi ke kota itu.
- Kepemilikan data: jadwal, kunjungan, LogBook, stok, dan target toko mengikuti **kota toko**; daftar BA dan target BA mengikuti **kota tugas BA**.
- Penegakan di server, bukan hanya tampilan: data di luar wilayah dianggap tidak ada, sehingga TL tidak bisa mengubah/membatalkan jadwal atau mengisi/menyalin target di kota lain (ditolak / 404).
- Filter kota disembunyikan untuk TL; header menampilkan "Wilayah <kota>".
- TL tanpa kota tugas tidak melihat data apa pun sampai Admin mengisinya.
- Implementasi: `application/core/MY_Model.php` (batas wilayah dipasang oleh `MY_Controller` saat TL login, dipakai helper `where_kota/where_store/where_ba` di model).
- Satu TL memegang satu kota. BA di kota tanpa TL dipantau Manager Retail (lihat *Role Manager Retail*).

**Hari libur per wilayah** (migrasi 009): libur tanpa kota = **nasional** (semua kota, hanya Admin yang menambah/menghapus); libur berkota hanya berlaku untuk kota itu. TL menambah libur untuk kotanya sendiri dan tidak bisa menghapus libur nasional/kota lain. Pengecekan jadwal, rotasi, kartu kunjungan BA, dan tampilan Jadwal Tim memakai libur nasional + libur kota BA/toko.

## Stok per toko

Prinsipnya (migrasi 013): **BA fokus jualan & LogBook, tidak melakukan stock opname.**

- **Hanya Produk Jual yang punya stok** per toko (tabel `store_stocks`). Batas minimum diatur per produk dan dicek di tiap toko.
- **Sample tidak dicatat stoknya** — jumlah sample yang dibagikan tetap tercatat di LogBook (untuk laporan).
- **Tester tidak punya stok** — yang dicatat kondisinya oleh BA. Semua tester aktif bisa dicobakan di LogBook, kecuali yang kondisi isinya tercatat **Habis** di toko itu.
- Saat LogBook disimpan (satu transaksi), **produk dibeli** mengurangi stok toko. **Penjualan tidak boleh melebihi stok** (v15, mencegah stok minus): di form LogBook produk jual yang stoknya 0 tidak bisa dipilih ("stok habis", diletakkan di bawah), jumlah maksimal = sisa stok, dan server mengunci baris stok lalu menolak bila stok tidak cukup (mis. terjual BA lain saat form terbuka — form langsung menampilkan stok terbaru). Bila semua produk jual habis, tombol tambah produk dibeli nonaktif dengan penjelasan. Stok yang terlanjur minus dari data lama tetap ditandai **"perlu stok opname"** untuk Admin Wilayah.
- **Admin Wilayah** cukup dua aksi: **Barang masuk** (tambah jumlah) dan **Stok opname** (isi jumlah fisik di toko; selisih dengan stok sistem dicatat otomatis sebagai Penyesuaian, termasuk menutup stok minus).
- Peringatan menipis/habis hanya untuk produk yang pernah diisi di toko tersebut; produk yang belum didistribusikan tampil "Belum diisi".
- **Siapa yang boleh mengubah** (bisa diatur di halaman Permission):

  | Permission | Default | Cakupan |
  |---|---|---|
  | `stok.view` — lihat stok & kondisi tester | BA, TL, Admin Wilayah, Admin | BA: toko kotanya; TL & Admin Wilayah: wilayahnya |
  | `stok.manage` — barang masuk & stok opname Produk Jual | **Admin Wilayah saja** (sejak migrasi 014; Admin bisa diberi lagi di halaman Permission) | toko di wilayahnya |
  | `stok.kondisi_tester` — catat kondisi tester | BA, Admin | BA: **hanya toko jadwalnya hari ini** (ditentukan server); Admin: semua toko |

  TL hanya melihat; BA tidak mengubah stok — stok produk jual berkurang otomatis dari LogBook.
- **Data Master → Produk untuk Team Leader** hanya memakai toko di wilayahnya (= kota tugas di akun TL): kolom stok, jumlah toko menipis, filter, dan ekspor Excel dihitung dari toko aktif di kota itu. Katalog produk tetap nasional, jadi produk yang belum pernah diisi di toko wilayahnya tampil "Belum ada di wilayah". TL tanpa kota tugas tidak melihat data stok toko mana pun. Admin tetap melihat semua toko.
- Upgrade dari versi lama (migrasi 003): stok global lama tidak bisa dibagi otomatis, jadi semua toko mulai dari 0 — isi lewat halaman Stok Toko.

### Kondisi tester & "perlu perhatian" (migrasi 011)

- Tiap tester di tiap toko punya satu catatan kondisi terkini (tabel `tester_conditions`): **isi** (Masih banyak / Setengah / Hampir habis / Habis), **wadah/kemasan** (Baik / Kotor/kusam / Retak/rusak / Tutup/pump hilang), **kualitas isi** (Baik / Berubah warna/bau / Kedaluwarsa), catatan, pencatat, dan waktu. Catatan baru menimpa yang lama.
- Dicatat dari *Stok Toko* → baris tester → **Catat/Ubah kondisi** (`POST stok/kondisi_tester`, permission `stok.kondisi_tester`). Status tester di daftar: **Baik**, **Kurang baik**, atau **Belum dicek**.
- **Perlu perhatian** = produk jual berstatus Menipis/Habis (termasuk stok minus); tester dengan isi hampir habis/habis, wadah tidak baik, atau kualitas tidak baik. Aturan & bobot urgensinya ada di `Stock_model::$tester_options` dan `Stock_model::_assess()`.
- **Dashboard BA → Stok di Toko Hari Ini** (v16) dibagi dua bagian yang jelas:
  1. **Kondisi tester** (tugas BA): progres "Sudah dicek X dari Y" + bilah, jumlah *Baik / Kurang baik / Belum dicek*, tombol utama **Cek N tester yang belum dicek** (membuka `stok?jenis=Tester&status=Belum dicek`), lalu maks. 3 tester *Perlu diganti / dilaporkan* dengan masalahnya sebagai label terpisah.
  2. **Stok produk jual** (informasi): jumlah *Aman / Menipis / Habis*, maks. 3 produk menipis/habis, penjelasan bahwa stok diisi Admin Wilayah & produk habis tidak bisa dicatat sebagai pembelian, plus tautan **Ajukan permohonan**.

### Daftar, filter & simpan di halaman Stok Toko

- **Dua tab terpisah**: *Produk jual* (stok) dan *Tester* (kondisi) — tidak dicampur. Tab awal: *Tester* untuk BA di toko jadwalnya hari ini (tugasnya mencatat kondisi tester), selain itu *Produk jual*.
- **Bilah tab + kotak cari menempel** di bawah topbar saat digulir; cari berdasarkan **kode atau nama** produk (bisa sebagian kata).
- **Status per jenis** dengan jumlahnya — produk jual: Perlu perhatian/Habis/Menipis/Belum diisi/Aman; tester: Perlu perhatian/Kurang baik/Belum dicek/Baik — plus "Menampilkan X dari Y" dan **Hapus filter**.
- **Baris ringkas** (±86 px di HP, sebelumnya ±195 px): kode + nama tanpa awalan "PRIMADERMA" (nama lengkap di tooltip), stok & bilah minimum satu baris; kondisi tester hanya menonjolkan yang bermasalah. Yang **perlu perhatian (paling mendesak) selalu di atas**.
- Filter disimpan di URL (`?jenis=Tester&status=perhatian&q=serum`): tetap saat ganti toko, refresh, dan tombol Back; kembali ke tab awal tanpa filter saat Stok dibuka dari menu/dashboard. Tautan lama `?perhatian=1` masih dikenali.
- Tambah/penyesuaian stok dan catat kondisi tester **tidak memuat ulang halaman**: server mengembalikan HTML baris produk, kartu ringkasan, dan riwayat (`Stok::_fragments`, partial `stok/_row.php`, `_summary.php`, `_movements.php`), jadi filter, posisi gulir, dan fokus tetap. Baris yang berubah dan tidak lagi cocok dengan filter tetap tampil dengan keterangan sampai filter diubah. Bila yang disimpan toko lain (TL/Admin memilih toko berbeda di form), halaman dimuat ulang dengan filter yang sama.

## LogBook & data customer

- **Tanpa validasi Team Leader** (migrasi 012): LogBook langsung **Valid** saat disimpan BA. Menu Validasi LogBook, Riwayat Validasi, antrean di dashboard, notifikasi "menunggu/ditolak", dan metrik "% LogBook valid" dihapus; LogBook lama (Pending/Ditolak) diubah menjadi Valid dan tabel `logbook_validations` dihapus. Dashboard Admin/TL kini menampilkan **LogBook Terbaru**.
- Customer dikenali dari **nomor HP**; data customer lama (nama, gender, tanggal lahir, alamat, **tipe kulit**, skincare sebelumnya) terisi otomatis dan boleh diperbarui.
- **Kebutuhan kulit tidak diisi otomatis** (v16) karena bisa berubah tiap kunjungan: BA menanyakannya lagi; kebutuhan terakhir tampil sebagai referensi di bawah label. Disimpan **per kunjungan** (`logbooks.kebutuhan_kulit`, LogBook lama diisi dari profil customer oleh migrasi 016); profil customer menyimpan kebutuhan terakhir yang diisi (tidak terhapus bila kunjungan ini dikosongkan).
- **Riwayat customer (repeat)**: bila nomor HP sudah tercatat, muncul panel *Riwayat customer* — di desktop di bawah panel Ringkasan (tombol Simpan tidak bergeser), di HP tepat di bawah Data Customer (tombol "Lihat riwayat" di pemberitahuan customer lama). Isinya (v16, ringkas): satu baris angka *kunjungan · total belanja · terakhir datang*; profil kulit (tipe kulit + kebutuhan terakhir & tanggalnya); **Sering dibeli** (maks. 3, tombol **Beli lagi** langsung menambah ke *Produk Dibeli* bila stoknya ada); dan kunjungan terakhir — 3 terlihat, 2 lagi lewat tombol *Tampilkan* — tiap kunjungan: tanggal · toko · nilai belanja, satu baris per jenis (Beli / Sample / Tester, warna sama dengan label jenis di aplikasi), lalu BA, kebutuhan saat itu, dan topik edukasi.

  | Field | Wajib | Catatan |
  |---|---|---|
  | Nama, nomor HP | ya | |
  | Gender | ya | Perempuan / Laki-laki |
  | Provinsi → Kota/Kabupaten → Kecamatan | ya | dropdown berantai yang bisa dicari dengan mengetik; disimpan sebagai kode kecamatan Kepmendagri |
  | Detail alamat | tidak | jalan, perumahan, RT/RW |
  | Tanggal lahir | tidak | umur ditampilkan otomatis |
  | Tipe kulit | tidak | Normal, Kering, Berminyak, Kombinasi, Sensitif |
  | Kebutuhan kulit | tidak | boleh lebih dari satu; daftar di `Customer_model::$kebutuhan` |
  | Kebutuhan lain | tidak | teks bebas BA (maks. 255) untuk kebutuhan di luar pilihan; per kunjungan (`logbooks.kebutuhan_lain`, migrasi 017), ikut tampil di riwayat customer, detail LogBook, dan ekspor Excel |
  | Skincare sebelumnya | tidak | teks bebas |

- Setelah menyimpan, "Customer berikutnya" mempertahankan provinsi & kota/kabupaten (biasanya customer dari daerah yang sama).
- **Data wilayah**: `application/data/wilayah.tsv` (Kepmendagri No 300.2.2-2138 Tahun 2025, sumber [cahyadsn/wilayah](https://github.com/cahyadsn/wilayah), lisensi MIT — lihat `application/data/WILAYAH_LICENSE.txt`), dimuat migrasi 012 ke tabel `wil_provinsi`, `wil_kabupaten`, `wil_kecamatan`. Endpoint dropdown: `wilayah/kabupaten/<kode provinsi>`, `wilayah/kecamatan/<kode kab/kota>`.
- Riwayat migrasi alamat: migrasi 011 mengganti pilihan kota (`kota_id`) dengan teks `alamat` (kini = detail alamat); migrasi 012 menambah kecamatan.

## Kode barang & ekspor Excel

- Setiap produk wajib punya **kode barang** unik (huruf, angka, `- . / _`, maks. 30, disimpan huruf besar). Produk lama diberi kode sementara `JL-nnn` / `TS-nnn` / `SM-nnn` oleh migrasi 012 — ganti dengan kode asli di *Data Master → Produk*. Kode tampil di Stok Toko, form LogBook, detail LogBook, surat permohonan (web & PDF), Laporan Penjualan, dan ekspor.
- Semua ekspor (LogBook, Laporan Penjualan, Performa BA, Riwayat Kunjungan, Data Master) berupa **Excel `.xlsx`** — `application/libraries/Xlsx_writer.php` (tanpa dependensi, ±0,4 detik untuk 10.000 baris). Header tebal & dibekukan, filter otomatis, angka bertipe angka; teks selalu disimpan sebagai teks sehingga isian berawalan `=`, `+`, `-`, `@` tidak pernah dijalankan sebagai rumus, dan nomor HP `08…` tidak kehilangan angka 0.

## Target & KPI

Menu **Target & KPI** (permission `target.manage`, default TL & Admin) untuk mengisi target **bulanan** per toko atau per BA — setiap toko/BA boleh punya target berbeda. Tabel: `kpi_targets`.

| KPI | Realisasi dihitung dari |
|---|---|
| Kunjungan | jumlah kunjungan (check-in) |
| Customer dilayani | jumlah entri LogBook |
| Unit terjual | qty produk dibeli di LogBook |
| Nilai penjualan (Rp) | Σ qty × harga produk dibeli di LogBook |
| Konversi beli (%) | % LogBook yang ada pembeliannya |

- Kolom kosong = tidak ada target untuk KPI itu; mengosongkan semua kolom menghapus target toko/BA tersebut.
- Fitur bantu: **Isi semua** (terapkan satu nilai ke semua baris yang tampil, bisa dikombinasikan dengan filter kota/pencarian) dan **Salin dari bulan lalu** (hanya untuk toko/BA yang belum punya target).
- Setiap baris mencatat siapa yang terakhir mengubah dan kapan.
- Target nilai penjualan diisi dalam Rupiah; titik ribuan boleh dipakai (`12.500.000`).

### Harga jual & nilai penjualan

- **HNA = harga jual.** Di aplikasi diberi label "HNA (harga jual)"; kolom database tetap `harga` (tidak perlu migrasi data).
- Harga jual diisi di **Master Data → Produk** dan **wajib untuk produk Jual** (Tester/Sample tidak berharga). Form LogBook menampilkan harga dan total *Nilai belanja*.
- Saat LogBook disimpan, harga produk dibeli **disalin** ke `logbook_items.harga_satuan`, sehingga perubahan harga berikutnya tidak mengubah penjualan yang sudah tercatat.
- Data lama (sebelum migrasi 008) belum punya salinan harga; nilainya dihitung memakai harga produk saat ini. Produk Jual yang harganya belum diisi dihitung Rp 0 dan ditandai *Belum diisi* di master produk.
- Nilai penjualan tampil di Target & KPI, dashboard BA, Performa BA, dan Laporan Penjualan (termasuk ekspor Excel).
- BA (permission `target.view_own`) melihat target & pencapaiannya sendiri di dashboard.

## Performa BA

Menu **Performa BA** (permission `performa.view`, default TL & Admin) untuk memonitor setiap Beauty Advisor per bulan.

- **Ringkasan tim**: kehadiran, customer dilayani, nilai penjualan, unit terjual & konversi, customer baru, jumlah BA yang mencapai target.
- **Perlu perhatian** (otomatis): kehadiran < 90%, lupa check-out ≥ 2×, < 3 customer per kunjungan, atau target customer/unit terjual/nilai penjualan tertinggal > 20 poin dari waktu berjalan. Ambang batas ada di konstanta `Performance_model` (`application/models/Performance_model.php`).
- **Tabel peringkat** (bisa diurutkan per kolom): kehadiran (hadir ÷ jadwal), lupa check-out, rata-rata jam check-in, customer, customer per kunjungan, customer baru, nilai penjualan, unit terjual, konversi, pencapaian target.
- **Detail per BA**: KPI vs target, grafik customer harian, performa per toko, produk terlaris & sample terpakai, daftar kunjungan.
- **Ekspor Excel** (butuh `laporan.export`).

## Jadwal tim & notifikasi

- **Edit jadwal** (permission `jadwal.manage`, default TL & Admin): klik sel jadwal di *Jadwal Tim* untuk mengganti BA, toko, atau tanggal (memindahkan jadwal). Aturan: hanya jadwal hari ini/ke depan yang belum di-check-in; toko harus sekota dengan BA; tanggal tujuan bukan hari libur dan BA tujuan belum punya jadwal aktif di tanggal itu. Setiap perubahan/pembatalan mencatat `diubah_oleh` & `diubah_pada`.
- **Notifikasi** di topbar ditandai sudah dibaca saat dropdown dibuka (tersimpan per akun di `notification_reads`). Notifikasi muncul lagi sebagai belum dibaca hanya bila kondisinya berubah — mis. status stok berubah dari Menipis ke Habis atau ada surat permohonan baru.

## Tugas terjadwal (cron)

Menutup otomatis kunjungan yang belum di-check-out (PRD: "ditutup oleh sistem keesokan harinya") dan mencatat stok sample yang menipis ke log:

```cron
5 0 * * * cd /path/ke/aplikasi && php index.php cron harian >> application/logs/cron.log 2>&1
```

Perintah terpisah: `php index.php cron tutup_kunjungan`, `php index.php cron cek_stok`. Sebagai pengaman, aplikasi juga menjalankan penutupan otomatis sekali sehari saat pengguna membuka aplikasi.

## Deploy ke production

1. Set `CI_ENV=production` di virtual host (Apache: `SetEnv CI_ENV production`). Ini mematikan login cepat, pesan error database, dan perintah `migrate fresh`.
2. Isi environment variable database (atau `application/config/database.local.php` dengan kunci `hostname`, `database`, `username`, `password` — cara yang dipakai di cPanel, tempat environment variable tidak bisa diatur), jalankan `php index.php migrate` dan `php index.php migrate seed`. Tanpa akses Terminal: impor SQL hasil kedua perintah itu lewat phpMyAdmin.
3. Pastikan `application/cache/sessions/`, `application/logs/`, dan `uploads/` (tanda tangan di `uploads/signatures/`) bisa ditulis web server. Isi `SIGNATURE_BASE_URL` dengan domain aplikasi (mis. `https://prima.domain.com`) bila base URL otomatis tidak sesuai.
4. Jalankan `composer install --no-dev` (library PDF dompdf di `vendor/`).
5. **Blokir akses web ke `application/`, `system/`, dan `vendor/`** di konfigurasi virtual host — jangan hanya mengandalkan `.htaccess`, karena Apache dengan `AllowOverride None` (default Laragon) mengabaikannya sehingga file sesi & tanda tangan bisa diunduh bila namanya diketahui. Contoh Apache:
   ```apache
   <DirectoryMatch "/(application|system|vendor)/">
       Require all denied
   </DirectoryMatch>
   ```
6. Commit/unggah `assets/css/app.css` hasil `npm run build` beserta `assets/js/` (server tidak perlu Node.js).
7. Pasang cron di atas.

## Sistem desain

Panduan tampilan (palet brand, token, status, tipografi, komponen, pola interaksi) ada di **`design-system/primaderma/MASTER.md`**. Ringkas: token warna di `tailwind.config.js`, komponen di konstanta `UI_*` & helper `application/helpers/ui_helper.php`, satu-satunya CSS kustom di `assets/src/app.css`, font di-host sendiri di `assets/fonts/` (Plus Jakarta Sans, lisensi OFL). Setelah mengubah view/token jalankan `npm run build`.

## Struktur

| Lapisan | Lokasi |
|---|---|
| Skema database | `application/migrations/` (001 skema awal, 002–019 perubahan bertahap) |
| Aturan bisnis & query | `application/models/` — kunjungan & LogBook: `Visit_model` (check-in/out, tutup otomatis), `Logbook_model` (simpan LogBook + potong stok dalam satu transaksi), `Customer_model` (profil & riwayat customer), `Area_model` (provinsi/kab/kecamatan); jadwal: `Schedule_model` (grid mingguan, rotasi), `Holiday_model`; stok: `Stock_model`, `Tester_condition_model`; surat permohonan: `Stock_request_model` (buat & daftar), `Request_approval_model` (tahap persetujuan); laporan: `Target_model`, `Performance_model`, `Report_model`, `Dashboard_model`, `Notification_model`; akun: `User_model`, `Permission_model`, `Login_model` (login + brute force), `Password_model`, `Remember_token_model`; Data Master: `Master_model` + entitas di `models/master/` |
| Batas wilayah & helper query | `application/core/MY_Model.php` (base semua model: `where_kota/where_store/where_ba`, `_transaction`, `_where_ids`, potongan SQL agregat item LogBook) |
| Controller & endpoint | `application/controllers/` — tipis: baca & validasi input, cek permission, panggil model, render/JSON |
| Login, permission, respons, paging | `application/core/MY_Controller.php` (menu dari `config/menu.php`) |
| Library | `Signature` (simpan/hapus tanda tangan), `Request_letter` (HTML/PDF/email surat), `Remember` (cookie "Ingat saya"), `Xlsx_writer` (ekspor Excel), `Dummy_data` (data contoh `migrate demo`) |
| Tampilan | `application/views/` (HTML + PHP saja; komponen `UI_*` & helper di `helpers/ui_helper.php`, format tanggal/angka di `helpers/format_helper.php`) |
| JavaScript | `assets/js/app.js` (umum: toast, `api()`, modal, form AJAX, combobox, kanvas tanda tangan) + satu berkas per halaman (`stok.js`, `logbook-tambah.js`, …) |
| CLI | `Migrate.php` (migrasi & seed), `Cron.php` (tugas harian) |
| Alat | `tools/tests/` (uji otomatis), `tools/backup/` (backup harian), `tools/router.php` + `bagikan.bat` (berbagi dari laptop) |

### Konvensi kode

- **Thin controller, fat model:** controller hanya mengurus request (input, permission, respons). Perhitungan & aturan bisnis ada di model, agar bisa dipakai ulang (mis. halaman dan ekspor Excel memakai `Performance_model::board()` yang sama).
- **Penamaan:** kelas, method, properti & variabel PHP berbahasa Inggris (`Stock_request_model::create()`); bahasa Indonesia hanya untuk URL (nama aksi controller: `permohonan/buat`) dan kolom database (`tanggal`, `status_aktif`). Satu kelas per berkas, tanpa penutup `?>`.
- **Method pendek:** maks. ±10 baris kode per method (kecuali `Migrate` & `Dummy_data` yang berisi data seed). Bagian panjang dipecah jadi method `_bernama` yang menjelaskan langkahnya; parameter yang selalu berjalan bersama dikirim sebagai satu array (mis. `$period` = periode, dari, sampai, progress; `$slot` = ba_id, store_id, tanggal).
- **Kesalahan aturan bisnis = `Domain_exception`** (`application/core/Domain_exception.php`): model melempar `throw new Domain_exception('Pesan', array('field' => 'pesan per field'), array(), 409)`; `MY_Controller::_remap()` mengubahnya jadi JSON `{ok:false, message, errors}` dengan status HTTP-nya (default 422). Tidak ada properti `$error` yang harus dicek setelah memanggil model.
- **Data Master polimorfik:** tiap jenis data (kota, retailer, toko, produk, akun BA) adalah kelas turunan `Master_entity` di `models/master/` — kolom tabel, form, aturan validasi & simpan didefinisikan per kelas, controller `Master` tidak memakai `switch`.
- **Query Builder** untuk semua query; SQL mentah hanya untuk potongan agregat (`MY_Model::SQL_*`) dan `FOR UPDATE`. Perhatian: hitung data yang memerlukan query **sebelum** `$this->db->where(...)->update(...)` — query di tengah rantai itu menghapus WHERE yang sedang disusun sehingga UPDATE mengenai semua baris.
- **URL bersih:** tanpa `index.php` (`config['index_page'] = ''`; nginx/`.htaccess` meneruskan ke `index.php`). Aksi yang tidak ada → halaman 404 aplikasi.
- **Autoload seperlunya:** hanya `database`, `session`, helper `url`, `ui` & `format` yang dimuat global. `MY_Controller` hanya memuat `user_model` & `permission_model`; model lain dimuat di constructor controller/model yang memakainya. Helper `form` hanya di `Auth`.
- **View tanpa JavaScript inline:** skrip halaman ada di `assets/js/<halaman>.js` (dimuat dengan `page_script('nama')`), data PHP dikirim lewat `page_data('id', $data)` (`<script type="application/json">`, dibaca `JSON.parse(...)`) atau atribut `data-*`. Perilaku sederhana memakai atribut: `data-autosubmit` (kirim form saat diubah), `data-navigate`, `data-toast-title`. Karena itu CSP bisa memakai `script-src 'self'` tanpa `'unsafe-inline'`.
- **Sanitasi output:** teks dari data selalu lewat `html_escape()` di view; data untuk JS memakai `page_data()` / `js_json()` (bukan `json_encode`); HTML yang dirakit di JS memakai `escapeHtml()`. Kolom `html` notifikasi dirakit aman di `Notification_model`. Ekspor Excel (`Xlsx_writer`) menyimpan teks sebagai *inline string*, jadi sel berawalan `= + - @` tidak pernah dieksekusi sebagai rumus.

### Performa data besar

Diuji dengan simulasi ±1,5 tahun tim besar (100 BA, 80 toko, 50 rb kunjungan, 250 rb LogBook, 625 rb item, 60 rb customer, 209 rb pergerakan stok) — skrip data uji tidak ikut aplikasi, hanya dijalankan di database uji.

| Halaman (Admin, semua wilayah) | Sebelum | Sesudah |
|---|---|---|
| Dashboard | 1,84 dtk | 0,18 dtk |
| Riwayat LogBook, rentang 1,5 tahun | 1,99 dtk | 0,36 dtk |
| Laporan Penjualan 90 hari | 2,73 dtk | 1,39 dtk |
| Ekspor LogBook 10.000 baris | 2,70 dtk | 1,31 dtk |
| Halaman lain (BA / TL / Admin) | ≤ 0,24 dtk | ≤ 0,2 dtk |

- **Urutkan id dulu, baru ambil baris lengkap** (`Logbook_model::search()` / `latest()` → `_entries_by_ids()`): pengurutan & paging hanya memakai indeks, kolom lengkap + join wilayah/customer hanya untuk ±15 baris yang tampil.
- **Indeks migrasi 019**: `logbooks (visit_id, jam_kunjungan)` (menggantikan `idx_lb_visit`), `logbooks (dibuat_pada)`, `visits` & `schedules (status, tanggal)`.
- **Laporan Penjualan** memindai data periode 3× (bukan 6×): KPI dijumlahkan dari baris per BA, grafik harian & tabel produk/sample dilipat dari satu query per tanggal × produk (`Report_model::sales()`).
- Pencarian LogBook hanya men-join `users` bila ada kata kunci.
- Yang masih wajar berat: laporan/ekspor rentang panjang untuk **semua** wilayah (agregasi ratusan ribu baris, CPU MySQL). Untuk TL/Admin Wilayah (satu kota/provinsi) tetap < 0,2 dtk.

### Keamanan

- Kata sandi disimpan dengan `password_hash()`. **Pembatasan brute force di database** (`login_attempts`, migrasi 018): 5× gagal per email atau 30× per IP dalam 15 menit → dikunci 15 menit (tidak bisa diakali dengan menghapus cookie). Email tak terdaftar tetap menjalankan verifikasi hash agar waktu respons tidak membocorkan akun.
- **Wajib ganti kata sandi** (`users.wajib_ganti_sandi`): akun yang masih memakai kata sandi bawaan `Primaderma123`, akun baru buatan Admin, dan hasil reset Admin harus mengganti kata sandi sebelum bisa membuka halaman lain. Kata sandi baru: min. 8 karakter, huruf besar+kecil+angka, tidak boleh memuat "primaderma" atau nama/email sendiri.
- **Mode development hanya untuk laptop sendiri**: tanpa `CI_ENV`, development (tombol masuk cepat, pemilih akun, pesan error lengkap) aktif hanya bila diakses dari 127.0.0.1 dengan host localhost/`*.test` dan bukan lewat proxy/tunnel; selain itu otomatis production (`index.php`, konstanta `PF_LOCAL_REQUEST`).
- **Header keamanan** (hook `application/hooks/Security_headers.php`): CSP (hanya sumber sendiri; skrip hanya dari berkas `assets/js/`, tanpa skrip inline; tanpa framing/plugin), X-Frame-Options DENY, nosniff, Referrer-Policy, Permissions-Policy, `Cache-Control: no-store`. Cookie sesi & CSRF `HttpOnly`.
- **Server web hanya menyajikan `index.php` & `assets/`**: nginx Laragon memakai `C:\laragon\etc\nginx\sites-enabled\offline_primaderma.test.conf` (hanya 127.0.0.1, tanpa autoindex); Apache memakai `.htaccess` di root + tiap folder. Dump `.sql`, `application/` (sesi, log, outbox email, tanda tangan), `vendor/`, `tools/` tidak pernah bisa diunduh. **Jangan simpan dump database di folder web.**
- **Database**: aplikasi memakai akun MySQL khusus `prima_app` (hanya akses ke database `offline_primaderma`, berkata sandi) lewat `application/config/database.local.php` — file ini **tidak ikut dibagikan/di-commit**; environment variable `DB_USER`/`DB_PASS` tetap didahulukan. MySQL Laragon dibatasi `bind-address=127.0.0.1,::1` (`my.ini`; ::1 wajib ada — tanpanya tiap koneksi "localhost" di Windows tertunda ±2 detik), jadi tidak bisa diakses dari WiFi/LAN. Akun `root` sengaja belum diberi kata sandi karena dipakai proyek Laragon lain — sebaiknya diberi kata sandi bila proyek lain sudah dipindah ke akun masing-masing.
- Dump & backup database disimpan di luar folder web (`C:\laragon\backup\`, lihat *Backup database*).
- Uji keamanan otomatis (`tools/tests/e2e/security.js`): masuk cepat dari jaringan/tunnel, header, cookie, CSRF, eskalasi hak, IDOR antar-BA, brute force, wajib ganti kata sandi.
- Semua aksi tulis memakai POST + token CSRF (CodeIgniter).
- Hak akses diperiksa di server per permission (role + pengecualian per akun), bukan hanya disembunyikan di menu.
- Akun yang dinonaktifkan langsung kehilangan akses pada request berikutnya.
- "Ingat saya" (30 hari): cookie `httpOnly` berisi selector + token acak; database hanya menyimpan hash token. Token sekali pakai (dirotasi tiap dipakai) dan dicabut saat logout, ganti/reset kata sandi, atau akun dinonaktifkan.
