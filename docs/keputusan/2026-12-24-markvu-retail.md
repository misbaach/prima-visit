# Lembar keputusan — Analisis Kulit Mark-Vu (Retail)

| | |
|---|---|
| Tanggal | 24 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi |
| Status | Disetujui |
| Berlaku sejak | bertahap (Tahap 0–2 di §6) |
| Mengubah | Menu *Analisis Kulit* lapangan yang diarsipkan sejak 18 Nov 2026 (migrasi 052) dipakai lagi untuk Mark-Vu; tab *Analisis kulit* di profil Data Customer dibuka untuk semua peran (keputusan 16 & 17 Des 2026) |

## 1. Masalah

Toko retail memakai alat cek kulit **Mark-Vu** (vendor Umersoft), berbeda dari LineVu di Primaderma Center. Setelah cek selesai,
alat menampilkan **QR** berisi tautan laporan di situs vendor. Laporan itu belum tersimpan di Prima Field, sehingga hasil cek
kulit customer retail hilang dari riwayat, dan customer yang belum menjadi member tidak tercatat sama sekali.

Hasil pemeriksaan tautan contoh (24 Des 2026, hanya struktur — tanpa membaca isi data pribadi):
- Laporan bisa diambil hanya dengan kode di tautan; isinya: skor total + riwayatnya, 4 skor permukaan & 6 skor lapisan dalam
  (nilai, nama, rentang, tanda tidak normal), prediksi usia kulit, jenis kulit/jerawat/sensitif/flek/penuaan, teks kesimpulan &
  saran perawatan, foto wajah per mode cahaya, dan **profil customer yang diketik di alat** (nama, gender, tanggal lahir, nomor HP).
- Tautan **tidak kedaluwarsa dan tidak dikunci**: siapa pun yang memegangnya bisa melihat wajah & nomor HP customer.
- Data diambil dari port **8871** dan foto dari server foto vendor; hosting cPanel mungkin menutup port selain 80/443 (Tahap 0).
- **Hasil Tahap 0 di server (24 Des 2026):** port 8861 & 8871 **ditolak** hosting (koneksi keluar diblokir), server foto (443)
  **terhubung**. API data vendor mengizinkan dipanggil dari browser situs mana pun (CORS terbuka), jadi laporan diambil oleh
  **tablet BA**; foto tetap diunduh server.

## 2. Pilihan

| Hal | Pilihan | Dipilih |
|---|---|---|
| Tempat fitur | a. modul sendiri *Analisis Kulit* (Scan QR / unggah foto QR), customer dicari/dibuat dari isi laporan · b. tombol di profil customer (customer harus ada lebih dulu) | **a** |
| Customer belum member | a. dibuat otomatis dari profil di laporan (bisa diperbaiki BA), seperti impor LineVu · b. BA mendaftarkan dulu lewat Data Customer | **a** |
| Customer tanpa nomor HP | a. tetap disimpan berstatus *Belum terhubung*, dihubungkan nanti · b. wajib nomor HP | **a** |
| Siapa melihat hasil yang sudah terhubung | a. semua peran yang bisa membuka Data Customer (Retail & PDC) · b. hanya Retail | **a** |
| Hasil LineVu PDC di profil | a. ikut terlihat semua peran (satu riwayat kulit) · b. tetap khusus PDC & Admin | **a** |
| Siapa boleh memindai QR | a. BA, TL, Admin · b. BA & Admin · c. semua peran Retail | **a** |
| Yang disimpan | a. tautan asli + salinan data & foto (tetap ada walau vendor menghapus) · b. tautan saja | **a** |

## 3. Keputusan

> **BA, TL, dan Admin** boleh **memindai atau mengunggah QR Mark-Vu** di menu **Analisis Kulit** (Retail). Hasil disimpan
> lengkap — **tautan asli, salinan angka & teks, dan foto** — lalu dihubungkan ke **Data Customer** lewat nomor HP; customer
> yang belum ada **dibuat otomatis**. Begitu terhubung, hasilnya (dan hasil LineVu) **terlihat semua peran** di tab
> *Analisis kulit* profil customer. Hapus hasil hanya **Admin**.

Rincian aturan:
- **Alur**: *Analisis Kulit* → **Scan QR** (kamera tablet) atau **Unggah foto QR** (cadangan: tempel tautan) → tablet memeriksa
  bahwa tautan memang dari situs Mark-Vu dan **mengambil laporan langsung dari Mark-Vu** (server kita tidak bisa: Tahap 0) →
  **pratinjau** (skor, jenis kulit, profil dari alat) → BA
  memeriksa/memperbaiki nama, nomor HP, gender, tanggal lahir → centang **persetujuan customer** (wajib) → **Simpan**.
- **Satu QR = satu hasil**: kode pemeriksaan di tautan disimpan sebagai kunci unik; QR yang sudah pernah disimpan ditolak dengan
  tautan ke hasil yang ada.
- **Customer**:
  - nomor HP **sudah ada** → hasil terhubung; nama, gender, tanggal lahir lama **tidak ditimpa**, hanya kolom kosong diisi;
  - nomor HP **belum ada** → customer baru dibuat (toko = toko tempat cek, asal bergabung *Analisis Kulit*);
  - **tanpa nomor HP** → hasil tersimpan **Belum terhubung**, hanya terlihat di modul; BA/TL/Admin bisa **Hubungkan ke
    customer** (cari nomor HP atau isi customer baru) kapan saja.
- **Toko**: BA memilih dari toko penugasannya; TL dari toko wilayahnya; Admin semua toko.
- **Melihat di modul** (daftar & halaman hasil): BA toko penugasannya, TL & MR wilayahnya, Admin semua. Tim PDC tidak punya
  menu ini.
- **Melihat di profil**: tab *Analisis kulit* Data Customer terbuka untuk **semua peran** (Retail & PDC); berisi bagian Mark-Vu
  dan bagian LineVu. Grafik dan perbandingan hanya antar hasil **alat yang sama** (angka Mark-Vu dan LineVu tidak setara).
- **Tautan asli**: tombol *Buka laporan asli* tampil bagi yang boleh melihat hasilnya; tautan tidak ditulis ke log, ekspor,
  pesan WA, atau notifikasi.
- **Data yang dikirim tablet** diperiksa server: kode pemeriksaan harus sama dengan kode di tautan, angka & teks dibatasi
  panjang/jenisnya, alamat foto hanya dari server foto Mark-Vu.
- **Foto**: diunduh **server** dari server foto vendor (alamat dari laporan) lalu disimpan **di folder privat seperti foto LineVu**
  (di-encode ulang ke WebP, tidak bisa dibuka langsung dari web, tampil lewat URL bertanda tangan — catatan 24 Des 2026: foto LineVu
  ternyata tidak dienkripsi di disk, jadi "terenkripsi" pada rancangan awal diganti dengan cara yang sama persis dengan LineVu);
  tampil hanya lewat aplikasi.
- **Vendor tidak bisa dihubungi tablet** (mis. jaringan toko memblokir port 8871): tautan tetap bisa disimpan berstatus
  *Menunggu data*; siapa pun yang boleh memindai menekan *Ambil ulang* dari perangkatnya (mis. memakai data seluler).
  Pengambilan ulang otomatis oleh server tidak mungkin selama port 8871 ditutup hosting. Saat menyimpan tautan, BA mengisi nama
  customer & mencentang persetujuan (seperti simpan biasa); hasilnya tetap tercatat untuk toko & BA yang menyimpan tautan walau
  diambil ulang orang lain (Tahap 2B).
- **Laporan lengkap 3 sisi wajah** (keputusan 24 Des 2026, Tahap 3): satu cek kulit memotret sisi depan, kiri & kanan — QR
  hanya menunjuk satu sisi. Tablet mengambil **data ketiga sisi** (skor, semua indikator per kategori, Baumann, masalah kulit,
  riwayat skor); **foto lengkap hanya sisi depan** (wajah + 9 jenis cahaya ukuran 1200 px, gambar tiap indikator diperkecil 800 px),
  sisi kiri & kanan cukup foto wajahnya. Nama indikator & cahaya memakai label Indonesia sendiri; **rekomendasi produk alat tidak
  diambil**. QR sisi lain dari sesi yang sama dikenali *sudah disimpan*. Bila data 3 sisi gagal diambil, hasil tetap tersimpan dengan
  ringkasan sisi QR; hasil seperti ini (dan hasil sebelum Tahap 3) bisa dilengkapi lewat tombol **Lengkapi laporan** dari perangkat
  yang bisa membuka Mark-Vu — customer tidak perlu dicek ulang.
- **Arsip LineVu lapangan** (data lama sebelum 18 Nov 2026) tetap bisa dibuka Admin dari halaman modul.
- Analisis Kulit tidak menambah angka kunjungan/belanja customer.

## 4. Contoh pemeriksaan

1. Masuk sebagai BA → *Analisis Kulit* → *Scan QR* → pratinjau muncul berisi skor dan profil dari alat.
2. Nomor HP customer lama → *Simpan* → hasil terhubung; nama di Data Customer tidak berubah.
3. Nomor HP baru → *Simpan* → customer baru muncul di Data Customer dengan asal bergabung *Analisis Kulit*.
4. Kosongkan nomor HP → *Simpan* → hasil berstatus *Belum terhubung*, tidak tampil di profil siapa pun; *Hubungkan ke customer* →
   hasil pindah ke profil.
5. Pindai QR yang sama dua kali → ditolak, ada tautan ke hasil yang sudah tersimpan.
6. Masuk sebagai BA PDC → buka profil customer tadi → tab *Analisis kulit* menampilkan hasil Mark-Vu (dan LineVu bila ada).
7. Masuk sebagai MR → menu *Analisis Kulit* ada tetapi tanpa tombol *Scan QR*; hasil toko di luar wilayahnya tidak tampil.
8. BA/TL tidak melihat tombol *Hapus*; Admin bisa menghapus (foto ikut terhapus, customer tetap).

## 5. Dampak

- Halaman/menu yang berubah: menu *Analisis Kulit* Retail (daftar, Scan QR, pratinjau, hasil, hubungkan); tab *Analisis kulit*
  profil Data Customer (semua peran, bagian Mark-Vu & LineVu); foto LineVu ikut bisa dibuka semua peran lewat profil.
- Data lama yang perlu disesuaikan (migrasi)? **Ya** — tabel hasil Mark-Vu baru, izin baru (pindai, lihat, hapus); data LineVu
  tidak diubah.
- Perlu diumumkan ke: BA · TL · MR · Tim PDC · Admin
- Baris di [ATURAN-AKSES.md](../ATURAN-AKSES.md) yang diubah: *Analisis Kulit* (Retail), tab *Analisis kulit* profil Data
  Customer, *Analisis Kulit* PDC (lihat).

## 6. Tahapan

| Tahap | Isi | Syarat |
|---|---|---|
| 0 | Perintah cek koneksi `php index.php cron markvu_cek` (hanya mencoba terhubung ke situs Mark-Vu & server foto, tanpa membuka laporan siapa pun), dijalankan sekali lewat Cron cPanel ([OPERASIONAL.md §5](../OPERASIONAL.md)); laptop 24 Des 2026: ketiganya terhubung; **server 24 Des 2026: 8861 & 8871 ditolak, foto terhubung** | — |
| 1 | Modul *Analisis Kulit*: Scan QR / unggah foto QR / tempel tautan, pratinjau, simpan data & tautan, customer otomatis, *Belum terhubung* + hubungkan, tab profil untuk semua peran — dikerjakan dua PR: **1A** (modul, pindai, pratinjau, simpan, daftar, hapus — #154) dan **1B** (tab profil semua peran + *Hubungkan ke customer*) | Laporan diambil tablet BA (hasil Tahap 0) |
| 2 | Dua PR: **2A** foto diunduh server ke folder privat seperti LineVu (saat halaman hasil dibuka + coba ulang lewat cron harian, maks. 5×; migrasi 103) · **2B** *Menunggu data* + *Ambil ulang* (migrasi 104). Arsip LineVu di halaman modul sudah ada sejak 1A | Tahap 1 selesai |
| 3 | Laporan lengkap 3 sisi wajah, dua PR: **3A** pengambilan & penyimpanan (data 3 sisi, foto depan lengkap, kode tiap sisi, *Lengkapi laporan*; migrasi 106 — #161) · **3B** tampilan: ringkasan dari sisi depan, tab per sisi, indikator per kategori, kartu Baumann, foto berkelompok (9 cahaya) | Tahap 2 selesai |

Pertanyaan ke vendor (Umersoft), boleh berjalan bersamaan: apakah ada API resmi untuk mitra, apakah pengambilan laporan seperti ini
diizinkan, dan berapa lama laporan & foto disimpan di server mereka.
