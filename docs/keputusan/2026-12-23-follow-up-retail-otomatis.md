# Lembar keputusan — Follow up WhatsApp Retail tahap 2A: pemicu otomatis

| | |
|---|---|
| Tanggal | 23 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi |
| Status | Disetujui — tahap 2A (migrasi 096) |
| Berlaku sejak | rilis berikutnya |
| Melanjutkan | [2026-12-23-follow-up-retail.md](2026-12-23-follow-up-retail.md) §4 (tahap 2) |

## 1. Masalah

Di tahap 1, follow up Retail hanya dibuat bila BA mengisi tanggal follow-up di LogBook atau membuatnya dari profil customer.
Customer yang menerima sample, membeli, lama tidak datang, atau berulang tahun mudah terlewat bila BA lupa membuatnya.

## 2. Pilihan

| Hal | Pilihan | Dipilih |
|---|---|---|
| Cara pemicu | a. saran dulu (BA pilih Buat / Lewati) · b. langsung jadi follow up · c. diatur per pemicu | **b** |
| Jumlah hari bawaan | a. sample 3, membeli 14, lama tidak datang 60, ulang tahun hari H · b. 7 / 30 / 90 / hari H · c. 3 / 30 / 60 / H-1 | **a** — Admin bisa mengubah |
| Pemilik ulang tahun & lama tidak datang | a. BA terakhir yang melayani · b. BA yang bertugas di toko terakhir | **a** |
| Pantau TL & Manager Retail (tahap 2B) | a. rekap per BA + daftar baca-saja · b. rekap angka saja | **a** |

## 3. Keputusan

> Empat pemicu — **setelah sample**, **setelah membeli**, **lama tidak datang**, dan **ulang tahun** — langsung membuat follow up
> *direncanakan* milik BA, dengan template yang jenisnya cocok. Admin mengatur pemicu mana yang aktif dan setelah berapa hari.

Rincian aturan:
- **Setelah sample**: LogBook berisi sample tanpa pembelian → follow up pada hari ke-3 setelah kunjungan, milik BA kunjungan.
- **Setelah membeli**: LogBook berisi pembelian → hari ke-14, milik BA kunjungan.
- **Lama tidak datang**: kunjungan terakhir customer di LogBook sudah 60 hari → milik BA LogBook terakhir. Bila customer datang
  lagi (LogBook baru), follow up ini dibatalkan otomatis selama belum terkirim.
- **Ulang tahun**: tepat di hari ulang tahun (tanggal lahir customer terisi) → milik BA LogBook terakhir.
- Hanya pemicu yang jatuh dalam **7 hari terakhir** dibuatkan; data lama tidak dibuat sekaligus saat fitur dinyalakan.
- **Tidak dibuat** bila: BA pemilik sudah nonaktif (menunggu Admin memindahkan di tahap 2B), customer *jangan dihubungi*, nomor
  bukan nomor WhatsApp, LogBook itu sudah punya follow up dari isian tanggal, atau — selain ulang tahun — customer masih punya
  follow up *direncanakan* milik BA yang sama (agar tidak disapa dua kali).
- **Template**: jenis yang sama dengan pemicu, template pribadi BA lebih dulu, lalu template bersama, lalu *umum*. Dua jenis
  baru: *Lama tidak datang* dan *Ulang tahun*, dengan template bersama awal.
- **Waktu berjalan**: sekali sehari lewat tugas harian (Cron), atau saat BA pertama kali membuka aplikasi hari itu bila Cron belum
  berjalan, dan setiap Admin menyimpan pengaturan. Tidak pernah ganda walau berjalan berkali-kali.
- **Tanda**: kartu follow up dan Beranda BA menampilkan *Otomatis · …*; jejak statusnya "Dibuat sistem".
- **Pengaturan** (Admin) ada di halaman Template WA: centang aktif dan jumlah hari 1–365 per pemicu (ulang tahun hanya aktif /
  nonaktif). BA melihat ringkasannya.

## 4. Contoh pemeriksaan

1. BA mencatat LogBook dengan sample (tanpa pembelian), tanpa tanggal follow-up → 3 hari kemudian follow up *Otomatis · Setelah
   sample* muncul di tab *Jatuh tempo* dan di Beranda BA, dengan template "Tanya hasil sample".
2. Customer yang tanggal lahirnya hari ini → follow up *Otomatis · Ulang tahun* milik BA yang terakhir melayaninya.
3. Customer yang terakhir datang 60 hari lalu → *Otomatis · Lama tidak datang*; customer itu datang lagi → follow up tadi
   berstatus *Batal* oleh sistem.
4. Admin mematikan *Setelah sample* di Template WA → LogBook sample berikutnya tidak dibuatkan follow up otomatis.
5. Customer *jangan dihubungi* atau BA nonaktif → tidak ada follow up otomatis.

## 5. Dampak

- Data lama yang perlu disesuaikan (migrasi)? **Ya, kecil**: 096 menambah kolom `sumber` & `otomatis_kunci` di
  `retail_followups`, membolehkan pembuat / pencatat status kosong (= sistem), dua jenis & dua template bersama, dan pengaturan
  `retail_fu_*` di `app_settings`. Follow up lama tidak berubah (sumber *logbook* / *manual*).
- Setelah dipasang, hari pertama akan langsung membuat follow up untuk pemicu 7 hari terakhir (mis. ulang tahun minggu ini).
- Kode: `models/Retail_followup_auto_model.php` (baru), `Retail_followup_model`, `Retail_wa_template_model`,
  `controllers/Follow_up_template.php`, `Cron.php`, `libraries/Layout.php`, `views/follow_up/_otomatis.php` (baru),
  `_item.php`, `template.php`, `views/dashboard/ba.php`.
- Uji: `tools/tests/e2e/follow-up-retail-otomatis.js` (baru); `follow-up-retail.js` disesuaikan.
- Dokumen: FITUR §5, ATURAN-AKSES §2.
- Perlu diumumkan ke: seluruh BA Retail.
- Tahap 2B: [2026-12-23-follow-up-retail-pantau.md](2026-12-23-follow-up-retail-pantau.md) (migrasi 098) — menu Follow up
  per toko untuk TL / Manager Retail / Admin; Admin memindahkan follow up BA nonaktif per toko, pemicu otomatis ikut ke penggantinya.
