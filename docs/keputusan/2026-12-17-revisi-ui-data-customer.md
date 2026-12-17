# Lembar keputusan — Revisi tampilan profil Data Customer

| | |
|---|---|
| Tanggal | 17 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi (tiga contoh tampilan .png: Ringkasan, Riwayat belanja, Analisis kulit) |
| Status | Disetujui |
| Berlaku sejak | rilis berikutnya (tanpa migrasi) |
| Mengubah | tata letak [Perbaikan tampilan Data Customer](2026-12-17-perbaikan-ui-data-customer.md) — isi, angka & izin tidak berubah |
| Seri | modul ke-2 seri revisi UI ([Beranda PDC](2026-12-17-revisi-ui-beranda-pdc.md) = modul 1): tetap breadcrumbs, tombol Kembali, warna Prima Field |

## Keputusan

**Kepala profil**: avatar inisial (pink), nama + lencana status & segmen di sebelahnya, baris kode · nomor HP · gender & umur.
Aksi: **Kembali**, **Follow up** (utama), **Ubah data**, dan menu **⋯** berisi *Gabungkan dengan nomor lain* (pdc.merge) dan
*Riwayat LogBook* (izin LogBook). Tab bergaya garis bawah: Ringkasan · Riwayat belanja (N) · Follow up · Analisis kulit.

**Ringkasan**: deret angka Total belanja · Transaksi · Rata-rata · Terakhir datang (retail + PDC). Kolom kiri: Catatan (PDC),
Produk yang sering dibeli ("N kali · tanggal", nama tanpa awalan PRIMADERMA), **Toko yang dikunjungi** (cukup nama toko &
"N kali · Rp total" — tanpa daftar kunjungan/foto; tautan *Lihat semua transaksi* & *Semua di Riwayat LogBook*). Kolom kanan:
**Boleh dihubungi?** (Setuju | Tidak, pilihan aktif berwarna merah aksen, "Diubah … oleh …"), Profil (gender & umur pindah ke kepala;
kolom kosong ditulis "Belum diisi"), Asal bergabung.

**Riwayat belanja** (PDC): deret angka Total belanja · Transaksi · Rata-rata di kasir PDC, filter **Cari produk** (nama/kode
barang) & **Periode** (semua waktu, 30 hari, 3/6/12 bulan), transaksi dikelompokkan per bulan ("3 Nov 2026 · 1 produk · Rp …",
diketuk → pukul, nota, barang), tombol **Tampilkan N transaksi lainnya** (+20 per ketuk, maks. 500) menggantikan nomor halaman.

**Analisis kulit**: kartu ringkas + Impor LineVu, Rekap skin check (kelembapan total saja — T/U di tooltip; *Perlu perhatian*
berupa chip), grafik **Usia kulit** | **Kelembapan** berdampingan dengan kalimat perubahan, grafik metrik selebar kartu dengan
**dropdown metrik sendiri** ("Garis putus: rata-rata usia 20–29 (n)"), **Bandingkan dua tanggal** (Sebelum, Sesudah, Metrik;
chip "Membaik, skor turun 3"; foto dengan kondisi & skor). Mengganti metrik — di grafik maupun di Bandingkan — **tidak memuat
ulang** halaman dan tidak mengubah kartu lainnya (`?grafik=` & `?metrik=` terpisah); mengganti tanggal banding memuat ulang dan
kembali ke kartu Bandingkan.

Revisi pengguna setelah commit pertama (17 Des 2026): Toko yang dikunjungi tanpa rincian kunjungan, tombol Setuju merah aksen,
grafik metrik bisa dipilih sendiri tanpa memuat ulang.

## Catatan

- Contoh menulis "Skor lebih rendah lebih baik." — belum dipastikan berlaku untuk semua metrik LineVu, jadi aplikasi menulis
  "Membaik atau memburuk menurut kondisi Baik/Normal/Buruk dari LineVu." Ganti bila arah skor sudah dipastikan.
- Kota tetap ditampilkan di Asal bergabung (tidak ada di contoh) karena berguna bagi tim retail.
