# PRD — Project Requirements Document

## 1. Overview

**Latar Belakang**
Selama ini pencatatan kunjungan harian Beauty Advisor (BA) ke toko dan interaksi dengan customer biasanya hanya dicatat di kertas, chat, atau file terpisah. Akibatnya riwayat kerja sulit dilihat kembali, data penjualan dan pemakaian sample tidak tercatat rapi, dan tidak ada cara yang konsisten bagi Team Leader untuk memastikan kualitas data yang diinput.

**Masalah yang Diselesaikan**
- Riwayat kunjungan dan interaksi customer tidak terekam dalam satu sistem.
- Stok sample/tester tidak terkontrol karena pemakaian tidak otomatis mengurangi stok.
- Team Leader tidak punya cara baku untuk memeriksa dan memvalidasi data dari BA.
- Hak akses pengguna tidak teratur — semua orang cenderung bisa melihat/mengubah data yang bukan wewenangnya.
- Data mudah hilang karena tidak tersimpan di sistem yang aman.

**Tujuan Utama**
1. Menyediakan satu sistem terpusat untuk mencatat kunjungan dan LogBook customer oleh Beauty Advisor.
2. Mengurangi pekerjaan manual: stok sample berkurang otomatis saat LogBook disimpan.
3. Memberi Team Leader alur validasi kualitas data yang jelas beserta jejak auditnya.
4. Memberi Admin kendali penuh atas data master, akun, dan hak akses (permission).
5. Memastikan data tidak hilang dan riwayat kerja bisa dilihat kembali kapan saja.

**Pengguna Utama**
| Role | Peran Singkat |
|---|---|
| Beauty Advisor (BA) | Menjalankan kunjungan harian dan mengisi LogBook customer |
| Team Leader | Mengatur jadwal tim serta memvalidasi kualitas LogBook |
| Admin | Mengelola data master, akun, dan permission |

---

## 2. Requirements

**Kebutuhan Fungsional**
1. Sistem memiliki 3 role bawaan: Beauty Advisor, Team Leader, dan Admin, dengan hak akses berbeda.
2. Admin dapat mengatur data master: kota, retailer, toko, produk (jual/tester/sample), dan Beauty Advisor.
3. Sistem dapat menampilkan jadwal kunjungan hari ini per BA dan mengizinkan BA memulai (check-in) serta mengakhiri (check-out) kunjungan.
4. BA hanya bisa menginput LogBook ketika status kunjungan sedang berjalan.
5. Setiap entri LogBook merekam data customer, topik edukasi, produk demo dan/atau produk yang dibeli, serta follow-up opsional.
6. Nomor HP customer yang pernah diinput akan otomatis memunculkan data customer lama.
7. Item bertipe Sample otomatis mengurangi stok sachet saat LogBook disimpan, dengan peringatan bila stok ≤ 5 atau tidak mencukupi.
8. Team Leader dapat membuat jadwal manual maupun rotasi otomatis, serta menandai hari libur.
9. Team Leader dapat menyetujui atau menolak entri LogBook; penolakan wajib disertai alasan.
10. Sistem mencatat siapa yang memvalidasi dan kapan waktunya (jejak audit).
11. Kunjungan yang belum di-check-out otomatis ditutup oleh sistem keesokan harinya.
12. Admin dapat mengubah permission per role maupun per akun, dan pengguna dapat mengganti password sendiri.
13. Semua kunjungan, LogBook, dan laporan penjualan dapat dicari serta difilter berdasarkan tanggal, toko, atau BA.

**Kebutuhan Non-Fungsional**
- **Kemudahan pakai:** alur BA maksimal 3 langkah utama (check-in → isi LogBook → check-out); dapat dipakai dari HP di toko.
- **Keamanan data:** data tersimpan di database terpusat, akses dibatasi permission, kata sandi disimpan terenkripsi.
- **Keandalan:** proses pemotongan stok dan penutupan kunjungan otomatis berjalan konsisten; setiap perubahan tercatat.
- **Kecepatan:** halaman jadwal dan LogBook tampil dalam hitungan detik pada koneksi seluler biasa.
- **Jejak audit:** setiap entri LogBook menyimpan waktu dibuat, status validasi, dan identitas validator.
- **Ketersediaan:** sistem dapat diakses pukul kerja operasional toko, 7 hari seminggu.

**Asumsi & Batasan**
- Satu BA hanya mendapat satu toko per hari, dan toko tersebut harus berada di kota yang sama dengan BA.
- Aplikasi berbentuk web (dapat dibuka di HP maupun laptop), tidak ada aplikasi mobile native.
- Data absensi eksternal hanya diinput manual sebagai kolom opsional (tidak ada integrasi mesin absen).
- Database menggunakan MySQL.

---

## 3. Core Features

Fitur di bawah ini mengikuti kerangka fitur (roadmap) yang sudah disetujui, disusun per fase.

### Fase 1 — Pencatatan Kunjungan & LogBook
**1.1 Kunjungan Hari Ini** `prioritas: tinggi`
Halaman utama Beauty Advisor untuk melihat jadwal hari ini dan memulai serta mengakhiri kunjungan ke toko.
- **Jadwal Hari Ini** — Menampilkan daftar toko dan jadwal kunjungan Beauty Advisor hari ini.
- **Mulai Kunjungan** — Tombol check-in yang mencatat waktu mulai kunjungan secara otomatis.
- **Jam Absen Eksternal** — Kolom opsional untuk memasukkan jam absen dari sistem absensi luar.
- **Selesai Kunjungan** — Tombol check-out yang menutup sesi kunjungan dan mencatat waktu selesai.
- **Status Kunjungan** — Penanda jelas apakah kunjungan belum mulai, sedang berjalan, atau sudah selesai.

**1.2 LogBook Customer** `prioritas: tinggi`
Tempat Beauty Advisor mencatat setiap interaksi dengan customer beserta edukasi dan produk yang diberikan.
- **Data Customer** — Isi nama, nomor HP, kota, dan jam kunjungan customer.
- **Topik Edukasi** — Catat topik edukasi yang disampaikan ke customer.
- **Produk Demo & Pembelian** — Tambahkan produk tester/sample yang diberikan dan produk yang dibeli customer.
- **Rencana Follow-up** — Isi tanggal dan catatan follow-up lanjutan secara opsional.
- **Riwayat Customer** — Data customer lama muncul otomatis saat nomor HP diketik ulang.

### Fase 2 — Kontrol Stok & Jadwal Tim
**2.1 Stok Sample Otomatis** `prioritas: tinggi`
Stok sample sachet berkurang sendiri setiap kali LogBook disimpan, lengkap dengan peringatan bila menipis.
- **Potong Stok Otomatis** — Stok sachet langsung berkurang begitu LogBook dengan item Sample disimpan.
- **Peringatan Stok Menipis** — Muncul tanda peringatan saat stok tinggal 5 atau tidak mencukupi.
- **Daftar Stok Sample** — Lihat sisa stok sample per produk dalam satu halaman ringkas.

**2.2 Jadwal Kunjungan Tim** `prioritas: sedang`
Team Leader menyusun dan mengatur jadwal kunjungan seluruh Beauty Advisor.
- **Buat Jadwal Manual** — Susun jadwal kunjungan per Beauty Advisor satu per satu.
- **Rotasi Otomatis** — Buat jadwal bergilir otomatis antar Beauty Advisor dan toko.
- **Pilih Hari Libur** — Tandai hari yang dilewati agar tidak dijadwalkan kunjungan.
- **Lihat Jadwal Tim** — Tampilan jadwal seluruh anggota tim dalam satu layar.

### Fase 3 — Validasi & Pelaporan
**3.1 Validasi LogBook** `prioritas: tinggi`
Team Leader memeriksa mutu setiap catatan LogBook dan memutuskan apakah sudah memenuhi standar.
- **Daftar Menunggu Validasi** — Kumpulan entri LogBook berstatus pending dengan filter tanggal, toko, dan BA.
- **Setujui Entri** — Tandai entri sebagai valid tanpa perlu mengisi alasan.
- **Tolak dengan Alasan** — Tolak entri tidak valid dengan wajib mengisi alasan penolakan.
- **Riwayat Validasi** — Jejak siapa yang memvalidasi dan kapan waktunya.

**3.2 Riwayat & Laporan** `prioritas: sedang`
Semua kunjungan dan catatan tersimpan rapi sehingga riwayat kerja dan hasil penjualan mudah dilihat kembali.
- **Riwayat Kunjungan** — Daftar kunjungan lampau milik setiap Beauty Advisor.
- **Riwayat LogBook** — Semua catatan customer yang pernah diinput, tersusun per waktu.
- **Laporan Penjualan** — Rekap produk yang dibeli customer dan sample yang terpakai.
- **Pencarian & Filter** — Cari data berdasarkan tanggal, toko, atau Beauty Advisor.

### Fase 4 — Data Master & Hak Akses
**4.1 Data Master** `prioritas: sedang`
Admin mengelola data dasar kota, retailer, toko, produk, dan Beauty Advisor yang dipakai seluruh sistem.
- **Data Kota & Retailer** — Kelola daftar kota dan retailer tempat toko berada.
- **Data Toko** — Kelola daftar toko beserta kotanya masing-masing.
- **Data Produk** — Kelola produk jual, tester, dan sample beserta stoknya.
- **Data Beauty Advisor** — Kelola daftar Beauty Advisor yang bertugas.

**4.2 Akun & Hak Akses** `prioritas: tinggi`
Admin mengatur siapa yang boleh masuk dan fitur apa saja yang bisa dipakai tiap pengguna.
- **Masuk Akun** — Pengguna masuk dengan akunnya masing-masing sesuai role.
- **Kelola Pengguna & Role** — Tambah, ubah, dan atur role Beauty Advisor, Team Leader, atau Admin.
- **Atur Permission** — Admin menentukan fitur mana yang boleh diakses tiap role atau akun.
- **Ganti Password** — Pengguna dapat mengganti kata sandi akunnya sendiri.

---

## 4. User Flow

### A. Alur Harian Beauty Advisor
1. **Masuk aplikasi** dengan akun BA masing-masing.
2. **Buka halaman "Kunjungan Hari Ini"** — sistem menampilkan toko yang harus dikunjungi hari ini beserta statusnya.
3. **Klik "Mulai Kunjungan"** — sistem mencatat jam check-in. BA boleh mengisi jam absen eksternal bila perlu.
4. **Isi LogBook per customer** — masukkan nama, nomor HP (data lama muncul otomatis), kota, dan jam kunjungan.
5. **Catat topik edukasi**, lalu **tambahkan produk demo (tester/sample)** dan/atau **produk yang dibeli**.
6. **Simpan entri** — bila ada item Sample, stok sachet langsung berkurang. Jika stok ≤ 5, sistem menampilkan peringatan.
7. **Ulangi langkah 4–6** untuk setiap customer berikutnya.
8. **Isi follow-up (opsional)** — tanggal dan catatan.
9. **Klik "Selesai Kunjungan"** — sistem mencatat jam check-out dan menutup sesi.
10. Jika BA lupa menutup kunjungan, **sistem otomatis menutupnya keesokan hari**.

### B. Alur Team Leader
1. **Masuk aplikasi** dengan akun Team Leader.
2. **Susun jadwal tim** — buat jadwal manual per BA atau pakai rotasi otomatis, dan tandai hari libur.
3. **Buka "Daftar Menunggu Validasi"** — filter entri LogBook berdasarkan tanggal, toko, atau BA.
4. **Periksa tiap entri** — cek kelengkapan data customer, edukasi, dan produk.
5. **Setujui entri** bila sudah memenuhi standar, atau **tolak dengan alasan wajib** bila tidak.
6. **Lihat riwayat validasi** untuk mengetahui siapa memvalidasi apa dan kapan.
7. Bila perlu, Team Leader juga **menginput produk jual, tester, dan sample** serta **mengatur jadwal BA** sesuai kewenangan yang diberikan Admin.

### C. Alur Admin
1. **Masuk aplikasi** dengan akun Admin.
2. **Atur data master** — kota, retailer, toko, produk (jual/tester/sample) beserta stok, dan data Beauty Advisor.
3. **Buat akun pengguna** dan tetapkan rolenya (BA, Team Leader, Admin).
4. **Atur permission** — tentukan fitur mana yang boleh diakses tiap role, atau beri pengecualian khusus untuk akun tertentu.
5. **Pantau laporan** penjualan dan pemakaian sample bila diperlukan.
6. Pengguna lain dapat **mengganti password** masing-masing kapan saja.

---

## 5. Architecture

**Gambaran Sistem**
Aplikasi berbentuk web yang bisa dibuka dari HP maupun laptop. Tiga jenis pengguna mengakses satu aplikasi yang sama, tetapi menu dan tombol yang muncul menyesuaikan hak akses mereka. Semua data tersimpan di satu database MySQL terpusat, sehingga tidak ada lagi data yang tercecer atau hilang.

Alur sederhananya:
- **Lapisan tampilan** — halaman web yang dilihat BA, Team Leader, dan Admin.
- **Lapisan aturan bisnis** — memeriksa permission, menghitung pemotongan stok sample, menentukan status kunjungan, dan mencatat validasi.
- **Lapisan data** — menyimpan kota, retailer, toko, produk, stok, jadwal, kunjungan, LogBook, dan riwayat validasi.
- **Proses latar** — tugas terjadwal harian yang otomatis menutup kunjungan yang belum di-check-out.

```mermaid
flowchart TD
    BA["Beauty Advisor<br/>HP / Browser"] --> APP
    TL["Team Leader<br/>Laptop / Browser"] --> APP
    AD["Admin<br/>Laptop / Browser"] --> APP
    APP["Aplikasi Web (CodeIgniter 3)<br/>PHP + Bootstrap 5"] --> AUTH["Autentikasi & Permission<br/>Library Session CI3 + tabel permission"]
    APP --> API["Aturan Bisnis<br/>Controller & Model CI3"]
    API --> ORM["Akses Data<br/>Query Builder / Active Record CI3"]
    ORM --> DB[("Database MySQL")]
    CRON["Tugas Harian Otomatis<br/>tutup kunjungan & cek stok"] --> DB
    API --> CRON
```

**Alur Utama Sistem (Check-in sampai Validasi)**

```mermaid
sequenceDiagram
    participant BA as Beauty Advisor
    participant TL as Team Leader
    participant S as Sistem
    participant DB as Database MySQL

    BA->>S: Klik Mulai Kunjungan
    S->>DB: Simpan jadwal, toko, dan waktu check-in
    S-->>BA: Status kunjungan berjalan
    BA->>S: Simpan LogBook customer
    S->>DB: Simpan data customer, topik edukasi, follow-up
    S->>DB: Simpan produk demo dan produk dibeli
    S->>DB: Kurangi stok sample otomatis
    S-->>BA: Peringatan bila stok kurang dari atau sama dengan 5
    BA->>S: Klik Selesai Kunjungan
    S->>DB: Simpan waktu check-out dan tutup sesi
    Note over S,DB: Kunjungan yang belum ditutup akan ditutup otomatis keesokan hari
    TL->>S: Buka daftar menunggu validasi
    alt Data memenuhi standar
        TL->>S: Setujui entri
    else Data tidak memenuhi standar
        TL->>S: Tolak entri dan isi alasan
    end
    S->>DB: Simpan keputusan, validator, dan waktu validasi
    S-->>TL: Riwayat validasi diperbarui
```

**Catatan Penting**
- Penentuan menu dan tombol memakai daftar permission yang dikelola Admin, bukan sekadar nama role, sehingga pengecualian per akun tetap bisa dilakukan.
- Pemotongan stok sample dilakukan dalam satu proses yang sama dengan penyimpanan LogBook, agar stok tidak pernah terlewat.

---

## 6. Database Schema

Berikut tabel-tabel utama yang dibutuhkan beserta field pentingnya.

**1. `users` — akun pengguna**
| Field | Tipe | Kegunaan |
|---|---|---|
| id | BIGINT (PK) | Identitas unik pengguna |
| nama_lengkap | VARCHAR(100) | Nama pengguna |
| email | VARCHAR(150), unik | Untuk login |
| kata_sandi | VARCHAR(255) | Kata sandi terenkripsi |
| role_id | BIGINT (FK) | Role pengguna |
| status_aktif | BOOLEAN | Menandai akun aktif/nonaktif |
| dibuat_pada | TIMESTAMP | Waktu akun dibuat |

**2. `roles` — daftar role**
| Field | Tipe | Kegunaan |
|---|---|---|
| id | BIGINT (PK) | Identitas role |
| nama_role | VARCHAR(50) | Beauty Advisor / Team Leader / Admin |
| deskripsi | VARCHAR(255) | Penjelasan singkat role |

**3. `permissions` — daftar fitur yang bisa diatur**
| Field | Tipe | Kegunaan |
|---|---|---|
| id | BIGINT (PK) | Identitas permission |
| kode_fitur | VARCHAR(100) | Kode unik fitur, mis. `logbook.create` |
| nama_fitur | VARCHAR(150) | Nama fitur yang mudah dibaca |
| modul | VARCHAR(100) | Kelompok fitur, mis. Kunjungan, Laporan |

**4. `role_permissions` — permission per role**
| Field | Tipe | Kegunaan |
|---|---|---|
| id | BIGINT (PK) | Identitas baris |
| role_id | BIGINT (FK) | Role yang diatur |
| permission_id | BIGINT (FK) | Fitur yang diizinkan |

**5. `user_permissions` — pengecualian permission per akun**
| Field | Tipe | Kegunaan |
|---|---|---|
| id | BIGINT (PK) | Identitas baris |
| user_id | BIGINT (FK) | Akun yang diberi pengecualian |
| permission_id | BIGINT (FK) | Fitur yang diizinkan/dicabut |
| boleh_akses | BOOLEAN | true = diberi, false = dicabut |

**6. `cities` — data kota**
| Field | Tipe | Kegunaan |
|---|---|---|
| id | BIGINT (PK) | Identitas kota |
| nama_kota | VARCHAR(100) | Nama kota |
| kode_kota | VARCHAR(20) | Kode pendek kota |

**7. `retailers` — data retailer**
| Field | Tipe | Kegunaan |
|---|---|---|
| id | BIGINT (PK) | Identitas retailer |
| nama_retailer | VARCHAR(100) | Nama retailer |
| status_aktif | BOOLEAN | Menandai retailer masih dipakai |

**8. `stores` — data toko**
| Field | Tipe | Kegunaan |
|---|---|---|
| id | BIGINT (PK) | Identitas toko |
| nama_toko | VARCHAR(150) | Nama toko |
| kota_id | BIGINT (FK) | Kota lokasi toko |
| retailer_id | BIGINT (FK) | Retailer pemilik toko |
| alamat | TEXT | Alamat lengkap |
| status_aktif | BOOLEAN | Menandai toko masih dipakai |

**9. `products` — data produk**
| Field | Tipe | Kegunaan |
|---|---|---|
| id | BIGINT (PK) | Identitas produk |
| nama_produk | VARCHAR(150) | Nama produk |
| jenis | ENUM | Jual / Tester / Sample |
| satuan | VARCHAR(20) | Satuan, mis. sachet/pcs |
| stok_saat_ini | INT | Jumlah stok terkini |
| batas_stok_minimum | INT | Ambang peringatan, default 5 |
| status_aktif | BOOLEAN | Menandai produk masih dipakai |

**10. `stock_movements` — riwayat keluar-masuk stok**
| Field | Tipe | Kegunaan |
|---|---|---|
| id | BIGINT (PK) | Identitas pergerakan stok |
| produk_id | BIGINT (FK) | Produk yang bergerak |
| jenis_pergerakan | ENUM | Masuk / Keluar |
| jumlah | INT | Banyaknya unit |
| sumber | ENUM | LogBook / Penambahan Manual / Penyesuaian |
| referensi_id | BIGINT | ID LogBook atau dokumen terkait |
| dicatat_oleh | BIGINT (FK) | Pengguna yang mencatat |
| waktu | TIMESTAMP | Waktu pergerakan |

**11. `schedules` — jadwal kunjungan**
| Field | Tipe | Kegunaan |
|---|---|---|
| id | BIGINT (PK) | Identitas jadwal |
| ba_id | BIGINT (FK ke users) | Beauty Advisor yang bertugas |
| store_id | BIGINT (FK) | Toko tujuan kunjungan |
| tanggal | DATE | Tanggal kunjungan |
| jenis_jadwal | ENUM | Manual / Rotasi Otomatis |
| dibuat_oleh | BIGINT (FK ke users) | Team Leader/Admin pembuat jadwal |
| status | ENUM | Terjadwal / Selesai / Dibatalkan |

**12. `holidays` — hari libur tim**
| Field | Tipe | Kegunaan |
|---|---|---|
| id | BIGINT (PK) | Identitas hari libur |
| tanggal | DATE | Tanggal yang dilewati |
| keterangan | VARCHAR(150) | Alasan, mis. libur nasional |

**13. `visits` — sesi kunjungan**
| Field | Tipe | Kegunaan |
|---|---|---|
| id | BIGINT (PK) | Identitas kunjungan |
| schedule_id | BIGINT (FK) | Jadwal yang dijalankan |
| ba_id | BIGINT (FK ke users) | BA pelaksana |
| store_id | BIGINT (FK) | Toko yang dikunjungi |
| waktu_check_in | TIMESTAMP | Waktu mulai kunjungan |
| waktu_check_out | TIMESTAMP | Waktu selesai kunjungan |
| jam_absen_eksternal | TIME | Jam absen dari sistem luar, opsional |
| status | ENUM | Belum Mulai / Berjalan / Selesai / Ditutup Otomatis |

**14. `customers` — data customer untuk pencarian riwayat**
| Field | Tipe | Kegunaan |
|---|---|---|
| id | BIGINT (PK) | Identitas customer |
| nama_customer | VARCHAR(150) | Nama customer |
| no_hp | VARCHAR(25), indeks | Kunci pencarian data lama |
| kota_id | BIGINT (FK) | Kota customer |
| dibuat_pada | TIMESTAMP | Waktu pertama kali tercatat |

**15. `logbooks` — catatan interaksi per customer**
| Field | Tipe | Kegunaan |
|---|---|---|
| id | BIGINT (PK) | Identitas entri LogBook |
| visit_id | BIGINT (FK) | Kunjungan tempat entri dibuat |
| customer_id | BIGINT (FK) | Customer terkait |
| nama_customer | VARCHAR(150) | Nama saat kunjungan berlangsung |
| no_hp | VARCHAR(25) | Nomor HP customer |
| kota_id | BIGINT (FK) | Kota customer |
| jam_kunjungan | TIME | Jam interaksi dengan customer |
| topik_edukasi | TEXT | Materi edukasi yang disampaikan |
| tanggal_follow_up | DATE | Rencana follow-up, opsional |
| catatan_follow_up | TEXT | Catatan follow-up, opsional |
| status_validasi | ENUM | Pending / Valid / Ditolak |
| dibuat_pada | TIMESTAMP | Waktu entri disimpan |

**16. `logbook_items` — produk pada tiap entri LogBook**
| Field | Tipe | Kegunaan |
|---|---|---|
| id | BIGINT (PK) | Identitas baris |
| logbook_id | BIGINT (FK) | Entri LogBook terkait |
| produk_id | BIGINT (FK) | Produk yang diberikan/dibeli |
| jenis_item | ENUM | Tester / Sample / Purchase |
| jumlah | INT | Jumlah unit |

**17. `logbook_validations` — riwayat validasi Team Leader**
| Field | Tipe | Kegunaan |
|---|---|---|
| id | BIGINT (PK) | Identitas validasi |
| logbook_id | BIGINT (FK) | Entri yang divalidasi |
| validator_id | BIGINT (FK ke users) | Team Leader yang memvalidasi |
| keputusan | ENUM | Valid / Ditolak |
| alasan_penolakan | TEXT | Wajib diisi bila ditolak |
| waktu_validasi | TIMESTAMP | Waktu keputusan dibuat |

**Hubungan Antar Tabel**

```mermaid
erDiagram
    roles ||--o{ users : "dimiliki oleh"
    roles ||--o{ role_permissions : "punya aturan"
    permissions ||--o{ role_permissions : "dipakai di"
    users ||--o{ user_permissions : "pengecualian"
    permissions ||--o{ user_permissions : "berlaku untuk"

    cities ||--o{ stores : "lokasi"
    retailers ||--o{ stores : "menaungi"
    cities ||--o{ customers : "domisili"

    users ||--o{ schedules : "BA bertugas"
    stores ||--o{ schedules : "tujuan"
    schedules ||--o{ visits : "dijalankan sebagai"
    users ||--o{ visits : "melakukan"
    stores ||--o{ visits : "dikunjungi"

    visits ||--o{ logbooks : "berisi"
    customers ||--o{ logbooks : "tercatat pada"
    cities ||--o{ logbooks : "kota entri"
    logbooks ||--o{ logbook_items : "memuat produk"
    products ||--o{ logbook_items : "digunakan di"
    products ||--o{ stock_movements : "mengalami"
    logbooks ||--o{ logbook_validations : "dinilai lewat"
    users ||--o{ logbook_validations : "validator"
```

---

## 7. Tech Stack

Tech stack ditetapkan memakai **CodeIgniter 3 (PHP)** di sisi server, dengan database MySQL. Aplikasi tetap berupa web responsif yang bisa dibuka dari HP maupun laptop.

| Lapisan | Teknologi | Alasan Singkat |
|---|---|---|
| Bahasa & Framework | **CodeIgniter 3 (PHP 7.4 – 8.1)** | Kerangka PHP yang ringan dan sudah dikenal, cocok untuk aplikasi internal dengan struktur MVC sederhana |
| Frontend / View | **View PHP CodeIgniter + Bootstrap 5** | Halaman dirender dari sisi server, ringan diakses dari HP, tidak perlu build tool terpisah |
| Interaksi Halaman | **jQuery (atau JS vanilla) + AJAX ke controller CI3** | Menangani pencarian customer, pemilihan produk, dan validasi form tanpa memuat ulang halaman |
| Backend | **Controller & Model CodeIgniter 3** | Aturan bisnis (permission, potong stok, status kunjungan, validasi) berada di controller/model, bukan di view |
| Autentikasi & Permission | **Library Session CI3 untuk login + tabel `roles`, `permissions`, `role_permissions`, `user_permissions`** | Sesi login aman dan permission tetap dapat diubah Admin lewat database tanpa ubah kode |
| Akses Data | **Query Builder / Active Record CI3 + transaksi database** | Menjaga pemotongan stok sample dan penyimpanan LogBook berjalan dalam satu transaksi |
| Database | **MySQL** | Sesuai permintaan; andal untuk data transaksional seperti LogBook dan stok |
| Tugas Terjadwal | **Cron job memanggil controller CLI CodeIgniter** (`php index.php cron tutup_kunjungan`) | Menutup kunjungan otomatis dan memeriksa stok menipis setiap hari |
| Deployment | **VPS atau shared hosting ber-PHP (Apache/Nginx)**, dengan MySQL terkelola | CodeIgniter 3 mudah dipasang di hosting PHP biasa; tidak memerlukan layanan khusus |
| Laporan & Ekspor | **Ekspor CSV/Excel lewat library PHP (mis. PhpSpreadsheet) atau CSV bawaan** | Team Leader dan Admin bisa mengunduh rekap penjualan serta pemakaian sample |

**Pertimbangan Tambahan**
- Struktur kode mengikuti pola MVC CodeIgniter 3: `application/controllers`, `models`, `views`, dengan helper dan library untuk permission serta pemotongan stok.
- Struktur database pada bagian 6 tetap dipakai apa adanya, dengan nama tabel disesuaikan konvensi CI3 bila perlu.
- Tampilan dibuat mobile-first karena BA bekerja sambil berdiri di toko.
- Pemotongan stok dan penyimpanan LogBook dijalankan dalam satu transaksi database agar stok tidak pernah selisih.
- Permission disimpan di database (bukan hanya di kode), sehingga Admin bisa mengubahnya tanpa perlu pengembangan ulang.
- Validasi form dilakukan di sisi server (Form Validation CI3) agar data tetap terjaga meski JavaScript dimatikan.