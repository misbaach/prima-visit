# Lembar keputusan — Revisi UI Target & KPI

| | |
|---|---|
| Tanggal | 26 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi |
| Status | Disetujui (dari 6 gambar contoh: Atur target desktop & HP, Target & KPI tanpa target desktop & HP, Target & KPI ber-target desktop & HP) |
| Berlaku sejak | rilis berikutnya (tanpa migrasi) |
| Mengubah | tampilan `/target`, halaman baru `/target/atur`; respons `target/simpan` (redirect) |

## 1. Masalah

Target & KPI berupa satu tabel isian besar: empat kolom KPI selalu tampil walau hanya dua yang dipakai, dan halaman
yang sama dipakai untuk mengisi sekaligus memantau. Tidak terlihat apakah tim dan tiap BA *cukup* dibanding waktu yang
sudah berjalan, dan target yang baru diisi di akhir bulan tidak memberi tanda bahwa BA tinggal punya sedikit hari.
Ini modul ke-16 seri revisi UI.

## 2. Pilihan

| Hal | Pilihan | Dipilih |
|---|---|---|
| "KPI dipakai bulan ini" | a. KPI yang punya target untuk minimal satu BA · b. kolom/tabel pengaturan baru | **a** — tanpa migrasi; melepas KPI = mengosongkan KPI itu untuk semua BA saat disimpan |
| KPI terpilih saat membuka Atur target | a. bulan ini → bulan lalu → Data konsumen + Nilai penjualan · b. selalu keempatnya | **a** |
| Mengisi & memantau | a. halaman terpisah `target/atur` · b. tetap satu halaman | **a** — simpan kembali ke Target & KPI dengan pesan |
| Total tim | a. hanya BA yang punya target KPI itu · b. semua BA di saringan | **a**; Konversi = rasio tim (membeli ÷ data konsumen) vs rata-rata target |
| Status per BA | a. rata-rata persen KPI bertarget (maks. 150%) vs waktu berjalan — aturan Performa BA · b. KPI terendah | **a** — angka sama dengan Performa BA |
| Peringatan "target berlaku seluruh bulan" | a. bulan berjalan mulai hari ke-8 · b. selalu | **a** (`Target_presenter::LATE_FROM_DAY`) |
| Warna status | a. Sesuai jalur mint, Sedikit tertinggal peach, Tertinggal pink · b. hijau/kuning/merah | **a** — warna Prima Field |
| "Diubah oleh" per baris | a. satu baris di subjudul Atur target (*terakhir diubah NAMA, tanggal*) · b. tetap per baris | **a** |

## 3. Keputusan

> **Target & KPI** menampilkan capaian bulan yang dipilih: kartu *Waktu berjalan* dan total tim per KPI dipakai, lalu
> *Capaian per BA* dengan bar bergaris waktu dan status. Bulan tanpa target menampilkan ajakan *Atur target* dan
> realisasi apa adanya. Target diisi di halaman **Atur target**.

Rincian:
- **Kepala halaman**: periode ‹ bulan › (isian bulan), saringan kota (bila wilayah > 1 kota), tombol *Ubah target* /
  *Ubah* (HP) bila bulan sudah ber-target, *Atur target* (utama) bila belum. Subjudul *"Desember 2026 · hari ke-24 dari 31 (77%)"*.
- **Ber-target**: kartu *Waktu berjalan* (desktop) + kartu *KPI · total tim* (*207 dari 630*, bar, status & persen).
  *Capaian per BA*: kolom per KPI dipakai (*30 / 90*, persen, bar dengan **garis waktu berjalan** — kiri garis = tertinggal;
  Konversi tanpa garis karena rasio) dan *Status*. BA tanpa target: *Tanpa target* / *Belum ada target*. Keterangan garis
  di kepala kartu (desktop) atau di kartu tim (HP).
- **Tanpa target**: kartu *"Januari belum punya target"* + alasan + *Bulan sudah berjalan X dari Y hari* (bulan berjalan),
  tombol *Atur target Januari* dan *Salin dari Desember 2026* (bila bulan lalu ber-target; konfirmasi, hanya BA tanpa
  target). Tabel *Realisasi Januari (belum ada target)* keempat KPI; Data konsumen dengan rincian *x baru · y loyal*.
- **HP**: tab KPI berbentuk pil (satu KPI tampil sekaligus) untuk kartu tim dan daftar BA.
- **Atur target** (`/target/atur?periode=&kota=`; breadcrumbs *Kinerja › Target & KPI › Atur target*, *Kembali* ke Target & KPI):
  - *KPI yang dipakai bulan ini*: chip ✓/+ (desktop) — *"KPI yang tidak dipilih tidak dihitung di Performa BA."* Di HP:
    tab KPI (✓ bila dipakai); tab KPI yang belum dipakai menampilkan *Pakai KPI ini*, tab yang dipakai punya tautan
    *Jangan pakai … bulan ini*.
  - Peringatan peach bulan berjalan mulai hari ke-8: *"Target ini berlaku untuk seluruh Desember (1–31), padahal hari ini
    sudah hari ke-24. BA hanya punya 7 hari tersisa untuk mengejarnya."*
  - *Samakan untuk semua BA* (baris kepala di desktop): isian + *Isi semua* per KPI (> 2 KPI: tombol ringkas *Isi*).
  - Per BA: isian bersatuan (*org*, *unit*, *%*, awalan *Rp* bertitik ribuan) + *Real sekarang X*. Isian yang berubah diberi
    warna pink muda.
  - Bilah bawah menempel: *"N target diubah · kosong = tanpa target untuk KPI itu"*, *Batal*, *Simpan target* (aktif bila
    ada perubahan). Peringatan meninggalkan halaman bila belum disimpan. *Salin dari bulan lalu* di kepala bila bulan ini kosong.
- Tetap: breadcrumbs, tombol *Kembali*, warna Prima Field, izin `target.manage`, aturan simpan (`save_bulk`: kosong = NULL,
  semua kosong = baris dihapus), urutan `Target_model::METRICS` untuk dashboard BA (urutan tampilan halaman ini di
  `Target_presenter::LABEL`).

## 4. Akibat

- Tanpa migrasi. Halaman baru `target/atur`; `target/simpan` mengembalikan `redirect` ke Target & KPI (periode & kota)
  dan menerima `kota`. `Target_model::summary()` dibuang (hanya dipakai tampilan lama).
- Logika tampilan di `libraries/Target_presenter.php` (tanpa database): KPI dipakai, KPI terpilih, sel & baris capaian,
  total tim, status, peringatan.
- Uji: suite baru `target-ui` + unit `target_presenter`; disesuaikan `data-konsumen` (angka dari atribut baris),
  `target-ba`, `proporsi` & `responsive-ui` (isian pindah ke Atur target).
