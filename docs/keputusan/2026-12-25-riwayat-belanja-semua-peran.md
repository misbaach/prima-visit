# Lembar keputusan — Tab Riwayat belanja terbuka untuk semua peran

| | |
|---|---|
| Tanggal | 25 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi |
| Status | Disetujui |
| Berlaku sejak | rilis berikutnya (tanpa migrasi) |
| Mengubah | tab Riwayat belanja hanya untuk pemegang `pdc.serve` ([Satu Data Customer, 16 Des 2026](2026-12-16-satu-data-customer.md), [ATURAN-AKSES §3–§4](../ATURAN-AKSES.md)) |

## 1. Masalah

Di profil customer (`/customer/lihat/<id>`), tab **Riwayat belanja** (transaksi kasir Primaderma Center) dan **Follow up** hanya
tampil untuk Admin dan peran PDC. Peran retail (BA, TL, Manager Retail) hanya melihat *Ringkasan* dan *Analisis kulit*, padahal
total belanja PDC sudah terlihat di *Ringkasan*. Pemilik ingin **semua orang** bisa melihat riwayat belanjanya.

## 2. Pilihan

| Hal | Pilihan | Dipilih |
|---|---|---|
| Tab Riwayat belanja | a. tetap `pdc.serve` · b. **semua peran yang bisa membuka Data Customer** | **b**, permintaan pemilik |
| Belanja PDC di antara dua cek kulit (kartu *Bandingkan*, tab Analisis kulit) | aturannya sama dengan tab Riwayat belanja | **ikut terbuka**, data yang sama |
| Tab Follow up, catatan, status kontak, segmen, tombol Follow up PDC | di luar permintaan | **tidak berubah** (tetap `pdc.serve`) |

## 3. Keputusan

> Tab **Riwayat belanja** (total, rata-rata, *Biasanya belanja*, cari produk & periode, transaksi per bulan dengan nota & barangnya)
> dan jumlah transaksinya di label tab tampil untuk **semua peran** yang bisa membuka Data Customer. Daftar belanja PDC di antara
> dua cek kulit di tab Analisis kulit ikut terbuka. Bagian PDC lainnya tetap hanya untuk pemegang `pdc.serve`.

## 4. Akibat

- Kode: `Customer::PDC_TABS` tinggal `followup`; `_pdc_head` memuat `$sum` (ringkasan belanja kasir) untuk semua peran;
  `_skin_between` tanpa syarat `pdc.serve`. Tanpa migrasi, tanpa izin baru.
- Uji: `pdc-pelanggan` (TL melihat & membuka tab Riwayat belanja, tetap tanpa Follow up/kontak/catatan/segmen), `pdc-jubelio`
  (MR, TL, BA retail melihat transaksi di tab Riwayat belanja), `pdc-analitik-kulit` (TL melihat belanja di antara dua cek).
- Dokumen: ATURAN-AKSES §3–§4, FITUR.md (detail Data Customer).
