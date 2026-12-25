# Lembar keputusan — Revisi UI Laporan Penjualan (Retail)

| | |
|---|---|
| Tanggal | 25 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi |
| Status | Disetujui (dari 6 gambar contoh: desktop Harian, Per produk, Transaksi; HP Harian, Per produk, Transaksi) |
| Berlaku sejak | rilis berikutnya (tanpa migrasi) |
| Mengubah | tampilan `/laporan/penjualan`, isi `/laporan/export` (ikut tab); izin `laporan.penjualan` & `laporan.export` tetap |

## 1. Masalah

Laporan Penjualan berisi enam ubin angka, grafik unit per hari, tabel per BA, Produk Terlaris, dan Sample Terpakai dalam satu
halaman. Omzet per hari hanya terbaca lewat tooltip grafik, transaksi satu per satu tidak bisa dilihat, dan ekspor Excel mencampur
produk, sample, dan per BA dalam satu lembar. Per BA sudah ada di Performa BA, sample & tester di Analitik. Ini modul kelima seri
revisi UI bagian **Retail** (setelah Riwayat LogBook, Follow up WhatsApp, Stok Toko, dan Performa BA).

## 2. Pilihan

| Hal | Pilihan | Dipilih |
|---|---|---|
| Bagian lama (per BA, sample terpakai, grafik unit, ubin sample/tester/customer unik/konversi) | a. hapus, ikuti contoh · b. pertahankan di bawah tab | **a** |
| Ekspor Excel | a. ikut tab aktif · b. tetap satu lembar campuran | **a** |

## 3. Keputusan

> **Laporan Penjualan** menampilkan saringan Periode · Kota · Toko · BA, **ringkasan 4 angka** dengan angka periode sebelumnya,
> lalu tab **Harian · Per produk · Transaksi**. Ekspor Excel berisi lembar yang sedang dibuka.

Rincian:
- **Saringan** (form GET, berubah langsung): Periode (7 · 14 · 30 · 90 hari terakhir + rentang tanggal), Kota (disembunyikan bila
  wilayah satu kota), Toko (ikut kota terpilih), **BA** (baru; daftar ikut kota & wilayah, BA nonaktif tetap bisa dipilih untuk
  data lama). HP: Periode + tombol **Toko & BA** yang membuka saringan lain. Tab ikut terbawa saat saringan berubah.
- **Ringkasan**: Omzet (`SUM(nilai)`), Transaksi (`SUM(membeli)`), Unit terjual (`SUM(terjual)`), Rata-rata per transaksi; di
  bawahnya angka rentang sebelumnya yang sama panjang, tepat sebelum periode (`Sales_presenter::previous`). HP 2 × 2.
- **Harian**: tanggal lama → baru; kolom Transaksi, Unit, Omzet, batang *Omzet per hari* (terhadap hari tertinggi), Kumulatif.
  Hari tanpa penjualan diredupkan, hari dengan penjualan tebal, hari ini berlatar krem "hari ini, berjalan". Kaki: *Total n hari*
  + *x dari n hari ada penjualan*.
- **Per produk**: urut omzet; No., Produk (+ kode), Unit, Transaksi (LogBook yang membeli produk itu), Omzet ↓, Porsi omzet (batang
  + %). Baris krem *n dari m produk jual tidak terjual pada periode ini · Lihat daftar* (produk Jual aktif, daftar dibuka di
  tempat). Nama produk tetap menautkan ke Analitik produk (`data-sales-analytics`). Kaki: *Total n produk terjual … 100%*.
- **Transaksi**: LogBook yang membeli, terbaru dulu, maks. 200 (`Laporan::TRX_LIMIT`; catatan "Menampilkan 200 transaksi terbaru
  dari N" bila lebih). Kolom Tanggal (+ jam), Customer (+ jumlah produk), Toko, BA, LogBook **#id** (ke Riwayat LogBook dengan
  hari, toko & BA yang sama — detail tidak dibuka otomatis, sesuai keputusan Riwayat LogBook), Unit, Omzet. Klik baris / tombol
  panah membuka tabel produk (Produk, Unit, Subtotal). Kaki: *Total n transaksi · m customer*.
- **Ekspor Excel** (`/laporan/export?tab=…` + saringan, nama berkas `laporan_penjualan_<tab>_<dari>_<sampai>.xlsx`):
  Harian = tanggal, transaksi, unit, omzet, kumulatif + baris total; Per produk = no., kode barang, produk, unit, transaksi, omzet,
  porsi (%) + total; Transaksi = satu baris per produk per transaksi (tanggal, jam, LogBook, customer, toko, BA, kode, produk, unit,
  subtotal), **semua** transaksi periode itu.
- **Cetak**: `window.print()`; menu, topbar, remah, Kembali, saringan & tombol tidak tercetak, diganti satu baris keterangan
  saringan; tabel tercetak penuh (tanpa batas tinggi gulir). Tombol Cetak tidak tampil di HP.
- **HP**: tabel yang sama dengan kolom ringkas — Harian: Tanggal (batang di bawahnya), Trx, Unit, Omzet; Per produk: "1. nama"
  (batang + "31% omzet" di bawahnya), Unit, Omzet; Transaksi: customer + "23 Des, 11.48 · toko · BA", omzet + unit, panah; rincian
  memuat "1× nama" + subtotal dan **Buka LogBook #id**.
- Tetap: breadcrumbs & Kembali, warna Prima Field, izin, cakupan wilayah (`where_kota`), tautan ke Analitik produk.

## 4. Akibat

- Tanpa migrasi. Kode: `Laporan.php` (`_sales`, `_sheet`, saringan `ba` & `tab`), `Report_model::sales_summary / sales_daily /
  sales_products / unsold_products / sales_transactions / sales_lines` (metode lama `sales()` & turunannya dihapus — hanya dipakai
  halaman ini), `libraries/Sales_presenter.php`, view `laporan/penjualan.php` + `_penjualan_harian|produk|transaksi.php`,
  `assets/js/laporan-penjualan.js`, ikon `printer`, aturan `@media print` di `assets/src/app.css`.
- Ekspor lama (kategori Total / Produk terjual / Sample dibagikan / Per BA) tidak ada lagi; sample per produk tersedia di
  Analitik → Sample & tester, per BA di ekspor Performa BA.
- Uji: `tools/tests/e2e/laporan-penjualan.js` (baru); disesuaikan: `analitik-retail.js` (tautan di tab Per produk), `proporsi.js`,
  `tabel-responsif.js` (contoh tabel tanpa kolom aksi pindah ke Log Ekspor), `output-sanitization.js` (kolom *Omzet (Rp)*),
  `injection.js` (parameter `ba` & `tab`).
