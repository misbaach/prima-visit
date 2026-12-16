# Lembar keputusan — Gabung pelanggan ganda Primaderma Center

| | |
|---|---|
| Tanggal | 16 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi |
| Status | Disetujui |
| Berlaku sejak | rilis berikutnya (migrasi 079) |
| Lanjutan dari | [Lengkapi data & pembeli tanpa nomor](2026-12-16-lengkapi-data-pdc.md) · peta fitur PDC no. 4 |

## 1. Masalah

Satu orang bisa tercatat dua kali di buku customer: ganti nomor HP, kasir salah ketik nomor, atau pernah didaftarkan di toko
lapangan lalu belanja di Primaderma Center dengan nomor lain. Akibatnya riwayat belanja terbelah, segmen & pengingat follow up
salah, dan pelanggan bisa dihubungi dua kali. Data nyata saat ini memuat ±25 kelompok nama sama (±53 customer), semuanya pembeli
PDC.

## 2. Pilihan

| Hal | Pilihan | Dipilih |
|---|---|---|
| Siapa menggabungkan | a. Supervisor PDC, Admin PDC, Admin · b. Admin saja | **a** |
| Cara menemukan ganda | a. kandidat nama sama + cari manual dari profil · b. cari manual saja | **a** |
| Nomor customer yang digabungkan | a. menjadi *nomor lain* customer utama (tetap dikenali sinkron & pencarian) · b. dibuang | **a** |
| Customer dengan riwayat retail (LogBook / analisis kulit) | a. hanya Admin · b. semua yang berizin | **a** |
| Pembatalan | a. Admin & Admin PDC, selama belum ada belanja baru · b. tidak bisa dibatalkan | **a** |

## 3. Keputusan

> Halaman baru **Pelanggan ganda** (`/pdc/gabung`, menu Primaderma Center) untuk Supervisor PDC, Admin PDC, dan Admin (izin baru
> `pdc.merge`). Tab *Kandidat ganda* berisi kelompok customer bernama sama persis (minimal satu pembeli PDC); tombol *Gabungkan* di
> profil pelanggan membuka pencarian untuk kasus nama berbeda. Halaman *Bandingkan* menampilkan dua customer berdampingan, lalu
> pengguna memilih **data yang dipertahankan**.
>
> Semua milik customer yang digabungkan pindah ke customer utama: order & kontak Jubelio, LogBook, analisis kulit, catatan,
> follow up, isian data, ringkasan belanja per toko, dan persetujuan WhatsApp. Nomornya menjadi **nomor lain** customer utama.
> Customer yang digabungkan dihapus, dan jejak lengkapnya disimpan agar penggabungan bisa **dibatalkan** oleh Admin & Admin PDC.

Rincian aturan:
- **Kode customer utama tetap.** Gender, tanggal lahir, tipe/kebutuhan kulit, alamat, dan kota yang kosong di customer utama
  diisi dari yang digabungkan; yang sudah terisi tidak ditimpa. Tanggal bergabung memakai yang paling awal; kunjungan terakhir
  memakai yang paling baru; jumlah kunjungan & belanja dijumlahkan.
- **Persetujuan WhatsApp / jangan dihubungi:** bila customer utama belum punya catatan, catatan customer yang digabungkan dipakai.
- **Nomor lain** (`customer_phones`): sinkron Jubelio, pencarian Data Customer, LogBook, dan analisis kulit yang memakai nomor itu
  menemukan customer utama, sehingga tidak membuat customer baru. Nomor lain tidak bisa dipakai customer lain. Bila Admin
  menjadikannya nomor utama, catatan nomor lainnya dihapus.
- **Riwayat retail:** bila salah satu customer punya LogBook atau analisis kulit, hanya Admin yang bisa menggabungkan, karena
  datanya dipakai tim lapangan. Halaman Bandingkan menjelaskannya; tombol gabung tidak tampil bagi yang lain.
- **Bukan orang yang sama:** kelompok kandidat bisa disembunyikan. Kelompok itu muncul lagi bila anggotanya berubah, misalnya ada
  customer baru bernama sama.
- **Batal** (tab *Riwayat gabung*, Admin & Admin PDC): customer yang digabungkan kembali dengan id & kode yang sama beserta semua
  barisnya; ringkasan belanja & status kontak kedua customer kembali seperti sebelum digabung; isian data yang belum diubah sejak
  digabung dikembalikan. **Ditolak** bila sudah ada belanja atau kunjungan baru di customer utama setelah digabung, atau bila
  customer utamanya sudah digabung lagi (batalkan yang lebih baru dulu).
- Setiap penggabungan & pembatalan mencatat siapa & kapan.

## 4. Contoh pemeriksaan

1. Masuk sebagai Supervisor PDC → *Pelanggan ganda* → kelompok nama sama → *Bandingkan* → *Pertahankan* salah satu → profil
   customer utama menampilkan belanja gabungan dan **Nomor lain**.
2. Sinkron Jubelio membawa order baru dari nomor lama → order masuk ke customer utama, tidak membuat customer baru.
3. Masuk sebagai Admin PDC → tab *Riwayat gabung* → *Batalkan* → customer yang digabungkan kembali seperti semula. Bila sudah ada
   belanja baru, pembatalan ditolak dengan penjelasan.
4. Customer dengan LogBook: Supervisor PDC melihat pemberitahuan "hanya Admin" tanpa tombol gabung; Admin melihat tombolnya.
5. Masuk sebagai BA PDC → menu *Pelanggan ganda* tidak ada, alamat `/pdc/gabung` ditolak, tombol *Gabungkan* di profil tidak ada.

## 5. Dampak

- Halaman yang berubah: menu baru *Pelanggan ganda* (`/pdc/gabung`, `/pdc/gabung/banding/…`, `/pdc/gabung/cari/…`); profil
  pelanggan PDC (fakta *Nomor lain* & tombol *Gabungkan*); pencarian Data Customer (nomor lain ikut dicari).
- Data lama yang perlu disesuaikan (migrasi)? **Ya, kecil**: 079 menambah tabel `customer_merges`, `customer_phones`,
  `customer_merge_skips` dan izin `pdc.merge`. Data lama tidak diubah; penggabungan dilakukan pengguna satu per satu.
- Perlu diumumkan ke: Supervisor PDC · Admin PDC · Admin.
- Baris di [ATURAN-AKSES.md](../ATURAN-AKSES.md) yang diubah: §3 (Pelanggan ganda, Batalkan penggabungan).
