# Rancangan — Pencatatan Live Selling BA PDC

| | |
|---|---|
| Tanggal | 18 Des 2026 |
| Disusun bersama | Pemilik aplikasi |
| Status | **Tahap 1 dibangun 18 Des 2026 (migrasi 084, §10)**; §8 no. 1–2 diputuskan 18 Des 2026; **Tahap 2a ekspor bulanan dibangun 18 Des 2026 (migrasi 085, §11)**; **Tahap 2b verifikasi & rekap dibangun 19 Des 2026 (migrasi 086, §12)**; §8 no. 3–5 diputuskan 23 Des 2026; **Tahap 3 insentif dibangun 23 Des 2026 (migrasi 097, §13)** |
| Menyentuh | [RANCANGAN-PDC.md](../RANCANGAN-PDC.md) — menu baru di Primaderma Center, terpisah dari Penjualan PDC (Jubelio POS) |

## 1. Masalah

BA PDC juga melakukan **live selling** di Shopee dan TikTok, tidak hanya untuk toko Primaderma Official tetapi juga untuk
toko **mitra** yang bekerja sama langsung dengan Primaderma. Hasil live menjadi dasar **insentif** BA.

Saat ini pencatatannya manual di spreadsheet: angka diketik ulang dari aplikasi, sulit diperiksa, dan tidak ada riwayat siapa
mengubah apa. Hasil live juga tidak bisa diambil dari Jubelio, karena:
- order dari live tidak bisa dibedakan dari order marketplace biasa;
- toko mitra tidak ada di Jubelio;
- Prima Field hanya menarik penjualan kasir (JUBELIO-POS) untuk PDC.

## 2. Yang sudah disepakati

| Hal | Keputusan |
|---|---|
| Pemilik toko live | Primaderma Official dan toko **mitra** yang bekerja sama langsung dengan Primaderma |
| BA per toko | Untuk saat ini **1 toko = 1 BA PDC** |
| Siapa mengisi | **BA sendiri**, lalu **diverifikasi Supervisor PDC** |
| Pencatatan harian | Setiap selesai live, BA mengisi **laporan sesi + foto layar "Live Berakhir"** dari aplikasi |
| Angka final | **File ekspor bulanan dari Seller Center** (Shopee / TikTok), diunggah BA pada **tanggal kunci** bulan berikutnya. BA diberi **sub-akun khusus live** dengan hak terbatas pada data live |
| Pembelian setelah live selesai | Tetap dihitung sebagai hasil live **sesuai atribusi platform** (mis. masuk keranjang saat live, bayar sesudahnya). Prima Field tidak menghitung atribusi sendiri; angka diambil apa adanya dari ekspor platform |
| Omzet untuk insentif | Omzet **setelah dikurangi batal dan retur** (cara mengambilnya lihat §4.6) |
| Kolom omzet final | Shopee **`Penjualan(Pesanan Siap Dikirim)`**; TikTok **`Attributed GMV`** (satu-satunya kolom omzet di ekspor TikTok) — diputuskan 18 Des 2026 |
| Tanggal kunci | **Tanggal 15 bulan berikutnya** — ekspor bulan X diambil & diunggah mulai 15 bulan X+1 — diputuskan 18 Des 2026 |
| Jadwal | BA boleh live **kapan saja** |
| Durasi minimum | **Total per hari, berbeda per BA** (mis. ada yang 5 jam, ada yang 2 jam per hari) |
| Durasi kurang | Hanya ditandai **peringatan**, tidak memotong insentif — diputuskan 23 Des 2026 |
| Rumus insentif | **Diatur Admin PDC** dengan bulan mulai berlaku: persen omzet final per platform, rupiah per jam live (opsional), bonus bertingkat (opsional) — diputuskan 23 Des 2026, rincian §13 |

## 3. Sumber data

### 3.1 Foto layar setelah live (harian)

| | Shopee ("Live Streaming Berakhir") | TikTok ("Selamat!") |
|---|---|---|
| Durasi | jam:menit:detik | menit |
| Omzet | Penjualan, Pesanan Dibuat | GMV Teratribusi (**dibulatkan**, mis. "Rp113,6rb") |
| Lainnya | Penonton Aktif, Dilihat, Komentar, Masukkan ke Keranjang | Produk terjual teratribusi, Tayangan, Komentar, Pengikut baru |

Angka di layar ini **sementara**: Shopee menulis "Terakhir Diperbarui …" dan TikTok menyebut "teratribusi" — pembelian yang
masuk setelah live dan pesanan batal belum (seluruhnya) tercermin. Karena itu foto dipakai sebagai **bukti sesi & durasi**,
bukan dasar insentif.

### 3.2 Ekspor TikTok — satu baris per sesi live

| Kolom ekspor | Dipakai untuk |
|---|---|
| `Room ID` | kunci unik sesi — unggah ulang memperbarui, tidak menggandakan |
| `Room Title` | judul live |
| `Start Time`, `End Time` | jam mulai & selesai (sampai detik) → durasi, tanggal, pencocokan dengan laporan harian |
| `Attributed GMV` | omzet live |
| `Attributed orders`, `Attributed items sold`, `Customers` | pesanan, produk terjual, pembeli |
| `Views`, `Comments`, `New followers` | penonton, komentar, pengikut baru (pelengkap) |

Catatan format: angka bergaya Inggris (`Rp75,400.00`), durasi `0h59m`, baris 1 berisi periode, judul kolom di baris 3.
**Nama toko tidak tercantum** di file, jadi BA memilih toko saat mengunggah.

### 3.3 Ekspor Shopee — satu baris rekap untuk periode yang dipilih (sebulan penuh)

| Kolom ekspor | Dipakai untuk |
|---|---|
| `Periode Data` | harus tepat satu bulan kalender (mis. `01-11-2026 - 30-11-2026`) |
| `User Id` | mencocokkan file dengan toko yang dipilih |
| `Penjualan(Pesanan Dibuat)` / `Penjualan(Pesanan Siap Dikirim)` | omzet kotor / omzet tanpa pesanan batal sebelum dikirim |
| `Pesanan(...)`, `Produk Terjual(...)` | pesanan & produk terjual (versi Dibuat dan Siap Dikirim) |
| `Jumlah Livestream`, `Jumlah Durasi Livestream` | banyak sesi & total durasi sebulan → pencocokan dengan laporan harian |
| `Penonton`, `Komentar`, `Tambah ke Keranjang` | pelengkap |

Catatan format: angka bergaya Indonesia (`Rp6.044.900`), durasi `37j56m59d` (jam, menit, detik), kolom berkelompok (Transaksi,
Kunjungan, Konversi, Interaksi, Promosi) dengan judul di baris 2. **Tidak ada rincian per sesi atau per hari** — karena itu
durasi harian Shopee bersumber dari laporan harian BA.

## 4. Rancangan alur

| Kapan | BA | Sistem | Supervisor PDC |
|---|---|---|---|
| Setiap selesai live | isi laporan sesi + foto (§4.3) | jumlahkan durasi per hari, beri peringatan bila di bawah target | memantau harian |
| Tanggal kunci bulan berikutnya | unggah ekspor bulanan per toko (§4.4) | cocokkan ekspor dengan laporan harian, tandai yang berbeda (§4.5) | verifikasi per BA, kunci bulan (§4.7) |

### 4.1 Akun live (diatur Admin PDC)

- Platform (Shopee / TikTok), nama toko, pemilik (**Primaderma Official** atau **mitra** + nama mitra), dan untuk Shopee
  **User Id** toko.
- **BA penanggung jawab dengan tanggal mulai berlaku.** Jika BA berganti, hasil sebelum tanggal itu tetap milik BA lama.
- Akun bisa dinonaktifkan tanpa menghapus riwayat. BA hanya bisa melapor untuk akun yang sedang menjadi tanggung jawabnya.

### 4.2 Target durasi per BA (diatur Admin PDC)

- Contoh: "BA A minimal 5 jam per hari mulai 1 Jan 2027". Target berlaku sejak tanggal tertentu, sehingga perubahan target
  tidak mengubah penilaian hari-hari sebelumnya.
- Durasi semua sesi BA pada satu tanggal (semua toko & platform) dijumlahkan. Bila kurang dari target → hari itu ditandai
  **peringatan**. Tidak ada akibat lain sampai eksekutif memutuskan.
- Sesi dihitung pada **tanggal mulainya** (sesi yang melewati tengah malam tidak dibelah).
- Setelah ekspor TikTok diunggah, durasi sesi TikTok yang cocok memakai angka ekspor (lebih tepat, sampai detik);
  durasi Shopee tetap dari laporan harian.

### 4.3 Laporan sesi harian (BA)

Diisi setiap selesai live, satu laporan per sesi (sehari boleh beberapa sesi):

| Isian | Wajib | Catatan |
|---|---|---|
| Akun live | ✓ | pilihan dari akun yang menjadi tanggung jawab BA |
| Tanggal & jam mulai | ✓ | tidak boleh di masa depan; dipakai mencocokkan dengan ekspor TikTok |
| Durasi | ✓ | diketik dari layar (jam:menit:detik atau menit); lebih dari 0 dan paling lama 24 jam |
| Foto layar "Live Berakhir" | ✓ | dikompres & disimpan di luar folder publik |
| Omzet sementara | | untuk pantauan saja, bukan dasar insentif |
| Catatan | | mis. live terputus lalu disambung |

- Sistem **tidak membaca angka dari foto**; foto adalah bukti yang dicocokkan Supervisor dengan isian bila perlu.
- Laporan yang jam mulainya hampir sama dengan laporan lain di akun yang sama (selisih ≤ 5 menit) diberi peringatan
  "mungkin ganda" sebelum disimpan.
- BA boleh mengubah/menghapus laporannya selama bulan itu **belum diajukan atau disetujui**. Waktu input tercatat, sehingga
  laporan yang diisi jauh setelah live terlihat oleh Supervisor.

### 4.4 Ekspor bulanan (BA, pada tanggal kunci)

1. Mulai **tanggal 15 bulan berikutnya** (tanggal kunci), BA mengunduh ekspor bulan sebelumnya dari Seller Center untuk
   setiap akun live, lalu mengunggahnya: pilih akun + bulan, unggah CSV. Unggahan sebelum tanggal 15 ditolak, karena data
   TikTok untuk live akhir bulan baru stabil ±14 hari kemudian.
2. Sistem memeriksa: format cocok dengan platform akun, User Id cocok (Shopee), periode = bulan yang dipilih (Shopee: bulan
   penuh; TikTok: semua sesi berada di bulan itu), angka & durasi terbaca.
3. Sistem menampilkan **pratinjau**: ringkasan angka, hasil pencocokan (§4.5), dan baris yang ditolak beserta alasannya.
4. BA menekan **Simpan**. File asli disimpan privat sebagai bukti, bersama siapa & kapan mengunggah.

Unggah ulang untuk akun + bulan yang sama **menggantikan** ekspor sebelumnya (riwayat unggahan tetap tersimpan). Bulan yang
sudah disetujui tidak bisa diubah lewat unggahan.

### 4.5 Pencocokan ekspor dengan laporan harian

**TikTok** (per sesi) — sesi ekspor dipasangkan dengan laporan harian pada akun yang sama bila jam mulainya selisih
**≤ 15 menit** (usulan). Sistem menandai:
- sesi di ekspor **tanpa laporan harian** (BA lupa melapor);
- laporan harian **tanpa sesi di ekspor** (mungkin salah akun/jam, atau sesi tidak tercatat platform);
- durasi laporan berbeda **> 10 menit** dari ekspor.

**Shopee** (rekap sebulan) — dibandingkan dengan total laporan harian bulan itu pada akun yang sama. Sistem menandai bila:
- `Jumlah Livestream` ≠ jumlah laporan;
- `Jumlah Durasi Livestream` berbeda **> 5%** dari total durasi laporan (usulan).

Tanda **tidak memblokir** penyimpanan; Supervisor yang memutuskan saat verifikasi. Ambang (15 menit, 10 menit, 5%) adalah
usulan awal dan bisa diubah.

### 4.6 Omzet final

Omzet dasar insentif diambil **hanya dari ekspor bulanan** pada tanggal kunci (diputuskan 18 Des 2026):
- **Shopee:** `Penjualan(Pesanan Siap Dikirim)` — sudah tanpa pesanan batal sebelum dikirim; retur belum dikurangi.
- **TikTok:** `Attributed GMV` — data TikTok baru stabil sekitar 14 hari setelah live, karena itu ekspor menunggu tanggal kunci.

Omzet sementara di laporan harian hanya untuk pantauan. Bila eksekutif meminta potongan retur yang persis, perlu sumber
tambahan (laporan pesanan/retur per order) — dibahas terpisah.

### 4.7 Verifikasi (Supervisor PDC)

- Diverifikasi **per BA per bulan**, bukan per sesi (contoh TikTok: puluhan sesi sebulan untuk satu toko).
- BA **mengajukan** bulan setelah semua ekspor akunnya diunggah. Supervisor melihat: durasi per hari vs target (hari
  peringatan ditandai), hasil pencocokan §4.5, foto laporan, omzet final per toko & platform, dan file ekspor.
- **Setujui** → bulan itu terkunci untuk BA tersebut. **Kembalikan** → wajib catatan; BA memperbaiki laporan atau unggah ulang.
- Membuka kunci yang sudah disetujui hanya oleh Admin PDC, dengan alasan, dan tercatat.

### 4.8 Rekap & ekspor

- **Bulan berjalan:** pantauan dari laporan harian — durasi per hari vs target, jumlah sesi, omzet sementara.
- **Bulan disetujui:** rekap per BA, per toko, per platform — durasi, hari peringatan, sesi, omzet final, pesanan.
- Ekspor Excel untuk keuangan (tercatat di log ekspor seperti ekspor PDC lain).
- Kolom **insentif** (Tahap 3, §13): rumus diatur Admin PDC dengan **bulan mulai berlaku**; angka dibekukan saat bulan disetujui
  agar perubahan rumus tidak mengubah bulan yang sudah ditutup.

## 5. Hak akses (usulan)

| Izin | BA PDC | Supervisor PDC | Admin PDC |
|---|---|---|---|
| `pdc.live` — laporan sesi, unggah ekspor, ajukan bulan, lihat hasil live **miliknya** | ✓ | ✓ | ✓ |
| `pdc.live_verify` — lihat semua BA, setujui / kembalikan bulan | | ✓ | ✓ |
| `pdc.live_settings` — akun live, target durasi, buka kunci bulan | | | ✓ |

Admin (super) memiliki semua izin seperti biasa. Peran lapangan (BA/TL/MR) tidak melihat menu ini.

## 6. Data yang disimpan (gambaran)

| Data | Isi pokok |
|---|---|
| Akun live | platform, nama toko, pemilik/mitra, User Id Shopee, aktif |
| Penanggung jawab akun | akun, BA, berlaku sejak |
| Target durasi | BA, menit per hari, berlaku sejak |
| Laporan sesi | akun, BA, mulai, durasi detik, foto (privat), omzet sementara, catatan, waktu input |
| Unggahan ekspor | akun, bulan, file (privat), pengunggah, waktu, ringkasan pratinjau, aktif/digantikan |
| Sesi ekspor TikTok | unggahan, Room ID, judul, mulai, selesai, durasi detik, GMV, pesanan, produk terjual, pembeli, penonton, komentar, laporan sesi pasangannya |
| Rekap ekspor Shopee | unggahan, omzet (Dibuat & Siap Dikirim), pesanan, produk terjual, jumlah live, total durasi, penonton, komentar, keranjang |
| Verifikasi bulan | BA, bulan, status (terbuka / diajukan / disetujui / dikembalikan), pemeriksa, catatan, riwayat |

## 7. Di luar cakupan

- Hasil live **tidak** dijumlahkan ke halaman Penjualan PDC (Jubelio POS), Laporan Penjualan, atau KPI lapangan.
- **Tidak** memakai API Shopee/TikTok (butuh izin aplikasi resmi dari platform); cukup foto + file ekspor.
- **Tidak** membaca angka dari foto layar secara otomatis.
- Hadiah/gift live TikTok dan pengeluaran iklan tidak dicatat.
- Pembeli live tidak masuk buku customer PDC (file ekspor tidak memuat data pembeli).

## 8. Yang belum diputuskan

| No | Pertanyaan | Pengaruh |
|---|---|---|
| 1 | ~~Angka omzet insentif~~ — **diputuskan 18 Des 2026:** Shopee `Pesanan Siap Dikirim`, TikTok `Attributed GMV` | Kolom yang dipakai rekap & insentif |
| 2 | ~~Tanggal kunci ekspor bulanan~~ — **diputuskan 18 Des 2026:** tanggal 15 bulan berikutnya | Kapan BA mengekspor & Supervisor memverifikasi |
| 3 | ~~Batas waktu laporan harian~~ — **diputuskan 23 Des 2026:** tanpa batas; laporan yang diisi lebih dari 1 hari setelah live cukup ditandai "Dilaporkan N hari kemudian" (sudah ada sejak Tahap 1) | Tidak ada penolakan laporan |
| 4 | ~~Rumus insentif~~ — **diputuskan 23 Des 2026:** diatur Admin PDC, berlaku sejak bulan tertentu (§13) | Kolom insentif di rekap (Tahap 3) |
| 5 | ~~Akibat durasi kurang~~ — **diputuskan 23 Des 2026:** hanya peringatan, tidak memotong insentif | — |

## 9. Tahapan kerja

| Tahap | Isi | Bisa mulai |
|---|---|---|
| **1. Laporan harian** | akun live & penanggung jawab, target durasi, laporan sesi + foto, pantauan durasi harian & peringatan | **sekarang** (tidak menunggu §8) |
| **2. Ekspor bulanan & verifikasi** | unggah ekspor TikTok & Shopee + pratinjau, pencocokan, ajukan/verifikasi/kunci bulan, rekap & ekspor Excel | **sekarang** (§8 no. 1–2 diputuskan 18 Des 2026) |
| **3. Insentif** | rumus insentif berlaku-sejak, kolom insentif di rekap & ekspor | **dibangun 23 Des 2026 (§13)** |

Pengujian memakai **file contoh rekaan** dengan format yang sama; file ekspor asli toko tidak dimasukkan ke repo.

## 10. Tahap 1 — yang dibangun (18 Des 2026, migrasi 084)

Sesuai §4.1–4.3 dan §5 (`pdc.live`, `pdc.live_verify` — sementara untuk memantau, `pdc.live_settings`). Keputusan rinci yang
diambil saat membangun:

| Hal | Keputusan |
|---|---|
| Hari tanpa laporan | **Tidak dinilai** (bisa libur); peringatan hanya untuk hari yang ada laporannya tetapi totalnya kurang dari target |
| Target belum diatur | Ditulis "Belum diatur", hari tidak dinilai; target 0 = "Tanpa target" |
| Kekurangan durasi | Dibulatkan ke atas per menit (kurang 1 menit 17 detik → "Kurang 2m") |
| Berlaku sejak | Hari ini atau **tanggal mundur** (BA sudah live sebelum diatur); tanggal masa depan ditolak agar perubahan langsung terlihat |
| Penanggung jawab berganti | Laporan lama tetap milik BA pelapor; BA lama masih bisa melapor sesi pada tanggal saat ia memegang akun |
| Laporan terlambat | Belum dibatasi (§8 no. 3); laporan yang diisi lebih dari 1 hari setelah live ditandai "Dilaporkan N hari kemudian" |
| Mungkin ganda saat mengubah | Tidak dicek ulang bila akun & jam mulai tidak diganti |
| Ubah & hapus | Hanya laporan sendiri, selama bulannya tidak terkunci (kunci bulan: Tahap 2b, §12) |

## 11. Tahap 2a — ekspor bulanan (18 Des 2026, migrasi 085)

Tahap 2 dibagi dua: **2a** unggah ekspor + pratinjau + pencocokan (§4.4–4.6), **2b** ajukan / verifikasi / kunci bulan
(§4.7), rekap & ekspor Excel (§4.8), dan durasi sesi TikTok dari ekspor untuk penilaian harian (§4.2). Keputusan rinci 2a:

| Hal | Keputusan |
|---|---|
| Siapa mengunggah | BA yang memegang akun pada **minimal satu hari** di bulan itu; Admin PDC (`pdc.live_settings`) boleh membantu |
| Tanggal kunci | Unggahan bulan X ditolak sebelum **tgl 15 bulan X+1**; bulan berjalan tidak bisa diunggah |
| Pratinjau | Kiriman pertama hanya memeriksa file; **Simpan** pada kiriman kedua — tanpa file sementara di server |
| Periode | Shopee harus tepat satu bulan kalender (ditolak bila tidak). TikTok: sesi di luar bulan ditolak per baris; periode file yang tidak sebulan penuh hanya **peringatan** (batas rentang ekspor TikTok belum diketahui) |
| Salah pilih akun | Shopee: User Id file harus sama dengan User Id akun (akun tanpa User Id → minta Admin PDC mengisi). TikTok: Room ID yang sudah ada di ekspor aktif akun lain → ditolak |
| File dibuka di Excel | Room ID berubah jadi `1,00E+18` → baris ditolak dengan pesan "file mungkin pernah dibuka & disimpan ulang di Excel" |
| Durasi sesi TikTok | Dari `End Time − Start Time` (sampai detik), bukan kolom `Duration` yang hanya jam & menit |
| Unggah ulang | Menggantikan ekspor aktif; unggahan & file lama tetap tersimpan dan bisa dibuka (bertanda "sudah digantikan") |
| Pencocokan | Dihitung saat ditampilkan, sehingga laporan harian yang ditambah setelah unggah ikut dicocokkan |
| Ekspor tanpa sesi | TikTok tanpa sesi (BA tidak live di akun itu) tetap sah sebagai bukti |

## 12. Tahap 2b — verifikasi & rekap (19 Des 2026, migrasi 086)

Keputusan rinci yang diambil saat membangun §4.7–4.8 (dan §4.2 durasi dari ekspor):

| Hal | Keputusan |
|---|---|
| Status bulan | Riwayat aksi disimpan utuh; status = aksi terakhir: *Belum diajukan*, *Menunggu verifikasi*, *Disetujui*, *Dikembalikan* |
| Syarat ajukan | Bulan sudah lewat & sudah tanggal kunci; BA memegang minimal satu akun di bulan itu; **semua** akun itu punya ekspor aktif |
| Yang terkunci | Selama *Menunggu verifikasi* / *Disetujui*: laporan harian bulan itu (tambah, ubah, hapus, pindah bulan) & unggah ulang ekspor akun yang dipegang BA tersebut. *Dikembalikan* membuka lagi |
| Catatan | Wajib saat **Kembalikan** & **Buka kunci**; opsional saat Ajukan & Setujui |
| Bulan sendiri | Supervisor / Admin PDC tidak bisa memverifikasi bulannya sendiri |
| Buka kunci | Hanya `pdc.live_settings`, dari *Disetujui* → *Belum diajukan* (BA memperbaiki lalu mengajukan lagi) |
| Omzet final per BA | Mengikuti **penanggung jawab akun**, bukan pelapor: TikTok per sesi menurut tanggal mulai; Shopee (rekap sebulan tanpa rincian per hari) milik penanggung jawab di **hari terakhir bulan**. Omzet pada hari tanpa penanggung jawab ditampilkan sebagai peringatan & baris *(Tanpa BA)* di Excel |
| Durasi TikTok | Sesi laporan yang berpasangan dengan sesi ekspor memakai durasi ekspor (sampai detik) untuk total harian & target; Shopee tetap durasi laporan (ekspor hanya total sebulan) |
| Rekap Excel | Satu baris per BA per bulan; bisa diunduh untuk bulan mana pun (bulan berjalan: omzet final & status kosong). Kolom insentif ditambahkan di Tahap 3 (§13) |
| Notifikasi | Supervisor: bulan BA lain menunggu verifikasi. BA: dikembalikan / dibuka kunci (perlu tindakan) atau disetujui (informasi), 14 hari |

## 13. Tahap 3 — insentif (23 Des 2026, migrasi 097)

Keputusan pemilik aplikasi 23 Des 2026: rumus **bisa diatur Admin PDC**; durasi kurang **hanya peringatan**; laporan terlambat
**cukup ditandai**.

| Hal | Keputusan |
|---|---|
| Siapa mengatur | Pemegang `pdc.live_settings` (Admin & Admin PDC) di Pengaturan live selling → **Rumus insentif**. Tanpa izin baru |
| Berlaku sejak | Per **bulan** (bukan tanggal). Bulan X memakai rumus dengan bulan mulai berlaku terbaru yang ≤ X. Satu bulan hanya satu rumus. Bulan mundur & bulan depan boleh |
| Unsur rumus | **Persen omzet final** Shopee & TikTok (masing-masing, 0–100, dua desimal, boleh koma); **rupiah per jam live** (opsional, dari total durasi laporan sebulan — durasi TikTok berpasangan memakai durasi ekspor); **bonus tingkat** (opsional, paling banyak 3: omzet final total ≥ Rp X → tambahan Y%) |
| Bonus tingkat | Tingkat tercapai dengan persen terbesar yang dipakai; persennya dikalikan **seluruh** omzet final total (Shopee + TikTok), bukan hanya kelebihan di atas batas |
| Pembulatan | Tiap bagian dibulatkan ke rupiah; total = persen omzet + bonus tingkat + jam live |
| Omzet dasar | Omzet final per BA seperti §12 (penanggung jawab akun). Omzet pada hari tanpa penanggung jawab tidak menghasilkan insentif |
| Durasi kurang | Tidak memotong insentif (hanya peringatan seperti Tahap 1) |
| Perkiraan vs final | Bulan yang sudah lewat & belum disetujui: **Perkiraan** dari omzet final saat itu + rumus yang berlaku. Saat **Setujui**: angka & salinan rumus **dibekukan**; mengubah / menghapus rumus tidak mengubahnya. **Buka kunci** menghapus angka beku → kembali perkiraan sampai disetujui lagi |
| Belum ada rumus | Ditulis "Belum ada rumus". Bulan yang disetujui sebelum ada rumus tetap begitu; buka kunci lalu setujui lagi untuk menghitungnya |
| Siapa melihat | Kartu **Insentif** di halaman live BA (BA sendiri, Supervisor, Admin PDC) untuk bulan yang sudah lewat, lengkap dengan rincian. Kolom **Insentif** di halaman tim (bulan lalu) |
| Rekap Excel | Tambahan kolom: Status insentif (Final / Perkiraan / Belum ada rumus), Rumus berlaku sejak, Insentif omzet, Bonus tingkat, Insentif jam live, Insentif total. Baris *(Tanpa BA)* dikosongkan |
| Laporan terlambat | Tidak ada batas; tanda "Dilaporkan N hari kemudian" (Tahap 1) tetap |
| Data | `pdc_live_incentive_rules` (rumus) & `pdc_live_incentives` (angka beku per BA per bulan + salinan rumus JSON) |
