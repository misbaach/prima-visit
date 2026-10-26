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
8. [Jadwal tim & notifikasi](#8-jadwal-tim--notifikasi)
9. [Kode barang & ekspor Excel](#9-kode-barang--ekspor-excel)
10. [Kinerja dengan data besar](#10-kinerja-dengan-data-besar)
11. [Analisis kulit (LineVu)](#11-analisis-kulit-linevu)

---

## 1. Peran, wilayah & hak akses

| Role (`roles.kode`) | Tugas utama | Cakupan data |
|---|---|---|
| Beauty Advisor (`ba`) | Kunjungan harian ke toko, LogBook customer, kondisi tester, mengajukan surat permohonan | Datanya sendiri, toko di kota tugasnya |
| Team Leader (`tl`) | Jadwal tim, target, memantau BA, validasi surat tahap TL, kunjungan toko | Kota tugasnya (`users.kota_id`) |
| Manager Retail (`manager_retail`) | Validasi surat tahap MR, memantau TL, memantau BA di kota tanpa TL, Data Master kota/retailer/toko | Nasional bila tanpa kota tugas; satu kota bila diisi |
| Admin Wilayah (`admin_wilayah`) | Barang masuk & stok opname, validasi surat produk jual | Semua kota di provinsinya (`users.provinsi_kode`) |
| Admin (`admin`) | Data master, akun, permission; bisa mewakili tahap persetujuan mana pun | Semua |

Hak akses = **permission per fitur** (31 permission, daftar & default per role di `application/config/access.php`). Admin bisa mengubah hak role dan menambah/mencabut hak per akun di menu **Permission**. Semua pemeriksaan dilakukan di server (`MY_Controller::require_perm()` / `can()`), bukan hanya menyembunyikan menu.

### Batas wilayah (Team Leader, Admin Wilayah, Manager Retail)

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

### Role Manager Retail

Akun demo: `sinta.mr@primaderma.id` (nasional). MR tanpa kota = semua wilayah; MR berkota = kota itu. Hak bawaan (migrasi 023):

- **Validasi surat permohonan** (tahap setelah Team Leader, atau tahap pertama di kota tanpa TL) — `permohonan.approve_mr`, cakupan penuh wilayahnya.
- **Memantau Team Leader** — menu *Kunjungan TL* (`kunjungan_tl.view`, juga dimiliki Admin): posisi tiap TL hari ini, rekap per TL (jumlah kunjungan, toko berbeda, rata-rata durasi, lupa check-out, kunjungan terakhir), dan detail kunjungan beserta catatannya; filter tanggal/TL/toko/status. Dashboard MR & Admin menampilkan kartu *Kunjungan Team Leader hari ini*.
- **Memantau BA di kota tanpa Team Leader** — Jadwal Tim, Target & KPI, Performa BA, Riwayat LogBook, Riwayat Kunjungan, ringkasan tim di dashboard, dan notifikasi "ditutup otomatis" hanya mencakup **kota yang belum punya TL aktif** (`User_model::ba_city_ids`, sama dengan aturan surat tanpa TL). Begitu Admin membuat/mengaktifkan akun TL untuk sebuah kota, kota itu **otomatis** pindah ke TL; bila TL dinonaktifkan, kota kembali ke MR — tidak perlu mengubah permission. Header halaman tersebut menampilkan "Wilayah kota tanpa TL".
- **Data Master Kota, Retailer, Toko** (`master.kota`, `master.toko`) — tambah, ubah, nonaktifkan seperti Admin; hapus tetap ditolak bila data masih dipakai (toko, pengguna, jadwal, stok, surat, kunjungan TL).

Implementasi cakupan: controller pemantauan BA memasang `protected $ba_monitoring = TRUE;` (Jadwal, Logbook, Performa, Target, Riwayat); `MY_Controller` lalu mempersempit wilayah MR ke kota tanpa TL, sedangkan layout (menu, badge, notifikasi surat) tetap memakai cakupan penuh lewat `MY_Model::within()`.

## 2. Kunjungan Team Leader

Menu **Kunjungan Toko** (`kunjungan_tl.record`, TL): pilih toko aktif di kota tugasnya → *Check-in* saat tiba → *Selesai & Check-out* dengan **catatan wajib** (5–1.000 karakter: temuan, kondisi BA/display/stok, tindak lanjut). Tanpa jadwal; hanya satu kunjungan berjalan per TL. Kunjungan yang lupa di-check-out ditutup otomatis keesokan hari (status *Ditutup Otomatis*, jam 23:59:59), bersamaan dengan penutupan kunjungan BA. Data di tabel `tl_visits`; ekspor Excel di halaman pantau untuk role dengan `laporan.export`.

## 3. Surat permohonan produk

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

## 4. Stok per toko & kondisi tester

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

## 5. LogBook & data customer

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

## 6. Target & KPI

Menu **Target & KPI** (permission `target.manage`, default TL & Admin) untuk mengisi target **bulanan** per toko atau per BA — setiap toko/BA boleh punya target berbeda. Tabel: `kpi_targets`.

| KPI | Realisasi dihitung dari |
|---|---|
| Kunjungan | jumlah kunjungan (check-in) |
| **Data konsumen** (migrasi 028) | customer **unik** per bulan = **baru** + **loyal** (lihat di bawah) |
| Customer dilayani | jumlah entri LogBook (aktivitas; customer yang sama bisa terhitung berkali-kali) |
| Unit terjual | qty produk dibeli di LogBook |
| Nilai penjualan (Rp) | Σ qty × harga produk dibeli di LogBook |
| Konversi beli (%) | % LogBook yang ada pembeliannya |

- **Data konsumen** (permintaan Manager Retail, target mis. 90/BA/bulan): customer baru makin sulit dicari dari bulan ke bulan, maka customer lama yang setia ikut menutup target — tetapi hanya bila membeli. Rumus tunggal `Target_model::consumers()` (dipakai Target & KPI, dashboard BA, Performa BA):
  - **Baru**: LogBook pertama customer itu di aplikasi tercatat di toko/BA ini bulan ini — dengan atau tanpa pembelian;
  - **Loyal**: sudah pernah tercatat sebelumnya (oleh BA mana pun, mis. sebelum rotasi) dan **membeli ≥ 1 produk Jual** di toko/BA ini bulan ini;
  - customer lama yang tidak membeli tidak dihitung; setiap customer dihitung **1× per bulan** walau dicatat berkali-kali.
  - Dashboard BA, Target & KPI, dan Performa BA menampilkan rincian *x baru · y loyal*; form LogBook menjelaskan aturannya saat nomor HP dikenali. "Perlu perhatian" ikut memantau target data konsumen yang tertinggal.
  - Migrasi 028 memindahkan target "Customer dilayani" bulan berjalan & seterusnya ke "Data konsumen" (bulan lalu tidak diubah).
  - Kecepatan (migrasi 029): saat LogBook disimpan, `logbooks.pertama` (LogBook pertama customer) & `logbooks.membeli` (ada produk Jual) ikut dicatat, dibaca lewat indeks covering — hitungan ±15× lebih cepat. Aman karena LogBook tidak pernah diubah/dihapus; data yang dimasukkan langsung ke database (mis. data demo) harus memanggil `Logbook_model::refresh_consumer_flags()`.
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

## 7. Performa BA

Menu **Performa BA** (permission `performa.view`, default TL & Admin) untuk memonitor setiap Beauty Advisor per bulan.

- **Ringkasan tim**: kehadiran, customer dilayani, nilai penjualan, unit terjual & konversi, data konsumen (baru · loyal), jumlah BA yang mencapai target.
- **Perlu perhatian** (otomatis): kehadiran < 90%, lupa check-out ≥ 2×, < 3 customer per kunjungan, atau target customer/unit terjual/nilai penjualan tertinggal > 20 poin dari waktu berjalan. Ambang batas ada di konstanta `Performance_model` (`application/models/Performance_model.php`).
- **Tabel peringkat** (bisa diurutkan per kolom; bawaan = data konsumen terbanyak): kehadiran (hadir ÷ jadwal), lupa check-out, rata-rata jam check-in, data konsumen (baru · loyal), customer, customer per kunjungan, nilai penjualan, unit terjual, konversi, pencapaian target.
- **Detail per BA**: KPI vs target, grafik customer harian, performa per toko, produk terlaris & sample terpakai, daftar kunjungan.
- **Ekspor Excel** (butuh `laporan.export`).

## 8. Jadwal tim & notifikasi

- **Edit jadwal** (permission `jadwal.manage`, default TL & Admin): klik sel jadwal di *Jadwal Tim* untuk mengganti BA, toko, atau tanggal (memindahkan jadwal). Aturan: hanya jadwal hari ini/ke depan yang belum di-check-in; toko harus sekota dengan BA; tanggal tujuan bukan hari libur dan BA tujuan belum punya jadwal aktif di tanggal itu. Setiap perubahan/pembatalan mencatat `diubah_oleh` & `diubah_pada`.
- **Notifikasi** di topbar ditandai sudah dibaca saat dropdown dibuka (tersimpan per akun di `notification_reads`). Notifikasi muncul lagi sebagai belum dibaca hanya bila kondisinya berubah — mis. status stok berubah dari Menipis ke Habis atau ada surat permohonan baru.

## 9. Kode barang & ekspor Excel

- Setiap produk wajib punya **kode barang** unik (huruf, angka, `- . / _`, maks. 30, disimpan huruf besar). Produk lama diberi kode sementara `JL-nnn` / `TS-nnn` / `SM-nnn` oleh migrasi 012 — ganti dengan kode asli di *Data Master → Produk*. Kode tampil di Stok Toko, form LogBook, detail LogBook, surat permohonan (web & PDF), Laporan Penjualan, dan ekspor.
- Semua ekspor (LogBook, Laporan Penjualan, Performa BA, Riwayat Kunjungan, Data Master) berupa **Excel `.xlsx`** — `application/libraries/Xlsx_writer.php` (tanpa dependensi, ±0,4 detik untuk 10.000 baris). Header tebal & dibekukan, filter otomatis, angka bertipe angka; teks selalu disimpan sebagai teks sehingga isian berawalan `=`, `+`, `-`, `@` tidak pernah dijalankan sebagai rumus, dan nomor HP `08…` tidak kehilangan angka 0.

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
- **Indeks migrasi 019**: `logbooks (visit_id, jam_kunjungan)` (menggantikan `idx_lb_visit`), `logbooks (dibuat_pada)`, `visits` & `schedules (status, tanggal)`.
- **Laporan Penjualan** memindai data periode 3× (bukan 6×): KPI dijumlahkan dari baris per BA, grafik harian & tabel produk/sample dilipat dari satu query per tanggal × produk (`Report_model::sales()`).
- Pencarian LogBook hanya men-join `users` bila ada kata kunci.
- Yang masih wajar berat: laporan/ekspor rentang panjang untuk **semua** wilayah (agregasi ratusan ribu baris, CPU MySQL). Untuk TL/Admin Wilayah (satu kota/provinsi) tetap < 0,2 dtk.

Pengukuran kecepatan rutin (sebelum/sesudah optimasi) memakai `tools/tests/perf/` — lihat [baseline 21 Okt 2026](../tools/tests/perf/BASELINE-2026-10-21.md).

## 11. Analisis kulit (LineVu)

Hasil pemeriksaan mesin cek kulit **LineVu** disimpan per customer (migrasi 024–027). Menu *Analisis Kulit* di grup Utama.

- **Hak akses**: `analisis_kulit.import` (bawaan **BA & Admin**) — impor laporan & melihat hasil **di kotanya** + yang diinputnya sendiri (migrasi 026), sehingga customer yang datang lagi tetap bisa dibandingkan walau dilayani BA lain; `analisis_kulit.view_all` (bawaan **Admin**) — melihat semua hasil. Kota analisis (`skin_analyses.kota_id`) = kota toko kunjungan saat input, atau kota pembuat bila tanpa toko. Detail/foto/riwayat di luar cakupan → 404.
- **Hapus** (`analisis_kulit.delete`, bawaan **Admin saja**, migrasi 027): tombol *Hapus* (pemeriksaan terakhir, di judul halaman) dan *Hapus pemeriksaan lama ini* (di kotak perbandingan), keduanya dengan konfirmasi; menghapus pemeriksaan itu + hasil per metrik + 11 fotonya secara permanen. **Data customer tidak ikut terhapus** (dipakai juga LogBook). Setelahnya kembali ke hasil terakhir customer, atau ke daftar bila itu pemeriksaan satu-satunya. BA tidak melihat tombolnya dan permintaan langsung ke server ditolak (403).
- **PDF tidak diunggah.** Laporan LineVu (14 halaman, berupa gambar tanpa teks, tata letak tetap) dibaca **di browser** perangkat BA: PDF.js merender halaman, Tesseract.js membaca angka (OCR), tanda centang & titik merah tipe kulit dideteksi dari warna piksel. Semua posisi memakai template tetap di `assets/js/analisis-kulit.js` — bila LineVu mengubah tata letak laporannya, template ini yang disesuaikan. Library ada di `assets/vendor/` (`npm run vendor`, versi dikunci di `package.json`); server hanya perlu menyajikannya sebagai aset statis (termasuk `*.traineddata.gz`, lihat `.htaccess`).
- **Yang disimpan**: ringkasan (tanggal periksa, usia kulit, tipe kulit mesin, kemerahan 1–5, jerawat 1–5, kelembapan total/T/U %) di `skin_analyses`; 11 analisis (pori-pori … kilau kulit) di `skin_analysis_results` — rata-rata, status (Baik/Normal/Buruk; sebum Kering … Berminyak), dan **foto wajah** yang dipotong & dikompres di browser (WebP, sisi terpanjang 720 px, ±20 KB). Server memeriksa tipe/ukuran foto lalu **meng-encode ulang** dengan GD (`libraries/Skin_photo.php`) ke `<folder unggahan>/skin/<uuid>.webp`; foto hanya bisa dibuka lewat `analisis-kulit/foto/<id>/<metrik>` yang memeriksa izin.
- **Nilai per zona wajah (A–J) tidak dibaca, ditampilkan, maupun disimpan** — cukup rata-rata & status per analisis.
- **Kartu Skin tone** menampilkan rata-rata, status, **Skin tone tipe Fitzpatrick** (Tipe I–VI, `skin_analyses.fitzpatrick`) dan **Dark circle** (Level 1 hijau … 4 merah, `lingkar_hitam`). Skala skin tone di laporan (halaman 3) berjalan **gelap → terang** ("easy to tan" → "easy to burn"), kebalikan Fitzpatrick: lingkaran paling kiri = Tipe VI, paling kanan = Tipe I.
- **Tinjau sebelum simpan**: angka dengan keyakinan OCR < 80% (atau tanda centang yang tidak jelas) ditandai **oranye** sampai diubah BA. Semua kolom hasil wajib terisi; nilai di luar skala ditolak server.
- **Customer** dikenali dari **nomor HP** (tabel `customers` yang sama dengan LogBook). Customer lama: nama/gender/tanggal lahir/tipe kulit terisi dari profilnya; yang disimpan hanya kolom yang diisi, sehingga alamat & kebutuhan kulit dari LogBook tidak tertimpa. Customer baru: nama, gender & tanggal lahir diambil dari laporan (tanggal LineVu berformat bulan/tanggal/tahun) dan wajib diperiksa BA.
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
