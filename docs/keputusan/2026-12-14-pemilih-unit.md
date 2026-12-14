# Lembar keputusan — Pemilih unit kerja (Retail | Primaderma Center)

| | |
|---|---|
| Tanggal | 14 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi |
| Status | Disetujui |
| Berlaku sejak | rilis berikutnya (migrasi 072) |

## 1. Masalah

Admin memegang dua unit kerja — toko lapangan (Retail) dan Primaderma Center — dalam satu menu. Fitur Primaderma Center
akan bertambah (Penjualan, Follow Up, Analisis Kulit); dalam satu menu nama-namanya bentrok dengan menu Retail
("Analisis Kulit", "Penjualan") dan Admin tidak tahu sedang melihat data unit mana.

## 2. Pilihan

| Pilihan | Untungnya | Ruginya |
|---|---|---|
| A. Satu menu, grup PDC makin panjang | Tanpa perubahan | Menu Admin > 25 item, nama bentrok, berantakan |
| B. Pemilih unit di header | Menu & beranda per unit, rapi; peran lain tidak berubah | Admin menekan satu tombol untuk pindah unit |
| C. Aplikasi terpisah untuk PDC | Benar-benar terpisah | Buku customer, login & izin terpecah — bertentangan dengan tujuan satu database customer |

## 3. Keputusan

Pilihan **B**:

> **Akun yang memegang dua unit** (Admin) memilih unit kerja **Retail** atau **Primaderma Center** di bagian atas layar;
> menu, beranda & menu bawah HP mengikuti unit itu. **Data Customer, Pengguna & Role, Permission, Log Ekspor & Pengaturan**
> tampil di kedua unit. Setelah login, Admin masuk ke **unit terakhir** yang dibuka. Peran satu unit (BA, TL, MR, tim PDC)
> tidak melihat pemilih. Hak akses & batas wilayah tidak berubah.

## 4. Contoh pemeriksaan

1. Masuk sebagai Admin → di atas ada pilihan *Retail | Primaderma Center*, menu berisi Stok, Permohonan, Data Master, dst.
2. Tekan *Primaderma Center* → menu hanya Beranda PDC + Data Customer + Akun & Akses; tidak ada Stok / Data Master.
3. Keluar, masuk lagi → langsung di beranda Primaderma Center.
4. Buka notifikasi "Sinkron Jubelio …" dari unit Retail → pindah otomatis ke Primaderma Center.
5. Masuk sebagai BA atau BA PDC → tidak ada pilihan unit; BA PDC langsung di beranda Primaderma Center.

## 5. Dampak

- Halaman/menu yang berubah: header (pemilih unit), sidebar & menu bawah, beranda Primaderma Center (`/pdc`) kini juga
  beranda akun PDC (sebelumnya Dashboard), Data Customer pindah ke grup *Data Bersama*.
- Data lama yang perlu disesuaikan (migrasi)? **Ya** — 072 menambah kolom `users.unit_terakhir` (kosong = Retail).
- Perlu diumumkan ke: Admin · Tim PDC (beranda tetap sama isinya).
- Baris di [ATURAN-AKSES.md](../ATURAN-AKSES.md) yang diubah: §1 (prinsip unit kerja), §3 (beranda PDC).
