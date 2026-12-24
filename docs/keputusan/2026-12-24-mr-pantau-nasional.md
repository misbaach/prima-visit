# Lembar keputusan — Manager Retail memantau seluruh BA secara nasional

| | |
|---|---|
| Tanggal | 24 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi |
| Status | Disetujui |
| Berlaku sejak | rilis berikutnya (tanpa migrasi) |
| Mengubah | aturan "MR memantau BA hanya di kota tanpa TL" (migrasi 023, [FITUR.md — Role Manager Retail](../FITUR.md)) |

## 1. Masalah

Sejak migrasi 023, Manager Retail hanya melihat BA di **kota yang belum punya Team Leader aktif** pada halaman Riwayat LogBook,
Performa BA, Target & KPI, dan Follow up. Di server semua kota yang punya BA sudah punya TL, sehingga keempat halaman itu
**kosong** bagi Manager Retail (24 Des 2026) — ia tidak bisa memantau kerja BA sama sekali.

## 2. Pilihan

| Hal | Pilihan | Dipilih |
|---|---|---|
| Cakupan MR di halaman pantau BA | a. tetap kota tanpa TL · b. **nasional** (seperti Admin, hanya sesuai izin MR) | **b** — permintaan pemilik |
| Halaman yang ikut | Riwayat LogBook (termasuk foto bersama customer), Performa BA, Target & KPI, Follow up (daftar & rekap per toko) | semua empat |
| Ringkasan BA di Dashboard MR | a. ikut nasional · b. **tetap kota tanpa TL** + keterangan bahwa data seluruh BA ada di keempat menu | **b** — di luar permintaan |
| Cek fisik Selisih Stok & tahap pertama surat kota tanpa TL | tugas, bukan pantauan | **tidak berubah** |

## 3. Keputusan

> **Manager Retail** melihat **seluruh BA se-Indonesia** di **Riwayat LogBook**, **Performa BA**, **Target & KPI**, dan
> **Follow up** — sama dengan wilayah MR di menu lain (izin `wilayah.nasional`; bila izin itu dicabut per akun → kota tugasnya).
> Hak ubah tidak bertambah: Target & KPI tetap bisa diubah MR (kini untuk semua BA), Follow up tetap hanya dibaca.

- Team Leader tetap memantau BA di kotanya; MR kini melihat hal yang sama secara nasional.
- Ringkasan BA di Dashboard MR & tugas MR untuk kota tanpa TL (cek fisik selisih stok, tahap pertama surat) tidak berubah.
- Header halaman pantau BA tidak lagi bertuliskan "Wilayah kota tanpa TL".

## 4. Contoh pemeriksaan

1. Masuk sebagai MR → *Riwayat LogBook* → LogBook BA di kota yang punya TL tampil, pilihan BA berisi semua BA; foto LogBook terbuka.
2. *Performa BA* → semua BA; detail BA kota ber-TL terbuka.
3. *Target & KPI* → semua BA bisa diberi target.
4. *Follow up* → rekap semua toko; daftar follow up semua BA (tanpa tombol aksi).
5. Dashboard MR → keterangan kota tanpa TL tetap ada, ditambah petunjuk ke keempat menu.

## 5. Dampak

- Halaman yang berubah: Riwayat LogBook, Performa BA, Target & KPI, Follow up (menu & daftar) untuk Manager Retail.
- Migrasi: **tidak ada** (hanya cakupan di kode: `MY_Controller::$ba_monitoring` dihapus).
- Perlu diumumkan ke: Manager Retail · TL.
- Baris di [ATURAN-AKSES.md](../ATURAN-AKSES.md) yang diubah: Riwayat LogBook, Follow up WhatsApp, Target & KPI, Performa BA.
