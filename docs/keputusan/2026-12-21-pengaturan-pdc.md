# Lembar keputusan — Pengaturan Primaderma Center

| | |
|---|---|
| Tanggal | 21 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi |
| Status | Disetujui — tahap 1 (migrasi 090), tahap 2 (migrasi 091); tahap 3 menyusul |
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
| Tahapan | a. 3 PR berurutan · b. 1 PR | **a** |

## 3. Keputusan

> Menu **Template WA** di grup Primaderma Center diganti **Pengaturan** (Admin & Admin PDC, izin `pdc.settings`) dengan empat tab:
> 1. **Template WA** — template pesan (seperti sebelumnya).
> 2. **Aturan** — *Saran follow up otomatis*: aturan "N hari setelah belanja" (bawaan **7 hari**), pengingat restock per barang,
>    dan (tahap 2) ajakan cek kulit 60 hari setelah cek kulit terakhir. (Tahap 3) *Saran produk dari hasil cek kulit*.
> 3. **Produk** — barang kasir Jubelio: **cara pakai** (baru, variabel `{cara_pakai}`), lama pakai (restock) & tautan Master Produk.
> 4. **Sinkronisasi** — status & tombol sinkron Jubelio (kartu yang sama dengan Beranda PDC) + tautan penjual Jubelio ke akun BA.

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

Tahap berikutnya (PR terpisah, mulai setelah tahap sebelumnya merged):
- **Tahap 3 — Saran produk dari hasil cek kulit**: aturan "metrik LineVu di bawah/di atas X → produk Master", tampil di profil &
  formulir follow up, variabel `{ringkasan_kulit}`.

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

## 5. Dampak

- Halaman yang berubah: menu PDC (*Template WA* → *Pengaturan*), Template WA, aturan (pindah ke tab Aturan), Barang Jubelio (tab
  Produk + kolom cara pakai), Beranda PDC (kartu sinkron kini partial bersama, tampilan sama).
- Data lama yang perlu disesuaikan (migrasi)? **Ya, kecil** — 090 menambah `pdc_item_durations.cara_pakai` dan mengubah aturan
  bawaan 14 → 7 hari (+ jadwal ulang follow up otomatisnya yang belum dikirim). 091 menambah jenis `cek_kulit` (ENUM sumber follow
  up, lewati tugas, template), template *Ajakan cek kulit ulang* dan pengaturan 60 hari.
- Perlu diumumkan ke: Admin PDC (letak menu baru, isi cara pakai, tambahkan `{cara_pakai}` ke template bila ingin dipakai).
- Baris di [ATURAN-AKSES.md](../ATURAN-AKSES.md) yang diubah: tidak ada (izin tetap `pdc.settings` / `pdc.sync`).
