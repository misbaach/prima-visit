# Lembar keputusan — Sembunyikan lima fitur dari Manager Retail

| | |
|---|---|
| Tanggal | 26 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi |
| Status | Disetujui |
| Berlaku sejak | rilis berikutnya (**migrasi 111**) |
| Mengubah | izin bawaan peran Manager Retail ([ATURAN-AKSES §2](../ATURAN-AKSES.md), `config/access.php`) |

## 1. Masalah

Menu Manager Retail berisi fitur yang menurut pemilik belum diperlukan MR: **Analisis Kulit**, **Selisih Stok**, Data Master
**Kota**, **Retailer**, **Toko**, dan **Penugasan BA**. Pola sama dengan TL ([keputusan 25 Des 2026](2026-12-25-tl-sembunyikan-fitur.md)).

## 2. Pilihan

| Hal | Pilihan | Dipilih |
|---|---|---|
| Cara menyembunyikan | a. hanya hapus dari menu · b. **cabut izin bawaan peran MR** (menu hilang, URL langsung ditolak 403) | **b**, sama dengan TL (migrasi 108); bisa dibuka lagi per akun lewat Permission |
| Selisih stok kota tanpa TL (selama ini dicek MR) | a. **Admin** · b. tidak ada yang mengecek | **a** — Admin memang sudah melihat & menerima notifikasi semua kota |
| Kota & Retailer | satu izin (`master.kota`) mengatur keduanya | dicabut bersama |
| Tab *Analisis kulit* di profil customer | a. **tetap ada** · b. ikut disembunyikan | **a**, seperti TL |

## 3. Keputusan

> Peran **Manager Retail** tidak lagi memegang izin `markvu.view` (Analisis Kulit), `stok.verifikasi_selisih` (Selisih Stok &
> Rekap per bulan), `master.kota` (Data Master Kota & Retailer), `master.toko` (Data Master Toko), dan `penugasan.ba`
> (Penugasan BA). Menu hilang dan URL-nya ditolak. Izin per akun tidak disentuh: Admin bisa membuka lagi fitur tertentu untuk MR
> tertentu di **Permission**.

## 4. Akibat

- **Selisih stok opname** semua kota kini dicek **Admin** (notifikasi & badge Admin sudah mencakup semua kota).
- **Kota, Retailer, Toko, Penugasan BA**: hanya Admin. Bagian *Data Master* di sidebar MR hilang karena tak ada item yang boleh dibuka.
- **Analisis Kulit**: BA tetap memindai; MR masih melihat hasil kulit seorang customer di tab *Analisis kulit* profil.
- Tetap untuk MR: validasi surat permohonan tahap MR, Kunjungan TL, LogBook/Performa/Target & KPI/Follow up nasional, Analitik,
  Data Customer, Jadwal & Kehadiran, Laporan Kiriman.
- Deskripsi peran di `config/access.php` (instalasi baru) tidak lagi menyebut "mengelola kota, retailer, toko"; deskripsi di
  database terpasang tidak diubah.
- Kode: migrasi `111_mr_sembunyikan_fitur.php` (`down` mengembalikan izinnya), `config/access.php` (bawaan instalasi baru).
- Uji: suite e2e yang memakai MR untuk fitur ini disesuaikan (pakai Admin, atau beri izin per akun dengan `env.grant`).
