# Lembar keputusan — Analitik gabungan Retail + Primaderma Center + Online

| | |
|---|---|
| Tanggal | 27 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi |
| Status | Disetujui — dikerjakan bertahap (8 PR) |
| Berlaku sejak | PR 1: rilis berikutnya (**migrasi 117**) |
| Mengubah | Analitik Retail (`/analitik`), Analitik PDC (`/pdc/analitik`), Laporan Pembeli Online (`/pdc/online/laporan`), izin bawaan peran ([ATURAN-AKSES](../ATURAN-AKSES.md)) |

## 1. Masalah

Penjualan dan analitik tersebar di tiga menu (Analitik Retail, Penjualan & Analitik PDC, Pembeli Online) dengan bagian yang
berulang (jam ramai, barang terlaris, tren, retensi). Pertanyaan yang penting justru lintas kanal: barang mana laku di toko tapi
lemah di online, apakah pembeli pindah kanal setelah harga naik, berapa pelanggan belanja di dua tempat.

## 2. Pilihan

| Hal | Pilihan | Dipilih |
|---|---|---|
| Tampilan | a. dipisah total (tombol Offline / Online) · b. dilebur jadi satu angka · c. **gabung, sekat tetap terlihat** | **c**: total + warna per kanal; bilah *Semua · Offline · Online*, sub-kanal Retail · PDC / Shopee · Tokopedia |
| Penjualan Retail | LogBook BA dianggap mewakili penjualan toko | **ya** — BA wajib input tiap penjualan |
| Nilai rupiah | a. dijumlah semua · b. **dipisah** | **b**: *Omzet langsung* (PDC + Online) terpisah dari *Penjualan Retail* (harga jual di toko mitra, bukan uang masuk Primaderma) |
| Menu | a. dua menu + satu gabungan · b. **satu Analitik, isi menurut izin** | **b**: halaman sama, kanal mengikuti izin; tab pertama **Laporan** |
| Detail pribadi lintas unit | a. nama terlihat · b. **angka saja** | **b** (untuk saat ini); nama terlihat bagi yang punya izin kerja unit itu |

## 3. Siapa melihat apa

| Peran | Kanal Analitik | Kartu harga naik & pembeli kembali | Tambah penanda | Tampilan |
|---|---|---|---|---|
| Admin | Semua | ✓ | ✓ | lengkap |
| Manager Retail | Semua (nasional) | ✓ | ✓ | lengkap |
| Direktur *(peran baru, PR 4)* | Semua | ✓ | — | eksekutif: hanya Laporan + Unduh PDF |
| Manager PE *(peran baru, PR 4)* | Semua | ✓ | ✓ | eksekutif |
| PE *(peran baru, PR 4)* | Semua; juga halaman TL + Supervisor PDC **pantau saja**, nasional, nama terlihat | ✓ | ✓ | lengkap |
| Supervisor PDC | PDC + Online | ✓ | — | lengkap |
| Team Leader | Retail kotanya | versi tokonya | — | lengkap |
| Admin PDC | PDC + Online | — | — | lengkap |

Direktur & Manager PE hanya punya menu Analitik dan hanya melihat angka. Manager Retail melihat PDC & Online **hanya di
Analitik** — halaman kerja PDC tetap tertutup.

## 4. Definisi angka

| | Retail | Primaderma Center | Online |
|---|---|---|---|
| Sumber | LogBook BA (`logbook_items` *Purchase*) | kasir Jubelio (`jubelio_orders`) | pesanan selesai Shopee & Tokopedia (`online_orders`) |
| Pesanan | LogBook berisi pembelian | transaksi kasir | pesanan |
| Barang | jumlah item *Purchase* (sample & tester tidak dihitung) | qty barang | qty barang |
| Nilai | jumlah × harga saat dicatat | `grand_total` (sama dengan halaman Penjualan PDC) | nilai barang tanpa ongkir |
| Tanggal | hari kerja (`visits.tanggal`) | waktu transaksi | waktu pesanan dibuat |
| Pembeli | customer | customer (pembeli umum tidak dihitung) | pembeli online; yang ditautkan ke customer dihitung sebagai customer itu |

Pembeli di total dihitung **sekali** walau belanja di beberapa kanal (Data Customer dipakai bersama Retail & PDC + tautan online).
Retur belum dikurangi (keputusan terpisah).

## 5. Rencana

| PR | Isi | Migrasi |
|---|---|---|
| **1** | Laporan bagian atas (kalimat ringkasan, 4 angka utama, porsi kanal, tren 6 bulan) + izin kanal | **117** |
| **2A** | Penanda *berlaku untuk* Semua / Offline / Online + kartu dampak (harga naik) semua kanal + izin dampak & penanda | **118** |
| **2B** | Yang perlu diperhatikan + pembeli kembali per kanal | — |
| **3** | Produk teratas, butir pembeli online di Yang perlu diperhatikan, Arti istilah, Unduh PDF (Laporan Online lama tetap) | — |
| **4** | Tampilan eksekutif + peran Direktur, Manager PE, PE | **119** |
| **5** | PE *pantau saja* (kunci baca-saja `akses.pantau`) | **120** |
| **6** | Tab Produk + Waktu | — |
| **7A** | Tab Pelanggan (lintas tempat + kartu Online) | — |
| **7B** | Tab Siklus & paket (Pola produk Online dipindah); Laporan Pembeli Online & Pola produk lama dialihkan | — |
| **8A** | Satu daftar tab (submenu = tab, kedua unit) + tab Toko & tim | — |
| **8B** | Follow up & kampanye + Profil kulit | — |

## 6. PR 1 — yang dibuat

- Izin `analitik.retail` (Admin, Manager Retail, TL), `analitik.pdc` & `analitik.online` (Admin, Manager Retail, Supervisor PDC,
  Admin PDC) — migrasi 117.
- Satu halaman dua alamat: `/analitik/laporan` (tab Analitik Retail) dan `/pdc/analitik/laporan` (tab Analitik PDC); akun tanpa
  tab unit itu dialihkan ke alamat lainnya. Menu Analitik kedua unit kini membuka Laporan.
- Kanal di `?kanal=` (`semua`, `offline`, `online`, `retail`, `pdc`, `shopee`, `tokopedia`); kanal yang tidak diizinkan diabaikan.
- Warna: Offline = keluarga mint (Retail tua, PDC muda), Online = keluarga mawar (Shopee tua, Tokopedia muda).

## 7. PR 2A — yang dibuat

- Migrasi 118: kolom `online_markers.berlaku` (`semua` / `offline` / `online`; penanda lama = `online`), izin `analitik.dampak`
  (Admin, Manager Retail, Supervisor PDC, TL) dan `analitik.penanda` (Admin, Manager Retail). Supervisor & Admin PDC tidak lagi
  menambah penanda; Admin PDC tetap melihat daftar penanda di Laporan Pembeli Online, tanpa kartu dampak.
- Laporan Analitik: kartu **Penanda** + **Apa yang terjadi setelah …?** di bawah tren. Yang dihitung = kanal terpilih yang terkena
  penanda; batang bertumpuk Offline (mint) / Online (mawar), rincian per grup di kartu Sebelum / Sesudah / Perubahan. Bila Retail
  ikut, omzet & rata-rata per pesanan tidak tampil (nilai LogBook = harga jual di toko, bukan omzet langsung).
- Penanda hanya tampil di tampilan yang memuat grupnya (TL: Semua & Offline). Tambah & hapus lewat `analitik/laporan/penanda`,
  juga dari Laporan Pembeli Online (endpoint lama dihapus).
- Pesanan per hari: Retail = LogBook berisi pembelian (tanggal kunjungan, toko di wilayah akun), PDC = transaksi kasir, Online =
  pesanan Selesai + masih berjalan.

## 8. PR 2B — yang dibuat

- Tanpa migrasi. Kartu **Yang perlu diperhatikan** untuk semua peran yang membuka Laporan, di samping kartu Penanda. Isinya hanya
  sinyal, keputusan tetap di tim: toko sepi / menurun (Retail; definisi sama dengan tab Toko), barang terjual satu kanal turun
  ≥ 10% dari periode lalu, dampak penanda terpilih yang sudah bisa disimpulkan, porsi pelanggan lama turun ≥ 5 poin.
- Kartu **Pelanggan lama** (izin `analitik.dampak`): pelanggan lama = pembeli periode ini yang sampai akhir periode sudah punya
  2 pesanan atau lebih. Per kanal dihitung dari pesanan di kanal itu; total menjumlah pesanan semua kanal per pembeli (pembeli
  dihitung sekali). Ditampilkan sebagai *N dari 10* agar mudah dibaca.
- Laporan Pembeli Online: kartu *Pembeli kembali* ikut izin `analitik.dampak` (Admin PDC tidak melihatnya, sesuai §3).

## 9. PR 3 — yang dibuat

- Keputusan 27 Des: **bertahap**. Laporan Pembeli Online lama tetap ada untuk peta jam ramai (+ banding kasir), daftar *Mulai
  menghilang*, area pembeli dan tren 12 bulan; dialihkan setelah bagian itu pindah ke tab Waktu (PR 6) dan Pelanggan (PR 7).
- Laporan Analitik: kartu **Produk teratas** (5 barang, digabung per kode barang lintas kanal), butir pembeli online di *Yang perlu
  diperhatikan* (data Jubelio belum masuk, waktunya belanja lagi, mulai menghilang — keadaan hari ini, jadi hanya untuk periode yang
  sampai hari ini; tombol ke daftar nama hanya bagi izin `pdc.online`), kartu **Arti istilah**, tombol **Unduh PDF** (cetak browser).
- Kartu *Pembeli baru & kembali* di mockup tidak dibuat terpisah: pertanyaannya sudah dijawab kartu *Pelanggan lama* per kanal (PR 2B),
  dan dua definisi "baru" di satu halaman membingungkan.

## 10. PR 4 — yang dibuat

- Migrasi 119: peran `direktur` (id 9), `manager_pe` (10), `pe` (11) dan izin `analitik.eksekutif` (Direktur & Manager PE; Admin
  tidak). Ketiganya: `wilayah.nasional`, `analitik.retail` / `.pdc` / `.online`, `analitik.dampak`; `analitik.penanda` untuk Manager
  PE & PE.
- Setelah login langsung ke Laporan Analitik; Direktur & Manager PE tanpa menu Dashboard. PE belum punya halaman pantau (PR 5), jadi
  untuk sementara juga hanya Analitik (tanpa tab rinci).
- Tampilan eksekutif memakai halaman Laporan yang sama: kalimat ringkasan diganti banner *Kesimpulan*, *Yang perlu diperhatikan*
  diganti *Hal penting* (maks. 3, tanpa tombol), produk teratas & tab rinci tidak tampil. Kartu penanda/dampak dan pelanggan lama
  memakai kartu yang sama dengan tampilan lengkap (bukan versi ringkas mockup) agar satu kode; Manager PE menambah penanda di sana.

## 11. PR 5 — yang dibuat

- Keputusan 27 Des: **kunci baca-saja**, bukan memecah tiap izin jadi lihat & ubah. Izin `akses.pantau` (migrasi 120, PE) membuat
  server menolak semua simpan & ubah kecuali Akun saya, tandai notifikasi dibaca dan penanda Analitik; tombol simpan / hapus
  disembunyikan dan banner *Mode pantau* tampil. Aman walau ada tombol yang terlewat disembunyikan.
- Halaman PE = halaman TL & Supervisor PDC (nasional, nama terlihat), **tanpa Permohonan** agar PE tidak masuk antrean validasi &
  email. PE memegang dua unit kerja (pemilih unit) dan berandanya Dashboard; Laporan Analitik PE kini dengan tab rinci.

## 12. PR 6 — yang dibuat

- Keputusan 27 Des: **Produk = tabel lintas kanal** (semua barang per kode barang, porsi per kanal, naik / turun, cari & urut;
  rincian per kanal sesuai izin, halaman produk Retail & PDC lama tetap lewat tautan sampai PR 8) dan **Waktu = peta jam per
  sumber**, bukan satu peta gabungan, karena jam kunjungan LogBook, jam kasir dan jam pesanan online berbeda arti.
- Tab *Produk* Analitik Retail & PDC menunjuk ke halaman gabungan; tab *Waktu* baru di kedua unit (dan submenu Analitik PDC).
- Kartu *Hari & jam ramai* + banding kasir di Laporan Pembeli Online lama dibiarkan sampai halaman itu dialihkan di PR 7.

## 13. PR 7A — yang dibuat

- Keputusan 28 Des: PR 7 **dipecah** (7A Pelanggan, 7B Siklus & paket + pengalihan). Tab Pelanggan = **lintas tempat + kartu Online**;
  kohort, perpindahan segmen, frekuensi & profil pembeli Retail / PDC belum dilebur — halaman lamanya dibuka dari tautan *Rincian*
  sampai PR 8. Siklus & paket (7B) = Pola produk Online **dipindah apa adanya**, tanpa hitung ulang lintas kanal.
- Kartu *Belanja di lebih dari satu tempat* menjawab pertanyaan di §1 (berapa pelanggan belanja di dua tempat), angka saja sesuai §2.
  Kartu *Mulai menghilang* & *Area pembeli* dari Laporan Pembeli Online ikut tampil bila Online terpilih; nama hanya bagi `pdc.online`.

## 14. PR 7B — yang dibuat

- Tab **Siklus & paket** (Analitik PDC, `pdc.online` saja): Pola produk Online dipindah apa adanya — halaman, alamat detail & usulan
  paket kini di `/pdc/analitik/laporan/siklus…`; menu Pembeli Online tanpa tab.
- Laporan Pembeli Online **dihapus**; alamat lamanya (dan tab Online Analitik PDC lama) dialihkan ke Laporan kanal Online, Pola produk
  lama ke tab baru — tautan simpanan tetap jalan.
- Tidak dipindah (sudah terwakili tab lain atau jarang dipakai): tren 12 bulan per platform, saran *Yang perlu dilakukan*, banding peta
  jam online dengan kasir, produk terlaris online + toko, Unduh PDF khusus online. Bila dibutuhkan lagi, dibuat di tab gabungan.

## 15. PR 8A — yang dibuat

- Keputusan 28 Des: PR 8 **dipecah** (8A satu daftar tab + Toko & tim, 8B Follow up & kampanye + Profil kulit). *Satu menu* = **satu
  daftar tab & submenu** untuk Retail dan Primaderma Center (tab bersama + tab khusus unit, disaring izin); alamat per unit & pemilih
  unit tetap. Isi tab gabungan **bertumpuk per unit, apa adanya** — tanpa angka baru lintas unit.
- Tab **Toko & tim**: toko & produktivitas BA Retail + kinerja per penjual Primaderma Center. Halaman Toko & Produktivitas BA lama
  dialihkan; kinerja per penjual tetap juga di halaman Penjualan PDC (halaman kerja kasir).

## 16. PR 8B — yang dibuat

- Tab **Follow up & kampanye**: hasil follow up WhatsApp Retail lalu hasil kampanye Primaderma Center, bertumpuk per unit & apa adanya
  menurut izin (`performa.view` / `pdc.sales`); tab Follow up Retail & tab Kampanye PDC lama dialihkan, detail kampanye tetap.
- Tab **Profil kulit** (`pdc.sales`) jadi tab bersama — tampil juga di Analitik Retail bagi akun yang punya Primaderma Center (Admin).
  Progres kulit PDC dipindah apa adanya; Analisis Kulit Retail (Mark-Vu) tidak digabung.
- Halaman membuat follow up dari Analitik (Retail *Ajak kembali*, PDC dari Transaksi) kini menandai tab Follow up & kampanye.
- Dengan PR 8B **seri Analitik gabungan selesai** (PR 1–8B).
