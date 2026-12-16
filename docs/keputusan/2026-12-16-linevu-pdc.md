# Lembar keputusan — Analisis Kulit (LineVu) Primaderma Center

| | |
|---|---|
| Tanggal | 16 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi |
| Status | Disetujui |
| Berlaku sejak | rilis berikutnya (migrasi 082) |
| Mengubah | [RANCANGAN-PDC.md](../RANCANGAN-PDC.md) Tahap 6; Analisis Kulit **lapangan tetap diarsipkan** (migrasi 052) |

## 1. Masalah

Primaderma Center punya mesin LineVu untuk cek kulit pelanggan, tetapi impor laporan di aplikasi diarsipkan sejak 18 Nov 2026
(alat lapangan belum siap). Tab *Analisis Kulit* di profil pelanggan PDC masih kosong ("menyusul Tahap 6"), sehingga hasil cek
kulit pelanggan PDC tidak tersimpan dan tidak bisa dibandingkan dari waktu ke waktu.

## 2. Pilihan

| Hal | Pilihan | Dipilih |
|---|---|---|
| Siapa boleh impor & hapus | a. sesuai rancangan: impor BA PDC, Supervisor PDC, Admin PDC (+ Admin); hapus Admin PDC (+ Admin) · b. impor tanpa BA PDC | **a** |
| Hasil yang terlihat akun PDC | a. semua hasil customer (data bersama; daftar menu hanya hasil PDC) · b. hanya hasil yang diimpor di PDC | **a** |
| "Produk yang dipakai" | a. otomatis dari riwayat belanja POS Jubelio · b. dihilangkan · c. tetap Master Produk retail | **a** |
| Customer lama (nomor HP sudah terdaftar) | a. nama, gender, tanggal lahir hanya diisi bila kosong · b. ditimpa isian form | **a** |

## 3. Keputusan

> Menu baru **Analisis Kulit** di Primaderma Center (`/pdc/analisis-kulit`, izin baru `pdc.linevu`: Admin & semua peran PDC).
> Memakai cara impor yang sama dengan Analisis Kulit lapangan: PDF LineVu dibaca di perangkat (tidak diunggah), angka ditinjau,
> 11 foto wajah disimpan, persetujuan customer wajib. Hasil **selalu dicatat untuk toko Primaderma Center**. Hapus hasil hanya
> Admin PDC & Admin (izin `pdc.linevu_delete`). Impor untuk toko lapangan **tetap diarsipkan**.

Rincian aturan:
- **Toko**: tidak dipilih — hasil tercatat di toko PDC; customer baru mendapat kode `SDA-PDC-…`. Bila toko PDC belum dibuat,
  halaman impor memberi peringatan dan simpan ditolak.
- **Produk**: tidak ada langkah isian produk. Halaman hasil menampilkan kartu *Dibeli di Primaderma Center* — barang yang paling
  sering dibeli customer **sampai hari cek** (transaksi kasir sesudah hari cek tidak ikut).
- **Customer lama**: nama, gender, dan tanggal lahir **tidak ditimpa**; hanya kolom yang masih kosong diisi dari form (nama
  sementara "PELANGGAN PDC" dari kasir dianggap kosong). Tipe kulit di profil tetap diperbarui dari hasil mesin. Perbaikan
  identitas tetap lewat Admin di Data Customer (keputusan 15 Des 2026).
- **Melihat**: akun PDC bisa membuka **semua** pemeriksaan seorang customer, termasuk arsip lapangan, dan membandingkannya.
  Daftar di menu *Analisis Kulit* PDC hanya berisi pelanggan yang pernah dicek di PDC.
- **Profil pelanggan** tab *Analisis Kulit*: tombol *Impor LineVu* (nomor HP ikut terisi) dan tiap hasil bertautan ke halaman
  hasilnya. Tautan "lihat perkembangan" di Data Customer membuka halaman PDC bagi akun PDC.
- Analisis Kulit tidak menambah angka kunjungan/belanja retail customer (sama seperti sebelumnya).

## 4. Contoh pemeriksaan

1. Masuk sebagai BA PDC → *Analisis Kulit* → *Impor laporan LineVu* → halaman menyebut toko Primaderma Center, tanpa langkah produk.
2. Pilih PDF, isi nomor HP customer baru, centang persetujuan, *Simpan* → halaman hasil terbuka; customer baru berkode `SDA-PDC-…`.
3. Impor untuk customer lama dengan nama yang diketik berbeda → nama di profil tidak berubah; tanggal lahir yang tadinya kosong terisi.
4. Customer yang pernah belanja di kasir PDC → halaman hasil menampilkan *Dibeli di Primaderma Center* (hanya sampai hari cek).
5. Profil pelanggan → tab *Analisis Kulit* → *Impor LineVu* (nomor HP terisi) dan tautan ke tiap hasil.
6. BA PDC tidak melihat tombol *Hapus*; Admin PDC bisa menghapus (11 foto ikut terhapus).
7. BA toko lapangan → menu Analisis Kulit PDC tidak ada, alamat `/pdc/analisis-kulit` ditolak; `/analisis-kulit/tambah` tetap tidak ada.

## 5. Dampak

- Halaman yang berubah: menu baru *Analisis Kulit* PDC (`/pdc/analisis-kulit`, `/tambah`, `/lihat/<id>`); profil pelanggan PDC
  tab *Analisis Kulit*; Data Customer (tautan perkembangan analisis bagi akun PDC).
- Data lama yang perlu disesuaikan (migrasi)? **Tidak** — 082 hanya menambah izin `pdc.linevu` & `pdc.linevu_delete`; hasil
  tetap di tabel `skin_analyses`.
- Perlu diumumkan ke: seluruh tim PDC.
- Baris di [ATURAN-AKSES.md](../ATURAN-AKSES.md) yang diubah: §3 (Analisis Kulit, Pelanggan).
