# Rancangan: Modul Primaderma Center (PDC) di Prima Field

Status (11 Des 2026): **Tahap 1 selesai** (PR #81), **Tahap 2 sinkron Jubelio** dikerjakan (migrasi 069). Pengganti aplikasi **Prima 360** (dihentikan) — rujukan fitur
asal: [referensi/prima-360/RANGKUMAN-FITUR-UNTUK-PORTING.md](referensi/prima-360/RANGKUMAN-FITUR-UNTUK-PORTING.md) (dokumen proyek lain; tautan `src/…` di dalamnya
tidak ada di repo ini). Semua fitur ditulis ulang di CodeIgniter 3 + MySQL; tidak ada kode Prima 360 yang disalin.

## 1. Keputusan (11 Des 2026)

| # | Keputusan |
|---|---|
| K1 | Prima 360 dihentikan dan digabung ke Prima Field. Belum ada data Prima 360 yang perlu dipindah; data pelanggan ditarik dari API Jubelio. |
| K2 | Primaderma Center = **satu toko** di tabel `stores`; BA-nya akun yang ditugaskan ke toko itu. |
| K3 | Peran **baru dan terpisah**: BA PDC, Supervisor PDC, Admin PDC. Pemegangnya orang yang berbeda dari BA/TL/MR/Admin lapangan. Super Admin Prima 360 = **Admin** Prima Field. |
| K4 | Data customer **satu tabel** (`customers`), **1 nomor HP = 1 customer**. |
| K5 | Penjualan PDC diambil dari **Jubelio POS** (hanya dibaca). BA PDC tidak memakai LogBook, Stok Toko, tester toko lapangan, surat permohonan, Target & KPI, Kunjungan TL, maupun jadwal/absensi pabrik. Toko hari ini otomatis. **16 Des 2026:** PDC memakai tester sendiri per barang Jubelio (exp, kondisi, tarik) — [keputusan](keputusan/2026-12-16-tester-pdc.md), migrasi 081. |
| K6 | TL **tidak boleh** melihat customer/data PDC. |

Aturan penyatuan customer (K4):

| # | Aturan |
|---|---|
| C1 | Semua nomor dinormalisasi ke `08…` (`normalize_hp`) sebelum dicocokkan. |
| C2 | Nomor tersamar dari marketplace (mis. `62812****`) / nomor tidak valid **tidak dijadikan customer** — hanya tersimpan sebagai kontak Jubelio. |
| C3 | 1 nomor = 1 customer (indeks unik `customers.no_hp` tetap). |
| C4 | Jubelio **hanya mengisi kolom yang masih kosong**; tidak pernah menimpa (selaras dengan kunci profil, migrasi 050). |
| C5 | Nama disimpan **HURUF BESAR** (`nama_besar`). |
| C6 | ~~`kunjungan`, `total_belanja`, `terakhir_datang` customer ditambah transaksi Jubelio~~ — **diganti 12 Des 2026 (migrasi 070):** kolom itu hanya aktivitas **retail** (LogBook & Analisis Kulit); transaksi POS tercatat di `jubelio_orders` dan `customer_toko` baris toko PDC. |

**Prinsip (keputusan 12 Des 2026): satu identitas, aktivitas terpisah.** Tujuan utama penggabungan adalah **database customer
yang menyatu** — 1 nomor HP = 1 customer dengan identitas (nama, gender, tanggal lahir, alamat, kode customer) dan hasil
**Analisis Kulit** yang dipakai bersama. Aktivitas (transaksi, angka kunjungan/belanja, toko, barang, BA) dan **katalog barang**
tetap milik masing-masing unit: barang PDC cukup kode & nama dari Jubelio, tidak ditautkan ke Master Produk retail. Customer
retail yang belanja di PDC tetap memakai kode retailnya.

## 2. Konsep: dua unit kerja dalam satu aplikasi

- **Lapangan** — semua toko retail + peran BA, TL, Manager Retail (perilaku sekarang, tidak berubah).
- **PDC** — satu toko Primaderma Center + peran BA PDC, Supervisor PDC, Admin PDC.
- **Admin** melihat keduanya.

Penanda di data:
- `stores.unit` ENUM(`lapangan`, `pdc`) DEFAULT `lapangan` — toko PDC tepat satu.
- Peran PDC punya kode sendiri (`ba_pdc`, `supervisor_pdc`, `admin_pdc`). Karena semua kode lapangan memeriksa
  `Role::BA` / `Role::TL` / `Role::MANAGER_RETAIL`, akun PDC **otomatis tidak ikut** di daftar BA, Performa, Target,
  dashboard lapangan, penugasan BA, dan alur surat. Konstanta & daftar peran ada di `core/Role.php` (`Role::PDC`).

### 2.1 Aturan pemisahan data

| Data | Lapangan (BA/TL/MR) | PDC (BA/Supervisor/Admin PDC) | Admin |
|---|---|---|---|
| Toko PDC di daftar toko (pilih toko, stok, kunjungan TL, penugasan BA, master toko untuk TL/MR, laporan) | **tidak tampil** | hanya toko PDC | tampil (master toko) |
| **Data Customer** (buku customer bersama, migrasi 071) | **semua customer** (retail & PDC), hanya lihat | **semua customer** (retail & PDC), hanya lihat | semua + ubah data (`customer.edit`) |
| Identitas customer & hasil Analisis Kulit | bersama | bersama | semua |
| Detail riwayat satu customer | riwayat LogBook retail + belanja PDC, toko retail & PDC — **baca saja** | sama — **baca saja** | semua |
| Angka kunjungan & belanja | `customers.kunjungan` / `total_belanja` — hanya retail (070) | `customer_toko` toko PDC | tampil **per unit** (Retail · PDC) |
| Terakhir datang & status Aktif | aktivitas terakhir di unit mana pun (071) | sama | sama |
| Barang & katalog | Master Produk (`products`) | kode & nama Jubelio (`jubelio_order_items`) | keduanya, tidak ditautkan |
| Transaksi Jubelio, follow up, template, aturan, LineVu PDC | tidak bisa diakses | sesuai izin | semua |

Implementasi: satu pintu di `MY_Model` (mis. `where_unit_store()` / `where_unit_customer()`) yang dipasang
`MY_Controller` dari peran akun — sama seperti `set_wilayah` sekarang. **Fail-closed:** kueri lapangan yang lupa
memakai pintu ini harus tertangkap uji (lihat §6).

> **Diputuskan 11 Des 2026:** Manager Retail **tidak** melihat data PDC (diperlakukan seperti TL); hanya Admin yang
> melihat dua unit.

## 3. Peran & izin PDC

Pemetaan dari Prima 360 (izin baru berawalan `pdc.`; dikelola lewat menu **Permission** seperti izin lain):

| Izin | BA PDC | Supervisor PDC | Admin PDC | Asal Prima 360 |
|---|---|---|---|---|
| `pdc.serve` — pelanggan & Tugas Hari Ini miliknya, follow up WA, catatan | ✓ | ✓ | ✓ | `serve` |
| ~~`pdc.customer_edit` — ubah data pelanggan~~ — **tidak dibuat** (keputusan 15 Des 2026: identitas tetap diubah Admin, `customer.edit`) | | | | `serve` |
| `pdc.linevu` — impor & review LineVu | ✓ | ✓ | ✓ | `linevu.upload` |
| `pdc.team` — tugas & kinerja semua BA PDC | | ✓ | ✓ | `team.all` |
| `pdc.sales` — lihat penjualan PDC | | ✓ | ✓ | `sales.view` |
| `pdc.quality` — kualitas data | | ✓ | ✓ | `quality.view` |
| `pdc.export` — ekspor Excel penjualan / pelanggan PDC | | | ✓ | `export` |
| `pdc.settings` — template WA, aturan otomatis | | | ✓ | `settings.edit` |
| `pdc.sync` — Sinkron Jubelio sekarang | | | ✓ | `sync.run` |
| `pdc.linevu_delete` — hapus hasil LineVu | | | ✓ | `linevu.delete` |
| `pdc.live` — lapor sesi live selling (akun yang dipegang) — **18 Des 2026, migrasi 084** | ✓ | ✓ | ✓ | — (baru) |
| `pdc.live_verify` — pantau laporan live semua BA PDC | | ✓ | ✓ | — (baru) |
| `pdc.live_settings` — akun live, BA penanggung jawab, target durasi | | | ✓ | — (baru) |
| Akun & peran, tautan BA ↔ penjual Jubelio, hapus permanen pelanggan | | | | → **Admin** (`akses.users`, dst.) |

Tidak ada: `wilayah.nasional`, izin lapangan apa pun (LogBook, stok, surat, target, kunjungan, jadwal pabrik).
"Kinerja saya" untuk BA PDC termasuk `pdc.serve`.

## 4. Sinkron Jubelio (Tahap 2 — dikerjakan, migrasi 069)

> **Keputusan 11 Des 2026:** akun Jubelio berisi semua penjualan Primaderma (data lokal Agu 2025–Agu 2026: ±10.000 order
> Shopee, ±1.900 Tokopedia, ±900 **JUBELIO-POS**). Yang ditarik **hanya JUBELIO-POS**; customer **hanya pembeli POS** bernomor
> valid. Endpoint mengikuti proyek Laravel `database_customer_pdc` (login, `sales/orders/completed/`, `sales/orders/{id}`);
> `contacts/{id}` dan parameter filter tanggal diperiksa lewat `cron jubelio_cek` sebelum dipakai. Tabel yang dibuat:
> `jubelio_orders`, `jubelio_order_items`, `jubelio_contacts`, `jubelio_sync_runs`, `jubelio_cursors` (penjual & katalog
> Jubelio menyusul di Tahap 5). Rincian operasional: `docs/OPERASIONAL.md` §5.
>
> **Hasil `cron jubelio_cek` 11 Des 2026 (akun asli, hanya-baca):** login berhasil; 19.019 order selesai di semua kanal;
> filter `transactionDateFrom/To` + `sortBy/sortDirection` dipakai API (14 hari: 428 order, 0 di luar rentang, urut naik);
> 14 hari terakhir: SHOPEE 358, **JUBELIO-POS 34**, Tokopedia 35, INTERNAL 1. Pada order POS `customer_phone` &
> `shipping_phone` **tersamar** → nomor diambil dari kontak (`contacts/{id}` berfungsi; nomor ada di `phone`, `mobile`
> kosong). `qty_in_base`, `b_sex`, `b_birthday` ada. Detail order juga memuat `salesmen_id` & `salesmen_name` (untuk tautan
> BA ↔ penjual, Tahap 5). Data lokal: order POS per kontak terbanyak 25 (tidak ada kontak "walk-in" bersama).

Mengikuti pola sinkron pabrik (`Ufi_sync_model` + `Ufi_feed`, cron per jam, HTTPS lewat stream karena `curl_exec`
diblokir hosting). Kredensial di `application/config/jubelio.local.php` (tidak di-commit, contoh `.example.php`).

| Tabel baru | Isi |
|---|---|
| `jubelio_contacts` | kontak mentah Jubelio (termasuk nomor tersamar), `customer_id` NULL bila tidak valid (C2) |
| `jubelio_salesmen` | penjual/kasir Jubelio + tautan ke akun BA PDC (diatur Admin) |
| `jubelio_products` | katalog PDC (nama, SKU) dari Jubelio — **tidak** ditautkan ke `products` (katalog berbeda, keputusan 12 Des 2026) |
| `jubelio_orders`, `jubelio_order_items` | transaksi POS; belanja dihitung dari status **Selesai**; jumlah dari `qty_in_base` (Jubelio mengirim `qty = 0`) |
| `jubelio_sync_runs`, `jubelio_sync_cursors` | jejak & posisi sinkron (run macet > 20 menit = gagal) |

Alur per kontak: normalisasi HP → valid? cari `customers.no_hp` → ada: isi kolom kosong saja (C4) → tidak ada: buat
customer baru (nama HURUF BESAR, `bergabung_via = 'Jubelio'`, toko PDC). Per order Selesai: `customer_toko` toko PDC
(kunjungan & belanja PDC; angka retail di `customers` tidak disentuh — C6 baru); idempoten (sinkron ulang tidak menambah dua kali).

Jadwal: penuh tiap 02.00, per jam 09.00–18.00 (order berubah + kontak baru), tombol *Sinkron sekarang* (`pdc.sync`).
Riwayat lama ditarik **bertahap per batch** (batas waktu PHP hosting bersama), berlanjut di run berikutnya.

## 5. Tahapan (satu PR per tahap)

| Tahap | Isi | Hasil yang bisa dipakai |
|---|---|---|
| **1. Fondasi PDC** | migrasi: `stores.unit`, 3 peran + izin `pdc.*`; `Role::PDC`; pemisahan data (§2.1) di daftar toko & customer; toko hari ini otomatis untuk BA PDC; **sinkron karyawan pabrik tidak mengubah akun berperan PDC**; grup menu "Primaderma Center" (dashboard PDC sederhana) | Admin bisa membuat toko PDC & akun PDC; akun PDC login tanpa melihat apa pun dari lapangan, dan sebaliknya |
| 2. Sinkron Jubelio | §4 + kartu status di Pengaturan | data pelanggan & transaksi PDC masuk otomatis |
| 3. Pelanggan PDC | daftar + profil 3 tab (Ringkasan, Riwayat, Analisis Kulit), catatan, "jangan dihubungi", persetujuan WA, segmen RFM — **selesai 15 Des 2026 (migrasi 074)**; ubah identitas tetap Admin; **16 Des 2026 menyatu di Data Customer** ([keputusan](keputusan/2026-12-16-satu-data-customer.md)) | BA PDC melayani dengan riwayat belanja |
| 4. Follow up WA | template (`{nama}`, `{produk}`, …), `wa.me`, status direncanakan→terkirim→dibalas→membeli/batal, **Tugas Hari Ini** — **bagian 1 selesai 15 Des 2026 (migrasi 075)**; **bagian 2 selesai 16 Des 2026 (migrasi 076)**: aturan "N hari setelah belanja", atribusi pembelian ≤ 14 hari, rekap 30 hari; **pengingat hampir habis per barang (lama pakai + saran data) selesai 16 Des 2026 (migrasi 080)** | alur kerja harian BA PDC |
| 5. Dashboard & penjualan PDC | omzet, transaksi, kinerja BA PDC (tautan penjual), ekspor Excel + log ekspor — **halaman Penjualan + ekspor selesai 14 Des 2026 (migrasi 073)**; **kinerja per penjual + tautan penjual ↔ akun selesai 16 Des 2026 (migrasi 078)** | Supervisor & Admin PDC memantau |
| 6. LineVu PDC | buka kembali Analisis Kulit **khusus PDC** (impor masih diarsipkan untuk lapangan), terhubung ke profil — **selesai 16 Des 2026 (migrasi 082)**: `/pdc/analisis-kulit`, toko selalu PDC, tanpa langkah produk (barang PDC dari Jubelio s.d. hari cek), identitas customer lama tidak ditimpa — [keputusan](keputusan/2026-12-16-linevu-pdc.md) | cek kulit tersimpan per pelanggan |
| 7. Kualitas data & lainnya | kualitas data — **lengkapi data (tanggal lahir & gender kosong) + antrean pembeli tanpa nomor selesai 16 Des 2026 (migrasi 077)**; **gabung pelanggan ganda (nomor lain, bisa dibatalkan) selesai 16 Des 2026 (migrasi 079)**; **tester PDC (exp, kondisi, tarik, tugas perlu tindakan) selesai 16 Des 2026 (migrasi 081)**; **live selling Tahap 1 — laporan harian BA (Shopee/TikTok, foto layar, durasi vs target) selesai 18 Des 2026 (migrasi 084)** — [rancangan](keputusan/2026-12-18-live-selling-pdc.md); formulir QR publik (dengan batas & honeypot), hapus permanen pelanggan (UU PDP) | |

## 6. Risiko & cara menjaganya

| Risiko | Penjagaan |
|---|---|
| **Sinkron karyawan pabrik menimpa peran** (`Ufi_employee_model` mengatur `role_id` dari jabatan tiap jam): BA PDC berjabatan "BEAUTY ADVISOR" akan kembali jadi BA lapangan | Tahap 1: akun berperan PDC diperlakukan seperti Admin — tidak pernah diubah/dinonaktifkan sinkron; diuji unit/e2e |
| Data PDC bocor ke layar lapangan (atau sebaliknya) karena satu kueri lupa difilter | pintu filter tunggal di `MY_Model`; e2e: TL/MR/BA lapangan membuka semua halaman & ekspor → tidak ada customer/toko PDC; akun PDC membuka halaman lapangan → 403/404 |
| Hitung dobel penjualan | LogBook tidak dipakai di PDC; Laporan Penjualan & KPI lapangan mengecualikan toko PDC |
| Customer lapangan tertimpa data Jubelio | C4 (isi yang kosong saja) + uji: customer dengan profil terkunci tidak berubah setelah sinkron |
| Beban hosting (shared, tanpa Terminal) | sinkron per batch + kursor, kunci agar tidak berjalan dobel, catat durasi di `jubelio_sync_runs` |
| Data pribadi | kredensial Jubelio hanya di `*.local.php`; tidak ada data pelanggan di Git; ekspor tercatat di log ekspor |

## 7. Jawaban lanjutan (11 Des 2026)

| # | Pertanyaan | Jawaban |
|---|---|---|
| 1 | Manager Retail melihat data PDC? | **Tidak** — hanya Admin yang melihat dua unit. |
| 2 | Akses API Jubelio & rentang riwayat | Akun Jubelio milik pengguna; kredensial diketik sendiri di `application/config/jubelio.local.php` (dibuat di Tahap 2, contoh `jubelio.local.example.php`; tidak pernah di Git/chat). Riwayat ditarik **sejak awal memakai Jubelio** (bertahap), lalu diperbarui **tiap jam**. |
| 3 | BA PDC terdaftar di sistem pabrik (UFI)? | **Tidak** — akun PDC dibuat manual oleh Admin. Pengaman sinkron karyawan tetap dipasang. |
| 4 | Kode customer PDC | **`SDA-PDC-000001`** (prefiks tetap untuk toko PDC; kode kota Sidoarjo di data saat ini `SID`, jadi prefiks PDC tidak diturunkan dari kode kota — Tahap 2). |

## 8. Tahap 1 — rincian pengerjaan (branch `feat/pdc-fondasi`)

- Migrasi 068: `stores.unit`; peran `ba_pdc`, `supervisor_pdc`, `admin_pdc`; izin `pdc.toko` (Admin: kelola toko PDC).
- `core/Role.php`: konstanta & `Role::is_pdc()`; `Region_scope::city_ids()` → **wilayah kosong** untuk peran PDC
  (semua kueri data lapangan berwilayah otomatis kosong — fail-closed).
- Daftar toko lapangan (`Master_model::_stores_query`, toko kunjungan/aktif, Penugasan BA + impor, hitung ulang status
  aktif) mengecualikan toko PDC; status aktif toko PDC tidak ikut aturan "ada BA".
- `Ufi_employee_model`: akun berperan PDC tidak diubah/dinonaktifkan sinkron.
- Dashboard peran PDC = halaman Primaderma Center (toko + tim); Admin: menu **Primaderma Center → Toko PDC** untuk
  membuat/mengubah toko PDC.
- Uji: unit `region_scope`, e2e `pdc-fondasi` (pemisahan dua arah, pengaman sinkron), regresi halaman identik.
