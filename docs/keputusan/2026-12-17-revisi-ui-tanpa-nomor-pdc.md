# Lembar keputusan — Revisi tampilan Pembeli tanpa nomor

| | |
|---|---|
| Tanggal | 17 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi (dua contoh tampilan .png: daftar & halaman Kaitkan) |
| Status | Disetujui |
| Berlaku sejak | rilis berikutnya (tanpa migrasi) |
| Mengubah | tampilan [Pembeli tanpa nomor](2026-12-16-lengkapi-data-pdc.md) — cara mengaitkan, kunci kontak, izin & pembatalan tidak berubah |
| Seri | modul ke-6 seri revisi UI ([Beranda PDC](2026-12-17-revisi-ui-beranda-pdc.md), [profil Data Customer](2026-12-17-revisi-ui-data-customer.md), [Pelanggan ganda](2026-12-17-revisi-ui-pelanggan-ganda.md), [Penjualan](2026-12-17-revisi-ui-penjualan-pdc.md), [Tugas Hari Ini](2026-12-17-revisi-ui-tugas-pdc.md)): tetap breadcrumbs, tombol Kembali, warna Prima Field |

## Keputusan

**Daftar** (`/pdc/tanpa-nomor`): subjudul "Transaksi dengan nomor HP tersamar atau tidak valid. Kaitkan agar masuk ke riwayat
pelanggan." Tab bergaris bawah *Belum dikaitkan (N)* · *Sudah diproses (N)* (jumlah tanpa saringan). Di bawahnya **Cari nama**
(nama di kasir) dan **Urutkan** — *Total belanja terbesar* (bawaan), *Terakhir belanja terbaru*, *Transaksi terbanyak*, *Nama A–Z*;
urutan berganti langsung saat dipilih, tab *Sudah diproses* tetap urut terbaru diproses. Tabel *Nama di kasir* (tebal + "Kontak
Jubelio" / "Tanpa kontak") | *Total belanja* (ringkas, tebal) | *Transaksi* | *Terakhir belanja* | *Aksi*: **Kaitkan** bergaris merah
aksen, dan **Tandai umum** langsung dari daftar (dengan konfirmasi) untuk pembeli tanpa kontak Jubelio atau yang namanya di kasir
memuat "umum".

**Kaitkan** (`/pdc/tanpa-nomor/kaitkan/<kunci>`): judul nama di kasir, subjudul "3 transaksi, Rp 304.800, kontak Jubelio".
- Kiri — **Cari pelanggan yang sudah ada** ("Cek dulu di sini agar data tidak ganda."), label "Nama, nomor HP, atau kode (minimal
  3 karakter)", tombol **Cari**. Hasil berupa kartu pilihan (kode, nomor HP, terakhir datang); kartu pertama terpilih. Kartu
  terpilih bergaris merah aksen, menampilkan tombol **Kaitkan ke pelanggan ini** dan kotak kuning "3 transaksi (Rp 304.800) akan
  masuk ke pelanggan ini, begitu juga transaksi berikutnya." — karena akibatnya sudah tertulis, tombol langsung mengaitkan tanpa
  dialog konfirmasi.
- **Tidak ketemu? Buat pelanggan baru** — kartu terlipat (terbuka sendiri bila pencarian tidak menemukan apa pun); isi formulir
  sama seperti sebelumnya.
- "Pembeli sekali lewat yang tidak perlu dicatat?" + **Tandai pembeli umum** (tetap dengan konfirmasi).
- Kanan — **Cocokkan transaksi** ("Pastikan barang dan tanggalnya sesuai."): per transaksi tanggal & total tebal, barang sebagai
  daftar berpoin "2× Nia Plus UV Protection Gel 12,5 gr" (tanpa awalan PRIMADERMA). Nomor order & jam ada di keterangan tanggal.

## Catatan

- Kuning memakai `amber` bawaan Tailwind seperti modul sebelumnya (palet brand tidak punya kuning).
- Kaitkan tanpa dialog tetap aman: hanya kelompok yang masih di antrean yang bisa dikaitkan, dan Admin / Admin PDC bisa membatalkan.
- Halaman daftar adalah menu utama (tanpa tombol Kembali); halaman Kaitkan punya jejak & Kembali.
