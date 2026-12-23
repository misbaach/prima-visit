# Lembar keputusan — Satu Data Customer (Pelanggan PDC digabung)

| | |
|---|---|
| Tanggal | 16 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi |
| Status | Disetujui |
| Berlaku sejak | rilis berikutnya (tanpa migrasi) |
| Mengubah | [Pelanggan Primaderma Center](2026-12-15-pelanggan-pdc.md) (menu & profil terpisah); [ATURAN-AKSES.md](../ATURAN-AKSES.md) §3 |

## 1. Masalah

Seorang customer punya dua halaman: **Data Customer** (`/customer/lihat/<id>`, semua peran, identitas & riwayat retail) dan
**Pelanggan PDC** (`/pdc/pelanggan/lihat/<id>`, peran PDC, belanja kasir, catatan, status kontak, follow up). Akun PDC harus
pindah-pindah lewat tombol *Profil PDC*, dua menu terlihat mirip, dan perbaikan tampilan harus dikerjakan dua kali.

## 2. Pilihan

| Hal | Pilihan | Dipilih |
|---|---|---|
| Nama halaman gabungan | a. **Data Customer** · b. Pelanggan | **a** |
| Daftar awal bagi akun PDC | a. Pembeli Primaderma Center dulu (satu klik ke *Semua customer*) · b. langsung semua customer | **a** |
| Bagian PDC bagi tim lapangan (BA/TL/MR) | a. tetap tidak terlihat (catatan, status kontak, follow up, belanja kasir) · b. ikut terlihat | **a** |

## 3. Keputusan

> Hanya ada **satu** halaman customer: **Data Customer** (`/customer`, `/customer/lihat/<id>`). Menu *Pelanggan* di unit
> Primaderma Center dihapus; bagian PDC tampil di profil yang sama bagi pemegang `pdc.serve`. Izin tidak berubah.

Rincian aturan:
- **Daftar**: pemegang `pdc.serve` melihat pilihan **Pembeli Primaderma Center | Semua customer** (`?daftar=pdc|semua`). Daftar
  awal mengikuti unit aktif — unit Primaderma Center → *Pembeli Primaderma Center* (segmen RFM, filter *Data belum lengkap*,
  status kontak), unit Retail → *Semua customer*. Akun tanpa `pdc.serve` tidak melihat pilihan; `?daftar=pdc` diabaikan.
- **Profil**: satu kepala halaman (kode, status, segmen PDC, tombol *Follow up WA* / *Jangan dihubungi*, *Ubah data* bagi Admin,
  *Gabungkan* bagi pemegang `pdc.merge`). Tab *Ringkasan* · *Riwayat belanja* · *Follow up* · *Analisis Kulit*; tab Riwayat belanja
  & Follow up hanya untuk `pdc.serve`, tab Analisis Kulit hanya bila boleh melihat hasil analisis.
- **Ringkasan** akun PDC: belanja di Primaderma Center (atau keterangan *Belum pernah belanja di Primaderma Center*), status kontak,
  profil + lengkapi data, catatan, *Sering dibeli di Primaderma Center* — lalu bagian bersama (asal bergabung, aktivitas, toko,
  kunjungan retail, *Sering dibeli di toko retail*). Tim lapangan hanya melihat bagian bersama, sama seperti sebelumnya.
- **Alamat lama** `/pdc/pelanggan` dan `/pdc/pelanggan/lihat/<id>` dialihkan (filter & tab ikut) — tautan dari notifikasi atau
  yang tersimpan tetap jalan. Aksi catatan, status kontak & lengkapi data tetap di `pdc/pelanggan/*` (izin `pdc.serve`).
- Mengubah identitas tetap hanya Admin (`customer.edit`).

## 4. Contoh pemeriksaan

1. Masuk sebagai BA PDC → menu *Data Customer* (tidak ada menu *Pelanggan*) → daftar *Pembeli Primaderma Center* dengan segmen.
2. Klik *Semua customer* → daftar Data Customer biasa (semua customer retail & PDC).
3. Buka profil pembeli PDC → segmen, belanja kasir, status kontak, catatan, tab Riwayat belanja & Follow up dalam satu halaman.
4. Buka profil customer retail yang belum pernah ke PDC → keterangan *Belum pernah belanja di Primaderma Center*.
5. Buka alamat lama `/pdc/pelanggan?segmen=baru` → pindah ke `/customer?daftar=pdc&segmen=baru`.
6. Masuk sebagai TL lapangan → profil yang sama tanpa belanja kasir, catatan, status kontak & tab PDC; `/pdc/pelanggan` tetap 403.

## 5. Dampak

- Halaman yang berubah: Data Customer (daftar + profil); menu *Primaderma Center → Pelanggan* hilang; tautan dari Tugas Hari Ini,
  Follow up, Pembeli tanpa nomor & Pelanggan ganda kini ke `/customer/lihat/<id>`.
- Data lama yang perlu disesuaikan (migrasi)? **Tidak** — hanya tampilan & alamat; izin `pdc.serve` tetap.
- Perlu diumumkan ke: seluruh tim PDC (menu *Pelanggan* pindah ke *Data Customer*).
- Baris di [ATURAN-AKSES.md](../ATURAN-AKSES.md) yang diubah: §3 (Pelanggan → Data Customer, daftar Pembeli PDC).

## Revisi 23 Des 2026 — customer PDC yang belum belanja

Defect dari pemilik aplikasi: customer baru dari **Analisis Kulit PDC** tersimpan di `customers` tetapi tidak tampil di Data Customer,
karena akun PDC membuka *Pembeli Primaderma Center* yang hanya berisi pembeli kasir Jubelio. Keputusan: daftar itu juga memuat
customer yang pernah tercatat di toko PDC (`customer_toko` toko unit PDC — Analisis Kulit PDC, *Tambah customer*) walau belum
belanja, dengan segmen baru **Belum belanja** (tab sendiri, kolom *Datang <tanggal>*). Urutan memakai belanja terakhir, atau
tanggal datang bagi yang belum belanja, sehingga customer baru langsung di atas. Segmen RFM & Beranda PDC tidak berubah.
