# Lembar keputusan — Follow up otomatis dari penjualan (Primaderma Center)

| | |
|---|---|
| Tanggal | 21 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi |
| Status | Disetujui — aturan bawaan menjadi 7 hari & pengaturannya pindah ke menu Pengaturan: [Pengaturan PDC](2026-12-21-pengaturan-pdc.md); revisi 22 Des 2026: `{nama_ba}` = BA yang login & mengirim (migrasi 093) |
| Berlaku sejak | rilis berikutnya (migrasi 088 & 089) |
| Mengubah | [Follow up otomatis bagian 2](2026-12-16-follow-up-otomatis-pdc.md) (cara kerja aturan) · [Pengingat hampir habis](2026-12-16-pengingat-habis-pdc.md) (tugas → follow up) · [Follow up WA bagian 1](2026-12-15-follow-up-wa-pdc.md) (*Sapa pelanggan baru*) |

## 1. Masalah

Aturan "N hari setelah belanja", *Sapa pelanggan baru*, dan *Hampir habis* tampil sebagai tugas di Tugas Hari Ini. BA harus
menekan **Follow up** (lalu menyimpan modal) atau **Lewati** satu per satu sebelum pesan bisa dikirim. Untuk pengingat yang
berasal dari belanja, langkah itu hanya mengulang hal yang sudah pasti, jadi sering tertunda. Di aplikasi asal (Prima 360),
transaksi POS langsung menjadi follow up "Otomatis dari penjualan" yang tinggal dikirim.

## 2. Pilihan

| Hal | Pilihan | Dipilih |
|---|---|---|
| Yang dibuat otomatis | a. aturan N hari saja · b. aturan + Sapa pelanggan baru + Hampir habis (semua yang dipicu belanja) · c. dipilih per aturan | **b** |
| Pemilik | a. akun penjual order (tautan penjual Jubelio) · b. selalu milik tim | **a** |
| Order lama saat rilis | a. aturan dari semua pelanggan, lainnya yang masih relevan · b. semua riwayat · c. hanya yang relevan · d. hanya belanja sejak 1 Des 2026 (revisi) | ~~a~~ → **d** |
| Belanja lagi sebelum terkirim | a. follow up otomatis lama dibatalkan & diganti · b. dibiarkan keduanya | **a** |

## 3. Keputusan

> Setiap belanja POS Primaderma Center langsung menjadi **follow up "direncanakan"** dengan pesan yang sudah terisi, **tanpa
> tombol Follow up / Lewati**. Ada tiga sumber:
> - **Aturan N hari** (setiap aturan aktif di Template WA): dari belanja terakhir setiap pelanggan, direncanakan N hari setelah
>   belanja.
> - **Sapa pelanggan baru**: belanja pertama, direncanakan pada hari itu.
> - **Hampir habis**: barang yang punya lama pakai, direncanakan 7 hari sebelum perkiraan habis.
>
> Follow up ini muncul di **Follow up jatuh tempo** (Tugas Hari Ini & halaman Follow up) dengan keterangan *Dibuat otomatis dari
> penjualan SO-…*. BA cukup menekan **Buka WhatsApp**, mengirim, lalu menandai terkirim. Follow up menjadi milik akun yang
> ditautkan ke **penjual** order itu (filter *Milik saya*). `{nama_ba}` = nama panggilan **BA yang login dan mengirim** (revisi
> 22 Des 2026, lihat di bawah).

Rincian aturan:
- `{produk}` = semua barang di order pemicu ("A, B dan C"; bila terlalu panjang "… dan N produk lain"); untuk Hampir habis =
  barang itu. Template: template aturan (bila masih aktif), lalu template sejenis (*baru* / *habis*), lalu template aktif pertama.
- ~~`{nama_ba}`: nama akun yang ditautkan ke penjual → nama penjual di Jubelio → "Admin"~~ — **diganti 22 Des 2026**: pesan
  disimpan dengan `{nama_ba}` apa adanya. Saat follow up ditampilkan dan *Buka WhatsApp* ditekan, `{nama_ba}` diisi nama panggilan
  **akun yang sedang login** (Mawar login → "saya Mawar", walau penjualnya Melati). Saat *Tandai terkirim*, nama pengirim itu
  dikunci ke pesan sebagai riwayat. Berlaku juga untuk follow up manual (modal tidak lagi mengisi `{nama_ba}`; simpan tetap boleh).
  Migrasi 093 mengembalikan nama yang sudah terisi di follow up *direncanakan* menjadi `{nama_ba}` bila pesannya masih sama
  dengan template (pesan yang sudah diubah BA dibiarkan).
- Saat penjual ditautkan ke akun (halaman Penjual Jubelio), follow up otomatis yang masih terbuka dari order penjual itu pindah
  ke akun tersebut (*Milik saya*).
- **Belanja lagi** sebelum follow up otomatis terkirim → follow up lama untuk aturan yang sama (atau barang yang sama untuk Hampir
  habis) dibatalkan dengan jejak *otomatis* dan diganti yang baru. Yang sudah terkirim tidak diubah (atribusi pembelian tetap
  berjalan seperti bagian 2).
- **Tidak dibuat** untuk pelanggan *jangan dihubungi*, nomor yang bukan nomor WhatsApp Indonesia (bisa menyusul setelah nomornya
  dilengkapi), tugas yang dulu sudah di-follow up atau dilewati untuk belanja yang sama, atau bila tidak ada template aktif.
- **Order lama saat rilis** (revisi 21 Des, migrasi 089): hanya **belanja sejak 1 Desember 2026** yang dibuatkan follow up
  otomatis — semua riwayat ternyata terlalu banyak. Batas tanggal disimpan di `app_settings` (`pdc_followup_mulai`); follow up
  otomatis yang masih *direncanakan* dari belanja sebelum tanggal itu dihapus oleh migrasi. Di dalam batas itu tetap berlaku:
  Sapa pelanggan baru hanya untuk belanja pertama ≤ 7 hari lalu, Hampir habis hanya bila perkiraan habisnya paling lama 30 hari
  lalu.
- **Aturan baru** yang ditambah setelah rilis hanya berlaku untuk belanja sejak tanggal aturan dibuat, supaya tidak membanjiri
  daftar. Aturan yang dinonaktifkan berhenti membuat follow up baru; yang sudah dibuat tetap.
- Tugas yang tersisa di Tugas Hari Ini: *Ulang tahun*, *Perlu diajak kembali*, *Lengkapi data* (dan Tester). Follow up otomatis
  yang masih *direncanakan* tidak menyembunyikan tugas ini (hampir setiap pelanggan punya satu); yang sudah terkirim / dibalas
  tetap menyembunyikannya.
- Follow up otomatis dibuat setiap kali sinkron Jubelio selesai (cron per jam di server, tombol *Sinkron sekarang*) dan saat
  Tugas Hari Ini / Follow up dibuka. Sinkron ulang atau halaman yang dibuka bersamaan tidak menggandakannya.

## 4. Contoh pemeriksaan

1. Setelah rilis, buka Tugas Hari Ini sebagai BA PDC → bagian *Tanya hasil pemakaian*, *Sapa pelanggan baru*, *Hampir habis*
   tidak ada lagi; *Follow up jatuh tempo* berisi follow up dengan keterangan *Dibuat otomatis dari penjualan SO-…*, semuanya dari
   belanja sejak 1 Des 2026.
2. *Buka WhatsApp* pada salah satunya → `api.whatsapp.com` terbuka dengan nama pelanggan, barang, tanggal belanja & **nama BA
   yang login** sudah terisi; kirim, lalu *Tandai terkirim* (nama itu tersimpan di pesan).
3. Admin PDC → Penjualan → *Penjual Jubelio* → tautkan penjual ke akun BA → BA itu melihat follow up-nya di *Milik saya*.
4. Pelanggan belanja lagi sebelum pesan dikirim → setelah sinkron, follow up lamanya *Batal (otomatis)* dan ada yang baru dari
   belanja terakhir.
5. Template WA → *Tambah aturan* 30 hari → belanja berikutnya ikut dibuatkan follow up 30 hari; belanja sebelum hari ini tidak.

## 5. Dampak

- Halaman yang berubah: Tugas Hari Ini (tanpa bagian aturan, pelanggan baru, hampir habis), kartu follow up (*Dibuat otomatis dari
  penjualan*), Template WA & Barang Jubelio (keterangan aturan & lama pakai).
- Data lama yang perlu disesuaikan (migrasi)? **Ya, kecil** — 088 menambah kolom `otomatis_kunci` (unik) & `salesorder_asal` di
  `pdc_followups`, membolehkan `dibuat_oleh` kosong (follow up otomatis tanpa penjual tertaut), dan kolom `mulai` di
  `pdc_followup_rules`. Follow up otomatisnya sendiri dibuat aplikasi setelah migrasi, bukan oleh migrasi. 089 menyimpan batas
  tanggal 1 Des 2026 dan menghapus follow up otomatis *direncanakan* dari belanja sebelumnya. 093 (tanpa ubah skema)
  mengembalikan nama di follow up *direncanakan* menjadi `{nama_ba}`.
- Perlu diumumkan ke: BA PDC · Supervisor PDC · Admin PDC. Setelah rilis, daftar *Follow up jatuh tempo* berisi belanja sejak
  1 Des 2026 (sebagian sudah terlambat) — BA mengirim yang masih relevan dan membatalkan sisanya. Admin PDC sebaiknya menautkan penjual Jubelio
  ke akun BA agar *Milik saya* sesuai.
- Baris di [ATURAN-AKSES.md](../ATURAN-AKSES.md) yang diubah: tidak ada (izin tetap `pdc.serve` / `pdc.settings`).
