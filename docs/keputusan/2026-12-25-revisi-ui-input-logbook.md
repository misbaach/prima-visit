# Lembar keputusan — Revisi UI Input LogBook (Retail)

| | |
|---|---|
| Tanggal | 25 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi |
| Status | Disetujui (dari 6 gambar contoh HP: customer baru, customer lama, kulit & edukasi, lembar produk, selesai, tersimpan) |
| Berlaku sejak | rilis berikutnya (tanpa migrasi) |
| Mengubah | tampilan `/logbook/tambah`; data yang dikirim ke `logbook/simpan` & aturannya tetap; izin `logbook.create` tetap |

## 1. Masalah

Input LogBook adalah satu halaman panjang berisi lima kartu bernomor: data customer + alamat + profil kulit, topik edukasi,
produk (tiga daftar pilihan bertumpuk), follow up, dan foto, ditambah ringkasan di samping. Di HP, BA harus menggulir jauh
sambil melayani customer. Pilihan produk berupa daftar drop-down panjang. Data wajib dan opsional tercampur, dan sesudah disimpan
BA tidak melihat apa saja yang ikut berubah (stok, follow up). Ini modul keenam seri revisi UI bagian **Retail** (setelah Riwayat
LogBook, Follow up WhatsApp, Stok Toko, Performa BA, dan Laporan Penjualan).

## 2. Pilihan

| Hal | Pilihan | Dipilih |
|---|---|---|
| Topik edukasi | a. tetap wajib minimal satu · b. ikut opsional seperti kulit customer | **a** |
| Kabupaten "sesuai toko" | a. dari data customer toko itu (tanpa migrasi) · b. kolom kabupaten baru di master toko | **a** |
| Customer lama | a. lengkapi yang kosong + "Bukan dia" ganti nomor · b. hanya baca | **a** |
| Riwayat customer lama | a. kartu ringkas + "Lihat riwayat" (lembar) · b. panel riwayat selalu terbuka | **a** |

## 3. Keputusan

> **Input LogBook** menjadi **wizard 4 langkah** — Customer · Kulit & edukasi · Produk · Selesai — dengan bilah bawah tetap
> (status langkah + Kembali / Lanjut / Simpan LogBook), lembar pilih produk, dan layar **LogBook tersimpan** yang menjelaskan
> apa yang terjadi otomatis.

Rincian:
- **Kepala**: judul, toko hari ini · kota · "stok toko ini dipakai", tautan **Ganti toko** (minta konfirmasi bila ada isian).
  Di bawahnya 4 tab langkah dengan garis aksen; langkah yang selesai bertanda ✓ dan bisa diklik untuk kembali. Langkah di depan
  hanya bisa dibuka bila langkah sebelumnya lengkap.
- **Bilah bawah** (HP, tablet, desktop; mengikuti lebar sidebar, juga saat sidebar diciutkan): "Langkah n dari 4" + status
  ("Kurang: nama, gender, kecamatan" merah · "Customer lama ditemukan" · "Beli 2 · Tester 1 · Rp 96 rb"). **Lanjut** tampak abu-abu
  selama ada yang kurang. Bila tetap diklik, pesan muncul di isian yang kurang dan kursor pindah ke isian pertama. Enter di isian =
  Lanjut. Menu bawah HP tidak tampil di halaman ini.
- **Langkah 1 — Customer**: nomor HP besar. Customer lama → kartu hijau: inisial, "✓ Customer lama · n kunjungan", nama, kunjungan
  terakhir ("Terakhir 12 Des di TOKO · edukasi "…" · 1 produk dibeli"), kode customer, lalu **Ubah data customer** (membuka profil:
  yang sudah tercatat terkunci, yang kosong boleh dilengkapi BA — server tetap memakai data tersimpan), **Lihat riwayat** (lembar:
  kunjungan, belanja, tipe kulit, *Sering dibeli* + **Beli lagi**, kunjungan terakhir), **Bukan dia** (nomor dikosongkan untuk
  diketik ulang). Bila data wajib customer lama masih kosong (mis. kecamatan), profil langsung terbuka. Customer baru → lencana
  "Customer baru · Isi 3 data wajib": nama (huruf besar), gender (dua tombol besar), kecamatan.
- **Kecamatan "sesuai toko"**: provinsi & kabupaten bawaan = kabupaten yang paling sering dipakai customer toko itu
  (`Area_model::usual_regency`, dari `bergabung_store_id`/`terakhir_store_id`). Pilihan kecamatan sudah terisi dari server. "Customer
  dari kota lain?" membuka pilihan provinsi & kota. Toko yang belum punya customer langsung menampilkan provinsi & kota. Provinsi &
  kota terakhir diingat untuk customer berikutnya.
- **Tanggal lahir & detail alamat** dilipat ("+ Tanggal lahir & detail alamat (opsional)").
- **Waktu kunjungan**: kartu "Sekarang · Kam, 24 Des 2026, 20.51". **Ubah (susulan)** membuka tanggal & jam; aturan mundur maks.
  `Logbook_model::BACKDATE_DAYS` hari tetap. Jam "sekarang" diambil saat disimpan.
- **Langkah 2 — Kulit & edukasi**: kotak info "kulit customer opsional, topik edukasi wajib". Kartu *Kulit customer*: tipe kulit
  (chip, bawaan "Belum tahu"), keluhan/kebutuhan (chip ✓, boleh banyak; kebutuhan terakhir customer lama jadi petunjuk), skincare
  yang dipakai sekarang, "+ Catatan kebutuhan lain". Kartu *Topik edukasi yang disampaikan*: chip topik (boleh lebih dari satu)
  + "+ Tulis materi lain"; dikirim sebagai satu teks "topik; topik; materi lain".
- **Langkah 3 — Produk**: kartu **Dibeli** (total Rp), **Tester dicobakan**, **Sample dibawa pulang**, masing-masing dengan baris
  produk dan tombol "+ Tambah …". Tombol itu membuka **lembar pilih produk** (judul + "Stok TOKO", cari nama/kode, tiap baris nama ·
  "Rp 59 rb · stok 8", tombol **Tambah** lalu "− n +"; tester **Pilih / ✓ Dipilih**; tombol "Selesai · 2 produk · Rp 96 rb").
  Produk dibeli & sample dengan stok 0 tidak ditampilkan ("Produk dengan stok 0 di toko ini tidak bisa dipilih."). Jumlah dibatasi
  stok toko. "−" pada jumlah 1 menghapus baris. Minimal satu produk dari ketiganya. Bila server menolak karena stok berubah, BA
  dibawa ke langkah ini dan barisnya ditandai.
- **Langkah 4 — Selesai**: **Jadwalkan follow up WA** (centang; pilihan 3 · 7 · 14 · 30 hari dengan tanggalnya, bawaan 7 hari;
  "+ Catatan untuk follow up"). Bawaannya tidak dicentang, karena follow up otomatis tetap berjalan. **Foto bersama customer
  (opsional)**. **Cek sebelum simpan** (bingkai gelap): Customer, Edukasi, Dibeli ("Cica B3 ×1, … · Rp 96 rb"), Tester, Sample,
  masing-masing dengan **Ubah** yang kembali ke langkahnya.
- **LogBook tersimpan**: centang hijau, nama customer · nilai belanja, kartu **Yang terjadi otomatis** — stok toko dikurangi
  (produk dibeli & sample), follow up WA dijadwalkan (bila dicentang), masuk Riwayat LogBook (dan Laporan Penjualan bila membeli).
  Tombol **Riwayat** dan **+ Catat customer berikutnya** (tanggal kunjungan & kota tetap; stok lokal sudah diperbarui).
- Tetap: breadcrumbs, warna Prima Field, aturan validasi & penyimpanan di server, kunci profil customer lama, foto internal, stok
  per toko.

## 4. Akibat

- Tanpa migrasi; `Logbook::simpan` tidak berubah. Kode: `Logbook::tambah` + `_form_data`, `Area_model::usual_regency`, view
  `logbook/tambah.php` + `_tambah_customer|kulit|produk|selesai.php`, `assets/js/logbook-tambah.js` (ditulis ulang), aturan
  `.sb-ciut [data-lb-bar]` di `assets/src/app.css`.
- Halaman Edit LogBook Admin (`logbook/ubah`) tidak berubah.
- Uji: `tools/tests/e2e/input-logbook.js` (baru) + pembantu `tools/tests/lib/logbook.js` (isi langkah, lembar produk, simpan).
  Disesuaikan ke wizard: `data-konsumen`, `foto-produk`, `kunci-profil`, `logbook-foto`, `logbook-other-needs`,
  `logbook-tanggal-kunjungan`, `output-sanitization`, `responsive-ui`, `signature-logbook`, `smoke`, `stock-logbook-export`,
  `stok-sample`, `tablet-sentuh`, `toko-aktif`, `wilayah-dashboard-ba`.
- Pada HP, foto kecil produk di baris kartu Produk disembunyikan agar nama & jumlah muat (tablet/desktop tetap tampil). Teks aturan
  target *Data konsumen* dari form lama tetap ada (kartu customer lama & lencana customer baru).
