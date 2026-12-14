# Lembar keputusan — Halaman Penjualan Primaderma Center

| | |
|---|---|
| Tanggal | 14 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi |
| Status | Disetujui |
| Berlaku sejak | rilis berikutnya (migrasi 073) |

## 1. Masalah

Transaksi kasir Primaderma Center sudah masuk otomatis dari Jubelio (sejak Agu 2025: ±1.160 transaksi, ±Rp171 juta, 439
customer), tetapi belum ada halaman untuk melihat omzetnya. Supervisor & Admin PDC harus membuka Jubelio atau menghitung
sendiri untuk tahu penjualan bulan ini naik atau turun.

## 2. Pilihan

| Hal | Pilihan | Dipilih |
|---|---|---|
| Siapa yang melihat | a. Admin, Admin PDC, Supervisor PDC · b. semua akun PDC termasuk BA PDC | **a** |
| Kinerja per kasir / BA PDC | a. PR berikutnya (perlu ubah sinkron & tarik ulang riwayat) · b. sekarang | **a** |
| Ekspor Excel | a. sekarang, Admin & Admin PDC, tercatat di Log Ekspor · b. nanti | **a** |
| Pembanding ▲/▼ | a. periode sebelumnya yang sama panjang · b. tanpa pembanding | **a** |

## 3. Keputusan

> Unit **Primaderma Center** mendapat menu **Penjualan**: omzet, jumlah transaksi, rata-rata per transaksi, customer (baru &
> pembeli umum), grafik omzet, barang terlaris, customer belanja terbesar, dan daftar transaksi lengkap dengan barangnya, untuk
> *Bulan ini*, *Bulan lalu*, *3 bulan*, *12 bulan* atau tanggal pilihan sendiri. Setiap angka dibanding periode sebelumnya yang
> sama panjang (bulan ini 1–14 ↔ bulan lalu 1–14). Dilihat **Admin, Admin PDC & Supervisor PDC**; ekspor Excel hanya **Admin &
> Admin PDC**. Kinerja per kasir menyusul.

## 4. Contoh pemeriksaan

1. Masuk sebagai Supervisor PDC → menu *Penjualan* ada; angka bulan ini tampil dengan ▲/▼ dibanding bulan lalu; tidak ada
   tombol *Ekspor Excel*.
2. Tekan *Bulan lalu* → angka sebulan penuh, dibanding bulan sebelumnya.
3. Tekan *Pilih tanggal* → isi rentang → angka & grafik mengikuti rentang itu.
4. Ketuk nama customer di *Customer belanja terbesar* → profil customer terbuka.
5. Masuk sebagai Admin PDC → *Ekspor Excel* mengunduh berkas; unduhan tercatat di *Log Ekspor*.
6. Masuk sebagai BA PDC atau TL → tidak ada menu *Penjualan* PDC; membuka alamatnya ditolak.

## 5. Dampak

- Halaman/menu baru: *Primaderma Center → Penjualan* (`/pdc/penjualan`).
- Data lama yang perlu disesuaikan (migrasi)? **Tidak** — 073 hanya menambah izin `pdc.sales` & `pdc.export`.
- Perlu diumumkan ke: Supervisor PDC · Admin PDC.
- Baris di [ATURAN-AKSES.md](../ATURAN-AKSES.md) yang diubah: §3 (Penjualan, Ekspor Excel penjualan PDC).
