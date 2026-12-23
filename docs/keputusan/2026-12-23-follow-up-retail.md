# Lembar keputusan — Follow up WhatsApp tim Retail (tahap 1)

| | |
|---|---|
| Tanggal | 23 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi |
| Status | Disetujui — tahap 1 (migrasi 094) |
| Berlaku sejak | rilis berikutnya |

## 1. Masalah

Di LogBook, BA bisa mengisi *tanggal follow-up* dan catatannya, tetapi isian itu hanya muncul di kartu "Follow-up Mendatang"
di Dashboard BA: tanpa pesan WhatsApp, tanpa status (sudah dikirim? dibalas? membeli?), dan tidak bisa dipantau. Primaderma Center
sudah punya Follow up WhatsApp lengkap (migrasi 075); tim Retail belum.

## 2. Pilihan

| Hal | Pilihan | Dipilih |
|---|---|---|
| Lingkup | a. manual dulu (tanggal follow-up LogBook + buat dari profil) · b. langsung dengan pemicu otomatis | **a** — pemicu otomatis di tahap 2 |
| Pemilik follow up | a. BA yang melayani · b. toko · c. satu daftar tim seperti PDC | **a** — pesan dikirim dari HP BA |
| BA pindah toko | follow up ikut BA | **ikut BA** |
| BA dinonaktifkan | a. ditandai "BA nonaktif" · b. dipindah otomatis | **a** — tahap 2: Admin memindahkan ke BA lain sekaligus |
| Template WA | a. hanya Admin · b. BA boleh punya template sendiri + template bersama Admin | **b** |
| TL & Manager Retail | a. pantau · b. ikut mengirim | **a** — tahap 2 |
| Admin | a. lihat semua sejak tahap 1 · b. menunggu tahap 2 | **a** — hanya melihat, tanpa aksi |
| Template Retail vs PDC | a. terpisah · b. satu tabel | **a** — variabel berbeda ({toko}, {tanggal_kunjungan}) |
| "Jangan dihubungi" | a. satu status untuk kedua unit · b. per unit | **a** — customer yang menolak tidak disapa unit mana pun |

## 3. Keputusan

- **Tabel baru** (migrasi 094): `retail_wa_templates` (pemilik NULL = bersama, selain itu milik BA), `retail_followups`,
  `retail_followup_log`. Tabel PDC tidak disentuh.
- **Izin:** `followup.manage` (BA — membuat, mengirim, menandai, template pribadi), `followup.view_all` (Admin — melihat semua),
  `followup.template` (Admin — template bersama). Admin sengaja tidak memegang `followup.manage`.
- **Dari LogBook:** tanggal follow-up diisi → follow up milik BA kunjungan, template dipilih otomatis: ada pembelian → "setelah
  membeli", hanya sample → "setelah sample", selain itu "umum"; template pribadi BA didahulukan. `{produk}` = barang dibeli (atau
  sample bila tidak membeli). Satu LogBook paling banyak satu follow up (`asal_logbook_id` unik).
- **Manual** dari profil customer (tombol *Follow up WA*): konteks pesan dari LogBook terakhir customer itu.
- **Pesan:** kosong = dirangkai dari template saat ditampilkan; dikunci (termasuk nama BA di `{nama_ba}`) saat ditandai terkirim.
  Variabel: `{nama}`, `{produk}`, `{toko}`, `{tanggal_kunjungan}`, `{nama_ba}`.
- **Status** sama dengan PDC: direncanakan → terkirim → dibalas → membeli | batal; setiap langkah tercatat (siapa & kapan).
- **Peringatan:** bila customer sudah dikirimi WhatsApp oleh tim Primaderma Center atau BA lain dalam 7 hari, kartu & modal
  menampilkan peringatan agar tidak disapa beruntun.
- **Jangan dihubungi:** BA bisa mencatatnya dari kartu follow up; dicatat di status kontak bersama PDC, follow up terbuka BA itu
  untuk customer tersebut dibatalkan, dan follow up baru (manual maupun LogBook) tidak dibuat.
- **Data lama:** tanggal follow-up LogBook mulai hari migrasi dipindahkan menjadi follow up (kecuali customer "jangan dihubungi").
- **Dashboard BA:** kartu "Follow-up Mendatang" diganti "Follow up hari ini" (jatuh tempo + terlambat) dengan tautan ke halaman
  Follow up; menu *Follow up WA* berlencana jumlah jatuh tempo.

## 4. Tahap 2 (belum dikerjakan)

Pemicu otomatis (setelah sample, setelah pembelian, ulang tahun, lama tidak datang), Tugas Hari Ini untuk BA, pemantauan &
rekap untuk TL / Manager Retail, pemindahan massal follow up BA nonaktif oleh Admin.

## 5. Dampak

- Kode: `controllers/Follow_up.php`, `controllers/Follow_up_template.php`, `models/Retail_followup_model.php`,
  `models/Retail_wa_template_model.php`, `helpers/follow_up_helper.php`, `views/follow_up/*`; LogBook, Dashboard BA & profil
  customer memanggilnya; `assets/js/pdc-follow-up.js` dipakai bersama.
- Uji: `tools/tests/e2e/follow-up-retail.js` (baru), `tools/tests/unit/follow_up_retail.php` (baru).
- Dokumen: FITUR §5, ATURAN-AKSES §2 & §4.
