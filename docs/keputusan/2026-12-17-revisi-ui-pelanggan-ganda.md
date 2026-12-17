# Lembar keputusan — Revisi tampilan Pelanggan ganda

| | |
|---|---|
| Tanggal | 17 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi (dua contoh tampilan .png: daftar kandidat & Bandingkan pelanggan) |
| Status | Disetujui |
| Berlaku sejak | rilis berikutnya (tanpa migrasi) |
| Mengubah | tampilan [Gabung pelanggan ganda](2026-12-16-gabung-pelanggan-pdc.md) — cara menggabung, batal, izin & aturan retail tidak berubah |
| Seri | modul ke-3 seri revisi UI ([Beranda PDC](2026-12-17-revisi-ui-beranda-pdc.md), [profil Data Customer](2026-12-17-revisi-ui-data-customer.md)): tetap breadcrumbs, tombol Kembali, warna Prima Field |

## Keputusan

**Daftar** (`/pdc/gabung`): subjudul "Gabungkan data milik orang yang sama. Kandidat paling mungkin ada di atas.", tab bergaris
bawah *Kandidat ganda* · *Riwayat gabung*, kotak **Cari nama, kode, atau nomor HP**. Satu kartu per kelompok: nama + chip
— merah muda *Nomor mirip, beda N digit* (selisih nomor HP antaranggota ≤ 2 digit; *Nomor HP sama* bila 0) atau abu-abu *Hanya
nama sama* — dan tautan bergaris bawah *Bukan orang yang sama*. Baris anggota: kode (tebal), nomor HP, "N transaksi, terakhir
tanggal"; anggota pertama (bergabung terlama) bertulisan *Data acuan*, lainnya tombol garis merah aksen **Bandingkan**.

**Urutan "paling mungkin"**: selisih nomor HP terkecil antaranggota (levenshtein angka ternormalisasi, `hp_gap`) lalu nama;
kelompok tanpa nomor pembanding paling bawah. Pencarian menyaring kelompok yang salah satu anggotanya memuat nama/kode itu, atau
nomor HP-nya memuat angka yang dicari (≥ 3 digit). Batas 60 kelompok diterapkan sesudah urut & saring.

**Bandingkan pelanggan**: subjudul "Pilih data yang dipertahankan. Baris kuning menandakan isi yang berbeda." Peringatan merah
muda bila nomor HP hanya beda satu digit ("… di akhir" bila bedanya di 4 digit terakhir). Tabel *Data* | satu kolom per
pelanggan (nama + radio **Pertahankan <kode>**, yang bergabung lebih dulu terpilih): Nomor HP, Nomor lain, Gender, Tanggal lahir,
Bergabung, Belanja PDC ("N transaksi, Rp … rb"), Terakhir belanja, Riwayat retail, Catatan / follow up ("0 / 0"). Isi berbeda
berlatar kuning (pembaca layar: "(berbeda)"); baris kosong di keduanya diringkas: "Kosong di keduanya: nomor lain, gender, …".
Kartu **Hasil setelah digabung** — Kode, Nomor utama, Nomor lain, Total belanja, Bergabung — berganti mengikuti radio tanpa
memuat ulang; tombol **Batal** (kembali ke daftar) & **Gabungkan data** (konfirmasi seperti sebelumnya).

Halaman cari dari profil (`/pdc/gabung/cari/<id>`) ikut label "Cari nama, kode, atau nomor HP" dan tombol Bandingkan yang sama.

## Catatan

- Kuning memakai `amber-100` (70%) bawaan Tailwind: palet brand tidak punya kuning, dan `brand-cream` terbaca hijau limau
  sebagai latar baris. Ganti ke token brand bila nanti ada kuning resmi.
- Nomor HP di daftar tetap ditulis lengkap (0812-xxxx-xxxx) karena pembeda utamanya justru digit nomor.
- Halaman daftar adalah menu utama, jadi tanpa tombol Kembali (sama seperti sebelumnya); Bandingkan & Cari tetap ada Kembali.
