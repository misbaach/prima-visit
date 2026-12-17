# Lembar keputusan — Perbaikan tampilan Data Customer

| | |
|---|---|
| Tanggal | 17 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi (hasil audit manual halaman gabungan) |
| Status | Disetujui |
| Berlaku sejak | rilis berikutnya (migrasi 083) |
| Mengubah | [Satu Data Customer](2026-12-16-satu-data-customer.md) (isi profil); [Pelanggan PDC](2026-12-15-pelanggan-pdc.md) (status kontak) |

## 1. Masalah

Setelah halaman Pelanggan PDC digabung ke Data Customer, profil customer masih memecah angka per unit (belanja retail vs PDC,
produk sering dibeli retail vs PDC, kunjungan retail terpisah dari daftar toko), status kontak memakai dua baris dengan tombol
teks, banyak teks penjelasan, dan tab Analisis Kulit hanya berisi tabel singkat.

## 2. Pilihan

| Hal | Pilihan | Dipilih |
|---|---|---|
| Total belanja retail + PDC | a. satu angka di profil **dan** daftar · b. satu angka di profil saja | **a** |
| Status kontak dua tombol | a. Setuju = boleh di-WA, Tidak = jangan dihubungi · b. Tidak = hanya belum setuju | **a** |
| Menyatukan produk retail & PDC | a. otomatis menurut nama · b. **Admin menautkan** barang Jubelio ke Master Produk | **b** |
| "Toko yang pernah didatangi → 1" | a. satu kartu toko + kunjungan (dibuka per toko) · b. hanya 1 toko | **a** |

## 3. Keputusan

> Profil Data Customer menampilkan **satu** angka dan **satu** daftar untuk retail & Primaderma Center. Status kontak = dua
> tombol **Setuju | Tidak**. Barang Jubelio dihitung bersama produk retail setelah Admin menautkannya ke Master Produk.

Rincian aturan:
- **Kepala profil**: lencana status bertumpuk (status customer di atas, segmen PDC di bawah).
- **Total Belanja** (semua peran): belanja LogBook + kasir PDC, transaksi, rata-rata per transaksi, pertama & terakhir datang.
  Daftar Data Customer juga satu angka di kolom *Kunjungan* & *Total belanja*. Ekspor Excel tetap merinci per unit.
- **Status kontak** (pdc.serve): *Setuju* mencatat persetujuan WA dan menghapus tanda jangan dihubungi; *Tidak* = jangan
  dihubungi (follow up & tugas diblokir, seperti sebelumnya) dan menghapus persetujuan. Waktu & akun tetap dicatat (satu baris kecil).
- **Teks dihapus**: keterangan segmen di kartu belanja, keterangan "jangan dihubungi didahulukan", pengingat persetujuan WA di
  kartu Profil, dan "Data salah? Tulis di catatan…".
- **Produk yang sering dibeli** (semua peran): satu kartu, maks. 5, paling sering dulu. Barang Jubelio yang sudah ditautkan
  dihitung bersama produk Master-nya; yang belum tetap baris sendiri dengan nama Jubelio.
- **Tautan produk** (migrasi 083, `pdc_item_durations.produk_id`): Admin & Admin PDC (izin `pdc.settings`) di halaman
  *Barang Jubelio* (`/pdc/template/lama-pakai`, dulu *Lama pakai barang*) — modal *Atur* berisi lama pakai **dan** pilihan
  produk Master (terisi saran bila nama sama setelah dirapikan); filter *Belum ditautkan ke produk*.
- **Toko & kunjungan**: satu kartu; toko teratas terbuka, toko lain diketuk untuk melihat kunjungan terakhirnya (LogBook / kasir
  PDC, dari 10 terbaru masing-masing). Kartu "Kunjungan terakhir di toko retail" & "Belanja terakhir di PDC" tidak ada lagi.
- **Analisis Kulit** (Admin & pdc.linevu): rekap skin check (usia kulit + usia saat cek, tipe, kelembapan T/U, metrik berstatus
  Buruk), *Usia kulit & kelembapan* (angka terakhir + grafik bernilai di tiap titik), *Per metrik vs kelompok usia* (pilih
  metrik; garis putus = rata-rata semua hasil customer seusia, kelompok 10 tahun, tampil bila ≥ 3 hasil), *Pembanding dua
  tanggal* (pilih sebelum/sesudah/metrik: foto, rata-rata, kondisi Baik/Normal/Buruk dari LineVu, membaik/memburuk). Grafik SVG
  dibuat server (tanpa pustaka JS).
- **Riwayat belanja**: tiap transaksi ringkas (tanggal, jumlah barang, total); ketuk untuk jam, nomor order & barangnya.

## 4. Contoh pemeriksaan

1. Profil customer yang belanja di toko retail & PDC → satu angka Total Belanja; daftar Data Customer satu angka per kolom.
2. BA PDC → Status kontak → *Setuju* → tombol Setuju terpilih; *Tidak* → kepala profil berlabel *Jangan dihubungi*.
3. Admin → Template WA → *Barang Jubelio* → *Atur* sebuah barang → pilih produk Master → di profil customer pembelinya, barang
   itu tergabung dengan produk retail yang sama.
4. Kartu *Toko & kunjungan* → ketuk toko kedua → kunjungan terakhirnya terbuka.
5. Tab Analisis Kulit → ganti metrik → grafik kelompok usia & pembanding foto ikut berganti.
6. Tab Riwayat belanja → ketuk satu transaksi → barangnya tampil.

## 5. Dampak

- Halaman yang berubah: Data Customer (daftar & profil semua tab), Template WA → *Barang Jubelio*.
- Data lama yang perlu disesuaikan (migrasi)? **083** menambah kolom `produk_id` (kosong = belum ditautkan). Tautan diisi
  Admin / Admin PDC setelah rilis. Status kontak lama yang memuat persetujuan **dan** tanda jangan dihubungi dibaca sebagai *Tidak*.
- Perlu diumumkan ke: tim PDC (status kontak) dan Admin PDC (isi tautan produk).
- Baris di [ATURAN-AKSES.md](../ATURAN-AKSES.md) yang diubah: §3 (status kontak, barang Jubelio).
