# Lembar keputusan — Revisi tampilan Tugas Hari Ini

| | |
|---|---|
| Tanggal | 17 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi (contoh tampilan .png halaman Tugas Hari Ini) |
| Status | Disetujui |
| Berlaku sejak | rilis berikutnya (tanpa migrasi) |
| Mengubah | tampilan [Tugas Hari Ini](2026-12-15-follow-up-wa-pdc.md) — syarat munculnya tugas, kunci lewati & izin tidak berubah |
| Seri | modul ke-5 seri revisi UI ([Beranda PDC](2026-12-17-revisi-ui-beranda-pdc.md), [profil Data Customer](2026-12-17-revisi-ui-data-customer.md), [Pelanggan ganda](2026-12-17-revisi-ui-pelanggan-ganda.md), [Penjualan](2026-12-17-revisi-ui-penjualan-pdc.md)): tetap breadcrumbs, tombol Kembali, warna Prima Field |

## Keputusan

**Kepala halaman**: judul **Tugas Hari Ini**, subjudul "68 tugas, diurutkan dari yang paling perlu dikerjakan dulu." (jumlah semua
tugas yang tampil, termasuk follow up jatuh tempo & tester).

**Kotak angka**: satu kotak per bagian yang berisi — angka merah aksen besar + nama bagian; mengetuknya menggulir ke bagian itu.

**Catatan kuning**: "Sebelum mengirim WhatsApp, pastikan pelanggan sudah setuju dihubungi." — tampil bila ada bagian yang
dihubungi lewat WhatsApp (bukan hanya Lengkapi data / Tester).

**Urutan bagian** (dari yang paling perlu dikerjakan): Follow up jatuh tempo → Ulang tahun → Sapa pelanggan baru → Hampir habis →
aturan otomatis (mis. *Tanya hasil pemakaian*) → **Perlu diajak kembali** (dulu *Perlu perhatian*; "Tidak belanja 61–120 hari") →
Lengkapi data ("Belanja dalam 7 hari terakhir") → Tester perlu tindakan.

**Tiap bagian**: kartu selebar halaman, judul + keterangan, tautan bergaris bawah **Lihat semua (N)** bila tugasnya lebih dari 3.
Tabel *Pelanggan* (tebal, ke profil; Hampir habis + nama barang & tanggal beli) | tanggal acuan (*Belanja pertama* / *Terakhir
belanja* / *Ulang tahun* / *Perkiraan habis*: tanggal tebal + "Kemarin", "5 hari lalu", "3 hari lagi · 30 tahun") | *Status*
(chip kuning **Belum ada izin WA** atau mint **Sudah izin WA**; Lengkapi data: *Belum diisi* — chip Tanggal lahir, Gender,
Izin WA) | *Aksi* (**Follow up** / **Lengkapi** bergaris merah aksen + **Lewati**). Di HP tabel menjadi kartu.

**Lewati & Urungkan**: Lewati langsung tanpa dialog konfirmasi dan tanpa memuat ulang — baris hilang, angka berkurang, toast
"Tugas dilewati. **Urungkan**" (8 detik). Urungkan menghapus catatan lewati itu (`POST pdc/tugas/urungkan`, hanya lewati milik
akun yang sama) dan baris kembali. Alasan masa berlaku lewati ("sampai pelanggan belanja lagi", dst.) pindah ke keterangan tombol.

**Lihat semua** (`/pdc/tugas?bagian=…`): judul = nama bagian, jejak *Beranda › Tugas Hari Ini › <bagian>* dan tombol Kembali
(menggantikan tautan "Semua tugas").

## Catatan

- Kuning memakai `amber` bawaan Tailwind seperti Pelanggan ganda & Penjualan (palet brand tidak punya kuning).
- Follow up jatuh tempo & Tester tetap berupa daftar (tindakannya berbeda: buka WhatsApp / tandai terkirim, dan halaman Tester).
- Nama "Perlu diajak kembali" juga dipakai di label sumber follow up & jenis template; kode `perhatian` tidak berubah.
