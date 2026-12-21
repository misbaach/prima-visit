# Lembar keputusan — Follow up WhatsApp PDC bagian 2: aturan otomatis, atribusi & rekap

| | |
|---|---|
| Tanggal | 16 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi |
| Status | Disetujui — cara kerja aturan diubah 21 Des 2026: [follow up otomatis dari penjualan](2026-12-21-follow-up-dari-penjualan.md) |
| Berlaku sejak | rilis berikutnya (migrasi 076) |
| Lanjutan dari | [Follow up WhatsApp & Tugas Hari Ini (bagian 1)](2026-12-15-follow-up-wa-pdc.md) |

## 1. Masalah

Bagian 1 memberi BA PDC Tugas Hari Ini (ulang tahun, pelanggan baru, perlu perhatian) dan pencatatan follow up. Dua hal belum
ada: pengingat rutin sesudah belanja (mis. menanyakan hasil pemakaian dua minggu kemudian), dan bukti apakah pesan WhatsApp
benar-benar menghasilkan belanja — selama ini status *membeli* hanya ditandai BA sendiri, tanpa nilai belanja.

## 2. Pilihan

| Hal | Pilihan | Dipilih |
|---|---|---|
| Cara kerja aturan | a. grup tugas di Tugas Hari Ini (BA menekan Follow up, template terpilih) · b. cron membuat follow up *direncanakan* tiap malam | **a** |
| Pemicu | a. setiap belanja (acuan = belanja terakhir) · b. bisa dibatasi barang tertentu | **a** |
| Atribusi pembelian | a. otomatis *membeli* + order tertaut · b. hanya saran, BA yang menandai | **a** |
| Rekap hasil | a. ringkasan 30 hari di halaman Follow up, per template & per BA · b. belum perlu | **a** |

## 3. Keputusan

> Admin & Admin PDC (izin `pdc.settings`) mengelola **aturan otomatis** di halaman **Template WA**: nama, **N hari setelah
> belanja** (1–365), template, aktif. Setiap aturan aktif menjadi bagian sendiri di **Tugas Hari Ini**: pelanggan yang belanja
> terakhirnya di Primaderma Center **N sampai N+6 hari lalu**, dengan template aturan sudah terpilih. Belanja lagi → hitungan
> mulai dari awal. Aturan awal: *Tanya hasil pemakaian*, 14 hari.
>
> Saat follow up ditandai **terkirim**, aplikasi menyimpan siapa & kapan. Bila pelanggan belanja di Primaderma Center **setelah**
> waktu itu dan **paling lama 14 hari** kemudian, belanja pertama itu ditautkan ke follow up dan statusnya otomatis menjadi
> **membeli** (jejak: *Membeli otomatis*). Halaman **Follow up** menampilkan rekap **30 hari terakhir**: terkirim, membeli,
> konversi, nilai belanja — juga per template & per pengirim.

Rincian aturan:
- Tugas aturan mengikuti aturan tugas bagian 1: tidak tampil untuk pelanggan *jangan dihubungi* atau yang masih punya follow up
  terbuka; hilang setelah dibuatkan follow up atau dilewati (dicatat per aturan & tanggal belanja terakhir).
- Template aturan harus aktif saat disimpan. Bila templatenya kemudian dinonaktifkan, halaman Template WA memberi peringatan dan
  modal follow up memakai template pertama yang aktif.
- Aturan tidak dihapus, hanya dinonaktifkan; follow up yang sudah dibuat darinya tetap menampilkan nama aturannya.
- Atribusi berjalan setiap selesai sinkron Jubelio (cron per jam di server, tombol *Sinkron sekarang*) dan saat halaman Follow up
  dibuka. Belanja sebelum pesan ditandai terkirim tidak dihitung (mis. belanja yang memicu tugas *Sapa pelanggan baru*).
- Follow up yang sudah ditandai *membeli* oleh BA tetap ditautkan ke belanjanya (untuk nilai rekap) tanpa jejak tambahan.
  Follow up yang dibatalkan tidak diubah.
- Rekap dihitung dari follow up yang **ditandai terkirim** dalam 30 hari terakhir; *pengirim* = akun yang menandai terkirim.

## 4. Contoh pemeriksaan

1. Masuk sebagai BA PDC → Tugas Hari Ini punya bagian *Tanya hasil pemakaian* berisi pelanggan yang belanja terakhirnya 14–20
   hari lalu; *Follow up* → template *Tanya hasil pemakaian* terpilih, nama barang terakhir terisi.
2. Masuk sebagai Admin PDC → Template WA → *Tambah aturan* "Ingatkan stok", 30 hari, template *Kangen belanja* → bagian baru
   muncul di Tugas Hari Ini; nonaktifkan → bagian itu hilang.
3. Tandai satu follow up *terkirim*; setelah pelanggan itu belanja di PDC dan sinkron Jubelio berjalan, follow up pindah ke tab
   *Selesai* sebagai *Membeli otomatis* dengan nilai & nomor order.
4. Halaman Follow up menampilkan *Hasil 30 hari terakhir*; buka *Rincian* untuk angka per template & per BA.

## 5. Dampak

- Halaman yang berubah: Tugas Hari Ini (bagian per aturan), Follow up (rekap, belanja tertaut), Template WA (bagian *Aturan
  otomatis*), tab Follow up di profil pelanggan (nama aturan & belanja tertaut).
- Data lama yang perlu disesuaikan (migrasi)? **Ya, kecil** — 076 menambah tabel `pdc_followup_rules` (1 aturan awal), kolom
  `aturan_id`, `terkirim_oleh`, `terkirim_pada`, `salesorder_id` di `pdc_followups` (follow up yang sudah terkirim diisi dari
  jejaknya), `aturan_id` di `pdc_task_skips`, dan jejak tanpa akun (`pdc_followup_log.oleh` boleh kosong).
- Perlu diumumkan ke: BA PDC · Supervisor PDC · Admin PDC.
- Baris di [ATURAN-AKSES.md](../ATURAN-AKSES.md) yang diubah: §3 (Template WA — termasuk aturan otomatis).
