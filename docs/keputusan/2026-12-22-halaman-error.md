# Lembar keputusan — Halaman error Prima Field & mode perawatan

| | |
|---|---|
| Tanggal | 22 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi |
| Status | Disetujui — tanpa migrasi |
| Berlaku sejak | rilis berikutnya |

## 1. Masalah

Halaman error tidak seragam: 403 & 404 hanya teks di dalam layout aplikasi, 500 halaman mandiri polos, CSRF kedaluwarsa memakai
halaman bawaan CodeIgniter (403, *"The action you have requested is not allowed"*), login terkunci hanya pesan di form, dan tidak ada
cara menutup aplikasi sementara saat update server.

## 2. Pilihan

| Hal | Pilihan | Dipilih |
|---|---|---|
| Gambar | a. Ilustrasi SVG orisinal buatan sendiri · b. ikon + angka saja · c. aset stok berlisensi | **a** — gambar contoh (stok ber-watermark) tidak dipakai |
| Posisi 403/404 | a. di dalam layout (sidebar tetap) · b. halaman penuh tanpa sidebar | **b** |
| 503 | a. saklar mode perawatan · b. tidak ada | **a** |

## 3. Keputusan

- Satu template halaman penuh (`views/errors/html/error_page.html`) diisi `helpers/error_page_helper.php`: label, kode besar, judul,
  pesan, detail opsional, tombol. CSS, font, dan ilustrasi inline/lokal — tanpa database & library CI — sehingga bisa dipakai dari hook
  (fatal error, perawatan), `MY_Security`, maupun controller.
- Maskot botol serum **"Prima"** dengan pose per kode (`views/errors/art/<kode>.svg`): 403 menahan + gembok, 404 kaca pembesar,
  419 menguap + jam pasir, 429 kewalahan amplop, 500 oleng berasap, 503 helm proyek + kunci pas. Animasi melayang mati bila
  *kurangi gerak* aktif.
- Kode: **403** (`require_perm`, menyebut nama & peran akun) · **404** (`_not_found`, `show_404`, rute tak dikenal) · **419** (token
  CSRF) · **429** (login dikunci, `Retry-After`) · **500** (exception/fatal di produksi) · **503** (mode perawatan, `Retry-After: 300`).
  Kode lain dari `show_error` memakai teks umum.
- Permintaan AJAX selalu mendapat JSON `{ok:false, message}`.
- Tombol *Kembali* hanya bila halaman asal dari situs sendiri; *Coba lagi* hanya untuk GET dan jalur lokal.
- **Mode perawatan:** berkas `application/perawatan.flag` ada → semua halaman web 503, dicek sebelum database. CLI (migrasi, backup,
  sinkron) tetap jalan. Admin **tidak** dikecualikan (pengecualian butuh sesi/database; bisa ditambah nanti bila perlu).

## 4. Dampak

- Uji: `tools/tests/e2e/halaman-error.js` (baru), `tools/tests/unit/error_page.php` (baru, termasuk halaman 500),
  `security.js` (CSRF kini 419).
- Dokumen: OPERASIONAL §3 (cara menyalakan/mematikan perawatan) & §9, FITUR §13.
