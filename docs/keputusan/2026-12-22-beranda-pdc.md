# Lembar keputusan — Beranda Primaderma Center sebagai ringkasan

| | |
|---|---|
| Tanggal | 22 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi |
| Status | Disetujui — tanpa migrasi |
| Berlaku sejak | rilis berikutnya |
| Mengubah | [Revisi UI Beranda PDC 17 Des](2026-12-17-revisi-ui-beranda-pdc.md) (isi Beranda) · [Pengaturan PDC](2026-12-21-pengaturan-pdc.md) (tab baru *Toko & Tim*) |

## 1. Masalah

Beranda `/pdc` hanya berisi kartu sinkron Jubelio, informasi toko, dan daftar tim — hal yang jarang berubah. Tim PDC harus membuka
banyak menu (Tugas Hari Ini, Follow up, Penjualan, Data Customer, Live selling) untuk tahu keadaan hari ini.

## 2. Pilihan

| Hal | Pilihan | Dipilih |
|---|---|---|
| Halaman yang diubah | a. Beranda PDC · b. Dashboard Retail · c. keduanya | **a** |
| Isi | a. angka saja · b. angka + "Perlu tindakan" · c. angka + grafik | **b** |
| Informasi toko & tim | a. tetap di Beranda (bawah) · b. pindah ke Pengaturan | **b** |

## 3. Keputusan

> Beranda Primaderma Center menjadi **ringkasan modul lain**, isinya mengikuti izin akun (bagian tanpa izin tidak tampil).
> Tata letak mengikuti contoh tampilan pemilik (22 Des 2026), dari atas:
> 1. **Judul**: nama toko PDC (kecil) · *Primaderma Center* · tanggal hari ini.
> 2. **Perlu tindakan hari ini** (daftar tanpa kartu) + tombol **Mulai follow up** (→ Tugas Hari Ini): follow up jatuh tempo
>    (jumlah bertanda merah muda), tiap bagian Tugas Hari Ini (ulang tahun, perlu diajak kembali, ajakan cek kulit ulang,
>    lengkapi data), pembeli tanpa nomor, tester perlu tindakan. Baris bernilai 0 disembunyikan; semua 0 → *Semua beres hari ini*.
> 3. **Deret angka** (satu kartu, 2 × 2 di HP): *Omzet hari ini* (jumlah transaksi), *Omzet bulan ini* (↓/↑ % dibanding 1 s.d.
>    tanggal yang sama bulan lalu), *Transaksi bulan ini* (pelanggan baru) — izin `pdc.sales`; tanpa `pdc.sales` diganti
>    *Follow up jatuh tempo*; lalu *Cek kulit bulan ini* di toko PDC (pemeriksaan & pelanggan) — `pdc.linevu`.
> 4. **Omzet toko per bulan** (`pdc.sales`): grafik batang 6 bulan (bulan ini + 5 sebelumnya) dari penjualan kasir Jubelio POS;
>    bulan lalu batang muda, bulan berjalan warna aksen (*Des · berjalan*); angka di atas tiap batang; kalimat ringkas *Rata-rata
>    Jul–Nov Rp … Desember baru Rp …*; pilihan **Omzet | Transaksi** tanpa memuat ulang. Di sebelahnya **Pelanggan** (jumlah
>    pembeli PDC): bilah berwarna per segmen + daftar segmen (tautan ke Data Customer per segmen).
> 5. **Produk terlaris bulan ini** (`pdc.sales`): 3 barang, nilai + batang sebanding + jumlah pcs. Di sebelahnya **Aktivitas
>    lain**: Follow up 30 hari (terkirim, membeli, nilai belanja) & Live selling bulan ini (tim bila `pdc.live_verify`, selain
>    itu milik sendiri).
> 6. **Sinkron Jubelio tidak tampil di Beranda** — status & tombol *Sinkron sekarang* hanya di Pengaturan → Sinkronisasi;
>    Admin & Admin PDC tetap mendapat notifikasi bila sinkron bermasalah.
> 7. **Informasi toko & Tim** pindah ke **Pengaturan → Toko & Tim** (`/pdc/pengaturan/toko`, izin `pdc.settings`); form toko tetap
>    hanya untuk Admin (`pdc.toko`). Bila toko PDC belum dibuat, Beranda menampilkan peringatan dengan tautan ke tab itu.

Catatan:
- Angka dihitung dari model modulnya masing-masing (`Pdc_home_model`), jadi sama dengan halaman tujuan. Follow up otomatis dari
  penjualan dibuat dulu saat Beranda dibuka (sama dengan Tugas Hari Ini).
- *Pelanggan ganda* tidak dihitung di Beranda (pencarian kandidat berat); tetap di menunya sendiri.
- BA PDC & Supervisor PDC tidak lagi melihat daftar tim maupun status sinkron Jubelio (tab Pengaturan hanya Admin & Admin PDC).
- Tanpa migrasi; tanpa izin baru.

## 4. Contoh pemeriksaan

1. Login Admin → unit Primaderma Center → Beranda: *Perlu tindakan hari ini* + *Mulai follow up*, 4 angka, grafik *Omzet toko
   per bulan* (ketuk *Transaksi* → grafik berganti), Pelanggan, Produk terlaris, Aktivitas lain; tanpa kartu Sinkron Jubelio.
2. Ketuk *Ulang tahun* di *Perlu tindakan* → Tugas Hari Ini bagian Ulang tahun.
3. Login BA PDC → Beranda tanpa omzet, grafik & produk terlaris (angka: follow up jatuh tempo & cek kulit); *Live selling saya*.
4. Login Admin PDC → Pengaturan → tab **Toko & Tim**: informasi toko (tanpa form) + daftar akun PDC.
5. Login Admin → Pengaturan → Toko & Tim → *Ubah data toko* → simpan.
