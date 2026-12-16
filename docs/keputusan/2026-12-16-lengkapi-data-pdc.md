# Lembar keputusan — Lengkapi data pelanggan PDC & antrean pembeli tanpa nomor

| | |
|---|---|
| Tanggal | 16 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi |
| Status | Disetujui |
| Berlaku sejak | rilis berikutnya (migrasi 077) |
| Lanjutan dari | [Pelanggan PDC](2026-12-15-pelanggan-pdc.md) · [Follow up otomatis](2026-12-16-follow-up-otomatis-pdc.md) |

## 1. Masalah

Tugas ulang tahun dan pesan WhatsApp bergantung pada data yang hampir kosong: dari 439 pelanggan PDC, belum ada yang punya
tanggal lahir atau persetujuan WhatsApp. Profil hanya bisa dibaca; perbaikan identitas hanya oleh Admin di Data Customer.

Selain itu ada 86 order kasir tanpa pelanggan (±6,5% nilai belanja): 79 dari 48 kontak Jubelio yang nomornya tersamar atau
tidak valid (11 kontak belanja berulang), 7 tanpa kontak. Belanja mereka tidak masuk ke pelanggan mana pun.

## 2. Pilihan

| Hal | Pilihan | Dipilih |
|---|---|---|
| Siapa mengisi data | a. semua peran PDC, hanya kolom yang masih kosong · b. hanya Admin / Admin PDC | **a** |
| Tanda "belum lengkap" | a. profil + bagian Tugas Hari Ini + filter Pelanggan · b. profil saja | **a** |
| Tindakan antrean | a. kaitkan ke pelanggan / buat pelanggan baru / tandai umum · b. kaitkan saja | **a** |
| Lingkup kaitan | a. per kontak Jubelio (order lama & berikutnya ikut) · b. per order | **a** |
| Siapa memproses antrean | a. semua peran PDC, batalkan oleh Admin & Admin PDC · b. hanya Admin PDC | **a** |

## 3. Keputusan

> **Lengkapi data.** Semua peran PDC boleh mengisi **tanggal lahir** dan **gender** pelanggan yang **masih kosong**, di kartu
> *Profil* pada halaman pelanggan. Setiap pengisian dicatat (siapa, kapan, nilai). Data yang sudah terisi hanya bisa diubah Admin
> di Data Customer. Data dianggap **belum lengkap** bila tanggal lahir, gender, atau persetujuan WhatsApp belum tercatat.
> Tanda ini muncul di kartu Profil, di bagian baru **Lengkapi data** di Tugas Hari Ini (pelanggan yang belanja **7 hari
> terakhir**), dan sebagai filter **Data belum lengkap** di daftar Pelanggan.
>
> **Pembeli tanpa nomor.** Menu baru **Pembeli tanpa nomor** berisi order kasir yang belum punya pelanggan, dikelompokkan per
> kontak Jubelio (atau per order bila tanpa kontak). Semua peran PDC bisa: **kaitkan** ke pelanggan yang ada (cari nama / HP /
> kode), **buat pelanggan baru** dengan nomor asli, atau **tandai pembeli umum**. Kaitan per kontak berlaku juga untuk order
> berikutnya dari kontak itu. Admin & Admin PDC bisa **membatalkan** kaitan; pembeli kembali ke antrean.

Rincian aturan:
- Tanggal lahir: umur 10–100 tahun. Gender: Perempuan / Laki-laki. Isian yang dikirim saat kolomnya sudah terisi ditolak
  (409) dan tidak mengubah apa pun.
- Persetujuan WhatsApp tetap dicatat di kartu *Status kontak* (fitur Pelanggan PDC); kartu Profil hanya mengingatkan.
- Bagian *Lengkapi data* tidak dikecualikan oleh *jangan dihubungi* atau follow up yang masih terbuka (tugasnya bertanya
  langsung di toko, bukan mengirim pesan). Tombolnya membuka profil (`#lengkapi`). *Lewati* berlaku sampai pelanggan belanja lagi.
- Kaitkan / buat baru: order dihitung ke belanja PDC pelanggan seperti hasil sinkron (kunjungan, belanja, kode & tanggal
  bergabung bila baru). Nomor yang sudah terdaftar → dikaitkan ke pemiliknya; nama pemilik tidak ditimpa.
- Kelompok yang sudah diproses tidak bisa diproses lagi (409) sampai kaitannya dibatalkan.
- Sinkron Jubelio mempertahankan kaitan: order baru dari kontak tertaut langsung masuk ke pelanggannya (atau ditandai umum), dan
  kontak tersamar yang dibaca ulang tiap 30 hari tidak lagi menghapus kaitan (sebelumnya disimpan dengan REPLACE).
- Batasan pembatalan: belanja & kunjungan PDC dikurangi lagi, tetapi tanggal bergabung, kode customer, dan tanggal datang yang
  sempat terisi tidak dikembalikan.

## 4. Contoh pemeriksaan

1. Masuk sebagai BA PDC → Tugas Hari Ini → bagian *Lengkapi data* berisi pelanggan yang belanja minggu ini dan datanya kurang
   → *Lengkapi* → isi tanggal lahir & gender → tersimpan, form hilang, log "diisi oleh …" tampil.
2. Pelanggan → *Data belum lengkap* → hanya pelanggan yang kurang tanggal lahir / gender / persetujuan WA.
3. *Pembeli tanpa nomor* → pilih kontak → cari pelanggan → *Kaitkan* → transaksinya muncul di riwayat belanja pelanggan itu.
4. Masuk sebagai Admin PDC → *Pembeli tanpa nomor* → tab *Sudah diproses* → *Batalkan* → pembeli kembali ke antrean.

## 5. Dampak

- Halaman yang berubah: profil pelanggan PDC (kartu Profil), Pelanggan (filter), Tugas Hari Ini (bagian *Lengkapi data*),
  menu baru *Pembeli tanpa nomor* (lencana = jumlah antrean).
- Data lama yang perlu disesuaikan (migrasi)? **Ya, kecil** — 077 menambah tabel `pdc_customer_fills`, kolom `kaitan`,
  `kaitan_oleh`, `kaitan_pada` di `jubelio_contacts` & `jubelio_orders`, dan jenis tugas `lengkapi` di `pdc_task_skips`. Tidak ada
  data lama yang diubah; antrean langsung berisi order tanpa pelanggan yang sudah ada.
- Perlu diumumkan ke: BA PDC · Supervisor PDC · Admin PDC.
- Baris di [ATURAN-AKSES.md](../ATURAN-AKSES.md) yang diubah: §3 (lengkapi data, pembeli tanpa nomor).
