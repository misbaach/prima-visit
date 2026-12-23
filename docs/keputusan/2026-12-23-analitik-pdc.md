# Lembar keputusan — Menu Analitik Primaderma Center (Tahap A: Barang · B: Transaksi · C: Follow up)

| | |
|---|---|
| Tanggal | 23 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi |
| Status | Disetujui — tahap A & B tanpa migrasi; tahap C migrasi 099 |
| Berlaku sejak | rilis berikutnya |
| Menambah | [Penjualan PDC](2026-12-14-penjualan-pdc.md) (sumber data sama: order POS Jubelio yang sudah disinkron) |
| Dilanjutkan | [Hasil kampanye & retensi](2026-12-23-kampanye-retensi-pdc.md) (tahap D migrasi 100, tahap E) |

## 1. Masalah

Menu *Penjualan* hanya menampilkan 5 barang terlaris. Tim PDC ingin tahu lebih dalam: barang mana yang paling banyak keluar
(qty) dan paling besar nilainya (rupiah), siapa pembelinya, barang mana yang melambat, dan barang apa yang sering dibeli
bersama. Selain itu tim ingin menyaring transaksi (mis. belanja di atas Rp200.000) dan menjadikan hasilnya follow up WhatsApp.

## 2. Pilihan

| Hal | Pilihan | Dipilih |
|---|---|---|
| Letak | a. bagian baru di *Penjualan* · b. menu baru *Analitik* | **b** |
| Analitik barang | detail per barang · sering dibeli bersama · barang melambat · pembeli ulang per barang | **semua** |
| Filter transaksi | nominal & jumlah barang · barang & penjual · pelanggan (baru/lama, gender, usia, segmen, punya nomor) · hari & jam | **semua** |
| Hasil filter | ekspor Excel · buka profil pelanggan · jadikan follow up WA | **semua** |
| Pembagian kerja | satu PR besar · tiga PR | **tiga PR**: A Barang, B Transaksi, C Follow up dari hasil filter |

## 3. Keputusan (Tahap A — PR ini)

> Menu **Analitik** (`/pdc/analitik`, ikon tren naik, setelah *Penjualan*), izin `pdc.sales` (Admin, Admin PDC, Supervisor PDC).
> Periode sama dengan *Penjualan* (`_period` dipakai bersama; dibanding periode sebelumnya yang sama panjang).
>
> 1. **Ringkasan**: qty keluar (rata-rata per transaksi), nominal barang (setelah diskon per barang), jenis barang terjual,
>    transaksi yang berisi barang.
> 2. **Semua barang** — urut *Nominal* (bawaan) atau *Qty keluar*: qty, nominal (+ diskon), kontribusi % dengan batang,
>    transaksi & pembeli, harga rata-rata, perubahan vs periode lalu, **beli ulang** = % pembeli periode ini yang membeli
>    barang itu di dua hari berbeda atau lebih (riwayat sejak awal data) + jeda rata-rata antar pembelian.
> 3. **Barang yang melambat**: qty turun ≥ 50% dibanding periode lalu, hanya barang yang periode lalu terjual ≥ 3 pcs
>    (termasuk yang tidak terjual sama sekali periode ini).
> 4. **Sering dibeli bersama**: pasangan barang dalam satu transaksi, minimal 2 transaksi, 10 teratas, dengan % dari
>    transaksi barang pertama.
> 5. **Detail barang** (`/pdc/analitik/barang?b=<kode>`): angka utama, grafik qty & nominal per hari/bulan, 10 pembeli
>    terbanyak (tautan ke profil Data Customer), per penjual (termasuk *tanpa penjual*), dan barang pendampingnya.
>
> Barang dikenali dari **kode barang**; barang tanpa kode memakai namanya (`#nama`). Nominal = kolom `jumlah` per baris
> barang (sudah dipotong diskon barang; diskon order/ongkir tidak dibagi ke barang), sehingga totalnya bisa berbeda dari
> omzet *Penjualan* (grand total order).

## 4. Keputusan Tahap B — tab Transaksi

> Halaman Analitik punya dua tab: **Barang** (`/pdc/analitik`) dan **Transaksi** (`/pdc/analitik/transaksi`); periode ikut pindah
> tab, tab Transaksi tanpa tombol Kembali. Filter (GET, bisa dibagikan sebagai tautan; masukan tidak sah diabaikan —
> `libraries/Pdc_order_filter.php`):
>
> | Kelompok | Filter |
> |---|---|
> | Transaksi | belanja minimal / maksimal (Rp, grand total order; "200.000" dibaca 200000, min > maks ditukar) · jumlah barang minimal (pcs) · berisi barang · penjual (termasuk *tanpa penjual*) |
> | Pelanggan | pembeli: *baru* (belanja PDC pertamanya di periode ini), *lama*, *semua yang punya nomor*, *tanpa nomor* · gender (termasuk *belum diisi*) · usia (< 25, 25–34, 35–44, ≥ 45, belum diisi; umur hari ini) · segmen saat ini (Rfm_segment) |
> | Waktu | hari (Senin–Minggu) · jam dari–sampai |
>
> Filter data pelanggan otomatis mengeluarkan transaksi tanpa nomor. Hasil:
> 1. **Label filter aktif** (× untuk menghapus satu) + *Contoh cepat*: Belanja ≥ Rp200 rb, ≥ 3 barang, Pelanggan baru, Pembeli umum.
> 2. **Ringkasan**: transaksi, omzet, rata-rata per transaksi (masing-masing vs periode lalu dengan filter sama; bila ada filter
>    juga "% dari semua transaksi/omzet periode ini"), pelanggan bernomor + transaksi tanpa nomor.
> 3. **Hari & jam ramai**: peta panas hari × jam (jam buka 09–18, selebar kartu; jam lain tampil hanya bila ada transaksi); kotak bisa dipilih untuk
>    menyaring hari & jam itu.
> 4. **Sebaran nominal**: < Rp100 rb, Rp100–199 rb, Rp200–499 rb, Rp500–999 rb, ≥ Rp1 jt (jumlah, %, omzet); baris bisa dipilih.
> 5. **Daftar** *Transaksi* (20 per halaman, terbaru dulu) atau *Pelanggan* (belanja terbesar dulu; segmen, gender · usia, angka
>    hanya dari transaksi yang cocok, tanda *Belanja pertama*, status WhatsApp, tautan profil).
> 6. **Ekspor Excel** daftar yang tampil (izin `pdc.export`: Admin & Admin PDC; tercatat di Log Ekspor) — transaksi: tanggal, jam,
>    no. order, customer, jenis pelanggan, gender, usia, segmen, penjual, jumlah & daftar barang, total; pelanggan: kode, nama,
>    no. HP, gender, usia, segmen, transaksi, belanja, belanja pertama, terakhir, status WhatsApp.

## 5. Keputusan Tahap C — follow up WhatsApp dari hasil filter (migrasi 099)

> Di tab Transaksi ada tombol **Follow up N pelanggan** (izin `pdc.serve`; halaman `/pdc/analitik/follow-up` butuh `pdc.sales` +
> `pdc.serve`, jadi BA PDC tidak). Halamannya membawa periode & filter yang sama dan berisi:
> 1. **Siapa yang dibuatkan**: N follow up dari M pelanggan bernomor; dilewati beserta jumlahnya — *meminta tidak dihubungi*,
>    *nomor WhatsApp tidak sah*, dan (bawaan) *masih punya follow up terbuka* (direncanakan / terkirim / dibalas, termasuk follow
>    up otomatis dari penjualan) supaya pelanggan tidak menerima dua pesan. Pelanggan yang belum tercatat setuju WA tetap dibuatkan
>    (aturan follow up PDC: hanya peringatan), dengan pemberitahuan jumlahnya.
> 2. **Atur follow up**: template pesan (aktif), tanggal (hari ini – setahun), **pemilik** (akun PDC aktif atau akun yang membuat;
>    tampil di "Milik saya", siapa pun di tim tetap bisa mengirim), pelanggan dengan follow up terbuka: *Lewati* / *Tetap buatkan*.
> 3. **Pratinjau** pesan 3 pelanggan pertama + daftar pelanggan (50 pertama, belanja terbesar dulu).
> 4. **Buat N follow up**: dihitung ulang dari filter yang sama lalu dibuat sekaligus dalam satu transaksi database; paling banyak
>    **300** sekali buat (lebih dari itu: persempit filter). Status *Direncanakan*, sumber **Dari analitik**, jejak atas nama
>    pembuat; lalu dibuka menu Follow up (tab Jatuh tempo / Terjadwal). BA tetap mengirim satu per satu dari sana.
>
> Isi variabel: {nama} = nama panggilan; {produk} = barang di transaksi cocok terbaru pelanggan itu (bila filter barang dipakai:
> barang itu); {tanggal_belanja} = tanggal transaksi itu; {cara_pakai} dari Pengaturan → Produk; {tanggal_cek} &
> {ringkasan_kulit} dari cek kulit terakhir; {nama_ba} diisi saat WhatsApp dibuka. Variabel yang datanya tidak ada dibiarkan
> tampil (sama dengan follow up otomatis) dan ditandai di pratinjau.

## 6. Catatan teknis

- Tanpa *window function* (versi MySQL server belum pasti); beli ulang dihitung di PHP dari baris unik (barang, customer,
  tanggal) — `Pdc_item_analytics_model::repeat_stats`, diuji di `tools/tests/unit/analitik_barang.php`.
- Grafik batang & pemilih periode dipisah jadi partial `views/pdc/_bar_chart.php` dan `views/pdc/_period.php`, dipakai
  *Penjualan* dan *Analitik*. `Sales_period::query()` menggantikan `Pdc_penjualan::_query()`.
- Tab Transaksi: `models/Pdc_order_analytics_model.php` (satu query dasar `_base` + kondisi per filter; segmen & baru/lama dari
  ringkasan belanja seumur customer), `views/pdc/analitik_transaksi.php`, `views/pdc/_analitik_tabs.php`.
  `Pdc_sales_model::items_of` dan `Pdc_salesman_model::people` kini publik/baru untuk dipakai bersama.
- Tahap C: `controllers/Pdc_analitik_follow_up.php`, `models/Pdc_followup_campaign_model.php` (plan, messages, create),
  `views/pdc/analitik_follow_up.php`; migrasi `099_pdc_follow_up_analitik.php` (`pdc_followups.sumber` + `analitik`).
- Uji: `tools/tests/e2e/pdc-analitik.js` (Barang), `pdc-analitik-follow-up.js` (Follow up) & `pdc-analitik-transaksi.js` (Transaksi: tiap filter, peta panas, sebaran,
  daftar, ekspor, aksesibilitas), unit `analitik_barang.php`, `analitik_transaksi.php` (filter, peta panas, sebaran) & `analitik_follow_up.php` (dilewati,
  variabel pesan).
