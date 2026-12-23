# Lembar keputusan — Menu Analitik Primaderma Center (Tahap A: Barang)

| | |
|---|---|
| Tanggal | 23 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi |
| Status | Disetujui — tanpa migrasi |
| Berlaku sejak | rilis berikutnya |
| Menambah | [Penjualan PDC](2026-12-14-penjualan-pdc.md) (sumber data sama: order POS Jubelio yang sudah disinkron) |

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

## 4. Tahap berikutnya

- **B — Transaksi**: tab baru di Analitik dengan semua filter di atas, ringkasan, daftar transaksi & pelanggan (tautan profil),
  peta panas hari × jam, ekspor Excel (izin `pdc.export`, tercatat di Log Ekspor).
- **C — Follow up**: pelanggan hasil filter dijadikan follow up WhatsApp (mengikuti aturan status kontak & templat yang ada).

## 5. Catatan teknis

- Tanpa *window function* (versi MySQL server belum pasti); beli ulang dihitung di PHP dari baris unik (barang, customer,
  tanggal) — `Pdc_item_analytics_model::repeat_stats`, diuji di `tools/tests/unit/analitik_barang.php`.
- Grafik batang & pemilih periode dipisah jadi partial `views/pdc/_bar_chart.php` dan `views/pdc/_period.php`, dipakai
  *Penjualan* dan *Analitik*. `Sales_period::query()` menggantikan `Pdc_penjualan::_query()`.
- Uji: `tools/tests/e2e/pdc-analitik.js` (hak akses, menu, angka, urutan, melambat, pasangan, detail, aksesibilitas).
