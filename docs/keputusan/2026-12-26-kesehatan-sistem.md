# Lembar keputusan — Kesehatan sistem, email peringatan & rotasi log

| | |
|---|---|
| Tanggal | 26 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi (Prioritas 1 dari tinjauan kesiapan infrastruktur) |
| Status | Disetujui |
| Berlaku sejak | rilis berikutnya (**tanpa migrasi, tanpa cron baru**) |
| Mengubah | Pengaturan → *Tugas harian (Cron)* menjadi *Kesehatan sistem*; `Cron::harian` bertambah dua tugas |

## 1. Masalah

Server cPanel tidak punya Terminal. Enam cron (backup 02:00, foto 02:30, harian 00:05, rclone 03:00, pabrik :15, Jubelio :25)
bisa gagal diam-diam: selama ini hanya tugas harian dan Jubelio yang dipantau (lonceng Admin), backup & salinan Google Drive
tidak sama sekali. Log aplikasi (`application/logs/log-*.php`) tidak pernah dihapus dan bisa memuat data customer; keluaran cron
per jam (`ufi.log`, `jubelio.log`) terus membesar.

## 2. Pilihan

| Hal | Pilihan | Dipilih |
|---|---|---|
| Tempat status | a. halaman baru terpisah · b. **ganti halaman *Tugas harian* menjadi *Kesehatan sistem*** (tugas harian jadi satu baris) | **b** — satu tempat; alamat lama dialihkan |
| Yang dipantau | tugas harian, sinkron pabrik, sinkron Jubelio, backup database, backup foto, salinan rclone, galat aplikasi | semua; **sisa disk tidak** — PHP di hosting bersama hanya melihat disk server, bukan kuota akun cPanel |
| Peringatan | a. lonceng saja · b. **email ringkas ke semua Admin aktif** | **b** — Admin tidak harus membuka aplikasi; sekali sehari untuk masalah yang sama |
| Pengirim email | laptop & server · **server saja** | server Linux (+ uji otomatis ke outbox). Laptop = staging tanpa cron pabrik/Jubelio, jadi akan selalu "terlambat"; statusnya tetap tampil di halaman. CLI selalu `development`, sehingga ENVIRONMENT tidak bisa dipakai |
| Isi email & halaman | pesan log · **hanya judul, status & jumlah** | jumlah saja — pesan log bisa memuat data customer |
| Rotasi log | log aplikasi > **30 hari** dihapus; keluaran cron > **1 MB** dipangkas ke **256 KB** terakhir | ya, tiap malam lewat Cron harian (tanpa cron baru) |

## 3. Keputusan

> **Pengaturan → Kesehatan sistem** (`/pengaturan/kesehatan`, Admin) menampilkan tujuh cek dengan status *Normal* /
> *Perlu dicek* / *Tidak dipantau*. Cron harian (00:05) kini juga menjalankan `rapikan_log` dan, setelah waktu selesai
> dicatat, `cek_kesehatan`: bila ada yang perlu dicek, semua Admin aktif menerima satu email ringkas — masalah yang sama tidak
> dikirim ulang di hari yang sama.

Batas (`config/kesehatan.php`): backup & salinan terlambat setelah **30 jam**; backup < **1 KB** = dump gagal; sinkron per jam
terlambat setelah **3 jam**; galat aplikasi = baris log `Severity:` / `Query error` / `Unable to connect` kemarin + hari ini
(404 dan catatan stok menipis tidak dihitung).

## 4. Dampak

- Tanpa migrasi & tanpa cron baru. Paket rilis cukup diekstrak; cron harian yang sudah ada otomatis menjalankan tugas baru.
- Malam pertama setelah rilis, log aplikasi server yang lebih dari 30 hari terhapus (backup database tidak tersentuh).
- Email peringatan memakai SMTP yang sama dengan surat permohonan (Pengaturan → Email & SMTP).
- Kode: `libraries/Health_files.php` & `Log_cleaner.php` (tanpa CodeIgniter, diuji unit), `models/System_health_model.php`,
  `Request_letter::send_notice`, `views/pengaturan/kesehatan.php` & `email_kesehatan.php`.

## 5. Prioritas 2 & 3 (26 Des 2026, diukur lebih dulu — hanya yang terbukti bermasalah yang diubah)

| Hal | Bukti | Keputusan |
|---|---|---|
| Kirim ganda | `kirim-ganda.js`: dua kiriman bersamaan → **2 LogBook** & **2 surat** tersimpan; stok opname tetap 1 mutasi (nilai mutlak) | **Diperbaiki**: `MY_Controller::reject_repeat()` di LogBook & surat — kiriman sama persis ≤ 10 detik setelah tersimpan dijawab 409 *Data yang sama baru saja tersimpan.* (sesi file berkunci → kiriman bersamaan berurutan) |
| Indeks | `EXPLAIN` kueri terlama tab Pelanggan & Sample (92.840 LogBook fiktif, 2 tahun): semua join memakai indeks (`ref`/`eq_ref`) | **Tidak ada indeks baru** — waktu habis di agregasi 12 bulan (±25 kueri × ±0,5 dtk), bukan pemindaian penuh |
| Cache Analitik | Data yang sama: 12 bulan Pelanggan 2,6–3,5 dtk, Sample 1,7–4 dtk; tab lain ≤ 1,4 dtk; 3 bulan ≤ 1,6 dtk | **Tidak dibuat** — volume uji jauh di atas data nyata saat ini; cache menambah risiko data basi setelah LogBook baru. Ditinjau ulang bila Kesehatan sistem / pengguna melaporkan lambat |
| Batasi ekspor | Ekspor sudah butuh izin & tercatat di Log Ekspor; tidak ada kejadian | **Tidak dibuat** |
| CD lewat cPanel Git (`.cpanel.yml`) | Paket rilis sengaja tidak memuat `tools/`, `docs/`, uji; migrasi tetap butuh cron sekali | **Tidak dibuat** — `paket.sh` sudah cukup; `.cpanel.yml` yang menyalin seluruh repo justru membuka berkas yang kini dikecualikan |
| DDoS / Cloudflare | Login dikunci per email **dan per IP** (`Login_model::MAX_PER_IP`); `config.php` `proxy_ips` kosong | **Belum diaktifkan**. Syarat sebelum menyalakan proxy Cloudflare: isi `proxy_ips` dengan rentang IP Cloudflare, kalau tidak semua pengguna tampak satu IP dan terkunci bersama |
