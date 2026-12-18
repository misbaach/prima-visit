# Lembar keputusan — Revisi tampilan Penjualan Primaderma Center

| | |
|---|---|
| Tanggal | 17 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi (contoh tampilan .png halaman Penjualan) |
| Status | Disetujui |
| Berlaku sejak | rilis berikutnya (tanpa migrasi) |
| Mengubah | tampilan [Penjualan PDC](2026-12-14-penjualan-pdc.md) & Kinerja per penjual — angka, periode, izin & ekspor tidak berubah |
| Seri | modul ke-4 seri revisi UI ([Beranda PDC](2026-12-17-revisi-ui-beranda-pdc.md), [profil Data Customer](2026-12-17-revisi-ui-data-customer.md), [Pelanggan ganda](2026-12-17-revisi-ui-pelanggan-ganda.md)): tetap breadcrumbs, tombol Kembali, warna Prima Field |

## Keputusan

**Kepala halaman**: jejak *Beranda › Penjualan*, judul **Penjualan**, subjudul "Transaksi kasir dari Jubelio, terakhir 16 Des
12.27." (waktu transaksi tersimpan terakhir; tahun ditulis bila bukan tahun ini). Tombol **Ekspor Excel** bergaris merah aksen.

**Periode**: tombol pil *Bulan ini* · *Bulan lalu* · *3 bulan* · *12 bulan* · *Pilih tanggal* (yang aktif merah aksen penuh),
lalu "**1–17 Des 2026** dibanding 1–17 Nov 2026" (`rentang_tanggal`: lintas bulan "1 Okt – 17 Des 2026", lintas tahun menyebut
tahun awal).

**Ringkasan perubahan** (`Sales_period::insight`): satu kalimat yang mengurai omzet menjadi jumlah transaksi × rata-rata belanja,
mis. "Omzet turun 10% terutama karena rata-rata belanja turun 13%. Jumlah transaksi masih naik 3%." Faktor *utama* = yang searah
dengan omzet dan perubahannya terbesar; faktor lain ditulis *juga* (searah), *masih naik* / *justru turun* (berlawanan), atau
*tetap*. Merah muda bila turun, mint bila naik, putih bila tetap; tidak tampil bila periode sebelumnya tanpa transaksi.

**Angka utama**: Omzet, Transaksi, Rata-rata per transaksi dengan "▲ Naik N%" / "▼ Turun N%"; Customer dengan "N baru, M transaksi
umum".

**Omzet per hari / bulan** (2/3 lebar): subjudul nama bulan (atau rentang) + "Arahkan kursor atau ketuk batang untuk melihat
angkanya."; sumbu Y berlangkah rapi 1 / 2 / 2,5 / 5 × 10ⁿ (`chart_ticks`: 703 rb → 0, 250 rb, 500 rb, 750 rb); angka ringkas di
atas batang tertinggi; label sumbu X setiap hari di layar lebar (≤ 31 batang), dijarangkan di HP.

**Barang terlaris** (1/3): "Diurutkan dari nilai penjualan", 5 barang — nama tanpa awalan "PRIMADERMA", bilah merah di atas jalur
abu-abu, nilai tebal & "N pcs".

**Kinerja per penjual** (selebar halaman): subjudul "Penjual dipilih kasir di Jubelio". Bila ada penjual Jubelio yang belum
ditautkan: kotak kuning "N penjual belum ditautkan ke akun, sehingga follow up belum terhitung." + tombol **Tautkan akun**
(izin `pdc.settings`); bila semua tertaut tombol *Atur penjual* di kepala kartu. Kolom Penjual | Omzet | Porsi | Perubahan
(▲/▼ %) | Transaksi | Rata-rata | Pelanggan (baru) "15 (3)"; kolom *Follow up* hanya tampil bila ada penjual tertaut. Baris
terakhir *Tanpa penjual*.

**Transaksi terbaru** (2/3): 5 transaksi — Waktu "16 Des, 12.27" | Pembeli | Barang "2× Solasense BB Cream 20 gr" | Total
"Rp 97.700" — dan tautan **Lihat semua N transaksi** ke halaman baru `/pdc/penjualan/transaksi` (20 per halaman, periode ikut;
jejak *Beranda › Penjualan › Transaksi* + tombol Kembali ke periode yang sama).

**Belanja terbesar** (1/3): nama customer bergaris bawah merah aksen (ke profil), "N transaksi" dan nilai tebal.

## Catatan

- Kuning memakai `amber` bawaan Tailwind seperti Pelanggan ganda (palet brand tidak punya kuning).
- Nomor order tidak lagi ditulis di tabel; tetap terlihat sebagai keterangan saat kursor di kolom Waktu dan ada di ekspor.
- Halaman Penjualan adalah menu utama, jadi tanpa tombol Kembali; halaman Transaksi punya Kembali.
