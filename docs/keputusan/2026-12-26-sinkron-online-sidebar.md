# Lembar keputusan — Tombol sinkron Pesanan Online & transisi sidebar

| | |
|---|---|
| Tanggal | 26 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi (permintaan), rincian teknis oleh pengembang |
| Status | Disetujui untuk dikerjakan |
| Berlaku sejak | rilis berikutnya (tanpa migrasi) |
| Mengubah | `/pdc/online` (kepala halaman), Pengaturan PDC → Sinkronisasi (kartu Pesanan online), endpoint baru `pdc/online/sinkron`; sidebar semua halaman |

## 1. Masalah

- Pesanan Shopee & Tokopedia hanya masuk lewat Cron per jam (setelah sinkron POS). Admin yang ingin melihat pesanan terbaru di
  *Pembeli Online* harus menunggu, dan halaman itu tidak memberi tahu kapan terakhir disinkron.
- Tombol ciut/lebar sidebar terasa patah: label langsung hilang/muncul, judul bagian & pemilih unit lenyap sehingga ikon
  meloncat naik, sementara lebar masih bergerak. Lapisan gelap laci HP muncul/hilang tanpa transisi.

## 2. Pilihan

| Hal | Pilihan | Dipilih |
|---|---|---|
| Letak tombol | a. kepala *Pembeli Online* + kartu Pesanan online di Pengaturan → Sinkronisasi · b. hanya Pengaturan | **a** |
| Izin | a. `pdc.sync` (sama dengan tombol sinkron POS: Admin & Admin PDC) · b. semua pemegang `pdc.online` | **a** — Supervisor PDC melihat status saja |
| Cek perusahaan Jubelio | a. tombol mengecek sendiri (`_check_company`) · b. jalankan sinkron POS dulu | **a** — lebih cepat, tanpa efek samping POS (follow up otomatis) |
| Lama satu klik | a. ≤ 100 pesanan baru / ±60 detik, sisanya Cron · b. sama dengan Cron (300 / 240 detik) | **a** — permintaan dari peramban tidak terputus di hosting |
| Judul bagian saat ciut | a. tetap di tempatnya, teks transparan + garis (tinggi sama) · b. disembunyikan, diganti garis tipis | **a** — ikon tidak bergeser naik-turun |
| Urutan transisi | a. ciut: teks memudar lalu lebar menyusut; lebar: lebar dulu lalu teks muncul · b. serempak | **a** |

## 3. Keputusan

> **Pembeli Online** menampilkan *Sinkron terakhir …* di kepala halaman dan tombol **Sinkron sekarang** untuk Admin & Admin
> PDC. Tombol yang sama ada di kartu *Pesanan online dari Jubelio*. **Sidebar** ciut/lebar dengan transisi bertahap yang halus.

Rincian:
- `Jubelio_online_sync_model::run_now()` — kunci MySQL yang sama dengan Cron (bila sedang berjalan: "dilewati"), cek perusahaan
  Jubelio dulu (salah perusahaan → gagal & tercatat seperti POS), batas `NOW_DETAILS` 100 / `NOW_BUDGET` 60 detik. Pesan:
  *"Sinkron pesanan online selesai. Pesanan online baru N, diperbarui N. …"*, halaman dimuat ulang.
- Kepala Pembeli Online: *Sinkron terakhir 5 menit lalu (26 Des, 10.15)*, *Sinkron gagal … · Lihat detail* (merah; tautan bila
  punya `pdc.settings`), atau *Belum pernah sinkron*.
- Sidebar (desktop ≥ 1280 px): `html.sb-anim` selama transisi; teks, judul, lencana & pemilih unit memudar 140 ms; lebar sidebar,
  padding isi halaman & bilah bawah Input LogBook 280 ms dengan kurva `cubic-bezier(0.32, 0.72, 0, 1)`; pemilih unit menyusut
  (max-height) alih-alih hilang. Judul bagian satu baris di semua lebar. Laci HP: kurva yang sama, lapisan gelap memudar.
  *prefers-reduced-motion*: tanpa tahap pudar.
- Tetap: Cron per jam (POS lalu online), kartu kesehatan sinkron, cookie `pf_sidebar`, tooltip & flyout sidebar ciut.

## 4. Akibat

- Tanpa migrasi. Endpoint baru `pdc/online/sinkron` (izin `pdc.online` + `pdc.sync`).
- Penanda `data-sb-sep` dibuang dari markup sidebar.
- Nama kunci MySQL sinkron Jubelio (POS & online) kini diberi awalan nama database (`Jubelio_sync_model::_lock_name`): kunci
  MySQL berlaku untuk seluruh server, sehingga sinkron di database laptop sempat membuat uji e2e di database `_test` melewatkan
  sinkron. Di server cPanel (satu database) tidak ada bedanya.
- Uji: `pdc-jubelio-online` (tombol, cek perusahaan, Supervisor tanpa tombol), `sidebar` (urutan transisi, ikon tidak meloncat,
  lapisan gelap laci), `input-logbook` (bilah bawah menunggu transisi). Sekalian diperbaiki: jumlah submenu Analitik PDC (6, sejak
  tab Online) dan tanggal pesanan tiruan yang meleset bila uji berjalan sebelum pukul 07.00 WIB.
