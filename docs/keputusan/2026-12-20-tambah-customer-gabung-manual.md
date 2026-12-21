# Lembar keputusan — Tambah customer & Pelanggan ganda manual

| | |
|---|---|
| Tanggal | 20 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi |
| Status | Disetujui |
| Berlaku sejak | rilis berikutnya (migrasi 087) |
| Mengubah | [Satu Data Customer](2026-12-16-satu-data-customer.md) (hanya Admin mengubah — tetap; kini ada **tambah**) · [Gabung pelanggan ganda](2026-12-16-gabung-pelanggan-pdc.md) (kandidat nama sama — kini juga nomor mirip & tambah pasangan) |

## 1. Masalah

1. **Orang yang cek kulit tanpa belanja tidak tercatat.** Customer hanya tercipta lewat LogBook (retail), transaksi kasir
   Jubelio, atau impor laporan LineVu. Di Primaderma Center ada orang yang datang, diperiksa kulitnya, lalu tidak membeli — datanya
   hilang, padahal ia calon pembeli yang perlu di-follow up.
2. **Pelanggan ganda yang namanya berbeda tidak terdeteksi.** Kandidat ganda hanya nama yang sama persis. Contoh: *Dini*
   (0812-3456-7890) dan *Dini Vera* (0812-3456-78900) orang yang sama, tetapi tidak muncul karena nama dan nomornya berbeda.
   Menggabungkannya hanya bisa dari profil salah satu customer, dan Admin tidak punya pintu masuk dari menu Pelanggan ganda.

## 2. Pilihan

| Pilihan | Untungnya | Ruginya |
|---|---|---|
| Tambah customer: semua peran | Paling bebas | Customer retail tercatat tanpa LogBook (tanpa toko & BA yang jelas) |
| **Tambah customer: Admin & peran PDC** | Sesuai kebutuhan meja PDC; retail tetap lewat LogBook | BA retail tidak bisa (memang tidak perlu) |
| Pelanggan ganda: hanya pencarian manual | Tanpa kandidat yang salah | Kasus salah ketik nomor harus dicari sendiri |
| **Pelanggan ganda: tambah pasangan + kandidat nomor mirip** | Salah ketik nomor langsung terlihat; kasus lain dipilih sendiri | Kandidat bisa bukan orang yang sama — tetap dicek orang (tombol *Bukan orang yang sama*) |

## 3. Keputusan

> **Admin, BA PDC, Supervisor PDC & Admin PDC** boleh **menambah customer baru** di Data Customer. **Nama, nomor HP & gender
> wajib**; tanggal lahir, tipe kulit & alamat boleh kosong. Customer baru bergabung di **Primaderma Center** hari itu (kode
> SDA-PDC-…, asal *Input manual*, BA = penambah). **Nomor yang sudah terdaftar ditolak** (nomor utama maupun nomor lain hasil
> gabung) dengan menyebut nama & kode pemiliknya. Mengubah customer lama tetap hanya Admin.

> **Pelanggan ganda**: kandidat kini juga **nomor HP yang hanya beda satu digit** (salah ketik, kurang atau lebih satu angka) walau
> namanya berbeda — minimal satu anggotanya orang Primaderma Center. Tombol **Tambah pasangan** (cari pelanggan pertama → cari
> pelanggan kedua → bandingkan → gabung) untuk orang sama yang tidak muncul sebagai kandidat. Siapa yang boleh menggabungkan
> **tidak berubah**: Admin, Supervisor PDC & Admin PDC; customer dengan riwayat retail hanya Admin.

## 4. Contoh pemeriksaan

1. Masuk sebagai BA PDC → Data Customer → **Tambah customer** → isi nama, nomor HP, gender → Simpan → profil customer terbuka,
   kode SDA-PDC-…, *Lewat: Input manual*. Customer ini ada di daftar **Semua customer** (masuk daftar Pembeli PDC setelah belanja).
2. Tambah lagi dengan nomor yang sama → ditolak: *"Nomor ini sudah terdaftar atas nama …"*.
3. Masuk sebagai BA retail → Data Customer → tombol Tambah customer **tidak ada**.
4. Tambah *Dini* 0812-3456-7890 dan *Dini Vera* 0812-3456-78900 → Pelanggan ganda → keduanya muncul satu kelompok
   *"Nomor mirip, beda 1 digit · Nama berbeda"*.
5. Pelanggan ganda → **Tambah pasangan** → cari *Dini Vera* → Pilih → cari *Dini* → Bandingkan → Gabungkan.

## 5. Dampak

- Halaman/menu yang berubah: Data Customer (tombol & halaman Tambah customer), Pelanggan ganda (tombol Tambah pasangan, kandidat
  nomor mirip).
- Data lama yang perlu disesuaikan (migrasi)? Migrasi 087 — izin `customer.create` & nilai asal bergabung *Input manual*; data
  lama tidak berubah.
- Perlu diumumkan ke: Tim PDC (cara menambah customer) · Admin.
- Baris di [ATURAN-AKSES.md](../ATURAN-AKSES.md) yang diubah: prinsip 2, §3 *Pelanggan ganda* & *Tambah customer*, §4 asal
  bergabung, §6.
