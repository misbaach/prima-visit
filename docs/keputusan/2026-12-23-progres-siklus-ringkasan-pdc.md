# Lembar keputusan — Progres kulit, siklus belanja pribadi & ringkasan mingguan PDC (Tahap F · G · H)

| | |
|---|---|
| Tanggal | 23 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi |
| Status | Disetujui — F tanpa migrasi (PR ini); G (migrasi 101) & H (tanpa migrasi) PR berikutnya |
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

## 4. Keputusan Tahap G — Siklus belanja pribadi (PR berikutnya, migrasi 101)

> Pelanggan dengan ≥ 3 hari belanja; jarak biasa = median jarak antar hari belanja. Muncul di Tugas Hari Ini saat sudah lewat
> 1,25 × jarak biasa, sampai sebelum masuk *Perlu diajak kembali* (61 hari) atau 2 × jarak biasa. Template WA sendiri; jarak biasa
> juga tampil di profil. Rincian di PR tersebut.

## 5. Keputusan Tahap H — Ringkasan mingguan (PR berikutnya, tanpa migrasi)

> Halaman ringkasan per minggu (Senin–Minggu, bisa pilih minggu lain) + notifikasi lonceng tiap Senin untuk pemegang
> `pdc.sales` (Admin, Admin PDC, Supervisor PDC). Dihitung langsung dari data; tanpa cron baru. Rincian di PR tersebut.

## 6. Batasan yang disengaja

- Progres kulit tidak mengoreksi faktor lain (musim, produk dari luar, kepatuhan pakai). Angka per produk baru tampil dengan
  ≥ 3 pasangan; tetap dibaca sebagai petunjuk.
- Satu pasangan bisa masuk ke beberapa produk bila pelanggan membeli lebih dari satu barang di antara dua cek.
- Hanya cek LineVu di toko PDC; cek di toko lapangan (arsip) tidak dipasangkan.

## 7. Dampak

- **Kode (F):** `models/Pdc_skin_progress_model.php`, `Pdc_analitik::kulit`, `views/pdc/analitik_kulit*.php`,
  `views/pdc/_analitik_tabs.php`, `Customer::_skin_between` + `views/customer/_tab_analisis.php`.
- **Akses:** tab Kulit `pdc.sales`; belanja di kartu Bandingkan `pdc.serve`.
- **Uji (F):** `tools/tests/unit/progres_kulit.php`, `tools/tests/e2e/pdc-analitik-kulit.js`.
