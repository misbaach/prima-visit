# Lembar keputusan — Pengingat "hampir habis" per barang Primaderma Center

| | |
|---|---|
| Tanggal | 16 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi |
| Status | Disetujui — tugas Hampir habis menjadi follow up otomatis sejak 21 Des 2026: [follow up dari penjualan](2026-12-21-follow-up-dari-penjualan.md) |
| Berlaku sejak | rilis berikutnya (migrasi 080) |
| Lanjutan dari | [Follow up otomatis](2026-12-16-follow-up-otomatis-pdc.md) · [Gabung pelanggan ganda](2026-12-16-gabung-pelanggan-pdc.md) · peta fitur PDC no. 5 |

## 1. Masalah

Aturan "N hari setelah belanja" mengingatkan per pelanggan, tanpa melihat barang yang dibeli. Padahal tiap barang habis dalam
waktu berbeda: serum 30 ml bisa habis sebulan, sabun wajah dua bulan. Pelanggan yang barangnya hampir habis adalah saat terbaik
untuk ditawari beli lagi. Data nyata menunjukkan 103 kode barang dan ±315 pasangan pelanggan–barang yang pernah dibeli ulang,
dengan jarak rata-rata ±87 hari.

## 2. Pilihan

| Hal | Pilihan | Dipilih |
|---|---|---|
| Sumber lama pakai | a. diatur Admin & Admin PDC per barang + saran dari data beli ulang · b. dihitung otomatis saja · c. diatur tanpa saran | **a** |
| Barang tanpa lama pakai | a. tanpa pengingat · b. pakai angka bawaan | **a** |
| Kapan tugas muncul | a. 7 hari sebelum perkiraan habis, sampai barang itu dibeli lagi · b. hanya di hari perkiraan habis | **a** |

## 3. Keputusan

> Admin & Admin PDC mengatur **lama pakai** (hari) tiap barang Jubelio di halaman **Lama pakai barang**, dibuka dari kartu
> *Pengingat hampir habis* di halaman Template WA (izin `pdc.settings` yang sudah ada). Tiap barang menampilkan **saran dari
> data**. Tugas Hari Ini mendapat bagian **Hampir habis**: pelanggan & barang yang perkiraan habisnya 7 hari lagi atau sudah
> lewat, sampai pelanggan membeli barang itu lagi. Follow up dari tugas ini memakai template baru **Pengingat hampir habis**
> dengan `{produk}` = barang itu dan `{tanggal_belanja}` = tanggal beli barang itu.

Rincian aturan:
- **Perkiraan habis** = tanggal beli terakhir barang itu oleh pelanggan + lama pakai.
- **Saran** = median jarak antara dua pembelian barang yang sama oleh pelanggan yang sama. Jarak di bawah 7 hari diabaikan
  (stok sekaligus, bukan pemakaian). Saran baru tampil setelah ada 3 kali beli ulang. Saran hanya bantuan; yang dipakai tetap
  angka yang disimpan.
- Lama pakai **14–365 hari**. Mengosongkan lama pakai mematikan pengingat barang itu; catatannya tetap disimpan beserta siapa &
  kapan diubah.
- Satu tugas per **pelanggan & barang** (kunci = barang + tanggal beli). Follow up atau *Lewati* menutup tugas itu; tugas muncul
  lagi hanya setelah pelanggan membeli barang itu lagi dan waktunya hampir habis lagi.
- Aturan umum tugas tetap berlaku: tidak tampil untuk pelanggan *jangan dihubungi* atau yang masih punya follow up terbuka.
- Urutan: perkiraan habis yang paling dekat dengan hari ini dulu.

## 4. Contoh pemeriksaan

1. Masuk sebagai Admin PDC → *Template WA* → *Atur lama pakai* → barang dengan saran "30 hari dari 4 kali beli ulang" →
   *Atur* → kolom terisi 30 → ubah ke 45 → *Simpan* → tabel menampilkan 45 hari, nama pengubah & waktu.
2. Pelanggan yang membeli barang itu 40 hari lalu → *Tugas Hari Ini* → bagian *Hampir habis* menampilkan nama barang dan
   "perkiraan habis 5 hari lagi" → *Follow up* → template *Pengingat hampir habis* terpilih dan pesan menyebut nama barang.
3. Pelanggan membeli barang itu lagi → tugasnya hilang sampai perkiraan habis berikutnya.
4. Masuk sebagai BA PDC atau Supervisor PDC → alamat `/pdc/template/lama-pakai` ditolak.

## 5. Dampak

- Halaman yang berubah: *Template WA* (kartu *Pengingat hampir habis*), halaman baru *Lama pakai barang*
  (`/pdc/template/lama-pakai`, tanpa menu sendiri), *Tugas Hari Ini* (bagian *Hampir habis*).
- Data lama yang perlu disesuaikan (migrasi)? **Ya, kecil**: 080 menambah tabel `pdc_item_durations`, sumber/jenis `habis` di
  follow up, tugas yang dilewati & template, serta satu template awal. Kunci tugas diperlebar ke 32 karakter. Data lama tidak
  diubah. Pengingat baru bekerja setelah lama pakai barang diatur.
- Perlu diumumkan ke: Admin PDC (mengatur lama pakai) · seluruh tim PDC (bagian baru di Tugas Hari Ini).
- Baris di [ATURAN-AKSES.md](../ATURAN-AKSES.md) yang diubah: §3 (Template WA, Tugas Hari Ini).
