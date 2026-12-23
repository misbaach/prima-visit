# Lembar keputusan — Follow up WhatsApp Retail tahap 2B: menu Follow up & pindah BA nonaktif

| | |
|---|---|
| Tanggal | 23 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi |
| Status | Disetujui — tahap 2B (migrasi 098) |
| Berlaku sejak | rilis berikutnya |
| Melanjutkan | [2026-12-23-follow-up-retail-otomatis.md](2026-12-23-follow-up-retail-otomatis.md) (tahap 2A) |

## 1. Masalah

Setelah tahap 1 dan 2A, hanya BA dan Admin yang bisa membuka follow up WhatsApp Retail. TL dan Manager Retail tidak bisa melihat
apakah BA di wilayahnya mengirim follow up tepat waktu. Follow up milik BA yang dinonaktifkan juga tertahan: tidak ada yang bisa
mengirimnya, dan pemicu otomatis berhenti membuat follow up untuk customer BA itu.

## 2. Pilihan

| Hal | Pilihan | Dipilih |
|---|---|---|
| Tempat pantau | a. menu sendiri **Follow up** · b. ditempel di Performa BA | **a** — permintaan pemilik |
| Pembagian rekap | a. per BA · b. **per toko**, BA di dalamnya | **b** — permintaan pemilik |
| Angka yang dihitung | semua angka follow up di satu tempat | jatuh tempo, terkirim (+ tepat waktu), belum dikirim, dibalas, membeli, batal, terjadwal, otomatis |
| Pindah follow up BA nonaktif | a. satu BA pengganti untuk semua · b. **BA pengganti per toko** | **b** |
| Pemicu otomatis setelah pindah | a. berhenti · b. **dibuat untuk BA pengganti tokonya** | **b** — pilihan pengembang ("cara terbaik") |

## 3. Keputusan

> Menu baru **Riwayat & Laporan → Follow up** (`/follow-up/pantau`) untuk TL, Manager Retail, dan Admin: rekap follow up per toko,
> tiap toko dirinci per BA. Admin memindahkan follow up BA nonaktif **per toko** ke BA pengganti; pemicu otomatis berikutnya untuk
> customer BA itu ikut dibuat untuk penggantinya.

Rincian aturan:

- **Akses** — izin `followup.view_all` kini juga untuk TL & Manager Retail (sebelumnya hanya Admin). TL melihat toko di kotanya;
  Manager Retail melihat kota tanpa TL (aturan pantau BA yang sama dengan Performa BA); Admin melihat semua. Izin baru
  `followup.handover` (Admin) untuk *Pindahkan follow up*. Menu **Follow up WA** (Utama) kini hanya untuk BA.
- **Dasar hitungan** — follow up yang tanggal rencananya di bulan terpilih (13 bulan terakhir) dan sudah jatuh tempo (≤ hari ini).
  Sisanya di bulan itu = *Terjadwal*. Toko = toko follow up (LogBook asal / kunjungan terakhir customer); follow up tanpa toko
  dikelompokkan *Tanpa toko* (hanya terlihat oleh Admin, karena tidak terikat kota).
  - **Terkirim** ÷ jatuh tempo; **tepat waktu** = dikirim paling lambat sehari setelah tanggal rencana.
  - **Dibalas** = status *dibalas* / *membeli*, atau pernah ditandai dibalas; **dibalas** & **membeli** ÷ terkirim.
  - **Belum dikirim** = masih *direncanakan* padahal sudah jatuh tempo (ditandai warna).
- **Daftar** — tombol *Lihat* per BA membuka `/follow-up?ba=…&toko=…` (baca saja, chip toko bisa dihapus). Daftar pemantau
  dibatasi wilayah yang sama.
- **Pindahkan follow up** (`/follow-up/pindah`, Admin) — daftar BA nonaktif yang punya follow up / LogBook; per toko Admin memilih
  BA pengganti (usulan = BA aktif yang ditugaskan di toko itu) atau melewati toko itu.
  - Follow up terbuka (*direncanakan*, *terkirim*, *dibalas*) di toko itu pindah ke BA pengganti; kolom `dipindah_dari` &
    `dipindah_pada` mencatat asalnya, kartu menampilkan *Dipindahkan dari …*. Follow up yang sudah selesai tetap milik BA lama.
  - Tiap pemindahan dicatat di `retail_followup_handovers` (dari, ke, toko, jumlah, oleh, kapan). Catatan terakhir per BA & toko
    menjadi **pengganti** untuk pemicu otomatis: customer yang terakhir dilayani BA nonaktif di toko itu dibuatkan follow up untuk
    penggantinya (bila pengganti juga nonaktif, rantai diikuti sampai 5 langkah). BA nonaktif tanpa pengganti → tidak dibuat.
  - Lencana menu Follow up (Admin) = jumlah BA nonaktif yang masih punya follow up terbuka.

## 4. Akibat

- Data lama yang perlu disesuaikan (migrasi)? **Ya, kecil**: 098 menambah kolom `dipindah_dari`, `dipindah_pada` di
  `retail_followups`, tabel `retail_followup_handovers`, memberi `followup.view_all` ke TL & Manager Retail, dan izin baru
  `followup.handover` untuk Admin. Follow up lama tidak berubah.
- Kode: `controllers/Follow_up_pantau.php`, `Follow_up_pindah.php`, `models/Retail_followup_report_model.php`,
  `Retail_followup_handover_model.php` (baru); `Follow_up.php`, `Retail_followup_model`, `Retail_followup_auto_model`,
  `libraries/Layout.php`, `config/access.php`, `menu.php`, `routes.php`; `views/follow_up/pantau.php`, `pindah.php` (baru),
  `index.php`, `_item.php`.
- Uji: `tools/tests/e2e/follow-up-retail-pantau.js` (baru); `follow-up-retail.js`, `tools/tests/unit/follow_up_retail.php`
  disesuaikan.
- Dokumen: FITUR §5, ATURAN-AKSES §2.
- Perlu diumumkan ke: TL, Manager Retail, Admin (menu baru); BA (follow up bisa berpindah dari BA nonaktif).
