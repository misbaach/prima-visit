# Lembar keputusan — Revisi UI Follow up WhatsApp (Retail)

| | |
|---|---|
| Tanggal | 25 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi |
| Status | Disetujui (dari 7 gambar contoh: Admin Ringkasan/Daftar/Template, BA desktop & HP, Template WA BA) |
| Berlaku sejak | rilis berikutnya (tanpa migrasi) |
| Mengubah | tampilan `/follow-up`, `/follow-up/pantau`, `/follow-up/template`; halaman baru `/follow-up/aturan`; data & izin tetap |

## 1. Masalah

Follow up Retail tersebar di tiga halaman yang tampilannya berbeda: daftar kartu panjang (BA & pemantau sama), laporan per toko
berupa satu kartu per toko, dan Template WA yang mencampur template, template bersama, dan pengaturan otomatis. BA harus membuka
modal *Siapkan pesan* untuk melihat/menyiapkan pesan, dan pemantau tidak bisa langsung melihat BA mana yang paling tertinggal.
Ini modul kedua seri revisi UI bagian **Retail** (setelah Riwayat LogBook).

## 2. Pilihan

| Hal | Pilihan | Dipilih |
|---|---|---|
| Navigasi pemantau | a. tab garis bawah, tiap tab halaman sendiri (URL lama tetap) · b. satu halaman dengan tab JS | **a** |
| Pesan BA | a. bisa diubah langsung di panel, dikunci saat *Tandai terkirim* · b. hanya dari template seperti sebelumnya | **a** |
| Detail BA di desktop | a. panel menempel di kanan, follow up pertama langsung terbuka · b. laci menutupi daftar | **a** |
| Laporan per BA | a. satu tabel BA × toko, diurutkan dari yang paling tertinggal · b. kartu per toko | **a** |
| Nomor HP | a. utuh · b. disensor | **a** (permintaan pemilik di seri ini) |

## 3. Keputusan

> Pemantau (Admin, TL, Manager Retail) membuka **Follow up** dengan tab **Ringkasan · Daftar · Template WA · Aturan otomatis**
> (dua terakhir hanya Admin). BA membuka **Follow up WhatsApp** berupa daftar di kiri dan **panel pesan** di kanan: pilih
> template, ubah pesan bila perlu, *Buka WhatsApp*, lalu *Tandai terkirim*.

Rincian:
- **Tab pemantau** (`views/follow_up/_tabs.php`): Ringkasan = `/follow-up/pantau`, Daftar = `/follow-up` (lencana jatuh tempo
  semua BA dalam wilayah), Template WA = `/follow-up/template`, Aturan otomatis = `/follow-up/aturan` (baru, izin
  `followup.template`). Halaman bertab tanpa tombol *Kembali*; tombol *Pindahkan follow up* tetap di Ringkasan.
- **Ringkasan**: pilihan bulan & toko; satu kartu angka *Jatuh tempo* (+ terjadwal bulan ini), *Terkirim "n dari m"* (pink:
  "x belum dikirim, y terlambat" + tepat waktu %), *Dibalas*, *Membeli lagi* (% dari pesan terkirim) + *Cara menghitung*.
  Tabel **Per BA**: satu baris per BA × toko — *Belum dikirim* (keterangan "terlambat n hari" dari rencana tertua / "jatuh
  tempo hari ini"), *Terkirim n dari m*, *Dibalas*, *Membeli*, *Terjadwal*, panah ke daftar BA itu. Urutan: belum dikirim
  terbanyak, lalu rencana tertua, lalu nama. Kolom *Batal* dan *Jatuh tempo* terpisah dihapus (jatuh tempo = "dari m").
  HP: daftar ringkas per BA (bukan kartu tabel).
- **Daftar pemantau**: pil tab dengan jumlah, filter BA (+ chip toko bila disaring); baris berisi inisial, nama, nomor, pil
  status ("Terlambat n hari" pink / "Hari ini" kuning / tanggal), *Otomatis · Ulang tahun* atau *Manual · produk*, baris
  *Rencana · BA · toko · kunjungan terakhir/dari LogBook*, di kanan *Belum dikirim BA* + *Lihat pesan*. Tanpa tombol aksi.
- **BA — Follow up WhatsApp**: subjudul *nama · toko*, tombol *Template saya*. Kiri: pil (*Perlu dikirim* · *Terjadwal* ·
  *Menunggu hasil* · *Selesai*) + daftar. Kanan (≥ 1280 px): panel menempel, follow up pertama (atau yang di `#fu-<id>`)
  langsung terbuka dan baris ditandai pink. Di bawah 1280 px: kartu dengan *Lihat pesan & kirim* + menu ⋯, panel jadi laci.
- **Panel pesan**: pilih template → pesan dirangkai dengan data customer; kotak pesan bisa diubah; *Buka WhatsApp* & *Tandai
  terkirim* aktif hanya bila pesan terisi; variabel yang tersisa (mis. `{produk}`) ditolak di HP dan di server. Draf disimpan
  di perangkat (sessionStorage) agar tidak hilang setelah kembali dari WhatsApp. Pesan yang dikirim (`pesan` POST) dikunci
  saat *Tandai terkirim*; template yang dipilih tidak disimpan ulang. Menu ⋯: *Ubah rencana*, *Lihat profil customer*,
  *Minta tidak dihubungi*, *Batalkan follow up*. Modal *Siapkan pesan* dihapus.
- **Template WA Admin**: *Template bersama* 2 kolom, `{variabel}` disorot, centang *Tampilkan contoh isi* (customer contoh
  fiktif "Oline", produk contoh), tombol pensil membuka formulir; *Tambah template*.
- **Template WA BA** (`/follow-up/template`, tombol *Template saya*): *Template saya* (kotak kosong bergaris bila belum ada) +
  *Template bersama* dengan *Salin & ubah*; panel kanan *Template saya baru* (Nama, Dipakai untuk, Pesan, chip *Sisipkan data
  customer*, *Pratinjau* mint); ringkasan aturan otomatis di bawah.
- **Aturan otomatis**: isi pengaturan pemicu yang dulu di Template WA, lebar isian seragam.
- Akun yang punya izin template **dan** `followup.manage` melihat tampilan pemantau. Teks memakai sapaan "kamu" seperti contoh.
- Tetap: breadcrumbs, warna Prima Field, aturan pesan & variabel, izin, laporan per bulan, pindahkan follow up.

## 4. Contoh pemeriksaan

1. BA di laptop (1280 px) → *Follow up WA* → follow up pertama terbuka di kanan; pilih *Sapaan umum* → pesan berisi nama
   customer & nama BA, *Buka WhatsApp* aktif.
2. Ubah pesan menjadi "… {produk} …" → *Buka WhatsApp* → muncul pesan agar `{produk}` diisi, WhatsApp tidak terbuka.
3. Ketik pesan, muat ulang halaman → pesan & template yang dipilih masih ada.
4. BA di HP → kartu *Lihat pesan & kirim* membuka laci; ⋯ → *Ubah rencana*.
5. Admin → *Follow up* → Ringkasan: BA dengan belum dikirim terbanyak di baris pertama, keterangan "terlambat n hari".
6. Admin → *Template WA* → centang *Tampilkan contoh isi* → isi template terisi contoh; TL hanya melihat Ringkasan & Daftar.

## 5. Dampak

- Tanpa migrasi. Model: `Retail_followup_report_model` (kolom `terlambat`, `tertua`, `ba_rows()`), `Retail_followup_model::due_all()`,
  `Retail_wa_template_model::sample_vars()`. Controller: `Follow_up` (tampilan BA vs pemantau, `pesan` POST saat terkirim),
  `Follow_up_pantau`, `Follow_up_template` (`aturan()`), rute `follow-up/aturan`.
- View baru `_tabs`, `_pills`, `_baris`, `_detail`, `_aksi`, `_template_card`, `_template_form`, `daftar`, `aturan`,
  `template_saya`; helper `retail_followup_pill/source/context/late`, `wa_template_html`; JS baru `assets/js/follow-up.js`
  (panel, penyusun pesan, draf, pratinjau template), `pdc-follow-up.js` mengirim isi kotak pesan.
- Uji `follow-up-retail`, `follow-up-retail-otomatis`, `follow-up-retail-pantau` disesuaikan.
