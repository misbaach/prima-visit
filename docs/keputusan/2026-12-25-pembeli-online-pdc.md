# Lembar keputusan — Pembeli Online Primaderma Center (Shopee & Tokopedia lewat Jubelio)

| | |
|---|---|
| Tanggal | 25 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi (atas permintaan Direktur) |
| Status | Disetujui 25 Des 2026 — dikerjakan **3 PR** (§9) |
| Berlaku sejak | rilis berikutnya setelah PR 1 (**migrasi 110**) |
| Menambah | [Sinkron Jubelio PDC](../RANCANGAN-PDC.md) §4 — dulu hanya kanal POS (keputusan 11 Des 2026: marketplace tidak ditarik) |
| Mencontoh | [Analitik PDC](2026-12-23-analitik-pdc.md) (filter & ringkasan), Analitik Retail tab Produktivitas (peta panas hari × jam) |
| Ditahan | Sentimen ulasan toko online (dibahas 25 Des 2026, ditunda pemilik) |

## 1. Masalah

Direktur ingin membangun **database customer online**: siapa yang belanja di Shopee & Tokopedia, di mana domisilinya (minimal
kecamatan), apa saja yang dibeli dan seberapa sering, kapan jam ramai belanja, dan daerah mana yang paling banyak membeli —
lalu bisa disaring untuk keperluan promo. Saat ini Prima Field hanya menarik penjualan **POS toko fisik** dari Jubelio; pesanan
marketplace tidak masuk sama sekali.

## 2. Keputusan pemilik (25 Des 2026)

| Hal | Pilihan | Dipilih |
|---|---|---|
| Sumber data | a. **API Jubelio** (otomatis, ikut cron yang ada) · b. unggah CSV Seller Center | **a** |
| Perusahaan Jubelio | **ELOK MUKTI JAYA** (sama dengan POS PDC — satu akun, satu sinkron) | — |
| Kanal | **SHOPEE – Primaderma Official Store**, **Shop \| Tokopedia – Primaderma**, dan **TOKOPEDIA – Primaderma (TTS)** | semua tiga |
| Riwayat | a. **semua riwayat yang ada di Jubelio** (sejak toko terhubung, akhir Jul 2025) · b. sejak tanggal tertentu | **a** |
| Tempat data | a. **daftar Pembeli Online terpisah**, ditautkan ke customer bila nomornya diketahui · b. langsung ke Data Customer | **a** |
| Pesanan yang dihitung | hanya status **Pesanan Selesai** (daftar `sales/orders/completed` Jubelio); grafik penanda Laporan juga pesanan yang masih berjalan (migrasi 116, 27 Des 2026) | — |
| Identitas Tokopedia | username tidak tersedia → tampil **nama tersamar + ID pembeli** | setuju |
| Kecamatan yang tidak cocok tabel wilayah | a. **tampil dengan nama aslinya** dulu · b. halaman padanan wilayah sekarang | **a** |
| Yang boleh melihat | **Admin, Admin PDC, Supervisor PDC** | — |
| Nomor HP / blast WA | **tidak** dari marketplace (tersamar & dilarang dipakai ulang tanpa izin, UU PDP 27/2022); lewat program member opt-in, **terpisah** | — |
| Omzet | **nilai barang setelah diskon, tanpa ongkir** (jumlah baris barang); grand total & ongkir tetap disimpan | setuju |

## 3. Hasil uji baca API (25 Des 2026, hanya-baca, tanpa data pribadi)

Dijalankan dengan controller CLI sementara (dihapus setelah dipakai); keluarannya hanya nama kolom, jumlah, dan status
*terisi / tersamar / kosong*.

| Data per pesanan | Shopee | Shop \| Tokopedia & TOKOPEDIA (TTS) |
|---|---|---|
| `buyer_id` (ID pembeli marketplace) | selalu terisi, unik per pembeli, sama di pembelian ulang | sama |
| `username` | terisi | **kosong** |
| `customer_name` | terisi | **tersamar** (mis. `a***i`) |
| `shipping_phone`, `contact.phone` | **tersamar** | **tersamar** |
| `shipping_city` → kabupaten/kota kita | ±93% cocok | ±70–83% cocok |
| `shipping_area` → kecamatan (di dalam kota yang cocok) | ±85% cocok | ±35–50% cocok persis |
| `shipping_province`, `shipping_post_code` | terisi | terisi (kode pos kadang tersamar) |
| Waktu pesanan, sub total, diskon, ongkir, grand total, kurir, COD | terisi | terisi |
| `items[].item_code` | **sama dengan kode barang POS** (100% di sampel) | sama |
| Order lama (Agu 2025, Jan 2026) | masih lengkap | masih lengkap |

Catatan: daftar order (`sales/orders/completed`) **tidak** memuat `contact_id`/`buyer_id`/wilayah — semuanya harus dibaca dari
detail order (`sales/orders/{id}`), satu permintaan per pesanan. Ini menentukan cara sinkron (§5).

## 4. Data yang disimpan (migrasi 110)

Prinsip **data minimal**: yang disimpan hanya yang dipakai untuk analitik & filter. **Tidak disimpan:** alamat lengkap,
nama penerima, nomor HP (memang tersamar), catatan pesanan.

**`online_buyers`** — satu baris per pembeli per platform
- `id`, `platform` (`shopee` | `tokopedia` — dua kanal Tokopedia digabung karena memakai ID pembeli yang sama jenisnya),
  `buyer_id` (UNIQUE bersama `platform`), `username` (Shopee), `nama` (apa adanya dari Jubelio; Tokopedia tersamar)
- Domisili dari pesanan **terakhir**: `provinsi`, `kota`, `kecamatan` (teks asli), `kabupaten_kode`, `kecamatan_kode` (bila cocok
  `wil_kabupaten` / `wil_kecamatan`)
- Ringkasan (diperbarui setiap pesanan baru): `pesanan_pertama`, `pesanan_terakhir`, `jumlah_pesanan`, `total_belanja`
- Tautan: `customer_id` (NULL), `ditautkan_oleh`, `ditautkan_pada`

**`online_orders`** — satu baris per pesanan selesai
- `salesorder_id` (PK, id Jubelio), `salesorder_no`, `toko` (kanal Jubelio), `online_buyer_id`, `tanggal` (waktu pesanan dibuat —
  untuk peta panas jam), `nilai_barang`, `sub_total`, `diskon`, `ongkir`, `grand_total`, `kurir`, `cod`
- Wilayah pesanan itu (teks + kode bila cocok) — peta area dihitung per pesanan, bukan hanya domisili terakhir
- `diubah_jubelio`, `disinkron_pada`

**`online_order_items`** — `salesorder_id`, `kode_barang`, `nama_barang`, `qty`, `harga`, `diskon`, `jumlah` (sama dengan
`jubelio_order_items` POS, sehingga kode barang bisa dibandingkan langsung)

Tabel POS (`jubelio_orders` dkk.) **tidak diubah** — semua laporan PDC yang ada (Penjualan, Analitik, Follow up, Kinerja penjual)
tetap hanya POS.

## 5. Sinkron (PR 1)

- **Ikut cron Jubelio yang sudah ada** (`25 * * * *`, `php index.php cron jubelio`): setelah sinkron POS selesai, tahap kedua
  menarik pesanan online (hanya bila POS berhasil). Login Jubelio yang sama, kunci MySQL sendiri. **Tidak ada cron baru di cPanel.**
- Kanal online ditentukan dari `channel_name` / `store_name` di `config/jubelio.php` (`kanal_online`), sehingga kanal lain
  (INTERNAL, JUBELIO STORE) tidak ikut.
- **Pesanan baru & berubah**: jendela 31 hari ke belakang setiap jam (pesanan sering ditandai selesai beberapa hari setelah dibuat);
  detail hanya dibaca untuk pesanan baru atau yang `last_modified`-nya berubah.
- **Riwayat lama**: ditarik mundur 31 hari per langkah sampai pesanan tertua, dengan **batas per jalan** (300 detail order atau
  ±4 menit) agar tidak melewati batas waktu PHP hosting. Perkiraan riwayat penuh selesai dalam **beberapa hari** cron berjalan.
- Tercatat di `jubelio_sync_runs` (jenis `online`) dengan kursor sendiri; kartu kesehatan seperti POS (merah bila sukses terakhir
  > 3 jam atau 3 gagal berturut-turut). Kartu status di *Pengaturan PDC → Jubelio* menampilkan "riwayat online sudah ditarik sampai
  tanggal …".
- Salah perusahaan (pelajaran 23 Des 2026): bila akun Jubelio sedang di perusahaan lain, tahap online ikut berhenti dengan pesan
  yang sama seperti POS.

## 6. Menu Pembeli Online (PR 2) — `/pdc/online`

Unit Primaderma Center, bagian *Pelanggan*. Izin baru **`pdc.online`** (Admin, Admin PDC, Supervisor PDC).

1. **Ringkasan periode**: pembeli, pembeli baru (pesanan pertama di periode), pembeli ulang (% dari pembeli), pesanan, omzet, rata-rata
   belanja per pesanan — dibanding periode sebelumnya; pemilih periode sama dengan Analitik PDC.
2. **Saringan**: kanal/toko · produk dibeli · provinsi → kota → kecamatan · jumlah pesanan (1 / 2–3 / ≥ 4) · total belanja (rentang) ·
   tidak belanja lagi ≥ 30 / 60 / 90 hari · baru / ulang · tertaut customer (ya / belum).
3. **Daftar** (20 per halaman): platform, username / nama, kota & kecamatan, jumlah pesanan, total belanja, pesanan terakhir.
4. **Ekspor Excel** hasil saringan — izin `pdc.export` yang sudah ada (Admin & Admin PDC), dicatat di log ekspor. Dipakai untuk
   broadcast **di dalam** aplikasi marketplace (diperbolehkan platform).
5. **Profil pembeli** (`/pdc/online/{id}`): ringkasan, domisili, riwayat pesanan & barangnya, produk yang paling sering dibeli,
   jarak rata-rata antarbelanja.
6. **Tautkan ke customer**: cari customer (nama / nomor) lalu tautkan — untuk pembeli yang menghubungi lewat WA dan menyebut
   username/nomor pesanannya. Setelah tertaut, riwayat online ikut tampil di tab *Riwayat belanja* profil Data Customer
   (bagian terpisah "Belanja online"). Tautan bisa dilepas; tercatat siapa & kapan.

## 7. Analitik PDC tab Online (PR 3) — `/pdc/analitik/online`

Izin sama (`pdc.online`); periode & saringan kanal ikut.

1. **Peta panas jam belanja**: hari × jam (waktu pesanan dibuat), per kanal atau gabungan; pilihan **bandingkan dengan toko fisik
   (POS)**. Sel paling ramai disorot, angka pesanan per sel.
2. **Peta area**: peringkat **provinsi → kota → kecamatan** (klik untuk turun tingkat) dengan batang intensitas: pembeli, pesanan,
   omzet, pembeli ulang. Kecamatan yang tidak cocok tabel wilayah tetap tampil dengan nama aslinya (ditandai).
3. **Tren bulanan**: omzet & pesanan per kanal, pembeli baru vs ulang.
4. **Produk terlaris online** per kanal (qty & nilai) + perbandingan singkat dengan toko fisik (kode barang sama).

Peta wilayah bergambar (choropleth) **belum** — butuh berkas batas wilayah & pustaka peta; dipertimbangkan setelah data berjalan.

## 8. Privasi & keamanan

- Hanya Admin, Admin PDC, Supervisor PDC yang melihat; ekspor hanya Admin & Admin PDC, tercatat.
- Data marketplace dipakai untuk **analitik internal & promo di dalam platform**. Kontak WA di luar platform hanya untuk pembeli
  yang **menautkan dirinya** (customer dengan nomor & persetujuan WA yang sudah ada, atau program member nanti); tanda *jangan
  dihubungi* tetap berlaku.
- Uji otomatis memakai **data fiktif** (Jubelio tiruan `file://` seperti uji sinkron POS); tidak ada contoh data asli di repo.

## 9. Pembagian kerja

| PR | Isi | Migrasi |
|---|---|---|
| **1. Sinkron online** | tabel §4, izin `pdc.online`, tahap online di cron Jubelio (baru + riwayat mundur), kartu status & kesehatan, uji dengan Jubelio tiruan | **110** |
| **2. Menu Pembeli Online** | ringkasan, saringan, daftar, ekspor, profil, tautkan ke customer + bagian "Belanja online" di profil customer | — (#179) |
| **3. Analitik tab Online** | peta panas jam (+ banding POS), peta area bertingkat, tren, produk terlaris online | — (selesai) |

Setiap PR: uji unit + e2e, data uji besar (perkiraan ±2 tahun, puluhan ribu pesanan fiktif) untuk memastikan halaman tetap cepat.

## 10. Di luar lingkup (dicatat untuk nanti)

- **Program member opt-in** (QR di paket → nomor WA + username + persetujuan) — sumber nomor HP yang sah untuk blast WA.
- **Padanan wilayah** manual untuk kecamatan Tokopedia yang tidak cocok.
- **Sentimen ulasan** (ditahan pemilik 25 Des 2026; jalur yang dibahas: bookmarklet semi-otomatis dari Seller Center atau API
  resmi kategori *in-house*; **bukan** scraper yang menembus perlindungan marketplace).
- Kanal TikTok Shop murni (bila nanti terhubung ke Jubelio) — cukup ditambahkan di `kanal_online`.
