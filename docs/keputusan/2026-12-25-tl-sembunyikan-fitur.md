# Lembar keputusan — Sembunyikan lima fitur dari Team Leader

| | |
|---|---|
| Tanggal | 25 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi |
| Status | Disetujui |
| Berlaku sejak | rilis berikutnya (**migrasi 108**) |
| Mengubah | izin bawaan peran Team Leader ([ATURAN-AKSES §2](../ATURAN-AKSES.md), `config/access.php`) |

## 1. Masalah

Menu Team Leader berisi fitur yang menurut pemilik **belum diperlukan** TL saat ini: Analisis Kulit, Selisih Stok, Target & KPI,
Penugasan BA, dan Data Master Produk. Selisih Stok juga belum berguna karena stok opname dan perbaikan stok dikerjakan Admin sendiri.

## 2. Pilihan

| Hal | Pilihan | Dipilih |
|---|---|---|
| Cara menyembunyikan | a. hanya hapus dari menu · b. **cabut izin bawaan peran TL** (menu hilang, URL langsung ditolak 403) | **b**: konsisten dan bisa dibuka lagi per akun lewat Permission |
| Selisih stok di kota yang punya TL | a. Manager Retail semua kota · b. **Admin** | **b**, permintaan pemilik |
| Tab *Analisis kulit* di profil customer | a. **tetap ada** · b. ikut disembunyikan | **a**, hanya menu Analisis Kulit yang hilang |

## 3. Keputusan

> Peran **Team Leader** tidak lagi memegang izin `markvu.view`, `markvu.scan` (Analisis Kulit), `stok.verifikasi_selisih`
> (Selisih Stok & Rekap per bulan), `target.manage` (Target & KPI), `penugasan.ba` (Penugasan BA), dan `master.produk`
> (Data Master Produk). Menu hilang dan URL-nya ditolak. Izin per akun tidak disentuh: Admin bisa membuka lagi fitur tertentu
> untuk TL tertentu di **Permission**.

## 4. Akibat

- **Selisih stok opname** di kota yang punya TL kini hanya muncul di notifikasi & badge **Admin**. Manager Retail tetap
  menerima selisih dari kota tanpa TL, seperti sebelumnya.
- **Target & KPI** dan **Penugasan BA** tetap dikelola Manager Retail & Admin; **Produk** oleh Admin.
- **Analisis Kulit**: BA tetap memindai Mark-Vu; TL masih melihat hasil kulit seorang customer di tab *Analisis kulit* profil
  dan membuka halaman hasilnya dari sana.
- Tautan "Atur di Data Master Produk" (Analitik › Sample & tester) dan "Atur di Penugasan BA" (Analitik › Toko) tidak tampil
  bagi TL karena sudah mengikuti izin.
- Kode: migrasi `108_tl_sembunyikan_fitur.php` (`down` mengembalikan izinnya), `config/access.php` (bawaan instalasi baru).
- Uji: suite e2e yang memakai TL untuk fitur ini disesuaikan (pakai Admin/MR, atau beri izin per akun di uji).
