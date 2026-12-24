# Lembar keputusan — Progres kulit, siklus belanja pribadi & ringkasan mingguan PDC (Tahap F · G · H)

| | |
|---|---|
| Tanggal | 23 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi |
| Status | Disetujui — F tanpa migrasi (#150); G migrasi 101 (#151); H tanpa migrasi (PR ini) |
| Berlaku sejak | rilis berikutnya |
| Menambah | [Analitik PDC](2026-12-23-analitik-pdc.md) · [LineVu PDC](2026-12-16-linevu-pdc.md) · [Follow up WA PDC](2026-12-15-follow-up-wa-pdc.md) |

## 1. Masalah

Dari 10 ide pengembangan PDC (23 Des 2026), pemilik memilih tiga:

- **Ide 4 — Progres kulit sebelum–sesudah:** data LineVu dan data belanja kasir sudah ada di aplikasi, tetapi belum
  disandingkan. BA belum punya bukti "pelanggan yang memakai produk X kulitnya membaik".
- **Ide 8 — Siklus belanja pribadi:** aturan segmen berlaku sama untuk semua orang (Perlu perhatian setelah 61 hari). Pelanggan
  yang biasa kembali tiap 30 hari sudah "telat" jauh sebelum itu.
- **Ide 10 — Ringkasan mingguan otomatis:** Supervisor harus membuka beberapa menu untuk tahu kabar minggu lalu.

## 2. Pilihan

| Hal | Pilihan | Dipilih |
|---|---|---|
| Letak rekap progres kulit | tab Analitik › Kulit (`pdc.sales`) · menu Analisis Kulit (`pdc.linevu`) | **tab Analitik › Kulit** |
| Produk yang dikaitkan | dibeli di kasir PDC di antara dua cek · isian "produk yang dipakai" saat impor | **dibeli di kasir** (tidak bergantung isian BA) |
| Ambang siklus pribadi | tepat di jarak biasa · lewat 25% · lewat 50% | **lewat 25%** (1,25 × jarak biasa) |
| Penerima ringkasan mingguan | Supervisor/Admin (`pdc.sales`) · semua tim PDC · + email | **halaman + lonceng untuk `pdc.sales`** |

## 3. Keputusan Tahap F — Progres kulit (PR ini, tanpa migrasi)

> 1. **Pasangan cek** = dua cek LineVu berurutan satu pelanggan di toko Primaderma Center yang berjarak ≥ 14 hari; cek yang lebih
>    dekat dari itu dilewati (pembanding tetap cek sebelumnya).
> 2. **Penilaian** per metrik memakai perubahan **status** dari LineVu (Baik/Normal/Buruk) — sama dengan kartu Bandingkan;
>    aplikasi tidak menilai arah angka sendiri. Sebum "berubah", bukan baik/buruk.
> 3. **Barang** = yang dibeli di kasir PDC **setelah hari cek pertama sampai hari cek kedua**.
> 4. **Tab Analitik › Kulit** (`/pdc/analitik/kulit`, `pdc.sales`, semua data tanpa periode): jumlah pasangan & pelanggan,
>    rata-rata metrik membaik/memburuk per pasangan, % pasangan yang lebih banyak membaik — dengan vs tanpa belanja di antaranya;
>    tabel per produk (hanya produk dengan ≥ 3 pasangan; sisanya disebut "belum cukup data"): pasangan, pelanggan, membaik,
>    memburuk, % lebih banyak membaik, metrik yang paling sering membaik. Catatan tetap: *pengamatan, bukan uji klinis*.
> 5. **Detail produk** (`?b=<kode barang>`): ringkasan vs semua pasangan, per metrik (membaik/tetap/memburuk), daftar pelanggan
>    dengan tombol *Bandingkan* ke profil.
> 6. **Profil pelanggan › Analisis kulit › Bandingkan dua tanggal**: ringkasan semua metrik (membaik, memburuk, tetap, berubah)
>    dan **belanja di Primaderma Center di antara kedua tanggal** (tanggal, barang, total; hanya pemegang `pdc.serve`, sama
>    dengan tab Riwayat belanja).

## 4. Keputusan Tahap G — Siklus belanja pribadi (migrasi 101)

> 1. **Hari belanja** = tanggal berbeda di kasir PDC (beberapa nota sehari = satu hari). Butuh **≥ 3 hari belanja**.
> 2. **Jarak biasa** = median jarak antar hari belanja dari **12 hari belanja terakhir** (kebiasaan terbaru; satu jeda panjang
>    tidak menggeser), dibulatkan ke hari terdekat.
> 3. **Tugas *Siklus belanja*** di Tugas Hari Ini (setelah *Ulang tahun*) sejak hari ke-⌈1,25 × jarak⌉ sejak belanja terakhir,
>    sampai sebelum **2 × jarak** atau sebelum **61 hari** (mulai *Perlu diajak kembali*), mana yang lebih dulu. Contoh: jarak 30
>    → hari 38–59; jarak 40 → hari 50–60; jarak ≥ 49 tidak pernah (langsung *Perlu diajak kembali*).
> 4. **Jarak < 7 hari** tidak dibuatkan tugas (pelanggan rutin datang sendiri).
> 5. Sama dengan tugas lain: tidak tampil bila jangan dihubungi / masih ada follow up terbuka; **Follow up / Lewati** per kunci =
>    **tanggal belanja terakhir** (belanja lagi → bisa muncul lagi). Sumber follow up *Siklus belanja*.
> 6. **Template awal *Siklus belanja*** (jenis `siklus`, bisa diubah di Pengaturan → Template WA) memakai `{produk}` (barang
>    terakhir) & `{tanggal_belanja}`.
> 7. **Profil › Riwayat belanja**: kotak *Biasanya belanja* — "Tiap ±N hari" + "Perkiraan kembali <tanggal>" atau "Lewat N hari
>    dari perkiraan"; "Perlu ≥ 3 hari belanja" bila belum cukup.
> 8. Dihitung langsung dari data (median di PHP, tanpa window function); tanpa tabel & cron baru.

## 5. Keputusan Tahap H — Ringkasan mingguan (tanpa migrasi)

> 1. **Halaman `/pdc/ringkasan`** (`pdc.sales` — Admin, Admin PDC, Supervisor PDC), dibuka dari tombol *Ringkasan mingguan* di
>    Beranda PDC dan dari lonceng. Minggu = **Senin–Minggu**; bawaan **minggu lalu**; panah minggu sebelumnya/berikutnya + pilih
>    tanggal (Senin minggu itu dipakai); paling jauh minggu berjalan (dengan catatan "belum selesai").
> 2. **Pembanding** = minggu sebelumnya (persen naik/turun).
> 3. **Isi:** omzet + rata-rata per transaksi; transaksi + pembeli umum; pelanggan berbelanja (**baru** = belanja pertama di PDC
>    minggu itu, **kembali** = sisanya); cek kulit LineVu di toko PDC; **5 barang paling naik & 5 paling turun** menurut nominal;
>    **follow up** yang ditandai terkirim minggu itu (dibalas, membeli, omzet tertaut — cara hitung sama dengan tab Kampanye);
>    **mulai menjauh** = pelanggan yang genap 61 hari tanpa belanja di minggu itu dan belum kembali (jumlah + 5 dengan belanja
>    seumur hidup terbesar, tautan *Ajak kembali* ke Tugas Hari Ini).
> 4. **Lonceng** (kelompok Informasi): "Ringkasan minggu lalu (…) sudah siap: omzet Rp…, naik/turun N% dari minggu sebelumnya".
>    Kunci berganti tiap Senin, jadi muncul lagi sebagai belum dibaca setiap minggu. Tanpa email.
> 5. Dihitung langsung dari data saat dibuka; tanpa tabel, cron, atau migrasi.

## 6. Batasan yang disengaja

- Progres kulit tidak mengoreksi faktor lain (musim, produk dari luar, kepatuhan pakai). Angka per produk baru tampil dengan
  ≥ 3 pasangan; tetap dibaca sebagai petunjuk.
- Satu pasangan bisa masuk ke beberapa produk bila pelanggan membeli lebih dari satu barang di antara dua cek.
- Hanya cek LineVu di toko PDC; cek di toko lapangan (arsip) tidak dipasangkan.
- Ringkasan mingguan untuk minggu lama memakai data sekarang: pelanggan *mulai menjauh* yang sudah kembali tidak lagi tercantum,
  dan follow up yang belakangan berubah status ikut terhitung dengan status terbarunya.
- Siklus belanja hanya melihat kasir PDC: belanja di toko retail, marketplace, atau pembelian sebagai pembeli umum tidak
  terhitung, sehingga jarak biasa bisa lebih panjang dari kenyataan.

## 7. Dampak

- **Kode (F):** `models/Pdc_skin_progress_model.php`, `Pdc_analitik::kulit`, `views/pdc/analitik_kulit*.php`,
  `views/pdc/_analitik_tabs.php`, `Customer::_skin_between` + `views/customer/_tab_analisis.php`.
- **Akses:** ringkasan mingguan & lonceng `pdc.sales`; tab Kulit `pdc.sales`; belanja di kartu Bandingkan `pdc.serve`; tugas *Siklus belanja* & kotak *Biasanya belanja*
  `pdc.serve` (sama dengan Tugas Hari Ini & Riwayat belanja).
- **Uji (F):** `tools/tests/unit/progres_kulit.php`, `tools/tests/e2e/pdc-analitik-kulit.js`.
- **Kode (G):** migrasi `101_pdc_siklus_belanja.php`, `models/Pdc_shopping_cycle_model.php`, `Pdc_task_model` (jenis `siklus`),
  `views/pdc/tugas.php`, `Customer::_orders` + `views/customer/_tab_riwayat.php`, label di `Pdc_followup_model::SOURCES` &
  `Pdc_template::JENIS`.
- **Uji (G):** `tools/tests/unit/siklus_belanja.php`, `tools/tests/e2e/pdc-siklus-belanja.js`.
- **Kode (H):** `controllers/Pdc_ringkasan.php` (rute `pdc/ringkasan`), `models/Pdc_weekly_summary_model.php`,
  `views/pdc/ringkasan.php`, tombol di `views/pdc/index.php`, `Notification_model::_weekly_item`.
- **Uji (H):** `tools/tests/unit/ringkasan_mingguan.php`, `tools/tests/e2e/pdc-ringkasan-mingguan.js`.
