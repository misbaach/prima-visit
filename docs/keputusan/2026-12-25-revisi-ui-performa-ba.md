# Lembar keputusan — Revisi UI Performa BA (Retail)

| | |
|---|---|
| Tanggal | 25 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi |
| Status | Disetujui (dari 3 gambar contoh: desktop dengan rapor di kanan, HP daftar, HP rapor lembar bawah) |
| Berlaku sejak | rilis berikutnya (tanpa migrasi) |
| Mengubah | tampilan `/performa`; endpoint baru `GET performa/rapor/<id>`; halaman detail `/performa/ba/<id>`, ekspor, dan izin tetap |

## 1. Masalah

Performa BA berupa empat kartu ringkasan tim, kotak *Perlu perhatian*, dan tabel lebar dengan delapan kolom angka. Di HP tabel
menjadi kartu panjang dan peringkat baru terlihat setelah menggulir; siapa yang tertinggal dari waktu berjalan harus dibaca dari
ikon kecil. Untuk melihat satu BA, pemantau harus pindah ke halaman detail lalu kembali. Ini modul keempat seri revisi UI bagian
**Retail** (setelah Riwayat LogBook, Follow up WhatsApp, dan Stok Toko).

## 2. Pilihan

| Hal | Pilihan | Dipilih |
|---|---|---|
| Arti "Capaian target" | a. rata-rata KPI yang punya target (seperti sekarang & Target & KPI) · b. data konsumen saja (persis contoh) | **a** |
| Ringkasan tim | a. satu baris (rata-rata + jumlah per status) · b. tetap 4 kartu | **a** |
| Halaman detail `/performa/ba/<id>` | a. tetap, ditautkan dari rapor · b. dihapus, rapor saja | **a** |

## 3. Keputusan

> **Performa BA** menampilkan peringkat per tab — *Capaian target · Nilai penjualan · Data konsumen · Konversi* — dengan
> **podium 3 teratas** dan **daftar peringkat** berisi garis waktu berjalan dan pil status. Mengetuk BA membuka **Rapor**
> (desktop menempel di kanan, HP lembar dari bawah) tanpa memuat ulang halaman.

Rincian:
- **Tab urutan** (`?urut=`; bawaan Capaian target): Capaian target = `target_score` (rata-rata KPI bertarget, tiap KPI maks.
  150%), BA tanpa target paling bawah; Nilai penjualan / Data konsumen / Konversi = urut nilai mentah, bar = % dari target
  metrik itu (`Performance_presenter::rank`).
- **Status laju** (`Performance_presenter::status`): *Sesuai jalur* bila pencapaian ≥ waktu berjalan (bulan lalu = 100%),
  *Sedikit tertinggal* bila kurang ≤ 20 poin (`Performance_model::PACE_TOLERANCE`), selain itu *Tertinggal*; konversi (rasio)
  dibanding 100% targetnya. Tanpa target → pil abu-abu *Tanpa target*.
- **Ringkasan satu baris**: "Rata-rata tim 57% dari target · 2 BA sesuai jalur · 3 sedikit tertinggal · 4 tertinggal" (tab lain
  diawali *Total tim Rp …* / *Total tim n data konsumen* / *Konversi tim x%*), + "n belum punya target". Empat kartu ringkasan
  tim dan kotak *Perlu perhatian* dihapus; BA yang tertinggal terlihat dari pil di daftar.
- **Podium**: peringkat 1 di tengah (kartu aksen), 2 kiri, 3 kanan; nama lengkap + kota di desktop, nama depan di HP; angka
  besar + "78 dari 90 data konsumen" (HP "78 / 90"). Kurang dari 3 BA → daftar saja.
- **Daftar peringkat 4 – n**: nomor, inisial, nama & kota, bar dengan **garis waktu berjalan** (tidak untuk konversi), angka,
  pil status, panah. Di HP bar & pil turun ke baris kedua.
- **Rapor** (`views/performa/_rapor.php`, `GET performa/rapor/<id>` → JSON html, BA di luar wilayah 404): "Rapor · peringkat X
  dari N" (ikut tab), cincin capaian target, "78 dari 90 data konsumen", pil status, kalimat laju ("Di atas waktu berjalan
  (77%). Perlu 12 data konsumen lagi dalam 7 hari."), 4 ubin (data konsumen, nilai penjualan, unit terjual, konversi — tiap
  ubin "x% dari target"), grafik **Data konsumen per minggu** (Mg 1 = 1–7, Mg 2 = 8–14, Mg 3 = 15–21, Mg 4 = 22–akhir; minggu
  berjalan lebih muda; `Performance_model::weekly_consumers` = selisih data konsumen kumulatif sehingga jumlahnya sama dengan
  angka bulanan), tautan *Riwayat LogBook*, *Follow up* (bila punya `followup.view_all`), *Lihat detail lengkap*.
- **Desktop ≥ 1280 px**: rapor peringkat 1 (atau `?ba=`) langsung tampil; tombol × menutup panel sehingga daftar selebar
  halaman. **HP & tablet**: rapor tertutup sampai BA diketuk; `?ba=` langsung membukanya. BA yang dipilih disimpan di URL.
- Bulan: tombol ‹ › + pilihan 24 bulan terakhir; filter kota tetap (disembunyikan bila wilayah satu kota); tombol *Ekspor*.
- Tetap: breadcrumbs, warna Prima Field, ekspor Excel (kolom lengkap termasuk customer dilayani & konversi dilayani), halaman
  detail BA, izin `performa.view`, cakupan wilayah.

## 4. Akibat

- Tanpa migrasi. *Customer dilayani* dan *konversi customer dilayani* tidak lagi tampil di halaman peringkat (tetap di halaman
  detail BA dan ekspor Excel); cari BA & urut per kolom diganti tab urutan.
- Uji: suite baru `tools/tests/e2e/performa-ba.js`; disesuaikan `data-konsumen`, `smoke`, `output-sanitization`,
  `responsive-ui`, `tabel-responsif`, `proporsi`.
