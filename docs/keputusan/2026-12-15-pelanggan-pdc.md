# Lembar keputusan — Pelanggan Primaderma Center

| | |
|---|---|
| Tanggal | 15 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi |
| Status | Disetujui |
| Berlaku sejak | rilis berikutnya (migrasi 074) |
| Diubah oleh | [Satu Data Customer](2026-12-16-satu-data-customer.md) — menu & profil terpisah digabung ke Data Customer |

## 1. Masalah

BA PDC melayani pembeli kasir tanpa tahu riwayat belanjanya: siapa yang setia, siapa yang lama tidak datang, apa yang biasa
dibeli, dan apakah pelanggan boleh dihubungi lewat WhatsApp. Data Customer bersama hanya menampilkan angka, tanpa tempat untuk
catatan tim PDC. Data asli (439 pelanggan POS): 272 baru sekali belanja; dari yang kembali, 52% kembali dalam 30 hari dan 75%
dalam 60 hari.

## 2. Pilihan

| Hal | Pilihan | Dipilih |
|---|---|---|
| Letak halaman | a. menu baru *Pelanggan* di unit Primaderma Center · b. tab PDC di Data Customer | **a** |
| Ubah identitas (nama, HP, gender, tanggal lahir, alamat) | a. tetap Admin saja (migrasi 071) · b. peran PDC isi yang kosong · c. peran PDC ubah semua | **a** |
| Catatan | a. banyak catatan bertanggal (penulis & waktu) · b. satu kolom catatan | **a** |
| Segmen | a. ambang dari data asli (60 / 120 / 240 hari) · b. ambang Prima 360 · c. tanpa segmen dulu | **a** |

## 3. Keputusan

> Unit **Primaderma Center** mendapat menu **Pelanggan** untuk **Admin, BA PDC, Supervisor PDC & Admin PDC** (izin `pdc.serve`):
> daftar pembeli kasir per **segmen** — *Setia* (≥ 3 hari belanja), *Potensial* (2 hari), *Baru* (sekali), ketiganya belanja
> terakhir ≤ 60 hari; *Perlu perhatian* 61–120 hari; *Hampir hilang* 121–240 hari; *Tidak aktif* > 240 hari — dan **profil 3 tab**
> (Ringkasan, Riwayat belanja, Analisis Kulit). Di profil tim PDC menulis **catatan bertanggal** dan mencatat **persetujuan
> WhatsApp** serta tanda **jangan dihubungi** (waktu & nama akun tersimpan). Catatan & status kontak tidak terlihat oleh tim
> retail. Identitas pelanggan tetap hanya diubah **Admin** di Data Customer.

Rincian aturan:
- *Hari belanja* = tanggal berbeda; beberapa transaksi di hari yang sama dihitung satu hari belanja.
- Catatan dihapus oleh penulisnya, atau oleh Admin / Admin PDC. Maks. 500 karakter.
- *Jangan dihubungi* didahulukan dari persetujuan WhatsApp (persetujuannya tetap tersimpan).

## 4. Contoh pemeriksaan

1. Masuk sebagai BA PDC → menu *Pelanggan* ada; tab segmen menunjukkan jumlah per segmen; cari nama/HP/kode berfungsi.
2. Buka profil pelanggan yang belanja 3 hari dalam 2 bulan terakhir → label *Setia*; tab *Riwayat belanja* memuat transaksinya.
3. Tulis catatan → tampil dengan nama Anda & waktunya; BA PDC lain melihatnya tetapi tidak bisa menghapusnya.
4. *Catat persetujuan* WhatsApp → daftar menampilkan *Setuju WA*; *Tandai* jangan dihubungi → daftar menampilkan *Jangan dihubungi*.
5. Masuk sebagai BA atau TL retail → tidak ada menu *Pelanggan* PDC; membuka alamatnya ditolak.

## 5. Dampak

- Halaman/menu baru: *Primaderma Center → Pelanggan* (`/pdc/pelanggan`, profil `/pdc/pelanggan/lihat/<id>`); tombol *Profil PDC*
  di Data Customer untuk pemegang `pdc.serve`.
- Data lama yang perlu disesuaikan (migrasi)? **Tidak** — 074 menambah izin `pdc.serve` dan dua tabel kosong
  (`pdc_customer_notes`, `pdc_customer_contact`); angka dihitung dari transaksi Jubelio yang sudah ada.
- Perlu diumumkan ke: BA PDC · Supervisor PDC · Admin PDC.
- Baris di [ATURAN-AKSES.md](../ATURAN-AKSES.md) yang diubah: §3 (Pelanggan, catatan, status kontak).
