# Lembar keputusan — Tester Primaderma Center

| | |
|---|---|
| Tanggal | 16 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi |
| Status | Disetujui |
| Berlaku sejak | rilis berikutnya (migrasi 081) |
| Mengubah | [RANCANGAN-PDC.md](../RANCANGAN-PDC.md) K5: BA PDC kini memakai **tester** (versi PDC, terpisah dari tester toko lapangan) |

## 1. Masalah

Primaderma Center memajang tester untuk dicoba pelanggan, tetapi aplikasi belum mencatatnya. Tim tidak tahu tester mana yang
hampir kedaluwarsa, isinya hampir habis, wadahnya rusak, atau sudah lama tidak dicek. Tester toko lapangan memakai produk
master & stok toko; PDC menjual barang Jubelio dan tidak memakai stok toko lapangan, jadi butuh catatan sendiri.

## 2. Pilihan

| Hal | Pilihan | Dipilih |
|---|---|---|
| Yang dicatat | a. kondisi + exp + tugas pengingat · b. kondisi saja (seperti retail) · c. exp saja | **a** |
| Siapa | a. semua peran PDC (BA, Supervisor, Admin PDC) + Admin · b. Supervisor & Admin PDC saja | **a** |

## 3. Keputusan

> Menu baru **Tester** di Primaderma Center (`/pdc/tester`, izin baru `pdc.tester`: Admin & semua peran PDC). Tiap tester fisik
> dicatat per barang Jubelio dengan **exp**, **kondisi** (isi, wadah, kualitas — pilihan & bobot sama dengan tester toko
> lapangan), status **dipajang / ditarik**, dan **riwayat** siapa & kapan memajang, mengecek, menarik. Tester yang **perlu
> tindakan** ditandai di daftar, dihitung di lencana menu, dan tampil di **Tugas Hari Ini**.

Rincian aturan:
- **Pajang**: pilih barang dari daftar barang Jubelio, isi exp (hari ini atau nanti) dan kondisi (bawaan: masih banyak · baik
  · baik). Satu barang boleh punya beberapa tester (exp berbeda).
- **Cek**: kondisi & exp bisa diperbarui (exp dikoreksi bila tanggal di kemasan berbeda); setiap cek tercatat dengan catatan.
- **Tarik**: wajib menulis alasan; tester pindah ke tab *Ditarik* dan tidak bisa dicek lagi.
- **Perlu tindakan** (hanya tester dipajang): exp ≤ 30 hari lagi atau sudah lewat · kondisi bermasalah (isi hampir habis /
  habis, wadah tidak baik, kualitas tidak baik) · belum dicek 14 hari. Urutan daftar: perlu tindakan dulu, lalu exp terdekat.
- Tester PDC terpisah dari tester toko lapangan: tidak memengaruhi Stok Toko, LogBook, surat permohonan, atau laporan lapangan.

## 4. Contoh pemeriksaan

1. Masuk sebagai BA PDC → *Tester* → *Pajang tester* → pilih barang, exp 3 bulan lagi → *Pajang* → tester tampil tanpa tanda.
2. Supervisor PDC → *Cek* tester itu → isi *Hampir habis* + catatan → tanda "Isi hampir habis" muncul, lencana menu bertambah.
3. Tester dengan exp 10 hari lagi → tanda "Exp 10 hari lagi" dan tampil di *Tugas Hari Ini* → *Tester perlu tindakan*.
4. *Tarik* tanpa alasan → ditolak; dengan alasan → pindah ke tab *Ditarik* beserta siapa, kapan, dan alasannya.
5. BA toko lapangan → menu *Tester* PDC tidak ada, alamat `/pdc/tester` ditolak.

## 5. Dampak

- Halaman yang berubah: menu baru *Tester* (`/pdc/tester`, `/pdc/tester/lihat/<id>`); *Tugas Hari Ini* (bagian *Tester perlu
  tindakan*).
- Data lama yang perlu disesuaikan (migrasi)? **Ya, kecil**: 081 menambah tabel `pdc_testers`, `pdc_tester_logs`, dan izin
  `pdc.tester`. Tidak ada data lama yang diubah; tester yang sedang dipajang dicatat satu per satu oleh tim.
- Perlu diumumkan ke: seluruh tim PDC.
- Baris di [ATURAN-AKSES.md](../ATURAN-AKSES.md) yang diubah: §3 (Tester, Tugas Hari Ini, catatan fitur lapangan).
