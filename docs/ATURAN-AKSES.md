# Aturan akses — siapa melihat apa

Satu halaman untuk memeriksa **siapa boleh melihat dan mengubah apa** di Prima Field. Ditulis dari kondisi aplikasi per
**14 Des 2026** (migrasi 072). Bila aturan berubah, halaman ini diubah **lebih dulu** (lewat [lembar keputusan](templates/LEMBAR-KEPUTUSAN.md)),
baru kodenya.

Sumber di kode: izin per peran di `application/config/access.php`, menu di `application/config/menu.php`, batas wilayah di
`application/core/Region_scope.php`. Rincian teknis per fitur: [FITUR.md](FITUR.md); rancangan Primaderma Center: [RANCANGAN-PDC.md](RANCANGAN-PDC.md).

**Cara membaca tabel:** **Ubah** = boleh menambah/mengubah · **Lihat** = hanya membaca · **—** = tidak ada di menu dan ditolak
bila dibuka lewat alamat langsung.

## 1. Prinsip

1. **Dua unit kerja dalam satu aplikasi.** *Retail/lapangan* (BA, Team Leader, Manager Retail) dan *Primaderma Center* (BA PDC,
   Supervisor PDC, Admin PDC). Masing-masing hanya melihat toko, stok, LogBook, laporan, dashboard dan target miliknya sendiri.
   **Admin** melihat keduanya lewat **pemilih unit** *Retail | Primaderma Center* (sidebar di desktop, bagian atas layar di HP & tablet): menu & beranda mengikuti
   unit yang dipilih, setelah login Admin masuk ke unit terakhir ([keputusan 14 Des 2026](keputusan/2026-12-14-pemilih-unit.md)).
   Peran satu unit tidak melihat pemilih. Data Customer, Pengguna & Role, Permission, Log Ekspor ada di kedua unit; Pengaturan per unit (Retail `/pengaturan` berisi kartu *Umum*; PDC `/pdc/pengaturan` hanya kartu Primaderma Center).
2. **Satu buku customer bersama.** Satu nomor HP = satu customer. **Data Customer** dilihat semua peran, dari kedua unit, termasuk
   riwayat kunjungan retail dan belanja PDC. Hanya **Admin** yang boleh mengubah data customer (pengecualian: peran PDC boleh
   mengisi tanggal lahir & gender yang **masih kosong** — §3). **Menambah** customer baru tanpa LogBook / kasir: Admin & peran
   PDC ([keputusan 20 Des 2026](keputusan/2026-12-20-tambah-customer-gabung-manual.md)).
3. **Angka per unit.** Kunjungan & belanja customer tidak pernah digabung: angka retail dari LogBook, angka PDC dari kasir Jubelio.
4. **Wilayah.** Peran retail dibatasi kota (lihat §4). Akun tanpa kota tidak melihat data apa pun (*fail-closed*), bukan semua data.
5. **Izin bisa disesuaikan per akun.** Admin dapat menambah/mencabut izin satu akun di menu **Permission**. Tabel di bawah adalah
   **bawaan per peran**. Akun PDC tetap tidak melihat data lapangan walau diberi izin lapangan.

## 2. Peran retail & Admin

| Fitur / data | BA | Team Leader | Manager Retail | Admin |
|---|---|---|---|---|
| Pilih toko hari ini | Ubah (wajib sebelum bekerja) | — | — | — |
| Input LogBook customer | Ubah | — | — | — |
| Riwayat LogBook (termasuk foto bersama customer — [keputusan 19 Des 2026](keputusan/2026-12-19-akses-foto.md)) | Lihat — miliknya sendiri | Lihat — kota yang dipegangnya | Lihat — semua BA (nasional, [keputusan 24 Des 2026](keputusan/2026-12-24-mr-pantau-nasional.md)) | Lihat — semua |
| **Edit LogBook** (`/logbook/ubah/<id>`: semua isian — tanggal, BA, toko, customer, produk, follow-up, foto; stok, hitungan customer & follow up ikut dikoreksi; alasan wajib + riwayat perubahan; izin `logbook.edit`, migrasi 105) | — | — | — | Ubah — LogBook di wilayahnya |
| **Follow up WhatsApp** (`/follow-up`: dari tanggal follow-up LogBook, profil customer, atau pemicu otomatis; buka WhatsApp, tandai status — siapa & kapan dicatat; [keputusan 23 Des 2026](keputusan/2026-12-23-follow-up-retail.md)) | Ubah — miliknya sendiri | Lihat — toko di kotanya (menu *Follow up*, migrasi 098) | Lihat — semua BA (menu *Follow up*, nasional) | Lihat — semua BA; *Pindahkan follow up* BA nonaktif per toko (`followup.handover`) |
| Template WA follow up (`/follow-up/template`) | Ubah template pribadi; pakai & salin template bersama | — | — | Ubah template bersama |
| Pengaturan follow up otomatis (bagian di Template WA: aktif & jumlah hari — setelah sample, setelah membeli, lama tidak datang, ulang tahun; migrasi 096) | Lihat ringkasan | — | — | Ubah |
| Stok toko | Lihat; catat kondisi tester & stok opname (toko di kotanya) | Lihat | — | Lihat; penyesuaian stok |
| **Stok TL** (`/stok-tl`: sample & tester di Team Leader — On Hand / On Reserve / On Delivery / On Available; izin `stok_tl.view`, koreksi `stok_tl.manage`, migrasi 124, [keputusan 2 Jan 2027](keputusan/2027-01-02-stok-tl.md)) | — | Lihat — stoknya sendiri | Lihat — semua TL | Lihat semua TL; koreksi & stok awal |
| **Kiriman TL** (`/stok-tl/kiriman`: kiriman PE → TL, konfirmasi terima per produk, selisih; izin `stok_tl.kirim` — PE & Admin, migrasi 125) | — | Lihat kirimannya; konfirmasi penerimaan | Lihat — semua | Lihat semua; catat & batalkan kiriman; putuskan selisih |
| Selisih stok opname | — | — (disembunyikan sejak 25 Des 2026, migrasi 108) | — (disembunyikan sejak 26 Des 2026, migrasi 111) | Ubah (verifikasi; notifikasi semua kota — selisih kota ber-TL sejak 108 & kota tanpa TL sejak 111 dicek Admin) |
| Surat permohonan produk | Ubah (buat; batalkan surat stok TL sebelum disetujui TL) | Ubah (validasi tahap TL; kurangi jumlah surat stok TL) | Ubah (validasi tahap MR; kurangi jumlah surat stok TL) | Ubah (semua tahap, kirim ulang email, catat penerimaan) |
| Laporan kiriman | — | — | Lihat | Lihat |
| Kunjungan toko TL | — | Ubah (catat kunjungan) | Lihat (pantau) | Lihat (pantau) |
| Target & KPI | Lihat — miliknya | — (disembunyikan sejak 25 Des 2026, migrasi 108) | Ubah (semua BA) | Ubah |
| Performa BA | — | Lihat | Lihat (semua BA) | Lihat |
| Laporan penjualan & sample | — | Lihat + ekspor | Lihat + ekspor — semua kota (migrasi 121, keputusan 28 Des 2026; izin `laporan.export` juga membuka ekspor LogBook, Performa, Permohonan, Kunjungan TL, Analitik & Data Customer) | Lihat + ekspor |
| **Analitik** (`/analitik`: analitik produk dari LogBook — Tahap A; tab *Sample & tester* `/analitik/sample` — Tahap B; tab *Toko & tim* `/analitik/laporan/tim` (toko — Tahap C, produktivitas BA — Tahap E; sejak PR 8A juga kinerja penjual PDC bagi `pdc.sales`) & detail toko; tab *Pelanggan*, *Follow up & kampanye* `/analitik/laporan/follow-up` (sejak PR 8B juga hasil kampanye PDC bagi `pdc.sales`), *Stok* — Tahap D–G, [keputusan 25 Des 2026](keputusan/2026-12-25-analitik-retail-lanjutan.md); izin `performa.view`, ekspor `laporan.export`) | — | Lihat + ekspor (kotanya) | Lihat (nasional) | Lihat + ekspor |
| **Laporan Analitik gabungan** (`/analitik/laporan`: ringkasan, angka utama, porsi kanal, tren 6 bulan; izin `analitik.retail` / `.pdc` / `.online`, migrasi 117, [keputusan 27 Des 2026](keputusan/2026-12-27-analitik-gabungan.md)) | — | Lihat — Retail kotanya | Lihat — Retail nasional (tanpa PDC & Online sejak migrasi 122, 28 Des 2026) | Lihat — semua kanal |
| Penanda & kartu dampak di Laporan Analitik (berlaku Semua / Offline / Online; lihat `analitik.dampak`, tambah & hapus `analitik.penanda`, migrasi 118) | — | Lihat — penanda Semua & Offline, dampak dari toko kotanya | Ubah — penanda Semua kanal & Offline (Online tidak, migrasi 122) | Ubah |
| Laporan Analitik: *Produk teratas*, *Arti istilah*, *Unduh PDF* (PR 3) · butir pembeli online *waktunya belanja lagi* / *mulai menghilang* (jumlah; tombol ke daftar nama hanya izin `pdc.online`) | — | Lihat · — | Lihat · — (tanpa Online, migrasi 122) | Lihat · Lihat + daftar |
| Laporan Analitik: *Yang perlu diperhatikan* (toko sepi / menurun, kanal turun, dampak penanda, pelanggan lama turun; PR 2B) · kartu *Pelanggan lama* per kanal (izin `analitik.dampak`) | — | Lihat — toko kotanya · Lihat | Lihat · Lihat | Lihat · Lihat |
| Buat follow up WhatsApp dari pencarian *Ajak kembali* (`/analitik/follow-up/buat`: satu follow up per customer, milik BA aktif yang terakhir mencatat LogBook-nya — BA nonaktif → penggantinya; maks. 300 sekali buat; izin `followup.analitik`, migrasi 109) | — | Buat (kotanya) | Buat (nasional) | Buat |
| Jadwal & kehadiran (sistem pabrik) | Lihat — miliknya | Lihat — miliknya + BA di kotanya | Lihat — semua + log absensi | Lihat — semua + log absensi |
| **Data Customer** | **Lihat** | **Lihat** (+ ekspor wilayahnya) | **Lihat** (+ ekspor, migrasi 121) | **Ubah** (+ ekspor) |
| **Analisis Kulit Mark-Vu** (`/analisis-kulit`: pindai QR → pratinjau → simpan; customer dari nomor HP, tanpa nomor = *Belum terhubung*; foto laporan ikut terlihat siapa pun yang boleh melihat hasilnya; izin `markvu.scan` / `markvu.view` — [keputusan 24 Des 2026](keputusan/2026-12-24-markvu-retail.md)) | Pindai · lihat — toko penugasannya + yang ia simpan | — (disembunyikan sejak 25 Des 2026, migrasi 108); hasil customer tetap terlihat di tab *Analisis kulit* profil | — (disembunyikan sejak 26 Des 2026, migrasi 111); hasil customer tetap terlihat di tab *Analisis kulit* profil | Pindai · lihat — semua |
| Simpan tautan saja (*Menunggu data*, laporan belum bisa diambil) & *Ambil ulang* — hasil tetap tercatat untuk toko & BA penyimpan tautan (izin `markvu.scan`) | Toko penugasannya + yang ia simpan | — | — | Semua |
| *Lengkapi laporan* — data 3 sisi wajah & foto lengkap ditambahkan ke hasil lama yang sama (izin `markvu.scan`) | Toko penugasannya + yang ia simpan | — | — | Semua |
| Hubungkan hasil *Belum terhubung* ke customer (nomor HP lama → customer itu, identitasnya tidak diubah; nomor baru → customer baru; izin `markvu.scan`) | Hasil dalam cakupannya | — | — | Semua |
| Hapus hasil Mark-Vu (customer tetap; izin `markvu.delete`) | — | — | — | Ya |
| Arsip Analisis Kulit LineVu lapangan (`/analisis-kulit/arsip`, diarsipkan; Primaderma Center punya sendiri — §3) | — | — | — | Lihat & hapus |
| Data master: kota & retailer | — | — | — (disembunyikan sejak 26 Des 2026, migrasi 111) | Ubah |
| Data master: toko | — | — | — (disembunyikan sejak 26 Des 2026, migrasi 111) | Ubah |
| Penugasan BA ke toko | — | — (disembunyikan sejak 25 Des 2026, migrasi 108) | — (disembunyikan sejak 26 Des 2026, migrasi 111) | Ubah (+ impor Excel) |
| Data master: produk | — | — (disembunyikan sejak 25 Des 2026, migrasi 108) | — | Ubah (+ foto produk) |
| Data master: Beauty Advisor | — | — | — | Ubah |
| Pengguna, Permission, Log ekspor, Pengaturan | — | — | — | Ubah |
| Primaderma Center (toko & tim PDC) | — | — | — | Ubah |

## 3. Peran Primaderma Center

| Fitur / data | BA PDC | Supervisor PDC | Admin PDC | Admin |
|---|---|---|---|---|
| Beranda Primaderma Center (ringkasan modul menurut izin masing-masing; grafik omzet per bulan izin `pdc.sales`, 22 Des 2026) | Lihat | Lihat | Lihat | Lihat (unit Primaderma Center) |
| Pengaturan → kartu **Toko & Tim** (`/pdc/pengaturan/toko`: informasi toko PDC + daftar akun PDC; izin `pdc.settings`, form toko izin `pdc.toko`) | — | — | Lihat | Ubah |
| **Laporan Analitik gabungan** (`/pdc/analitik/laporan`, tab pertama Analitik; izin `analitik.pdc` & `analitik.online`, migrasi 117) | — | Lihat — PDC + Online | Lihat — PDC + Online | Lihat — semua kanal |
| Sinkron Jubelio sekarang | — | — | Ubah | Ubah |
| Pesanan online Shopee & Tokopedia (sinkron otomatis setelah POS, migrasi 110; kartu di Pengaturan → Sinkronisasi izin `pdc.settings`) | — | — | Lihat | Lihat |
| **Pembeli Online** (`/pdc/online`: saringan, daftar, profil `/pdc/online/{id}`; izin `pdc.online`) · tab **Siklus & paket** Analitik PDC (`/pdc/analitik/laporan/siklus`, dulu Pola produk `/pdc/online/pola`, PR 7B) | — | Lihat | Lihat | Lihat |
| Ekspor Excel Pembeli Online (hasil saringan; izin `pdc.export`, tercatat di Log Ekspor) | — | — | Ya | Ya |
| Penanda Laporan Analitik (kenaikan harga / promo / kampanye + grafik sebelum / sesudah; pembuat dicatat; migrasi 115) — tambah & hapus izin `analitik.penanda`, kartu dampak izin `analitik.dampak` (migrasi 118) | — | Lihat (penanda & dampak) | Lihat penanda, tanpa kartu dampak | Ubah |
| Laporan Analitik: *Produk teratas*, *Arti istilah*, *Unduh PDF*, butir pembeli online + tombol ke daftar Pembeli Online (PR 3) | — | Lihat | Lihat | Lihat |
| Laporan Analitik: kartu *Pelanggan lama* (izin `analitik.dampak`, PR 2B) · *Yang perlu diperhatikan* | — | Lihat · Lihat | — · Lihat | Lihat · Lihat |
| Tautkan / lepas pembeli online ke customer (siapa & kapan dicatat; izin `pdc.online`) · bagian *Belanja online* di tab Riwayat belanja Data Customer | — | Ubah · lihat | Ubah · lihat | Ubah · lihat |
| **Penjualan** (`/pdc/penjualan`: omzet, transaksi, customer, barang terlaris, daftar transaksi POS) | — | Lihat | Lihat | Lihat |
| **Analitik** (`/pdc/analitik`: barang terlaris per qty & nominal, beli ulang, barang melambat, sering dibeli bersama, detail per barang; tab *Transaksi* `/pdc/analitik/transaksi`: filter nominal, barang, penjual, pelanggan, hari & jam, peta panas, daftar transaksi & pelanggan; izin `pdc.sales`, 23 Des 2026) | — | Lihat | Lihat | Lihat |
| Ekspor Excel hasil filter Analitik (`/pdc/analitik/ekspor`, transaksi atau pelanggan + no. HP; izin `pdc.export`, tercatat di Log Ekspor) | — | — | Ya | Ya |
| Follow up WhatsApp dari hasil filter Analitik (`/pdc/analitik/follow-up`: satu follow up per pelanggan, maks. 300 sekali buat; izin `pdc.sales` + `pdc.serve`, migrasi 099) | — | Buat | Buat | Buat |
| Retensi pelanggan (`/pdc/analitik/pelanggan`: pelanggan baru & kembali, kohort kembali ≤ 30/60/90 hari, nilai per frekuensi, perpindahan segmen; izin `pdc.sales`) | — | Lihat | Lihat | Lihat |
| Progres kulit sebelum–sesudah (tab *Profil kulit* `/pdc/analitik/laporan/kulit[?b=<kode>]`, juga di Analitik Retail bagi `pdc.sales` — PR 8B: pasangan cek LineVu, rekap per produk yang dibeli di antaranya; izin `pdc.sales`) | — | Lihat | Lihat | Lihat |
| Ringkasan mingguan (`/pdc/ringkasan[?minggu=<tanggal>]`: Senin–Minggu vs minggu sebelumnya, tombol di Beranda PDC & notifikasi lonceng tiap Senin; izin `pdc.sales`) | — | Lihat | Lihat | Lihat |
| Hasil kampanye follow up (tab *Follow up & kampanye* `/pdc/analitik/laporan/follow-up`, detail `/pdc/analitik/kampanye/<id>`: terkirim, dibalas, membeli, omzet tertaut, per pengirim; izin `pdc.sales`, migrasi 100) | — | Lihat | Lihat | Lihat |
| Ekspor Excel penjualan PDC (tercatat di Log Ekspor) | — | — | Ya | Ya |
| Kinerja per penjual (bagian di *Penjualan*: omzet, transaksi, pelanggan, follow up per penjual/akun) | — | Lihat | Lihat | Lihat |
| **Penjual Jubelio** (`/pdc/penjual`: tautkan penjual/kasir Jubelio ke akun PDC — siapa & kapan dicatat; izin `pdc.settings`) | — | — | Ubah | Ubah |
| **Pembeli PDC di Data Customer** (`/customer?daftar=pdc`: segmen; profil `/customer/lihat` + bagian PDC — status kontak, catatan, tab Follow up (tab Riwayat belanja terbuka untuk semua peran — §4); menu *Pelanggan* digabung 16 Des 2026; izin `pdc.serve`) | Lihat | Lihat | Lihat | Lihat |
| **Analisis Kulit** (`/pdc/analisis-kulit`: impor laporan LineVu ke toko PDC; lihat & bandingkan semua hasil seorang customer; identitas customer lama tidak ditimpa; izin `pdc.linevu`) | Impor · lihat | Impor · lihat | Impor · lihat | Impor · lihat |
| Hapus hasil Analisis Kulit PDC (beserta fotonya; izin `pdc.linevu_delete`) | — | — | Ya | Ya |
| Catatan pelanggan PDC (tidak terlihat tim retail) | Tulis · hapus miliknya | Tulis · hapus miliknya | Tulis · hapus semua | Tulis · hapus semua |
| Status kontak: dua tombol *Setuju* (boleh di-WA) / *Tidak* (= jangan dihubungi) — waktu & akun dicatat (17 Des 2026) | Ubah | Ubah | Ubah | Ubah |
| Lengkapi data pelanggan: tanggal lahir & gender yang **masih kosong** (siapa & kapan dicatat; yang terisi → Admin di Data Customer) | Isi | Isi | Isi | Isi |
| **Tugas Hari Ini** (`/pdc/tugas`: follow up jatuh tempo, ulang tahun, pelanggan baru, lengkapi data, hampir habis per barang, perlu perhatian; *Tester perlu tindakan* — termasuk belum dicek > 7 hari) — satu daftar tim | Lihat · lewati | Lihat · lewati | Lihat · lewati | Lihat · lewati |
| **Follow up WhatsApp** (`/pdc/follow-up`: buat, buka WhatsApp, ubah status / batal — siapa & kapan dicatat) | Ubah (semua follow up tim) | Ubah (semua follow up tim) | Ubah (semua follow up tim) | Ubah (semua follow up tim) |
| **Template WA** & **Aturan** (modul Follow up: `/pdc/follow-up/template` & `/pdc/follow-up/aturan`: template & aturan otomatis "N hari setelah belanja" — tambah, ubah, nonaktifkan; izin `pdc.settings`) | — (hanya memakai) | — (hanya memakai) | Ubah | Ubah |
| **Barang Jubelio** (`/pdc/template/lama-pakai`: lama pakai per barang + saran, dasar tugas *Hampir habis*; tautan ke Master Produk, dasar *Produk yang sering dibeli* gabungan di Data Customer, migrasi 083 — siapa & kapan dicatat; izin `pdc.settings`) | — | — | Ubah | Ubah |
| **Pembeli tanpa nomor** (`/pdc/tanpa-nomor`: kaitkan ke pelanggan, buat pelanggan baru, tandai pembeli umum — siapa & kapan dicatat) | Ubah | Ubah | Ubah | Ubah |
| Batalkan kaitan pembeli tanpa nomor | — | — | Ya | Ya |
| **Tester** (`/pdc/tester`: pajang beberapa barang Jubelio sekaligus, edit exp & kondisi, tandai sudah dicek, ganti, tarik dengan alasan — satu / banyak, riwayat — siapa & kapan dicatat; izin `pdc.tester`) | Ubah | Ubah | Ubah | Ubah |
| Tandai barang **tidak perlu tester** / *Perlu tester lagi* (keluar / masuk hitungan cakupan, revisi 23 Des 2026 — siapa & kapan dicatat) | Ubah | Ubah | Ubah | Ubah |
| **Live selling** (`/pdc/live`: lapor sesi live — akun, jam mulai, durasi, foto layar "Live Berakhir", omzet sementara — hanya untuk akun yang dipegang pada tanggal sesi; durasi harian vs target; izin `pdc.live`) | Lapor · ubah/hapus miliknya | Lihat semua BA + foto (`pdc.live_verify`) | Lihat semua BA + foto | Lihat semua BA + foto |
| Ekspor bulanan live selling (`/pdc/live/ekspor`: unggah CSV Seller Center per akun per bulan mulai tgl 15 bulan berikutnya, pratinjau & pencocokan, rincian, unduh file asli; izin `pdc.live`) | Unggah · lihat akun yang dipegang di bulan itu | Lihat semua (`pdc.live_verify`) | Unggah untuk BA (`pdc.live_settings`) · lihat semua | Unggah · lihat semua |
| Verifikasi bulan live selling (`/pdc/live/verifikasi/simpan`: ajukan setelah tgl 15 & semua ekspor terunggah; setujui / kembalikan dengan catatan; buka kunci dengan catatan; bulan diajukan/disetujui mengunci laporan & ekspor; bulan sendiri tidak bisa diverifikasi sendiri) | Ajukan bulannya | Setujui · kembalikan (`pdc.live_verify`) | Setujui · kembalikan · buka kunci (`pdc.live_settings`) | Semua |
| Rekap Excel live selling (`/pdc/live/rekap?bulan=`: per BA — durasi, hari kurang target, omzet sementara & final, status verifikasi, insentif; izin `pdc.live_verify`) | — | Unduh | Unduh | Unduh |
| **Insentif live selling** (migrasi 097: kartu di halaman live BA & kolom di halaman tim untuk bulan yang sudah lewat — *Perkiraan* sampai disetujui, *Final* = angka beku saat disetujui) | Lihat miliknya | Lihat semua BA (`pdc.live_verify`) | Lihat semua BA | Lihat semua BA |
| Pengaturan live selling (`/pdc/live/pengaturan`: akun live Shopee/TikTok, BA penanggung jawab & target durasi harian berlaku sejak tanggal tertentu, **rumus insentif** berlaku sejak bulan tertentu — tambah, ubah, hapus; izin `pdc.live_settings`) | — | — | Ubah | Ubah |
| **Pelanggan ganda** (`/pdc/gabung`: kandidat nama sama atau nomor HP beda satu digit, **Tambah pasangan** — pilih dua pelanggan sendiri — atau cari dari profil, bandingkan & gabungkan — siapa & kapan dicatat; izin `pdc.merge`) | — | Ubah (tanpa riwayat retail) | Ubah (tanpa riwayat retail) | Ubah (termasuk customer dengan LogBook / analisis kulit) |
| Batalkan penggabungan pelanggan (selama belum ada belanja baru) | — | — | Ya | Ya |
| Peringatan sinkron Jubelio bermasalah | Lihat (kartu merah) | Lihat (kartu merah) | Lihat (kartu merah + notifikasi) | Lihat (kartu merah + notifikasi) |
| **Data Customer** (semua customer, retail & PDC; akun PDC mulai di daftar *Pembeli Primaderma Center*) | **Lihat** | **Lihat** | **Lihat** | **Ubah** |
| **Tambah customer** (`/customer/tambah`: mis. cek kulit tanpa belanja — nama, nomor HP & gender wajib; kode SDA-PDC, asal *Input manual*; nomor terdaftar ditolak; izin `customer.create`) | Tambah | Tambah | Tambah | Tambah |
| Toko PDC (nama, kode, kota, retailer) | — | — | — | Ubah |
| Semua fitur lapangan (LogBook, stok & tester toko lapangan, permohonan, laporan, target, toko lapangan, penugasan BA, kunjungan TL, jadwal pabrik) | — | — | — | (lihat §2) |

Fitur PDC berikutnya (formulir QR, hapus permanen pelanggan, dst.) ditambahkan ke tabel ini per tahap —
lihat [RANCANGAN-PDC.md](RANCANGAN-PDC.md).

## 3b. Peran Analitik — Direktur, Manager PE, PE (migrasi 119–120)

[Keputusan 27 Des 2026](keputusan/2026-12-27-analitik-gabungan.md) §3. Ketiganya nasional (`wilayah.nasional`). Direktur & Manager PE
hanya membuka Analitik dan langsung ke Laporan Analitik setelah login. PE (migrasi 120) juga membuka halaman TL & Supervisor PDC
**baca saja** dengan pemilih unit Retail | Primaderma Center; beranda PE = Dashboard.

**Pantau saja (`akses.pantau`, migrasi 120):** server menolak semua permintaan selain GET (`MY_Controller::_reject_watch_write`,
403 *Akun pantau hanya bisa melihat*), kecuali aksi di `$watch_writes`: Akun saya (sandi, username, PIN, tanda tangan), tandai
notifikasi dibaca, tambah & hapus penanda Analitik. Tombol simpan di form AJAX & tombol hapus (`data-confirm-url`) disembunyikan
lewat `body[data-pantau]` (`assets/src/app.css`) dan banner *Mode pantau* tampil di atas halaman. Izin halaman yang sekaligus
membuka tombol simpan (`pdc.serve`, `pdc.tester`, `pdc.linevu`, `pdc.live`, `pdc.live_verify`, `pdc.online`) aman diberikan apa
adanya. Notifikasi *menunggu verifikasi* live selling tidak dikirim ke akun pantau.

| Fitur / data | Direktur | Manager PE | PE |
|---|---|---|---|
| Laporan Analitik — kanal Retail, Primaderma Center, Online (angka saja, tanpa nama pembeli) | Lihat | Lihat | Lihat |
| Tampilan eksekutif (`analitik.eksekutif`): kesimpulan, *Hal penting* tanpa tombol, tanpa tab rinci & produk teratas; menu Dashboard disembunyikan | Ya | Ya | — (tampilan lengkap) |
| Kartu dampak penanda & pelanggan lama (`analitik.dampak`) · Unduh PDF | Lihat | Lihat | Lihat |
| Tambah & hapus penanda (`analitik.penanda`) | — | Ubah | Ubah |
| Catat & batalkan kiriman sample & tester ke TL (`stok_tl.kirim`, migrasi 125) — satu-satunya hak tulis PE di Retail | — | — | Ubah |
| Tab Analitik lain (Produk, Toko, …) | — | — | Lihat |
| Retail: Dashboard, LogBook, Stok, Stok TL (+ notifikasi stok TL menipis), Kiriman TL, Performa, Laporan Penjualan, Pantau Follow up, Pantau Kunjungan TL, Data Customer, Jadwal | — | — | Lihat |
| Primaderma Center: Beranda, Tugas, Follow up, Analisis Kulit, Pembeli Online, Penjualan, Live (semua BA), Tester, Analitik PDC | — | — | Lihat |
| Permohonan, Target, Input LogBook, Selisih Stok, Gabung pelanggan, Pengguna, Data Master, Pengaturan | — | — | — |

## 4. Data Customer — rinciannya

| Yang tampil | Semua peran | Hanya Admin |
|---|---|---|
| Identitas: kode, nama, nomor HP utuh, gender, umur, alamat | Lihat | Ubah |
| Asal bergabung (tanggal, toko, kota, BA, lewat LogBook / Analisis Kulit / Jubelio / Input manual) | Lihat | Lihat |
| Kunjungan & belanja — **per unit** (*Retail* … / *PDC* …) | Lihat | Lihat |
| Terakhir datang & status (Baru / Aktif / Tidak aktif) — dari aktivitas terakhir di unit mana pun | Lihat | Lihat |
| Toko yang pernah didatangi (retail & Primaderma Center) | Lihat | Lihat |
| Kunjungan terakhir di toko retail (LogBook) | Lihat (tautan *Riwayat LogBook* hanya bagi yang berizin LogBook) | Lihat |
| Belanja terakhir di Primaderma Center (kasir Jubelio, barang = kode & nama Jubelio) | Lihat | Lihat |
| Tab **Riwayat belanja** (semua transaksi kasir Primaderma Center: total, rata-rata, *Biasanya belanja*, cari produk & periode, nota & barangnya) + belanja PDC di antara dua cek kulit di tab *Analisis kulit* — terbuka untuk semua peran sejak 25 Des 2026 (sebelumnya hanya `pdc.serve`) | Lihat | Lihat |
| Tab **Analisis kulit**: hasil Mark-Vu (toko) yang terhubung + hasil & foto LineVu (Primaderma Center); halaman hasil Mark-Vu & tombol *Buka laporan asli* terbuka dari sini walau di luar wilayah/toko ([keputusan 24 Des 2026](keputusan/2026-12-24-markvu-retail.md)). Halaman hasil LineVu tetap hanya Admin (arsip) & pemegang `pdc.linevu` | Lihat | Lihat |
| Ekspor Excel | TL: customer yang bergabung di kotanya atau pernah datang ke toko di kotanya | Semua |

BA Retail (izin `followup.manage`, migrasi 094) juga melihat di profil customer: status **Jangan dihubungi** (satu status bersama
Primaderma Center — BA bisa mencatatnya dari kartu follow up, tidak bisa mencabutnya) dan peringatan bila customer sudah dikirimi
WhatsApp oleh tim Primaderma Center / BA lain dalam 7 hari. Catatan & riwayat follow up PDC tetap tidak terlihat.

Kode customer tetap satu seumur hidup, dari tempat pertama ia tercatat: di toko retail → `<kode kota>-<kode toko>-000001`,
di Primaderma Center → `SDA-PDC-000001`. Kode tidak berubah walau customer kemudian belanja di unit lain.

## 5. Wilayah (peran retail)

| Peran | Kota yang terlihat |
|---|---|
| Admin, Manager Retail, Direktur, Manager PE, PE | Semua kota (izin `wilayah.nasional`) |
| Team Leader | Kota yang dipegangnya (bisa lebih dari satu) |
| BA | Tidak dibatasi kota, melainkan per akun: LogBook & target miliknya; stok di toko kotanya |
| Manager Retail di halaman pantau BA (LogBook, Performa, Target) | BA di kota yang **belum punya TL aktif** |
| Akun tanpa kota, akun PDC | Tidak ada data lapangan |

Pengecualian: **Data Customer** tidak dibatasi wilayah — semua peran melihat customer se-Indonesia (customer bisa belanja lintas
kota dan lintas unit). Batas wilayah hanya berlaku untuk ekspornya (TL).

## 6. Yang sengaja tidak boleh

- Akun PDC tidak melihat toko, stok, LogBook, laporan atau target retail — walau Admin memberinya izin lapangan atau
  `wilayah.nasional`.
- Foto LogBook tidak ikut aturan Data Customer: BA lain, TL wilayah lain dan peran PDC tidak bisa membukanya walau tahu alamatnya.
  Foto unggahan (selain foto produk) tidak disimpan lama di browser dan simpanan browser dikosongkan saat keluar
  ([keputusan 19 Des 2026](keputusan/2026-12-19-akses-foto.md)).
- Toko Primaderma Center tidak muncul di daftar toko retail mana pun (pilih toko, stok, penugasan BA, kunjungan TL, laporan,
  Data Master Toko) dan tidak bisa diubah lewat jalur lapangan.
- Selain Admin, tidak ada yang bisa mengubah data customer — termasuk Admin PDC. Satu-satunya pengecualian: peran PDC mengisi
  tanggal lahir & gender yang masih kosong (mengubah yang sudah terisi tetap ditolak). Menambah customer baru boleh, mengubah
  customer lama lewat form tambah tidak (nomor yang sudah terdaftar ditolak).
- Peran retail (BA, TL, Manager Retail) tidak menambah customer lewat form — customer retail tercatat lewat LogBook.
- Barang PDC tidak ditautkan ke Master Produk retail (katalog & kode barang berbeda).
- Angka kunjungan & belanja retail tidak pernah ditambah transaksi PDC, dan sebaliknya.

## 7. Mengubah aturan

1. Isi [lembar keputusan](templates/LEMBAR-KEPUTUSAN.md): aturan baru dalam bahasa sehari-hari + contoh.
2. Setujui lembar keputusannya, lalu ubah tabel di halaman ini.
3. Baru kodenya diubah; uji otomatis memeriksa aturan yang sama (mis. `tools/tests/e2e/pdc-fondasi.js`, `pdc-jubelio.js`,
   `wilayah-*.js`).
