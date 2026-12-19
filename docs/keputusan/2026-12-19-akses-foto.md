# Lembar keputusan — Akses foto LogBook & cache foto

| | |
|---|---|
| Tanggal | 19 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi |
| Status | Disetujui |
| Berlaku sejak | rilis berikutnya (tanpa migrasi) |
| Mengubah | aturan foto bersama customer di [FITUR.md](../FITUR.md) (LogBook) · baris *Riwayat LogBook* di [ATURAN-AKSES.md](../ATURAN-AKSES.md) |

## 1. Masalah

Alamat foto LogBook (`/logbook/foto/<nomor>`) masih bisa terlihat setelah keluar dari aplikasi, dan bisa dibuka oleh siapa pun
yang sudah login hanya dengan mengganti nomornya. Penyebabnya dua:

- Foto disimpan di browser selama 30 hari tanpa bertanya lagi ke server. Setelah logout, browser yang sama (mis. tablet yang
  dipakai bergantian) masih menampilkan foto dari simpanannya.
- Foto LogBook boleh dibuka semua pemegang hak *Data Customer* — artinya semua peran, termasuk BA lain dan tim PDC. Aturan ini
  berasal dari masa Data Customer masih menampilkan foto kunjungan; sejak revisi tampilan 17 Des 2026 foto hanya tampil di detail
  LogBook.

Server sendiri sudah menolak orang yang belum login (dialihkan ke halaman login).

## 2. Pilihan

| Pilihan | Untungnya | Ruginya |
|---|---|---|
| A. Biarkan (semua peran yang login) | Tidak ada perubahan | Foto customer bisa dilihat siapa pun yang tahu nomornya |
| B. Ikuti aturan daftar LogBook + browser wajib bertanya ulang | Foto hanya dilihat yang memang boleh melihat LogBook-nya; hilang dari tablet setelah logout | Setiap kali foto dibuka, browser bertanya singkat ke server (jawaban "tidak berubah" tanpa mengirim ulang foto) |

## 3. Keputusan

Pilihan **B**:

> **Foto bersama customer** hanya boleh dibuka oleh **BA pembuat LogBook-nya**, dan **Team Leader / Manager Retail / Admin** untuk
> LogBook **di wilayahnya** — sama dengan daftar Riwayat LogBook. **Peran PDC** dan BA lain **tidak boleh** membukanya.

Berlaku juga untuk semua foto unggahan (Kunjungan TL, lampiran permohonan, Analisis Kulit, live selling, selisih stok): browser
boleh menyimpan, tetapi **wajib bertanya ke server setiap kali** foto ditampilkan, sehingga izin selalu diperiksa ulang. Saat
**keluar**, browser diminta **mengosongkan simpanan** situs ini. Pengecualian: foto produk (katalog, tidak sensitif) tetap disimpan lama.

Penanganan yang ditolak:

| Keadaan | Jawaban |
|---|---|
| Belum login, foto dipanggil dari halaman (gambar) | 401 tanpa isi |
| Belum login, alamat foto dibuka langsung | Dialihkan ke halaman login |
| Sudah login, peran tanpa hak lihat LogBook (mis. PDC) | 403 "tidak memiliki izin" |
| Sudah login, LogBook milik BA lain / di luar wilayah / tanpa foto | 404 — keberadaan foto tidak bisa ditebak |

## 4. Contoh pemeriksaan

1. Masuk sebagai BA → buka foto LogBook miliknya → tampil. Ganti nomor di alamat ke LogBook BA lain → *tidak ditemukan*.
2. Masuk sebagai TL → foto LogBook di kotanya tampil; LogBook kota lain → *tidak ditemukan*.
3. Masuk sebagai BA PDC / Supervisor PDC / Admin PDC → buka alamat foto LogBook → *tidak memiliki izin*.
4. Buka foto, lalu **Keluar** → buka lagi alamat fotonya di browser yang sama → diarahkan ke halaman login (foto tidak tampil).

## 5. Dampak

- Halaman/menu yang berubah: tidak ada (hanya alamat foto).
- Data lama yang perlu disesuaikan (migrasi)? Tidak.
- Perlu diumumkan ke: tidak perlu — BA, TL, MR & Admin tetap melihat foto yang sama seperti di daftar LogBook.
- Foto yang terlanjur tersimpan di browser sebelum rilis ini hilang saat pengguna **keluar** pertama kali setelah rilis.
- Baris di [ATURAN-AKSES.md](../ATURAN-AKSES.md) yang diubah: *Riwayat LogBook* (§2) dan §6.
