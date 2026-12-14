# Lembar keputusan — <judul singkat>

Salin berkas ini ke `docs/keputusan/YYYY-MM-DD-<judul>.md`, isi, lalu setujui **sebelum** kode diubah.
Satu lembar = satu keputusan. Bahasa sehari-hari; tanpa istilah kode.

| | |
|---|---|
| Tanggal | <tgl> |
| Diputuskan oleh | <nama / jabatan> |
| Status | Usulan · Disetujui · Dibatalkan |
| Berlaku sejak | <versi rilis, mis. v2026.12.1> |

## 1. Masalah

Apa yang terjadi sekarang dan kenapa perlu diputuskan? (2–4 kalimat, sertakan contoh nyata bila ada.)

## 2. Pilihan

| Pilihan | Untungnya | Ruginya |
|---|---|---|
| A. … | … | … |
| B. … | … | … |

## 3. Keputusan

Pilihan yang diambil, ditulis sebagai aturan:

> **<Siapa>** boleh / tidak boleh **<melihat / mengubah>** **<data apa>**, **<batasnya>**.

Contoh: *"BA PDC boleh melihat Data Customer (semua customer, retail & PDC), tetapi tidak boleh mengubahnya."*

## 4. Contoh pemeriksaan

Cara orang awam memastikan aturan ini berjalan setelah rilis:

1. Masuk sebagai <peran> → buka <menu> → seharusnya <terlihat / tidak terlihat> …
2. …

## 5. Dampak

- Halaman/menu yang berubah:
- Data lama yang perlu disesuaikan (migrasi)? Ya / Tidak — jelaskan:
- Perlu diumumkan ke: BA · TL · MR · Tim PDC · Admin
- Baris di [ATURAN-AKSES.md](../ATURAN-AKSES.md) yang diubah:
