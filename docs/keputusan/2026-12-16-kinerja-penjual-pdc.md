# Lembar keputusan — Kinerja per penjual Primaderma Center

| | |
|---|---|
| Tanggal | 16 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi |
| Status | Disetujui |
| Berlaku sejak | rilis berikutnya (migrasi 078) |
| Lanjutan dari | [Penjualan PDC](2026-12-14-penjualan-pdc.md) (kinerja per kasir ditunda, pilihan 3a) · [Follow up otomatis](2026-12-16-follow-up-otomatis-pdc.md) |

## 1. Masalah

Halaman Penjualan PDC hanya menampilkan angka toko. Supervisor dan Admin PDC tidak tahu siapa yang menjual berapa, dan rekap
follow up per pengirim terpisah dari penjualannya. Detail order Jubelio sebenarnya memuat penjual (`salesmen_id`,
`salesmen_name`), dan sinkron sudah membaca detail itu, tetapi penjualnya tidak disimpan. Sekitar 1.160 order yang sudah
tersimpan belum punya penjual.

## 2. Pilihan

| Hal | Pilihan | Dipilih |
|---|---|---|
| Tempat & siapa melihat | a. bagian di halaman Penjualan (Supervisor PDC, Admin PDC, Admin) · b. + kartu "penjualan saya" untuk BA PDC | **a** |
| Siapa menautkan penjual Jubelio ↔ akun | a. Admin & Admin PDC (`pdc.settings`) · b. Admin saja | **a** |
| Angka per penjual | a. penjualan + follow up akun yang ditautkan · b. penjualan saja | **a** |
| Penjual order lama | a. disusul bertahap oleh sinkron · b. hanya order baru | **a** |

## 3. Keputusan

> Halaman **Penjualan** PDC mendapat bagian **Kinerja per penjual**, mengikuti periode halaman dan dibanding periode sebelumnya:
> omzet (bagian dari omzet toko & perubahan), transaksi, rata-rata per transaksi, pelanggan unik & pelanggan baru, serta follow
> up terkirim & membeli. Yang melihat: Supervisor PDC, Admin PDC, Admin (izin `pdc.sales` yang sudah ada); BA PDC tidak.
>
> Penjual diambil dari pilihan kasir di Jubelio. Admin & Admin PDC menautkan penjual Jubelio ke akun Prima Field peran PDC di
> halaman baru **Penjual Jubelio** (tombol *Atur penjual*). Penjual yang belum ditautkan tetap tampil dengan nama Jubelio-nya.
> Penjual order lama disusul sinkron Jubelio sedikit demi sedikit.

Rincian aturan:
- Penjual yang ditautkan ke akun yang sama digabung jadi satu baris (satu orang bisa punya beberapa penjual di Jubelio).
- **Pelanggan baru** = pelanggan yang belanja PDC pertamanya terjadi di periode ini dan dilayani penjual itu.
- **Follow up** = follow up yang ditandai terkirim oleh akun itu di periode ini; *membeli* = statusnya kini membeli (atribusi
  14 hari yang sudah ada). Akun yang mengirim follow up tetapi belum punya penjual Jubelio tetap tampil (tanpa penjualan).
- Transaksi tanpa penjual (kasir tidak memilih, atau order lama yang belum disusul) masuk baris **Tanpa penjual** di bawah.
- Hanya akun **aktif** peran BA PDC / Supervisor PDC / Admin PDC yang bisa dipilih. Setiap tautan mencatat siapa & kapan.
- Susulan: tiap sinkron membaca ulang detail **≤ 100** order lama yang penjualnya belum dibaca, terbaru dulu. Order yang sudah
  tidak ada di Jubelio (HTTP 404) ditandai tanpa penjual. Galat lain hanya menghentikan susulan; sinkron tetap tercatat berhasil
  dan susulan dicoba lagi pada sinkron berikutnya.

## 4. Contoh pemeriksaan

1. Masuk sebagai Supervisor PDC → *Penjualan* → bagian *Kinerja per penjual* berisi nama kasir Jubelio, omzet & transaksinya;
   tidak ada tombol *Atur penjual*.
2. Masuk sebagai Admin PDC → *Penjualan* → *Atur penjual* → pilih akun BA PDC untuk seorang penjual → *Simpan* → di Kinerja,
   barisnya memakai nama akun, menyebut nama Jubelio-nya, dan kolom Follow up terisi.
3. Ringkasan sinkron Jubelio menyebut "Penjual order lama disusul N, sisa M" sampai sisa 0.
4. Masuk sebagai BA PDC → alamat `/pdc/penjual` ditolak.

## 5. Dampak

- Halaman yang berubah: *Penjualan* PDC (bagian baru *Kinerja per penjual*); halaman baru *Penjual Jubelio* (`/pdc/penjual`,
  dibuka dari tombol *Atur penjual*, tanpa menu sendiri).
- Data lama yang perlu disesuaikan (migrasi)? **Ya, kecil**: 078 menambah tabel `jubelio_salesmen` serta kolom `salesmen_id` &
  `penjual_dibaca` di `jubelio_orders`. Data lama tidak diubah; penjualnya disusul sinkron (±12 sinkron untuk ±1.160 order).
- Pemanggilan API Jubelio bertambah ≤ 100 detail order per sinkron sampai susulan selesai (hanya-baca).
- Perlu diumumkan ke: Supervisor PDC · Admin PDC.
- Baris di [ATURAN-AKSES.md](../ATURAN-AKSES.md) yang diubah: §3 (Penjualan, Penjual Jubelio).
