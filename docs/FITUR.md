# Aturan bisnis per modul — Prima Field

Dokumen ini menjelaskan **perilaku setiap modul** beserta aturan yang ditegakkan di server: siapa boleh melakukan apa, perhitungan, dan efek sampingnya. Untuk instalasi, arsitektur, dan konvensi kode, baca [README](../README.md). Spesifikasi produk awal ada di [prd.md](../prd.md).

Nomor migrasi `(migrasi 0NN)` menunjukkan kapan sebuah aturan diperkenalkan. Berkasnya ada di `application/migrations/`.

## Daftar isi

1. [Peran, wilayah & hak akses](#1-peran-wilayah--hak-akses)
2. [Kunjungan Team Leader](#2-kunjungan-team-leader)
3. [Surat permohonan produk](#3-surat-permohonan-produk)
4. [Stok per toko & kondisi tester](#4-stok-per-toko--kondisi-tester)
5. [LogBook & data customer](#5-logbook--data-customer)
6. [Target & KPI](#6-target--kpi)
7. [Performa BA](#7-performa-ba)
8. [Notifikasi (jadwal & absensi di aplikasi lain)](#8-notifikasi-jadwal--absensi-di-aplikasi-lain)
9. [Kode barang & ekspor Excel](#9-kode-barang--ekspor-excel)
10. [Kinerja dengan data besar](#10-kinerja-dengan-data-besar)
11. [Analisis kulit (LineVu)](#11-analisis-kulit-linevu)
12. [Data customer](#12-data-customer)
13. [Navigasi halaman](#13-navigasi-halaman)
14. [Sinkron data pabrik](#14-sinkron-data-pabrik)
15. [Penugasan BA & toko aktif](#15-penugasan-ba--toko-aktif)
16. [Primaderma Center (PDC)](#16-primaderma-center-pdc)

---

## 1. Peran, wilayah & hak akses

| Role (`roles.kode`) | Tugas utama | Cakupan data |
|---|---|---|
| Beauty Advisor (`ba`) | LogBook customer di toko tempatnya bertugas (dipilih di form), kondisi tester, mengajukan surat permohonan | Datanya sendiri, toko di kota-kota tugasnya (boleh lebih dari satu, migrasi 065) |
| Team Leader (`tl`) | Memantau BA, validasi surat tahap TL, kunjungan toko (Analisis Kulit, Selisih Stok, Target & KPI, Penugasan BA & Produk disembunyikan sejak 25 Des 2026 — migrasi 108, [lembar keputusan](keputusan/2026-12-25-tl-sembunyikan-fitur.md)) | Kota tugasnya (`users.kota_id`) |
| Manager Retail (`manager_retail`) | Validasi surat tahap MR, memantau TL & seluruh BA (Analisis Kulit, Selisih Stok, Kota, Retailer, Toko & Penugasan BA disembunyikan sejak 26 Des 2026 — migrasi 111, [lembar keputusan](keputusan/2026-12-26-mr-sembunyikan-fitur.md)) | Nasional (permission `wilayah.nasional`); bila dicabut per akun → kota tugasnya saja |
| Admin (`admin`) | Data master, akun, permission, **Pengaturan** (email tujuan surat), barang masuk & stok opname, kirim ulang email surat; bisa mewakili tahap persetujuan mana pun | Semua |

Role **Admin Wilayah ditiadakan** (migrasi 045, 16 Nov 2026): akun, role, dan izin `permohonan.approve_aw` dihapus; riwayat yang dicatat akun AW (stok, target, analisis kulit) dialihkan ke Admin pertama; surat yang sedang menunggu AW / TTD toko diselesaikan (Disetujui).

**Pengguna & Role** (`/pengguna`, izin `akses.users`; revisi UI 26 Des 2026 — [lembar keputusan](keputusan/2026-12-26-revisi-ui-pengguna.md)): tab *Pengguna* (daftar per role, saringan bagian & status, panel ubah di kanan / layar penuh di HP) dan tab *Role* (per bagian, jumlah pengguna & permission). Peringatan **akun ganda** (nama sama, aktif di ≥ 2 email → *Pilih akun yang dipakai*, akun lain dinonaktifkan) dan **Team Leader / BA tanpa wilayah**. Akun baru tanpa kolom kata sandi: server membuat kata sandi sementara yang tampil sekali dan wajib diganti saat login pertama (sama dengan *Reset kata sandi*). Menonaktifkan BA yang masih punya follow up WA terbuka menampilkan peringatan untuk memindahkannya di menu Follow up.

Hak akses = **permission per fitur** (27 permission, daftar & default per role di `application/config/access.php`). Admin bisa mengubah hak role dan menambah/mencabut hak per akun di menu **Permission**. Semua pemeriksaan dilakukan di server (`MY_Controller::require_perm()` / `can()`), bukan hanya menyembunyikan menu.

### Batas wilayah (Team Leader, Manager Retail)

Setiap Team Leader hanya melihat dan mengelola data **wilayahnya** = *kota-kota yang dipegangnya* (Pengguna & Role → *Kota yang dipegang*, boleh lebih dari satu — migrasi 042). Admin tetap melihat semua wilayah; BA tetap dibatasi pada datanya sendiri.

- Berlaku di semua menu TL: dashboard, notifikasi & badge, Stok Toko, Performa BA, Riwayat LogBook, Target & KPI, Laporan Penjualan, Data Master Produk, pencarian, dan semua ekspor Excel.
- Provinsi tiap kota tetap diisi di **Data Master → Kota** (wajib) sebagai data alamat.
- Implementasi: batas wilayah = **daftar kota** (`MY_Model::set_wilayah(array)`); TL = semua kota di tabel `user_cities`, Manager Retail berkota = satu kota, NULL = semua.
- Role **Manager Retail** memegang semua kota lewat permission **`wilayah.nasional`** (migrasi 059, juga dimiliki Admin). Admin bisa mencabutnya per akun di halaman Permission → MR itu dibatasi ke kota tugasnya. **Kota kosong tidak lagi berarti nasional:** akun tanpa `wilayah.nasional` dan tanpa kota tidak melihat data berwilayah apa pun (fail-closed).
- Kepemilikan data: LogBook dan stok mengikuti **kota toko**; daftar BA dan target BA mengikuti **kota tugas BA** (semua kotanya bila lebih dari satu).
- Penegakan di server, bukan hanya tampilan: data di luar wilayah dianggap tidak ada, sehingga TL tidak bisa mengisi/menyalin target di kota lain (ditolak / 404).
- Filter kota (Performa BA, Target & KPI, Laporan Penjualan) disembunyikan bila wilayah hanya satu kota; TL beberapa kota bisa menyaring per kota. Header menampilkan "Wilayah <kota, kota>".
- TL tanpa kota tugas tidak melihat data apa pun sampai Admin mengisinya.
- Implementasi: `application/core/MY_Model.php` (batas wilayah dipasang oleh `MY_Controller` saat TL login, dipakai helper `where_kota/where_store/where_ba` di model).
- **TL boleh memegang beberapa kota** (migrasi 042, tabel `user_cities`; kota pertama juga disimpan di `users.kota_id`). Di form Pengguna, role Team Leader memilih kota lewat kotak centang (bisa dicari), minimal satu; role lain tidak punya baris `user_cities` (ganti role → daftar kota TL dikosongkan). Satu kota boleh dipegang lebih dari satu TL — surat dari kota itu bisa divalidasi salah satunya.
- Ikut `user_cities`: wilayah TL di semua menu, penanggung jawab **tahap TL** surat permohonan (`Request_approval_model::has_team_leader` / `approvers`), daftar **kota tanpa TL** (ringkasan BA di Dashboard Manager Retail), kartu *Kunjungan Team Leader hari ini* & filter TL di pantau kunjungan (TL tampil bila minimal satu kotanya di wilayah pemantau, kolom kota = semua kotanya). Pilihan toko check-in Kunjungan TL menyebut kota bila tokonya dari beberapa kota.
- **BA juga boleh memegang beberapa kota** (migrasi 065, 7 Des 2026 — mis. Trenggalek & Tulungagung, Jombang & Nganjuk): kota BA disimpan di `user_cities` seperti TL (`users.kota_id` = kota utama), diatur **manual per BA** lewat kotak centang di **Pengguna** dan **Data Master BA**, minimal satu. Dampaknya:
  - Pilihan **toko hari ini**, Stok Toko & form surat permohonan BA = toko aktif di **semua** kota tugasnya (`Daily_store_model::stores_for`, `Region_scope::cities_of`). Jalur surat (ada/tidak tahap TL) mengikuti **kota toko** surat itu.
  - BA lintas wilayah muncul di daftar BA (Performa, Target, Data Master BA, dashboard) **setiap TL** yang memegang salah satu kotanya (`MY_Model::where_ba`), tetapi LogBook, stok & surat tetap mengikuti kota toko — **TL hanya melihat aktivitas BA itu di toko kotanya sendiri**.
  - Di Data Master BA, pemakai berwilayah (mis. TL yang diberi izin `master.ba`) hanya bisa mencentang kota di wilayahnya; kota BA di luar wilayahnya dipertahankan (`Ba_entity::_cities`).
  - Filter kota di tabel Data Master mencocokkan salah satu kota BA (`data-f-kota="Jombang|Nganjuk"`).
- BA di kota tanpa TL masuk ringkasan Dashboard Manager Retail (lihat *Role Manager Retail*).

**Jadwal, hari libur & absensi BA** (check-in/out, jam absen, Riwayat Kunjungan) **dipindah ke aplikasi lain** (migrasi 030): menu, halaman, permission (`kunjungan.today`, `jadwal.*`, `laporan.kunjungan`), serta tabel `schedules` & `holidays` dihapus. Lihat [§5 Toko hari ini](#toko-hari-ini-migrasi-040).

### Role Manager Retail

Akun demo: `sinta.mr@primaderma.id` (nasional lewat `wilayah.nasional`). Hak bawaan (migrasi 023):

- **Validasi surat permohonan** (tahap setelah Team Leader, atau tahap pertama di kota tanpa TL) — `permohonan.approve_mr`, cakupan penuh wilayahnya.
- **Memantau Team Leader** — menu *Kunjungan TL* (`kunjungan_tl.view`, juga dimiliki Admin): posisi tiap TL hari ini, rekap per TL (jumlah kunjungan, toko berbeda, rata-rata durasi, lupa check-out, kunjungan terakhir), dan detail kunjungan beserta catatannya; filter tanggal/TL/toko/status. Dashboard MR & Admin menampilkan kartu *Kunjungan Team Leader hari ini*.
- **Memantau seluruh BA** ([keputusan 24 Des 2026](keputusan/2026-12-24-mr-pantau-nasional.md)) — Riwayat LogBook (termasuk foto), Performa BA, Target & KPI, dan Follow up mencakup **semua BA** sesuai wilayah MR (nasional lewat `wilayah.nasional`). Sebelumnya (migrasi 023) hanya kota tanpa TL; di server semua kota sudah ber-TL sehingga halaman itu kosong bagi MR.
- **Ringkasan tim di Dashboard** tetap hanya **kota yang belum punya TL aktif** (`MY_Controller::_within_ba_scope`, `User_model::cities_without_team_leader`): begitu kota punya TL aktif, ringkasan BA-nya pindah ke TL; keterangan di dashboard menunjuk ke keempat menu untuk data seluruh BA.
- ~~**Data Master Kota, Retailer, Toko**, Penugasan BA, Selisih Stok, Analisis Kulit~~ — disembunyikan sejak 26 Des 2026 (migrasi 111,
  [lembar keputusan](keputusan/2026-12-26-mr-sembunyikan-fitur.md)): izin bawaan peran dicabut, Admin bisa membuka lagi per akun di
  Permission; selisih stok kota tanpa TL kini dicek Admin. Tab *Analisis kulit* di profil customer tetap tampil.

Implementasi cakupan: semua halaman memakai wilayah akun (`MY_Controller::_apply_region_scope`); `$ba_monitoring` (penyempit ke kota tanpa TL) dihapus 24 Des 2026. Hanya ringkasan Dashboard MR yang memakai `_within_ba_scope()` (kota tanpa TL).

## 2. Kunjungan Team Leader

Menu **Kunjungan Toko** (`kunjungan_tl.record`, TL): pilih toko aktif di kota tugasnya → *Check-in* saat tiba → isi **checklist kunjungan** → *Selesai & Check-out*. Tanpa jadwal; hanya satu kunjungan berjalan per TL. Kunjungan yang lupa di-check-out ditutup otomatis oleh **tugas harian** (`php index.php cron harian`, 00:05; status *Ditutup Otomatis*, jam 23:59:59 hari kunjungan) — sejak 24 Nov 2026 tidak lagi saat halaman dibuka. Admin diberi tahu bila tugas harian belum pernah / ≥ 2 hari tidak berjalan; statusnya tampil di **Pengaturan**. Data di tabel `tl_visits`; ekspor Excel di halaman pantau untuk role dengan `laporan.export`.

- **Checklist** (fitur #7, migrasi 039, definisi di `Tl_checklist_model::SECTIONS`): 7 bagian — *Display & planogram*, *Stok & tester*, *BA: kehadiran & penampilan*, *Pelayanan & penjualan*, *Kebersihan counter* (tiap butir **Sesuai / Perlu perbaikan / Tidak berlaku**), *Kompetitor* (promo & produk baru Ya/Tidak + keterangan, harga; **opsional**), dan *Kesimpulan* (nilai **Baik / Cukup / Kurang**, **catatan untuk BA** wajib, tindak lanjut & tenggat opsional). Tiap bagian punya catatan & foto sendiri; **foto wajib hanya di Display**.
  - Bagian *Stok & tester* punya butir **Wadah tester bekas sudah dikumpulkan** (tukar dengan tester baru, migrasi 041 — pengaman pengajuan tester).
  - Tiap bagian **disimpan sendiri** ke `tl_visit_sections` (`POST kunjungan-tl/simpan_bagian`, tanpa reload) — isian tidak hilang bila sinyal putus; bagian tersimpan ditandai ✓ dan bisa diubah selama kunjungan berjalan (foto lama dihapus saat diganti). Check-out baru aktif setelah semua bagian wajib (semua kecuali Kompetitor) tersimpan; server memeriksanya lagi.
  - Saat check-out, ringkasan disalin ke `tl_visits`: **skor** (% butir *Sesuai* dari butir yang berlaku; Kompetitor & Kesimpulan tidak dihitung), **nilai**, **catatan untuk BA** (juga mengisi kolom `catatan` lama), tindak lanjut, tenggat.
  - **Detail kunjungan** `kunjungan-tl/lihat/<id>` (semua jawaban, catatan, foto `kunjungan-tl/foto/<id>/<bagian>`): TL pemiliknya dan pemantau (`kunjungan_tl.view` — Manager Retail, Admin) dalam wilayahnya. Riwayat TL & Pantau menampilkan nilai + skor dan tautan Detail; ekspor Excel menambah kolom Skor, Nilai, Catatan untuk BA, Tindak Lanjut, Tenggat.
  - **Dashboard BA**: kartu *Kunjungan TL terakhir* (30 hari) di toko aktifnya — nilai, catatan untuk BA, tindak lanjut & tenggat; penilaian per butir tidak ditampilkan ke BA.
  - Kunjungan sebelum migrasi 039 tetap tampil dengan catatannya saja.

## 3. Surat permohonan produk

Menu **Permohonan Produk**. BA (permission `permohonan.create`) mengajukan surat permohonan **Tester, Sample, dan Produk Jual** untuk toko di kota tugasnya. Validasinya bertingkat (migrasi 014); jalurnya ditentukan otomatis dari isi surat:

| Jalur | Isi surat | Tahap validasi |
|---|---|---|
| Standar | hanya Tester / Sample | BA → **Team Leader** → **Manager Retail** (pilih cara kirim) → email otomatis ke pabrik / gudang (migrasi 047) |
| Produk Jual | memuat minimal satu Produk Jual | BA → **Team Leader** → **Manager Retail** → email otomatis ke distributor (migrasi 045) |

| Tahap | Permission | Default | Cakupan |
|---|---|---|---|
| Team Leader | `permohonan.approve` | TL, Admin | TL: kota tugasnya |
| Manager Retail | `permohonan.approve_mr` | Manager Retail, Admin | Nasional lewat `wilayah.nasional`; bila dicabut = kota tugas MR |

**Halaman surat** (`permohonan/lihat/<id>`, responsif): kartu **status** (langkah sekarang, mis. *Validasi Team Leader — Menunggu Bayu Santoso*, "x dari y langkah selesai", bilah progres, alur lengkap bisa dibuka) → **kartu aksi** pengguna (validasi, link TTD MR, catat barang/tester diterima, kirim ulang email) → **Rincian produk** per jenis (nama, jumlah, alasan & foto tester lama) → lampiran → riwayat tester → **surat lengkap format cetak** (dilipat di HP/tablet, terbuka di desktop) → email distributor. Di HP/tablet, bila tombol aksi tidak terlihat, muncul **bilah menempel** *Tolak | Setujui* di atas menu bawah; *Setujui* yang belum bisa (lampiran belum dicentang) menggulir ke kartu validasi. Di desktop status & aksi menempel di kolom kanan.

- **Kota tanpa Team Leader** (migrasi 021): bila kota toko belum punya akun Team Leader aktif saat surat dibuat, tahap Team Leader **dilewati otomatis** — surat langsung ke Manager Retail (`stock_requests.tanpa_tl = 1`). Form, halaman surat, surat/PDF, dan email menyebutkannya, dan blok tanda tangan Team Leader tidak dicetak. Begitu Admin membuat akun Team Leader untuk kota itu, surat **berikutnya** kembali melewati Team Leader; surat lama tetap seperti saat dibuat.
- **Lampiran wajib** (migrasi 033): surat berisi **Produk Jual** wajib melampirkan **foto surat permohonan barang yang diisi manual** (`stock_requests.lampiran_surat`); surat berisi **Sample** wajib melampirkan **satu foto kondisi sample** di toko (`lampiran_kondisi`; surat lama: juga tester); **tiap Tester** punya alasan & foto sendiri (lihat *Kewajaran pengajuan tester* di bawah); surat campuran wajib keduanya. Field lampiran di form muncul sesuai jenis produk yang dipilih.
  - Foto dikompres di browser (`assets/js/photo-input.js`: sisi terpanjang ≤ 2000 px, WebP — JPEG bila browser tak bisa WebP), lalu server (`libraries/Photo_upload.php`) memeriksa tipe asli (JPEG/WebP, maks. 1,5 MB & 2400 px) dan meng-encode ulang ke WebP di `uploads/permohonan/<uuid>.webp`. Bila surat gagal dibuat, foto yang sempat tersimpan dihapus.
  - **Verifikasi tahap pertama**: Team Leader (kota tanpa TL: Manager Retail) wajib mencentang *"Lampiran sudah saya periksa"* sebelum tombol **Setujui** aktif; server juga menolak persetujuan tanpa tanda itu (`lampiran_ok`). Lampiran tidak jelas / tidak sesuai → surat **ditolak** dan BA membuat surat baru (tidak ada unggah ulang).
  - Lampiran **tidak dicetak di surat/PDF/email**. Dilihat lewat **tombol mata** di daftar `/permohonan` (modal foto) dan kartu *Lampiran* di halaman surat; file dibaca lewat `permohonan/lampiran/<id>/<surat|kondisi>` dengan cek hak lihat surat yang sama. Surat lama (sebelum migrasi 033) tetap tanpa lampiran.
- **Kewajaran pengajuan tester** (migrasi 041 — mencegah tester diminta tapi dipakai sendiri):
  - Tiap baris **Tester** di form wajib memilih **alasan**: *Tester lama habis*, *Tester lama rusak*, atau *Belum pernah ada di toko*; selain yang terakhir wajib **foto wadah tester lama** per produk (`stock_request_items.alasan`, `foto`; field `foto_item_<baris>`). Klaim *Belum pernah ada* ditolak server bila toko sudah punya catatan kondisi tester itu atau surat lain yang disetujui. Foto tester ikut di kartu/modal lampiran (`permohonan/lampiran/<id>/tester<id item>`, juga lewat link TTD) dan ikut dicentang *"Lampiran sudah saya periksa"* tahap pertama.
  - Saat surat dicatat diterima (lihat *Penerimaan & review per produk* di bawah), tiap tester yang diterima (tidak rusak) tercatat **baru** (kondisi *Masih banyak / Baik / Baik*, `Tester_condition_model::install`). Wadah tester lama diserahkan ke Team Leader (butir checklist kunjungan *Wadah tester bekas sudah dikumpulkan* di bagian Stok & tester).
  - **Riwayat tester di toko ini** (`Tester_audit_model`, halaman surat untuk Team Leader / Manager Retail / Admin dan halaman link TTD MR — **tidak untuk BA**): per tester — kapan tester sebelumnya (diterima, atau disetujui untuk surat lama) dan berapa hari lalu, **berapa customer mencobanya** sejak itu (LogBook), berapa kali diajukan dalam 90 hari, kondisi terakhir yang dicek, dan **pembanding** median hari & customer per tester untuk produk yang sama di semua toko (setahun terakhir; tampil bila sudah ≥ 3 umur tester tercatat). Hanya angka — tanpa tanda merah — sampai data cukup untuk menentukan batas wajar.
- **Manager Retail menyetujui tanpa login** (migrasi 038, fitur #6): saat surat menunggu Manager Retail, BA pemohon / Team Leader / Admin membuka kartu *Link TTD Manager Retail* di halaman surat → pilih MR penanggung jawab → **Buat link** → **Salin**, lalu kirim sendiri lewat chat pribadi (tanpa tombol WhatsApp).
  - Link `ttd/<token>` **berlaku 48 jam, sekali pakai**. Token 256-bit diturunkan dari baris link + kunci rahasia server (HMAC, `Approval_link_model::token`); database hanya menyimpan hash SHA-256 di `approval_links`.
  - **Satu link aktif per surat**: selama link masih aktif, kartu menampilkan link itu (untuk siapa, berlaku sampai kapan) + **Salin** — juga setelah halaman dibuka lagi — dan link baru **tidak bisa dibuat** (server menolak `409`). Link baru bisa dibuat setelah link itu kedaluwarsa, dipakai, atau hangus karena PIN salah 5×. Link lama yang dibuat sebelum aturan ini (token acak, tidak bisa disalin ulang) dibatalkan saat link baru dibuat.
  - Halaman link (tanpa login, `Cache-Control: no-store`, `Referrer-Policy: no-referrer`, `noindex`) menampilkan isi surat (tanda tangan ditanam) dan foto lampiran (hanya selama link aktif). MR memasukkan **PIN TTD** lalu **Setujui** atau **Tolak** (alasan wajib). **PIN salah 5 kali → link hangus**; minta link baru.
  - Keputusan diteruskan ke alur persetujuan yang sama atas nama MR (izin `permohonan.approve_mr`, tanda tangan wajib, tahap harus MR; kota tanpa TL → MR wajib mencentang lampiran sudah diperiksa) dan tercatat `stock_request_approvals.lewat_link` — linimasa surat menampilkan "lewat link WhatsApp".
  - **PIN TTD** (4–6 angka, bukan angka sama / berurutan) dibuat sendiri di **Akun → PIN TTD** (konfirmasi kata sandi akun), disimpan sebagai hash (`users.pin_ttd`). Admin bisa **Reset PIN TTD** dari menu Pengguna; link tidak bisa dibuat untuk MR yang belum punya PIN atau tanda tangan.
- Tiap tahap hanya bisa diputuskan oleh pemegang tahap yang sedang berjalan (tidak bisa melompat / dua kali). **Tolak** di tahap mana pun wajib dengan alasan dan menghentikan surat. Admin bisa mewakili tahap mana pun (mis. kota yang belum punya TL).
- Riwayat tiap tahap (penyetuju, waktu, tanda tangan, alasan tolak) disimpan di `stock_request_approvals`; halaman surat menampilkan **linimasa tahap**, dan surat (web & PDF) memuat blok tanda tangan semua tahap.
- **Tanda tangan pemohon & penyetuju** (menu *Tanda Tangan*): BA (pemohon), TL, dan Manager Retail membuat tanda tangan dengan **menggambar langsung di layar** (kanvas, tab default — cocok di HP) atau **mengunggah foto**. Gambar diproses ulang di server (latar terang → transparan, tepi dipotong, maks. 600×220 px).
  - **Penyimpanan** (migrasi 022): file fisik PNG di `uploads/signatures/<uuid>.png` (nama UUID v4 — tidak bertabrakan & tidak bisa ditebak); database hanya menyimpan **path relatif** di `users.tanda_tangan_url` (mis. `signatures/3f2a…-….png`), bukan BLOB. Folder bisa dipindah lewat env `PF_UPLOAD_DIR`.
  - **Unggah** — `POST akun/simpan_ttd` (multipart, field `ttd`; atau `ttd_kanvas` = gambar kanvas). Validasi: ekstensi `.jpg/.jpeg/.png`, maks. **2 MB**, dan **isi file** harus PNG/JPEG asli (tanda tangan byte lewat `getimagesize` + tipe MIME lewat `fileinfo` harus cocok, lalu dibaca ulang dengan GD) — skrip/berkas lain yang disamarkan ekstensinya ditolak. Pengaturan di `application/config/signature.php`.
  - **Membaca file** — `GET /tanda-tangan/<uuid>.png` (`controllers/Tanda_tangan.php`) **wajib login**; tamu mendapat 401, nama tidak sah 404, respons `no-store`. Folder `uploads/` tidak pernah disajikan langsung oleh web server (nginx & `.htaccess` hanya menyajikan `assets/`; `uploads/.htaccess` menolak semua). Halaman web memakai URL ini; **PDF & email** menanam gambarnya (dibuka di luar sesi login).
  - **Base URL** gambar dari env **`SIGNATURE_BASE_URL`** (kosong = base URL aplikasi). Harus satu domain dengan aplikasi karena file dikirim berdasarkan cookie sesi login.
  - **BA wajib bertanda tangan sebelum mengirim surat** (migrasi 015). Di form *Buat Surat* ada kartu "Tanda tangan pemohon"; bila belum ada, BA bisa menggambarnya di modal tanpa meninggalkan form (isi form tetap). Tanda tangan dibubuhkan di blok **Pemohon** pada surat (web & PDF).
  - Penyetuju **wajib** punya tanda tangan untuk menyetujui.
  - Path tanda tangan **disalin ke surat** saat diajukan (`stock_requests.ttd_pemohon_file`) / disetujui (`stock_request_approvals.ttd_file`), jadi surat lama tidak berubah bila tanda tangan diganti/dihapus. File lama yang tidak dipakai surat mana pun langsung dibuang dari disk.
- **Isi surat**: identitas toko cukup **nama toko + lokasi toko** (alamat toko, ditambah kota bila belum tertulis) — tanpa nama retailer. **Kode barang hanya untuk Produk Jual**: kolom *Kode* muncul bila surat memuat Produk Jual; Tester & Sample tanpa kode (di form, surat, PDF, dan email).
- **TTD Toko ditiadakan** (migrasi 045). Kolom `stock_requests.ttd_toko_*` lama tetap disimpan tetapi tidak dipakai lagi.
- **Email otomatis**: begitu Manager Retail menyetujui surat Produk Jual (di aplikasi maupun lewat link TTD), PDF surat langsung dikirim ke **email distributor** kota toko (*Data Master → Kota*, opsional) — bila kosong, ke **email distributor bawaan** di menu **Pengaturan** (kini Saka Jaya untuk semua kota). Surat **Tester & Sample** yang disetujui MR dikirim ke **email pabrik / gudang** di Pengaturan (subjek *Surat Permohonan Tester & Sample …*, berisi cara kirim). Persetujuan tetap tersimpan walau email gagal; riwayat pengiriman tampil di halaman surat (`email_log`, linimasa *Dikirim ke distributor* / *Dikirim ke pabrik / gudang*) dan **Admin** (izin `permohonan.email`) bisa **Kirim ulang** untuk kedua jalur.
- **Pengaturan** (`pengaturan`, Admin — izin `akses.users`): halaman kartu (24 Des 2026, `libraries/Settings_hub.php`,
  `views/pengaturan/_kartu.php`). Bagian **Umum — berlaku untuk semua unit** berisi kartu *Email & SMTP* (`/pengaturan/email`),
  *Sinkron data pabrik* (`/pengaturan/pabrik`) dan *Kesehatan sistem* (`/pengaturan/kesehatan`, menggantikan *Tugas harian (Cron)*
  sejak 26 Des 2026 — alamat lama dialihkan); tiap kartu menampilkan status singkat (mis. *Aktif*, *Berhasil · 16.15*,
  *Semua normal · dicek tiap malam*) dan lencana kuning **Perlu dicek** bila ada masalah.
- **Kesehatan sistem** (`/pengaturan/kesehatan`, Admin; `System_health_model`, [lembar keputusan](keputusan/2026-12-26-kesehatan-sistem.md),
  tanpa migrasi): tujuh cek — *Tugas harian (Cron)*, *Sinkron data pabrik*, *Sinkron Jubelio*, *Backup database*, *Backup foto &
  tanda tangan*, *Salinan backup ke Google Drive*, *Galat aplikasi (kemarin & hari ini)* — masing-masing *Normal* / *Perlu dicek* /
  *Tidak dipantau* (tidak dipakai di mesin ini, mis. laptop tanpa backup foto) beserta waktu terakhir. Cron harian memeriksanya tiap
  malam dan mengirim **email ringkas ke semua Admin aktif** bila ada yang perlu dicek (sekali sehari untuk masalah yang sama; hanya
  dari server). Hanya judul, status & jumlah yang tampil — isi log dan backup tidak pernah ditampilkan. Cron harian juga
  **merapikan log**: log aplikasi > 30 hari dihapus, keluaran cron > 1 MB dipangkas (OPERASIONAL §5).
  Bagian Umum tidak ditampilkan di Pengaturan Primaderma Center; membuka `/pengaturan` dari unit PDC memindahkan unit aktif ke Retail.
- **Email & SMTP** (`/pengaturan/email`; tabel `app_settings`, `Setting_model`): *Email distributor bawaan* (Produk Jual) dan *Email pabrik / gudang* (surat Tester & Sample). Boleh beberapa alamat dipisah koma — disimpan huruf kecil tanpa duplikat; alamat tidak sah ditolak per kolom; tampil siapa & kapan terakhir mengubah, plus peringatan bila masih kosong.
- **Cara kirim Tester & Sample** (migrasi 047 & 053, `Request_shipping_model`): saat menyetujui surat Tester & Sample (tahap terakhir — MR, atau Admin yang mewakili), **wajib** memilih:
  - **Jasa ekspedisi** — dikirim kurir ekspedisi mana pun dari gudang ke toko; **nama ekspedisi opsional** (maks. 60 karakter, diketik bebas dengan saran Pandu, JNE, J&T Express, SiCepat, AnterAja, Pos Indonesia, TIKI, Lion Parcel) dan **no. resi opsional** (4–40 huruf/angka/`-`/`/`, disimpan huruf besar). Keduanya bisa diisi / diubah belakangan di kartu **Pengiriman** oleh Manager Retail / Admin selama kiriman belum dicatat diterima (`POST permohonan/resi/<id>`, kolom `ekspedisi` & `no_resi`). Migrasi 053 mengubah data lama *Pandu* menjadi *Jasa ekspedisi* dengan nama ekspedisi *Pandu*.
  - **Diantar sendiri** — diambil di gudang lalu diantar oleh **Team Leader**, **Manager Retail**, atau **driver pabrik** (wajib dipilih).
  - Isian *Diantar oleh* hanya tampil bila memilih *Diantar sendiri*; nama ekspedisi & no. resi hanya bila memilih *Jasa ekspedisi* — di halaman surat maupun halaman **link TTD** (`ttd-kirim.js`; tanpa JS semua isian tampil, isian yang tidak relevan diabaikan server).
  - Di halaman surat tombol *Setujui* baru aktif setelah cara kirim (dan pengantarnya) dipilih; server menolak per kolom (`cara_kirim`, `pengantar`, `ekspedisi`, `no_resi`) dan surat tetap menunggu. Di halaman **link TTD** salah isi → pesan, link belum terpakai.
  - Disimpan di `stock_requests.cara_kirim ('Ekspedisi'|'Antar') / pengantar / ekspedisi / no_resi`; tampil di kartu *Pengiriman*, linimasa, isi surat/PDF (*Cara kirim: …*), email gudang, dan ekspor surat (kolom *Cara kirim*). Surat lama tanpa cara kirim tetap kosong.
  - Kiriman lalu dicatat diterima lewat *Penerimaan & review per produk* (BA pemohon / Team Leader / Admin).
  - **Pengaturan SMTP** (akun email cPanel, mis. `produk@ufienterprise.com`): file `application/config/email.local.php` (contoh: `email.local.example.php`; **tidak** masuk git & paket update — unggah sendiri lewat File Manager) berisi `smtp_host`, `smtp_port` (465 SSL / 587 TLS), `smtp_crypto`, `smtp_user`, `smtp_pass`, `mail_from` (harus sama dengan akun SMTP), `mail_from_name`. Environment variable `SMTP_HOST`, `SMTP_PORT`, `SMTP_USER`, `SMTP_PASS`, `SMTP_CRYPTO`, `MAIL_FROM`, `MAIL_FROM_NAME` (bila ada) didahulukan. Halaman **Pengaturan** menampilkan status SMTP (*Aktif* — server, akun, pengirim, tanpa kata sandi / *Belum diatur* — peringatan email belum terkirim) dan tombol **Kirim email uji** ke alamat pilihan (`POST pengaturan/tes_email`): *Terkirim*, *Disimpan* (outbox), atau pesan galat SMTP. Domain pengirim perlu lolos SPF & DKIM (cPanel → Email Deliverability).
  - Bila SMTP belum diatur (mis. di laptop), email **disimpan** sebagai file `.eml` (lengkap dengan PDF) di `application/cache/outbox/` dan dicatat berstatus *Disimpan* — bisa dibuka dengan Outlook/Thunderbird. Bila email kota dan email bawaan sama-sama kosong, dicatat *Gagal* dengan alasannya.
- Nomor surat otomatis: `PMH/<kode kota>/<tahun>/<bulan>/<id>`. Produk yang sama dalam satu surat digabung; maksimal 50 produk.
- **Laporan Kiriman** (`laporan/kiriman`, 23 Nov 2026 — controller `Kiriman`, `Shipment_report_model`): menu *Riwayat & Laporan → Laporan Kiriman* untuk **Manager Retail & Admin** (izin `permohonan.approve_mr`), dalam wilayah pemakai. Filter: bulan surat dibuat (12 bulan terakhir), jalur (Semua / Produk Jual / Tester & Sample), kota. Isi:
  - ringkasan: surat dibuat / menunggu, disetujui / ditolak, sudah diterima, rata-rata sampai diterima, **terlambat ≥ 7 hari** (semua bulan, sama dengan notifikasi);
  - **lama proses rata-rata per tahap**: diajukan → disetujui TL, sampai MR → disetujui (kota tanpa TL: sejak diajukan), disetujui → diterima di toko (`stock_request_approvals.waktu`, `diputuskan_pada`, `diterima_pada`);
  - **kiriman belum diterima** (terlama dulu, maks. 50; merah bila ≥ 7 hari) dengan pengirim & no. resi;
  - **kualitas penerimaan per pengirim** — Distributor (Produk Jual), Ekspedisi <nama, huruf besar>, Diantar TL / MR / driver: jumlah surat, produk sesuai / kurang / rusak, % bermasalah, rata-rata lama kirim;
  - **rincian per surat** (HP: daftar ringkas; tablet/desktop: tabel) + **Ekspor Excel** (tanggal tiap tahap, lama dalam jam, pengirim, resi, jumlah produk & unit, hasil penerimaan, surat susulan; tercatat di Log Ekspor).
- **Buat surat dari stok menipis** (21 Nov 2026, `Stock_model::restock`, `Permohonan::_prefill`): di Stok Toko, BA (izin `permohonan.create`) melihat baris *N produk jual / sample menipis / habis di toko ini* + tombol **Ajukan surat** pada tab Produk jual atau Sample. Tombol membuka `permohonan/buat?toko=<id>&isi=Jual|Sample`: toko, keperluan (*Isi ulang stok … yang menipis / habis di <toko> (N produk)*), dan baris produk yang menipis / habis langsung terisi dengan **jumlah usulan = 2× batas minimum − stok** (min. 1; `Stock_model::RESTOCK_FACTOR`), semuanya bisa diubah / dihapus sebelum dikirim. Produk jual dan sample dipisah karena alurnya berbeda (distributor vs pabrik/gudang). Produk *Belum diisi* tidak ikut; toko di luar kota tugas & `isi` lain diabaikan. Tautan *Ajukan permohonan* di dashboard BA (bagian Stok produk jual / Stok sample) memakai isian yang sama.
- **Notifikasi & badge menu**: penyetuju — tiap surat yang menunggu validasinya (badge = jumlahnya, tab *Perlu tindakan*); BA — surat disetujui / ditolak beserta alasannya (14 hari terakhir). Rincian semua jenis notifikasi: §8.
- **Ekspor PDF** (dompdf, A4) bisa dilakukan BA pemilik surat dan semua penyetuju yang berhak melihatnya.
- **Penerimaan & review per produk** (migrasi 046, fitur 2): persetujuan tidak menambah stok. Saat kiriman sampai, **BA pemohon** membuka surat → kartu *Kiriman sudah sampai?* → **Catat penerimaan** (modal, `POST permohonan/terima/<id>`, `Request_receipt_model`, sekali saja). Admin bisa mewakili lewat permission **`permohonan.receive_any`** (migrasi 060, bawaan Admin); surat Tester & Sample juga boleh dicatat **Team Leader** (sering mengantar sendiri). Aturan siapa boleh apa terhadap satu surat ada di `libraries/Request_policy.php` — hanya permission, tanpa pengecekan role, jadi permission yang dicabut dari Admin benar-benar berlaku.
  - Tiap produk wajib dipilih kondisinya (tombol *Semua sesuai* untuk mempercepat): **Sesuai** — diterima sejumlah surat; **Kurang** — isi jumlah yang benar-benar diterima (0 … jumlah − 1, keterangan opsional); **Rusak / ditolak** — tidak diterima, alasan wajib. Disimpan di `stock_request_items.kondisi_terima / jumlah_diterima / alasan_terima`.
  - **Catatan** (opsional) dan **foto kiriman** per surat (`stock_requests.catatan_terima / foto_terima`, WebP lewat `Photo_upload`); foto **wajib bila ada produk kurang / rusak**. Semua kesalahan ditandai per produk sekaligus; tidak ada yang tersimpan bila ada yang salah (satu transaksi).
  - **Stok**: Produk Jual & Sample yang diterima langsung menambah stok toko sebagai *Barang masuk* yang merujuk surat (`stock_movements.referensi_id`, riwayat stok menulis *Surat …*) — Sesuai = jumlah surat, Kurang = jumlah diterima, Rusak = tidak menambah.
  - Hasilnya tampil di kartu **Hasil penerimaan** (kondisi, jumlah diterima / surat, alasan, catatan, foto), linimasa (*Dicatat … · 2 sesuai, 1 kurang*), kartu Lampiran (*Foto kiriman diterima*), dan ekspor surat (kolom *Kondisi diterima*, *Jumlah diterima*, *Alasan rusak / kurang*, *Catatan penerimaan*).
  - BA diingatkan: notifikasi per surat *… disetujui — catat penerimaan* (setelah 7 hari menjadi peringatan *belum diterima N hari*, juga ke TL / MR / Admin), badge menu, dan baris surat di daftarnya ditandai dengan tombol **Catat penerimaan**.
  - Surat lama yang sudah diterima sebelum migrasi 046 dianggap *Sesuai* (Produk Jual: jumlah barang masuk yang merujuk surat itu).
- **Surat susulan otomatis** (migrasi 054, `Request_followup_model`, 20 Nov 2026): bila saat penerimaan ada produk **Kurang** atau **Rusak / ditolak**, sistem langsung membuat surat baru berisi kekurangannya dalam transaksi yang sama — tanpa keputusan Admin/MR terlebih dahulu.
  - Isi: produk yang kurang (jumlah surat − jumlah diterima) dan yang rusak (seluruh jumlah surat), catatan per produk *Kurang: diterima 7 dari 10 (surat …)* / *Rusak / ditolak: alasan (surat …)*; pemohon, toko, jalur (Produk Jual / Tester & Sample) dan tanda tangan pemohon sama dengan surat asal; alasan & foto wadah tester lama ikut disalin. Keperluan: *Surat susulan otomatis: produk yang kurang / rusak saat kiriman surat … diterima pada …*.
  - Persetujuan mengikuti alur biasa mulai tahap pertama kota toko (**Team Leader → Manager Retail**, kota tanpa TL langsung MR). Lampirannya **foto kiriman surat asal** (`permohonan/lampiran/<id susulan>/asal`, juga di link TTD) — tahap pertama wajib mencentang *Lampiran sudah saya periksa*. Setelah disetujui MR, email distributor / gudang terkirim seperti surat lain; penerimaannya kembali lewat *Catat penerimaan* (kurang lagi → susulan berikutnya).
  - `stock_requests.surat_asal_id` (unik — satu surat asal paling banyak satu susulan). Halaman surat menampilkan kartu tautan dua arah (*Surat susulan otomatis* → surat asal / *Kekurangan diajukan ulang* → surat susulan beserta statusnya), daftar surat menandai *Susulan*, ekspor punya kolom *Surat asal* & *Surat susulan*, dan pesan sukses penerimaan menyebut nomor susulan beserta tahap yang ditunggu. Form penerimaan memberi tahu bahwa produk kurang / rusak akan diajukan ulang otomatis.

## 4. Stok per toko & kondisi tester

Prinsipnya: **BA fokus jualan & LogBook**; stok berubah otomatis dari LogBook & penerimaan surat. Sejak migrasi 049 BA juga bisa **stok opname Produk Jual** di tokonya (tanpa sample).

- **Produk Jual & Sample punya stok** per toko (tabel `store_stocks`, `Stock_model::STOCKED_TYPES`). Batas minimum diatur per produk dan dicek di tiap toko.
- **Stok sample** (fitur 4, 18 Nov 2026): bertambah dari **penerimaan surat** (Sesuai / Kurang) dan *Penyesuaian stok* Admin, berkurang saat **dibagikan di LogBook** (riwayat *Dibagikan*). Pembagian **dibatasi stok toko** seperti penjualan: di form LogBook sample stok 0 tidak bisa dipilih ("stok habis"), jumlah maksimal = sisa stok, tombol tambah nonaktif bila semua sample habis; server mengunci stok lalu menolak bila tidak cukup ("… habis — ajukan surat permohonan sample"). BA tidak melakukan opname sample; stok awal diisi Admin lewat *Penyesuaian stok*. Stok Toko punya tab **Sample** (tanpa tombol ubah untuk BA), form surat permohonan menampilkan stok sample saat ini, ekspor *Stok saat ini* memuat kolom *Jenis* (Produk Jual / Sample), dan Data Master Produk menampilkan total stok sample. **Peringatan menipis / habis berlaku untuk sample juga** (21 Nov 2026, `Stock_model::low_stock` memakai `STOCKED_TYPES`): notifikasi lonceng (*Sample … habis — belum bisa dibagikan, ajukan surat permohonan sample*, menuju tab Sample Stok Toko), dashboard BA (bagian **Stok sample** di bawah Stok produk jual, dengan tautan *Ajukan permohonan sample*), dashboard TL/Admin (kartu & daftar *Stok menipis*, baris sample bertanda *Sample ·*), panel *Perlu diisi di toko lain*, dan cron `cek_stok`. Sample yang belum pernah punya catatan stok di toko itu (*Belum diisi*) tidak diperingatkan. *Rekap stok* (awal/masuk/terjual/akhir per bulan) tetap khusus Produk Jual.
- **Tester tidak punya stok** — yang dicatat kondisinya oleh BA. Semua tester aktif bisa dicobakan di LogBook, kecuali yang kondisi isinya tercatat **Habis** di toko itu.
- Saat LogBook disimpan (satu transaksi), **produk dibeli** mengurangi stok toko. **Penjualan tidak boleh melebihi stok** (v15, mencegah stok minus): di form LogBook produk jual yang stoknya 0 tidak bisa dipilih ("stok habis", diletakkan di bawah), jumlah maksimal = sisa stok, dan server mengunci baris stok lalu menolak bila stok tidak cukup (mis. terjual BA lain saat form terbuka — form langsung menampilkan stok terbaru). Bila semua produk jual habis, tombol tambah produk dibeli nonaktif dengan penjelasan. Stok yang terlanjur minus dari data lama tetap ditandai **"perlu stok opname"** untuk Admin.
- **Penyesuaian stok Admin** (migrasi 048, 18 Nov 2026) — satu halaman isian banyak produk sekaligus (`stok/penyesuaian` → `POST stok/simpan_massal`, satu transaksi; `Stock_model::adjust_many`), menggantikan *Barang masuk* manual & *Stok opname* Admin (alamat lama `stok/masuk` / `stok/opname` dialihkan ke sini):
  - Daftar Produk Jual & Sample toko (berjudul per jenis, bisa dicari); isi **stok sebenarnya** hanya untuk produk yang perlu disesuaikan (stok awal, selisih hitung, rusak / hilang). Selisih dengan stok sistem terlihat per baris sebelum disimpan; produk yang dikosongkan tidak diubah.
  - Tampilan *Hitung ulang stok · <toko>* (revisi UI 25 Des 2026): kolom *Sekarang · Jumlah di toko · Selisih*, tab jenis dengan jumlah terisi, cari, *Hanya yang diisi*, tombol − / + di perangkat sentuh; panel kanan **Yang akan berubah** ("nama 0 → 24 pcs") sebelum *Simpan penyesuaian* (HP: bilah bawah *Periksa & simpan*).
  - **Alasan penyesuaian wajib**: chip *Stok awal · Hitung ulang rutin · Barang rusak · Barang hilang · Lainnya* (Stok awal otomatis terpilih untuk toko yang belum diisi) + catatan opsional, disimpan sebagai *"Stok awal — catatan"*; *Lainnya* wajib catatan (5–200 karakter). Kiriman hanya `catatan` ≥ 5 karakter tetap diterima. Tiap baris yang berubah tercatat di riwayat stok dengan sumber **Penyesuaian Admin** (`stock_movements.sumber`), catatan *"Penyesuaian: stok sebenarnya X, sistem Y. <alasan>"*. Rekap stok menjumlahkannya di kolom *Penyesuaian*.
  - Isian tidak valid (minus, produk bukan Produk Jual / Sample) ditandai di barisnya dan **tidak ada yang tersimpan**. Endpoint satu produk `POST stok/simpan` (store_id, produk_id, jumlah = stok sebenarnya, catatan = alasan) tetap ada untuk integrasi.
  - Kiriman barang masuk hanya lewat **penerimaan surat permohonan** (riwayat *Barang masuk* merujuk surat).
  - **Kondisi tester** yang dicatat Admin di Stok Toko juga dianggap penyesuaian: kolom *Alasan penyesuaian* wajib dan riwayat kondisinya bersumber **Penyesuaian Admin** (`tester_condition_logs.sumber`); BA tetap mencatat tanpa alasan (sumber *Cek*). Angka kewajaran tester menghitung keduanya sebagai pengecekan.
- Peringatan menipis/habis hanya untuk produk yang pernah diisi di toko tersebut; produk yang belum didistribusikan tampil "Belum diisi".
- **Siapa yang boleh mengubah** (bisa diatur di halaman Permission):

  | Permission | Default | Cakupan |
  |---|---|---|
  | `stok.view` — lihat stok & kondisi tester | BA, TL, Admin | BA: toko kotanya; TL: wilayahnya |
  | `stok.manage` — penyesuaian stok Produk Jual & Sample | **Admin** (migrasi 045, 048) | semua toko |
  | `stok.kondisi_tester` — catat kondisi tester | BA, Admin | BA: toko aktif di kotanya (toko dipilih di halaman Stok, dicek server); Admin: semua toko |
  | `stok.opname` — stok opname Produk Jual | BA (migrasi 049) | toko aktif di kotanya (dicek server) |

  TL hanya melihat. **Stok opname BA** (migrasi 049, `stok/opname` → `POST stok/simpan_opname`): tombol *Stok opname* di Stok Toko membuka isian banyak produk untuk toko aktifnya — **Produk Jual saja** (sample tidak di-opname BA). BA mengisi hasil hitung fisik; selisih terlihat per baris dan tercatat sumber *Penyesuaian* (label **Stok opname**, catatan *"Stok opname: fisik X, sistem Y. <catatan>"*, catatan opsional). Toko di luar kotanya, sample, atau jumlah minus ditolak server (satu transaksi). Admin membuka `stok/opname` dialihkan ke *Penyesuaian stok*. Di HP bilah *Simpan* menempel di atas menu bawah.
- **Selisih kurang stok opname** (migrasi 067, 8 Des 2026 — mencegah barang hilang dicatat sebagai rusak): bila hasil hitung fisik BA **lebih kecil** dari stok sistem, baris itu wajib diberi **alasan** — *Hilang / Rusak / Kedaluwarsa / Salah catat sebelumnya* — dan **Rusak / Kedaluwarsa wajib foto** barangnya (folder unggahan `stok/`). Diperiksa di browser (kotak alasan muncul otomatis) **dan** di server (`Stock_discrepancy_model::shortages` + `reasons`); bila stok berubah sejak halaman dibuka, BA diminta memuat ulang. Selisih lebih (fisik > sistem) tidak perlu alasan.
  - Tiap selisih kurang tercatat di tabel `stock_discrepancies` (sistem → fisik, jumlah, alasan, foto, catatan) dalam transaksi yang sama dengan pergerakan stoknya; catatan riwayat stok memuat *"Alasan: …"*.
  - Status **Menunggu** → **notifikasi "Perlu tindakan"** & badge menu **Riwayat & Laporan → Selisih Stok** (`stok/selisih`, izin `stok.verifikasi_selisih`) untuk **Admin** (semua kota) dan **Manager Retail** (kota tanpa TL aktif). Sejak 25 Des 2026 TL tidak lagi memegang izin ini (migrasi 108), jadi selisih di kota ber-TL dicek Admin.
  - Pemeriksa mengecek fisik di toko lalu menandai **Sesuai** atau **Tidak sesuai** (wajib catatan temuan, min. 5 karakter). Pemeriksa & waktunya tercatat; yang sudah diverifikasi tidak bisa diubah. Halaman menampilkan nilai selisih (harga × jumlah) dan foto bukti (`stok/foto_selisih/<id>`, hanya pemeriksa).
  - **Semua selisih kurang dilaporkan** (belum ada batas minimal). Batas jumlah / nilai bisa ditambahkan bila notifikasi terlalu ramai.
  - **Rekap per bulan** (`stok/rekap-selisih`, tombol *Rekap per bulan* di halaman Selisih Stok; `Rekap_selisih`, `Stock_discrepancy_model::recap`): pilih bulan (24 bulan terakhir) & kota, kelompokkan **per toko** atau **per BA** → kejadian, pcs kurang, **nilai (jumlah × harga produk)**, rincian pcs per alasan, dan hasil cek TL (Sesuai / Tidak sesuai / Menunggu). Baris dengan temuan *Tidak sesuai* disorot; urutan dari nilai terbesar. Produk tanpa harga dihitung Rp 0 dan ditandai. **Ekspor Excel** tersedia. Cakupan mengikuti wilayah (TL: kotanya; MR & Admin: semua).
- **Data Master → Produk untuk Team Leader** hanya memakai toko di wilayahnya (= kota tugas di akun TL): kolom stok, jumlah toko menipis, filter, dan ekspor Excel dihitung dari toko aktif di kota itu. Katalog produk tetap nasional, jadi produk yang belum pernah diisi di toko wilayahnya tampil "Belum ada di wilayah". TL tanpa kota tugas tidak melihat data stok toko mana pun. Admin tetap melihat semua toko.
- Upgrade dari versi lama (migrasi 003): stok global lama tidak bisa dibagi otomatis, jadi semua toko mulai dari 0 — isi lewat halaman Stok Toko.

### Kondisi tester & "perlu perhatian" (migrasi 011)

- Tiap tester di tiap toko punya satu catatan kondisi terkini (tabel `tester_conditions`): **isi** (Masih banyak / Setengah / Hampir habis / Habis), **wadah/kemasan** (Baik / Kotor/kusam / Retak/rusak / Tutup/pump hilang), **kualitas isi** (Baik / Berubah warna/bau / Kedaluwarsa), catatan, pencatat, dan waktu. Catatan baru menimpa yang lama.
- **Riwayat kondisi** (migrasi 041): setiap pencatatan juga ditambahkan ke `tester_condition_logs` (sumber *Cek* dari Stok Toko atau *Tester baru* dari surat yang diterima) — kondisi lama tidak lagi hilang tertimpa; dipakai panel *Riwayat tester di toko ini* di surat permohonan.
- Dicatat dari *Stok Toko* → baris tester → **Catat/Ubah kondisi** (`POST stok/kondisi_tester`, permission `stok.kondisi_tester`). Status tester di daftar: **Baik**, **Kurang baik**, atau **Belum dicek**.
- **Perlu perhatian** = produk jual berstatus Menipis/Habis (termasuk stok minus); tester dengan isi hampir habis/habis, wadah tidak baik, atau kualitas tidak baik. Aturan & bobot urgensinya ada di `Stock_model::$tester_options` dan `Stock_model::_assess()`.
- **Dashboard BA → Stok di Toko Hari Ini** (v16) dibagi dua bagian yang jelas:
  1. **Kondisi tester** (tugas BA): progres "Sudah dicek X dari Y" + bilah, jumlah *Baik / Kurang baik / Belum dicek*, tombol utama **Cek N tester yang belum dicek** (membuka `stok?jenis=Tester&status=Belum dicek`), lalu maks. 3 tester *Perlu diganti / dilaporkan* dengan masalahnya sebagai label terpisah.
  2. **Stok produk jual** (informasi): jumlah *Aman / Menipis / Habis*, maks. 3 produk menipis/habis, penjelasan bahwa stok diisi Admin & produk habis tidak bisa dicatat sebagai pembelian, plus tautan **Ajukan permohonan**.

### Daftar, filter & simpan di halaman Stok Toko

> **Revisi UI 25 Des 2026** (`docs/keputusan/2026-12-25-revisi-ui-stok-toko.md`): tiga kartu angka (*Produk jual · Menipis · Habis*), tab garis bawah *Produk jual · Sample · Tester*, daftar **berkelompok** — *Perlu perhatian* (angka besar pink/kuning, "Batas min. N · laku N minggu ini") di atas, lalu *Belum diisi / Belum dicek*, dan *n produk aman / tester baik* dilipat (`Stock_presenter::group`) — menggantikan chip status di bawah. Toko tanpa baris stok Produk Jual/Sample (`Stock_model::filled_store_ids`) menampilkan keadaan kosong **Stok awal <toko> belum diisi** + *Isi stok awal* (Admin) dan berlabel *"· stok awal belum diisi"* di pilihan toko; *Perlu diisi di toko lain* menjadi pil kuning di samping pilihan toko. Rincian lama di bawah tetap berlaku untuk kotak cari, URL, dan simpan kondisi tester tanpa muat ulang.

- **Dua tab terpisah**: *Produk jual* (stok) dan *Tester* (kondisi) — tidak dicampur. Tab awal: *Tester* untuk BA (tugasnya mencatat kondisi tester; toko bawaan = toko terakhir tempat ia mencatat LogBook), selain itu *Produk jual*.
- **Bilah tab + kotak cari menempel** di bawah topbar saat digulir; cari berdasarkan **kode atau nama** produk (bisa sebagian kata).
- **Status per jenis** (disederhanakan, fitur #5) dengan jumlahnya — produk jual: **Semua · Perlu diisi** (menipis/habis) **· Aman**; tester: Semua · Perlu perhatian · Belum dicek · Baik — plus "Menampilkan X dari Y" dan **Hapus filter**. Tautan lama `?status=Menipis/Habis/Kurang baik` dibaca sebagai *Perlu diisi / Perlu perhatian*.
- **Baris ringkas**: kode + nama tanpa awalan "PRIMADERMA" (nama lengkap di tooltip), stok besar + label status, teks "Terjual 7 hari · batas min." (tanpa bilah garis, tanpa tombol ikon per baris — perubahan stok lewat halaman Barang masuk / Stok opname); kondisi tester hanya menonjolkan yang bermasalah. Yang **perlu perhatian (paling mendesak) selalu di atas**.
- Daftar selebar halaman; **Riwayat Pergerakan Stok** dan **Perlu Diisi di Toko Lain** dilipat di bawahnya (tertutup bawaan) — halaman di HP ±3.000 px (sebelumnya ±4.800 px). Di desktop riwayat selebar 2/3 (penuh bila tidak ada panel toko lain).
- **Riwayat Pergerakan Stok** (`stok/_movements`, `_movement_rows`): dikelompokkan per tanggal (*Hari ini · 7 Nov*, *Kemarin*, *Kamis · 5 Nov*; judul menempel saat digulir); tiap baris = nama produk (tanpa awalan PRIMADERMA), label jenis berwarna (**Barang masuk** / **Terjual** / **Stok opname**), rujukan (*LogBook #…* / *Surat PMH/…* untuk barang dari surat), pencatat, jam, catatan, jumlah ± rata kanan dan **sisa stok sesudah pergerakan** (`Stock_model::SQL_BALANCE_AFTER` = stok sekarang − pergerakan sesudahnya). Chip saring jenis (Semua · Masuk · Terjual · Opname) dan **Muat lebih banyak** (20 per halaman, `GET stok/riwayat?toko=&sebelum=<id>`, hanya toko dalam wilayah).
- Filter disimpan di URL (`?jenis=Tester&status=perhatian&q=serum`): tetap saat ganti toko, refresh, dan tombol Back; kembali ke tab awal tanpa filter saat Stok dibuka dari menu/dashboard. Tautan lama `?perhatian=1` masih dikenali.
- Catat kondisi tester **tidak memuat ulang halaman**: server mengembalikan HTML baris produk, kartu ringkasan, dan riwayat (`Stok::_fragments`, partial `stok/_row.php`, `_summary.php`, `_movements.php`), jadi filter, posisi gulir, dan fokus tetap. Baris yang berubah dan tidak lagi cocok dengan filter tetap tampil dengan keterangan sampai filter diubah. Bila yang disimpan toko lain (TL/Admin memilih toko berbeda di form), halaman dimuat ulang dengan filter yang sama.

### Rekap stok (fitur #5)

- **Stok → Rekap stok** (`stok/rekap`, permission `stok.view` — BA, TL, Admin, masing-masing sesuai cakupan tokonya; Manager Retail tetap tanpa akses Stok): Produk Jual per **bulan** (24 bulan terakhir), dikelompokkan **per toko, per produk, per kota, atau per bulan** (12 bulan sampai bulan terpilih), bisa disaring kota, toko, dan produk.
- Kolom: **Stok awal · + Masuk · − Terjual** (LogBook) **· ± Penyesuaian · = Stok akhir**, plus baris *Total · X dari Y toko* (per bulan: stok awal = awal bulan pertama, stok akhir = akhir bulan terakhir). Tab garis bawah *Per toko · Per produk · Per kota · Per bulan* (revisi UI 25 Des 2026).
- Tampilan per toko tanpa saringan produk menambahkan baris abu-abu untuk toko yang **stok awalnya belum diisi** (*tidak ikut dijumlahkan*, tautan *Isi stok awal* untuk Admin).
- Dihitung dari stok sekarang mundur lewat riwayat `stock_movements` (`Stock_recap_model`): stok akhir bulan M = stok sekarang − pergerakan sesudah M; stok awal = stok akhir − pergerakan bulan M. Tidak butuh tabel tambahan dan data lama ikut terekap.
- **Ekspor Excel** (`stok/rekap_export`) untuk tampilan yang sedang dilihat (angka bertipe angka, baris Total di akhir); menu tombol yang sama juga memuat unduhan data stok dan riwayat stok.

### Stok TL — sample & tester di Team Leader (migrasi 124, PR 1 dari 5)

> Keputusan: `docs/keputusan/2027-01-02-stok-tl.md`. PR berikutnya: kiriman PE → TL, permintaan BA dengan pesanan, alokasi, surat refill TL.

- **Produk & Stok → Stok TL** (`stok-tl`, izin `stok_tl.view`: TL, Manager Retail, PE, Admin). Stok dipegang **per orang TL** (tabel `tl_stocks`, satu baris per TL × produk Sample/Tester) dengan riwayat `tl_stock_moves` (jenis, jumlah ±, saldo sesudahnya, catatan, oleh).
- Kolom **On Hand** (fisik di TL) · **On Reserve** (dipesan surat BA yang belum dialokasikan) · **On Available** (On Hand − On Reserve) · status Aman / Menipis / Habis dari tersedia vs **batas stok TL**; produk tanpa catatan = *Belum diisi*. Tab *Sample · Tester*, pita jumlah menipis/habis, dan *Riwayat stok* (10 terakhir).
- TL hanya melihat stoknya sendiri (`?tl=` TL lain diabaikan). MR, PE & Admin (`wilayah.nasional`) memilih TL; PE baca saja.
- **Koreksi stok / stok awal** (`stok-tl/koreksi` → `POST stok-tl/simpan_koreksi`, izin `stok_tl.manage`: Admin): halaman isian massal yang sama dengan Penyesuaian stok toko, mode TL (kolom *Jumlah di TL*). Alasan wajib (chip *Stok awal* terpilih otomatis bila TL belum punya stok). Satu transaksi; baris dikunci; jumlah di bawah *On Reserve* ditolak (*"Stok tidak boleh kurang dari yang sedang dipesan BA (N)."*) dan tidak ada yang tersimpan. Riwayat: jenis **Penyesuaian Admin**, catatan *"Stok sebenarnya X, sistem Y. <alasan>"*.
- **Batas stok TL** per produk (Data Master → Produk, `products.batas_stok_tl`, bawaan 20). Bila tersedia ≤ batas, **semua PE** mendapat notifikasi Informasi per TL (*"Stok TL <nama>: N produk menipis — …"*, menuju Stok TL itu); kunci ikut daftar produknya, jadi muncul lagi sebagai belum dibaca bila ada produk baru yang menipis.
- Produk yang punya stok TL tidak bisa dihapus dari Data Master; akun TL yang punya stok dianggap punya riwayat (nonaktifkan, bukan hapus).

### Kiriman PE → TL (migrasi 125, PR 2 dari 5)

- **Produk & Stok → Kiriman TL** (`stok-tl/kiriman`, izin `stok_tl.view`; juga tombol *Kiriman* di Stok TL). Tab *Semua · Dalam perjalanan · Selisih · Diterima · Dibatalkan*, pilihan TL (MR, PE, Admin); TL hanya kirimannya (rincian kiriman TL lain = 404). Nomor tampilan **KTL-00012** (dari id). Daftar menampilkan 100 kiriman terbaru.
- **Catat kiriman** (`stok-tl/kiriman/baru` → `POST stok-tl/kiriman/simpan`, izin baru `stok_tl.kirim`: **PE** & Admin): halaman isian massal mode *Kirim ke TL* — kolom *Stok TL · Jumlah dikirim · Menjadi*, catatan opsional (mis. resi). Hanya Sample & Tester aktif, jumlah > 0. Tabel `tl_shipments` (status **Dikirim**) + `tl_shipment_items`. Selama Dikirim, jumlahnya tampil di kolom **On Delivery** Stok TL; On Hand belum berubah. PE tetap *pantau saja* di menu lain — `Kiriman_tl::$watch_writes` = simpan & batal, aturan CSS pantau mengecualikan form `stok-tl/kiriman/`.
- **Batalkan** (pengirim / siapa pun ber-`stok_tl.kirim`) selama belum diterima → **Dibatalkan**, keluar dari On Delivery.
- **Konfirmasi penerimaan** (hanya TL tujuan, `POST stok-tl/kiriman/terima/<id>`): modal yang sama dengan penerimaan surat (`permohonan/_terima`, aturan `Request_receipt_model::lines`) — per produk *Sesuai / Kurang (jumlah diterima) / Rusak (alasan wajib)*, *Semua sesuai*, foto kiriman wajib bila ada yang kurang / rusak (folder `stok`, dibuka lewat `stok-tl/kiriman/foto/<id>`). Satu transaksi: status **Diterima**, yang diterima masuk stok TL (riwayat jenis **Kiriman PE**, *"KTL-… diterima (kurang)."*); rusak tidak menambah stok.
- **Selisih** (produk Kurang / Rusak → `tl_shipment_items.selisih` = *Menunggu*): Admin (`stok_tl.manage`) memutuskan di rincian kiriman (*Putuskan* → **Sesuai** / **Tidak sesuai**, catatan wajib untuk Tidak sesuai, `POST stok-tl/kiriman/putuskan`). Stok tidak berubah otomatis; bila jumlah fisik lain, Admin mengoreksi lewat Stok TL. Halaman **Selisih Stok** menampilkan pita *"N kiriman ke TL punya produk kurang / rusak"* menuju tab Selisih.
- **Notifikasi Perlu tindakan**: TL tujuan per kiriman Dikirim (*"Kiriman KTL-… dari <PE>: N produk, X pcs — konfirmasi saat barang sampai."*); Admin per kiriman yang punya selisih menunggu (kunci ikut produknya). Stok TL menampilkan pita *"N kiriman dalam perjalanan"*.
- Produk / akun TL yang ada di kiriman tidak bisa dihapus (Data Master, Pengguna).

### Permintaan BA dari stok TL (migrasi 126, PR 3A dari 5)

- **Jalur surat baru `tl`**: surat Sample & Tester dari toko di kota yang punya TL tidak lagi diminta ke pabrik, tetapi **dipesan dari stok TL** pemegang kota toko (`stock_requests.tl_id`; bila satu kota dipegang beberapa TL, TL dengan id terkecil). Kota tanpa TL tetap jalur lama (*standar*, langsung MR, email pabrik / gudang). Produk Jual tidak berubah, tetapi **harus diajukan di surat tersendiri** bila kotanya ber-TL (*"Ajukan Produk Jual di surat tersendiri: Sample & Tester kini diminta dari stok Team Leader."*). Surat lama selesai dengan alur lamanya.
- **Form BA**: pilihan Sample & Tester menampilkan *tersedia di TL N* (On Available; yang habis tidak bisa dipilih) dan jumlah dibatasi sampai angka itu. Server mengunci baris stok TL lalu menolak bila melebihi (*"Tersedia di Team Leader: <produk> tinggal N. Kurangi jumlahnya."*); yang lolos langsung menambah **On Reserve** (`Tl_stock_model::reserve`). Aturan tester (alasan + foto wadah lama) & foto kondisi sample tetap.
- **Persetujuan** BA → TL → MR seperti biasa, **tanpa cara kirim** dan **tanpa email ke pabrik**. TL / MR boleh **mengurangi jumlah** (*Kurangi jumlah (opsional)* di kartu validasi, `jumlah[<id item>]`; hanya turun, min. 1): selisihnya dilepas dari pesanan, permintaan awal BA tersimpan di `stock_request_items.jumlah_diminta` (*"diminta 20"* di rincian), dan catatan *"Jumlah dikurangi: <produk> 20 → 12"* tampil di alur surat. Persetujuan lewat link TTD MR tidak mengubah jumlah.
- **Batalkan** (BA pemohon, `POST permohonan/batal/<id>`) selama belum disetujui TL → status baru **Dibatalkan**, pesanan dilepas, tanpa notifikasi keputusan ke BA sendiri. **Ditolak** TL / MR → pesanan dilepas.
- Setelah MR menyetujui, alur surat menampilkan *Dialokasikan Team Leader — Menunggu Team Leader mengalokasikan*; pesanan tetap di On Reserve. Penerimaan di toko & pengingat *catat penerimaan* menunggu alokasi (PR 3B).
- **Notifikasi**: TL mendapat *"Surat … menunggu validasi Anda"* yang muncul lagi sebagai belum dibaca **setiap hari** selama surat masih menunggu (kunci `setuju:<id>:TL:<tanggal>`, tanpa batal otomatis).
- Data demo: tiap TL diberi stok awal 200 per Sample & Tester (riwayat *Stok awal*).

## 5. LogBook & data customer

### Toko hari ini (migrasi 040)

- **BA wajib memilih toko hari ini** saat pertama membuka aplikasi tiap hari: halaman `toko-hari-ini` (*Hari ini kamu di toko mana?*) muncul otomatis sebelum halaman lain (`MY_Controller::_require_today_store`), lalu halaman yang tadi dibuka langsung dilanjutkan. Saran pilihan = toko yang terakhir dipilih (BA baru: toko LogBook terakhir). Pilihan berlaku **sampai hari berganti** — besoknya harus memilih lagi. Permintaan AJAX/POST sebelum memilih ditolak `409`. Menu Akun & Notifikasi tetap bisa dibuka; BA yang kotanya belum punya toko aktif tidak ditahan. **Team Leader tidak memilih toko hari ini** (sejak v-perbaikan Nov 2026): posisinya diambil dari Kunjungan TL.
- Hanya toko aktif yang **ditugaskan ke BA itu** (menu Penugasan BA, migrasi 066 — lihat §15); disimpan di tabel `daily_stores` (satu baris per orang per tanggal: `store_id`, `dipilih_pada`) lewat `Daily_store_model`. **Boleh ganti di tengah hari** lewat chip toko di header / menu akun *Ganti Toko Hari Ini* (BA juga lewat tombol **Ganti** di baris toko hari ini pada dashboard, LogBook, Stok & Analisis — membuka halaman pilih toko lalu kembali ke halaman asal, `toko-hari-ini?kembali=<halaman>`); jam pilih hanya berubah bila tokonya berganti.
- **Dipakai otomatis**: BA — kartu dashboard, Input LogBook, Impor Analisis Kulit, Stok Toko & form Permohonan (LogBook di toko lain juga menjadikannya toko hari ini). TL — tanpa toko hari ini: Stok Toko dibuka pada toko kunjungannya hari ini (berjalan / terakhir; belum kunjungan = toko pertama), dan Riwayat LogBook tanpa filter langsung tersaring ke toko itu bila sudah kunjungan (*Semua toko* tetap bisa dipilih) — `Tl_visit_model::today_store_id`.
- **Dashboard Admin / TL / Manager Retail**: kartu BA hari ini menampilkan posisi tiap BA (*Di <toko> sejak <jam> · belum ada LogBook* / jumlah customer / **Belum memilih toko hari ini**) dan ringkasan *x dari y BA sudah memilih toko*; kartu Team Leader hari ini (dari `tl_visits`) menampilkan *Sedang kunjungan di …* / *Terakhir di <toko> · n kunjungan selesai* + jam check-out / *Belum ada kunjungan hari ini*, dan ringkasan *x dari y Team Leader sudah kunjungan*.
- Menggantikan "toko aktif" lama yang disimpan di sesi (`Visit_model::active_store_id` kini membaca toko hari ini, cadangan toko LogBook terakhir).

### Hari kerja BA (migrasi 030)

- Toko hari ini BA tampil sebagai **satu baris** (nama toko · kota + **Ganti**, `partials/store_picker.php`), bukan dropdown — toko sudah dipilih saat membuka aplikasi. Bila ada isian yang belum disimpan, **Ganti** meminta konfirmasi dulu (`data-guard-unsaved` + `data-store-change`, `assets/js/app.js`). Pesan sukses LogBook menyebut tokonya.
- Server selalu memeriksa ulang toko yang dikirim (`Visit_model::open_day`, toko di luar kota BA ditolak).
- Dashboard Admin, Team Leader & Manager Retail menampilkan **Aktivitas BA hari ini**: per BA di wilayahnya — jumlah customer, toko, dan jam LogBook terakhir, atau posisi toko hari ininya (lihat di atas); yang sudah mencatat di atas, lalu yang sudah memilih toko, maks. 12 BA (sisanya lewat Performa BA). Tiap BA tertaut ke LogBook-nya hari ini.
- Bilah bawah HP BA: Beranda · LogBook · Stok · Analisis · Menu (Permohonan Produk ada di Menu); laci Menu = sidebar lengkap per bagian (lihat §13).
- Menu akun (Ganti Toko Hari Ini, Username, Ganti Password, Tanda Tangan, PIN TTD, Keluar) hanya ada di **menu Akun** (avatar kanan atas) — tidak diulang di bagian bawah sidebar.
- Tabel `visits` kini berarti **hari kerja BA di toko** (`ba_id`, `store_id`, `tanggal`, unik per kombinasi) — dibuat otomatis saat LogBook pertama hari itu di toko tersebut. LogBook lama tetap terhubung; hari kerja tanpa LogBook dihapus oleh migrasi 030.
- **Tanggal kunjungan** (24 Des 2026, tanpa migrasi): di Input LogBook, sebelah Jam kunjungan — bawaan **hari ini**, boleh diganti untuk LogBook susulan **paling jauh 7 hari lalu** (`Logbook_model::BACKDATE_DAYS`), tidak boleh setelah hari ini (dicek di form & server `Logbook::_visit_date`; kiriman tanpa tanggal = hari ini). Tanggal mundur diberi tanda *LogBook tanggal mundur — tercatat dibuat hari ini*; **Customer berikutnya** mempertahankan tanggalnya. LogBook masuk hari kerja BA × toko × tanggal itu (`Visit_model::open_day`), aktivitas customer dicatat pada tanggal itu, waktu input asli tetap di `dibuat_pada` (tampil sebagai *Dibuat* di detail). Stok tetap dikurangi saat disimpan; tanggal follow-up tetap harus setelah hari ini; toko hari ini tidak berubah. LogBook susulan yang tanggalnya bulan lalu ikut dihitung di KPI bulan itu.
- Tanpa jadwal/check-in, LogBook bisa diisi kapan saja selama toko dipilih. Dashboard BA menampilkan toko terakhir + tombol **Input LogBook**.

- **Tanpa validasi Team Leader** (migrasi 012): LogBook langsung **Valid** saat disimpan BA. Menu Validasi LogBook, Riwayat Validasi, antrean di dashboard, notifikasi "menunggu/ditolak", dan metrik "% LogBook valid" dihapus; LogBook lama (Pending/Ditolak) diubah menjadi Valid dan tabel `logbook_validations` dihapus. Dashboard Admin/TL kini menampilkan **LogBook Terbaru**.
- **Kirim ganda** (26 Des 2026, [lembar keputusan §5](keputusan/2026-12-26-kesehatan-sistem.md)): simpan LogBook atau surat permohonan yang
  sama persis dalam 10 detik setelah berhasil (ketuk ulang saat sinyal lambat) ditolak dengan pesan *Data yang sama baru saja tersimpan.*
- **Username** (26 Des 2026, migrasi 112): BA keberatan nama depannya dipakai di pesan WhatsApp. `users.username` opsional, 3–20 huruf
  (disimpan huruf kecil, unik), diisi sendiri di **Akun → Username** atau oleh Admin di **Pengguna & Role**. Dipakai sebagai `{nama_ba}`
  (huruf awal besar, mis. *Natasya*; kosong = nama depan seperti sebelumnya — `Wa_message::sender`) dan untuk **masuk** selain email
  (tanpa beda huruf besar-kecil). Email & username satu akun berbagi satu batas 5 percobaan (`Login_model::authenticate`); kata sandi
  yang memuat username ditolak.
- **Input LogBook** (`/logbook/tambah`; revisi UI 25 Des 2026, [lembar keputusan](keputusan/2026-12-25-revisi-ui-input-logbook.md)):
  **wizard 4 langkah** — *Customer* (nomor HP → kartu customer lama dengan **Ubah data customer** / **Lihat riwayat** / **Bukan
  dia**, atau customer baru: nama, gender, kecamatan; tanggal lahir & detail alamat dilipat; kartu *Waktu kunjungan* "Sekarang · …"
  + **Ubah (susulan)**), *Kulit & edukasi* (kulit customer opsional dalam chip; topik edukasi wajib minimal satu, chip boleh banyak +
  materi lain, dikirim sebagai "a; b; c"), *Produk* (kartu Dibeli · Tester dicobakan · Sample dibawa pulang; **lembar pilih produk**
  dengan cari nama/kode, Tambah lalu "− n +", stok 0 tidak ditampilkan, jumlah maks. stok toko), *Selesai* (follow up WA 3 · 7 · 14
  · 30 hari, foto, **Cek sebelum simpan** dengan Ubah per baris). Bilah bawah tetap (status langkah, mis. *Kurang: nama, gender,
  kecamatan* / *Beli 2 · Tester 1 · Rp 96 rb*, + Kembali / Lanjut / Simpan LogBook) mengikuti lebar sidebar. Kecamatan bawaan
  **sesuai toko** = kabupaten yang paling sering dipakai customer toko itu (`Area_model::usual_regency`); *Customer dari kota
  lain?* membuka provinsi & kota. Sesudah disimpan: layar **LogBook tersimpan** dengan *Yang terjadi otomatis* (stok dikurangi,
  follow up dijadwalkan, masuk Riwayat LogBook / Laporan Penjualan) + **Catat customer berikutnya**. Data yang dikirim ke
  `logbook/simpan` tidak berubah. Uji: `tools/tests/e2e/input-logbook.js` (pembantu `tools/tests/lib/logbook.js`).
- **Riwayat LogBook** (`/logbook`; revisi UI 25 Des 2026, [lembar keputusan](keputusan/2026-12-25-revisi-ui-riwayat-logbook.md)):
  daftar dikelompokkan per hari kerja (judul hari menempel saat digulir; "Hari ini · …" / "Kemarin · …"). Tiap baris: inisial,
  nama customer (+ penanda kamera bila berfoto), **No. HP utuh** (tablet & desktop), topik edukasi, BA · toko (BA cukup toko),
  pil ringkas *n beli* / *n tester* / *n sample*, dan jam. Ketuk baris membuka **detail**: di layar ≥ 1280 px menempel di kanan
  daftar (awalnya daftar selebar halaman; halaman tetap bisa digulir, tombol × melebarkan daftar lagi); di HP/tablet sebagai laci.
  Inisial: huruf awal kata pertama & terakhir, satu kata = dua huruf ("OLINE" → OL), keterangan dalam kurung diabaikan.
  Detail: kartu *Follow up <tanggal>* + catatan, Customer (No. HP, gender · umur, tipe kulit & skincare bila diisi, kebutuhan
  kulit, wilayah), Topik edukasi, *Produk dibeli* / *Sample* / *Tester dicobakan* (jumlah baris), foto, dan kaki *Dicatat … ·
  Profil customer <kode>* (+ *Diubah Admin*). Filter: cari (nama, no. HP, topik, BA, nomor LogBook), **chip rentang tanggal**
  dengan pilihan cepat Hari ini / 7 / 14 / 30 hari / Bulan ini + tanggal bebas, Semua toko, Semua BA (TL/MR/Admin); di HP toko &
  BA di balik tombol *Filter*. Tautan *Reset* hanya bila filter bukan bawaan. Uji: `tools/tests/e2e/riwayat-logbook.js`.
- **Edit LogBook oleh Admin** (izin `logbook.edit`, migrasi 105, 24 Des 2026): tombol **Edit** di laci detail Riwayat LogBook membuka `/logbook/ubah/<id>` — semua isian bisa diperbaiki, **alasan wajib**, disimpan dalam satu transaksi (`Logbook_edit_model`):
  - **Tanggal / BA / toko** → LogBook pindah ke hari kerja BA × toko × tanggal itu (dibuat bila belum ada); hari kerja lama yang jadi kosong dihapus. Tanggal tidak boleh setelah hari ini.
  - **Produk dibeli & sample** → selisih dicatat di buku stok (sumber *LogBook*, catatan *Koreksi LogBook #id oleh Admin*); toko diganti = stok dikembalikan ke toko lama & dikurangi di toko baru. Tambahan yang melebihi stok ditolak seperti saat BA menyimpan. Harga produk dibeli yang sudah ada tetap harga saat dicatat; produk yang kini nonaktif boleh tetap bila sudah tercatat. Tester baru tidak boleh yang tercatat habis di toko itu.
  - **Nomor HP** → LogBook pindah ke customer pemilik nomor itu, atau customer baru (gender, tanggal lahir, tipe kulit & skincare disalin dari customer lama). Kunjungan & total belanja (customer dan per toko) dikoreksi, penanda *customer pertama* dihitung ulang; tanggal terakhir datang customer lama tidak dihitung mundur.
  - **Nama, alamat & kebutuhan kulit** hanya mengubah catatan LogBook ini; profil customer diubah di Data Customer.
  - **Follow up WA** dari LogBook ini ikut diperbarui (tanggal, catatan, produk, BA, customer) selama masih *direncanakan*; tanggal dikosongkan = dibatalkan; belum ada + tanggal diisi = dibuat (tanpa membatalkan follow up *lama tidak datang*). Yang sudah terkirim tidak diubah.
  - **Foto** bisa diganti atau dihapus; berkas lama dihapus setelah perubahan tersimpan.
  - **Riwayat perubahan** (`logbook_edits`): waktu, Admin, alasan, daftar isian *sebelum → sesudah*, dan salinan lengkap data sebelum diubah. Tanpa isian berubah → ditolak. Laci detail menampilkan *Diubah Admin* (`logbooks.diubah_pada`, `diubah_oleh`). Admin kota hanya bisa mengedit LogBook di wilayahnya.
- **Nama huruf besar** (fitur 7, migrasi 051): nama customer, nama pengguna (Pengguna & Role, Data Master BA) dan nama toko disimpan **HURUF BESAR** dengan spasi dirapikan (helper `nama_besar`) — dari LogBook, Analisis Kulit, ubah data customer, akun, dan Data Master. Kolom input menampilkan huruf besar saat mengetik (`uppercase`, keyboard HP huruf kapital). Migrasi 051 mengubah data lama (termasuk salinan nama customer di LogBook); data demo sengaja tidak diubah.
- Customer dikenali dari **nomor HP**, ditulis dengan cara apa pun: `0812-3456-7890`, `+62 812…`, `62812…`, atau tanpa angka 0 `812…` (nomor lengkap 9–12 digit) — semuanya dinormalkan ke `08…` (`normalize_hp()`; berlaku juga di pencarian Data Customer, Analisis Kulit & sinkron Jubelio); data customer lama terisi otomatis. **Kunci profil** (fitur 6, migrasi 050): nama, gender, tanggal lahir, detail alamat & wilayah yang **sudah terisi** tampil terkunci (tidak bisa diubah BA, penjelasan *"… terkunci — minta Admin memperbaikinya di Data Customer"*); kolom yang masih kosong boleh dilengkapi. Server memakai data tersimpan apa pun yang dikirim (`Customer_model::locked_input` → `Logbook::simpan`), termasuk untuk salinan nama/alamat di LogBook. **Tipe kulit, skincare sebelumnya & kebutuhan kulit** tetap bisa diperbarui tiap kunjungan. Mengganti ke nomor HP lain membuka kunci dan mengosongkan isian customer lama.
- **Kebutuhan kulit tidak diisi otomatis** (v16) karena bisa berubah tiap kunjungan: BA menanyakannya lagi; kebutuhan terakhir tampil sebagai referensi di bawah label. Disimpan **per kunjungan** (`logbooks.kebutuhan_kulit`, LogBook lama diisi dari profil customer oleh migrasi 016); profil customer menyimpan kebutuhan terakhir yang diisi (tidak terhapus bila kunjungan ini dikosongkan).
- **Riwayat customer (repeat)**: bila nomor HP sudah tercatat, kartu customer lama menampilkan kunjungan terakhir; tombol **Lihat riwayat** membuka lembar *Riwayat customer* (revisi UI 25 Des 2026; sebelumnya panel di samping/bawah form). Isinya (v16, ringkas): satu baris angka *kunjungan · total belanja · terakhir datang*; profil kulit (tipe kulit + kebutuhan terakhir & tanggalnya); **Sering dibeli** (maks. 3, tombol **Beli lagi** langsung menambah ke *Produk Dibeli* bila stoknya ada); dan kunjungan terakhir — 3 terlihat, 2 lagi lewat tombol *Tampilkan* — tiap kunjungan: tanggal · toko · nilai belanja, satu baris per jenis (Beli / Sample / Tester, warna sama dengan label jenis di aplikasi), lalu BA, kebutuhan saat itu, dan topik edukasi.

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

- **Foto bersama customer** (opsional, langkah 4 *Selesai*, migrasi 036 `logbooks.foto`): foto BA bersama customer untuk dokumentasi internal — **tanpa centang persetujuan** dan tidak dipublikasikan. Dikompres di browser (komponen `partials/photo_input` + `assets/js/photo-input.js`, sisi terpanjang ≤ 1600 px), lalu diperiksa & di-encode ulang ke WebP oleh `Photo_upload` di `uploads/logbook/<uuid>.webp`; foto dihapus lagi bila LogBook gagal disimpan. Tampil di **detail LogBook** (drawer, bisa dibuka ukuran penuh) dan penanda kamera di daftar Riwayat LogBook (Data Customer tidak lagi menampilkannya sejak revisi UI 17 Des 2026). File dibuka lewat `logbook/foto/<id>` dengan aturan yang sama seperti daftar Riwayat LogBook: BA hanya miliknya, TL/MR/Admin di wilayahnya; BA lain / di luar wilayah → 404, peran tanpa hak lihat LogBook (mis. PDC) → 403, tamu → 401 untuk gambar atau dialihkan ke login ([keputusan 19 Des 2026](keputusan/2026-12-19-akses-foto.md)). Semua foto unggahan dikirim `Cache-Control: private, no-cache` + ETag (browser wajib bertanya ulang, jawaban 304 tanpa isi) — kecuali foto produk yang tetap `immutable`; logout mengirim `Clear-Site-Data: "cache"`.
- Setelah menyimpan, "Customer berikutnya" mempertahankan provinsi & kota/kabupaten (biasanya customer dari daerah yang sama).
- **Data wilayah**: `application/data/wilayah.tsv` (Kepmendagri No 300.2.2-2138 Tahun 2025, sumber [cahyadsn/wilayah](https://github.com/cahyadsn/wilayah), lisensi MIT — lihat `application/data/WILAYAH_LICENSE.txt`), dimuat migrasi 012 ke tabel `wil_provinsi`, `wil_kabupaten`, `wil_kecamatan`. Endpoint dropdown: `wilayah/kabupaten/<kode provinsi>`, `wilayah/kecamatan/<kode kab/kota>`.
- Riwayat migrasi alamat: migrasi 011 mengganti pilihan kota (`kota_id`) dengan teks `alamat` (kini = detail alamat); migrasi 012 menambah kecamatan.

### Follow up WhatsApp Retail (migrasi 094; pemicu otomatis migrasi 096; pantau & pindah migrasi 098)

Keputusan 23 Des 2026 ([tahap 1](keputusan/2026-12-23-follow-up-retail.md), [tahap 2A — pemicu otomatis](keputusan/2026-12-23-follow-up-retail-otomatis.md),
[tahap 2B — menu Follow up & pindah BA nonaktif](keputusan/2026-12-23-follow-up-retail-pantau.md),
[revisi UI 25 Des 2026](keputusan/2026-12-25-revisi-ui-follow-up-retail.md)).

- **Menu Utama → Follow up WA** (`/follow-up`; BA izin `followup.manage`), lencana = follow up
  jatuh tempo milik BA. Tab *Jatuh tempo* · *Terjadwal* · *Menunggu hasil* · *Selesai*.
- **Dari LogBook**: tanggal follow-up yang diisi menjadi follow up milik BA kunjungan itu, dengan template bersama/pribadi yang
  cocok (beli → *setelah membeli*, sample saja → *setelah sample*, selain itu *umum*), `{produk}` = barang dibeli (atau sample),
  catatan follow-up ikut. **Manual**: tombol *Follow up WA* di profil customer (konteks = LogBook terakhir customer itu).
- **Tampilan BA** (revisi UI 25 Des 2026): *Follow up WhatsApp* — daftar di kiri (pil *Perlu dikirim* · *Terjadwal* · *Menunggu
  hasil* · *Selesai*), **panel pesan** di kanan (≥ 1280 px menempel, follow up pertama langsung terbuka; di bawahnya laci lewat
  *Lihat pesan & kirim*). Panel: pil status (*Terlambat n hari* / *Hari ini* / tanggal), nomor, *Otomatis · …* / *Manual*, toko &
  kunjungan, catatan; pilih template → pesan dirangkai dan **bisa diubah**, *Buka WhatsApp* · *Tandai terkirim* (aktif bila pesan
  terisi tanpa `{variabel}` tersisa; draf disimpan di perangkat) / *Dibalas* / *Membeli*; menu ⋯ *Ubah rencana* · *Lihat profil
  customer* · *Minta tidak dihubungi* · *Batalkan follow up*.
- **Pesan**: variabel `{nama}`, `{produk}`, `{toko}`, `{tanggal_kunjungan}`, `{nama_ba}` (= username BA pemilik, atau nama depannya bila username kosong — migrasi 112).
  Pesan dari LogBook dirangkai dari template saat ditampilkan, dan dikunci saat ditandai terkirim (isi kotak pesan di panel bila
  diubah BA — divalidasi ulang di server).
- **Pemilik** = BA yang melayani; tetap miliknya walau pindah toko. Hanya pemilik yang bisa mengubah (BA lain → 404).
  **Pemantau** (Admin, TL, Manager Retail — izin `followup.view_all`) membuka menu *Follow up* bertab **Ringkasan** (`/follow-up/pantau`)
  · **Daftar** (`/follow-up`, filter BA & toko, wilayah masing-masing, tanpa tombol aksi, *Belum dikirim BA* + *Lihat pesan*) ·
  **Template WA** · **Aturan otomatis** (dua terakhir hanya Admin); BA nonaktif ditandai *BA nonaktif*.
- **Template WA** (`/follow-up/template`): BA — *Template saya* (tambah, ubah, hapus; dipilih lebih dulu) di panel kanan dengan chip
  *Sisipkan data customer* & *Pratinjau*, plus *Template bersama* (*Salin & ubah*). Admin — tab *Template WA*: template bersama
  2 kolom (tambah, ubah, nonaktifkan), `{variabel}` disorot, centang *Tampilkan contoh isi* (customer contoh fiktif).
- **Peringatan sudah disapa**: tim Primaderma Center atau BA lain mengirim WhatsApp ke customer itu dalam 7 hari terakhir.
- **Jangan dihubungi** bersama PDC: dicatat dari kartu follow up; follow up terbuka BA itu dibatalkan, follow up baru tidak
  dibuat, profil menampilkan *Jangan dihubungi*.
- **Dashboard BA**: kartu *Follow up hari ini* (jatuh tempo + terlambat) menggantikan *Follow-up Mendatang*.
- Saat migrasi 094: tanggal follow-up LogBook mulai hari itu dipindahkan menjadi follow up.
- **Follow up otomatis** (migrasi 096, `models/Retail_followup_auto_model.php`): langsung menjadi follow up *direncanakan*
  (`sumber`, `otomatis_kunci` unik, `dibuat_oleh` kosong = "Dibuat sistem"), memakai template dengan jenis yang sama (pribadi BA
  dulu, lalu bersama, lalu *umum*):
  - **Setelah sample** — LogBook berisi sample tanpa pembelian, rencana = kunjungan + 3 hari; **Setelah membeli** — LogBook
    dengan pembelian, + 14 hari; pemilik = BA kunjungan; `{produk}` dari LogBook itu. LogBook yang sudah punya follow up dari
    isian tanggal dilewati.
  - **Lama tidak datang** — kunjungan LogBook terakhir customer 60 hari lalu; **Ulang tahun** — tepat di hari H (`tanggal_lahir`;
    29 Feb → 28 Feb); pemilik = BA LogBook terakhir customer. Kunjungan baru membatalkan follow up *lama* yang belum terkirim.
  - Hanya pemicu yang jatuh dalam **7 hari terakhir**. BA pemilik nonaktif → BA penggantinya di toko itu (tahap 2B); tidak
    dibuat bila belum ada pengganti, customer *jangan dihubungi*,
    nomor bukan nomor WhatsApp, atau (selain ulang tahun) customer masih punya follow up *direncanakan* milik BA yang sama.
  - Dijalankan sekali sehari: `Cron::harian` (tugas `follow_up_retail`), atau halaman pertama yang dibuka BA hari itu (lencana
    menu, `app_settings` `retail_fu_terakhir`), dan setiap Admin menyimpan pengaturan.
  - **Pengaturan** di tab *Aturan otomatis* (`/follow-up/aturan`, Admin, izin `followup.template`; sebelum 25 Des di Template WA): aktif & jumlah hari per pemicu (1–365; ulang tahun hanya
    aktif/nonaktif) — `app_settings` `retail_fu_sample|pembelian|lama|ultah` (kosong = nonaktif). BA melihat ringkasannya.
  - Kartu follow up & Beranda BA menandai *Otomatis · Setelah sample / Setelah membeli / Lama tidak datang / Ulang tahun*;
    jenis template baru *Lama tidak datang* & *Ulang tahun* (template bersama awal *Lama tidak berkunjung*, *Selamat ulang tahun*).
- **Menu Riwayat & Laporan → Follow up** (`/follow-up/pantau`, migrasi 098; TL = toko di kotanya, Manager Retail = kota tanpa
  TL, Admin = semua; tab *Ringkasan*): pilihan bulan (13 bulan) & toko; kartu angka *Jatuh tempo* (+ terjadwal), *Terkirim n dari
  m* (belum dikirim, terlambat, tepat waktu = paling lambat H+1), *Dibalas*, *Membeli lagi* + *Cara menghitung*; lalu tabel **Per
  BA** — satu baris per BA × toko (Tanpa toko hanya Admin): belum dikirim (+ "terlambat n hari" / "jatuh tempo hari ini"),
  terkirim *n dari m*, dibalas, membeli, terjadwal + panah ke daftar BA itu di toko itu; urut dari belum dikirim terbanyak. Dasar = follow up
  bertanggal rencana di bulan itu yang sudah jatuh tempo; terkirim ÷ jatuh tempo, dibalas & membeli ÷ terkirim
  (`models/Retail_followup_report_model.php`).
- **Pindahkan follow up** (`/follow-up/pindah`, Admin izin `followup.handover`; lencana menu = BA nonaktif yang masih punya follow
  up terbuka): pilih BA nonaktif → per toko pilih BA pengganti (usulan = BA aktif toko itu) atau lewati. Follow up terbuka di toko
  itu pindah (`dipindah_dari`, kartu *Dipindahkan dari …*); riwayat di `retail_followup_handovers` sekaligus menjadi pengganti
  untuk pemicu otomatis berikutnya (`models/Retail_followup_handover_model.php`).

## 6. Target & KPI

Menu **Target & KPI** (permission `target.manage`, default TL & Admin) untuk mengisi target **bulanan per BA** — setiap BA boleh punya target berbeda. Tabel: `kpi_targets` (satu baris per periode × BA).

- **Target per toko ditiadakan** (migrasi 057, 20 Nov 2026): selama ini hanya bisa diisi di halaman ini dan tidak dipakai dashboard, Performa BA, maupun "Perlu perhatian". Tab *Per Toko* dihapus, baris target toko yang sudah ada **dihapus**, kolom `store_id` / `scope_key` dibuang (`ba_id` wajib, unik per periode). Tautan lama `target?tab=toko` menampilkan daftar BA.

| KPI | Realisasi dihitung dari |
|---|---|
| **Data konsumen** (migrasi 028) | customer **unik** per bulan = **baru** + **loyal** (lihat di bawah) |
| Unit terjual | qty produk dibeli di LogBook |
| Nilai penjualan (Rp) | Σ qty × harga produk dibeli di LogBook |
| Konversi data konsumen (%) | % data konsumen bulan itu yang membeli (customer baru yang membeli + loyal) |

- **Data konsumen** (permintaan Manager Retail, target mis. 90/BA/bulan): customer baru makin sulit dicari dari bulan ke bulan, maka customer lama yang setia ikut menutup target — tetapi hanya bila membeli **lagi**. Rumus tunggal `Target_model::consumers()` (dipakai Target & KPI, dashboard BA, Performa BA):
  - **Baru**: LogBook pertama customer itu di aplikasi tercatat di toko/BA ini bulan ini — dengan atau tanpa pembelian;
  - **Loyal** (sejak migrasi 043): bulan ini **membeli untuk ke-2 kali atau lebih** dibanding **seluruh riwayatnya** (pembelian sebelumnya kapan pun, oleh BA/toko mana pun — mis. beli Januari, beli lagi Agustus → loyal di Agustus) di toko/BA ini (`Target_model::SQL_BOUGHT_BEFORE`);
  - customer lama yang tidak membeli, atau baru membeli untuk pertama kalinya, tidak dihitung; setiap customer dihitung **1× per bulan** walau dicatat berkali-kali.
  - Dashboard BA, Target & KPI, dan Performa BA menampilkan rincian *x baru · y loyal*; form LogBook menjelaskan aturannya saat nomor HP dikenali. "Perlu perhatian" ikut memantau target data konsumen yang tertinggal.
  - Migrasi 028 memindahkan target "Customer dilayani" bulan berjalan & seterusnya ke "Data konsumen"; **migrasi 043** menghapus KPI "Customer dilayani" dari Target & KPI dan memindahkan sisa target lamanya (bulan sebelumnya) ke "Data konsumen" bila masih kosong (kolom `kpi_targets.logbook` tidak dipakai lagi).
  - Kecepatan (migrasi 029): saat LogBook disimpan, `logbooks.pertama` (LogBook pertama customer) & `logbooks.membeli` (ada produk Jual) ikut dicatat, dibaca lewat indeks covering — hitungan ±15× lebih cepat. Aman karena LogBook tidak pernah diubah/dihapus; data yang dimasukkan langsung ke database (mis. data demo) harus memanggil `Logbook_model::refresh_summaries()` (migrasi 031 menambah ringkasan item & tanggal).
- Kolom kosong = tidak ada target untuk KPI itu; mengosongkan semua kolom menghapus target BA tersebut.
- **Tampilan** (revisi UI 26 Des 2026, [lembar keputusan](keputusan/2026-12-26-revisi-ui-target.md); `Target_presenter`):
  - **Ber-target**: kartu *Waktu berjalan* + total tim per **KPI dipakai** (KPI yang punya target untuk minimal satu BA; total hanya dari BA bertarget KPI itu), lalu *Capaian per BA* — bar dengan garis waktu berjalan (kiri garis = tertinggal) dan status *Sesuai jalur / Sedikit tertinggal / Tertinggal* (aturan sama dengan Performa BA). Di HP: tab KPI.
  - **Tanpa target**: ajakan *Atur target* + **Salin dari bulan lalu** (hanya untuk BA yang belum punya target) dan realisasi keempat KPI.
  - **Atur target** (`/target/atur`): pilih KPI yang dipakai bulan ini (melepas KPI = mengosongkan KPI itu untuk semua BA), **Isi semua** per KPI, *Real sekarang* di tiap isian, hitungan perubahan, peringatan bila bulan berjalan sudah lewat hari ke-7. Simpan kembali ke Target & KPI. Subjudul mencatat siapa yang terakhir mengubah dan kapan.
- Target nilai penjualan diisi dalam Rupiah; titik ribuan boleh dipakai (`12.500.000`).

### Harga jual & nilai penjualan

- **HNA = harga jual.** Di aplikasi diberi label "HNA (harga jual)"; kolom database tetap `harga` (tidak perlu migrasi data).
- Harga jual diisi di **Master Data → Produk** dan **wajib untuk produk Jual** (Tester/Sample tidak berharga). Form LogBook menampilkan harga dan total *Nilai belanja*.
- Saat LogBook disimpan, harga produk dibeli **disalin** ke `logbook_items.harga_satuan`, sehingga perubahan harga berikutnya tidak mengubah penjualan yang sudah tercatat.
- Data lama (sebelum migrasi 008) belum punya salinan harga; nilainya dihitung memakai harga produk saat ini. Produk Jual yang harganya belum diisi dihitung Rp 0 dan ditandai *Belum diisi* di master produk.
- Nilai penjualan tampil di Target & KPI, dashboard BA, Performa BA, dan Laporan Penjualan (termasuk ekspor Excel).
- BA (permission `target.view_own`) melihat target & pencapaiannya sendiri di dashboard.

## 7. Performa BA

Menu **Performa BA** (permission `performa.view`, default TL & Admin) untuk memonitor setiap Beauty Advisor per bulan.

- **Revisi UI 25 Des 2026** ([lembar keputusan](keputusan/2026-12-25-revisi-ui-performa-ba.md)): tab urutan **Capaian target · Nilai penjualan · Data konsumen · Konversi** (`?urut=`), ringkasan satu baris (*Rata-rata tim x% dari target · n BA sesuai jalur · n sedikit tertinggal · n tertinggal*), **podium 3 teratas**, dan daftar peringkat dengan bar (tanpa lingkaran inisial nama sejak 26 Des 2026 — juga di rapor & detail BA), **garis waktu berjalan**, dan pil status (`libraries/Performance_presenter.php`).
- **Status laju**: *Sesuai jalur* (pencapaian ≥ waktu berjalan), *Sedikit tertinggal* (kurang ≤ 20 poin, `Performance_model::PACE_TOLERANCE`), *Tertinggal*; konversi dibanding 100% targetnya; tanpa target → *Tanpa target*. Menggantikan kotak *Perlu perhatian* dan empat kartu ringkasan tim.
- **Rapor BA** (`GET performa/rapor/<id>`, partial `performa/_rapor.php`): ketuk BA → desktop menempel di kanan (peringkat 1 / `?ba=` langsung tampil, bisa ditutup), HP lembar bawah. Isi: peringkat di tab aktif, cincin capaian target + kalimat laju (*Perlu n data konsumen lagi dalam d hari*), ubin data konsumen / nilai penjualan / unit terjual / konversi (+ % target), **data konsumen per minggu** (Mg 1–4, `Performance_model::weekly_consumers`), tautan Riwayat LogBook, Follow up, detail lengkap.
- Customer dilayani & konversi customer dilayani tidak tampil di halaman peringkat; tetap di detail BA dan ekspor Excel (dihitung seperti di bawah).
- **Customer dilayani** = jumlah **orang berbeda** yang pernah dilayani BA itu sejak awal **sampai akhir bulan yang dipilih** (bulan berjalan = sepanjang waktu; `Performance_model::_served`) + berapa di antaranya pernah membeli darinya; bukan KPI bertarget. Jumlah entri LogBook per bulan tampil sebagai **kunjungan** (grafik harian, tabel per toko, "kunjungan berisi pembelian").
- **Dua konversi** (detail BA & ekspor; tab *Konversi* di peringkat memakai konversi data konsumen), masing-masing dengan **naik/turun (poin) dibanding bulan sebelumnya** agar terlihat meningkat atau stagnan (`trend_poin()`):
  - **Konversi data konsumen** = % data konsumen bulan itu yang membeli — juga KPI bertarget di Target & KPI. Karena customer loyal pasti membeli, angka ini terutama digerakkan oleh customer **baru** yang membeli;
  - **Konversi customer dilayani** = % customer dilayani (kumulatif) yang pernah membeli. Karena kumulatif, buka bulan-bulan sebelumnya untuk melihat trennya.
- **Detail per BA**: KPI vs target, grafik kunjungan customer harian, performa per toko, produk terlaris & sample terpakai.
- **Ekspor Excel** (butuh `laporan.export`).

### Laporan Penjualan (revisi UI 25 Des 2026 — tanpa migrasi)
- `/laporan/penjualan` (izin `laporan.penjualan`; [lembar keputusan](keputusan/2026-12-25-revisi-ui-laporan-penjualan.md)), sumber:
  transaksi yang dicatat BA di LogBook. Saringan berlabel **Periode** — sejak 28 Des 2026 tombol rentang tanggal yang sama dengan
  Riwayat LogBook (`views/partials/date_range.php`): pilihan cepat Hari ini · 7 · 14 · 30 hari · Bulan ini, atau Dari–Sampai +
  Terapkan (maks. 366 hari, paling lambat hari ini, `Sales_presenter::period`; bawaan 7 hari; tautan lama `?periode=90` tetap jalan)
  · **Kota** (disembunyikan bila wilayah satu kota) · **Toko** (toko aktif saja sejak 28 Des 2026) · **BA** (BA nonaktif berlabel *(nonaktif)*); di HP hanya Periode +
  tombol **Toko & BA**. Aksi **Cetak** (`window.print()`; menu, saringan & tombol tidak ikut tercetak, diganti satu baris
  keterangan saringan) dan **Ekspor Excel**.
- **Ringkasan 4 angka**: Omzet · Transaksi (LogBook membeli) · Unit terjual · Rata-rata per transaksi, masing-masing dengan angka
  periode sebelumnya yang sama panjang ("11–17 Des: Rp 51 rb", `Sales_presenter::previous`).
- **Tab** (`?tab=`, berangka): **Harian** — satu baris per tanggal (lama → baru): transaksi, unit, omzet, batang omzet per hari,
  kumulatif; hari tanpa penjualan diredupkan, hari ini ditandai *hari ini, berjalan*; kaki *Total n hari · x dari n hari ada
  penjualan*. **Per produk** — urut omzet: unit, transaksi, omzet, porsi omzet (batang + %); baris *n dari m produk jual tidak
  terjual pada periode ini · Lihat daftar* (produk jual aktif); nama produk menautkan ke Analitik produk (rentang, kota & toko
  sama, bila memegang `performa.view`). **Transaksi** — 200 transaksi terbaru (`Laporan::TRX_LIMIT`; sisanya lewat ekspor):
  tanggal & jam, customer & jumlah produk, toko, BA, tautan **LogBook #id** (Riwayat LogBook hari, toko & BA yang sama), unit,
  omzet; klik baris membuka produk yang dibeli (unit & subtotal).
- **Ekspor Excel mengikuti tab aktif** dan saringan: Harian (tanggal, transaksi, unit, omzet, kumulatif + total), Per produk (no.,
  kode, produk, unit, transaksi, omzet, porsi + total), Transaksi (satu baris per produk per transaksi — semua transaksi, bukan
  hanya 200; urutan kolom sejak 28 Des 2026: Tanggal, Waktu (teks JJ:MM — "19.30" terbaca angka 19,3 di Excel), No. Order (= nomor LogBook), Kode Barang, Nama Barang, Qty,
  Harga Jual, Nilai (Qty × Harga Jual), lalu Toko, BA, Customer).
- **Manager Retail** (migrasi 121, 28 Des 2026): menu & halaman Laporan Penjualan nasional + Ekspor Excel. Izin `laporan.export`
  berlaku global, jadi MR kini juga bisa mengekspor LogBook, Performa, Permohonan, Kunjungan TL, Analitik & Data Customer.
- Dihapus dari halaman: tabel per BA (lihat Performa BA), Sample terpakai, ubin sample/tester/customer unik/konversi (lihat
  Analitik → Sample & tester), dan grafik unit harian.
- HP: tabel yang sama dengan kolom ringkas (batang pindah ke bawah tanggal / nama produk; tanggal, toko & BA transaksi digabung
  di bawah nama customer). Kode: `Laporan.php`, `Report_model::sales_*`, `libraries/Sales_presenter.php`,
  `views/laporan/penjualan.php` + `_penjualan_{harian,produk,transaksi}.php`, `assets/js/laporan-penjualan.js`; uji
  `tools/tests/e2e/laporan-penjualan.js`.

### Analitik Retail (Tahap A: Produk — tanpa migrasi · Tahap B: Sample & tester — migrasi 107 · Tahap C: Toko & wilayah — tanpa migrasi · Tahap D–G — migrasi 109)

Keputusan 24 Des 2026 ([lembar keputusan](keputusan/2026-12-24-analitik-retail.md)): menu **Analitik** di bagian *Kinerja*
setelah *Target & KPI* (`/analitik`, `controllers/Analitik.php`, `models/Retail_product_analytics_model.php`), izin
`performa.view` (TL, Manager Retail, Admin) dalam wilayah akun (TL = kotanya, MR = nasional). Sumber = produk dibeli di LogBook
(`logbook_items` jenis *Purchase*) toko Retail — **bukan penjualan kasir toko**. Nilai = qty × harga saat dicatat (rumus Target &
KPI / Laporan Penjualan); tanggal = hari kerja (`visits.tanggal`).

- **Periode** sama dengan Analitik PDC (`libraries/Sales_period.php`, partial `views/partials/period.php`; dibanding periode
  sebelumnya yang sama panjang). **Saringan** kota (bila wilayah > 1 kota), retailer, toko (`libraries/Retail_area_filter.php`;
  id di luar wilayah diabaikan), ikut ke detail, Kembali & ekspor.
- **Ringkasan**: unit terjual, nilai penjualan, jenis produk terjual, kunjungan membeli (+ rata-rata nilai per kunjungan).
- **Semua produk** (urut *Nilai* / *Unit* tanpa muat ulang sejak 26 Des 2026 — `assets/js/analitik-urut.js`, kolom vs periode lalu ikut): unit, nilai, kontribusi, kunjungan & pembeli, **toko** (dijual di n dari m toko aktif),
  vs periode lalu, **beli ulang** = % pembeli periode ini yang membeli produk itu di ≥ 2 hari berbeda (sejak awal data, saringan
  sama) + jeda rata-rata; penyebut < 5 pembeli ditandai *data sedikit*.
- **Produk yang melambat** (periode lalu ≥ 5 pcs, turun ≥ 50%) dan **Sering dibeli bersama** (pasangan dalam satu LogBook,
  minimal 3 kunjungan).
- **Detail produk** (`/analitik/produk/<id>`, hanya produk Jual): angka utama, grafik unit & nilai per hari/bulan
  (`views/partials/bar_chart.php`), per kota, 10 toko teratas, per BA, **profil pembeli** (gender, usia, tipe kulit, kebutuhan
  kulit terbanyak), produk pendamping, **sample sebelum membeli** (sample yang diterima ≤ 30 hari sebelum pembelian pertama produk
  ini, dari customer yang pertama kali membeli di periode).
- **Ekspor Excel** tabel Semua produk (`/analitik/ekspor`, izin `laporan.export`, tercatat di Log Ekspor).
- *Laporan Penjualan* → tab **Per produk** menautkan tiap produk ke detail Analitik dengan rentang tanggal, kota & toko yang
  sama (bila memegang `performa.view`).
- Uji: `tools/tests/e2e/analitik-retail.js`, unit `tools/tests/unit/analitik_retail.php`.

**Tahap B — Sample & tester** (migrasi 107; tab *Sample & tester* `/analitik/sample` di samping *Produk*, `Analitik::sample`,
`models/Retail_sample_analytics_model.php`, periode & saringan sama). **Pemberian** = LogBook berisi item *Sample*; **membeli ≤ 30
hari** = customer yang sama membeli di LogBook toko Retail mana pun pada hari itu s.d. 30 hari sesudahnya, hanya dihitung dari
pemberian yang sudah lewat 30 hari (sisanya *masih berjalan*).

- **Ringkasan**: pcs sample terpakai (kunjungan & customer), langsung membeli %, membeli ≤ 30 hari %, pcs sample per 1 pembeli.
- **Pembanding**: % langsung membeli pada kunjungan dengan sample vs kunjungan **tanpa sample & tester**, per customer baru / lama.
- **Per produk sample**: pcs & pemberian, langsung %, ≤ 30 hari %, pcs per pembeli, **% membeli produk aslinya**, 3 produk Jual
  yang paling sering dibeli ≤ 30 hari sesudahnya.
- **Per BA** & **per toko** (10 teratas): paling boros dulu (matang tanpa pembeli, lalu pcs per pembeli terbesar).
- **Tester**: % langsung membeli kunjungan bertester vs tanpa tester; per produk tester (+ % membeli produk aslinya di kunjungan itu).
- **Stok sample per toko**: masuk di periode (penerimaan surat — `stock_movements` *Penambahan Manual*), terpakai di LogBook, selisih,
  sisa stok sekarang; selisih terbesar dulu.
- **Data Master → Produk**: isian baru **Produk Jual aslinya** (`products.produk_jual_id`, migrasi 107) untuk Sample & Tester; hanya
  produk Jual yang bisa dipilih, produk Jual tidak menyimpan tautan. Halaman Sample menampilkan jumlah sample / tester aktif yang
  belum ditautkan (tautan ke Data Master bagi pemegang `master.produk`).
- Uji: `tools/tests/e2e/analitik-retail-sample.js`, unit `tools/tests/unit/analitik_retail.php`.

**Tahap C — Toko & wilayah** (tanpa migrasi; sejak PR 8A bagian tab *Toko & tim* `/analitik/laporan/tim`, dulu `/analitik/toko`; `models/Retail_store_analytics_model.php`,
periode & saringan sama). Dihitung dari ringkasan per LogBook (`logbooks.pertama`, `membeli`, `nilai`, `sample`). *Hari kerja* = hari
BA di toko yang berisi LogBook; *konversi* = kunjungan yang membeli ÷ kunjungan (penyebut < 5 bertanda *data sedikit*).

- **Ringkasan**: toko aktif (+ jumlah sepi & menurun), kunjungan & kunjungan per hari kerja, konversi & customer baru, nilai (+ rata-rata
  per toko aktif).
- **Perlu perhatian**: **Menurun** = nilai turun ≥ 30% dari periode lalu yang ≥ 5 kunjungan; **Sepi** = toko aktif (punya BA aktif)
  tanpa LogBook di periode. (Kartu *Tanpa BA* dihapus 26 Des 2026.)
- **Semua toko** (urut *Nilai* / *Kunjungan* tanpa muat ulang — `assets/js/analitik-urut.js`, `?urut=` & tautan ekspor ikut; toko aktif + toko nonaktif yang masih punya LogBook): kunjungan & hari kerja, customer
  baru, konversi, nilai vs periode lalu, nilai per kunjungan, pcs sample, tanda Menurun / Sepi / Nonaktif. **Ekspor Excel**
  (`/analitik/ekspor_toko`, izin `laporan.export`, Log Ekspor *Analitik toko Retail*).
- **Per kota** (Per retailer dihapus 26 Des 2026): toko aktif, kunjungan, customer baru, konversi, nilai & nilai per toko aktif.
- **Detail toko** (`/analitik/toko/<id>`, hanya toko Retail di wilayah akun — selain itu 404): angka utama vs periode lalu, grafik
  kunjungan & nilai, **BA** (yang ditugaskan + yang mencatat LogBook, kontribusi nilai), **produk terlaris** (tautan ke detail produk
  toko ini), **peluang produk** (10 terlaris di kota toko yang belum terjual di toko ini), **asal customer** (kecamatan di data
  customer: kab/kota sama vs luar — dicocokkan lewat nama "Kabupaten/Kota <kota>" seperti migrasi 016 — 10 kecamatan terbanyak,
  customer tanpa kecamatan dihitung terpisah).
- Uji: `tools/tests/e2e/analitik-retail-toko.js`, unit `tools/tests/unit/analitik_retail.php`.

**Tahap D–G — Pelanggan, Produktivitas BA, Follow up, Stok** (migrasi 109, [keputusan 25 Des 2026](keputusan/2026-12-25-analitik-retail-lanjutan.md);
periode & saringan wilayah sama dengan tahap A–C; tab Analitik menjadi tujuh).

- **Pelanggan** (`/analitik/pelanggan`, `models/Retail_customer_analytics_model.php`): customer dilayani / baru / kembali (vs periode
  lalu); **kohort 12 bulan** — customer yang kunjungan *pertama*-nya di Retail jatuh di toko dalam saringan → % *datang lagi* ≤ 30/60/90
  hari (toko Retail mana pun) + % yang *membeli* di kunjungan berikutnya, hanya dari customer yang jendelanya sudah lewat; **baru /
  kembali / loyal** per bulan (loyal = ≥ 3 hari datang); **profil pembeli × produk** (gender, usia, tipe kulit, kebutuhan → 3 produk
  teratas); **belanja di > 1 toko** (pasangan toko & daftar customer); **Ajak kembali** — cari customer yang datang di periode,
  dipersempit produk dibeli, tidak datang ≥ 30/60/90 hari, baru sekali datang, gender, usia, tipe kulit (`libraries/Retail_customer_filter.php`).
- **Buat follow up** dari hasil Ajak kembali (`/analitik/follow-up/buat`, `Analitik_follow_up`, `models/Retail_followup_campaign_model.php`,
  izin `followup.analitik` — Admin, Manager Retail, TL): satu follow up *direncanakan* per customer (sumber `analitik`, label *Dari
  Analitik* di kartu BA), milik BA aktif yang terakhir mencatat LogBook-nya (BA nonaktif → penggantinya di toko itu), konteks pesan =
  LogBook terakhir; template bersama aktif (bawaan *Lama tidak datang*), pesan dirangkai saat dibuka BA. Dilewati: meminta tidak
  dihubungi, nomor tidak sah, tanpa BA aktif, (bawaan) masih punya follow up terbuka. Maks. 300 sekali buat, satu transaksi.
- **Produktivitas BA** (sejak PR 8A di tab *Toko & tim*, dulu `/analitik/produktivitas`; `models/Retail_ba_analytics_model.php`): peta panas hari × jam kunjungan, selalu jam
  07–22 (+ konversi per sel, hari & jam paling ramai; kunjungan di luar rentang hanya disebut jumlahnya); **topik
  edukasi → pembelian** (topik dipecah per koma, huruf & spasi disamakan; % membeli dibanding rata-rata semua kunjungan).
- **Follow up** (sejak PR 8B bagian tab *Follow up & kampanye* `/analitik/laporan/follow-up`, dulu `/analitik/follow-up`; `models/Retail_followup_analytics_model.php`): follow up Retail yang *terkirim* di periode
  (toko follow up dalam saringan); **kembali membeli ≤ 14 hari** = LogBook membeli customer itu di toko Retail mana pun, dicatat setelah
  pesan terkirim, tanggal kunjungan ≤ 14 hari kemudian (nilai dijumlahkan; hanya follow up yang 14 harinya sudah lewat); status yang
  ditandai BA (dibalas, membeli); per pemicu & per BA.
- **Stok** (`/analitik/stok`, `models/Retail_stock_analytics_model.php`): kecepatan keluar lewat LogBook per hari → **sisa hari** stok,
  *hampir habis* (≤ 14 hari, termasuk stok 0 yang masih laku); ringkasan per toko; **stok tidak bergerak** (bukan tester, tanpa keluar
  60 hari dan sudah tercatat ≥ 60 hari); **lama permohonan** (dibuat → diputuskan → diterima, per toko; disetujui belum diterima > 7 hari).
- Uji: `tools/tests/e2e/analitik-retail-lanjutan.js`, unit `tools/tests/unit/analitik_retail_lanjutan.php`.
- **Dirapikan 26 Des 2026** ([keputusan](keputusan/2026-12-26-analitik-retail-rapikan.md), tanpa migrasi): Toko tanpa kartu Tanpa BA &
  Per retailer, urut tanpa muat ulang; Stok tanpa pola selisih opname; Produktivitas BA tanpa hadir × LogBook, peta jam 07–22.
- **Revisi UI tab Stok 28 Des 2026** (dari rancangan pengguna, tanpa migrasi):
  - kalimat ringkasan: *N produk di N toko akan habis dalam 14 hari, N sudah habis*, jenis terbanyak bila > separuh (*Sebagian besar
    adalah sample (N dari N)*), nilai stok semua toko; di kanan *stok per hari ini · kecepatan N hari terakhir*;
  - angka: Hampir habis (*N sudah habis*), Stok tidak bergerak (*Rp …*), Permohonan barang (*N ditolak · N belum diterima*), Kiriman tertahan;
  - *Hampir habis* dengan saringan jenis **Semua · Produk jual · Sample · Tester** (`?jenis=`, hanya jenis yang ada; angka di atas
    tetap semua jenis), batang sisa hari skala 14 hari, *Stok · keluar* (pcs, per hari);
  - *Per toko*: urut barang keluar terbanyak, kolom Keluar · Habis · Hampir · Nilai stok + baris **Total**; mulai layar 1440 px
    berdampingan (dua kolom sama lebar) dengan Hampir habis;
  - *Permohonan barang*: tahap Dibuat → Diputuskan → Diterima (rata-rata hari per tahap, garis putus bila belum ada data), total
    dibuat → diterima, daftar per toko (surat · ditolak · belum diterima; tabel per kota dihapus) dan kiriman tertahan > 7 hari;
  - **Ekspor Excel** (`/analitik/ekspor_stok`, izin `laporan.export`, keputusan pengguna): satu baris per toko × produk — toko, kota,
    produk, jenis, stok, keluar di periode, keluar per hari, sisa hari, nilai stok; periode & saringan wilayah sama dengan halaman.

### Analitik gabungan — Laporan (migrasi 117, PR 1 dari 8)

Keputusan 27 Des 2026 ([lembar keputusan](keputusan/2026-12-27-analitik-gabungan.md)): tab pertama Analitik = **Laporan** gabungan
Retail (LogBook BA) + Primaderma Center (kasir Jubelio) + Online (Shopee & Tokopedia), kanal menurut izin `analitik.retail`,
`analitik.pdc`, `analitik.online` (migrasi 117: Admin & Manager Retail semua, TL Retail kotanya, Supervisor & Admin PDC PDC + Online).
Sejak migrasi 122 (28 Des 2026) Manager Retail hanya Retail nasional; pilihan *Berlaku untuk* penanda dibatasi ke Semua kanal + grup
kanal yang boleh dilihat (MR: Semua & Offline), server menolak yang lain (`Online_marker_model::invalid`).

- Satu halaman dua alamat (`controllers/Analitik_laporan.php`): `/analitik/laporan` (tab Analitik Retail) dan `/pdc/analitik/laporan`
  (tab Analitik PDC); akun tanpa tab unit itu dialihkan ke alamat lainnya. Menu Analitik kedua unit membuka Laporan.
- Bilah kanal `?kanal=` (`libraries/Sales_channel.php`): Semua · Offline · Online, sub-kanal Retail · PDC / Shopee · Tokopedia; grup
  satu kanal memakai nama kanalnya (Admin PDC: Semua · Primaderma Center · Online); TL tanpa bilah. Kanal tak diizinkan diabaikan.
- Angka (`models/Sales_channel_model.php`): kalimat ringkasan, Barang terjual, Pembeli (unik lintas kanal: Data Customer + tautan
  online), *Omzet langsung* (PDC + Online) dan *Penjualan Retail* (harga jual di toko) **tidak dijumlah**; ubin Pesanan bila hanya
  satu jenis nilai. Porsi kanal (≥ 2 kanal) dan tren 6 bulan bertumpuk; bulan berjalan dipudarkan. Definisi: lembar keputusan §4.
- Uji: `tools/tests/e2e/analitik-laporan.js`, unit `tools/tests/unit/sales_channel.php`.

### Analitik gabungan — Penanda berkanal & dampaknya (migrasi 118, PR 2A)

- Penanda (`online_markers`) kini **berlaku untuk** Semua kanal / Offline / Online (`berlaku`; penanda lama = Online). Tambah & hapus
  `POST analitik/laporan/penanda` · `hapus_penanda` (izin `analitik.penanda`: Admin & Manager Retail), dari Laporan Analitik maupun
  Laporan Pembeli Online.
- Laporan Analitik (izin `analitik.dampak`: Admin, Manager Retail, Supervisor PDC, TL): kartu Penanda + grafik
  *Apa yang terjadi setelah …?* (`pdc/_online_banding.php`, sama dengan Laporan Pembeli Online). Pesanan per hari dari kanal terpilih
  yang terkena penanda (`Sales_channel::scope`): Retail & PDC lewat `Sales_channel_model::daily`, Online pesanan Selesai + berjalan.
  Batang bertumpuk Offline / Online, rincian per grup; omzet disembunyikan bila Retail ikut. TL: penanda Semua & Offline, dihitung
  dari toko kotanya.
- Admin PDC (tanpa `analitik.dampak`): tanpa kartu dampak — di Laporan Analitik tanpa kartu Penanda, di Laporan Pembeli Online
  daftar penanda tetap terlihat tanpa *Lihat dampak*.

### Analitik gabungan — Yang perlu diperhatikan & pelanggan lama (PR 2B, tanpa migrasi)

- Kartu **Yang perlu diperhatikan** (`analitik/_laporan_perhatian.php`, semua peran yang membuka Laporan; di sebelah kartu Penanda
  bila ada): dibanding periode sebelumnya — toko sepi / menurun (Retail, bila boleh membuka tab Toko & tim), barang terjual tiap kanal
  turun ≥ 10%, dampak penanda terpilih yang sudah bisa disimpulkan, dan porsi pelanggan lama turun ≥ 5 poin. Tiap baris bertanda
  kanal / grup dan bertautan (kanal itu, tab Toko & tim, grafik dampak, kartu pelanggan lama). Aturan: `Sales_channel_model::attention`.
- Kartu **Pelanggan lama** (`analitik/_laporan_kembali.php`, izin `analitik.dampak`): berapa dari 10 pembeli periode ini yang sampai
  akhir periode sudah punya 2 pesanan atau lebih, pelanggan lama vs pembeli baru, rincian per kanal (dihitung dari pesanan di kanal
  itu saja; pembeli di total tetap dihitung sekali) dan perubahan dari periode lalu (`Sales_channel_model::loyal`).
- Laporan Pembeli Online: kartu *Pembeli kembali* kini juga mengikuti `analitik.dampak` (Admin PDC tidak melihatnya).
- Uji: `tools/tests/e2e/analitik-laporan.js`, unit `tools/tests/unit/sales_channel.php`.

### Analitik gabungan — Produk teratas, pembeli online, Arti istilah & Unduh PDF (PR 3, tanpa migrasi)

- Kartu **Produk teratas** (`analitik/_laporan_produk.php`, semua peran yang membuka Laporan): 5 barang terbanyak terjual di kanal
  terpilih, digabung per kode barang (Retail lewat kode barang produk, PDC & Online kode barang Jubelio; tanpa kode per nama),
  batang bertumpuk per kanal + rincian jumlahnya (`Sales_channel_model::top_items`).
- *Yang perlu diperhatikan* bila kanal Online ikut dan periodenya sampai hari ini: pesanan online beberapa hari terakhir hampir
  kosong (data Jubelio kemungkinan belum masuk; tombol *Cek sinkron* bagi `pdc.settings`), jumlah pembeli online yang sudah
  waktunya belanja lagi & mulai menghilang (tombol *Lihat pembeli* ke daftar Pembeli Online hanya bagi `pdc.online`; MR angka saja).
- Kartu **Arti istilah** (dihapus di revisi UI R4). Tombol **Unduh PDF** = cetak browser;
  tab, bilah kanal & periode disembunyikan, diganti baris periode cetak. Perbaikan cetak (28 Des 2026): grafik & titik kanal
  tetap berwarna walau "Grafis latar belakang" di Chrome tidak dicentang (`print-color-adjust: exact`, latar halaman putih),
  kartu (`main section`) tidak terbelah antarhalaman, pilihan Rata-rata/Total & petunjuk "Klik kanal" tidak ikut tercetak.
- Laporan Pembeli Online (`/pdc/online/laporan`) sempat tetap ada sampai bagiannya pindah ke tab Waktu / Pelanggan (PR 6–7A); sejak
  PR 7B dialihkan ke Laporan kanal Online (keputusan 27 Des: bertahap).

### Analitik gabungan — Tampilan eksekutif & peran Direktur, Manager PE, PE (migrasi 119, PR 4)

- Peran baru (nasional, Retail + Primaderma Center + Online, kartu dampak & pelanggan lama): **Direktur** & **Manager PE** dengan
  izin `analitik.eksekutif`, **PE** tampilan lengkap; penanda: Manager PE & PE. Hak per peran: [ATURAN-AKSES §3b](ATURAN-AKSES.md).
- Akun tanpa halaman kerja Retail (LogBook) yang memegang Analitik langsung ke `/analitik/laporan` setelah login (`Dashboard`);
  menu Dashboard disembunyikan bagi `analitik.eksekutif` (kunci `hide` di `config/menu.php`). Tab Analitik hanya tampil bagi
  pemegang izin tab unit itu (`performa.view` / `pdc.sales`).
- Tampilan eksekutif: banner **Kesimpulan** (`Sales_channel_model::conclusion` — perubahan barang terjual total, lalu per grup
  Offline / Online, atau per kanal bila satu grup), **Hal penting** (3 butir teratas *Yang perlu diperhatikan*, tanpa tombol;
  termasuk toko sepi Retail), tanpa produk teratas; kartu penanda & dampak, pelanggan lama, Arti istilah & Unduh PDF tetap.
- Uji: `tools/tests/e2e/analitik-laporan.js`, unit `tools/tests/unit/sales_channel.php`.

### Analitik gabungan — PE pantau saja (migrasi 120, PR 5)

- Izin baru `akses.pantau` (PE; Admin tidak): semua simpan & ubah ditolak server kecuali Akun saya, lonceng & penanda Analitik
  (`MY_Controller::$watch_writes`); tombol simpan / hapus disembunyikan dan banner *Mode pantau* tampil. Rincian: [ATURAN-AKSES §3b](ATURAN-AKSES.md).
- PE mendapat izin lihat halaman TL & Supervisor PDC (nasional, nama terlihat) dan memegang dua unit kerja — `Work_unit::PDC_PERMS`
  kini `pdc.toko` atau `pdc.sales`. Permohonan tidak ikut (agar PE tidak masuk antrean validasi & email).
- Uji: `tools/tests/e2e/pe-pantau.js`, unit `tools/tests/unit/work_unit.php`.

### Analitik gabungan — tab Produk & Waktu (PR 6, tanpa migrasi)

- Alamat: `/analitik/laporan/produk|waktu` (tab Analitik Retail) dan `/pdc/analitik/laporan/produk|waktu` (tab & submenu Analitik
  PDC); izin sama dengan Laporan, kanal & periode ikut. Tab *Produk* di kedua unit kini membuka halaman gabungan.
- **Produk** (`Sales_channel_model::items` & `pick_items`): semua barang di kanal terpilih digabung per kode barang — terjual,
  batang porsi per kanal, naik / turun dari periode pembanding; cari nama / kode, urut Terlaris · Naik · Turun, 25 per halaman.
  Tautan *Rincian* per kanal sesuai izin (Retail `performa.view`, PDC `pdc.sales`, Online `pdc.online`); halaman produk Retail & PDC
  lama (melambat, dibeli bersama, ekspor) tetap dibuka dari tautan di bawah tabel.
- **Waktu** (`Sales_channel_model::hours`): peta hari × jam per sumber — Retail = LogBook berisi pembelian menurut jam kunjungan,
  Primaderma Center = jam transaksi kasir, Online = jam pesanan (Shopee & Tokopedia dijumlah) — dengan jam teramai, lalu batang per
  hari dalam seminggu bertumpuk per sumber. Kartu *Hari & jam ramai* di Laporan Pembeli Online lama ikut dihapus di PR 7B.
- Uji: `tools/tests/e2e/analitik-laporan.js` (bagian PR 6), unit `tools/tests/unit/sales_channel.php`.
- **Revisi UI tab Produk 28 Des 2026** (dari rancangan pengguna, tanpa migrasi):
  - kalimat ringkasan: *N produk terjual N barang. 10 produk teratas menyumbang N%, dan <kanal> mendominasi hampir semua produk*
    (`Sales_channel_model::item_summary`; kanal disebut bila terbesar di ≥ 50% produk — *terbesar di sebagian besar produk*, ≥ 80% —
    *mendominasi hampir semua produk*; 10 teratas hanya bila > 10 produk);
  - tabel: # (1–3 aksen) · Produk · Per kanal (batang berlintasan sama panjang, relatif ke barang terbanyak, + singkatan R / PDC / S /
    T) · Barang · vs lalu (*baru* bila periode lalu 0; *basis kecil* bila periode lalu < 20 barang) · Selisih · Porsi (dari semua
    barang). Di bawah xl: nama 2 baris, batang di bawahnya, barang + perubahan di kanan;
  - klik baris (›) membuka laci *Rincian per kanal* (`<details>`, tanpa JS) — pengganti tautan Rincian di bawah nama (keputusan
    pengguna);
  - **Gabungkan varian** (`?varian=1`, `Sales_channel_model::merge_variants`): barang bernama sama setelah ukuran di akhir dibuang
    (`SIZE_TAIL`: 135 ml, 12.5 gr, 30G …) jadi satu baris *· N varian*; lacinya berisi tiap varian + rinciannya (keputusan pengguna:
    data produk tidak punya penanda varian, jadi diambil dari nama);
  - urut **A–Z**; **Per halaman** 25 · 50 · 100 (`?per=`); keterangan warna kanal di baris halaman (`partials/pagination` `$pager_extra`);
  - **Ekspor Excel** (`/analitik/laporan/produk/ekspor`, `/pdc/analitik/laporan/produk/ekspor`; izin `laporan.export`, tercatat di Log
    Ekspor): semua baris dengan periode, kanal, varian, pencarian & urutan yang sama — No., Kode (varian: semua kodenya), Produk, satu
    kolom per kanal terpilih, Barang, Periode lalu, Selisih, Porsi (%).
- **Revisi UI tab Waktu 28 Des 2026** (dari rancangan pengguna, tanpa migrasi):
  - kalimat ringkasan per sumber: *<Sumber> paling ramai <hari> <pagi/siang/sore/malam> (jam)*, ditambah *hari teramai …* bila
    berbeda dari hari jam teramai; di kanan berapa kali tiap hari muncul di periode (*tiap hari muncul tepat 4 kali*, atau hari yang
    muncul lebih sering) supaya perbandingan antarhari tidak menyesatkan;
  - kartu **Hari paling ramai per kanal** (pengganti batang bertumpuk *Per hari dalam seminggu*): satu kolom per sumber, total,
    batang Sen–Min berskala sendiri, hari teramai tebal; kaki *Paling ramai … · rata-rata N per hari* (total ÷ jumlah hari periode);
  - peta Online selebar kartu (00–23), Retail & Primaderma Center berdampingan pada **sumbu jam buka bersama 08–21**
    (`Sales_channel_model::OPEN_HOURS`, `open_grid`) + kolom **Luar** bergaris putus = transaksi di luar jam itu (tetap dihitung per
    hari, tidak ikut skala warna); jam teramai *Paling ramai Selasa 12.00 · 22 pesanan* di kanan judul, total di baris legenda;
  - tanda **data sedikit** bila sumber < 50 transaksi di periode itu;
  - tidak dibuat: tanda "!" di sel 00.00 Online (lonjakan jam 00 = flash sale tengah malam, keputusan 26 Des) dan catatan "Cek:"
    di rancangan (catatan pembuat rancangan, bukan fitur).

### Analitik gabungan — tab Pelanggan (PR 7A, tanpa migrasi)

- Alamat: `/analitik/laporan/pelanggan` & `/pdc/analitik/laporan/pelanggan`; tab *Pelanggan* kedua unit dan submenu Analitik PDC kini
  membuka halaman ini. Halaman pelanggan Retail (`/analitik/pelanggan`: kohort, toko berbagi customer, saring untuk follow up) & PDC
  (`/pdc/analitik/pelanggan`: kembali per bulan pertama, perpindahan segmen, frekuensi) tetap dibuka dari tautan *Rincian* di bawah.
- **Belanja di lebih dari satu tempat** (`Sales_channel_model::overlap`, bila ≥ 2 sumber terpilih): pembeli per sumber (Retail,
  Primaderma Center, Online = Shopee + Tokopedia), berapa yang belanja di 2 tempat atau lebih, dan irisannya (mis. Retail &
  Primaderma Center) — angka saja. Kunci pembeli sama dengan Laporan: customer, pembeli online tertaut dihitung sebagai customer itu.
- **Pelanggan lama** (`analitik.dampak`): kartu yang sama dengan Laporan.
- Bila kanal Online terpilih: **Mulai menghilang** (`views/pdc/_online_hilang.php`) & **Area
  pembeli** (`_online_area.php`). Nama pembeli, tombol *Lihat semua* dan *Lihat pembeli* hanya bagi `pdc.online`; MR melihat angkanya.
- Uji: `tools/tests/e2e/analitik-laporan.js` (bagian PR 7A), unit `tools/tests/unit/sales_channel.php`.
- **Revisi UI 28 Des 2026** (dari rancangan pengguna, tanpa migrasi):
  - kalimat ringkasan di atas: *N pembeli periode ini, N dari 10 pelanggan lama (periode lalu N%). N pembeli online sudah lewat 2×
    jarak belanja biasanya* + rentang periode vs pembanding;
  - *Apakah pembeli kembali?* dua kolom (per kanal di kanan sejak md, titik lonjong — `$loyal_split`), berdampingan dengan
    **Pembeli per kanal** (pengganti *Belanja di lebih dari satu tempat*): total pembeli, tabel Retail / Primaderma Center / Online
    (orang, batang berskala sama, porsi dari total). Irisan per pasangan tempat dihapus; jumlah yang belanja di 2 tempat atau lebih
    tinggal satu baris di kaki kartu (keputusan pengguna);
  - *Mulai menghilang*: jumlah merah di judul, belanja & *N× belanja* di kolom kanan, batang aksen; tanpa belanja > 90 hari = batang
    abu-abu + lencana *> 90 hari* (saringan Pembeli Online memakai ≥ 90 hari);
  - *Area pembeli online* jadi tabel (# · wilayah · batang · Pembeli · Pesanan · Omzet · Ulang; di HP hanya kolom yang diurutkan).
    9 baris pertama, sisanya lewat *Tampilkan N … lainnya* (tanpa muat ulang, `data-show-rows` di `assets/js/app.js`; tercetak semua).
    Nama wilayah tetap membuka tingkat di bawahnya (keputusan pengguna); jumlah pembeli menautkan daftar Pembeli Online (pengganti
    *Lihat pembeli*); lencana *N nama wilayah belum dikenali*. Label urut *Pembeli ulang* → *Ulang*.

### Analitik gabungan — tab Siklus & paket (PR 7B, tanpa migrasi)

- Pola produk Online pindah apa adanya menjadi tab **Siklus & paket** Analitik PDC (`/pdc/analitik/laporan/siklus`, detail
  `…/siklus/produk?kode=`); tab & submenu hanya bagi `pdc.online` — unit Retail & TL tidak. Isinya tetap: siklus beli ulang, perlu
  diingatkan, produk pembuka, sering dibeli bersama & usulan paket; seluruh data tanpa periode, tidak dihitung ulang lintas kanal.
- Laporan Pembeli Online dihapus: `/pdc/online/laporan` & `/pdc/analitik/online` dialihkan (301) ke Laporan Analitik kanal Online
  (`Analitik_laporan::online_lama`; Shopee / Tokopedia ikut bila dipilih), `/pdc/online/pola…` ke tab Siklus & paket
  (`Pdc_online_pola::pindah`). Halaman Pembeli Online kini tanpa tab.
- Yang sudah ada di Analitik: ringkasan, pelanggan lama, penanda & dampak, data Jubelio belum masuk (Laporan), peta jam (Waktu),
  produk (Produk), mulai menghilang & area (Pelanggan). Tidak dipindah: tren 12 bulan per platform, saran *Yang perlu dilakukan*,
  banding peta jam dengan kasir, produk terlaris online + toko, Unduh PDF khusus online (Laporan Analitik punya Unduh PDF sendiri).
- Uji: `tools/tests/e2e/pdc-pola-produk.js`, `pdc-online-laporan.js` (alamat lama & data online di Analitik), unit `pembeli_online.php`.

### Analitik gabungan — satu daftar tab & tab Toko & tim (PR 8A, tanpa migrasi)

- **Satu daftar tab**: submenu Analitik kedua unit dibuat dari satu daftar di `config/menu.php` (`$analitik`) dan sama dengan tab
  halaman (`views/analitik/_tabs.php`; `pdc/_analitik_tabs.php` dihapus). Tab bersama: Laporan · Produk · Waktu · Pelanggan · Toko & tim;
  lalu khusus unit — Retail: Sample & tester · Follow up · Stok; Primaderma Center: Transaksi · Siklus & paket · Profil kulit ·
  Kampanye. Analitik Retail kini juga bersubmenu di sidebar (tanpa `performa.view`, mis. Direktur: tetap satu tautan ke Laporan).
- **Toko & tim** (`/analitik/laporan/tim` & `/pdc/analitik/laporan/tim`, `Analitik_laporan::tim`): bagian menurut izin, masing-masing
  apa adanya — Retail (`performa.view`, wilayah akun): papan toko & wilayah (`_tim_toko`) + produktivitas BA (`_tim_ba`) dengan satu
  saringan periode + kota / retailer / toko, ekspor & detail toko `/analitik/toko/<id>` tetap; Primaderma Center (`pdc.sales`):
  kinerja per penjual (`pdc/_penjualan_kinerja`, juga tetap di halaman Penjualan PDC). Tab lain dari halaman ini membawa saringan
  wilayah. `/analitik/toko` & `/analitik/produktivitas` dialihkan (301, query ikut).
- Uji: `tools/tests/e2e/analitik-laporan.js` (bagian PR 8A), `analitik-retail-toko.js`, `analitik-retail-lanjutan.js`, `sidebar.js`.
- **Revisi UI tab Toko & tim 28 Des 2026** (dari rancangan pengguna, tanpa migrasi):
  - saringan kota / retailer / toko pindah ke ujung kanan baris periode (`analitik/_saring`, semua halaman Analitik Retail);
  - kalimat ringkasan: *N kunjungan BA di N toko aktif, N dari 10 kunjungan berujung pembelian senilai Rp …*, lalu toko sepi &
    toko menurun; di kanan rentang + *dibanding …* / *belum ada pembanding*;
  - angka: Toko aktif (*N ada kunjungan · N sepi*), Kunjungan (*per hari kerja · customer baru*), Konversi (*N dari N kunjungan
    membeli*), Nilai (*harga toko mitra · per toko*);
  - **kartu Menurun dihapus** (keputusan pengguna): toko menurun cukup bertanda di barisnya + disebut di kalimat ringkasan;
  - *Semua toko*: hanya toko ber-LogBook; Konversi dengan batang + *N dari N · sedikit*; urut Nilai · Kunjungan · **Konversi**
    (`STORE_SORTS`, juga di ekspor); toko **Sepi** berjajar di bawah tabel (nama, kota · N BA);
  - *Per kota* (batang nilai, *Rp …/toko*, kota tanpa kunjungan abu-abu) berdampingan dengan *Hari & jam ramai* mulai layar 1440 px;
    hari & jam teramai pindah ke kepala kartu peta, kolom **Jml** per hari (`analitik/_tim_jam`);
  - *Topik edukasi → pembelian* (`analitik/_tim_ba`): batang kunjungan, titik persen membeli terhadap garis rata-rata (hijau di atas,
    merah di bawah, abu-abu bila < 5 kunjungan), *▲/▼ N poin*; urut Kunjungan · Yang membeli (`?topik=beli`); topik 1 kunjungan
    dilipat di balik *Tampilkan N topik dengan 1 kunjungan*;
  - *Kinerja per penjual* PDC (juga di halaman Penjualan PDC — keputusan pengguna): omzet & transaksi periode di kepala kartu,
    kolom *Omzet & porsi* dengan batang, *vs lalu*, Pelanggan *N · N baru*, *Tanpa penjual* = kasir tidak memilih penjual.

### Analitik gabungan — tab Follow up & kampanye & tab Profil kulit (PR 8B, tanpa migrasi)

- Daftar tab kini: Laporan · Produk · Waktu · Pelanggan · Toko & tim · **Follow up & kampanye** · **Profil kulit** (`pdc.sales`); lalu
  Retail: Sample & tester · Stok; Primaderma Center: Transaksi · Siklus & paket. Seri Analitik gabungan selesai.
- **Follow up & kampanye** (`/analitik/laporan/follow-up` & `/pdc/analitik/laporan/follow-up`, `Analitik_laporan::follow_up`): bagian
  menurut izin, apa adanya — Retail (`performa.view`, wilayah akun): hasil follow up WhatsApp (kembali membeli ≤ 14 hari, per pemicu &
  per BA) dengan saringan periode + kota / retailer / toko & tautan *Ajak kembali customer*; Primaderma Center (`pdc.sales`): hasil
  kampanye (`views/analitik/_kampanye.php`, atribusi belanja dijalankan dulu). Detail kampanye `/pdc/analitik/kampanye/<id>` tetap.
  Halaman membuat follow up (`/analitik/follow-up/buat`, `/pdc/analitik/follow-up`) kini menandai tab ini di submenu.
- **Profil kulit** (`/analitik/laporan/kulit` & `/pdc/analitik/laporan/kulit[?b=<kunci>]`, `Analitik_laporan::kulit`, izin `pdc.sales`):
  progres kulit PDC dipindah apa adanya; Analisis Kulit Retail (Mark-Vu) tidak digabung.
- `/analitik/follow-up`, `/pdc/analitik/kampanye` & `/pdc/analitik/kulit` dialihkan (301, query ikut — termasuk `?b=`) lewat
  `Analitik_laporan::lama` (juga dipakai alamat lama PR 8A).
- Uji: `tools/tests/e2e/analitik-laporan.js` (bagian PR 8B), `pdc-analitik-kampanye.js`, `pdc-analitik-kulit.js`,
  `analitik-retail-lanjutan.js`.

### Revisi UI Laporan Analitik — R1 kepala, kalimat utama & angka utama (tanpa migrasi)

- Seri 4 PR dari mockup (28 Des 2026): R1 kepala + kalimat utama + angka utama; R2 asal penjualan + tren 6 bulan; R3 Yang perlu
  diperhatikan + Penanda + Dampak penanda; R4 Pembeli kembali + Produk teratas (Arti istilah & catatan sumber dihapus). Submenu
  Analitik di sidebar tetap.
- **Tab bergaris bawah** (`views/analitik/_tabs.php`, semua tab Analitik kedua unit): `page_header` melepas garis bawahnya bila
  langsung diikuti tab ini (`[&:has(+[data-an-tabs])]`), jadi garis tab yang dipakai. Cakupan di bawah judul diringkas: *Nasional · 4 kanal*.
- **Kalimat utama berkartu** (garis aksen kiri): naik/turun berwarna, *Online menyumbang N% barang, <kanal terbesar> sendiri M%* (bila
  kanal terbesar online & lebih dari satu kanal online), dan *<Bulan> berjalan · N dari M hari* bila periode sampai hari ini.
- **Angka utama** berlabel kelompok (Volume, Uang masuk, Nilai di toko mitra), angka lebih besar, tren panah berwarna + keterangan
  (Penjualan Retail: *harga jual toko, bukan uang masuk*; tanpa pembanding: keterangan di baris sendiri).

### Revisi UI Laporan Analitik — R2 asal penjualan & tren 6 bulan (tanpa migrasi)

- **Dari mana penjualan datang** (`views/analitik/_laporan_porsi.php`): batang bertumpuk lebih tinggi + *Offline N% / Online M%*
  di bawahnya (bila kedua kelompok ada), kepala kolom Kanal / Barang / Porsi / vs lalu, sumber data di bawah nama kanal (Retail
  *LogBook BA*, PDC *kasir Jubelio*, Shopee & Tokopedia *pesanan online*). Satu baris kanal = satu tautan ke Laporan berfilter kanal
  itu dengan periode yang sama. Kanal tanpa penjualan di periode lalu ditulis *—* dengan keterangan di bawah kartu.
- **Tren 6 bulan** (`views/analitik/_laporan_tren.php`): bawaan **Rata-rata per hari** — total bulan ÷ jumlah harinya, bulan
  berjalan ÷ hari yang sudah lewat — supaya bulan yang belum selesai adil dibanding bulan penuh; pilihan **Total** (bulan berjalan
  dipudarkan). Pilihan tanpa JavaScript: tombol radio + `group-has-[#al-trend-sum:checked]`, tinggi batang lewat variabel CSS
  `--h-avg` / `--h-sum`. Di bawah tiap bulan jumlah harinya (*31 hari*); bulan berjalan *1–28 Des* berwarna aksen.
- Uji: `tools/tests/e2e/analitik-laporan.js` (bagian R2).

### Revisi UI Laporan Analitik — R3 yang perlu diperhatikan & dampak penanda (tanpa migrasi)

- **Yang perlu diperhatikan** (`views/analitik/_laporan_perhatian.php`): tiap butir diawali lencana angka (`Sales_channel_model::attention`
  kini memberi `angka` & `nada`): jumlah toko / pembeli (abu), *▼31%* kanal turun & porsi pelanggan lama (merah muda), *▲/▼* dampak
  penanda, ikon peringatan untuk data Jubelio belum masuk. Tag kanal sebaris dengan judul tebal; jumlah pembeli online pindah dari judul
  ke lencana. Kanal yang turun diurutkan dari yang terdalam; penurunan terdalam (bila tidak seri) diberi *Penurunan terbesar di antara
  kanal*, kanal dengan barang terbanyak *Kanal terbesar, jadi paling terasa di total*. Tombol toko kini *Lihat toko*.
- **Dampak penanda** (`views/pdc/_online_banding.php`): batang satu warna — merah muda = sebelum, aksen = sesudah (rincian Offline /
  Online tetap di kartu Sebelum / Sesudah, keterangan batang, dan Perubahan); label penanda di atas grafik bertinta jenisnya; baris jenis
  & tanggal di bawah judul dihapus (sudah ada di daftar Penanda). Panel kanan berlatar abu: bila belum bisa disimpulkan tetapi kedua sisi
  sudah berisi, tampil **Indikasi awal** — *Naik ±N% dalam M hari pertama* + alasan belum bisa disimpulkan. Kalimat *Dihitung N hari
  sebelum …* di catatan bawah dihapus (jumlah hari ada di kartu Sebelum / Sesudah, hari yang tidak dihitung di keterangan batang).
- Kartu Penanda tidak berubah (garis aksen pada penanda terpilih & menu "…" sudah ada).
- Uji: `tools/tests/unit/sales_channel.php`, `tools/tests/e2e/analitik-laporan.js`, `pdc-online-laporan.js`.

### Revisi UI Laporan Analitik — R4 pembeli kembali & produk teratas (tanpa migrasi)

- **Apakah pembeli kembali?** (`views/analitik/_laporan_kembali.php`, juga di tab Pelanggan): judul *N dari 10 pembeli adalah
  pelanggan lama* + baris *periode lalu N% · ▲/▼ N poin* (pengganti chip *lalu N%*, 28 Des 2026), dua kotak Pelanggan lama / Pembeli baru, *Per kanal* dengan 10 titik berwarna
  kanal (di HP titik pindah ke baris kedua). Ikon orang & kalimat definisi di bawah kartu dihapus.
- **Produk teratas** (`views/analitik/_laporan_produk.php`): nomor peringkat (1 berwarna aksen), jumlah di kanan, subjudul *semua
  kanal* bila Semua dipilih, tautan *Lihat tab Produk ›* (membawa periode & kanal; hanya bila tab unit boleh dibuka). Kedua kartu
  berdampingan di layar lebar.
- Kartu **Arti istilah** (`_laporan_istilah.php`) & catatan sumber di bawah halaman dihapus (keputusan 28 Des: ikut mockup).
- Penelusuran angka yang ditandai *cek* di mockup: *Retail 0 dari 10* = per kanal dihitung dari pesanan di kanal itu, dan Retail
  baru punya kunci pembeli lewat LogBook pembelian (`logbooks.customer_id`); pelanggan lama Retail = ≥ 2 LogBook pembelian sampai akhir
  periode, jadi wajar 0 selama LogBook pembelian masih baru. *29% di Pembeli Online* = pelanggan lama di antara **semua pembeli sejak
  data pertama** (`online_buyers.jumlah_pesanan ≥ 2`), sedangkan Laporan menghitung di antara **pembeli periode ini** — beda penyebut,
  bukan salah hitung; subjudul kartu kini menyebut *di periode ini*.
- Uji: `tools/tests/e2e/analitik-laporan.js` (bagian R4).

## 8. Notifikasi (jadwal & absensi di aplikasi lain)

- Jadwal tim, hari libur, dan absensi BA dikelola di aplikasi lain sejak migrasi 030 (lihat §1 dan §5).
- Notifikasi stok untuk BA memakai toko terakhir tempat ia mencatat LogBook.
- **Notifikasi v2** (lonceng di topbar, 20 Nov 2026 — `Notification_model`, kueri di `Notification_feed_model`):
  - **Satu item per kejadian** yang langsung menuju halamannya (biasanya halaman surat). Tautan lewat `notifikasi/buka?k=KUNCI`: item itu ditandai dibaca lalu dialihkan ke tujuannya — tujuan diambil dari daftar notifikasi milik pemakai, jadi kunci yang sudah tidak berlaku / milik peran lain hanya kembali ke dasbor dengan pesan *Notifikasi itu sudah tidak berlaku*.
  - **Dibaca per item** saat dibuka, atau sekaligus lewat tombol **Tandai semua dibaca**. Membuka lonceng saja tidak lagi menandai dibaca. Status dibaca tersimpan per akun di `notification_reads` (60 hari); item muncul lagi sebagai belum dibaca bila kuncinya berganti (mis. stok Menipis → Habis, resi diubah, kiriman jadi terlambat).
  - **Dikelompokkan** *Perlu tindakan* (di atas) dan *Informasi*; dalam tiap grup terbaru di atas, dengan waktu relatif (*baru saja*, *5 menit lalu*, *kemarin 14.20*, *12 Nov 09.15*).
  - Isi per peran:

    | Jenis | Untuk | Grup |
    |---|---|---|
    | Surat menunggu validasi (per surat, maks. 8 + ringkasan "+N surat lain"; surat susulan ditandai) | TL / MR / Admin sesuai tahap | Perlu tindakan |
    | Kiriman belum diterima ≥ 7 hari sejak disetujui (berhenti diingatkan setelah 30 hari) | TL / MR / Admin di wilayahnya | Perlu tindakan |
    | Email surat gagal terkirim & belum berhasil dikirim ulang | Pemegang izin `permohonan.email` (Admin) | Perlu tindakan |
    | Catat penerimaan surat yang disetujui; setelah 7 hari berganti menjadi peringatan *belum diterima N hari* | BA pemohon | Perlu tindakan |
    | Masalah penerimaan: N produk kurang / rusak (+ nomor surat susulannya) | TL / MR / Admin di wilayahnya | Informasi |
    | Surat susulan dibuat otomatis | BA pemohon | Informasi |
    | No. resi diisi / diubah setelah disetujui (`stock_requests.resi_diisi_pada`, migrasi 055) | BA pemohon | Informasi |
    | Surat disetujui / ditolak (+ alasan) | BA pemohon | Informasi |
    | Stok Produk Jual / Sample menipis / habis | pemegang `stok.view` (BA: toko aktifnya) | Informasi |

  - Notifikasi informasi tampil 14 hari. Notifikasi tetap dihitung dari data saat halaman dibuka (tanpa tabel event), jadi yang sudah ditindaklanjuti — surat diputuskan, kiriman diterima, email terkirim ulang — otomatis hilang.

## 9. Kode barang & ekspor Excel

- Setiap produk wajib punya **kode barang** unik (huruf, angka, `- . / _`, maks. 30, disimpan huruf besar). Produk lama diberi kode sementara `JL-nnn` / `TS-nnn` / `SM-nnn` oleh migrasi 012 — ganti dengan kode asli di *Data Master → Produk*. Kode tampil di Stok Toko, form LogBook, detail LogBook, surat permohonan (web & PDF), Laporan Penjualan, dan ekspor.
- **Foto produk** (migrasi 056, 20 Nov 2026): satu foto per produk (`products.foto`, `Photo_upload` folder `produk`, WebP ≤ 800 px diperkecil di browser). **Hanya Admin** (izin `produk.foto`) yang mengunggah / mengganti / menghapus: di *Data Master → Produk* thumbnail berlencana kamera membuka modal *Foto produk* (foto sekarang, foto baru, *Hapus foto*). Team Leader tetap bisa mengelola data produk, tetapi tanpa foto. Thumbnail tampil di **Data Master Produk**, **Stok Toko** (daftar, stok opname, penyesuaian stok) dan **form Input LogBook** (di samping pilihan produk, berganti saat produk dipilih); produk tanpa foto tampil sebagai kotak ikon. Foto disajikan `foto-produk/lihat/<id>?v=…` untuk semua pengguna yang login (di-cache browser 30 hari; `?v=` berganti saat foto diganti). Foto lama terhapus dari disk saat diganti / dihapus / produknya dihapus. Tidak tampil di PDF surat.
- Semua ekspor (LogBook, Laporan Penjualan, Performa BA, Kunjungan TL, Data Master) berupa **Excel `.xlsx`** — `application/libraries/Xlsx_stream.php` (tanpa dependensi; data besar dialirkan bertahap, data kecil lewat `build()`). Header tebal & dibekukan, filter otomatis, angka bertipe angka; teks selalu disimpan sebagai teks sehingga isian berawalan `=`, `+`, `-`, `@` tidak pernah dijalankan sebagai rumus, dan nomor HP `08…` tidak kehilangan angka 0.

- **Ekspor bertahap** (Nov 2026) untuk data yang bisa besar — LogBook, Data Customer, Kunjungan TL, Surat Permohonan, Riwayat Stok: `MY_Controller::stream_xlsx` + `libraries/Xlsx_stream.php` menulis file **langsung ke browser sambil dibuat** (lembar kerja dikompres bertahap, entri ZIP dengan *data descriptor*), data diambil per 2.000 baris dengan **keyset** (lanjut dari baris terakhir, tanpa OFFSET; LogBook & riwayat stok lewat indeks tanggal/waktu + `STRAIGHT_JOIN`). Memori tetap ±2–3 MB berapa pun barisnya. Uji beban dengan `memory_limit=64M`: 102 rb LogBook 15 dtk, 168 rb pergerakan stok 10 dtk, 50 rb customer 2 dtk. Ekspor kecil (Laporan, Performa, Rekap, Master, Stok saat ini) tetap `xlsx()` di memori.
- **Batas per file 200.000 baris** (`PF_EXPORT_MAX`; env hanya untuk uji beban). Lebih dari itu → **tidak diunduh**, pengguna dikembalikan ke halaman asal dengan pesan *"Data terlalu banyak… persempit filter"* — tidak pernah terpotong diam-diam (dulu LogBook & customer berhenti di 10.000 baris tanpa pemberitahuan).
- **Log Ekspor** (migrasi 044, `export_logs`, menu *Akun & Akses → Log Ekspor*, izin `akses.users`): setiap unduhan Excel dicatat — pengguna, data (controller/method + judul), filter GET, jumlah baris, IP, waktu; ekspor yang ditolak karena terlalu besar ditandai *ditolak*.
- **Ekspor Data Customer untuk TL dibatasi wilayahnya**: hanya customer yang bergabung atau pernah datang di kota-kotanya (`kota_in`); tombolnya bertuliskan *Ekspor (wilayah Anda)*. Admin mengekspor semua (layar Data Customer tetap nasional).
- **Ekspor baru**: *Surat Permohonan* (tombol di daftar surat, filter tab & cari yang sama; satu baris per produk: nomor, BA, toko, jalur, status, keputusan TL/MR/AW "Disetujui · nama · waktu", TTD toko, diterima, alasan penolakan, jenis, kode, produk, jumlah, alasan tester, catatan) dan dua unduhan di menu *Ekspor Excel* halaman *Rekap Stok* yang mengikuti filter kota/toko/produk: **Stok saat ini** (per toko × Produk Jual: stok, batas minimum, status aman/menipis/habis) dan **Riwayat pergerakan** bulan terpilih (waktu, toko, produk, jenis, masuk/keluar, rujukan LogBook #/Surat, pencatat, catatan).
- Keamanan isi: sel teks ditulis sebagai *inline string* — isian `=…`, `+…`, `@…` tidak pernah menjadi rumus (diuji); No. HP & kode tetap teks; nama file disaring; `Cache-Control: no-store`; izin & batas wilayah dicek di server.

## 10. Kinerja dengan data besar

Diuji dengan simulasi ±1,5 tahun tim besar (100 BA, 80 toko, 50 rb kunjungan, 250 rb LogBook, 625 rb item, 60 rb customer, 209 rb pergerakan stok) — skrip data uji tidak ikut aplikasi, hanya dijalankan di database uji.

| Halaman (Admin, semua wilayah) | Sebelum | Sesudah |
|---|---|---|
| Dashboard | 1,84 dtk | 0,18 dtk |
| Riwayat LogBook, rentang 1,5 tahun | 1,99 dtk | 0,36 dtk |
| Laporan Penjualan 90 hari | 2,73 dtk | 1,39 dtk |
| Ekspor LogBook 10.000 baris | 2,70 dtk | 1,31 dtk |
| Halaman lain (BA / TL / Admin) | ≤ 0,24 dtk | ≤ 0,2 dtk |

- **Urutkan id dulu, baru ambil baris lengkap** (`Logbook_model::search()` / `latest()` → `_entries_by_ids()`): pengurutan & paging hanya memakai indeks, kolom lengkap + join wilayah/customer hanya untuk ±15 baris yang tampil.
- **Indeks migrasi 019**: `logbooks (visit_id, jam_kunjungan)` (menggantikan `idx_lb_visit`), `logbooks (dibuat_pada)`, `visits` & `schedules (status, tanggal)` (yang terakhir dihapus bersama jadwal di migrasi 030).
- **Laporan Penjualan**: ringkasan & tab Harian dari ringkasan LogBook; tab Per produk membaca item (dikelompokkan per produk), tab Transaksi hanya 200 LogBook terbaru + itemnya dalam satu kueri (`Report_model::sales_*`).
- Pencarian LogBook hanya men-join `users` bila ada kata kunci.
- **Ringkasan per LogBook (migrasi 031)**: saat LogBook disimpan ikut dicatat `tanggal` (hari kerja) dan ringkasan itemnya — `terjual`, `nilai`, `sample`, `tester` (+ `pertama`/`membeli`, migrasi 029). Target & KPI, Performa BA (+ ekspor), dashboard, dan KPI Laporan Penjualan menjumlahkan kolom ini (konstanta `MY_Model::SQL_*`) tanpa join `logbook_items`; indeks covering `logbooks (visit_id, jam_kunjungan, customer_id, pertama, membeli, terjual, nilai, sample, tester)` & `visits (tanggal, ba_id, store_id)` membuat agregat dibaca dari indeks saja. Aman karena LogBook & itemnya tidak pernah diubah/dihapus; data yang dimasukkan langsung ke database harus diikuti `Logbook_model::refresh_summaries()`.
- **Riwayat LogBook** mengurutkan lewat `logbooks (tanggal, jam_kunjungan)` dan berhenti setelah satu halaman; hitungan total tanpa join bila tidak ada filter wilayah/BA/toko/kata kunci. **LogBook Terbaru** di dashboard dibatasi 30 hari terakhir.
- **Analisis Kulit**: daftar "pemeriksaan terakhir per customer" dibaca dari yang terbaru (`skin_analyses (tanggal_pemeriksaan)`) dengan `NOT EXISTS` pemeriksaan yang lebih baru — tidak lagi mengelompokkan semua customer; jumlah pemeriksaan dihitung hanya untuk baris yang tampil.
- **Data Customer**: filter & hitungan status hanya membaca tabel `customers` (indeks `(bergabung_pada, terakhir_datang)`); filter toko/kota "pernah datang" lewat indeks `customer_toko (store_id, customer_id)` / `(kota_id, customer_id)`; nama toko/kota/BA di-join hanya untuk 20 baris yang tampil. Cari kode lengkap / no. HP lengkap lewat indeks unik. Uji 60 rb customer: 1,2–2,1 dtk → 0,2–0,3 dtk.
- **Ekspor Excel** (dulu `Xlsx_writer`, sejak 24 Nov 2026 digabung ke `Xlsx_stream`): ZIP disusun di memori dengan `gzdeflate` (tanpa ZipArchive & file sementara), huruf kolom dihitung sekali per kolom — ekspor 10 rb baris ±0,6–1,2 dtk lebih cepat (LogBook 1,44 → 0,90 dtk, Data Customer 2,08 → 0,85 dtk); isi berkas identik.
- **OPcache**: tanpa OPcache setiap request mengompilasi ±60 berkas PHP (±100 ms di laptop uji; halaman login 116 → 23 ms dengan OPcache). Aktifkan di cPanel → *Select PHP Version* → ekstensi `opcache`.
- **Permohonan**: jumlah item & qty dihitung hanya untuk surat yang tampil. **Stok menipis** (notifikasi di setiap halaman) memindai `store_stocks` lebih dulu (`STRAIGHT_JOIN`).
- Hasil uji 26 Okt 2026 (100 BA, 80 toko, 62 rb hari kerja, 251 rb LogBook, 540 rb item, 2 tahun; laptop, tanpa OPcache): total 48 halaman semua role 11,1 → 7,3 dtk; Riwayat LogBook rentang panjang 1,12 dtk → 0,2 dtk; dashboard TL 0,55 → 0,13 dtk; Performa & Target 0,32–0,36 → 0,15 dtk; Analisis Kulit 0,27 → 0,07 dtk. Laporan Penjualan 90 hari **semua** wilayah 1,85 → ±1,1 dtk (tabel produk tetap membaca ±36 rb item; TL/satu kota ±0,1 dtk). Dengan OPcache aktif tiap halaman ±25–30 ms lebih cepat lagi — aktifkan di PHP Selector cPanel.
- **Analitik Retail** (24 Des 2026, tanpa migrasi; uji 92 rb LogBook, 40 rb customer, 164 rb item, 2 tahun; laptop, angka berfluktuasi):
  *Sample* membaca pemberian sample sekali (satu kueri per item) lalu menghitung matang / membeli ≤ 30 hari / produk aslinya /
  per BA / per toko di PHP (`Retail_sample_analytics_model::flag()`, `summarize()`, `group_gifts()`) — dulu `EXISTS` berkorelasi
  diulang di 7 kueri; pembelian 30 hari dicari dari customer penerima sample saja. *Produk*: jumlah kunjungan membeli dari ringkasan
  `logbooks.membeli`, pasangan produk lewat self-join item (sekali pindai), detail produk tidak lagi memindai semua produk hanya untuk
  nama pasangan. Hasil: Analitik Produk 1 bulan ±2,4 → ±0,7 dtk, 3 bulan ±3 → ±0,6 dtk, 12 bulan 5,5–8 → 1,5–2,2 dtk; Sample 1 bulan
  ±2 → ±0,2 dtk, 3 bulan ±4 → ±0,4 dtk, 12 bulan ±14 → 2,4–3,8 dtk; detail produk 2–2,9 → 0,7–1,5 dtk; Toko tetap ≤ 0,5 dtk.
- **Analitik Retail tahap D–G** (25 Des 2026, data uji sama): *Pelanggan* membaca riwayat LogBook Retail sekali tanpa
  `GROUP BY`/urutan di MySQL (`Retail_customer_analytics_model::history()`, baris dibaca satu per satu) lalu menghitung tonggak tiap
  customer di PHP (hari pertama, kedua, ke-3, membeli pertama — `milestones()`); kohort, tren 12 bulan, dan customer baru/kembali
  memakai tonggak yang sama. Dulu kohort & tren memakai self-join tabel turunan (tren ±4 dtk). Pasangan toko & daftar multi-toko
  dihitung di PHP dari satu daftar customer × toko. Hasil per halaman (termasuk render): Pelanggan 1 bulan 7–8 → ±1,5 dtk, 3 bulan
  8–10 → 1,5–2,5 dtk, 12 bulan 12–14 → ±5 dtk (bagian model ±0,9 / ±1,5 / ±4 dtk, memori puncak ±36 MB; sisa terbesar: daftar
  *Ajak kembali* ±0,5 dtk); Produktivitas 0,1–0,7 dtk, Follow up ±0,1 dtk, Stok 0,2–0,3 dtk, Buat follow up 0,5–1,3 dtk.

Pengukuran kecepatan rutin (sebelum/sesudah optimasi) memakai `tools/tests/perf/` — lihat [baseline 21 Okt 2026](../tools/tests/perf/BASELINE-2026-10-21.md).

## 11. Analisis kulit (LineVu)

### Analisis Kulit Mark-Vu Retail (migrasi 102)

[Keputusan 24 Des 2026](keputusan/2026-12-24-markvu-retail.md). Menu *Analisis Kulit* (Retail, `/analisis-kulit`) kini berisi hasil
alat **Mark-Vu**; arsip LineVu lapangan pindah ke `/analisis-kulit/arsip` (Admin, tautan di bawah daftar).
- **Alur** (`/analisis-kulit/pindai`, izin `markvu.scan` — BA, TL, Admin): QR dibaca di perangkat — *Pindai dengan kamera*
  (`BarcodeDetector` bawaan Chrome Android, selain itu jsQR di `assets/vendor/jsqr/`), *Unggah foto QR* (jsQR beberapa ukuran &
  potongan tengah), atau *Tempel tautan*. Tautan harus `https://aisiausa.umersoft.com:8861/…?jgbm=<uuid>&cfxh=<uuid>`.
- **Laporan diambil TABLET** (`assets/js/markvu.js`) dari API Mark-Vu port 8871 (`GetReportResultItemNewVersion`,
  `GetSkinMeasurement`; CORS terbuka) karena hosting cPanel menolak koneksi keluar ke port 8861/8871 (hasil `cron markvu_cek`,
  24 Des 2026). Jawaban dikirim apa adanya ke `POST analisis-kulit/pratinjau`; server (`Markvu_report::normalize`) memeriksa:
  `cfxh` pengukuran = QR, `Jgbm` laporan = QR, `cfh` laporan = pengukuran, ukuran ≤ 512 KB, angka dalam batas, teks tanpa tag &
  dipotong, foto hanya `https://android-o1-images-usa.oss-accelerate.aliyuncs.com`. Hanya halaman pindai yang mengizinkan kamera
  (`Permissions-Policy: camera=(self)`) dan koneksi ke `https://aisiausa.umersoft.com:8871` (CSP `connect-src`); halaman lain tetap ketat.
- **Yang disimpan** (`markvu_checks`, satu baris per `cfxh` — QR yang sama ditolak 409 dengan tautan ke hasilnya): tautan baku,
  kode toko vendor, toko & kota tempat cek, tanggal & nomor cek, skor total (0–100), usia kulit, masalah utama, nama, dan ringkasan
  JSON: 4 skor permukaan & 6 lapisan dalam (nama, nilai 0–100, tingkat 1–5, keterangan vendor), rincian minyak T/U & warna kulit,
  teks kesimpulan/perhatian/saran, alamat foto (diunduh server di Tahap 2). Arti kode vendor: `xb` 1 = laki-laki; tingkat 1 merah
  (*Sangat perlu perawatan*) … 5 hijau (*Sangat baik*).
- **Customer**: dicari dari nomor HP (`Customer_model::save_from_analysis`, identitas lama tidak ditimpa — hanya kolom kosong);
  nomor baru = customer baru bergabung lewat *Analisis Kulit* di toko tempat cek. Nomor HP kosong → **Belum terhubung**
  (`customer_id` NULL, tidak masuk Data Customer; bisa dihubungkan nanti — lihat di bawah). Persetujuan customer wajib.
- **Toko**: BA = toko hari ini (pemilih toko); TL & Admin memilih toko aktif di wilayahnya. **Lihat** (`markvu.view`): BA toko
  penugasannya + yang ia simpan; TL wilayahnya; MR & Admin semua. **Hapus**: Admin (`markvu.delete`). Peran PDC tidak punya menu ini.
- **Hubungkan ke customer** (Tahap 1B, `POST analisis-kulit/hubungkan/<id>`, `markvu.scan` dalam cakupannya): form di halaman hasil
  *Belum terhubung*, terisi dari profil di laporan; nomor HP wajib dan dicek langsung (customer lama / baru) seperti saat simpan.
  Baris dikunci (`FOR UPDATE`) — hasil yang sudah terhubung ditolak 409.
- **Tab *Analisis kulit* profil Data Customer** (Tahap 1B): terbuka untuk **semua peran** (Retail & PDC). Bagian *Cek kulit Mark-Vu*
  (`customer/_tab_markvu`, grafik skor total bila ≥ 2 hasil) lalu bagian LineVu (grafik & perbandingan hanya antar hasil LineVu —
  angka kedua alat tidak setara). Halaman hasil Mark-Vu yang **terhubung** bisa dibuka semua pemegang `customer.view`
  (`Markvu_model::find_linked`, remah *Data Customer › nama › Mark-Vu tgl*); yang *Belum terhubung* tetap hanya lewat modul (404).
  Tanggal LineVu bertautan ke halaman hasil hanya bagi Admin (arsip) & `pdc.linevu`; foto LineVu tampil lewat URL bertanda tangan.
- **Foto** (Tahap 2A, migrasi 103 `markvu_photos`): saat hasil disimpan, alamat foto laporan (wajah cahaya putih, rincian sebum T/U
  & warna, tiap dimensi — berlabel) diantrekan. **Server** mengunduh (`Markvu_photo`: alamat dicek ulang — https, host server foto
  Mark-Vu, tanpa port; pengalihan tidak diikuti; ≤ 5 MB & ≤ 25 MP; di-encode ulang ke WebP ≤ 1200 px di folder privat `skin/` seperti
  foto LineVu) ketika halaman hasil dibuka (`POST analisis-kulit/unduh_foto/<id>`, sesi dilepas) dan lewat cron harian
  (`markvu_foto`). Tiap foto paling banyak 5 percobaan; satu foto "diklaim" dulu agar halaman & cron tidak mengunduh dobel.
  Tampil di halaman hasil lewat URL bertanda tangan (*Menunggu diambil…* / *Foto tidak bisa diambil dari Mark-Vu*); alamat foto di
  server vendor tidak pernah ditampilkan atau ditulis ke log. Hapus hasil → baris & berkas foto ikut terhapus. Uji: gambar tiruan
  `tools/tests/fixtures/markvu/foto/` lewat `PF_MARKVU_FOTO_BASE`.
- **Menunggu data & Ambil ulang** (Tahap 2B, migrasi 104 kolom `markvu_checks.status`): bila tablet tidak bisa mengambil laporan
  (mis. wifi toko memblokir port 8871), halaman pindai menawarkan *Simpan tautannya dulu?* — toko, nama customer & persetujuan
  (`POST analisis-kulit/simpan_tautan`). Baris berstatus *Menunggu data* (tanggal cek, nomor cek, skor & ringkasan masih kosong;
  diurutkan menurut tanggal disimpan; filter & lencana sendiri; belum bisa dihubungkan). Halaman hasilnya menampilkan tombol
  *Ambil ulang* (`markvu.scan` dalam cakupannya) → `analisis-kulit/pindai?ulang=<id>` membaca tautan tersimpan otomatis; simpan
  melengkapi **baris yang sama** (`Markvu_model::complete`, dikunci `FOR UPDATE`) — toko, kota & BA tetap dari saat tautan disimpan,
  customer & foto diproses seperti simpan biasa. QR yang sama dipindai biasa → arahan ke *Ambil ulang* (simpan baru ditolak 409).
- **Laporan lengkap 3 sisi wajah** (Tahap 3A, migrasi 106): satu cek kulit = 3 sisi (depan/kiri/kanan), masing-masing dengan `cfxh`
  sendiri; QR menunjuk salah satunya. Setelah laporan sisi QR, tablet mengambil `GetCfxxkByCffz` (daftar sisi satu sesi `cffz`) lalu
  per sisi: laporan, `GetJffxResultItems` (Baumann), `GetPfjcResultItem` × 18 indikator (kode tetap dari
  `Markvu_full_report::INDICATORS`), dan sisi depan juga `GetFacePhotosNew` (9 jenis cahaya) — paling banyak 4 permintaan bersamaan,
  status menampilkan persen. Kiriman `lengkap` (JSON, ±300 KB, batas 2 MB) diperiksa `Markvu_full_report::read`: sesi sama dengan
  QR, kode toko & nomor cek tiap sisi cocok, jawaban indikator/Baumann/cahaya milik sisinya, angka dibatasi, teks tanpa tag; nama
  indikator, kategori & cahaya dari peta sendiri; rekomendasi produk alat diabaikan. Disimpan di `markvu_checks.data['lengkap']`
  (`sisi.depan|kiri|kanan`: skor, usia kulit, masalah, skor permukaan/dalam, rincian, teks, daftar tingkat, indikator, Baumann,
  riwayat skor) + `lengkap_pada`; `cfxh` tiap sisi di `markvu_check_sides` (unik) → QR sisi lain dari sesi yang sama dikenali
  *sudah disimpan* (pratinjau & simpan). Foto: depan = wajah + 9 cahaya (1200 px) + gambar tiap indikator (800 px,
  `markvu_photos.ukuran`), kiri & kanan = foto wajah; kolom `sisi`, `jenis`, `kode` untuk tampilan Tahap 3B. Unduhan foto di halaman
  hasil bertahap 12 foto per permintaan, diulang otomatis selama masih ada yang terunduh. Daftar sisi gagal diambil → tetap simpan
  ringkasan sisi QR. Hasil tanpa laporan lengkap menampilkan **Lengkapi laporan** (`markvu.scan` dalam cakupannya) →
  `analisis-kulit/pindai?lengkapi=<id>` membaca tautan otomatis lalu `POST analisis-kulit/lengkapi/<id>` (`Markvu_model::attach_full`,
  `FOR UPDATE`; QR harus sama; ringkasan, customer & foto lama tetap, foto baru diantrekan tanpa dobel). Metadata halaman hasil:
  *Isi laporan* (Lengkap · 3 sisi wajah / Ringkasan sisi wajah dari QR). Uji: `tools/tests/unit/markvu_lengkap.php`,
  `tools/tests/e2e/markvu-lengkap.js`.
- **Tampilan laporan lengkap** (Tahap 3B, tanpa migrasi; pratinjau & halaman hasil): kartu ringkasan (skor, usia kulit, masalah
  utama) dari **sisi depan** (`Markvu_full_report::main`; kolom `markvu_checks.skor/usia_kulit/masalah_utama` untuk daftar & grafik
  profil ikut sisi depan, juga saat *Lengkapi laporan*), catatan *Ringkasan dari foto sisi depan*. Lalu *Laporan per sisi wajah*
  (`markvu/_lengkap`): tab **Depan | Kiri | Kanan** berskor (pola `data-tabs` app.js); tiap sisi (`markvu/_sisi`) = skor, usia
  kulit & masalah serius/sedang/umum, indikator per 7 kategori (batang nilai berwarna tingkat; dibuka → rentang, uraian, perhatian,
  gambar analisisnya bila sudah terunduh), kartu **Baumann** (`markvu/_baumann`: tipe mis. OSPW, 4 sumbu dua kutub, kutub terpilih
  ditandai + teks pembaca layar), teks kesimpulan/perhatian/saran & riwayat skor di alat (bila ≥ 2). Foto (`markvu/_foto`)
  dikelompokkan: wajah per sisi, 9 jenis cahaya, gambar per indikator (dilipat), foto ringkasan lama; hasil tanpa laporan lengkap
  tetap tampil seperti sebelumnya.
- Gabung customer memindahkan hasil Mark-Vu (`Customer_merge_model::MOVE`) dan menganggapnya riwayat retail.
- Tautan asli membuka wajah & nomor HP customer bagi siapa pun pemegangnya: tampil hanya sebagai tombol *Buka laporan asli*
  (`rel="noopener noreferrer"`), tidak ditulis ke log, ekspor, atau pesan. Uji: `tools/tests/unit/markvu_laporan.php`,
  `tools/tests/e2e/markvu.js` (API dicegat, laporan fiktif `tools/tests/fixtures/markvu/`).

### LineVu (diarsipkan)

> **Diarsipkan (fitur 8, migrasi 052, 18 Nov 2026):** alat LineVu belum siap, jadi **impor ditutup** — `Analisis_kulit::IMPORT_OPEN = FALSE`: menu & tombol impor hilang, halaman impor 404, simpan / cari customer 410 (*"Analisis Kulit diarsipkan …"*). Izin `analisis_kulit.import` dicabut dari semua role & akun (barisnya tetap, berlabel *diarsipkan*); baca & hapus hanya Admin (`analisis_kulit.view_all`, `analisis_kulit.delete`). Admin tetap membuka daftar (berlabel arsip), detail, perbandingan & foto data lama, serta tautan dari Data Customer. **Membuka kembali:** ubah `IMPORT_OPEN` ke TRUE, beri lagi izin impor (mis. BA) di halaman Permission, lalu jalankan uji di `tools/tests/arsip/` (dipindah dari `e2e/`). Uraian di bawah menjelaskan fitur saat masih aktif. **16 Des 2026 (migrasi 082):** Primaderma Center memakai mesin yang sama di `/pdc/analisis-kulit` — lihat §16 *Analisis Kulit (LineVu) Primaderma Center*.

Hasil pemeriksaan mesin cek kulit **LineVu** disimpan per customer (migrasi 024–027). Menu *Analisis Kulit* di grup Utama.

- **Hak akses**: `analisis_kulit.import` (bawaan **BA & Admin**) — impor laporan & melihat hasil **di kotanya** + yang diinputnya sendiri (migrasi 026), sehingga customer yang datang lagi tetap bisa dibandingkan walau dilayani BA lain; `analisis_kulit.view_all` (bawaan **Admin**) — melihat semua hasil. Kota analisis (`skin_analyses.kota_id`) = kota toko kunjungan saat input, atau kota pembuat bila tanpa toko. Detail/foto/riwayat di luar cakupan → 404.
- **Hapus** (`analisis_kulit.delete`, bawaan **Admin saja**, migrasi 027): tombol *Hapus* (pemeriksaan terakhir, di judul halaman) dan *Hapus pemeriksaan lama ini* (di kotak perbandingan), keduanya dengan konfirmasi; menghapus pemeriksaan itu + hasil per metrik + 11 fotonya secara permanen. **Data customer tidak ikut terhapus** (dipakai juga LogBook). Setelahnya kembali ke hasil terakhir customer, atau ke daftar bila itu pemeriksaan satu-satunya. BA tidak melihat tombolnya dan permintaan langsung ke server ditolak (403).
- **PDF tidak diunggah.** Laporan LineVu (14 halaman, berupa gambar tanpa teks, tata letak tetap) dibaca **di browser** perangkat BA: PDF.js merender halaman, Tesseract.js membaca angka (OCR), tanda centang & titik merah tipe kulit dideteksi dari warna piksel. Semua posisi memakai template tetap di `assets/js/analisis-kulit.js` — bila LineVu mengubah tata letak laporannya, template ini yang disesuaikan. Template mengikuti **letak isi laporan** (gabungan gambar di halaman 1, diukur dari operator list PDF.js) sehingga laporan yang disimpan ulang dengan ukuran kertas atau skala lain (mis. *Simpan sebagai PDF* A4 di perangkat lain) tetap terbaca; laporan asli (Letter, isi di 66/39,84 pt, lebar 480 pt) dirender persis seperti sebelumnya (perbaikan 17 Des 2026: sebelumnya laporan A4 menghasilkan nama acak & ±32 kolom oranye). Library ada di `assets/vendor/` (`npm run vendor`, versi dikunci di `package.json`); server hanya perlu menyajikannya sebagai aset statis (termasuk `*.traineddata.gz`, lihat `.htaccess`).
- **Yang disimpan**: ringkasan (tanggal periksa, usia kulit, tipe kulit mesin, kemerahan 1–5, jerawat 1–5, kelembapan total/T/U %) di `skin_analyses`; 11 analisis (pori-pori … kilau kulit) di `skin_analysis_results` — rata-rata, status (Baik/Normal/Buruk; sebum Kering … Berminyak), dan **foto wajah** yang dipotong & dikompres di browser (WebP, sisi terpanjang 720 px, ±20 KB). Server memeriksa tipe/ukuran foto lalu **meng-encode ulang** dengan GD (`libraries/Skin_photo.php`) ke `<folder unggahan>/skin/<uuid>.webp`; foto hanya bisa dibuka lewat `analisis-kulit/foto/<id>/<metrik>` yang memeriksa izin.
- **Nilai per zona wajah (A–J) tidak dibaca, ditampilkan, maupun disimpan** — cukup rata-rata & status per analisis.
- **Kartu Skin tone** menampilkan rata-rata, status, **Skin tone tipe Fitzpatrick** (Tipe I–VI, `skin_analyses.fitzpatrick`) dan **Dark circle** (Level 1 hijau … 4 merah, `lingkar_hitam`). Skala skin tone di laporan (halaman 3) berjalan **gelap → terang** ("easy to tan" → "easy to burn"), kebalikan Fitzpatrick: lingkaran paling kiri = Tipe VI, paling kanan = Tipe I.
- **Tinjau sebelum simpan**: angka dengan keyakinan OCR < 80% (atau tanda centang yang tidak jelas) ditandai **oranye** sampai diubah BA. Semua kolom hasil wajib terisi; nilai di luar skala ditolak server.
- **Customer** dikenali dari **nomor HP** (tabel `customers` yang sama dengan LogBook). Customer lama: nama/gender/tanggal lahir/tipe kulit terisi dari profilnya; yang disimpan hanya kolom yang diisi, sehingga alamat & kebutuhan kulit dari LogBook tidak tertimpa. Customer baru: nama, gender & tanggal lahir diambil dari laporan (tanggal LineVu berformat bulan/tanggal/tahun) dan wajib diperiksa BA.
- **Produk yang dipakai** (opsional, migrasi 035, tabel `skin_analysis_products`): langkah 3 form impor — produk **Primaderma jenis Produk Jual yang aktif** yang sedang dipakai customer + **tanggal beli** (wajib per produk, tidak boleh setelah hari ini; maks. 20; produk yang sama digabung dengan tanggal terbaru). Pilihan produk bisa dicari dengan mengetik (nama/kode). Bila nomor HP customer lama dikenali, muncul **saran** (maks. 6, terbaru dulu) dari produk yang pernah dibelinya lewat LogBook atau tercatat di analisis sebelumnya, dengan tanggal pembelian terakhir — sekali ketuk menambah baris yang sudah terisi. Di halaman hasil tampil kartu *Produk yang dipakai* (tanggal beli + "dipakai ±n hari sebelum cek"); saat membandingkan, produk pemeriksaan lama & baru tampil berdampingan. Ikut terhapus bersama pemeriksaannya; produk yang pernah tercatat tidak bisa dihapus dari Data Master (cukup dinonaktifkan).
- **Persetujuan customer wajib** (UU PDP): dicentang BA, waktunya disimpan di `skin_analyses.persetujuan_pada`.
- **Toko** = kunjungan BA yang sedang berjalan saat menyimpan (kosong bila tidak ada, mis. Admin).
- **Customer yang datang lagi (2× atau lebih)**: setiap pemeriksaan disimpan sebagai baris baru, tidak ada yang tertimpa.
  - **Daftar Analisis Kulit = satu baris per customer** (pemeriksaan terakhir yang terlihat + jumlah cek), bukan satu baris per pemeriksaan.
  - **Lihat** (`analisis-kulit/lihat/<id>`) **selalu menampilkan hasil cek terakhir** customer: data customer paling atas, lalu dropdown **"Bandingkan dengan pemeriksaan lama"** (`?banding=<id>`, langsung diperbarui), ringkasan, dan 11 kartu analisis. Bila dibandingkan, **setiap kartu** menampilkan *Foto Lama vs Foto Baru*, *Kondisi lama vs baru*, *Rata-rata lama vs baru* (+ skin tone & dark circle di kartu Skin tone) beserta penilaiannya; ringkasan menjadi *lama vs baru* dan jumlah membaik/memburuk/tetap tampil di bawah dropdown. Membuka pemeriksaan lama dialihkan ke hasil terakhir yang dibandingkan dengan pemeriksaan lama itu; id di luar riwayat customer diabaikan; *Tutup perbandingan* kembali ke hasil terakhir saja. Admin bisa menghapus pemeriksaan lama dari kotak perbandingan. Tautan lama `analisis-kulit/customer/<id>` diarahkan ke hasil terakhir.
  - **Penilaian hanya dari status LineVu** (`Skin_analysis_model::verdict`): Buruk → Normal → Baik = *membaik*, sebaliknya *memburuk*, sama = *tetap*; sebum = *berubah* (skalanya kering ↔ berminyak, bukan baik/buruk). Selisih angka ditampilkan netral ("naik 4 / turun 3") tanpa penilaian aplikasi. Setiap penilaian berupa ikon + teks (tidak hanya warna).
  - Form impor: bila nomor HP dikenali muncul jumlah analisis sebelumnya + tautan *Lihat hasil sebelumnya* (tab baru agar hasil baca PDF tidak hilang), dan **peringatan** bila customer sudah punya pemeriksaan pada tanggal yang sama.
- **Kecepatan** (diukur, laporan contoh di PC 12 inti): baca PDF ±3,5 → ±1,5 detik. PDF.js & mesin OCR dipanaskan saat halaman impor dibuka; hanya area yang dibaca yang dirender (resolusi sama → hasil OCR identik); piksel dibaca asinkron dua halaman kemudian agar thread utama tidak menunggu GPU; render & OCR berjalan bersamaan dengan 2 worker OCR; foto diperkecil & di-encode WebP di luar thread utama. Rinciannya di komentar atas `assets/js/analisis-kulit.js`.
- **Foto di halaman Lihat** memakai **URL bertanda tangan** (`analisis-kulit/f/<uuid>.webp?e=&s=`, HMAC-SHA256, `libraries/Skin_photo_url.php`): dibuat hanya saat halaman yang sudah memeriksa izin dirender, lalu disajikan langsung oleh `index.php` **tanpa memuat framework/DB/session** (±20 ms per foto, bukan ±70 ms; 22 foto perbandingan ±2× lebih cepat). Berlaku 1–2 hari (dibulatkan per hari agar URL stabil & ter-cache), `Cache-Control: private, immutable` + ETag/304, `Cross-Origin-Resource-Policy: same-origin`. Tanda diubah / kedaluwarsa / file lain → 404; foto dihapus → 404 seketika. Kunci HMAC dibuat otomatis di `application/cache/skin-photo.key` (jangan ikut diunggah/di-commit; bila terhapus dibuat ulang dan URL lama tidak berlaku — cukup muat ulang halaman). Endpoint lama `analisis-kulit/foto/<id>/<metrik>` (cek izin penuh, kunci session dilepas lebih awal) tetap tersedia.
- **Impor ganda dicegah** lewat sidik SHA-256 PDF (`pdf_sha256`, unik). Browser hanya bisa menghitungnya di HTTPS/localhost — di `http://*.test` sidik kosong dan pencegahan tidak aktif.
- Akurasi pembacaan diuji dengan satu laporan contoh: semua angka & centang benar di Chrome, Edge & Firefox (±3 detik setelah mesin OCR termuat). Uji otomatis `tools/tests/e2e/analisis-kulit.js` mengirim data hasil langsung (tanpa PDF); untuk uji OCR otomatis diperlukan laporan contoh dari staf yang bersedia (bukan data customer).

## 12. Data customer

Menu **Data Customer** (permission `customer.view`, **semua role** termasuk BA PDC, Supervisor PDC & Admin PDC; migrasi 032, 034 & 071). Cakupan: **buku customer bersama** — semua customer se-Indonesia, dari toko retail maupun Primaderma Center, untuk semua role, termasuk BA (nomor HP utuh) — customer bisa belanja di beberapa toko, lintas kota. **Hanya lihat**; mengubah data hanya Admin. Filter kota & toko juga berisi semua kota/toko (di luar batas wilayah login).
- **Angka gabungan** (migrasi 070/071; satu angka sejak 17 Des 2026, [lembar keputusan](keputusan/2026-12-17-perbaikan-ui-data-customer.md)): kolom *Kunjungan* & *Total belanja* = retail (LogBook) + Primaderma Center. Ekspor tetap merinci: kolom Kunjungan/Belanja Retail & Kunjungan/Belanja PDC. *Terakhir datang* & status Aktif/Tidak aktif = aktivitas terakhir di unit mana pun.
- **Detail** (isi 17 Des 2026, [lembar keputusan](keputusan/2026-12-17-perbaikan-ui-data-customer.md); tata letak revisi UI 17 Des 2026, [lembar keputusan](keputusan/2026-12-17-revisi-ui-data-customer.md)): kepala profil (nama + lencana, kode · HP · gender & umur; Kembali, Follow up, Ubah data, menu ⋯ Gabungkan / Riwayat LogBook), tab bergaris bawah. *Ringkasan*: deret angka Total belanja · Transaksi · Rata-rata · Terakhir datang (retail + PDC); kiri Catatan (PDC), *Produk yang sering dibeli* (retail + PDC jadi satu daftar; barang Jubelio yang ditautkan ke Master Produk dihitung bersama produknya — migrasi 083), *Toko yang dikunjungi* (nama toko & "N kali · Rp total"); kanan *Boleh dihubungi?* (PDC), *Profil*, *Asal bergabung*. *Riwayat belanja* (belanja kasir PDC; semua peran sejak 25 Des 2026, sebelumnya hanya `pdc.serve`): deret angka, filter Cari produk & Periode, transaksi per bulan, tombol *Tampilkan N transaksi lainnya*. Tab *Analisis kulit* (Admin & `pdc.linevu`): rekap skin check, grafik Usia kulit | Kelembapan, grafik per metrik (dropdown sendiri) vs rata-rata kelompok usia 10 tahunan (≥ 3 hasil), *Bandingkan dua tanggal* (foto, skor, Baik/Normal/Buruk) — ganti metrik tanpa memuat ulang — grafik SVG dari server (`helpers/chart_helper.php`).
- **Ubah data customer** (Admin, izin `customer.edit`, migrasi 050): tombol *Ubah data* di halaman detail customer membuka modal nama, nomor HP, gender, tanggal lahir, wilayah berantai (provinsi → kota/kabupaten → kecamatan) & detail alamat (`POST customer/ubah/<id>`). Nomor HP milik customer lain & kecamatan tidak dikenal ditolak per kolom. **Nama & nomor HP ikut diperbarui di riwayat LogBook** customer itu; alamat di LogBook lama tetap seperti saat dicatat.
- **Tambah customer** (Admin & semua peran PDC, izin `customer.create`, migrasi 087 — [keputusan 20 Des 2026](keputusan/2026-12-20-tambah-customer-gabung-manual.md)): tombol *Tambah customer* di Data Customer (kedua daftar) membuka `/customer/tambah` — nama, nomor HP & gender wajib; tanggal lahir, tipe kulit, wilayah berantai & detail alamat opsional (`POST customer/simpan`, aturan validasi = Ubah data + gender wajib + tipe kulit). Untuk orang yang cek kulit di Primaderma Center tanpa belanja. `Customer_model::create_manual` (satu transaksi, nomor dikunci `FOR UPDATE`): nomor utama atau nomor lain hasil gabung yang sudah terdaftar ditolak per kolom dengan nama & kode pemiliknya; customer baru bergabung di toko Primaderma Center hari itu (kode SDA-PDC-…, `bergabung_via = 'Input manual'`, BA = penambah, `customer_toko` tanpa kunjungan/belanja), lalu profilnya dibuka. Tampil di daftar *Semua customer* dan di *Pembeli Primaderma Center* dengan segmen *Belum belanja* (revisi 23 Des 2026; sama untuk customer baru dari Analisis Kulit PDC); setelah belanja di kasir segmennya mengikuti RFM (sinkron Jubelio mengenali nomornya dan hanya mengisi kolom kosong). Data wilayah (`/wilayah/…`) kini juga untuk pemegang `customer.create`.

- **Kode customer** `KOTA-KODETOKO-NOMOR` (mis. `KDR-ANGGUN-000123`): kode kota & "Kode singkat" toko dari Data Master (huruf besar & angka saja, maks. 10 karakter), nomor urut **per toko** tempat bergabung (tabel `customer_urut`, aman untuk input bersamaan). Customer tanpa toko (mis. analisis kulit oleh Admin) → `KOTA-UMUM-…` dengan nomor per kota. Kode **tidak pernah berubah** walau nama/kode toko diganti atau customer pindah toko.
- **Asal bergabung** (sekali, saat customer pertama tercatat): tanggal, toko, kota, BA yang mencatat, dan lewat **LogBook** atau **Analisis Kulit**. Customer lama diisi migrasi 032 dari LogBook/analisis pertamanya (tanpa keduanya: tanggal dibuat).
- **Aktivitas** (diperbarui setiap LogBook/analisis, `Customer_model::record_activity`): jumlah kunjungan LogBook, total belanja, terakhir datang, toko & kotanya (kota disimpan agar daftar & cakupan wilayah cepat — lihat §10).
- **Status**: *Baru* = bergabung bulan ini; *Aktif* = datang (LogBook/analisis) dalam **90 hari** terakhir; *Tidak aktif* = lebih dari 90 hari (konstanta `Customer_model::INACTIVE_DAYS`). Kartu status di atas daftar sekaligus filter.
- **Toko yang pernah didatangi** (migrasi 034, tabel `customer_toko`, satu baris per customer × toko): kunjungan & total belanja dari LogBook, tanggal pertama & terakhir datang (analisis kulit ikut mencatat tanggal datang tanpa menambah kunjungan). Ditulis `Customer_model::record_activity`; data lama diisi migrasi 034 (dan `Migrate::demo`).
- **Daftar**: cari nama / no. HP / kode (atau nomornya saja), filter **kota & toko = bergabung di sana ATAU pernah datang ke sana** (customer yang belanja di 2 toko muncul di filter kedua toko), rentang tanggal bergabung; urut terakhir datang. Customer yang pernah ke lebih dari satu toko diberi keterangan "*n* toko". Pilihan toko mengikuti kota terpilih (toko di luar kota itu diabaikan). **Ekspor Excel** butuh `laporan.export` (BA tidak); kolom terakhir *Toko yang Pernah Didatangi* ("Toko (Kota); …", kunjungan terbanyak dulu).
- **Satu halaman untuk retail & PDC** (keputusan 16 Des 2026, [lembar keputusan](keputusan/2026-12-16-satu-data-customer.md)): pemegang `pdc.serve` melihat pilihan **Pembeli Primaderma Center | Semua customer** (`?daftar=pdc|semua`; awal mengikuti unit aktif) dan bagian PDC di profil (§16 *Pelanggan Primaderma Center*). Tim lapangan tidak melihat pilihan maupun bagian PDC.
- **Detail** `customer/lihat/<id>`: identitas & kode, asal bergabung, total belanja, profil kulit & alamat, **semua toko yang pernah didatangi** (kota, kunjungan, belanja, pertama & terakhir datang; penanda *Tempat bergabung* & *Paling sering*) beserta kunjungan terakhirnya, produk yang sering dibeli.
- Kode & asal bergabung juga tampil di **form LogBook** (saat nomor HP dikenali, kode tertaut ke profil), **detail LogBook**, dan **ekspor LogBook** (kolom Kode Customer, Bergabung, Toko & Kota Bergabung).

## 13. Navigasi halaman

- **Jejak navigasi (breadcrumb)** di atas judul semua halaman kecuali Dashboard dan halaman *Toko hari ini*: *Beranda › bagian menu › halaman menu › halaman ini* (mis. *Beranda › Pelanggan › Data Customer › KDR-GALUH-000007*). Dibentuk otomatis dari menu (`Layout::_breadcrumbs`, `config/menu.php`; bagian tanpa judul — Dashboard, Beranda & Tugas Hari Ini PDC, Analitik — tidak ikut); *Beranda* = beranda unit aktif (Retail: Dashboard, Primaderma Center: `/pdc`); halaman Akun memakai *Beranda › Akun › …*. Di HP nama bagian menu tidak ditampilkan agar ringkas.
- **Tombol Kembali** otomatis di halaman anak (detail surat, detail customer, detail Performa BA, detail kunjungan TL, detail/impor analisis kulit, buat surat, rekap stok, barang masuk / stok opname) — selalu paling kiri di baris aksi, menuju halaman induknya. Bila halaman dibuka dari daftar, Kembali mengembalikan daftar **dengan filter & posisi gulir yang sama**; bila ada isian yang belum disimpan, muncul konfirmasi dulu.
- **Pemilih unit kerja** (keputusan 14 Des 2026, [lembar keputusan](keputusan/2026-12-14-pemilih-unit.md), `core/Work_unit.php`, migrasi 072): akun yang memegang dua unit (Admin: izin `pdc.toko`) memilih **Retail | Primaderma Center** di bawah logo sidebar (desktop) atau di topbar (HP & tablet, HP: *Retail | PDC*; juga saat sidebar ciut). Sidebar, rel tablet & menu bawah HP hanya berisi menu unit aktif (`config/menu.php` `units`); item yang ada di kedua unit (Data Customer, Akun & Akses) = halaman umum; kartu *Umum* (Email & SMTP, Sinkron data pabrik, Kesehatan sistem) hanya di Pengaturan Retail. Unit aktif dibaca dari halaman yang dibuka (halaman Retail → Retail, `/pdc…` → Primaderma Center), jadi tautan langsung & notifikasi selalu membuka unit yang benar (notifikasi PDC berlabel *Primaderma Center*); halaman umum memakai unit terakhir. Unit terakhir disimpan di `users.unit_terakhir` → setelah login (juga di perangkat lain) Admin masuk ke beranda unit itu. Peran satu unit (BA, TL, MR, tim PDC) tidak melihat pemilih. Hanya navigasi: izin & batas wilayah tidak berubah.
- **Sidebar** (redesign 24 Des 2026, [lembar keputusan](keputusan/2026-12-24-sidebar.md); `config/menu.php`, `views/layouts/_sidebar.php`, `assets/js/sidebar.js`): menu dikelompokkan per bagian berjudul. **Retail**: Dashboard · *Tim Lapangan* (Kunjungan Toko / Kunjungan TL, Jadwal & Kehadiran) · *Pelanggan* (Data Customer, Input & Riwayat LogBook, Follow up, Analisis Kulit) · *Produk & Stok* (Permohonan Produk, Stok Toko, Selisih Stok, Laporan Kiriman) · *Kinerja* (Laporan Penjualan, Performa BA, Target & KPI, Analitik); kaki sidebar: *Data Master* & *Akun & Akses* (terlipat) + Pengaturan. **Primaderma Center**: Beranda, Tugas Hari Ini · *Pelanggan* (Data Customer, Follow up, Analisis Kulit) · *Rapikan Data* (Pembeli tanpa nomor, Pelanggan ganda) · *Penjualan* (Penjualan, Live selling, Tester) · **Analitik** dengan submenu Produk, Transaksi, Pelanggan, Profil kulit, Kampanye, Online (label tab halaman Analitik sama; submenu boleh berizin sendiri — Online `pdc.online`); kaki sidebar: *Akun & Akses* + Pengaturan PDC. Item tetap tampil per izin; bagian tanpa item yang boleh dibuka tidak tampil. Bagian terlipat terbuka sendiri bila memuat halaman aktif.
  - **Sidebar ciut** (desktop ≥ 1280px): tombol panel di kiri topbar menyempitkan sidebar menjadi rel ikon 72px — label muncul sebagai tooltip saat disorot/difokus (tetap dibaca pembaca layar), lencana jadi titik, judul bagian jadi garis di tempat yang sama (tinggi tetap, ikon tidak bergeser naik-turun), bagian terlipat & Analitik dibuka sebagai **flyout** (klik/Enter, tutup dengan Escape atau klik di luar). Pilihan diingat per peramban (cookie `pf_sidebar`, dibaca server supaya tidak berkedip saat halaman dimuat). Tablet tetap memakai rel ikon berlabel, HP memakai laci menu yang sama dengan sidebar lebar.
  - **Transisi halus** (26 Des 2026, [lembar keputusan](keputusan/2026-12-26-sinkron-online-sidebar.md)): saat ciut, teks/judul/lencana/pemilih unit memudar dulu (140 ms, `html.sb-anim`) lalu lebar menyusut; saat melebar, lebar dulu lalu teks muncul. Sidebar, isi halaman HP memakai laci menu yang sama dengan sidebar lebar. bilah bawah Input LogBook bergerak dengan kurva yang sama (280 ms); pemilih unit menyusut halus. Laci HP: lapisan gelap memudar masuk/keluar. Mengikuti *prefers-reduced-motion* (tanpa animasi).
  - **Kotak cari topbar** (tablet & desktop): mengetik menampilkan saran **menu** (termasuk isi bagian terlipat & submenu Analitik; dicocokkan dari awal kata, maks. 6) ditambah *Cari "…" di Riwayat LogBook* (Retail, peran dengan `logbook.view_all`) atau *di Data Customer* (lainnya). Panah atas/bawah + Enter membuka saran; Enter tanpa memilih = cari data (`?q=`). Tombol **/** memfokuskan kotak cari.
- **Urutan tombol header**: Kembali → aksi sekunder (Rekap, Ekspor Excel/PDF) → satu aksi utama (Tambah / Input / Buat / Impor) paling kanan. Tombol hanya muncul bila halaman dan izin pengguna memang memilikinya.
- **Halaman masuk & buat kata sandi baru** (revisi UI 25 Des 2026, [lembar keputusan](keputusan/2026-12-25-revisi-ui-login.md), `views/auth/_kerangka.php`): ilustrasi di atas + kartu putih (HP/tablet), panel kiri merah muda + tagline "Catat setiap konsultasi, rawat setiap pelanggan." (desktop). Masuk: email, kata sandi dengan tombol **Lihat**, **Ingat saya selama 30 hari** (jangan di tablet bersama). Salah kata sandi → "n percobaan lagi sebelum akun dikunci 15 menit"; percobaan ke-5 (per email, atau 30 per IP) dalam 15 menit langsung mengunci: form tetap tampil (HTTP 429 + `Retry-After`) dengan kotak gelap dan tombol **Terkunci · coba lagi mm:ss** yang menghitung mundur. Reset kata sandi oleh Admin sekaligus membuka kunci. Akun wajib ganti (baru / direset Admin) dibawa ke **Buat kata sandi baru** tanpa sidebar: kata sandi baru + ulangi, syarat tercentang langsung (min. 8, huruf besar/kecil & angka, kedua isian sama), **Simpan & masuk**; isian kata sandi sementara hanya diminta bila sesi tidak baru saja masuk lewat form (mis. lewat Ingat saya) dan hanya saat itu syarat "berbeda dari sementara" ikut tampil; tanpa isian itu, kata sandi yang sama ditolak server saat disimpan.
- **Halaman error** (keputusan 22 Des 2026, [lembar keputusan](keputusan/2026-12-22-halaman-error.md), `helpers/error_page_helper.php`): 403, 404, 419, 429, 500 & 503 memakai satu halaman penuh **tanpa sidebar** — ilustrasi maskot botol serum "Prima" (SVG orisinal inline, `views/errors/art/<kode>.svg`), kode besar, penjelasan, dan tombol (Ke Beranda, Kembali ke halaman sebelumnya — hanya bila asalnya situs sendiri —, Coba lagi / Muat ulang, Kembali ke halaman masuk). CSS & gambar inline, tanpa database, jadi tetap tampil saat aplikasi bermasalah. Permintaan AJAX mendapat JSON `{ok:false, message}`. **403** menyebut nama & peran akun; **404** sama untuk "tidak ada" dan "di luar wilayah"; **419** = token CSRF kedaluwarsa (sebelumnya 403 bawaan CI berbahasa Inggris); **429** = terlalu banyak permintaan (login yang dikunci kini tampil di form Masuk, lihat *Halaman masuk*); **503** = mode perawatan, aktif selama berkas `application/perawatan.flag` ada (lihat OPERASIONAL §3); CLI/cron tidak terpengaruh.

## 14. Sinkron data pabrik

- Data dari sistem pabrik (API United Farmatic) masuk otomatis **setiap jam**; Admin bisa menjalankannya kapan saja lewat **Pengaturan → Sinkron data pabrik** (`/pengaturan/pabrik`) **→ Sinkron sekarang**. Kartu itu menampilkan waktu, status (*Berhasil* / *Gagal* / *Belum pernah* / *Menyusul*) dan ringkasan terakhir tiap jenis.
- **Toko** (aktif sejak Des 2026): toko baru dari pabrik ditambahkan; nama, kota, alamat, koordinat & **status pabrik** (`stores.aktif_pabrik`) mengikuti pabrik; retailer tetap diatur di Data Master (toko baru berretailer *BELUM DITENTUKAN*). Toko yang diinput manual dengan **kode = kode toko pabrik** ikut tertaut. Kota baru dibuat otomatis. Toko yang tidak lagi ada di pabrik ditandai *ditutup pabrik* (ditahan bila jawaban pabrik diduga tidak lengkap). **Status aktif di Prima Field tidak lagi sama dengan status pabrik** — lihat §15; ringkasan sinkron memberi PERHATIAN bila toko yang ditutup pabrik masih punya BA.
- **Karyawan → akun** (aktif sejak Des 2026): akun BA, Team Leader & Manager Retail dibuat dan dinonaktifkan mengikuti pabrik, dicocokkan lewat **email kantor**, peran dari jabatan. Akun baru berkata sandi acak (Admin membagikannya lewat **Pengguna → Reset sandi**) dan wajib diganti saat login pertama; kota tugas tetap diatur Admin. Akun Admin tidak pernah diubah sinkron.
- **Jadwal & Kehadiran** (siap sejak Des 2026, menu **Riwayat & Laporan → Jadwal & Kehadiran**, semua peran): jadwal kunjungan dari sistem pabrik dicocokkan dengan absensinya → *Terjadwal* / *Hadir* / *Terlambat* (lebih dari 15 menit) / *Tidak hadir* / *Di luar jadwal*. Ringkasan per status bisa diklik untuk menyaring. BA melihat jadwalnya sendiri; TL jadwalnya sendiri + BA di kotanya; Admin & Manager Retail semua. Selama vendor belum mengisi jadwal, halaman menampilkan *Jadwal dari pabrik belum tersedia*.
- **Log absensi** (aktif sejak Des 2026, tab di **Jadwal & Kehadiran**, Admin & Manager Retail): jam masuk, jam pulang, durasi & validasi kunjungan tim dari sistem pabrik, 60 hari terakhir, dengan filter tanggal / validasi / tautan. Catatan disimpan dengan kode pabrik dan **ditautkan otomatis** ke akun & toko begitu kodenya cocok; yang belum cocok tampil sebagai "Belum dikenal · kode" (Admin: tombol **Tautkan**).
- **Kode pabrik** (29 Des 2026, migrasi 123, **Pengaturan → Kode pabrik**, Admin): absensi & jadwal pabrik memakai kode toko `STR-…` (berbeda dari kode toko `OTL…` di data toko) dan kode karyawan yang tidak dikirim di daftar karyawan, jadi semuanya tampil "Belum dikenal". Admin menautkan tiap kode ke toko / akun BA-TL sendiri, tanpa menunggu vendor; absensi & jadwal lama dan berikutnya langsung ikut, tercatat siapa & kapan, pilih kosong = lepas. **Saran** hanya bantuan validasi (tidak pernah ditautkan sendiri): toko = angka kodenya sama dengan kode pabrik toko (diuji pada data nyata: 9 dari 9 karyawan, 92% absensi jatuh di toko BA yang sama), karyawan yang absen di ≤ 5 toko = BA yang ditugaskan di toko itu, karyawan yang berkeliling (> 5 toko) = TL yang memegang kotanya; saran hanya bila satu calon jelas memegang minimal separuh dari ≥ 3 absensi, dan tiap kode menampilkan buktinya ("Absen di …" / "Berkeliling: … toko di … kota"). Pada data nyata 29 Des: 9 dari 9 kode karyawan sesuai daftar penugasan dari pengguna. Pilihan akun: BA, TL & Manager Retail aktif. Kartu Pengaturan menunjukkan jumlah kode yang belum ditautkan. Halaman Jadwal & Kehadiran kini berkolom **Nama BA**; kolom Jadwal disembunyikan selama pabrik hanya mengirim tanggal.
- **Menyusul:** produk — menunggu token dari vendor.

## 15. Penugasan BA & toko aktif

Keputusan 7 Des 2026 (migrasi 066): daftar toko dari pabrik adalah rekap **semua toko yang diajukan Team Leader**, jadi di Prima Field toko **aktif hanya bila ada BA-nya**.

- **Status aktif toko dihitung otomatis** (`Store_ba_model::refresh`): aktif = minimal satu **BA aktif** ditugaskan **dan** toko tidak *ditutup pabrik* (`stores.aktif_pabrik` ≠ 0; toko manual = `NULL`). Dihitung ulang setiap penugasan berubah, akun BA diaktifkan/dinonaktifkan, kota BA berubah, serta setiap sinkron toko & karyawan pabrik. Sakelar *Toko aktif* di Data Master Toko dihapus; toko baru dari Data Master nonaktif sampai ada BA.
- **Menu Data Master → Penugasan BA** (`penugasan-ba`, izin `penugasan.ba`: Admin, Manager Retail, Team Leader): daftar toko dengan BA yang bertugas & status (*Aktif* / *Belum ada BA* / *Ditutup pabrik*), cari & saring kota/status, tombol **Atur BA** per toko (kotak centang BA aktif, bisa dicari). TL hanya melihat toko & BA di kotanya; BA nonaktif yang sudah ditugaskan tetap tersimpan saat TL menyimpan.
- Menugaskan BA ke toko di kota yang belum termasuk kota tugasnya **menambahkan kota itu** ke kota tugas BA (`user_cities`, lihat §1 BA multi-kota) dan disebut di pesan/laporan. Sebaliknya, melepas kota dari BA (Pengguna / Data Master BA) ikut melepas penugasannya di toko kota itu.
- **Impor Excel** (Admin & Manager Retail, pemegang `wilayah.nasional`): **Unduh templat** (`penugasan-ba/templat`) berisi semua toko + email BA yang sedang bertugas; isi kolom **Email BA 1–3**, lalu **Impor Excel**. Setiap toko di berkas: BA-nya diganti **persis** sesuai berkas (kosong = tanpa BA → nonaktif); toko yang tidak ada di berkas tidak diubah. Toko dicocokkan lewat **Kode Toko (pabrik)** / kode toko, lalu **Nama Toko + Kota** (untuk toko manual). Email tanpa akun BA dan toko yang tidak ditemukan dilewati dan dirinci di laporan hasil impor. Berkas dibaca `Xlsx_reader` (tanpa ekstensi zip, maks. 5 MB / 5.000 baris).
- **Pilihan toko BA** (toko hari ini, Input LogBook, Stok Toko, form surat) = toko **aktif yang ditugaskan** kepadanya (`Master_model::stores_of_ba`). BA tanpa penugasan tidak ditahan di halaman toko hari ini.
- **Kunjungan Toko TL** tetap bisa memilih **semua toko di kotanya**, termasuk yang belum ada BA (TL yang mengajukan toko), kecuali yang ditutup pabrik (`Master_model::visitable_stores`).
- Data Master Toko menampilkan kolom *BA bertugas*; Data Master BA menampilkan *Toko ditugaskan*.
- Penugasan awal saat migrasi: dari riwayat toko hari ini & LogBook BA 60 hari terakhir. **Di server yang belum dipakai tim, semua toko menjadi nonaktif sampai penugasan diimpor** — impor berkas penugasan segera setelah migrasi 066.

## 16. Primaderma Center (PDC)

Keputusan 11 Des 2026 (migrasi 068, rancangan lengkap [RANCANGAN-PDC.md](RANCANGAN-PDC.md)): aplikasi Prima 360 dihentikan dan digabung ke Prima Field sebagai unit **Primaderma Center** — satu toko dengan tim sendiri. Tahap 1 (fondasi) memisahkan unit; customer, penjualan Jubelio, follow up, dan LineVu PDC menyusul di tahap berikutnya.

- **Toko PDC** (`stores.unit = 'pdc'`, toko lain `'lapangan'`): hanya satu, dibuat & diubah Admin di **Pengaturan → Toko & Tim** (`/pdc/pengaturan/toko`, izin `pdc.toko`; sebelum 22 Des 2026 di Beranda `/pdc`); nama disimpan HURUF BESAR, langsung aktif. Toko PDC **tidak tampil** di daftar toko lapangan mana pun (Data Master Toko, Penugasan BA, toko hari ini, Stok, Kunjungan TL, laporan) dan tidak bisa diubah, dihapus, ditugasi BA lapangan, atau dikunjungi TL lewat jalur lapangan. Hitung ulang status toko (penugasan BA) dan sinkron toko pabrik tidak menyentuhnya.
- **Peran terpisah** `ba_pdc`, `supervisor_pdc`, `admin_pdc` (BA PDC, Supervisor PDC, Admin PDC): dipegang orang yang berbeda dari tim lapangan; akun dibuat manual di Pengguna & Role (tidak terdaftar di sistem pabrik). Beranda mereka = `/pdc` (ringkasan Primaderma Center; `/dashboard` mengarah ke sana); tanpa izin lapangan (LogBook, stok, tester, surat permohonan, target, Kunjungan TL, jadwal/absensi pabrik) dan tanpa memilih toko hari ini.
- **Fail-closed:** `Region_scope::city_ids()` mengembalikan wilayah kosong untuk peran PDC, jadi walau akun PDC diberi izin lapangan atau `wilayah.nasional`, data lapangan tetap tidak terlihat.
- **Siapa melihat apa:** TL dan Manager Retail **tidak** melihat data PDC; hanya **Admin** yang melihat kedua unit.
- **Sinkron karyawan pabrik** melewati akun PDC (dilaporkan "akun Primaderma Center tidak diubah") dan tidak menonaktifkannya walau emailnya tidak ada di data pabrik.
- Rollback migrasi 068: akun PDC dinonaktifkan & dijadikan BA, toko PDC dinonaktifkan.

### Penjualan POS dari Jubelio (migrasi 069, Tahap 2)

- **Sumber:** hanya transaksi kasir **JUBELIO-POS** (order selesai); pesanan Shopee & Tokopedia ditarik terpisah (*Pesanan online
  dari Jubelio* di bawah). Cron per jam + tombol *Sinkron
  sekarang* (izin `pdc.sync`: Admin & Admin PDC); riwayat lama ditarik bertahap 31 hari per jalan sampai awal memakai
  Jubelio. Rincian & pemasangan: [OPERASIONAL.md §5](OPERASIONAL.md).
- **Customer** (aturan C1–C6): nomor dinormalisasi ke 08…, nomor tersamar/tidak valid bukan customer, 1 nomor = 1 customer,
  customer lama hanya dilengkapi kolom kosong, nama HURUF BESAR. Kode customer baru **SDA-PDC-000001** dst. (tetap, tidak dari
  kode kota); customer retail yang belanja di PDC tetap memakai kode retailnya.
- **Beranda Primaderma Center** (`/pdc`, semua akun unit PDC; sejak 22 Des 2026 ringkasan modul lain —
  [lembar keputusan](keputusan/2026-12-22-beranda-pdc.md), `models/Pdc_home_model.php`; tata letak dari contoh tampilan): judul
  nama toko · *Primaderma Center* · tanggal; **Perlu tindakan hari ini** (follow up jatuh tempo, tiap bagian Tugas Hari Ini,
  pembeli tanpa nomor, tester; baris 0 disembunyikan, semua 0 → *Semua beres hari ini*) + tombol *Mulai follow up*; deret angka
  (omzet hari ini, omzet bulan ini vs 1 s.d. tanggal yang sama bulan lalu, transaksi bulan ini `pdc.sales` — tanpa izin itu
  follow up jatuh tempo — dan cek kulit bulan ini `pdc.linevu`); grafik **Omzet toko per bulan** (`pdc.sales`; 6 bulan, bulan
  berjalan berwarna aksen, Omzet | Transaksi tanpa JavaScript — `views/pdc/_omzet_bulanan.php`, `Pdc_sales_model::monthly`) di
  samping **Pelanggan** per segmen (bilah berwarna); **Produk terlaris bulan ini** di samping **Aktivitas lain** (follow up 30
  hari, live selling — tim untuk `pdc.live_verify`, selain itu milik sendiri). *Informasi toko* & *Tim* ada di
  Pengaturan → **Toko & Tim**; bila toko PDC belum dibuat Beranda menampilkan peringatan. Sinkron Jubelio hanya di Pengaturan →
  Sinkronisasi; kartunya **merah** bila sinkron sukses terakhir > 3 jam lalu atau 3 kali
  gagal berturut-turut; Admin & Admin PDC mendapat notifikasi sekali per masalah dan saat pulih. Galat sesaat Jubelio (HTTP
  502/503/504/429, tidak bisa dihubungi) dicoba ulang sekali ([OPERASIONAL.md §5](OPERASIONAL.md)).
- **Pemisahan** (migrasi 070 & 071, 12 Des 2026 — *satu identitas, aktivitas terpisah*): identitas customer & Analisis Kulit
  dipakai bersama, dan **Data Customer adalah buku bersama** yang dilihat semua peran (lapangan & PDC, hanya lihat — §12). Angka
  kunjungan & belanja dipisah per unit (retail di `customers`, PDC di `customer_toko` toko PDC). Daftar toko, stok, LogBook,
  laporan, dashboard & target tetap per unit. Barang PDC memakai kode & nama Jubelio, tidak ditautkan ke Master Produk retail.

### Pesanan online dari Jubelio (migrasi 110, Pembeli Online PR 1)

Keputusan 25 Des 2026: [lembar keputusan](keputusan/2026-12-25-pembeli-online-pdc.md). Dasar data untuk menu *Pembeli Online* &
tab Analitik *Online* (PR berikutnya).

- **Sumber:** pesanan **selesai** dari toko `config/jubelio.php` → `kanal_online` (SHOPEE – Primaderma Official Store,
  Shop | Tokopedia – Primaderma, TOKOPEDIA – Primaderma (TTS)) di perusahaan Jubelio yang sama dengan POS. Toko lain (INTERNAL,
  JUBELIO STORE) tidak ditarik. Tabel POS (`jubelio_orders`) tidak berubah.
- **Kapan:** ikut Cron `jubelio` per jam, **setelah sinkron POS berhasil** (POS gagal — mis. akun di perusahaan lain — = tahap
  online tidak berjalan). Tanpa tombol & tanpa cron baru. Pesanan 31 hari terakhir dulu, lalu riwayat mundur 31 hari per langkah
  sampai `mulai_online` (1 Jul 2025). Daftar pesanan Jubelio tidak memuat pembeli & wilayah, jadi detail tiap pesanan baru/berubah
  dibaca satu per satu — paling banyak **300 detail atau 4 menit per jalan** (`online_batas`); bila batas tercapai, rentang yang
  sama diulang di jalan berikutnya (pesanan tersimpan yang tidak berubah dilewati). Riwayat ±20 ribu pesanan lengkap dalam ±3 hari.
  Detail yang dijawab 404 dilewati ("tidak ditemukan").
- **Pesanan masih berjalan** (migrasi 116, `models/Online_running_model.php`, tabel `online_orders_berjalan` +
  `online_berjalan_items`): setelah pesanan terbaru, daftar `sales/orders/` 14 hari terakhir (terbaru dulu) dibaca; status
  internal **PROCESSING** (diproses / siap kirim, termasuk COD belum dibayar) & **SHIPPED** (dikirim kurir, menunggu konfirmasi
  terima — ditambahkan 27 Des 2026 setelah cek API) yang tidak batal disimpan — tanggal,
  platform, nilai barang, status kanal, kode & pcs barang, tanpa data pembeli. PENDING (belum dibayar) & batal tidak disimpan;
  detail dibaca sekali, jalan berikutnya hanya statusnya diperbarui. Dibuang saat Selesai (masuk `online_orders`), batal, atau
  lewat 14 hari. Hanya dipakai grafik penanda Laporan; daftar pembeli, siklus, & laporan lain tetap pesanan Selesai. Galat daftar
  ini hanya dicatat di ringkasan ("Pesanan berjalan belum terbaca"), sinkron tetap berhasil.
- **Pembeli** (`online_buyers`): satu per **platform + ID pembeli marketplace** (`buyer_id`); dua toko Tokopedia = satu platform.
  Username hanya Shopee; nama apa adanya (Tokopedia tersamar). Ringkasan (pesanan pertama/terakhir, jumlah, total) dihitung ulang
  tiap pesanannya tersimpan; **domisili = wilayah pesanan terakhir**. Pesanan tanpa ID pembeli tetap tersimpan tanpa pembeli.
- **Nilai belanja** = jumlah baris barang (setelah diskon barang, **tanpa ongkir**; baris yang dibatalkan dilewati); sub total,
  diskon, ongkir, grand total, kurir & COD tetap disimpan per pesanan (`online_orders`, barang di `online_order_items`).
- **Wilayah:** teks asli provinsi/kota/kecamatan + kode `wil_*` bila cocok (`libraries/Region_match.php`: "Kab." = Kabupaten,
  "Kota Adm." = Kota Administrasi, DKI/DI; nama kota tanpa jenis dipakai bila hanya satu, bila ganda dipilih dari kecamatannya).
  Tidak yakin = kode kosong, teks asli tetap tampil. Revisi UI 27 Des 2026 (PR D, tanpa migrasi): nama dibandingkan tanpa spasi
  ("Gunung Kidul" = Gunungkidul), akhiran kode kurir kecamatan dibuang ("Lengkong-BDO"), "Trenggalek Kota" = Trenggalek, provinsi
  salah ketik dikenali dari kata terakhir bila satu-satunya (bukan kata arah), dan kota yang bukan nama kabupaten (ibu kota kabupaten
  seperti "Kepanjen", atau "Jakarta") dicari lewat kecamatan pengiriman lalu kecamatan bernama kota itu di provinsi yang sama —
  masing-masing hanya bila tepat satu kabupaten. Setiap sinkron online mencocokkan ulang teks yang kodenya masih kosong
  (`Online_order_model::rematch`; ringkasan sinkron menyebut *wilayah N pembeli kini dikenali*), jadi data lama ikut membaik.
- **Data minimal:** tanpa alamat lengkap, nama penerima, nomor HP (tersamar marketplace).
- **Pengaturan → Sinkronisasi:** kartu *Pesanan online dari Jubelio* (`views/pdc/_jubelio_online.php`) — pesanan tersimpan per
  platform, pembeli, pesanan terakhir, riwayat tersedia sejak, catatan sinkron terakhir; kartu **merah** bila sukses terakhir
  > 3 jam lalu atau 3 kali gagal berturut-turut. Kesehatan & catatan terpisah dari POS (`jubelio_sync_runs.jenis = 'online'`),
  tanpa notifikasi lonceng.
- **Tombol Sinkron sekarang** (26 Des 2026, [lembar keputusan](keputusan/2026-12-26-sinkron-online-sidebar.md)): di kartu itu
  dan di kepala *Pembeli Online*, untuk izin `pdc.sync` (Admin & Admin PDC) — POST `pdc/online/sinkron`
  (`Jubelio_online_sync_model::run_now`). Karena tidak didahului sinkron POS, tombol **mengecek perusahaan Jubelio sendiri**
  (`_check_company`) lalu membaca paling banyak `NOW_DETAILS` = 100 pesanan baru / ±60 detik; sisanya berlanjut di Cron per jam.
  Kunci MySQL yang sama dengan Cron: bila sedang berjalan, tombol menjawab "dilewati". Kepala Pembeli Online menampilkan
  *Sinkron … lalu* dengan titik hijau / kuning (lewat `STALE_HOURS`) / merah (atau *Sinkron gagal … · Lihat detail* ke Pengaturan →
  Sinkronisasi) di Pembeli Online & tab Siklus & paket untuk semua pemegang `pdc.online` (trait `core/Online_sync_state.php`).
- **Izin** `pdc.online` (Admin, Admin PDC, Supervisor PDC) untuk menu *Pembeli Online* di bawah & tab *Siklus & paket* Analitik PDC.

### Pembeli Online (migrasi 110, Pembeli Online PR 2 — tanpa migrasi baru)

Menu **Pelanggan → Pembeli Online** (`/pdc/online`, izin `pdc.online`: Admin, Admin PDC, Supervisor PDC; `controllers/Pdc_online.php`).

Sejak Analitik gabungan PR 7B halaman ini tanpa tab: Laporan dialihkan ke Laporan Analitik kanal Online, Pola produk menjadi tab
*Siklus & paket* Analitik PDC. Kepala `pdc/_online_head.php`: judul, status sinkron + *Sinkron sekarang* + Kembali + Ekspor Excel
di kanan. Pemilih periode (`partials/period.php`, juga Penjualan & Analitik) berupa grup segmen.

- **Periode** sama dengan Analitik PDC (Bulan ini, Bulan lalu, 3 / 12 bulan, rentang sendiri) — di Daftar hanya untuk segmen
  *Pertama kali di periode ini* & kolom ekspor "di Periode". Daftar memuat **semua pembeli** yang cocok saringan (keputusan
  26 Des 2026, seri Pembeli Online v2 PR 1); pesanan tanpa ID pembeli tidak ikut. Kartu ringkasan pindah ke tab Laporan (PR 4).
- **Laporan** — *dihapus di Analitik gabungan PR 7B (lihat bagian Analitik gabungan — tab Siklus & paket); uraian di bawah sejarah.* (seri v2 PR 4, tanpa migrasi; dulu tab *Online* Analitik PDC — `/pdc/analitik/online` dialihkan ke sini beserta
  saringannya; `controllers/Pdc_online_laporan.php`, `models/Online_analytics_model.php`): pilihan kanal (Semua / Shopee /
  Tokopedia) · ringkasan vs periode lalu: pesanan, omzet (nilai barang tanpa ongkir), rata-rata per pesanan, pembeli, **pembeli
  kembali** (% pembeli periode ini yang pesanan pertamanya sebelum periode; *N kembali · N baru*; lencana *cek* bila data online
  baru mulai < 90 hari sebelum periode) · **Mulai menghilang** (jumlah hari ini + 5 belanja terbesar dengan batang *sudah N hr* vs
  jarak biasanya & lencana *data tipis*, *Lihat semua* → segmen Mulai menghilang urut belanja) · **peta panas hari × jam** (waktu pesanan dibuat; sel
  teramai disebut) dengan *Bandingkan dengan toko fisik* (peta kasir PDC periode sama; partial `pdc/_peta_jam.php`) · **area
  pembeli** provinsi → kota → kecamatan menurut domisili, urut pembeli / pesanan / omzet / pembeli ulang, wilayah tak dikenal tampil
  teks asli, *Lihat pembeli* ke Daftar tersaring · **tren 12 bulan** (batang pesanan per bulan bertumpuk per kanal; omzet, pembeli
  baru & kembali per bulan; catatan bila awal data jatuh di rentang ini) · **5 produk terlaris** (tabel urut nilai; pcs per kanal,
  pcs kasir toko fisik untuk kode sama & porsi online) · **Arti istilah** (selalu terbuka). Tata letak revisi UI 27 Des 2026 (PR B):
  kartu berpasangan di layar lebar — saran + penanda, peta jam + mulai menghilang, area + tren, produk + istilah.
  Revisi UI PR G (27 Des 2026, tanpa migrasi): baris **Lompat ke** (tautan ke tiap bagian; *Dampak penanda* hanya bila ada
  penanda), chip naik / turun berlatar di kartu ringkasan (`trend_persen(…, 'chip')`) + *lalu N*, **banner hari sepi**
  (`Online_marker_model::gap_of`): rata-rata pesanan per hari 3 hari terakhir (tanpa hari ini) < 25% rata-rata 14 hari
  sebelumnya — Selesai + masih berjalan, semua kanal, pembanding minimal 4 pesanan per hari — tampil bila periode sampai ke hari
  sepi itu, dengan lencana *cek* di Pesanan & Omzet dan tombol *Cek sinkron Jubelio* (Pengaturan → Sinkronisasi, bila berizin);
  daftar penanda berjumlah, penanda terpilih bergaris aksen, *Lihat dampak* & *Hapus* di menu ⋮.
  Revisi UI PR I (27 Des 2026, tanpa migrasi): urutan bawah peta jam + mulai menghilang, *Berapa yang belanja lagi?* + tren,
  area + produk, lalu Arti istilah selebar halaman (3 kolom). *Mulai menghilang* berjumlah di judul, baris *N× belanja* + *tiap N hr
  · sudah N hr*. **Tren per bulan**: bulan tanpa pesanan disembunyikan (batang & tabel), angka pesanan di atas batang (≥ sm),
  catatan bulan *mulai <tanggal>* / *belum lengkap* / *bulan penuh* + peringatan *jangan bandingkan total bulanannya apa adanya*.
  **Area** jadi daftar berbatang (nilai urutan terpilih + angka lain di bawahnya). **Produk** jadi daftar bernomor dengan satu
  batang porsi online (merah) vs toko fisik (hijau), *N online · N toko · N% online*; rincian Shopee / Tokopedia di tooltip.
- **Laporan 2** — *penanda & dampak kini di Laporan Analitik; saran, pelanggan lama & Unduh PDF halaman ini dihapus di PR 7B.* (seri v2 PR 5, migrasi 115; `models/Online_marker_model.php`, partial `pdc/_online_penanda.php`):
  - **Yang perlu dilakukan** (dulu *Rekomendasi*) di atas laporan: saran otomatis dari angka halaman (`Online_analytics_model::advice`)
    — waktunya belanja lagi, mulai menghilang, porsi pembeli kembali turun ≥ 5 poin, omzet turun ≥ 10%, jam teramai, pembeli baru >
    kembali; tiap saran berlencana angka dan bertombol ke segmen / Pola produk / penanda / peta jam.
  - **Penanda** (`online_markers`): perubahan harga (naik atau turun) / promo / kampanye / lainnya, tanggal mulai (+ selesai),
    barang opsional; tampil bila bersinggungan dengan periode. Tambah (POST `analitik/laporan/penanda`) & hapus lewat konfirmasi
    — izin `analitik.penanda` sejak migrasi 118 (dulu `pdc.online`); pembuat dicatat. Berlaku untuk Semua / Offline / Online.
  - **Apa yang terjadi setelah …?** (PR E 27 Des 2026, partial `pdc/_online_banding.php`, tanpa migrasi): penanda terbaru yang
    sudah mulai tampil otomatis, penanda lain dipilih dari daftar (`?penanda=`). *Bandingkan* 7 / 10 / 14 hari sebelum & sesudah
    (`?hari=`, bawaan 10). Kalimat judul (`Online_marker_model::story`): arah pesanan per hari + penjelasan omzet (omzet turun
    lebih sedikit = tiap pesanan bernilai lebih besar); lencana bila salah satu sisi < 7 hari. Grafik batang harian bersumbu Y,
    garis putus-putus + label tiap penanda di rentang, warna sebelum / sesudah / tidak dibandingkan / promo diabaikan (arsir),
    angka hari itu saat disorot, difokus, atau disentuh. Kartu Sebelum · Sesudah · Perubahan (pesanan, omzet, pcs barang, rata-rata
    per pesanan) dan daftar *Penanda di grafik ini*. Hanya hari dengan harga yang sama yang dibandingkan
    (`Online_marker_model::limits`): hari sebelum perubahan harga lain terakhir dan mulai perubahan harga berikutnya tidak
    dihitung. *Abaikan <tanggal> (<promo>)* (`?abaikan=1`) mengeluarkan hari promo lain; hari belum lewat tidak dihitung, dan
    hari ini (`Online_marker_model::FRESH` = 1) ditandai *belum selesai* (arsir abu). Pesanan dihitung dari yang Selesai +
    masih berjalan (migrasi 116), jadi hari-hari terakhir tidak tampak sepi (PR E sempat memakai 7 hari terakhir).
    Ikut pilihan kanal.
    Revisi UI PR H (27 Des 2026, tanpa migrasi): kepala *Dampak penanda* dengan pemilih penanda (tombol bersebelahan, pengganti
    daftar *Penanda di grafik ini*) + *Bandingkan*; angka pesanan di atas batang (layar ≥ md); masa berlaku perubahan harga yang
    punya tanggal selesai diarsir merah muda; hari sepi dari banner (`gap`) ditandai *data belum lengkap* dan tidak dihitung.
    **Panel kesimpulan** (`Online_marker_model::verdict`): *Sudah bisa disimpulkan* (kalimat judul + kartu Perubahan) hanya bila
    ≥ 7 hari sebelum & sesudah lengkap (`MIN_DAYS`), tidak ada hari data belum lengkap, dan tidak ada promo / kampanye / lainnya
    di hari yang dibandingkan; selain itu *Belum bisa disimpulkan* dengan judul alasan pertama (Tunggu data lengkap · Pembanding
    terlalu pendek · Dampaknya bercampur · Belum bisa dibandingkan) dan daftar syarat ✓ / ✗.
  - **Apakah pembeli kembali belanja?** (PR F 27 Des 2026, partial `pdc/_online_kembali.php`, tanpa migrasi): *N dari 10 pembeli
    adalah pelanggan lama* + gambar 10 orang (terisi = pelanggan lama) untuk periode ini & periode lalu, kalimat naik / turun / sama
    (`Online_analytics_model::loyal`), kartu jumlah pelanggan lama & pembeli baru. **Pelanggan lama** = pembeli periode ini yang
    sampai akhir periode sudah ≥ 2 pesanan — pernah belanja sebelum periode, atau ≥ 2 pesanan di dalamnya
    (`Online_buyer_model::_loyal`); beda dengan *Pembeli kembali* (belanja pertama sebelum periode). Catatan awal data sama dengan
    lencana *cek*. Ikut pilihan kanal; pesanan Selesai saja.
    Revisi UI PR I: judul *Berapa yang belanja lagi?*, separuh lebar di samping tren; periode satu bulan kalender disebut nama
    bulannya (*N dari 10 pembeli Desember …*), kotak berwarna pelanggan lama / pembeli baru (*· lalu N*), catatan menyebut persen
    *Pembeli kembali* di atas sebagai pembanding.
  - **Unduh PDF** = cetak browser (Simpan sebagai PDF): tombol, saringan & tautan disembunyikan, periode + pembanding + kanal +
    tanggal cetak ditulis di atas.
- **Segmen** (tombol di atas saringan; *Semua*, *Waktunya belanja lagi* & *Mulai menghilang* memuat jumlah pembeli menurut saringan
  lain yang aktif; pilihan periode hanya tampil di segmen *Pertama kali*): Semua · *Waktunya belanja lagi* (hari sejak belanja terakhir antara 1× dan 2× jarak
  biasanya, paling sedikit sampai hari ke-30) · *Pelanggan lama* (≥ 2×) · *Baru* (1×) · *Pertama kali di periode ini* · *Mulai menghilang* (> 2× jarak biasanya **dan > 30 hari**
  — `GONE_DAYS`, keputusan 29 Des 2026: pembeli flash sale tiap 1–3 hari tidak langsung dianggap hilang —, minimal 3 hari belanja) · *Reseller* (diputuskan Ya, atau kemungkinan reseller yang belum diputuskan). Rumus di
  `Online_buyer_model::SEGMENT_SQL` & `RESELLER_SQL`, dipakai saringan & lencana status.
- **Saringan** (`libraries/Online_buyer_filter.php`): cari username / nama / ID pembeli / nomor pesanan · platform · toko ·
  pernah membeli barang · **daerah** (pohon provinsi → kota → kecamatan dengan jumlah pembeli, centang beberapa sekaligus; kode
  wilayah domisili, yang tidak dikenali tidak ikut) · berapa kali belanja (1× / 2–4× / 5–19× / 20× ke atas) · total belanja
  (rentang) · tidak belanja lagi ≥ 30 / 60 / 90 hari · tertaut customer. Satu baris tombol bertingkap (`details[data-pop]`;
  pilihan sekali ketuk langsung diterapkan, Daerah & Total belanja lewat *Terapkan*; di HP panel jadi lembar bawah), barang &
  customer di *+ Saring lainnya*. Label saringan aktif di baris hasil bisa dihapus satu per satu atau *Hapus semua saringan*.
- **Daftar** 50 per halaman (pilihan 20 / 50 / 100, `?per=`; nomor halaman dengan halaman pertama & terakhir) — logo platform
  (revisi UI PR K: `assets/img/kanal/shopee.svg`; Tokopedia = berkas TikTok Shop `shoptokopedia.svg` bertulisan putih, jadi
  ditampilkan di kotak gelap dan dipotong ke ikon not; satu logo untuk dua toko Tokopedia), username + nama (Tokopedia: *Nama disamarkan Tokopedia*), lencana *Baru* 1× / *Mulai kembali* 2–4× / *Sering belanja* 5–19× /
  *Loyal* 20×+ & *Waktunya belanja lagi* / *Menghilang* / *Reseller* / *Reseller?*, kecamatan & kota — wilayah tak dikenal ditandai *belum
  dikenali* —, berapa kali & total belanja seumur, terakhir belanja + *N hari lalu*, **jarak biasanya** *tiap N hari* (2 hari belanja:
  *baru 1 jarak*)); urut Terbaru / Belanja terbesar / Paling sering.
- **Ekspor Excel** hasil saringan (izin `pdc.export`: Admin & Admin PDC; tercatat di Log Ekspor) — untuk promo di dalam aplikasi
  marketplace.
- **Profil** `/pdc/online/{id}`: **perkiraan belanja lagi** (pesanan terakhir + jarak biasanya; status sama dengan segmen daftar —
  `Online_buyer_model::cycle`) dengan **teks pengingat** untuk chat Shopee / Tokopedia + tombol *Salin* bila sudah waktunya ·
  total belanja, pesanan, rata-rata, biasanya belanja tiap ±N hari · **belanja per bulan** (12 bulan, batang) · riwayat belanja
  per bulan (barang, kurir, COD, ongkir, kota kirim) dengan **saringan produk** (`?barang=`) · domisili · 5 produk paling sering
  dibeli.
- **Reseller** (seri v2 PR 2, migrasi 113): sistem menandai *kemungkinan reseller* bila satu baris barang ≥ 3 pcs di ≥ 2
  pesanan; tim PDC (`pdc.online`) memutuskan *Ya, reseller* / *Bukan reseller* di profil (POST `pdc/online/reseller`; siapa &
  kapan dicatat di `online_buyers.reseller*`). Putusan Bukan mengeluarkan pembeli dari segmen Reseller walau tanda otomatis ada.
- **Tautkan ke customer**: cari customer (nama / nomor / kode, ≥ 3 karakter) → *Tautkan* (konfirmasi). Satu pembeli → satu
  customer; satu customer boleh punya beberapa akun marketplace. Siapa & kapan menautkan / melepas dicatat. Setelah tertaut,
  tab *Riwayat belanja* profil Data Customer menampilkan bagian **Belanja online** (akun + 10 pesanan online terbaru) — hanya
  untuk pemegang `pdc.online`.
- **Pola produk** (seri v2 PR 3, migrasi 114; sejak PR 7B tab **Siklus & paket** Analitik PDC — `/pdc/analitik/laporan/siklus`, alamat lama `/pdc/online/pola` dialihkan;
  `controllers/Pdc_online_pola.php`, `models/Online_pattern_model.php`). Pesanan reseller & kemungkinan reseller **tidak dihitung**
  kecuali sakelar *Ikutkan pesanan reseller* dinyalakan (`?reseller=1`) — borongan bukan pola pemakaian.
  - **Siklus beli ulang** per barang = median jarak hari antar-pembelian barang yang sama oleh pembeli yang sama **dibagi pcs
    pembelian sebelumnya** (2 pcs = habis 2× lebih lama); jarak < 7 hari diabaikan, butuh ≥ 3 jarak (ambang sama dengan saran
    lama pakai, `Pdc_item_model`). **Angka sendiri** = lama pakai di Pengaturan → Produk (`pdc_item_durations.hari`, izin
    `pdc.settings`) — satu angka untuk toko & online, menggantikan angka data. *Perlu diingatkan* = sejak beli terakhir sudah lewat
    **85%** siklus × pcs terakhir (*Diingatkan hari ke-*, sebelum habis), belum sampai 2× — 85% hanya di Pola produk, segmen Daftar
    tetap mulai 1×. Revisi UI 27 Des 2026 (PR C): 4 kartu (barang bersiklus, perlu diingatkan, pasangan terkuat, pembelian pertama
    terbanyak); tabel siklus berurutan *Perlu diingatkan / Siklus terpendek / Paling yakin* (`?urut=`), batang siklus, **Keyakinan**
    (Tinggi ≥ 10 jarak, Sedang 6–9, Rendah < 6, atau *Angka sendiri*), 15 barang dulu lalu *Tampilkan N barang lainnya* (`?semua=1`).
  - **Detail barang** `/pdc/analitik/laporan/siklus/produk?kode=`: sebaran jarak (0–14 / 15–29 / 30–44 / 45–59 / 60–89 / ≥ 90 hari), sumber
    siklus + tautan atur lama pakai, daftar pembeli yang perlu diingatkan (tautan profil untuk salin teks pengingat).
  - **Produk pembuka**: barang di hari belanja pertama pembeli; % kembali ≤ 90 hari & % jadi pelanggan tetap (≥ 5×) dihitung dari
    pembeli yang belanja pertamanya ≥ 90 hari lalu (*Belum bisa dinilai* bila belum ada); batang jumlah pembeli. 10 teratas.
  - **Sering dibeli bersama**: kartu pasangan barang di ≥ 2 pesanan yang sama, batang % dari pesanan masing-masing barang; 10
    teratas; jumlah *Usulan paket* di kepala kartu.
    **Usulkan paket** mencatat pasangan di `online_bundles` (sekali per pasangan, pengusul & waktu); *Hapus* lewat konfirmasi.
    Catatan tim saja — paket di marketplace tetap dibuat di Shopee / Tokopedia.
  - Revisi UI PR J (27 Des 2026, tanpa migrasi): *Ikutkan pesanan reseller* jadi sakelar di kepala halaman. Tabel siklus: kolom
    Siklus · **Sumber angka** (lencana *Angka sendiri* + titik keyakinan data — keyakinan tetap dari jumlah jarak walau ada angka
    sendiri, `Online_pattern_model::confidence`) · Ingatkan di · Perlu diingatkan (batang + angka); batang siklus dihapus; saringan
    **Semua | Perlu dicek** (`?cek=1`, keyakinan Rendah, bertanda ! di nama barang) di samping urutan. Produk pembuka: batang di
    samping nama; bila belum ada pembeli yang belanja pertamanya ≥ 90 hari lalu, kolom Kembali & Pelanggan tetap diganti kotak
    arsir *Mulai terisi <belanja pertama paling awal + 90 hari>* (`Online_pattern_model::first_buyer`). Sering dibeli bersama jadi
    daftar: *N dari 100 pesanan A juga berisi B*, dua batang %, tombol *+ Usulkan*.

### Penjualan Primaderma Center (migrasi 073)

Keputusan 14 Des 2026 ([lembar keputusan](keputusan/2026-12-14-penjualan-pdc.md)): menu **Penjualan** di unit Primaderma Center
(`/pdc/penjualan`, `controllers/Pdc_penjualan.php`, `models/Pdc_sales_model.php`), dari transaksi POS Jubelio yang sudah disinkron.

- **Siapa:** lihat = izin `pdc.sales` (Admin, Admin PDC, Supervisor PDC); BA PDC & peran lapangan tidak. Ekspor Excel = izin
  `pdc.export` (Admin & Admin PDC), tercatat di Log Ekspor.
- **Periode:** *Bulan ini* (bawaan), *Bulan lalu*, *3 bulan*, *12 bulan*, atau *Pilih tanggal* (maks. ±3 tahun; rentang tidak sah
  kembali ke Bulan ini). Setiap angka dibanding **periode sebelumnya yang sama panjang** (`libraries/Sales_period.php`): preset
  digeser per bulan (1–14 Des ↔ 1–14 Nov, bulan penuh ↔ bulan penuh), pilihan sendiri digeser sepanjang jumlah harinya.
- **Isi:** Omzet (grand total order), Transaksi, Rata-rata per transaksi (masing-masing ▲ Naik / ▼ Turun % atau *belum ada
  pembanding*), Customer (unik; *baru* = order PDC pertamanya jatuh di periode ini; transaksi tanpa customer = *transaksi umum*),
  grafik omzet per hari (≤ 62 hari) atau per bulan, 5 barang terlaris (nilai & jumlah), 5 customer belanja terbesar (tautan ke
  profil), 5 transaksi terbaru + *Lihat semua N transaksi* (`/pdc/penjualan/transaksi`, 20 per halaman, periode ikut).
- **Tata letak** (revisi UI 17 Des 2026, [lembar keputusan](keputusan/2026-12-17-revisi-ui-penjualan-pdc.md)): subjudul waktu
  transaksi terakhir, periode berupa tombol pil + "1–17 Des 2026 dibanding 1–17 Nov 2026", **ringkasan perubahan** satu kalimat
  (`Sales_period::insight`: omzet diurai jadi jumlah transaksi × rata-rata belanja; merah muda turun, mint naik), sumbu grafik
  dengan langkah rapi (`chart_ticks`) dan angka di batang tertinggi, *Kinerja per penjual* selebar halaman.
- **Ekspor:** satu baris per barang (order tanpa barang tetap satu baris): tanggal, jam, no. order, kode customer, pembeli,
  kode & nama barang, qty, harga, diskon, jumlah, total order.
- **Belum:** kinerja per kasir / BA PDC (nama kasir belum disimpan saat sinkron) — PR berikutnya.

### Analitik Primaderma Center (tahap A, B, E, F & H tanpa migrasi; tahap C migrasi 099; tahap D migrasi 100; tahap G migrasi 101)

Keputusan 23 Des 2026 ([lembar keputusan](keputusan/2026-12-23-analitik-pdc.md)): menu **Analitik** setelah *Penjualan*
(`/pdc/analitik`, `controllers/Pdc_analitik.php`, `models/Pdc_item_analytics_model.php`), izin `pdc.sales`. Periode sama
dengan *Penjualan* (partial `views/partials/period.php`); kartu *Barang terlaris* di Penjualan menautkan ke sini.

- **Tahap A — Barang:** ringkasan qty keluar, nominal barang (setelah diskon per barang), jenis barang, transaksi; tabel
  *Semua barang* (urut Nominal/Qty keluar: qty, nominal + diskon, kontribusi, transaksi & pembeli, harga rata-rata, vs periode
  lalu, beli ulang % + jeda hari); *Barang yang melambat* (qty turun ≥ 50%, periode lalu ≥ 3 pcs); *Sering dibeli bersama*
  (≥ 2 transaksi, 10 teratas).
- **Detail barang** (`/pdc/analitik/barang?b=<kode>`; barang tanpa kode = `#nama`): angka utama, grafik qty & nominal
  (partial `views/partials/bar_chart.php`), 10 pembeli terbanyak (tautan profil), per penjual, barang pendamping.
- **Tahap B — Transaksi** (`/pdc/analitik/transaksi`, tab di samping *Barang*): filter belanja min/maks, jumlah barang, barang,
  penjual, pembeli baru/lama/punya nomor/umum, gender, usia, segmen saat ini, hari, jam (`libraries/Pdc_order_filter.php`,
  `models/Pdc_order_analytics_model.php`); label filter + contoh cepat; ringkasan vs periode lalu & % dari semua; peta panas
  hari × jam dan sebaran nominal (keduanya bisa diklik untuk menyaring); daftar transaksi atau pelanggan (tautan profil);
  ekspor Excel daftar yang tampil (`/pdc/analitik/ekspor`, izin `pdc.export`).
- **Tahap C — Follow up dari hasil filter** (migrasi 099; `/pdc/analitik/follow-up`, tombol *Follow up N pelanggan* di tab
  Transaksi, izin `pdc.sales` + `pdc.serve`): satu follow up per pelanggan bernomor dengan satu template (pratinjau 3 pesan);
  dilewati: jangan dihubungi, nomor tidak sah, (bawaan) masih punya follow up terbuka; pilih tanggal & pemilik ("Milik saya");
  maks. 300 sekali buat; sumber *Dari analitik* (`models/Pdc_followup_campaign_model.php`).
- **Tahap D — Hasil kampanye** (migrasi 100, [lembar keputusan](keputusan/2026-12-23-kampanye-retensi-pdc.md); tab *Kampanye*,
  sejak PR 8B bagian tab *Follow up & kampanye* `/pdc/analitik/laporan/follow-up`, `controllers/Pdc_analitik_kampanye.php` (detail), `models/Pdc_campaign_report_model.php`): setiap "Buat
  follow up" dari hasil filter = satu kampanye bernama (`pdc_campaigns`; nama bawaan label filter + periode, tautan filter asal
  bertanggal tetap). Daftar kampanye yang dibuat dalam periode: terkirim, dibalas, membeli (tingkat dari terkirim), omzet
  tertaut (atribusi 14 hari), pembanding follow up biasa yang terkirim di periode. Detail `/pdc/analitik/kampanye/<id>`: corong
  dibuat → terkirim → dibalas → membeli, per pengirim, pelanggan per status + order tertaut, *Buka filter asal*. Kartu follow up
  menampilkan "Kampanye: <nama>". Follow up analitik lama dikelompokkan saat migrasi.
- **Tahap E — Retensi pelanggan** (tanpa migrasi; tab *Pelanggan* `/pdc/analitik/pelanggan`, `Pdc_analitik::pelanggan`,
  `models/Pdc_retention_model.php`): pelanggan baru & kembali di periode, kohort 12 bulan per bulan belanja pertama dengan %
  kembali ≤ 30/60/90 hari (hanya dari pelanggan yang jendelanya sudah lewat; bulan awal data ditandai), belanja seumur hidup
  rata-rata, nilai menurut frekuensi belanja (1, 2, 3–5, 6+ kali: rata-rata & % omzet), perpindahan segmen sehari sebelum →
  akhir periode (baru, naik kelas, kembali aktif, menjauh + matriks).
- **Tahap F — Progres kulit** (tanpa migrasi, [lembar keputusan](keputusan/2026-12-23-progres-siklus-ringkasan-pdc.md); tab *Kulit*,
  sejak PR 8B tab *Profil kulit* `/pdc/analitik/laporan/kulit`, `Analitik_laporan::kulit`, `models/Pdc_skin_progress_model.php`): pasangan dua cek LineVu berurutan di PDC
  (≥ 14 hari), penilaian dari status LineVu, barang yang dibeli di kasir di antara dua cek; ringkasan dengan vs tanpa belanja,
  tabel per produk (≥ 3 pasangan), detail produk `?b=<kode>` (per metrik + daftar pelanggan → *Bandingkan* di profil). Kartu
  *Bandingkan dua tanggal* di profil kini menampilkan ringkasan semua metrik + belanja PDC di antara kedua tanggal (`pdc.serve`).
- **Tahap G — Siklus belanja pribadi** (migrasi 101; `models/Pdc_shopping_cycle_model.php`, `Pdc_task_model` jenis `siklus`):
  jarak biasa = median jarak antar hari belanja kasir PDC (≥ 3 hari belanja, 12 hari belanja terakhir). Tugas *Siklus belanja*
  di Tugas Hari Ini sejak 1,25 × jarak biasa sampai sebelum 2 × jarak atau 61 hari (*Perlu diajak kembali*); jarak < 7 hari
  tanpa tugas. Follow up / Lewati (kunci = tanggal belanja terakhir), template awal *Siklus belanja* (jenis `siklus`). Profil ›
  *Riwayat belanja*: kotak *Biasanya belanja* (tiap ±N hari + perkiraan kembali / lewat N hari).
- **Tahap H — Ringkasan mingguan** (tanpa migrasi; `/pdc/ringkasan[?minggu=<tanggal>]`, `controllers/Pdc_ringkasan.php`,
  `models/Pdc_weekly_summary_model.php`, izin `pdc.sales`): Senin–Minggu (bawaan minggu lalu, panah & pilih tanggal, paling jauh
  minggu berjalan) vs minggu sebelumnya — omzet & rata-rata, transaksi & pembeli umum, pelanggan berbelanja (baru · kembali), cek
  kulit LineVu, 5 barang paling naik & turun (nominal, tautan detail barang), follow up yang ditandai terkirim minggu itu (dibalas,
  membeli, omzet tertaut), pelanggan yang *mulai menjauh* (genap 61 hari tanpa belanja di minggu itu, belum kembali; 5 belanja
  terbesar). Tombol *Ringkasan mingguan* di Beranda PDC; notifikasi lonceng (Informasi) tiap Senin untuk minggu yang baru lewat
  (kunci `pdc-mingguan:<Senin>`, `Notification_model::_weekly_item`). Tanpa cron baru.
- **Tab Online** dipindah ke tab *Laporan* Pembeli Online (seri v2 PR 4, 26 Des 2026); `/pdc/analitik/online` dialihkan ke `/pdc/online/laporan`; sejak PR 7B
  keduanya dialihkan ke Laporan Analitik kanal Online.

### Pelanggan Primaderma Center (migrasi 074)

Keputusan 15 Des 2026 ([lembar keputusan](keputusan/2026-12-15-pelanggan-pdc.md)): pembeli kasir per segmen, catatan & status
kontak (`models/Pdc_customer_model.php`, `libraries/Rfm_segment.php`). **Sejak 16 Des 2026 menyatu di Data Customer**
([lembar keputusan](keputusan/2026-12-16-satu-data-customer.md)): daftar `/customer?daftar=pdc` (`Customer::_pdc_index`,
`views/customer/pdc_list.php`), profil `/customer/lihat/<id>` (`views/customer/lihat.php` + `_ringkasan`, `_profil`, `_tab_*`).
Menu *Pelanggan* dihapus; `/pdc/pelanggan[/lihat/<id>]` dialihkan (filter & tab ikut); aksi catatan, status kontak & lengkapi
data tetap di `controllers/Pdc_pelanggan.php`.

- **Siapa:** izin `pdc.serve` — Admin, BA PDC, Supervisor PDC, Admin PDC; peran lapangan tidak (K6). Identitas pelanggan tetap
  hanya diubah Admin (`customer.edit`) di Data Customer. Tim lapangan membuka profil yang sama tanpa bagian PDC.
- **Daftar:** pembeli POS bernomor valid (pembeli umum tidak), terakhir belanja di atas, 20 per halaman, cari nama / HP / kode
  (sama dengan Data Customer). Tab segmen dengan jumlahnya (ikut pencarian): *Setia* ≥ 3 hari belanja, *Potensial* 2, *Baru* 1 —
  belanja terakhir ≤ 60 hari; *Perlu perhatian* 61–120, *Hampir hilang* 121–240, *Tidak aktif* > 240 hari. Hari belanja = tanggal
  berbeda. Angka dihitung langsung dari `jubelio_orders`.
- **Profil** (`/customer/lihat/<id>`, juga customer yang belum pernah belanja di PDC): *Ringkasan* (Total Belanja gabungan,
  status kontak, profil, catatan, produk yang sering dibeli, asal bergabung, toko & kunjungan — §12), *Riwayat belanja*
  (transaksi POS ringkas — tanggal, jumlah barang, total — diketuk untuk jam, nomor order & barang; 20 per halaman), *Follow up*,
  *Analisis Kulit* (semua skin check + grafik & pembanding, impor LineVu PDC). Tab = tautan `?tab=` (tanpa JS).
- **Catatan** (`pdc_customer_notes`): bertanggal, penulis tercatat, maks. 500 karakter; dihapus penulisnya atau Admin / Admin PDC.
- **Status kontak** (`pdc_customer_contact`; dua tombol sejak 17 Des 2026): *Setuju* = persetujuan WhatsApp dicatat & tanda
  jangan dihubungi dihapus; *Tidak* = *jangan dihubungi* (persetujuan dihapus). Waktu + akun dicatat; data lama yang memuat
  keduanya dibaca *Tidak*. Dipakai Follow up WA (Tahap 4).

### Follow up WhatsApp & Tugas Hari Ini (migrasi 075)

Keputusan 15 Des 2026 ([lembar keputusan](keputusan/2026-12-15-follow-up-wa-pdc.md)): menu **Tugas Hari Ini** (`/pdc/tugas`),
**Follow up** (`/pdc/follow-up`) dan **Template WA** (sejak 24 Des 2026 di modul Follow up `/pdc/follow-up/template`, lihat di bawah)
di unit Primaderma Center (`controllers/Pdc_tugas.php`, `Pdc_follow_up.php`, `Pdc_template.php`, `models/Pdc_followup_model.php`,
`Pdc_task_model.php`, `libraries/Wa_message.php`).

- **Pengaturan** (migrasi 090, [lembar keputusan 21 Des](keputusan/2026-12-21-pengaturan-pdc.md); izin `pdc.settings`,
  `views/pdc/pengaturan.php`): sejak 24 Des 2026 halaman kartu (bukan tab) — bagian **Primaderma Center** berisi kartu
  **Produk**, **Sinkronisasi Jubelio** (status sinkron terakhir + jumlah penjual belum ditautkan; lencana *Perlu dicek*) dan
  **Toko & Tim** (bagian **Umum** tidak tampil di sini — hanya di Pengaturan Retail).
  **Template WA** (`/pdc/follow-up/template`) dan **Aturan** (`/pdc/follow-up/aturan` — aturan N hari setelah belanja + kartu
  pengingat restock per barang) pindah ke modul **Follow up** (tombol *Template WA* & *Aturan* di kepala halaman Follow up);
  URL lama `/pdc/pengaturan/aturan`, `/pdc/template` dan `/pdc/template/lama-pakai` dialihkan (301). Kartu lain: **Produk**
  (`/pdc/pengaturan/produk` — barang Jubelio: cara pakai, lama pakai, produk Master) dan **Sinkronisasi**
  (`/pdc/pengaturan/sinkronisasi` — kartu sinkron Jubelio `views/pdc/_jubelio_sync.php`, tidak lagi di Beranda sejak 22 Des 2026,
  + jumlah penjual Jubelio yang sudah ditautkan, tombol *Atur penjual*) serta **Toko & Tim** (`/pdc/pengaturan/toko`, 22 Des 2026 —
  informasi toko PDC, form hanya Admin `pdc.toko`, + daftar akun PDC). Aksi simpan tetap di `/pdc/template/...`.
- **Ajakan cek kulit ulang** (migrasi 091, tahap 2 Pengaturan; `Pdc_task_model` jenis `cek_kulit`, `SKIN_SQL`): saran di Tugas
  Hari Ini untuk pelanggan yang cek kulit LineVu terakhirnya di toko PDC N hari lalu (`app_settings` `pdc_cek_kulit_hari`, bawaan
  60, 14–365, kosong = mati — diatur di Follow up → Aturan, `POST pdc/template/cek_kulit`), tampil 7 hari, Follow up / Lewati,
  kunci = tanggal cek terakhir; pelanggan tanpa belanja ikut. Template awal *Ajakan cek kulit ulang* (jenis `cek_kulit`) dengan
  `{tanggal_cek}`.
- **Siklus belanja** (migrasi 101, Analitik tahap G — lihat di atas): tugas bagi pelanggan yang sudah lewat 1,25 × jarak
  belanja biasanya; tampil setelah *Ulang tahun*.
- **Saran produk dari hasil cek kulit** (migrasi 092, tahap 3 Pengaturan; `Pdc_skin_suggestion_model`, tabel
  `pdc_skin_suggestions`): aturan "metrik LineVu berstatus X → produk Jual Master" di Follow up → Aturan (`POST
  pdc/template/saran_kulit`, hapus `pdc/template/hapus_saran_kulit/<id>`), dicocokkan dengan cek kulit LineVu terakhir di toko PDC.
  Tampil sebagai kartu *Saran dari cek kulit* di profil pelanggan (peran PDC) dan tombol saran di modal follow up (ketuk → isi
  `{produk}`); `{ringkasan_kulit}` (mis. "pori-pori dan sebum berminyak") terisi di modal & follow up otomatis. Template awal
  *Saran produk dari hasil cek kulit* (jenis Umum). Produk Master nonaktif tidak disarankan.

- **Siapa:** Tugas & Follow up — izin `pdc.serve` (Admin & semua peran PDC); satu daftar bersama tim, filter *Milik saya*.
  Template — izin `pdc.settings` (Admin & Admin PDC).
- **Buat follow up** (modal dari Tugas Hari Ini atau tombol *Follow up* di profil pelanggan): template (otomatis sesuai jenis
  tugas; dari profil *Tanya hasil pemakaian*), tanggal rencana (hari ini s.d. setahun), produk (bawaan: barang terakhir dibeli),
  pesan maks. 1.000 karakter yang masih bisa diubah. Variabel `{nama}`, `{produk}`, `{tanggal_belanja}`, `{nama_ba}`
  (nama panggilan tanpa sapaan **BA yang login & mengirim** — migrasi 093: disimpan apa adanya, diisi saat follow up tampil /
  *Buka WhatsApp*, dikunci saat *Tandai terkirim*; `Wa_message::sign`), `{cara_pakai}` (migrasi 090; di modal manual dibiarkan untuk diisi BA), `{tanggal_cek}`
  (migrasi 091, tanggal cek kulit LineVu terakhir di PDC), `{ringkasan_kulit}` (migrasi 092, hasil cek kulit yang punya saran
  produk — tombol saran di bawah *Produk*); variabel yang belum terisi (selain `{nama_ba}`) ditolak saat simpan. Belum setuju WhatsApp → peringatan saja.
- **Kartu follow up** (revisi 22 Des 2026): tanpa label *Direncanakan* (status lain tetap berlabel); pesan WhatsApp tersembunyi
  dan dibuka lewat *Lihat pesan* / *Sembunyikan pesan* (`<details>`, tanpa JS) — *Buka WhatsApp* tetap mengirim pesan lengkap.
- **Status:** direncanakan → terkirim → dibalas → membeli, atau batal selama belum selesai; tiap perubahan dicatat di
  `pdc_followup_log` (akun & waktu). *Buka WhatsApp* = `api.whatsapp.com/send?phone=62…&text=` langsung, tanpa lompatan `wa.me`
  (21 Des 2026; nomor 08…/+62… dinormalkan; tanpa nomor valid tombol tidak tampil). Aplikasi tidak mengirim pesan sendiri.
- **Halaman Follow up:** tab *Jatuh tempo* (rencana ≤ hari ini, tanda *terlambat N hari*), *Terjadwal*, *Menunggu hasil*
  (terkirim/dibalas), *Selesai* (membeli/batal), masing-masing dengan jumlahnya; 20 per halaman. Profil pelanggan punya tab
  *Follow up*.
- **Tugas Hari Ini:** follow up jatuh tempo (lencana menu = jumlahnya; termasuk follow up otomatis dari penjualan), *Ulang
  tahun* 7 hari ke depan, *Perlu diajak kembali* (61–120 hari; dulu *Perlu perhatian*), *Ajakan cek kulit ulang* (migrasi 091),
  *Lengkapi data* — 3 per bagian, *Lihat semua (N)* untuk sisanya. Tugas hilang setelah dibuatkan follow up atau *Lewati*
  (`pdc_task_skips`), dicatat per kunci: tahun ulang tahun / tanggal belanja terakhir / tanggal cek kulit terakhir — jadi muncul
  lagi tahun depan, setelah pelanggan belanja lagi, atau setelah cek kulit berikutnya. Pelanggan
  dengan follow up terbuka atau *jangan dihubungi* tidak muncul; follow up otomatis yang masih *direncanakan* tidak dihitung
  (migrasi 088). *Sapa pelanggan baru* dan *Hampir habis* bukan tugas lagi sejak 21 Des 2026 — lihat *Follow up otomatis dari
  penjualan*.
- **Tata letak Tugas Hari Ini** (revisi UI 17 Des 2026, [lembar keputusan](keputusan/2026-12-17-revisi-ui-tugas-pdc.md)):
  subjudul "N tugas, diurutkan dari yang paling perlu dikerjakan dulu.", kotak angka per bagian (menuju bagiannya), catatan kuning
  izin WhatsApp, satu tabel per bagian (Pelanggan | tanggal acuan + "N hari lalu" | Status *Belum ada izin WA* / *Sudah izin WA*
  atau *Belum diisi* | Follow up / Lengkapi + Lewati). Urutan: follow up jatuh tempo, ulang tahun, perlu diajak kembali,
  lengkapi data, tester. **Lewati** langsung tanpa konfirmasi & tanpa memuat ulang; toast
  *Urungkan* (8 detik) membatalkannya (`POST pdc/tugas/urungkan`, hanya lewati milik akun itu).
- **Jangan dihubungi:** follow up baru ditolak, follow up terbuka tanpa tombol WhatsApp & *Tandai terkirim* (hanya batal).
- **Template** (`pdc_wa_templates`, 4 template awal): nama, *Dipakai untuk* (umum, tanya hasil pemakaian, ulang tahun, pelanggan
  baru, perlu perhatian), isi, aktif. Template nonaktif tidak bisa dipilih.
- **Aturan otomatis** (bagian 2, migrasi 076, [lembar keputusan 16 Des](keputusan/2026-12-16-follow-up-otomatis-pdc.md);
  tabel `pdc_followup_rules`, dikelola di Follow up → Aturan dengan izin `pdc.settings`): nama, *N hari setelah belanja*
  (1–365), template (wajib aktif), aktif. Aturan awal: *Tanya hasil pemakaian* 14 hari, sejak migrasi 090 **7 hari**. Mengubah
  jumlah hari menjadwalkan ulang follow up otomatis aturan itu yang masih *direncanakan* (belanja + N hari). Aturan tidak
  dihapus, hanya dinonaktifkan. Sampai 20 Des 2026 tiap aturan menjadi grup tugas di Tugas Hari Ini; sejak migrasi 088 langsung membuat follow
  up dari setiap belanja (lihat di bawah). Aturan yang ditambah sesudahnya berlaku untuk belanja sejak tanggal dibuat (`mulai`).
- **Follow up otomatis dari penjualan** (migrasi 088, [lembar keputusan 21 Des](keputusan/2026-12-21-follow-up-dari-penjualan.md);
  `models/Pdc_followup_auto_model.php`): setiap belanja POS langsung menjadi follow up *direncanakan* dengan pesan terisi — tanpa
  tombol *Follow up* / *Lewati*. Hanya **belanja sejak 1 Des 2026** (migrasi 089; `app_settings` `pdc_followup_mulai`, kosong =
  semua belanja). Tiap aturan aktif: dari belanja **terakhir** setiap pelanggan, rencana = tanggal belanja + N
  hari. *Sapa pelanggan baru*: belanja pertama ≤ 7 hari lalu, rencana = hari itu (template jenis *baru*). *Hampir habis*: barang
  berlama pakai, rencana = 7 hari sebelum perkiraan habis, selama perkiraan habis paling lama 30 hari lalu (template jenis
  *habis*). `{produk}` = semua barang di order itu ("A, B dan C"; > 150 karakter → "… dan N produk lain"; Hampir habis: barang
  itu). Pemilik (*Milik saya*) = akun yang ditautkan ke penjual order (`jubelio_salesmen.user_id`; menautkan penjual memindahkan
  follow up otomatis terbukanya); `{nama_ba}` dibiarkan dan diisi nama BA yang login saat mengirim (migrasi 093). Belanja lagi sebelum
  terkirim → follow up otomatis lama untuk aturan / barang yang sama dibatalkan (jejak *otomatis*) dan diganti. Tidak dibuat bila
  *jangan dihubungi*, nomor bukan nomor WhatsApp Indonesia, tugas yang sama sudah di-follow up / dilewati sebelumnya, atau tidak
  ada template aktif. `otomatis_kunci` unik (`<sumber>:<aturan/lama pakai>:<order asal>`) → sinkron ulang & halaman yang dibuka
  bersamaan tidak menggandakan. Berjalan setiap selesai sinkron Jubelio dan saat Tugas Hari Ini / Follow up dibuka. Kartu follow up
  menampilkan *Dibuat otomatis dari penjualan SO-…*.
- **Atribusi pembelian:** saat follow up ditandai *terkirim*, akun & waktunya disimpan (`terkirim_oleh`, `terkirim_pada`).
  Belanja PDC pertama **setelah** waktu itu dan ≤ 14 hari sesudahnya ditautkan (`salesorder_id`); follow up yang masih
  terkirim/dibalas otomatis menjadi *membeli* (jejak tanpa akun: "Membeli otomatis"), yang sudah ditandai membeli manual cukup
  ditautkan. Berjalan setiap selesai sinkron Jubelio dan saat halaman Follow up dibuka. Follow up menampilkan *Belanja Rp… ·
  tanggal · nomor order*.
- **Rekap 30 hari** (atas halaman Follow up, tampil bila ada yang terkirim): terkirim, membeli, konversi, nilai belanja tertaut;
  rincian per template & per pengirim (akun yang menandai terkirim).

### Lengkapi data & pembeli tanpa nomor (migrasi 077)

Keputusan 16 Des 2026 ([lembar keputusan](keputusan/2026-12-16-lengkapi-data-pdc.md)): `controllers/Pdc_pelanggan.php`
(`lengkapi`), `Pdc_tanpa_nomor.php`, `models/Pdc_customer_model.php` (`fill`, `missing`), `Pdc_buyer_model.php`,
`Jubelio_order_model.php` (`attach`, `detach`).

- **Lengkapi data** (izin `pdc.serve`): kartu *Profil* di profil pelanggan PDC memuat form untuk **tanggal lahir** (umur 10–100
  tahun) dan **gender** yang masih kosong. Hanya kolom yang `NULL` yang diisi; kirim ulang ke kolom terisi → 409. Tiap isian
  dicatat di `pdc_customer_fills` (kolom, nilai, akun, waktu) dan tampil di bawah kartu. Mengubah yang terisi tetap Admin di
  Data Customer.
- **Data belum lengkap** = tanggal lahir, gender, atau persetujuan WhatsApp belum tercatat (`Pdc_customer_model::INCOMPLETE_SQL`):
  lencana di kartu Profil, filter *Data belum lengkap* (`?kurang=1`) di daftar Pembeli PDC (Data Customer), dan bagian **Lengkapi data** di Tugas
  Hari Ini (belanja terakhir ≤ 7 hari; tombol *Lengkapi* ke profil `#lengkapi`; tidak dikecualikan oleh *jangan dihubungi* /
  follow up terbuka; *Lewati* sampai belanja lagi — kunci = tanggal belanja terakhir).
- **Pembeli tanpa nomor** (`/pdc/tanpa-nomor`, izin `pdc.serve`, lencana menu = jumlah antrean): order POS tanpa pelanggan,
  dikelompokkan per kontak Jubelio (kunci `k<contact_id>`) atau per order bila tanpa kontak (`o<salesorder_id>`). Tab *Belum
  dikaitkan* / *Sudah diproses*, 20 per halaman. Halaman *Kaitkan* menampilkan transaksi & barangnya, lalu tiga tindakan:
  kaitkan ke pelanggan (cari nama / HP / kode, maks. 10 hasil), buat pelanggan baru (nama HURUF BESAR, nomor dinormalkan, nomor
  terdaftar → pemiliknya), tandai pembeli umum.
- **Tata letak** (revisi UI 17 Des 2026, [lembar keputusan](keputusan/2026-12-17-revisi-ui-tanpa-nomor-pdc.md)): daftar dengan
  *Cari nama* (nama di kasir) & *Urutkan* (total belanja terbesar — bawaan, terakhir belanja, transaksi terbanyak, nama A–Z),
  kolom Nama di kasir | Total belanja | Transaksi | Terakhir belanja | Aksi (*Kaitkan*, plus *Tandai umum* untuk pembeli tanpa
  kontak / bernama "umum"). Halaman Kaitkan: kiri cari pelanggan (kartu pilihan; kartu terpilih menulis "N transaksi (Rp …) akan
  masuk ke pelanggan ini…" dan tombol *Kaitkan ke pelanggan ini* tanpa dialog), *Tidak ketemu? Buat pelanggan baru* (terlipat,
  terbuka bila pencarian kosong), *Tandai pembeli umum*; kanan *Cocokkan transaksi* (tanggal, total, daftar barang).
- **Kaitan** disimpan di `jubelio_contacts` & `jubelio_orders` (`kaitan` pelanggan | umum, `kaitan_oleh`, `kaitan_pada`). Order
  yang dikaitkan dihitung ke belanja PDC pelanggan (`customer_toko`, `dihitung`) seperti hasil sinkron. Sinkron Jubelio memakai
  kaitan kontak untuk order berikutnya dan mempertahankannya saat order diubah; kontak dibaca ulang dengan upsert (bukan REPLACE)
  agar kaitan tidak terhapus.
- **Batalkan** (Admin & Admin PDC, tab *Sudah diproses*): semua order berkaitan manual kembali tanpa pelanggan (`dihitung` 0,
  belanja PDC dikurangi), kontak dikosongkan. Tanggal bergabung & kode customer yang sempat terisi tidak dikembalikan.

### Kinerja per penjual (migrasi 078)

Keputusan 16 Des 2026 ([lembar keputusan](keputusan/2026-12-16-kinerja-penjual-pdc.md)): `controllers/Pdc_penjual.php`,
`models/Pdc_salesman_model.php`, `views/pdc/_penjualan_kinerja.php`, `Jubelio_map::salesman`, `Jubelio_order_model`
(`set_salesman`, `unread_salesmen`), `Jubelio_sync_model::_salesmen`.

- **Penjual** dari detail order Jubelio (`salesmen_id`, `salesmen_name`) disimpan di `jubelio_salesmen` dan
  `jubelio_orders.salesmen_id` setiap sinkron. Order yang tersimpan sebelum 078 (`penjual_dibaca` = 0) disusul ≤ 100 per sinkron,
  terbaru dulu; HTTP 404 → ditandai tanpa penjual; galat lain menghentikan susulan saja (sinkron tetap berhasil). Ringkasan sinkron:
  *"Penjual order lama disusul N, sisa M"*.
- **Kinerja per penjual** di halaman *Penjualan* (izin `pdc.sales`), mengikuti periode halaman: omzet (persen dari omzet toko +
  perubahan dibanding periode sebelumnya), transaksi, rata-rata, pelanggan unik & baru (belanja PDC pertamanya dilayani penjual
  itu), follow up terkirim & membeli (ditandai terkirim oleh akun yang ditautkan, di periode itu). Baris digabung per akun bila
  penjualnya ditautkan; akun yang hanya mengirim follow up tetap tampil; *Tanpa penjual* di baris terakhir. Revisi UI 17 Des
  2026: kolom Penjual | Omzet | Porsi | Perubahan | Transaksi | Rata-rata | Pelanggan (baru); kolom Follow up hanya bila ada
  penjual tertaut; peringatan kuning "N penjual belum ditautkan ke akun…" dengan tombol *Tautkan akun*.
- **Penjual Jubelio** (`/pdc/penjual`, izin `pdc.settings`: Admin & Admin PDC, tombol *Tautkan akun* / *Atur penjual* di bagian Kinerja): daftar
  penjual (transaksi, terakhir menjual) dan pilihan akun aktif peran PDC; satu akun boleh memegang beberapa penjual. Tautan
  mencatat siapa & kapan; akun yang dinonaktifkan ditandai agar dipilih ulang.

### Gabung pelanggan ganda (migrasi 079)

Keputusan 16 Des 2026 ([lembar keputusan](keputusan/2026-12-16-gabung-pelanggan-pdc.md)): `controllers/Pdc_gabung.php`,
`models/Customer_merge_model.php`, `views/pdc/gabung*.php`, `Customer_model` (`_where_hp`, `_hp_taken`).

- **Pelanggan ganda** (`/pdc/gabung`, izin `pdc.merge`: Supervisor PDC, Admin PDC, Admin; tata letak revisi UI 17 Des 2026,
  [lembar keputusan](keputusan/2026-12-17-revisi-ui-pelanggan-ganda.md)). Tab *Kandidat ganda*: kelompok customer bernama sama
  persis dengan minimal satu pembeli PDC (maks. 60 kelompok), **paling mungkin dulu** — selisih nomor HP antaranggota terkecil
  (`hp_gap`, chip *Nomor mirip, beda N digit* untuk ≤ 2 digit, selain itu *Hanya nama sama*), lalu nama. Kotak *Cari nama, kode,
  atau nomor HP* (`?q=`) menyaring kelompok. Tiap anggota menampilkan kode, nomor, transaksi PDC, belanja terakhir, dan tanda *ada
  riwayat retail*; anggota pertama = *Data acuan*, lainnya tombol *Bandingkan*. *Bukan orang yang sama* menyembunyikan kelompok
  (`customer_merge_skips`, kunci = md5 id anggota terurut, jadi kelompok muncul lagi bila anggotanya berubah). Tombol
  *Gabungkan* di profil pelanggan membuka pencarian nama / HP / kode (`/pdc/gabung/cari/<id>`).
- **Nomor mirip & Tambah pasangan** (migrasi 087, [keputusan 20 Des 2026](keputusan/2026-12-20-tambah-customer-gabung-manual.md)):
  kandidat juga kelompok **nomor HP yang hanya beda satu digit** walau namanya berbeda (mis. 0812-3456-7890 & 0812-3456-78900) —
  `Customer_merge_model::near_phone_sets`: tiap nomor (≥ 10 digit) diberi kunci = nomor itu + nomor tanpa satu digit, nomor yang
  berbagi kunci terhubung berantai (ribuan customer tetap cepat, tanpa membandingkan semua pasangan). Minimal satu anggota orang
  Primaderma Center (pembeli POS / kode SDA-PDC); kelompok yang seluruh anggotanya sudah satu kelompok nama sama tidak diulang.
  Judul = nama-nama anggota, chip *Nomor mirip* + *Nama berbeda*; *Bukan orang yang sama* berlaku sama. Tombol **Tambah pasangan**
  (`/pdc/gabung/tambah`): langkah 1 cari & *Pilih* pelanggan pertama → langkah 2 `/pdc/gabung/cari/<id>?dari=tambah` (jejak
  *Pelanggan ganda › Tambah pasangan*) cari pelanggan kedua → *Bandingkan* → gabung seperti biasa. Izin tetap `pdc.merge`.
- **Bandingkan** (`/pdc/gabung/banding/<a>/<b>`): tabel satu kolom per pelanggan, yang bergabung lebih dulu di kiri dan terpilih
  *Pertahankan*; isi yang berbeda berlatar kuning, data yang kosong di keduanya diringkas di kaki tabel. Nomor HP yang hanya beda
  satu digit memunculkan peringatan salah ketik (`Pdc_gabung::phone_hint`). Kartu *Hasil setelah digabung* (kode, nomor utama,
  nomor lain, total belanja, bergabung) mengikuti pilihan tanpa memuat ulang (`assets/js/pdc-gabung.js`); *Gabungkan data* minta
  konfirmasi. Bila salah satu punya LogBook / analisis kulit, hanya Admin yang melihat pilihan & tombolnya (API juga menolak
  403).
- **Gabung** (satu transaksi, kedua baris customers dikunci): baris `jubelio_orders`, `jubelio_contacts`, `logbooks`,
  `skin_analyses`, `pdc_customer_notes`, `pdc_followups`, `pdc_customer_fills`, dan `customer_phones` pindah ke customer utama;
  `customer_toko` dijumlahkan per toko; `pdc_customer_contact` diambil dari yang digabungkan bila utama belum punya catatan;
  identitas kosong diisi, tanggal bergabung terawal, kunjungan terakhir terbaru. Nomor yang digabungkan masuk `customer_phones`
  sebagai **nomor lain**, lalu baris customers-nya dihapus. Jejak di `customer_merges` (JSON sebelum & baris yang dipindah,
  `sesudah_hash` ringkasan belanja utama).
- **Nomor lain** dipakai semua pencocokan nomor (`Customer_model::_where_hp`): sinkron Jubelio, LogBook, analisis kulit, form
  profil terkunci, dan pencarian HP lengkap di Data Customer. Nomor lain tidak boleh dipakai customer lain (`_hp_taken`); bila
  Admin menjadikannya nomor utama, barisnya dihapus. Profil di Data Customer menampilkan fakta *Nomor lain* bagi akun PDC.
- **Batal** (tab *Riwayat gabung*, Admin & Admin PDC, 20 per halaman): customer yang digabungkan dimasukkan lagi dengan id & kode
  yang sama, baris yang dipindah dikembalikan, `customer_toko` & `pdc_customer_contact` kedua customer dipulihkan dari jejak,
  isian identitas yang belum diubah sejak digabung dikembalikan. Ditolak (409) bila ringkasan belanja utama berubah sejak digabung
  atau customer utamanya sudah digabung lagi (batalkan yang lebih baru dulu).

### Pengingat hampir habis per barang (migrasi 080)

Keputusan 16 Des 2026 ([lembar keputusan](keputusan/2026-12-16-pengingat-habis-pdc.md)): `models/Pdc_item_model.php`,
`Pdc_template::lama_pakai` & `simpan_lama_pakai`, `views/pdc/lama_pakai.php`, `Pdc_followup_auto_model` (sumber `habis`, `DUE_SQL`).

- **Barang Jubelio** (dulu *Lama pakai barang*; sejak migrasi 090 kartu **Produk** di Pengaturan `/pdc/pengaturan/produk`, URL lama
  `/pdc/template/lama-pakai` dialihkan, izin `pdc.settings`): semua kode barang Jubelio yang pernah dibeli pelanggan (pembeli terbanyak dulu,
  20 per halaman, cari nama/kode, filter lama pakai diatur / belum / *Cara pakai belum diisi* / *Belum ditautkan ke produk*), tiap
  barang dengan pembeli, terakhir terjual, saran, lama pakai, **cara pakai** (migrasi 090, `cara_pakai` ≤ 300 karakter → `{cara_pakai}`
  di follow up otomatis: satu barang = teksnya, beberapa = "Barang: cara; …", Hampir habis = barang itu), **produk Master** (migrasi 083, `produk_id`; saran = produk jual bernama sama setelah dirapikan,
  `Pdc_item_model::name_key`), dan pengubah terakhir. Modal *Atur* menyimpan lama pakai & tautan produk sekaligus.
  Disimpan di `pdc_item_durations` (14–365 hari; kosong = `hari` NULL, baris tetap agar id dalam kunci tugas tidak berubah).
- **Saran** (`Pdc_item_model::suggestions`): median jarak beli ulang per pelanggan & barang (tanggal unik), jarak < 7 hari
  diabaikan, tampil bila ≥ 3 jarak. Modal *Atur* terisi saran bila barang belum diatur; tanpa saran & belum pernah disimpan →
  45 hari (restock bawaan, migrasi 090).
- **Hampir habis** (semua peran PDC): per pelanggan & barang berlama pakai, perkiraan habis = tanggal beli terakhir + lama
  pakai. Sampai 20 Des 2026 berupa tugas di Tugas Hari Ini (≤ 7 hari lagi, *Follow up* / *Lewati*); sejak migrasi 088 langsung
  follow up otomatis dari penjualan, direncanakan 7 hari sebelum perkiraan habis (lihat *Follow up otomatis dari penjualan*).
  Kunci = `<id lama pakai>:<tanggal beli>`. `{produk}` = nama barang, `{tanggal_belanja}` = tanggal beli barang itu, template
  berjenis `habis` (template awal *Pengingat hampir habis*).

### Tester Primaderma Center (migrasi 081; revisi migrasi 095)

Keputusan 16 Des 2026 ([lembar keputusan](keputusan/2026-12-16-tester-pdc.md)) dan revisi 23 Des 2026
([lembar keputusan](keputusan/2026-12-23-revisi-tester-pdc.md)): `controllers/Pdc_tester.php`, `models/Pdc_tester_model.php`,
`views/pdc/tester.php`, `_tester_item.php`, `_tester_missing.php`, `_tester_modals.php`, `_tester_kondisi.php`,
`tester_lihat.php`, `assets/js/pdc-tester.js`.

- **Tester** (`/pdc/tester`, izin `pdc.tester`: Admin & semua peran PDC; menu dengan lencana jumlah perlu tindakan + belum
  dicek): tab garis bawah *Dipajang N* / *Tanpa tester N* / *Ditarik*; ringkasan 4 sel — **Cakupan tester** (X dari Y + %
  + bilah), **Perlu tindakan**, **Exp dalam 30 hari** (paling dekat N hari lagi), **Belum dicek** (> 7 hari); kotak cari nama /
  kode; chip saring *Semua / Perlu tindakan / Exp ≤ 30 hari / Belum dicek* (`?f=`; tautan lama `?perlu=1` = Perlu tindakan).
- **Baris tester** (20 per halaman): kotak pilih, nama + kode, "Exp … · Isi … · Wadah … · Kualitas …", "Dicek <nama>, <waktu>",
  label alasan (exp = kuning, kondisi = merah muda, belum dicek = abu-abu), tombol **Edit** (exp & kondisi) dan menu **⋯**
  (*Tandai sudah dicek*, *Ganti tester*, *Lihat riwayat*, *Tarik tester*). Memilih beberapa tester memunculkan bilah bawah
  gelap "N tester dipilih" → **Tandai sudah dicek** (`pdc/tester/cek_massal`, exp & kondisi tetap, waktu cek diperbarui) /
  **Tarik N tester** (satu alasan untuk semuanya). Satu tester yang sudah ditarik → seluruh aksi banyak batal (409).
- **Pajang tester** (modal 2 langkah, `pdc/tester/simpan`, maks. 50 barang): (1) cari & centang barang Jubelio
  (`Pdc_tester_model::catalog`; barang yang sudah punya tester dipajang dengan isi belum habis tidak bisa dipilih — "Sudah ada
  tester"), (2) *Atur N tester*: tanggal exp per barang (wajib, ≥ hari ini; galat per baris `items[n][exp]`) + kondisi awal
  bersama (pil, bawaan Masih banyak · Baik · Baik) + catatan. Semua dalam satu transaksi.
- **Ganti tester** (`pdc/tester/ganti`): tester lama ditarik dengan alasan "Diganti tester baru", tester baru barang yang sama
  dipajang (exp & kondisi baru) — satu transaksi. **Tarik**: alasan wajib (3–255 karakter). Setiap aksi menulis
  `pdc_tester_logs`; halaman riwayat `/pdc/tester/lihat/<id>`.
- **Perlu tindakan** (`Pdc_tester_model::action_sql`): dipajang dan exp ≤ 30 hari (termasuk lewat) atau salah satu pilihan
  kondisi berbobot > 0. **Belum dicek** (`idle_sql`): `dicek_pada` lebih dari 7 hari lalu — dihitung terpisah. Lencana menu,
  Beranda, dan Tugas Hari Ini memakai `due_sql` (perlu tindakan **atau** belum dicek). Urutan: keduanya dulu, lalu exp terdekat.
- **Cakupan & Tanpa tester** (`Pdc_tester_model::products`): barang Jubelio yang terjual 90 hari terakhir, kecuali yang
  ditandai *tidak perlu tester* (`pdc_tester_skips`). Punya tester = ada tester dipajang dengan isi bukan *Habis*. Sisanya
  tampil di tab *Tanpa tester* dengan jenis **Belum pernah dipajang**, **Ditarik <tgl>** (+ alasan terakhir), atau **Tester
  habis** (belum diganti); chip *Semua / Belum pernah / Ditarik / Tester habis*. Tiap baris: **Pajang tester** (modal langsung
  ke langkah 2) dan **Tidak perlu tester** (`pdc/tester/tidak_perlu`, siapa & kapan dicatat). Catatan "N produk ditandai
  tidak perlu tester. Lihat" membuka daftarnya (`?tab=tanpa&lihat=tidak_perlu`) dengan tombol **Perlu tester lagi**.

### Live selling BA PDC — Tahap 1 laporan harian (migrasi 084)

Rancangan 18 Des 2026 ([lembar rancangan](keputusan/2026-12-18-live-selling-pdc.md)): `controllers/Pdc_live.php`,
`Pdc_live_pengaturan.php`, `models/Pdc_live_model.php`, `Pdc_live_setting_model.php`, `views/pdc/live.php`, `live_tim.php`,
`live_pengaturan.php`, `_live_form.php`, `assets/js/pdc-live.js`. Hasil live **tidak** dijumlahkan ke Penjualan PDC.

- **Pengaturan** (`/pdc/live/pengaturan`, izin `pdc.live_settings`: Admin & Admin PDC): akun live (platform Shopee/TikTok, nama
  toko unik per platform, pemilik Primaderma Official atau mitra + nama mitra, User Id Shopee opsional, aktif); **BA
  penanggung jawab** per akun dan **target durasi harian** per BA (jam + menit, 0 = tanpa target) — keduanya *berlaku sejak*
  tanggal hari ini atau sebelumnya (`pdc_live_hosts`, `pdc_live_targets`; tanggal sama ditimpa). Hanya akun berperan BA PDC.
- **Lapor sesi** (`/pdc/live`, izin `pdc.live`, modal): akun (yang dipegang hari ini), tanggal & jam mulai, durasi
  jam/menit/detik, **foto layar "Live Berakhir"** (wajib; dikompres browser, WebP di `<PF_UPLOAD_DIR>/live/`), omzet sementara
  (titik/koma dibuang), catatan. Ditolak: durasi 0 atau > 24 jam, jam mulai + durasi melewati sekarang (+10 menit), akun
  nonaktif atau bukan milik BA **pada tanggal sesi**. Jam mulai ≤ 5 menit dari laporan lain di akun yang sama → peringatan
  *mungkin ganda*; simpan sekali lagi (`tetap=1`) untuk tetap menyimpan (tidak dicek ulang saat mengubah tanpa mengganti akun
  / jam). Ubah & hapus hanya laporan sendiri; foto lama dihapus saat diganti / laporan dihapus. Foto `/pdc/live/foto/<id>`:
  pelapor & pemegang `pdc.live_verify`.
- **Halaman BA** per bulan (13 bulan terakhir): ringkasan total durasi, hari live, hari kurang target, omzet sementara; tabel
  *Durasi per hari* (semua sesi pada tanggal mulai dijumlahkan; target yang berlaku pada tanggal itu; *Kurang* = peringatan,
  kekurangan dibulatkan ke atas per menit; hari tanpa laporan tidak dinilai); tabel *Sesi live* (laporan > 1 hari setelah live
  ditandai *Dilaporkan N hari kemudian*).
- **Supervisor & Admin PDC** (`pdc.live_verify`): `/pdc/live` = ringkasan per BA (semua BA PDC aktif + siapa pun yang melapor
  di bulan itu): target hari ini, hari live & sesi, total durasi, hari kurang target, omzet sementara; `?ba=` membuka halaman
  BA tanpa tombol ubah (breadcrumbs *Live selling*). BA biasa: `?ba=` diabaikan.
- Akun pengguna yang sudah punya laporan live tidak bisa dihapus permanen (`User_model::has_history`).

### Live selling BA PDC — Tahap 2a ekspor bulanan (migrasi 085)

Keputusan 18 Des 2026 (§8 no. 1–2 [lembar rancangan](keputusan/2026-12-18-live-selling-pdc.md)): `controllers/Pdc_live_ekspor.php`,
`models/Pdc_live_export_model.php`, `libraries/Live_export_parser.php`, `Live_export_match.php`, `Live_export_file.php`,
`views/pdc/_live_ekspor.php`, `_live_ekspor_pratinjau.php`, `_live_ekspor_ringkasan.php`, `live_ekspor.php`,
`assets/js/pdc-live-ekspor.js`.

- **Bagian *Ekspor bulanan Seller Center*** di halaman BA untuk bulan yang sudah lewat: akun yang dipegang BA pada minimal satu
  hari di bulan itu (`Pdc_live_setting_model::accounts_in_month`), status *Belum diunggah* / *Cocok* / *N tanda*, omzet final per
  akun & jumlahnya. **Tanggal kunci**: ekspor bulan X baru bisa diunggah mulai **tgl 15 bulan X+1**
  (`Pdc_live_export_model::unlock_date`); sebelum itu tampil catatan & tanpa tombol.
- **Unggah** (`/pdc/live/ekspor/unggah`, modal): kiriman pertama hanya memeriksa file & menampilkan **pratinjau** (ringkasan,
  hasil pencocokan, baris ditolak, peringatan); tombol menjadi *Simpan ekspor* (`simpan=1`). Boleh: BA yang memegang akun di bulan
  itu, atau pemegang `pdc.live_settings`. Ditolak: bulan berjalan/belum tanggal kunci, bukan `.csv` / > 1 MB / format tak dikenal
  / kolom hilang, platform file ≠ akun, Shopee: User Id akun belum diisi atau berbeda, periode bukan tepat satu bulan kalender;
  TikTok: tidak ada sesi di bulan itu, atau Room ID sudah ada di ekspor aktif akun lain (salah pilih akun).
- **Pembaca** (`Live_export_parser`): pemisah `,`/`;`, BOM, teks non-UTF-8. TikTok: periode baris 1, satu baris per sesi (Room
  ID, judul, jam mulai/selesai → durasi sampai detik, Attributed GMV gaya Inggris dibulatkan, pesanan, produk, pembeli,
  penonton, komentar, pengikut); Room ID rusak (dibuka di Excel), ganda, atau jam tak terbaca → baris ditolak; sesi di luar
  bulan ditolak; periode file tidak sebulan penuh → peringatan. Shopee: satu baris rekap — omzet final **Penjualan(Pesanan Siap
  Dikirim)**, Pesanan Dibuat ikut dicatat, durasi `37j56m59d`, `-` = 0. Omzet final TikTok = jumlah **Attributed GMV**.
- **Simpan** (`pdc_live_exports`, `pdc_live_export_sessions`): satu ekspor aktif per akun per bulan; unggah ulang
  menonaktifkan yang lama (riwayat & file tetap). File asli disimpan privat di `<PF_UPLOAD_DIR>/live-ekspor/<uuid>.csv`.
- **Pencocokan** (`Live_export_match`, dihitung saat ditampilkan sehingga laporan yang ditambah kemudian ikut): TikTok per sesi —
  dipasangkan bila jam mulai selisih ≤ 15 menit (terdekat dulu); tanda *Tanpa laporan BA*, *Tidak ada di ekspor*, *Durasi
  berbeda* (> 10 menit). Shopee — jumlah live ≠ jumlah laporan, total durasi beda > 5 %. Tanda tidak memblokir.
- **Rincian** (`/pdc/live/ekspor/lihat/<id>`): ringkasan, tabel sesi ekspor ↔ laporan (TikTok), riwayat unggahan; unggahan lama
  bertanda *sudah digantikan*. Unduh file asli `/pdc/live/ekspor/berkas/<id>`. Lihat & unduh: BA pemegang akun di bulan itu atau
  `pdc.live_verify`; lainnya 404.

### Live selling BA PDC — Tahap 2b verifikasi & rekap (migrasi 086)

§4.7–4.8 [lembar rancangan](keputusan/2026-12-18-live-selling-pdc.md): `controllers/Pdc_live_verifikasi.php`,
`models/Pdc_live_review_model.php`, `views/pdc/_live_verifikasi.php`; perubahan di `Pdc_live`, `Pdc_live_ekspor`,
`Pdc_live_model` (`recap`, durasi ekspor), `Pdc_live_export_model` (`durations`, `final_by_ba`), `Pdc_live_setting_model`
(`holders_in_month`, `host_rows`, `holder_on`), `Notification_model`, `live.php`, `live_tim.php`.

- **Status bulan per BA** (`pdc_live_reviews`, riwayat utuh; status = aksi terakhir): *Belum diajukan* → **Ajukan** (BA sendiri,
  `pdc.live`) → *Menunggu verifikasi* → **Setujui** / **Kembalikan** (`pdc.live_verify`, catatan wajib saat mengembalikan) →
  *Disetujui* / *Dikembalikan* (BA bisa mengajukan lagi). **Buka kunci** bulan yang sudah disetujui hanya `pdc.live_settings`,
  catatan wajib → kembali *Belum diajukan*. Bulan sendiri tidak bisa diverifikasi sendiri; dua pemeriksa bersamaan dicegah
  (baris akun BA dikunci selama transaksi, status tidak sesuai → 409).
- **Syarat ajukan**: bulan sudah lewat, sudah tanggal kunci (tgl 15 bulan berikutnya), BA memegang minimal satu akun di bulan
  itu, dan **semua** akun tersebut punya ekspor aktif (akun yang belum disebut di pesan & di kartu).
- **Kunci**: selama *Menunggu verifikasi* / *Disetujui*, laporan harian bulan itu tidak bisa ditambah, diubah, atau dihapus
  (juga memindahkan laporan ke/dari bulan itu), dan ekspor akun yang dipegang BA tersebut tidak bisa diunggah ulang — tombolnya
  disembunyikan & server menolak.
- **Kartu *Verifikasi <bulan>*** di halaman BA (bulan yang sudah lewat): status, penjelasan / syarat yang belum terpenuhi,
  tombol sesuai peran (modal dengan catatan), riwayat aksi + pelaku + waktu + catatan.
- **Durasi TikTok dari ekspor** (§4.2): sesi laporan yang berpasangan dengan sesi ekspor memakai durasi ekspor (sampai detik)
  untuk total harian & penilaian target; durasi ekspor tampil di bawah durasi laporan bila berbeda.
- **Halaman tim** bulan yang sudah lewat: kolom *Omzet final* & *Verifikasi* per BA (kolom *Target harian* — target hari ini — hanya di bulan berjalan). Omzet final mengikuti penanggung jawab akun:
  TikTok per sesi menurut tanggal mulainya, Shopee (rekap sebulan) milik penanggung jawab di hari terakhir bulan; omzet pada hari
  tanpa penanggung jawab tampil sebagai peringatan. **Unduh Excel** (`/pdc/live/rekap?bulan=`, `pdc.live_verify`, tercatat di log
  ekspor): satu baris per BA — bulan, BA, status, hari live, sesi, total durasi (menit), hari kurang target, omzet sementara,
  omzet final Shopee / TikTok / total, pesanan; baris *(Tanpa BA)* bila ada.
- **Notifikasi**: Supervisor & Admin PDC — bulan BA lain *menunggu verifikasi* (Perlu tindakan); BA — bulannya dikembalikan /
  dibuka kuncinya (Perlu tindakan, dengan catatan) atau disetujui (Informasi), 14 hari terakhir.

### Live selling BA PDC — Tahap 3 insentif (migrasi 097)

§13 [lembar rancangan](keputusan/2026-12-18-live-selling-pdc.md): `models/Pdc_live_incentive_model.php`,
`views/pdc/_live_insentif.php`; perubahan di `Pdc_live_pengaturan` (`simpan_rumus`, `hapus_rumus`), `Pdc_live_review_model`
(`act` → bekukan / hapus), `Pdc_live_model::recap`, `Pdc_live` (`_review`), `Pdc_live_verifikasi::rekap`, `live_pengaturan.php`,
`live_tim.php`, `live.php`.

- **Rumus insentif** (Pengaturan live selling, `pdc.live_settings`): berlaku sejak **bulan** tertentu (satu rumus per bulan;
  bulan X memakai rumus terbaru yang ≤ X) — persen omzet final Shopee & TikTok (boleh koma), rupiah per jam live (opsional),
  sampai 3 **bonus tingkat** (omzet final total ≥ Rp X → tambahan Y% dari seluruh omzet final; tingkat tercapai dengan persen
  terbesar). Daftar menandai *Berlaku sekarang* / *Akan berlaku*; ubah & hapus (konfirmasi).
- **Hitungan**: persen omzet per platform + bonus tingkat + total durasi laporan × rupiah per jam, tiap bagian dibulatkan ke
  rupiah. Hari kurang target **tidak** memotong insentif.
- **Perkiraan → Final**: bulan yang sudah lewat menampilkan *Perkiraan*; saat **Setujui** angka & salinan rumus dibekukan
  (`pdc_live_incentives`) sehingga perubahan rumus tidak mengubahnya; **Buka kunci** menghapus angka beku.
- **Kartu *Insentif <bulan>*** di halaman live BA (bulan yang sudah lewat; BA sendiri, Supervisor, Admin PDC): status, rincian
  per bagian, total. **Halaman tim**: kolom *Insentif* (label *Perkiraan* bila belum disetujui). **Rekap Excel**: + Status
  insentif, Rumus berlaku sejak, Insentif omzet, Bonus tingkat, Insentif jam live, Insentif total.

### Analisis Kulit (LineVu) Primaderma Center (migrasi 082, Tahap 6)

Keputusan 16 Des 2026 ([lembar keputusan](keputusan/2026-12-16-linevu-pdc.md)): `controllers/Pdc_analisis.php` **mewarisi**
`Analisis_kulit` (baca PDF di browser, 11 foto WebP, validasi, perbandingan, URL foto bertanda tangan) dan hanya menimpa yang
berbeda — konstanta `IMPORT_OPEN`, `IMPORT_PERM`, `VIEW_PERMS`, `DELETE_PERM`, `KEEP_IDENTITY`, `BASE`, `PAGE` serta method
`_scope`, `_list_scope`, `_store_choice`, `_chosen_store`, `_product_options`, `_products`. View `analisis_kulit/*` dipakai
bersama lewat `$skin_base` (`analisis-kulit` | `pdc/analisis-kulit`). Impor lapangan tetap `Analisis_kulit::IMPORT_OPEN = FALSE`.

- **Menu *Analisis Kulit*** (`/pdc/analisis-kulit`, izin `pdc.linevu`: Admin & semua peran PDC): daftar satu baris per customer
  yang **pernah dicek di toko PDC** (cakupan `array('unit' => 'pdc')` di `Skin_analysis_model`), tombol *Impor laporan LineVu*.
- **Impor** (`/pdc/analisis-kulit/tambah[?hp=]`): toko selalu toko PDC (`Jubelio_order_model::pdc_store`; belum ada → peringatan &
  simpan ditolak), tanpa langkah *Produk yang dipakai* (kiriman `produk[]` diabaikan), nomor langkah 1–4. Customer baru → kode
  `SDA-PDC-…`. Customer lama → `Customer_model::save_from_analysis` dengan `isi_kosong`: nama, gender, tanggal lahir
  (`Customer_model::IDENTITY`) hanya diisi bila kosong (nama `NAMA_SEMENTARA` "PELANGGAN PDC" dianggap kosong); tipe kulit tetap
  diperbarui. PDF ganda → 409 dengan tautan ke halaman PDC.
- **Hasil** (`/pdc/analisis-kulit/lihat/<id>`, `/foto/<id>/<metrik>`, `/customer/<id>`): semua pemeriksaan customer terlihat
  (termasuk arsip lapangan), perbandingan seperti lapangan. Kartu *Dibeli di Primaderma Center* bagi pemegang `pdc.linevu`:
  `Pdc_customer_model::top_items($customer_id, $tanggal_cek)` — transaksi kasir sampai akhir hari cek.
- **Hapus** hanya `pdc.linevu_delete` (Admin & Admin PDC); foto ikut terhapus, kembali ke daftar PDC / riwayat customer.
- **Profil pelanggan** tab *Analisis Kulit*: tombol *Impor LineVu* (`?hp=` → nomor HP terisi setelah PDF dibaca) dan tanggal
  tiap hasil bertautan ke halaman hasil PDC. **Data Customer**: tautan "lihat perkembangan" ke `analisis-kulit` (Admin) atau
  `pdc/analisis-kulit` (akun PDC).
