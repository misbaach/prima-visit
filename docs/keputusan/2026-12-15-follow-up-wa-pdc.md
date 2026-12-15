# Lembar keputusan — Follow up WhatsApp & Tugas Hari Ini Primaderma Center

| | |
|---|---|
| Tanggal | 15 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi |
| Status | Disetujui — bagian 1 (manual + Tugas Hari Ini); bagian 2 (aturan otomatis, atribusi & rekap) disetujui 16 Des 2026 |
| Berlaku sejak | rilis berikutnya (migrasi 075) |

## 1. Masalah

Halaman Pelanggan (migrasi 074) menunjukkan siapa yang setia, baru, atau lama tidak datang, tetapi BA PDC belum punya tempat
untuk merencanakan dan mencatat pesan WhatsApp ke pelanggan: siapa yang sudah dihubungi, kapan, dengan pesan apa, dan apa
hasilnya. Di data asli, 45 pelanggan sedang *Perlu perhatian* (61–120 hari tidak belanja) — kelompok yang paling mungkin kembali
bila disapa tepat waktu.

## 2. Pilihan

| Hal | Pilihan | Dipilih |
|---|---|---|
| Lingkup | a. dua PR: follow up manual + Tugas Hari Ini dulu, aturan otomatis "N hari setelah belanja" + atribusi pembelian menyusul · b. semuanya sekaligus | **a** |
| Persetujuan WhatsApp | a. tidak wajib, tampil peringatan · b. wajib sebelum follow up | **a** — hanya *jangan dihubungi* yang memblokir |
| Daftar follow up | a. satu daftar bersama tim PDC (filter *Milik saya*) · b. tiap BA hanya miliknya | **a** |
| Pengelola template | a. Admin & Admin PDC (izin baru `pdc.settings`) · b. semua peran PDC · c. Admin saja | **a** |

## 3. Keputusan

> Unit **Primaderma Center** mendapat menu **Tugas Hari Ini** dan **Follow up** untuk **Admin, BA PDC, Supervisor PDC & Admin
> PDC** (izin `pdc.serve`), serta **Template WA** untuk **Admin & Admin PDC** (izin baru `pdc.settings`). Follow up = pesan
> WhatsApp yang direncanakan untuk satu pelanggan pada satu tanggal. BA memilih template — variabel `{nama}`, `{produk}`,
> `{tanggal_belanja}`, `{nama_ba}` terisi otomatis — dan **masih bisa mengubah pesannya**. Tombol **Buka WhatsApp** membuka
> `wa.me` dengan pesan itu; BA mengirim sendiri dari WhatsApp lalu menandai hasilnya:
> **direncanakan → terkirim → dibalas → membeli**, atau **batal** (selama belum selesai). Setiap perubahan status mencatat akun &
> waktunya. Aplikasi tidak mengirim pesan sendiri.

Tugas Hari Ini menampilkan, untuk seluruh tim:
- **Follow up jatuh tempo** — direncanakan hari ini atau terlambat (angka juga tampil sebagai lencana di menu);
- **Ulang tahun** dalam 7 hari ke depan;
- **Sapa pelanggan baru** — belanja pertama dalam 7 hari terakhir;
- **Perlu perhatian** — tidak belanja 61–120 hari.

Rincian aturan:
- Tugas hilang setelah dibuatkan follow up atau **dilewati**. Ulang tahun muncul lagi tahun berikutnya; *Perlu perhatian* muncul
  lagi bila pelanggan belanja lalu kembali lama tidak datang. Pelanggan yang masih punya follow up terbuka tidak muncul di tugas.
- Pelanggan **jangan dihubungi**: tidak muncul di tugas, follow up baru ditolak, follow up lama tidak bisa ditandai terkirim
  (hanya dibatalkan). Belum tercatat setuju WhatsApp: hanya peringatan.
- Pesan maks. 1.000 karakter; variabel yang belum terisi (mis. `{produk}` kosong) harus diisi atau dihapus sebelum disimpan.
  Tanggal rencana: hari ini sampai setahun ke depan.
- `{nama}` & `{nama_ba}` = nama panggilan (kata pertama tanpa sapaan seperti *Ibu*, *Pak*, *Kak*).
- Template nonaktif tidak bisa dipilih, tetapi follow up yang sudah dibuat dengannya tetap utuh.

## 4. Contoh pemeriksaan

1. Masuk sebagai BA PDC → menu *Tugas Hari Ini* & *Follow up* ada, *Template WA* tidak; pelanggan yang lama tidak belanja ada di
   *Perlu perhatian*.
2. Klik *Follow up* di tugas itu → template *Kangen belanja* terpilih, nama pelanggan, barang terakhir & nama Anda sudah terisi;
   simpan → tugas pindah ke *Follow up jatuh tempo*, lencana menu menunjukkan 1.
3. *Buka WhatsApp* → WhatsApp terbuka dengan nomor & pesan itu; *Tandai terkirim* → pindah ke tab *Menunggu hasil*;
   *Membeli* → tab *Selesai* dengan jejak siapa & kapan.
4. *Lewati* satu tugas → tidak muncul lagi.
5. Masuk sebagai Admin PDC → *Template WA*: tambah, ubah, nonaktifkan template.
6. Masuk sebagai BA atau TL retail → tidak ada menu PDC; membuka alamatnya ditolak.

## 5. Dampak

- Halaman/menu baru: *Primaderma Center → Tugas Hari Ini* (`/pdc/tugas`), *Follow up* (`/pdc/follow-up`), *Template WA*
  (`/pdc/template`); tombol *Follow up* & tab *Follow up* di profil pelanggan.
- Data lama yang perlu disesuaikan (migrasi)? **Tidak** — 075 menambah izin `pdc.settings`, 4 tabel baru
  (`pdc_wa_templates` berisi 4 template awal, `pdc_followups`, `pdc_followup_log`, `pdc_task_skips`).
- Perlu diumumkan ke: BA PDC · Supervisor PDC · Admin PDC.
- Baris di [ATURAN-AKSES.md](../ATURAN-AKSES.md) yang diubah: §3 (Tugas Hari Ini, Follow up, Template WA).
- Menyusul (PR berikutnya): aturan otomatis "N hari setelah belanja" dan atribusi pembelian ≤ 14 hari setelah pesan terkirim —
  diputuskan 16 Des 2026: [bagian 2](2026-12-16-follow-up-otomatis-pdc.md).
