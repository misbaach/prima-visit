# Lembar keputusan — Revisi UI Riwayat LogBook (Retail)

| | |
|---|---|
| Tanggal | 25 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi |
| Status | Disetujui (dari 2 gambar contoh: HP & desktop) |
| Berlaku sejak | rilis berikutnya (tanpa migrasi) |
| Mengubah | tampilan `/logbook` dan laci detail LogBook; data, izin, filter & ekspor tetap |

## 1. Masalah

Riwayat LogBook berupa tabel 7 kolom dengan tombol *Detail* per baris. Di HP tabel menjadi kartu padat dengan "Info lainnya",
filter tanggal memakan dua isian, dan detail menutupi daftar sehingga membandingkan beberapa LogBook harus buka-tutup laci.
Ini modul pertama seri revisi UI bagian **Retail**.

## 2. Pilihan

| Hal | Pilihan | Dipilih |
|---|---|---|
| Nomor HP di daftar | a. utuh · b. disensor (0812-••••-5566) seperti contoh gambar | **a** (permintaan pemilik) |
| Detail di desktop | a. panel menempel di kanan (≥ 1280 px) · b. laci menutupi daftar | **a** |
| Filter tanggal | a. chip rentang + pilihan cepat + tanggal bebas · b. dua isian tanggal seperti sebelumnya | **a** |

## 3. Keputusan

> Daftar LogBook dikelompokkan **per hari kerja**; seluruh baris bisa diketuk untuk membuka detail. Di layar lebar detail
> **menempel di kanan** daftar, di HP/tablet tetap **laci**. Nomor HP tampil **utuh tanpa sensor**.

Rincian:
- Judul hari: "Rabu, 23 Des" (tahun hanya bila bukan tahun ini), diawali "Hari ini · " / "Kemarin · ", menempel saat digulir.
- Baris: inisial (lingkaran pink; satu kata = dua huruf "OL", keterangan dalam kurung diabaikan — helper `initials()`,
  ikut berlaku di avatar akun), nama customer + penanda kamera bila ada foto, No. HP (tablet & desktop; di HP cukup di
  detail), topik edukasi, *BA · toko* (BA melihat toko saja), pil *n beli* (mint) / *n tester* (abu) / *n sample* (krem), jam
  "11.48". Tablet lanskap & layar sangat lebar: kolom nama/HP | topik/BA · toko | pil | jam seperti contoh desktop.
- Detail: kepala *LogBook #id · tanggal, jam*, nama, *BA · toko*, tombol **Edit** (Admin) & ×; kartu peach *Follow up
  <tanggal>* + catatan (bila ada); **Customer** — No. HP, gender · umur, tipe kulit & skincare sebelumnya (bila diisi),
  kebutuhan kulit (chip), wilayah; **Topik edukasi**; **Produk dibeli · n**, **Sample · n**, **Tester dicobakan · n** (n = jumlah
  produk, kode barang di tooltip); foto; kaki *Dicatat <waktu> · Profil customer <kode>* dan *Diubah Admin* bila pernah diedit.
- ≥ 1280 px: awalnya **tanpa detail** — daftar selebar halaman (revisi 25 Des: tidak membuka LogBook pertama otomatis); klik
  baris → panel menempel di kanan & baris ditandai pink; halaman tetap bisa digulir; × / Esc menutup panel dan daftar
  melebar. Di bawah 1280 px: laci modal seperti sebelumnya.
- Filter: kotak cari (nama, no. HP, topik, BA, nomor LogBook — Enter), chip rentang ("11–24 Des") membuka pilihan cepat
  Hari ini / 7 hari / 14 hari (bawaan) / 30 hari / Bulan ini + tanggal bebas, Semua toko, Semua BA (TL/MR/Admin) — langsung
  diterapkan saat dipilih. HP: cari + tombol *Filter* (toko & BA, lencana jumlah filter aktif), baris kedua chip tanggal &
  jumlah catatan. *Reset* hanya tampil bila filter bukan bawaan. TL tanpa filter tetap langsung pada toko kunjungannya.
- Judul halaman tanpa subjudul; *Ekspor Excel* jadi ikon di HP; BA tetap punya tombol *Input LogBook*.
- Tetap: breadcrumbs (Beranda › Pelanggan › Riwayat LogBook), warna Prima Field, 15 LogBook per halaman, ekspor & izin.

## 4. Contoh pemeriksaan

1. Admin di laptop (1440 px) → *Riwayat LogBook* → daftar selebar halaman tanpa detail; klik baris → panel di kanan; klik
   baris lain → panel berganti, tanda pink pindah; × → daftar melebar lagi.
2. Nomor HP di daftar & detail sama persis dengan data customer (tanpa titik sensor).
3. HP → ketuk chip tanggal → *7 hari* → daftar 7 hari terakhir, tombol *7 hari* aktif, muncul *Reset*.
4. HP → ketuk baris → laci detail; LogBook dengan follow up menampilkan kartu peach, tanpa follow up tidak.
5. BA di HP → baris hanya menyebut toko; tombol *Input* di kepala halaman.

## 5. Dampak

- Tanpa migrasi & tanpa perubahan model/controller — `views/logbook/index.php`, `views/partials/logbook_drawer.php`,
  `assets/js/logbook-drawer.js` (laci hanya dipakai halaman ini), helper `initials()` di `helpers/ui_helper.php`.
- Uji baru `tools/tests/e2e/riwayat-logbook.js`; uji yang memakai tabel lama disesuaikan (`responsive-ui`, `tabel-responsif`
  memakai Data Customer sebagai contoh kartu, `ui-ux` memeriksa judul hari yang menempel).
