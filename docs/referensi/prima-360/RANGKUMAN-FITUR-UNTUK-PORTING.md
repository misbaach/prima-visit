# Rangkuman fitur Prima 360 — panduan menerapkan ke proyek lain

Dokumen ini merangkum **apa** yang dikerjakan Prima 360, **aturan bisnis** di baliknya, dan **file sumber** yang bisa
disalin atau dijadikan acuan, supaya fiturnya bisa digabungkan (merge) ke proyek lain. Detail teknis lengkap ada di
[README.md](../README.md), [ARCHITECTURE.md](ARCHITECTURE.md), dan [SECURITY.md](SECURITY.md).

Keadaan per Desember 2026 (rilis `bd73cb3`).

---

## 1. Gambaran singkat

**Prima 360** = CRM internal toko skincare (Primaderma Center) untuk Beauty Advisor (BA) di tablet dan admin di desktop.

- **Sumber data utama: Jubelio POS** (hanya dibaca, tidak pernah diubah). Pelanggan, transaksi, produk, dan penjual
  disinkronkan ke database sendiri.
- **Ditambah**: hasil analisis kulit dari mesin **LineVu** (impor PDF), follow up WhatsApp, tugas harian BA, dashboard,
  dan alat merapikan data.
- **Bahasa UI**: Indonesia. **Zona waktu**: WIB (Asia/Jakarta), semua tanggal "hari ini" dihitung dalam WIB.

### Lingkup data yang diambil

Yang dibawa ke proyek lain hanya **7 kelompok data** berikut, beserta fitur yang mengelolanya:

| # | Kelompok data | Tabel / sumber | Modul |
|---|---|---|---|
| 1 | **Identitas & kontak pelanggan**: nama, HP, jenis kelamin, tanggal lahir, email, alamat, status member, persetujuan WhatsApp, "jangan dihubungi", catatan | `customers`, `jubelio_contacts`, `customer_merges`, `erased_contacts`, `customer_submissions` | §4.2, §4.3, §4.8, §4.10 |
| 2 | **Riwayat belanja per pelanggan**: transaksi, item, tanggal, BA yang melayani | `orders`, `order_items` (+ nama/SKU dari `products` sebagai rujukan) | §4.1, §4.2 |
| 3 | **Hasil analisis kulit**: pemeriksaan LineVu, metrik, foto, antrean review | `skin_analyses`, `skin_metrics`, `skin_metric_zones`, `match_reviews`, bucket `skin-photos` | §4.7 |
| 4 | **Follow up**: follow up WA, template, aturan otomatis, tugas harian | `followups`, `message_templates`, `followup_rules`, `product_rules`, `task_dismissals` | §4.4, §4.5, §4.6 |
| 5 | **Laporan penjualan toko**: omzet, transaksi, periode, ekspor Excel | `sales_export`, `dashboard_stats`, `store_stats` | §4.9 |
| 6 | **Kinerja BA**: penjualan per BA, aktivitas follow up, tautan BA ↔ penjual | `jubelio_salesmen`, `salesman_summary`, `followup_activity` | §4.5, §4.9, §4.11 |
| 7 | **Operasional**: sinkronisasi, akun & peran, audit, error aplikasi, notifikasi, backup | `sync_runs`, `sync_cursors`, `profiles`, `audit_logs`, `client_errors`, `notification_state`, `app_settings` | §4.1, §4.9, §4.11 |

Data lain hanya dibawa sejauh dibutuhkan sebagai rujukan oleh kelompok di atas. Contohnya katalog produk: cukup nama
dan SKU untuk transaksi dan follow up.

## 2. Stack & arsitektur

| Lapisan | Dipakai di sini | Catatan untuk proyek lain |
|---|---|---|
| Frontend | React 19, Vite, React Router, TanStack Query, Tailwind v4, lucide-react, Recharts | Pola halaman/komponen bisa ditiru di framework lain |
| Backend data | Supabase: Postgres + Auth + Storage, **RLS di semua tabel**, logika bisnis di fungsi SQL (`SECURITY DEFINER`, `search_path = ''`) | Paling mudah di-port bila proyek tujuan juga Postgres/Supabase: migrasi SQL bisa dipakai hampir apa adanya |
| Server | Netlify Functions (Node): sync Jubelio, kelola akun, simpan LineVu | Bisa diganti endpoint API biasa (Express, Next API, dll.) |
| Pembaca PDF | pdf.js + Tesseract.js **di browser** (aset di-host sendiri) | PDF tidak pernah dikirim ke server |
| Gambar | sharp (server) untuk meng-encode ulang foto | Butuh binary sesuai OS server (lihat §9) |
| Tes | Vitest (unit + database), Playwright (E2E, axe a11y) | |

Prinsip yang dipegang di seluruh kode:
1. **Database adalah penjaga terakhir.** Hak akses dicek di RLS/fungsi SQL; menyembunyikan tombol bukan pengaman.
2. **Satu tabel rute** (`src/app/routes.ts`) menentukan path, judul, ikon, peran, menu, dan tab sekaligus.
3. **Satu peta hak akses** (`src/domain/permissions.ts`) yang dicerminkan di database.
4. **Aturan bisnis bersama** di `src/domain/` (tanpa React/Supabase) supaya dipakai browser dan server.
5. **Database hanya diubah lewat migrasi** (`supabase/migrations/`, urut tanggal).

## 3. Peran & hak akses

| Peran | Untuk siapa | Bisa |
|---|---|---|
| **BA** (Beauty Advisor) | BA di toko (tablet) | pelanggan & Tugas Hari Ini miliknya, follow up WhatsApp, catatan, ubah data pelanggan, impor & review LineVu, "Kinerja saya" |
| **Supervisor** | kepala toko / koordinator BA | semua hak BA **+** tugas & kinerja semua BA, gabung pelanggan ganda (dan membatalkannya), Kualitas Data, lihat Penjualan |
| **Admin** | pengelola aplikasi | semua hak Supervisor **+** ekspor (Excel penjualan, CSV pelanggan), Template WA & Aturan Otomatis, Sync Sekarang, Audit Log, Penyimpanan, hapus hasil LineVu |
| **Super Admin** | pemilik / penanggung jawab | semua hak Admin **+** akun & peran pengguna, tautan BA ↔ penjual Jubelio, hapus permanen data pelanggan |

Peran diatur Super Admin di Pengaturan → Pengguna. Hak akses dijaga di aplikasi (menu, halaman, tombol) **dan** di
database, sehingga tetap ditolak walau dicoba lewat jalan lain.

Sumber: [src/domain/permissions.ts](../src/domain/permissions.ts) (14 izin: `serve`, `linevu.upload`, `linevu.delete`,
`team.all`, `customers.merge`, `sales.view`, `export`, `quality.view`, `settings.edit`, `sync.run`, `audit.view`,
`storage.view`, `users.manage`, `customers.erase`) dan `supabase/migrations/20261206000001_roles.sql`
(`is_staff`, `is_supervisor`, `is_admin`, `is_super_admin`, `my_role`).

Login memakai **username** (diubah jadi email internal `<username>@users.internal.invalid`), sign-up publik mati, akun
hanya dibuat super admin, keluar otomatis setelah 60 menit tidak aktif.

## 4. Modul fitur

Setiap modul: fungsinya, aturan bisnis penting, dan bahan yang perlu dibawa. **Tergantung** = modul lain yang harus
ada lebih dulu.

### 4.1 Sinkronisasi Jubelio
- **Fungsi:** menyalin produk → kontak → order (dan item) dari Jubelio ke database. Penuh tiap 02.00 WIB, per jam
  09.00–18.00 (order berubah + pelanggan baru), dan tombol *Sync Sekarang* (admin).
- **Aturan:**
  - satu pelanggan per **nomor HP valid** (format `62…`); pembeli marketplace (nomor tersamar) = pelanggan per kontak;
  - belanja dihitung dari order berstatus **Selesai**;
  - jumlah barang POS dibaca dari `qty_in_base` (Jubelio mengirim `qty = 0`);
  - order yang detailnya gagal diambil dicoba lagi; run macet > 20 menit ditandai gagal; sync awal riwayat panjang
    berjalan sebagai background function yang menyambung dirinya sendiri;
  - kontak yang dihapus atas permintaan (`erased_contacts`) tidak pernah diimpor lagi.
- **Bahan:** `netlify/lib/sync.ts`, `netlify/lib/jubelio.ts`, `netlify/functions/sync-*.mts`, `src/domain/jubelio-map.ts`,
  migrasi `…_sync.sql`, `…_pos_data.sql`, `…_hourly_sync.sql`; fungsi `sync_upsert_products/contacts/orders`,
  `sync_contact_details`. Alur kasir: [alur-data-pos.md](alur-data-pos.md).

### 4.2 Pelanggan & profil 360°
- **Fungsi:**
  - daftar dengan pencarian nama/HP dan filter di server (`customer_search`);
  - profil 3 tab: Ringkasan, Riwayat (linimasa/transaksi), Analisis Kulit (`customer_detail`, `customer_timeline`);
  - catatan internal dan tanda "jangan dihubungi".
- **Aturan:**
  - **Pelanggan toko** = pernah belanja di POS, kategori kontak tertentu, atau pernah cek kulit;
  - **Member** = pernah belanja di POS;
  - **Mode fokus POS**: semua statistik hanya menghitung channel toko (`focus_channels()` + `src/domain/focus.ts`);
  - **Data lengkap** = HP valid + tanggal lahir + jenis kelamin;
  - **Segmen RFM** (`customer_rfm`): Setia, Potensial, Baru, Perlu perhatian, Hampir hilang, Tidak aktif (ambang dari
    pola belanja toko: median jeda 25 hari, p90 112 hari).
- **Bahan:** `src/features/customers/`, migrasi `…_customers.sql`, `…_store_focus.sql`, `…_pos_focus.sql`.

### 4.3 Ubah data pelanggan
- **Fungsi:** BA ke atas mengubah nama, HP, jenis kelamin, tanggal lahir, email, alamat dari profil.
- **Aturan:**
  - semua kolom divalidasi di fungsi `update_customer_profile`; nomor milik pelanggan lain ditolak;
  - kolom yang diubah dicatat di `customers.edited_fields` dan **tidak ditimpa sync**; kolom lain tetap diisi sumber;
  - ganti nomor tidak membuat pelanggan ganda;
  - audit hanya mencatat nama kolom, bukan isinya;
  - sistem sumber (Jubelio) tidak ikut berubah.
- **Bahan:** `…_customer_edit.sql`, `src/features/customers/EditCustomerSheet.tsx`, `editFields.ts`.
- **Tergantung:** 4.1 (versi sync yang menghormati `edited_fields`).

### 4.4 Tugas Hari Ini
- **Fungsi:** daftar kerja BA (`tasks_today`):
  - follow up jatuh tempo;
  - ulang tahun 7 hari ke depan;
  - sapa member baru;
  - saran follow up dari aturan;
  - cek kulit tanpa belanja;
  - pelanggan perlu perhatian (61–120 hari tidak belanja);
  - lengkapi data member.
- **Aturan:**
  - tiap item bisa "Follow up" (pesan template terisi) atau "Lewati" (`task_dismissals`);
  - BA melihat pelanggannya sendiri bila akunnya ditautkan ke penjual Jubelio;
  - badge angka di menu (`nav_counts`);
  - tiap bagian tampil 5 teratas + "Lihat semua".
- **Bahan:** `src/features/tasks/TasksPage.tsx`; versi terbaru `tasks_today` ada di `…_ho_no_product_followups.sql`.
- **Tergantung:** 4.2, 4.5.

### 4.5 Follow up WhatsApp
- **Fungsi:** buat follow up (produk dari SKU atau teks bebas, template, tanggal); **Buka WhatsApp** membuka `wa.me`
  dengan pesan terisi. BA menekan kirim sendiri, lalu menandai status.
- **Aturan:**
  - status `direncanakan → terkirim → dibalas → membeli | batal` (waktu & pelaku tercatat);
  - pelanggan "jangan dihubungi" tidak bisa dikirimi;
  - **atribusi**: pembelian ≤ 14 hari setelah terkirim (`followup_attribution`);
  - aktivitas per BA (`followup_activity`), sebagai informasi, bukan target.
- **Template WA:** variabel `{nama}`, `{produk}`, `{tanggal_cek}`, `{ringkasan_kulit}`, `{cara_pakai}`, `{link_formulir}`
  (`render_message`).
- **Bahan:** `src/features/followups/`, migrasi `…_followups_dashboard.sql`, `…_sprint2.sql`, `…_sprint5.sql`.

### 4.6 Aturan otomatis & follow up otomatis dari penjualan
- **Fungsi:**
  - `product_rules`: saran produk dari hasil kulit;
  - `followup_rules`: follow up N hari setelah belanja atau setelah cek kulit terakhir.
- **Aturan:**
  - aturan bertanda **otomatis** langsung membuat follow up *direncanakan* untuk setiap transaksi POS baru (trigger
    `create_auto_followups`, ditunda sampai akhir transaksi), ditugaskan ke BA yang melayani;
  - penjualan baru membatalkan follow up otomatis lama yang belum dikirim;
  - tidak ada duplikat saat sync ulang (indeks unik aturan + order);
  - **Pelanggan HO** (`ho_customer_ids()`) tidak mendapat follow up produk; follow up otomatis yang sudah direncanakan
    dibatalkan saat kontaknya menjadi HO.
- **Bahan:** `…_auto_followups.sql`, `…_ho_no_product_followups.sql`, `src/features/rules/`.
- **Tergantung:** 4.1, 4.5.

### 4.7 Analisis kulit LineVu
- **Fungsi:** impor PDF hasil mesin LineVu → daftar per pelanggan → detail dan perbandingan sebelum/sesudah dengan foto.
- **Aturan:**
  - **Privasi**: PDF dibaca **di browser** dan tidak pernah dikirim ke server;
  - **Persetujuan**: persetujuan pelanggan wajib dan dicatat waktunya;
  - **Simpan**: server memvalidasi ulang semua isian dan memeriksa 11 foto (WebP asli, ≤ 500 KB, ≤ 1000 px), lalu
    meng-encode ulang dengan sharp dan menyimpannya dengan nama acak; data masuk dalam satu transaksi
    (`save_skin_analysis`);
  - **Duplikat & gagal**: PDF yang sama → 409; gagal di tengah → foto dibersihkan;
  - **Pencocokan pelanggan**: nomor HP dikenal → langsung tertaut; nomor baru → pelanggan baru; nomor dipakai
    keluarga → masuk antrean Review;
  - **Penilaian**: membaik/memburuk/tetap menurut **status LineVu** saja (`src/domain/skin-verdict.ts`); Fitzpatrick
    Tipe I–VI; lingkar hitam Level 1–4;
  - **Hapus** hanya admin; pelanggannya tetap ada.
- **Bahan:** spesifikasi [fitur-linevu-import/SPEK-FITUR-IMPOR-LINEVU.md](fitur-linevu-import/SPEK-FITUR-IMPOR-LINEVU.md),
  `src/pdf/` (parser + set data emas), `src/features/linevu/`, `netlify/functions/linevu-save.mts`, `netlify/lib/linevu.ts`,
  migrasi `…_linevu.sql` dan `…_linevu_*.sql`, aset OCR via `scripts/dev/copy-ocr-assets.ts`.
- **Catatan:**
  - koordinat dan ambang pembaca PDF terikat pada **template PDF LineVu**; jangan diubah tanpa menguji set data emas;
  - fitur ini butuh browser yang bisa membuat WebP, dan HTTPS.

### 4.8 Formulir data via QR
- **Fungsi:** halaman publik `/isi-data?t=<token>` (tanpa login) untuk pelanggan mengisi data dan persetujuan WhatsApp.
  Staf meninjau isian di Pelanggan → Isian QR.
- **Aturan:** token yang bisa diganti admin; honeypot; maks. 3 isian per HP per hari dan 300 per hari. Hanya fungsi
  `submit_customer_form` yang terbuka untuk pengguna tanpa login.
- **Bahan:** `src/features/forms/`, `…_sprint5.sql`.

### 4.9 Dashboard, penjualan, notifikasi
- **Ringkasan** (`dashboard_stats`, `store_stats`, `rfm_summary`, `salesman_summary`): angka utama, omzet per bulan,
  kinerja BA, segmen, konversi follow up.
- **Penjualan** (`sales_export`): periode bebas, unduh Excel 7 sheet. Penulis xlsx kecil sendiri: `src/lib/xlsx.ts`.
  Setiap ekspor tercatat di audit.
- **Notifikasi** (`my_notifications`): follow up terlambat, isian QR baru, LineVu menunggu review, sync gagal. Daftarnya
  dihitung langsung dari data; yang disimpan hanya waktu "terakhir dibuka".

### 4.10 Kualitas data & gabung pelanggan
- **Kualitas Data** (`data_quality`): pelanggan tanpa tanggal lahir/jenis kelamin/HP valid, nomor dipakai beberapa
  kontak, transaksi tanpa penjual, penjual belum ditautkan.
- **Gabung** (`merge_customers` / `unmerge_customers`): kandidat dengan nama mirip ≥ 80%. Order, kontak, hasil kulit,
  dan follow up dipindah, lalu kolom kosong diisi. Penggabungan **bisa dibatalkan**, dan sync tidak membuat ulang
  pelanggan yang sudah digabung.

### 4.11 Admin & operasional
- **Pengguna** (`netlify/functions/admin-users.mts`): buat akun, reset sandi, peran, tautan BA ↔ penjual.
- **Audit Log** (`audit_logs` + trigger `audit_row`) dan **error aplikasi** dari browser (`client_errors`; nomor HP
  disamarkan).
- **Penyimpanan** (`storage_stats`): pemakaian foto terhadap kuota.
- **Hapus permanen** (`erase_customer`): pelanggan + analisis + foto + follow up. Order tetap ada sebagai penjualan
  tanpa nama, dan kontaknya tidak diimpor lagi.
- **Backup** mingguan terenkripsi lewat GitHub Actions + prosedur restore ([backup-restore.md](backup-restore.md)).
- **Cek kesehatan** 2× sehari (sync macet, lonjakan error, `security_report()`).

### 4.12 Kerangka UI (opsional dibawa)
- Tabel rute + sidebar 7 menu + tab per bagian + breadcrumb (`src/app/`).
- `Ctrl + K` (buka halaman, cari pelanggan), bantuan per halaman (`src/app/help.ts`), panduan awal sekali per pengguna.
- **PWA**: bisa dipasang di tablet/HP, ada halaman offline.
- **Komponen**: `src/components/ui.tsx` (Sheet, Badge, StatTile, DataTable, Notice, …).
- **Token desain** di `src/index.css`:
  - warna: coral = aksi/brand, navy = data dan label, status merah/kuning/hijau tidak pernah warna brand;
  - ukuran: target sentuh 44 px di layar sentuh, 36 px dengan mouse;
  - format: nomor HP tampil `0812-3456-7890` (`formatPhone`), tanggal `DD MMM YYYY` WIB, rupiah `Rp1.234.567`.

## 5. Model data (tabel utama)

| Kelompok | Tabel |
|---|---|
| Akun & sistem | `profiles`, `app_settings`, `audit_logs`, `client_errors`, `notification_state` |
| Data Jubelio | `jubelio_contacts`, `jubelio_salesmen`, `orders`, `order_items`, `products`, `sync_runs`, `sync_cursors` |
| Pelanggan | `customers` (termasuk `edited_fields`, `wa_consent_at`, `do_not_contact`), `customer_merges`, `erased_contacts`, `customer_submissions` |
| Kulit | `skin_analyses`, `skin_metrics`, `skin_metric_zones`, `match_reviews` |
| Follow up | `followups`, `followup_rules`, `product_rules`, `message_templates`, `task_dismissals` |

Storage: bucket privat `skin-photos`. Pengguna melihat foto lewat signed URL; hanya server yang boleh menaruh foto.

## 6. Keamanan & privasi (wajib ikut dibawa)

- RLS di semua tabel; pengguna tanpa login tidak punya hak tabel sama sekali.
- `security_report()` dan `supabase/tests/security.test.ts` menggagalkan migrasi yang membuka objek baru ke publik.
- CSP ketat dan header keamanan (`netlify.toml`).
- Ekspor dan hapus tercatat di audit.
- Kunci service role hanya ada di server, tidak pernah di variabel `VITE_*`.
- Tidak ada PDF, foto wajah, atau data pelanggan di Git.

## 7. Urutan porting yang disarankan

Modul bergantung pada modul sebelumnya. Bawa berurutan dan uji tiap tahap:

1. **Fondasi**: akun/peran, `permissions`, audit, `wib_today`, `mask_phone`, kerangka UI (§3, §4.11, §4.12).
2. **Data sumber**: sinkronisasi POS (§4.1). Kalau proyek tujuan tidak memakai Jubelio, ganti klien dan pemetaannya
   (`netlify/lib/jubelio.ts`, `src/domain/jubelio-map.ts`), tapi pertahankan bentuk tabel `orders`/`customers`.
3. **Pelanggan & profil** (§4.2), lalu **Ubah data** (§4.3).
4. **Follow up & template** (§4.5), lalu **Aturan otomatis** (§4.6), lalu **Tugas Hari Ini** (§4.4).
5. **Dashboard, penjualan, notifikasi** (§4.9).
6. **Kualitas data & gabung** (§4.10), lalu **Formulir QR** (§4.8).
7. **LineVu** (§4.7), terakhir karena paling berat: parser PDF, OCR, sharp, storage.

Untuk tiap migrasi yang dibawa: salin berurutan, sesuaikan nama skema/peran bila berbeda, lalu jalankan tes database
yang terkait (`supabase/tests/*.test.ts`).

## 8. Konfigurasi yang dibutuhkan proyek tujuan

| Variabel | Dipakai oleh |
|---|---|
| `VITE_SUPABASE_URL`, `VITE_SUPABASE_ANON_KEY` | browser |
| `SUPABASE_URL`, `SUPABASE_SERVICE_ROLE_KEY` | server/functions saja |
| `JUBELIO_EMAIL`, `JUBELIO_PASSWORD` | sync |
| `BACKFILL_FROM` (opsional) | batas awal riwayat order |
| `BACKUP_DB_URL`, `BACKUP_PASSPHRASE` | backup terenkripsi (GitHub Actions) |

Pengaturan Auth: sign-up publik **mati**, password minimal 10, anonymous sign-in mati.

## 9. Pelajaran yang perlu diingat

- **sharp butuh binary sesuai OS server.** Build dari Windows ke server Linux membuat fungsi simpan crash (502).
  `scripts/ops/netlify-deploy.ts` sekarang memasang `@img/sharp-linux-x64` dan `@img/sharp-libvips-linux-x64`
  sebelum deploy.
- **Jubelio POS** mengirim `qty = 0`; pakai `qty_in_base`. Detail order lama perlu dibaca ulang saat logika berubah
  (`ORDER_DETAIL_VERSION`).
- **Tanggal**: selalu hitung "hari ini" di WIB (`wib_today()`), jangan di zona waktu server.
- **Kolom yang diedit manual** harus dikecualikan dari sync, kalau tidak akan tertimpa pada sync berikutnya.
- **Trigger order** yang membaca item harus *deferred* sampai akhir transaksi, karena sync menulis order dulu, baru itemnya.
- **Parser LineVu** dikunci oleh set data emas (`npm run test:golden` harus 100%).
- **Netlify Free**: ±15 kredit per deploy production dari 300 per bulan. Uji di lokal / `dev:cloud` dulu.
