# Lembar keputusan — Revisi UI Pengguna & Role

| | |
|---|---|
| Tanggal | 26 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi |
| Status | Disetujui (dari 11 gambar contoh: daftar desktop & HP, panel ubah, TL tanpa wilayah, kata sandi baru, nonaktifkan, akun ganda, tambah pengguna, tab Role desktop & HP) |
| Berlaku sejak | rilis berikutnya (tanpa migrasi) |
| Mengubah | tampilan `/pengguna` (tab Pengguna & tab Role), warna `role_badge` di semua halaman; endpoint baru `pengguna/pilih_akun` |

## 1. Masalah

Halaman Pengguna & Role berupa satu tabel panjang dengan sakelar aktif, ikon reset di tiap baris, dan modal ubah yang
memuat kolom kata sandi awal. Akun ganda (orang yang sama aktif di dua email) dan Team Leader / BA tanpa wilayah tidak
terlihat, padahal keduanya membuat data yang dilihat tidak jelas. Daftar role berupa kartu terpisah tanpa pengelompokan
per bagian. Ini modul ke-15 seri revisi UI (pertama di 26 Des).

## 2. Pilihan

| Hal | Pilihan | Dipilih |
|---|---|---|
| Kata sandi akun baru | a. dibuat server, tampil sekali · b. tetap diketik Admin | **a** — API tetap menerima `password` bila dikirim (integrasi & uji) |
| Akun ganda | a. nama sama (abaikan huruf besar/kecil & spasi ganda), akun aktif ≥ 2 · b. kolom penanda baru | **a** — tanpa migrasi |
| Peringatan wilayah | a. Team Leader & BA aktif tanpa kota · b. Team Leader saja | **a** — keduanya wajib kota (`Role::MULTI_CITY`) |
| Panel ubah di desktop | a. menempel di kanan daftar (pola LogBook) · b. modal | **a**; di bawah 1280 px laci layar penuh |
| Warna lencana role | a. Retail pink, Primaderma Center mint, Admin gelap · b. navy untuk PDC seperti contoh | **a** — navy bukan warna Prima Field |
| Sakelar aktif di daftar | a. pindah ke panel (*Nonaktifkan akun…* / *Aktifkan kembali*) · b. tetap di baris | **a** |

## 3. Keputusan

> **Pengguna & Role** memakai dua tab bergaris bawah (*Pengguna · N*, *Role · 7*). Tab Pengguna menampilkan peringatan
> yang perlu dirapikan, saringan, lalu daftar per role; klik baris membuka panel ubah. Akun baru tidak lagi memakai kolom
> kata sandi: server membuat kata sandi sementara yang tampil sekali.

Rincian:
- **Peringatan** (kotak peach di atas daftar): *"Akun ganda: NAMA aktif di 2 email"* + *Pilih akun yang dipakai*, dan
  *"N Team Leader tanpa wilayah: NAMA. Tidak jelas toko mana yang boleh dilihat."* + *Atur wilayah* (membuka panel akun
  pertama). Logika di `User_directory` (tanpa database).
- **Saringan** di peramban: cari nama/email, bagian *Semua · Retail · Primaderma Center* (HP: *PDC*), status *Semua ·
  Aktif · Nonaktif* (HP: pilihan). Admin termasuk bagian *Semua bagian*, jadi tidak muncul saat bagian Retail/PDC dipilih.
- **Daftar**: kelompok per role (*Manager Retail → Team Leader → BA → Supervisor PDC → Admin PDC → BA PDC → Admin*, role
  buatan Admin di belakang) dengan jumlah dan bagian. Kolom *Pengguna* (avatar, nama, lencana *Akun ganda*, email) · *Role*
  · *Wilayah* (*Semua wilayah*, kota, atau *Belum diatur*) · *Status*. Di HP: kartu per role. Ringkasan
  *"N pengguna · N aktif · N nonaktif"*.
- **Panel ubah**: avatar, nama, *Aktif · dibuat 2 Des 2026*. Isian *Nama*, *Email (untuk login)*, *Role* (keterangan role +
  *N permission*), *Wilayah* berupa chip kota — TL/BA boleh banyak kota (wajib, peringatan bila kosong), role lain satu
  pilihan dengan *Semua wilayah*. *Pengecualian permission*: *"Tidak ada. Mengikuti role X."* + *Tambah pengecualian*
  (ke halaman Permission). **Keamanan akun**: *Reset kata sandi…*, *Reset PIN TTD…* (bila PIN sudah dibuat), *Nonaktifkan
  akun…* (merah; tidak untuk akun sendiri) atau *Aktifkan kembali*. Tombol simpan bertuliskan *Tidak ada perubahan* sampai
  ada isian yang berubah; *Kurang: …* di kiri bila isian wajib kosong.
- **Tambah pengguna**: *Nama lengkap* (SESUAI KTP), *Email* (*Satu email untuk satu orang.*), *Role*, wilayah sesuai role;
  catatan bahwa kata sandi sementara muncul sekali. *Buat akun* aktif setelah lengkap.
- **Kata sandi baru siap** (akun baru & reset): kata sandi + *Salin*, *hanya tampil sekali*, *kirim langsung ke X secara
  pribadi*, *wajib diganti saat pertama masuk*. Akun baru: daftar dimuat ulang setelah dialog ditutup.
- **Nonaktifkan NAMA?**: tidak bisa login, data tetap tersimpan, bisa diaktifkan lagi. Bila BA masih punya follow up WA
  terbuka (direncanakan/terkirim/dibalas), muncul peringatan *"N follow up WA … perlu dipindahkan ke BA lain di menu Follow up"*.
- **Akun ganda**: dialog *"NAMA punya 2 akun aktif"* dengan kartu pilihan (email, tanggal dibuat, role). *Pakai akun ini*
  → akun lain bernama sama dinonaktifkan (`pengguna/pilih_akun`); akun Admin yang sedang dipakai tidak bisa dinonaktifkan.
- **Tab Role**: dikelompokkan *Retail · Primaderma Center · Semua bagian*; kolom *Role · Tugas · Pengguna · Permission*.
  *N pengguna* membuka tab Pengguna tersaring role itu (`?role=`), *N permission* membuka halaman Permission. Di HP: kartu.
- Tetap: breadcrumbs *Akun & Akses › Pengguna & Role*, tombol *Kembali*, warna Prima Field, aturan server
  (`save_account`, `change_status`, reset kata sandi & PIN), izin `akses.users`.

## 4. Akibat

- Tanpa migrasi. Endpoint baru `pengguna/pilih_akun`; `pengguna/simpan` membuat kata sandi acak bila akun baru dikirim tanpa
  kata sandi; `pengguna/reset_password` menambah `sandi` & `nama` di respons (`notice` tetap untuk pemanggil lain).
- Lencana role di halaman Permission ikut berwarna baru.
- Uji: suite baru `pengguna-ui` + unit `user_directory`; disesuaikan `ba-multi-kota`, `tl-multi-kota`, `ui-ux`, `ttd-link`,
  `wilayah-dashboard-ba`, `tabel-responsif`.
