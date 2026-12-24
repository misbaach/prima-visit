# Lembar keputusan — Pengaturan Primaderma Center

> **Pembaruan 24 Des 2026:** tab diganti halaman kartu, dan *Template WA* & *Aturan* pindah ke modul Follow up
> (`/pdc/follow-up/template`, `/pdc/follow-up/aturan`) — lihat [redesign sidebar tahap 2](2026-12-24-sidebar.md).

| | |
|---|---|
| Tanggal | 21 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi |
| Status | Disetujui — tahap 1 (migrasi 090), tahap 2 (migrasi 091), tahap 3 (migrasi 092) |
| Berlaku sejak | rilis berikutnya |
| Mengubah | [Follow up dari penjualan](2026-12-21-follow-up-dari-penjualan.md) (aturan bawaan 7 hari) · [Pengingat hampir habis](2026-12-16-pengingat-habis-pdc.md) (letak halaman lama pakai) |

## 1. Masalah

Pengaturan follow up PDC tersebar: template & aturan di menu *Template WA*, lama pakai barang di halaman *Barang Jubelio*
(dibuka dari kartu di Template WA), sinkron Jubelio di Beranda, penjual Jubelio di bawah Penjualan. Belum ada tempat untuk
cara pakai produk, ajakan cek kulit ulang, dan saran produk dari hasil cek kulit — yang di Prima 360 ada di satu halaman Pengaturan.

## 2. Pilihan

| Hal | Pilihan | Dipilih |
|---|---|---|
| Restock (+45 hari) | a. 45 hari bawaan + per barang · b. aturan 45 hari untuk semua belanja · c. tetap per barang (lama pakai) | **c** |
| Ajakan cek kulit (+60 hari) | a. otomatis menjadi follow up · b. saran di Tugas Hari Ini (Follow up / Lewati) | **b** |
| Produk yang disarankan dari hasil kulit | a. Master Produk · b. barang Jubelio | **a** |
| Pemicu saran produk | a. ambang angka metrik (di bawah/di atas X) · b. status LineVu per metrik (Baik/Normal/Buruk; sebum Kering–Berminyak) | **b** |
| Tahapan | a. 3 PR berurutan · b. 1 PR | **a** |

## 3. Keputusan

> Menu **Template WA** di grup Primaderma Center diganti **Pengaturan** (Admin & Admin PDC, izin `pdc.settings`) dengan empat tab:
> 1. **Template WA** — template pesan (seperti sebelumnya).
> 2. **Aturan** — *Saran follow up otomatis*: aturan "N hari setelah belanja" (bawaan **7 hari**), pengingat restock per barang,
>    dan (tahap 2) ajakan cek kulit 60 hari setelah cek kulit terakhir. (Tahap 3) *Saran produk dari hasil cek kulit*.
> 3. **Produk** — barang kasir Jubelio: **cara pakai** (baru, variabel `{cara_pakai}`), lama pakai (restock) & tautan Master Produk.
> 4. **Sinkronisasi** — status & tombol sinkron Jubelio (kartu yang sama dengan Beranda PDC) + tautan penjual Jubelio ke akun BA.
>
> Tambahan 22 Des 2026: tab kelima **Toko & Tim** (pindahan dari Beranda PDC); kartu sinkron Jubelio tidak lagi di Beranda,
> hanya di tab Sinkronisasi — [lembar keputusan Beranda PDC](2026-12-22-beranda-pdc.md).

Rincian tahap 1:
- Aturan bawaan *Tanya hasil pemakaian* diubah dari 14 menjadi **7 hari setelah belanja** (migrasi 090, hanya bila Admin belum
  mengubahnya). Follow up otomatisnya yang belum dikirim dijadwalkan ulang ke belanja + 7 hari.
- **Mengubah jumlah hari** sebuah aturan kini ikut menjadwalkan ulang follow up otomatis aturan itu yang masih *direncanakan*.
- **Restock** tetap per barang lewat *lama pakai*. Barang yang belum diatur dan belum punya saran dari data terisi **45 hari** saat
  dibuka (Admin tetap bisa mengosongkan untuk mematikan).
- **Cara pakai**: teks singkat per barang Jubelio (≤ 300 karakter). Di follow up otomatis `{cara_pakai}` = cara pakai barang di
  order pemicu: satu barang → teksnya; beberapa → "Barang A: …; Barang B: …"; Hampir habis → barang itu. Bila belum ada yang diisi,
  `{cara_pakai}` dibiarkan terlihat di pesan supaya BA melengkapinya sebelum mengirim. Filter *Cara pakai belum diisi*.
- URL lama `/pdc/template` & `/pdc/template/lama-pakai` tetap terbuka (penanda lama tidak rusak).

Rincian tahap 2 — **Ajakan cek kulit ulang** (migrasi 091):
- Saran (bukan follow up otomatis) di Tugas Hari Ini, bagian *Ajakan cek kulit ulang*: pelanggan yang cek kulit LineVu
  **terakhirnya di toko Primaderma Center** N hari lalu (bawaan **60**), tampil selama **7 hari** (hari ke-60 s.d. 66), dengan
  tombol Follow up / Lewati. Pelanggan yang belum pernah belanja ikut (cek kulit saja cukup). Cek kulit di toko lapangan tidak
  dihitung. Kunci = tanggal cek terakhir, jadi Lewati / follow up berlaku sampai cek kulit berikutnya.
- Seperti tugas lain: tidak tampil untuk *jangan dihubungi* atau bila masih ada follow up terbuka (follow up otomatis dari
  penjualan yang masih direncanakan tidak menghalangi).
- Template awal **Ajakan cek kulit ulang** (jenis `cek_kulit`) dengan variabel baru **`{tanggal_cek}`** = tanggal cek kulit
  terakhir; terpilih otomatis saat Follow up dari tugas ini. Dari profil pelanggan `{tanggal_cek}` belum terisi otomatis.
- Jumlah hari diatur di Pengaturan → Aturan (kartu *Ajakan cek kulit ulang*, tanda **Saran**; 14–365 hari, kosong = mati;
  `app_settings` `pdc_cek_kulit_hari`). Aturan belanja & pengingat restock bertanda **Otomatis**.

- Dari profil pelanggan (tahap 3) `{tanggal_cek}` terisi tanggal cek kulit terakhir di PDC.

Rincian tahap 3 — **Saran produk dari hasil cek kulit** (migrasi 092):
- Aturan di Pengaturan → Aturan, bagian *Saran produk dari hasil cek kulit*: **"bila hasil metrik X berstatus Y → sarankan
  produk Z"** (tabel `pdc_skin_suggestions`). Pemicunya **status dari laporan LineVu**, bukan ambang angka — sama dengan prinsip
  modul Analisis Kulit (aplikasi tidak menilai arah angka sendiri), dan angka tiap metrik punya skala berbeda. Produk = produk
  **Jual** di Master Produk; satu hasil boleh beberapa produk (ditambah satu per satu), saran ganda ditolak, hapus lewat dialog
  konfirmasi. Produk Master yang dinonaktifkan tidak disarankan (aturannya tetap, bertanda *nonaktif*).
- Dicocokkan dengan **cek kulit LineVu terakhir pelanggan di toko Primaderma Center** (cek di toko lapangan tidak dihitung).
- **Profil pelanggan** (tab Ringkasan, peran PDC): kartu *Saran dari cek kulit* — tanggal cek terakhir + metrik → produk; bila
  tidak ada yang cocok: "Belum ada saran produk untuk hasil ini". Tanpa cek kulit di PDC → kartu tidak tampil.
- **Modal follow up** (dari profil & Tugas Hari Ini): tombol saran produk di bawah *Produk* — ketukan pertama mengganti produk
  bawaan, berikutnya menambahkan ("A, B"); `{produk}` di pesan ikut berubah.
- Variabel baru **`{ringkasan_kulit}`** = metrik yang punya saran, mis. "pori-pori, sebum berminyak dan kilau kulit" (label tanpa
  keterangan dalam kurung; sebum memakai statusnya). Tidak ada saran → dibiarkan terlihat supaya BA mengisi/menghapusnya. Terisi
  di modal follow up dan di follow up otomatis dari penjualan (bersama `{tanggal_cek}`).
- Template awal **Saran produk dari hasil cek kulit** (jenis Umum — dipilih BA sendiri) memakai `{tanggal_cek}`,
  `{ringkasan_kulit}` & `{produk}`.

## 4. Contoh pemeriksaan

1. Login Admin PDC → menu **Pengaturan** → tab Template WA, Aturan, Produk, Sinkronisasi.
2. Tab Aturan → *Tanya hasil pemakaian* **7 hari setelah belanja**; ubah ke 10 hari → follow up otomatis yang belum dikirim
   pindah tanggal rencananya.
3. Tab Produk → *Atur* sebuah barang → isi *Cara pakai* → simpan. Tambahkan `{cara_pakai}` ke template *Tanya hasil pemakaian*.
   Belanja berikutnya barang itu → pesan follow up memuat cara pakainya.
4. Tab Sinkronisasi → kartu sinkron Jubelio + *Atur penjual*.
5. BA PDC / Supervisor PDC tidak melihat menu Pengaturan (403 bila membuka URL-nya).
6. (Tahap 2) Pelanggan yang cek kulit LineVu di PDC 60 hari lalu → Tugas Hari Ini → *Ajakan cek kulit ulang* → Follow up: template
   *Ajakan cek kulit ulang* dengan tanggal cek terisi. Pengaturan → Aturan → ubah ke 59 hari / kosongkan → bagian berubah / hilang.
7. (Tahap 3) Pengaturan → Aturan → *Tambah saran*: Pori-pori · Buruk → sebuah serum. Buka profil pelanggan yang cek kulit
   terakhirnya di PDC berpori-pori Buruk → kartu *Saran dari cek kulit*; *Follow up* → pilih template *Saran produk dari hasil cek
   kulit* → ketuk tombol saran → produk & "yang perlu perhatian: pori-pori" terisi.

## 5. Dampak

- Halaman yang berubah: menu PDC (*Template WA* → *Pengaturan*), Template WA, aturan (pindah ke tab Aturan), Barang Jubelio (tab
  Produk + kolom cara pakai), Beranda PDC (kartu sinkron kini partial bersama, tampilan sama).
- Data lama yang perlu disesuaikan (migrasi)? **Ya, kecil** — 090 menambah `pdc_item_durations.cara_pakai` dan mengubah aturan
  bawaan 14 → 7 hari (+ jadwal ulang follow up otomatisnya yang belum dikirim). 091 menambah jenis `cek_kulit` (ENUM sumber follow
  up, lewati tugas, template), template *Ajakan cek kulit ulang* dan pengaturan 60 hari. 092 menambah tabel
  `pdc_skin_suggestions` (kosong) dan template *Saran produk dari hasil cek kulit*.
- Perlu diumumkan ke: Admin PDC (letak menu baru, isi cara pakai, tambahkan `{cara_pakai}` ke template bila ingin dipakai; isi
  saran produk dari hasil cek kulit), BA PDC (tombol saran produk di modal follow up).
- Baris di [ATURAN-AKSES.md](../ATURAN-AKSES.md) yang diubah: tidak ada (izin tetap `pdc.settings` / `pdc.sync`).
