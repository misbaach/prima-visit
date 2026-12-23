# Lembar keputusan — Hasil kampanye follow up & retensi pelanggan PDC (Tahap D: Kampanye · E: Retensi)

| | |
|---|---|
| Tanggal | 23 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi |
| Status | Disetujui — tahap D migrasi 100; tahap E (retensi) PR berikutnya, tanpa migrasi |
| Berlaku sejak | rilis berikutnya |
| Menambah | [Analitik PDC](2026-12-23-analitik-pdc.md) (tahap C: follow up dari hasil filter) · [Follow up WA PDC](2026-12-15-follow-up-wa-pdc.md) (atribusi 14 hari) |

## 1. Masalah

Sejak tahap C, tim PDC bisa membuat puluhan follow up sekaligus dari hasil filter Analitik (mis. "belanja ≥ Rp200.000 bulan
ini"). Tetapi hasilnya tidak terlihat sebagai satu kesatuan: follow up tercampur dengan follow up manual & otomatis di menu
*Follow up*, dan rekap 30 hari hanya per template & per pengirim. Pertanyaan "kampanye kemarin berhasil tidak? berapa yang
membalas, berapa yang belanja lagi, berapa rupiahnya?" belum bisa dijawab. Pertanyaan berikutnya: berapa banyak pelanggan
baru yang kembali belanja (retensi).

## 2. Pilihan

| Hal | Pilihan | Dipilih |
|---|---|---|
| Wadah kampanye | a. hitung dari kelompok waktu pembuatan saja · b. tabel kampanye bernama | **b** — nama, filter & tautan asal tersimpan |
| Angka kampanye | a. disalin saat dibuat & diperbarui · b. dihitung langsung dari follow up | **b** — selalu sama dengan menu Follow up |
| Pembagi tingkat | a. semua follow up dibuat · b. follow up terkirim | **b** — yang belum dikirim belum punya kesempatan |
| Pembanding | tanpa · follow up biasa (bukan kampanye) yang terkirim di periode yang sama | **follow up biasa** |
| Follow up analitik lama (sebelum migrasi 100) | dibiarkan tanpa kampanye · dikelompokkan otomatis | **dikelompokkan** per waktu dibuat |
| Letak laporan | menu Follow up · tab di Analitik | **tab Analitik › Kampanye** (izin `pdc.sales`) |

## 3. Keputusan (Tahap D — PR ini)

> 1. **Kampanye = satu kali "Buat follow up"** dari hasil filter Analitik (`pdc_campaigns`, migrasi 100). Disimpan: nama,
>    label filter, tautan filter asal (dengan **tanggal tetap**: periode "Bulan ini" tidak bergeser saat dibuka bulan depan),
>    periode transaksi, template, tanggal rencana, pemilik, jumlah follow up, pembuat. Follow up mendapat `kampanye_id`.
> 2. **Nama kampanye** diisi di halaman *Follow up dari analitik*; bawaannya label filter + rentang periode, mis.
>    "Belanja ≥ Rp200.000 · 1–23 Des 2026" (maks. 120 karakter; spasi ganda dirapikan). Kosong = nama bawaan.
> 3. **Tab Analitik › Kampanye** (`/pdc/analitik/kampanye`): kampanye yang **dibuat** dalam periode — ringkasan (kampanye,
>    terkirim + belum dikirim, membeli + tingkat membeli & dibalas, omzet tertaut) dan tabel per kampanye.
>    **Pembanding**: tingkat membeli follow up biasa (manual, otomatis, tugas — tanpa kampanye) yang **terkirim** di periode.
> 4. **Detail kampanye** (`/pdc/analitik/kampanye/<id>`): corong dibuat → terkirim → dibalas → membeli (+ omzet), per pengirim
>    (akun yang menandai terkirim), daftar pelanggan per status dengan nomor order & nilai belanja tertaut, tombol *Buka filter
>    asal*.
> 5. **Definisi angka** (dihitung langsung dari `pdc_followups`, `pdc_followup_log`, `jubelio_orders`):
>    *terkirim* = sudah ditandai terkirim (termasuk yang lalu dibalas/membeli/batal); *dibalas* = status dibalas atau pernah
>    dibalas menurut jejak; *membeli* = status membeli (atribusi otomatis belanja PDC pertama ≤ 14 hari setelah terkirim, atau
>    ditandai BA); *omzet tertaut* = total order yang tertaut. Tingkat = dibagi terkirim, dibulatkan; "—" bila belum ada yang
>    terkirim. Atribusi dijalankan setiap tab Kampanye dibuka.
> 6. **Kartu follow up** (menu Follow up, Tugas Hari Ini, profil) menampilkan "Kampanye: <nama>".
> 7. **Migrasi 100** mengelompokkan follow up "Dari analitik" yang sudah ada: satu kampanye per (waktu dibuat, template,
>    pemilik) — satu klik "Buat" menyimpan semuanya dengan waktu yang sama; nama "Follow up dari analitik dd/mm/yyyy hh.mm",
>    pembuat dari jejak "direncanakan". Tanpa label filter & tautan (tidak tersimpan dulu).

## 4. Tahap E — Retensi pelanggan (PR berikutnya, tanpa migrasi)

Tab Analitik › *Pelanggan*: kohort per bulan belanja pertama di PDC dengan % yang kembali belanja dalam 30/60/90 hari,
nilai belanja seumur hidup rata-rata, dan perpindahan segmen. Rincian diputuskan di PR tersebut.

## 5. Batasan yang disengaja

- Satu order bisa tertaut ke dua follow up dari kampanye berbeda bila pelanggan dibuatkan lagi ("Tetap buatkan follow up
  baru") — omzetnya terhitung di kedua kampanye. Bawaan halaman melewati pelanggan dengan follow up terbuka, jadi jarang.
- Kampanye tidak bisa diubah namanya atau dihapus dari aplikasi (belum diminta); follow up di dalamnya tetap bisa dibatalkan.
- `jumlah` = follow up yang dibuat saat itu; angka laporan dihitung dari follow up yang masih ada (pelanggan yang dihapus /
  digabung ikut berpindah atau hilang).

## 6. Dampak

- **Data:** tabel `pdc_campaigns`, kolom `pdc_followups.kampanye_id` (FK, `ON DELETE SET NULL`).
- **Kode:** `models/Pdc_followup_campaign_model.php` (create + kampanye, `default_name`), `models/Pdc_campaign_report_model.php`,
  `controllers/Pdc_analitik_kampanye.php`, `controllers/Pdc_analitik_follow_up.php` (nama kampanye, chips dengan nama barang &
  penjual), `views/pdc/analitik_kampanye*.php`, `views/pdc/_analitik_tabs.php`, `views/pdc/_follow_up_item.php`.
- **Akses:** tab Kampanye izin `pdc.sales` (Admin, Admin PDC, Supervisor PDC) — sama dengan Analitik.
- **Uji:** `tools/tests/unit/kampanye_follow_up.php`, `tools/tests/e2e/pdc-analitik-kampanye.js` (termasuk migrasi 99 → 100
  dengan follow up analitik lama).
