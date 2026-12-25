# Lembar keputusan — Revisi UI Stok Toko (Retail)

| | |
|---|---|
| Tanggal | 25 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi |
| Status | Disetujui (dari 5 gambar contoh: Stok Toko BA di HP, Hitung stok di HP, Hitung ulang stok desktop, Rekap stok desktop, Stok Toko toko yang belum diisi) |
| Berlaku sejak | rilis berikutnya (tanpa migrasi) |
| Mengubah | tampilan `/stok`, `/stok/penyesuaian`, `/stok/opname`, `/stok/rekap`; data, izin, dan endpoint tetap |

## 1. Masalah

Halaman Stok Toko menampilkan daftar panjang dengan chip status, sehingga produk yang perlu perhatian tidak menonjol dan
BA harus menggulir jauh di HP. Toko yang belum pernah diisi stok awalnya (sebagian besar toko aktif) tetap menampilkan
puluhan baris "Belum diisi" tanpa ajakan yang jelas. Halaman penyesuaian Admin tidak menunjukkan ringkasan apa yang akan
berubah sebelum disimpan, alasan harus diketik bebas, dan Rekap stok tidak membedakan toko yang belum punya stok awal.
Ini modul ketiga seri revisi UI bagian **Retail** (setelah Riwayat LogBook dan Follow up WhatsApp).

## 2. Pilihan

| Hal | Pilihan | Dipilih |
|---|---|---|
| Spanduk "Kota belum diatur" (contoh 5) | a. tidak ditampilkan · b. tampilkan bila toko tanpa kota | **a** — setiap toko wajib punya kota (`stores.kota_id` tidak boleh kosong) |
| Alasan penyesuaian (chip) | a. ditulis sebagai awalan catatan, tanpa migrasi · b. kolom baru di `stock_movements` | **a** |
| Stok opname BA | a. tetap alasan + foto per produk yang kurang, tampilan baru · b. ikut chip alasan di atas | **a** — chip alasan hanya untuk penyesuaian Admin |
| Daftar stok | a. dikelompokkan *Perlu perhatian · Belum diisi · aman* · b. chip status seperti sebelumnya | **a** |

## 3. Keputusan

> **Stok Toko** menonjolkan yang perlu ditindaklanjuti: tiga kartu angka, tab *Produk jual · Sample · Tester*, kelompok
> **Perlu perhatian** di atas dengan angka stok besar berwarna, lalu **Belum diisi**, dan produk **aman** dilipat dalam satu
> baris. Toko yang belum punya stok awal menampilkan keadaan kosong dengan tombol **Isi stok awal**.

Rincian:
- **"Stok awal belum diisi"** = toko belum punya satu pun baris `store_stocks` untuk Produk Jual / Sample
  (`Stock_model::filled_store_ids`). Pilihan toko (TL/Admin) menambahkan label *"· stok awal belum diisi"*.
- **Stok Toko — toko sudah diisi**: kartu *Produk jual* (pcs, + "n perlu penyesuaian" bila ada stok minus), *Menipis*
  (kuning bila > 0), *Habis* (pink bila > 0). Tab garis bawah dengan jumlah + kotak cari menempel di bawah topbar.
  Kelompok (`Stock_presenter::group`): *Perlu perhatian · n* (menipis/habis, tester kurang baik), *Belum diisi* / *Belum
  dicek*, dan *n produk aman* / *sample aman* / *tester baik* yang tertutup bawaan (dibuka dengan ketuk). Saat mencari,
  semua kelompok terbuka.
- **Kartu produk**: foto produk, nama (kode di desktop), *Batas min. N · laku N minggu ini* (sample: *dibagikan*), angka
  besar di kanan (pink = habis, kuning = menipis) atau *– belum diisi*. Tester: chip kondisi + *Ubah* membuka modal
  kondisi seperti sebelumnya.
- **Toko belum diisi**: keadaan kosong *Stok awal <toko> belum diisi* dengan *Isi stok awal* (Admin, membuka *Hitung
  ulang stok* dengan alasan *Stok awal* terpilih) atau ajakan meminta Admin (BA/TL). Daftar produk tidak ditampilkan,
  kecuali tab Tester untuk BA yang boleh mencatat kondisi tester.
- **Toko lain**: pil kuning *"n produk perlu diisi di toko lain ›"* membuka daftar toko lain yang perlu diisi (menggantikan
  panel lipat di bawah).
- **Catatan bergaris** di bawah daftar per peran: dari mana stok berubah (LogBook, surat diterima) dan jalur koreksinya (Admin: *Hitung ulang stok* / *Isi stok awal*; BA: *Stok opname*, dicek Team Leader).
- **Hitung ulang stok** (dulu *Penyesuaian stok*; `/stok/penyesuaian`, Admin): judul *Hitung ulang stok · <toko>*;
  daftar dengan kolom *Produk · Sekarang · Jumlah di toko · Selisih*, tab jenis dengan jumlah terisi (*3/22*), cari, centang
  *Hanya yang diisi*; tombol − / + di perangkat sentuh (isian kosong mulai dari stok sekarang). Panel kanan (desktop):
  **Alasan** — chip *Stok awal · Hitung ulang rutin · Barang rusak · Barang hilang · Lainnya* (Stok awal otomatis terpilih
  untuk toko yang belum diisi), *Catatan (opsional)*, daftar **Yang akan berubah** ("nama 0 → 24 pcs"), *Simpan
  penyesuaian*. Di HP: bilah bawah *"3 produk diisi · +54 pcs"* + *Periksa & simpan* membuka panel tinjau.
- **Alasan disimpan sebagai awalan catatan**: *"Stok awal — catatan"*; *Lainnya* wajib catatan ≥ 5 karakter. Kiriman lama
  hanya dengan `catatan` (≥ 5 karakter) tetap diterima (integrasi/API).
- **Stok opname BA** memakai tampilan daftar yang sama (stepper, tinjau sebelum simpan); alasan + foto per produk yang
  kurang tetap seperti sebelumnya, catatan opsional di bawah daftar pada HP.
- **Rekap stok**: tab garis bawah *Per toko · Per produk · Per kota · Per bulan*; kolom *Stok awal · + Masuk · − Terjual ·
  ± Penyesuaian · = Stok akhir*; baris toko yang stok awalnya belum diisi tampil abu-abu *"Stok awal belum diisi, tidak
  ikut dijumlahkan"* + *Isi stok awal* (Admin) — hanya pada tampilan per toko tanpa saringan produk. Total *"Total · 2 dari
  3 toko"*. Semua unduhan (rekap, data stok, riwayat) dikumpulkan di menu **Ekspor Excel**.
- Tetap: breadcrumbs, tombol *Kembali* otomatis (tombol *Batal* dihapus karena dobel), warna Prima Field, semua kait
  `data-*` untuk uji, endpoint dan aturan server.

## 4. Akibat

- Tanpa migrasi; tidak ada data yang berubah. Riwayat stok lama tetap terbaca (catatan lama tanpa awalan chip).
- Tautan dashboard lama (`?status=perhatian`, `Belum dicek`) membuka tampilan berkelompok bawaan.
- Uji e2e disesuaikan: `stock-filter`, `penyesuaian-stok`, `opname-ba`, `navigasi`, `wilayah-dashboard-ba`.
