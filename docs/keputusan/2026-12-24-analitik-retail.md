# Lembar keputusan — Menu Analitik Retail (Tahap A: Produk · B: Sample & tester · C: Toko & wilayah)

| | |
|---|---|
| Tanggal | 24 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi |
| Status | **Disetujui 24 Des 2026** — semua usulan §7 diterima. Tahap A (Produk) selesai #164 tanpa migrasi; Tahap B (Sample & tester) selesai #165 dengan migrasi 107 (`products.produk_jual_id`, diisi di Data Master → Produk); Tahap C (Toko & wilayah) selesai tanpa migrasi — *Tanpa BA* diartikan toko yang tidak ditutup pabrik tetapi belum punya BA aktif (menurut aturan penugasan #69 toko aktif selalu punya BA) |
| Berlaku sejak | rilis setelah tiap tahap selesai |
| Menambah | Laporan Penjualan & Performa BA (sumber data sama: LogBook) |
| Mencontoh | [Analitik Primaderma Center](2026-12-23-analitik-pdc.md) (pola menu, tab, periode, grafik) |

## 1. Masalah

Menu Retail yang ada menjawab "berapa" per BA: *Laporan Penjualan* (KPI per BA, grafik harian, tabel qty per produk/sample),
*Performa BA* (peringkat & detail BA) dan *Target & KPI*. Pemilik ingin menjawab pertanyaan yang lebih dalam:

- **Sample & tester** — sample mana yang benar-benar menghasilkan pembelian, dan mana yang terbuang? Sample diminta lewat surat
  permohonan, jadi tiap pcs adalah biaya.
- **Produk** — produk mana yang naik atau melambat, apa yang dibeli bersama, siapa pembelinya, di kota/retailer mana laku?
- **Toko & wilayah** — toko mana yang produktif atau menurun, toko aktif mana yang sepi, dari mana customer tiap toko datang?

PDC sudah punya menu Analitik; Retail belum. Retail berbeda dari PDC: banyak toko, kota, retailer dan BA, ada sample & tester,
dan penjualannya **dicatat BA di LogBook**, bukan kasir.

## 2. Batas data (berlaku untuk semua tahap)

- **Penjualan = yang dicatat BA di LogBook** (`logbook_items` jenis *Purchase*), bukan penjualan kasir toko. Analitik mengukur hasil
  kerja BA dan customer yang dilayani, bukan total penjualan toko. API pabrik tidak mengirim data penjualan.
- **Nilai** = Σ qty × harga saat dicatat (`harga_satuan`; data lama tanpa salinan harga memakai harga produk saat ini) — rumus yang
  sama dengan Target & KPI dan Laporan Penjualan, supaya angkanya cocok.
- **Customer** dikenali dari `customer_id` (nomor HP). LogBook yang diedit Admin (#159) dibaca dalam keadaan terkini.
- **Wilayah** mengikuti aturan yang ada: TL = kota tugasnya, Manager Retail = nasional (`wilayah.nasional`; bila dicabut → kota
  tugasnya), Admin = semua. Toko PDC (`stores.unit = 'pdc'`) tidak ikut.
- **Angka kecil**: persentase selalu tampil bersama penyebutnya (mis. "40% · 2 dari 5"); baris dengan penyebut < 5 diberi tanda
  *data sedikit* dan tidak dipakai untuk peringkat.

## 3. Kerangka bersama (dibangun di Tahap A)

> Menu **Analitik** di bagian *Kinerja* sidebar Retail (setelah *Target & KPI*), URL `/analitik`, ikon tren naik.
> Tiga tab: **Produk** (`/analitik`) · **Sample & tester** (`/analitik/sample`) · **Toko** (`/analitik/toko`); baris tab dibuat
> di Tahap B (Tahap A hanya punya satu halaman).
>
> - **Periode** sama dengan Analitik PDC (bulan ini, bulan lalu, 3 bulan, 12 bulan, rentang sendiri; dibanding periode sebelumnya yang sama
>   panjang). Partial `_period` & `Sales_period` dipakai bersama, dipindah dari `views/pdc/` ke folder umum.
> - **Saringan wilayah**: kota (hanya bila wilayahnya > 1 kota), retailer, toko. Ikut pindah tab bersama periode. Semua saringan lewat
>   GET, bisa dibagikan sebagai tautan.
> - **Ekspor Excel** tabel utama tiap tab (izin `laporan.export`, tercatat di Log Ekspor).
> - Tabel produk di *Laporan Penjualan* menautkan ke detail produk di Analitik.

## 4. Tahap A — Produk (tanpa migrasi; izin `performa.view` sesuai keputusan no. 1)

> 1. **Ringkasan** (vs periode lalu): unit terjual, nilai, jenis produk terjual, kunjungan berisi pembelian, rata-rata nilai per
>    kunjungan yang membeli.
> 2. **Semua produk** (produk Jual) — urut *Nilai* (bawaan) atau *Unit*: unit, nilai, kontribusi % dengan batang, kunjungan &
>    customer, **sebaran toko** (dijual di n dari m toko aktif di wilayah), perubahan vs periode lalu, **beli ulang** = % pembeli
>    periode ini yang membeli produk itu di dua hari berbeda atau lebih (riwayat sejak awal data) + jeda rata-rata.
> 3. **Produk yang melambat**: unit turun ≥ 50% dibanding periode lalu, hanya produk yang periode lalu terjual ≥ 5 pcs (termasuk yang
>    tidak terjual sama sekali periode ini).
> 4. **Sering dibeli bersama**: pasangan produk dalam satu LogBook, minimal 3 LogBook, 10 teratas, dengan % dari LogBook produk
>    pertama.
> 5. **Detail produk** (`/analitik/produk/<id>`): angka utama, grafik unit & nilai per hari/bulan, **per kota** dan **10 toko
>    teratas**, per BA, **profil pembeli** (gender, kelompok usia, tipe kulit, kebutuhan kulit terbanyak), produk pendamping, dan
>    sample yang paling sering diberikan ≤ 30 hari sebelum pembelian pertama produk ini.

## 5. Tahap B — Sample & tester

> Definisi: **pemberian sample** = LogBook yang berisi item *Sample* (customer, tanggal, toko, BA, produk sample, pcs).
> **Membeli** = LogBook berisi *Purchase* dari customer yang sama di toko Retail mana pun.
>
> 1. **Ringkasan**: pcs sample terpakai, kunjungan dengan sample, customer yang menerima sample;
>    - **langsung membeli** = % kunjungan dengan sample yang juga berisi pembelian;
>    - **membeli ≤ 30 hari** = % pemberian sample yang diikuti pembelian dalam 30 hari (termasuk kunjungan itu). Hanya dihitung dari
>      pemberian yang jendela 30 harinya sudah lewat; yang belum ditandai *masih berjalan*;
>    - **pembanding**: % membeli pada kunjungan **tanpa** sample & tester di periode yang sama, dipisah customer baru / lama — supaya
>      terlihat apakah sample benar-benar menaikkan pembelian, bukan sekadar diberikan ke customer yang memang akan membeli.
> 2. **Per produk sample**: pemberian, pcs, langsung membeli %, membeli ≤ 30 hari %, **pcs sample per 1 pembeli** (makin kecil
>    makin efisien), 3 produk Jual yang paling sering dibeli sesudahnya. Bila tautan sample → produk Jual disetujui (§7 no. 2):
>    juga **% yang membeli produk aslinya**.
> 3. **Per BA** dan **per toko**: pcs sample, pemberian, membeli ≤ 30 hari %, pcs per 1 pembeli — diurutkan dari yang paling boros
>    (banyak pcs, sedikit pembeli) supaya mudah dibina.
> 4. **Tester**: kunjungan yang memakai tester, % langsung membeli, dibanding kunjungan tanpa tester; per produk tester.
> 5. **Stok sample** per toko (dari buku stok): sample masuk di periode vs terpakai di LogBook, sisa stok saat ini — menunjukkan toko
>    yang meminta sample lebih banyak daripada yang dipakai.

## 6. Tahap C — Toko & wilayah

> 1. **Tabel toko** (vs periode lalu): hari kerja BA (`visits`), kunjungan, kunjungan per hari kerja, customer baru, konversi
>    (kunjungan yang membeli ÷ kunjungan), nilai, nilai per kunjungan, pcs sample. Penanda:
>    - **Menurun** — nilai turun ≥ 30% dan periode lalu ≥ 5 kunjungan;
>    - **Sepi** — toko aktif yang punya BA ditugaskan (`store_ba`) tetapi tanpa LogBook di periode ini;
>    - **Tanpa BA** — toko aktif tanpa penugasan BA (tautan ke Penugasan BA).
> 2. **Per kota** dan **per retailer**: jumlah toko aktif, kunjungan, customer baru, konversi, nilai, nilai per toko.
> 3. **Detail toko** (`/analitik/toko/<id>`): grafik kunjungan & nilai, BA yang bertugas dan kontribusinya, produk terlaris,
>    **asal customer** (kecamatan dari data customer, 10 teratas + % dari kab/kota yang sama dengan toko vs luar kota; customer tanpa
>    kecamatan dihitung terpisah), dan **peluang produk** = produk 10 terlaris di kota itu yang belum terjual di toko ini selama
>    periode.

## 7. Perlu keputusan

| No. | Hal | Pilihan | Usulan |
|---|---|---|---|
| 1 | Izin melihat Analitik | a. pakai `performa.view` (TL, Manager Retail, Admin; tanpa migrasi) · b. izin baru `analitik.view` (migrasi kecil; bisa dicabut terpisah dari Performa BA) | **a** — pemegangnya sama persis dengan yang perlu melihat; BA tidak |
| 2 | Tautan sample → produk Jual | a. tanpa tautan (hanya "produk yang dibeli sesudahnya") · b. kolom baru di *Data Master → Produk* untuk produk Sample/Tester: "produk Jual aslinya" (migrasi kecil, Admin mengisi sekali) | **b** — tanpa tautan, angka terpenting ("sample X berujung membeli X?") tidak bisa dihitung |
| 3 | Jendela "membeli sesudah sample" | 14 · 30 · 60 hari | **30 hari** (tetap, satu angka; mudah dibandingkan antarbulan) |
| 4 | Pembelian di Primaderma Center ikut dihitung | a. hanya LogBook Retail · b. ikut order kasir PDC (data customer bersama) | **a** — PDC punya kasir & analitik sendiri; mencampur dua sumber membuat angka sulit dijelaskan |
| 5 | Urutan pengerjaan | A Produk → B Sample → C Toko · B Sample dulu | **A → B → C** — Tahap A membangun kerangka (menu, tab, periode, saringan) yang dipakai dua tahap lain |
| 6 | Peta lokasi toko (latitude/longitude) | sekarang · nanti | **nanti** — butuh layanan peta dari luar (CSP & privasi); tabel per kota/kecamatan dulu |

## 8. Di luar lingkup (bisa jadi tahap berikutnya)

- Retensi & kohort customer Retail, demografi vs produk secara umum.
- Peta panas hari × jam kunjungan dan produktivitas per hari hadir (absensi pabrik × LogBook).
- Topik edukasi → pembelian.
- Hasil follow up WA Retail (terkirim → kembali membeli) dan *follow up dari hasil filter*.
- Analitik kulit Mark-Vu (menunggu data cukup).

## 9. Catatan teknis

- Tanpa *window function* (versi MySQL server belum pasti); beli ulang & jendela 30 hari dihitung di PHP dari baris unik
  (produk/customer, tanggal), mengikuti `Pdc_item_analytics_model::repeat_stats`.
- Kueri membaca ringkasan per LogBook (`logbooks.tanggal`, `membeli`, `terjual`, `nilai`, `sample`, `tester`; migrasi 029/031)
  bila cukup, dan `logbook_items` hanya untuk rincian per produk. Uji kinerja dengan data besar (`run.sh` data 2 tahun, seperti uji
  26 Okt 2026) sebelum tiap tahap dirilis; target halaman < 1 dtk untuk periode 3 bulan.
  *Hasil 24 Des 2026* (92 rb LogBook, 2 tahun): periode 3 bulan Produk ±0,6 dtk, Sample ±0,4 dtk, Toko ≤ 0,5 dtk — target tercapai
  setelah PR kinerja (rincian di [FITUR.md §10](../FITUR.md#10-kinerja-dengan-data-besar)).
- Model terpisah per tab (`Retail_product_analytics_model`, `Retail_sample_analytics_model`, `Retail_store_analytics_model`) +
  satu library saringan wilayah; grafik batang memakai partial PDC yang dipindah ke folder umum.
- Uji: e2e per tab (angka dari data fiktif yang dihitung tangan, saringan wilayah TL vs MR, ekspor, aksesibilitas) + unit untuk
  beli ulang, jendela 30 hari, dan penanda toko.
- Dampak ke [ATURAN-AKSES.md](../ATURAN-AKSES.md): satu baris baru *Analitik Retail* (sesuai keputusan no. 1).
