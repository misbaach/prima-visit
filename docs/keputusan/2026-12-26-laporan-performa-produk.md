# Lembar keputusan — Pilih tanggal di Laporan Penjualan, Performa BA tanpa inisial, urut Produk tanpa muat ulang

| | |
|---|---|
| Tanggal | 26 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi (permintaan), rincian teknis oleh pengembang |
| Status | Disetujui untuk dikerjakan |
| Berlaku sejak | rilis berikutnya (tanpa migrasi) |
| Mengubah | `/laporan/penjualan` (saringan Periode), `/performa` + rapor + `/performa/ba/<id>`, `/analitik` (tabel Semua produk) |

## 1. Permintaan

1. Laporan Penjualan: filter **pilih tanggal**.
2. Performa BA: hapus lingkaran **inisial nama** (mis. DL, EN).
3. Analitik → Produk → Semua produk: tab **Nilai | Unit** tanpa muat ulang.

## 2. Pilihan

| Hal | Pilihan | Dipilih |
|---|---|---|
| Bentuk Pilih tanggal | a. opsi "Pilih tanggal" di pilihan Periode + isian Dari–Sampai + Tampilkan · b. ganti pilihan Periode dengan kalender | **a** — 7 · 14 · 30 · 90 hari tetap satu ketukan |
| Rentang tidak wajar | a. dirapikan: urutan ditukar, sampai paling lambat hari ini, > 366 hari dipotong · b. ditolak, kembali ke 7 hari | **a** — tanggal tidak sah / setelah hari ini tetap kembali ke 7 hari |
| Batas rentang | a. 366 hari (tab Harian satu baris per hari) · b. ±3 tahun seperti Analitik | **a** |
| Pembanding | sama seperti pilihan cepat: jumlah hari yang sama tepat sebelumnya | — |
| Inisial dihapus di | a. podium, daftar peringkat, rapor & detail BA · b. hanya daftar | **a** — satu halaman Performa konsisten |
| Urut Produk | a. skrip bersama dengan tab Toko (`analitik-toko.js` → `analitik-urut.js`), rank dari server · b. skrip baru terpisah | **a** |

## 3. Keputusan

> Pilihan **Periode** Laporan Penjualan bertambah **Pilih tanggal**: isian Dari–Sampai muncul di bawah saringan (di HP tetap tampil
> walau Toko & BA terlipat). **Performa BA** tanpa lingkaran inisial. Tab **Nilai | Unit** di Semua produk mengurutkan ulang tanpa
> muat ulang.

Rincian:
- `Sales_presenter::period($kode, $dari, $sampai, $today)` → `periode` (jumlah hari), `custom`, `dari`, `sampai`;
  `period_query()` untuk tautan tab & Ekspor Excel. Konstanta `PERIODS` / `CUSTOM` / `MAX_DAYS` pindah dari `Laporan` ke
  `Sales_presenter`. Tanpa JavaScript: memilih "Pilih tanggal" memuat ulang dengan rentang yang sedang tampil (isian tersembunyi
  `dari` / `sampai`), lalu isian Dari–Sampai terbuka. Ganti Kota / Toko / BA tetap membawa tanggal pilihan.
- `Retail_product_analytics_model::ranked($rows, $sort, $sorts)` dipakai tabel produk & toko (`RANK_ID` k / id); baris membawa
  `data-rank-<kunci>`; kolom *vs periode lalu* produk dirender untuk kedua urutan (`[data-an-sort-only]`).
- Helper `avatar()` tetap dipakai di halaman lain (dashboard, Kunjungan TL, Data Customer, Login, Akun).

## 4. Akibat

- Tanpa migrasi, tanpa izin baru.
- Uji: unit `laporan_periode` (baru) & `analitik_retail` (`ranked` produk); e2e `laporan-penjualan` (Pilih tanggal, tab & ekspor
  membawa tanggal, saringan BA mempertahankan tanggal, tanggal terbalik, HP), `performa-ba` (tanpa inisial), `analitik-retail`
  (urut Unit tanpa muat ulang). Sekalian: jeda uji laci menu `responsive-ui` 300 → 450 ms (sama dengan durasi transisi sejak #183,
  sesekali gagal).
