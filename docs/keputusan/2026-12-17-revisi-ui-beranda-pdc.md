# Lembar keputusan — Revisi tampilan Beranda Primaderma Center

| | |
|---|---|
| Tanggal | 17 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi (contoh tampilan .png, modul pertama dari seri revisi UI) |
| Status | Disetujui — isi Beranda diganti ringkasan modul pada 22 Des 2026 ([lembar keputusan](2026-12-22-beranda-pdc.md)); kartu sinkron lengkap kini di Pengaturan → Sinkronisasi, toko & tim di Pengaturan → Toko & Tim |
| Berlaku sejak | rilis berikutnya (tanpa migrasi) |
| Mengubah | tampilan `/pdc` (Admin) dan Dashboard akun PDC — isi & izin tidak berubah |

## 1. Aturan tetap seri revisi UI

Setiap modul yang ditata ulang **tetap** memakai jejak navigasi (breadcrumbs), tombol **Kembali**, dan warna Prima Field
(aksen merah muda untuk aksi utama & tautan, mint untuk berhasil, peach untuk peringatan). Beranda unit (`/pdc`, `/dashboard`)
memang tanpa breadcrumbs & Kembali karena menjadi halaman awal — sama seperti sebelumnya.

## 2. Keputusan

> Beranda PDC dibuka dengan kartu **Penjualan POS dari Jubelio** (tombol utama **Sinkron sekarang**, bilah status sinkron
> terakhir dalam satu kalimat, 4 angka, penjelasan dilipat di **Cara kerja sinkronisasi**), lalu **Informasi toko** dan
> **Tim (N akun)** berdampingan.

- Bilah status: mint bila berhasil, merah bila gagal; kalimat dibuat dari ringkasan sinkron (`Jubelio_map::readable_summary`),
  mis. "1 order diperbarui, tidak ada order atau customer baru." Ringkasan lengkap tetap ada di Cara kerja sinkronisasi.
- Angka: Order POS tersimpan · Customer dari Jubelio · Transaksi terakhir · **Data tersedia sejak** (menggantikan "Riwayat lama";
  selama riwayat masih ditarik mundur tampil "sedang ditarik sampai …").
- Informasi toko: label **Selalu aktif**, fakta dua kolom; form toko (Admin) dilipat di **Ubah data toko** — terbuka otomatis
  bila toko belum dibuat.
- Tim: tautan **Kelola pengguna** (Admin) ke Pengguna & Role; catatan "Data PDC dan data toko lapangan tidak saling terlihat
  antarperan." tampil untuk semua peran.
