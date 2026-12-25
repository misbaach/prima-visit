# Lembar keputusan — Revisi UI Login

| | |
|---|---|
| Tanggal | 25 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi |
| Status | Disetujui (dari 6 gambar contoh: HP & desktop — masuk, salah kata sandi, dikunci, buat kata sandi baru) |
| Berlaku sejak | rilis berikutnya (tanpa migrasi) |
| Mengubah | tampilan `/login` dan halaman wajib ganti kata sandi (`/akun/password` saat `users.wajib_ganti_sandi = 1`); batas kunci & aturan kata sandi tetap |

## 1. Masalah

Halaman masuk hanya berisi form di latar abu, tanpa identitas visual. Salah kata sandi hanya memberi "Email atau kata sandi salah."
tanpa tahu sisa percobaan, dan setelah 5 kali salah pengguna dilempar ke halaman error 429 terpisah. Akun baru atau yang direset Admin
langsung dibawa ke halaman *Ganti Password* biasa di dalam aplikasi (sidebar, kartu samping, isian "Kata sandi saat ini"), padahal
pengguna baru saja mengetik kata sandi sementara itu.

## 2. Pilihan

| Hal | Pilihan | Dipilih |
|---|---|---|
| Batas kunci | a. tetap 5 kali salah per 15 menit · b. 3 kali seperti contoh | **a** |
| Aturan kata sandi | a. tetap huruf besar + huruf kecil + angka · b. dilonggarkan jadi huruf + angka seperti contoh | **a** |
| Isian kata sandi lama saat wajib ganti | a. dihapus bila sesi ini baru saja masuk dengan kata sandi sementara · b. tetap diminta | **a** |

## 3. Keputusan

> **Login** memakai kerangka baru: ilustrasi (serum, tube, jar, daun) di atas dengan kartu putih bersudut membulat di HP/tablet, dan
> panel kiri merah muda + tagline di desktop. Salah kata sandi menyebut **sisa percobaan**; akun yang dikunci tetap di form dengan
> **hitung mundur**. Wajib ganti kata sandi menjadi halaman **Buat kata sandi baru** di kerangka yang sama, tanpa sidebar.

Rincian:
- **Kerangka** (`views/auth/_kerangka.php`): logo "PF" + *Prima Field / by Primaderma*, ilustrasi SVG orisinal
  (`views/auth/_ilustrasi.php`), kaki "© Primaderma · Khusus karyawan". Desktop (≥ 1024px): panel kiri setengah layar dengan tagline
  **"Catat setiap konsultasi, rawat setiap pelanggan."**; form di
  tengah panel kanan.
- **Masuk**: judul "Masuk ke Prima Field" (tanpa subjudul), email (`nama@unitedfarmatic.com`), kata sandi
  dengan tombol **Lihat / Sembunyikan** menempel di kanan, centang **Ingat saya selama 30 hari** (tanpa
  teks bantuan), tombol besar **Masuk**. Masuk cepat (hanya development) & catatan HTTPS tetap.
- **Salah kata sandi**: kotak merah muda "**Email atau kata sandi salah.** n percobaan lagi sebelum akun dikunci 15 menit. Kalau lupa,
  minta Admin mereset kata sandi Anda." Email tetap terisi, isian kata sandi bergaris merah (`aria-invalid`) dan langsung difokus.
  Email yang tidak terdaftar mendapat pesan & hitungan yang sama (tidak membocorkan akun). Akun nonaktif: pesannya sendiri.
- **Dikunci**: percobaan salah ke-5 langsung mengunci. Form tetap tampil (status HTTP 429 + `Retry-After` tetap dikirim) dengan kotak
  gelap "**Akun dikunci sementara** karena 5 kali salah. Coba lagi dalam **mm:ss**, atau minta Admin mereset kata sandi." dan tombol
  abu **Terkunci · coba lagi mm:ss** yang menghitung mundur; habis → "Waktu tunggu selesai. Silakan masuk lagi." dan tombol Masuk aktif.
  Kunci per jaringan (30 percobaan per IP): "**Masuk dikunci sementara** karena terlalu banyak percobaan dari jaringan ini."
  Pembaca layar mendengar sisa waktu dalam menit, bukan tiap detik.
- **Reset kata sandi oleh Admin** sekaligus menghapus catatan gagal email itu, jadi akun yang terkunci bisa langsung masuk dengan kata
  sandi baru dari Admin.
- **Buat kata sandi baru** (`views/auth/sandi_baru.php`, wajib ganti): pil hijau "✓ Berhasil masuk sebagai NAMA", judul, "Kata sandi
  dari Admin hanya sementara. Ganti dulu sebelum lanjut.", *Kata sandi baru* (dengan Lihat) dan *Ulangi kata sandi baru*, kotak syarat
  yang tercentang langsung saat mengetik: Minimal 8 karakter · Ada huruf besar, huruf kecil & angka · Berbeda dari kata sandi sementara
  · Kedua isian sama, tombol **Simpan & masuk**, tautan "Bukan akun Anda? Keluar". Isian *Kata sandi sementara* hanya muncul bila sesi
  ini tidak baru saja masuk lewat form (mis. masuk lewat "Ingat saya", atau lebih dari 1 jam); tanpa isian itu, syarat "berbeda dari
  kata sandi sementara" tidak ditampilkan (tak bisa dicentang tanpa pembanding) dan server yang menolak saat disimpan dengan pesan
  "Buat kata sandi yang berbeda dari kata sandi saat ini." Pengecekan langsung ke server sengaja tidak dibuat agar tidak menjadi celah
  menebak kata sandi.
- **Ganti Password** dari menu Akun (bukan wajib) tetap seperti sebelumnya, tanpa kotak peringatan wajib ganti.
- Tetap: 5 kali salah per email / 30 per IP dalam 15 menit, aturan `Password_model::RULES`, tolak kata sandi mudah ditebak, token
  "Ingat saya" 30 hari, sesi perangkat lain keluar setelah ganti kata sandi.

## 4. Akibat

- Tanpa migrasi. Kode: `Auth::login` + `_failed_state`, `Auth::_sign_in` (menandai sesi `sandi_sementara` bila masuk lewat form),
  `Login_model` (sisa percobaan, sebab kunci, kunci pada percobaan ke-5), `Password_model::change_own` (boleh tanpa sandi lama bila
  sudah terbukti, tolak kata sandi yang sama) & `reset` (buka kunci), `Akun::password` / `simpan_password`; view `auth/_kerangka.php`,
  `auth/_ilustrasi.php`, `auth/_lihat_sandi.php`, `auth/login.php`, `auth/sandi_baru.php`; JS `assets/js/login.js`,
  `assets/js/sandi-baru.js` (halaman wajib ganti tidak memuat app.js).
- Halaman error 429 (`error_page_helper`) tetap ada, tetapi login tidak lagi memakainya.
- Uji: `tools/tests/e2e/login.js` (baru). Disesuaikan: `security` (teks kunci, AJAX di halaman wajib ganti), `halaman-error`
  (429 kini di form Masuk).
