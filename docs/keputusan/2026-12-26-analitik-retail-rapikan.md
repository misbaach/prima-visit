# Lembar keputusan — Merapikan Analitik Retail (Toko, Stok, Produktivitas BA)

| | |
|---|---|
| Tanggal | 26 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi (permintaan), rincian teknis oleh pengembang |
| Status | Disetujui untuk dikerjakan |
| Berlaku sejak | rilis berikutnya (tanpa migrasi) |
| Mengubah | `/analitik/toko`, `/analitik/stok`, `/analitik/produktivitas` (keputusan [24 Des](2026-12-24-analitik-retail.md) §6 dan [25 Des](2026-12-25-analitik-retail-lanjutan.md) §5 & §7) |

## 1. Permintaan

- Tab Toko (disebut "Produk" dalam permintaan — kartu yang dimaksud ada di tab Toko): kartu **Tanpa BA** tidak perlu; tombol
  **Nilai / Kunjungan** di *Semua toko* tanpa muat ulang; **Per retailer** dihapus.
- Tab Stok: hapus **Pola selisih opname**.
- Tab Produktivitas BA: peta **jam ramai** dari jam 07 sampai 22; hapus **Hadir & LogBook**.

## 2. Pilihan

| Hal | Pilihan | Dipilih |
|---|---|---|
| Urut tanpa muat ulang | a. urutan dihitung server untuk kedua kunci (`rank`), browser hanya menyusun ulang baris · b. browser membandingkan angka sendiri | **a** — hasil persis sama dengan `?urut=`, termasuk seri (nama) |
| Alamat & ekspor | a. `?urut=` ikut berganti (replaceState), tautan ekspor/periode & saringan membawa urutan baru · b. tidak berubah | **a** — muat ulang/bagikan tautan tetap urutan yang sama |
| Kunjungan di luar 07–22 | a. tidak masuk peta (juga hari & jam paling ramai), jumlahnya disebut di bawah peta · b. kolom melebar mengikuti data | **a** — rentang tetap sesuai permintaan, angka tidak hilang diam-diam |
| Ringkasan Produktivitas | a. tinggal 2 kartu (hari & jam paling ramai) · b. ganti dengan angka lain | **a** |

## 3. Keputusan

> Tab **Toko**: kartu *Menurun* & *Sepi* (dua kolom), *Semua toko* dengan tab Nilai | Kunjungan yang mengurutkan ulang tanpa muat
> ulang, *Per kota*. Tab **Stok** tanpa pola selisih opname. Tab **Produktivitas BA**: peta panas selalu jam 07–22 dan topik edukasi.

Rincian:
- `Retail_store_analytics_model::ranked()` memberi `rank` (posisi per kunci `STORE_SORTS`) tiap baris; baris tabel membawa
  `data-rank-nilai` / `data-rank-kunjungan`; `assets/js/analitik-toko.js` menyusun ulang, mengganti tab aktif (`aria-current`),
  `?urut=`, tautan Ekspor Excel / periode / Hapus saringan, dan isian tersembunyi `urut` di formulir saringan. Tanpa JavaScript
  tautan tetap memuat halaman berurutan.
- `Retail_ba_analytics_model::HOURS` = 7–22 (tetap); `heat_grid()` mengembalikan `luar` = kunjungan di luar rentang.
- Dibuang: `board()['tanpa_ba']`, `board()['retailer']`, `stores_in().aktif_pabrik`, izin tampilan `can_assign`;
  `Retail_stock_analytics_model::gaps()` / `gap_rows()` & `can_gaps`; `attendance()`, `unlinked()`, `attendance_rows()` & `can_absensi`.
- Tetap: Rekap selisih di menu Selisih Stok, Penugasan BA, Jadwal & Kehadiran (absensi pabrik), ekspor Excel toko (kolom tidak berubah).

## 4. Akibat

- Tanpa migrasi, tanpa izin baru/dihapus.
- Uji: `analitik-retail-toko` (urut tanpa muat ulang, alamat/ekspor/saringan ikut, tautan langsung `?urut=`, kartu yang dihapus tidak
  tampil), `analitik-retail-lanjutan` (kolom jam 07–22, kunjungan 06.30 dihitung di luar, hadir & pola selisih tidak tampil),
  unit `analitik_retail` (`ranked`) & `analitik_retail_lanjutan` (`heat_grid` rentang tetap).
