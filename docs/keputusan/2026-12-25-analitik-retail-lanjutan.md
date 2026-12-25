# Lembar keputusan — Analitik Retail lanjutan (D: Pelanggan · E: Produktivitas BA · F: Follow up · G: Stok)

| | |
|---|---|
| Tanggal | 25 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi |
| Status | Disetujui 25 Des 2026, dikerjakan dalam **satu PR** |
| Berlaku sejak | rilis berikutnya (**migrasi 109**) |
| Melanjutkan | [Analitik Retail A–C](2026-12-24-analitik-retail.md) §8 "di luar lingkup" |
| Mencontoh | [Analitik PDC](2026-12-23-analitik-pdc.md) tahap D (hasil kampanye) & E (retensi), follow up dari hasil filter |

## 1. Masalah

Menu Analitik Retail (tab Produk, Sample & tester, Toko) menjawab *apa* yang laku dan *di mana*. Pemilik ingin menjawab juga:

- **Pelanggan** — dari customer baru bulan X, berapa yang kembali? Bertambah customer baru atau loyal? Siapa pembeli tiap produk?
  Berapa customer yang belanja di lebih dari satu toko?
- **Produktivitas BA** — kapan toko ramai (hari × jam)? Hari hadir tanpa LogBook? Topik edukasi mana yang berujung pembelian?
- **Follow up WA** — follow up yang terkirim, berapa yang kembali membeli dalam 14 hari, per pemicu dan per BA? Plus membuat
  follow up massal dari hasil filter, seperti di PDC.
- **Stok** — kecepatan barang keluar & perkiraan sisa hari stok, stok yang tidak bergerak, pola selisih opname, lama permohonan.

## 2. Keputusan pemilik (25 Des 2026)

| Hal | Pilihan | Dipilih |
|---|---|---|
| "Kembali" di kohort | a. **datang lagi** (LogBook baru di hari lain, toko Retail mana pun) + kolom *membeli* · b. hanya kembali membeli | **a** |
| Follow up dari hasil filter | a. **masuk ke BA terakhir yang melayani** (BA aktif / penggantinya); tanpa BA aktif → dilewati · b. tunda | **a** |
| Pola selisih opname di tab Stok | a. **hanya pemegang Selisih Stok** (Admin & MR, sesuai #176) · b. semua yang membuka Analitik | **a** |
| Pengerjaan | a. satu PR per tahap · b. **satu PR besar** | **b** |

## 3. Batas data (sama dengan tahap A–C)

- Sumber = LogBook toko Retail (`stores.unit = 'lapangan'`), **bukan** kasir PDC. Nilai = qty × harga saat dicatat.
- Wilayah: TL = kotanya, Manager Retail = nasional, Admin = semua; saringan periode + kota / retailer / toko ikut pindah tab.
- Persentase selalu bersama penyebutnya; penyebut < 5 diberi tanda *data sedikit*.
- Izin melihat semua tab: `performa.view` (TL, MR, Admin) — tanpa izin baru.

## 4. Tab Pelanggan (`/analitik/pelanggan`)

1. **Ringkasan** (periode & saringan): customer dilayani, customer baru (kunjungan pertama di Retail), customer kembali, rata-rata
   hari datang per customer.
2. **Kohort 12 bulan** (s.d. akhir periode): customer yang kunjungan **pertama**-nya di Retail jatuh di bulan itu (di toko dalam
   saringan) → % **datang lagi** ≤ 30 / 60 / 90 hari (hari kunjungan kedua, toko Retail mana pun) dan, di bawahnya, % yang
   **membeli** di kunjungan berikutnya dalam jendela yang sama. Hanya dihitung dari customer yang jendelanya sudah lewat (seperti PDC).
3. **Tren baru vs loyal** per bulan: customer yang datang di bulan itu dipisah *Baru* (kunjungan pertama bulan itu), *Kembali*
   (sudah pernah datang, total < 3 hari datang), *Loyal* (≥ 3 hari datang sampai akhir bulan itu).
4. **Profil pembeli × produk**: untuk gender, kelompok usia, tipe kulit, kebutuhan kulit — jumlah pembeli dan 3 produk yang paling
   banyak dibeli kelompok itu (% pembeli kelompok).
5. **Belanja di lebih dari satu toko**: pembeli periode ini yang sepanjang riwayatnya membeli di ≥ 2 toko Retail; pasangan toko yang
   paling sering berbagi customer, dan daftar customernya.
6. **Ajak kembali** (pencarian customer): customer yang datang di periode & saringan, dipersempit dengan produk dibeli, tidak datang
   lagi ≥ 30/60/90 hari, hanya sekali datang, gender, kelompok usia, tipe kulit → jumlah + daftar, lalu tombol **Buat follow up**.

## 5. Tab Produktivitas BA (`/analitik/produktivitas`)

1. **Peta panas hari × jam** kunjungan (jam kunjungan di LogBook) + konversi per sel — untuk menyusun jadwal BA.
2. **Hadir × LogBook** per BA: hari hadir = absensi pabrik **valid** yang sudah tertaut ke akun & toko (Jadwal & Kehadiran) di toko
   dalam saringan; hari hadir tanpa LogBook (dengan tanggal-tanggal terakhirnya); kunjungan & nilai per hari hadir. Absensi yang belum
   tertaut ditampilkan jumlahnya saja (tidak bisa dihitung per BA).
3. **Topik edukasi → pembelian**: topik dipecah per koma, disamakan huruf besar-kecil & spasinya; per topik: kunjungan, % membeli,
   nilai per kunjungan, dibanding rata-rata semua kunjungan.

## 6. Tab Follow up (`/analitik/follow-up`)

1. Follow up Retail yang **terkirim** di periode (tanggal terkirim), toko follow up dalam saringan.
2. **Kembali membeli ≤ 14 hari** = ada LogBook berisi pembelian dari customer itu di toko Retail mana pun, dicatat setelah pesan
   terkirim dan paling lambat 14 hari kemudian; nilai pembeliannya dijumlahkan. Hanya dari follow up yang 14 harinya sudah lewat; yang
   belum = *masih berjalan*. Juga ditampilkan status yang ditandai BA (dibalas, membeli).
3. Rincian **per pemicu** (dari LogBook, manual, setelah sample, setelah membeli, lama tidak datang, ulang tahun, **dari analitik**)
   dan **per BA**.
4. **Buat follow up dari hasil filter** (`/analitik/follow-up/buat`): dari pencarian *Ajak kembali* di tab Pelanggan. Tiap customer
   dibuatkan satu follow up *direncanakan* (sumber baru `analitik`, **migrasi 109**) milik **BA aktif yang terakhir mencatat
   LogBook-nya** (BA nonaktif → penggantinya di toko itu, aturan follow up 2B). Template = template **bersama** yang aktif; pesan
   dirangkai saat dibuka BA. Dilewati: meminta tidak dihubungi, nomor WhatsApp tidak sah, tanpa BA aktif, (bawaan) masih punya
   follow up terbuka. Paling banyak 300 sekali buat. Izin baru `followup.analitik` (Admin, Manager Retail, TL — wilayahnya).

## 7. Tab Stok (`/analitik/stok`)

1. **Kecepatan keluar & sisa hari**: barang keluar lewat LogBook (buku stok) di periode ÷ jumlah hari periode = rata-rata per hari;
   sisa hari = stok sekarang ÷ rata-rata per hari. Daftar *hampir habis* (≤ 14 hari) dan ringkasan per toko.
2. **Stok tidak bergerak**: stok > 0 tanpa barang keluar dalam 60 hari terakhir (dihitung dari hari ini), nilai stok terbesar dulu.
3. **Pola selisih opname** per toko (hanya pemegang izin Selisih Stok — Admin & MR): kejadian, pcs, nilai, alasan terbanyak,
   hasil cek, dibanding periode lalu; tautan ke Rekap selisih.
4. **Lama permohonan**: surat yang dibuat di periode — rata-rata hari dibuat → diputuskan, diputuskan → diterima, total; surat
   disetujui yang belum diterima > 7 hari; per kota dan per toko.

## 8. Akibat

- **Migrasi 109**: `retail_followups.sumber` + nilai `analitik`; izin `followup.analitik` (Admin, Manager Retail, TL).
- Tab Analitik menjadi tujuh: Produk · Sample & tester · Toko · Pelanggan · Produktivitas BA · Follow up · Stok.
- Model baru per tab (`Retail_customer_analytics_model`, `Retail_ba_analytics_model`, `Retail_followup_analytics_model`,
  `Retail_stock_analytics_model`) + `Retail_followup_campaign_model` & saringan `Retail_customer_filter`.
- Uji: unit (kohort, tren, topik, peta panas, sisa hari, hasil follow up, alasan dilewati) + e2e per tab dengan data fiktif.
