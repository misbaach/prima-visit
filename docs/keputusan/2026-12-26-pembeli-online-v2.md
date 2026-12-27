# Lembar keputusan — Pembeli Online v2 (daftar, profil, pola produk, laporan)

| | |
|---|---|
| Tanggal | 26 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi (dari mockup tampilan baru Pembeli Online) |
| Status | Disetujui 26 Des 2026 — dikerjakan **5 PR** (§3) |
| Menambah | [Pembeli Online PDC](2026-12-25-pembeli-online-pdc.md) (migrasi 110, PR #178–#180) |

## 1. Masalah

Menu Pembeli Online baru menjawab "siapa belanja di periode ini". Tim PDC butuh tahu siapa yang **waktunya diingatkan**, siapa
yang **mulai menghilang**, pembeli mana yang loyal atau reseller, produk apa yang dibeli ulang dan kapan, serta laporan bulanan
yang bisa dibawa ke rapat (termasuk dampak kenaikan harga).

## 2. Keputusan pemilik (26 Des 2026)

1. **Lencana** menurut berapa kali belanja: *Baru* 1×, *Mulai kembali* 2–4×, *Sering belanja* 5–19×, *Loyal* 20× ke atas.
2. **Jarak biasanya** = rentang hari belanja pertama–terakhir ÷ (jumlah hari belanja − 1); dua pesanan di hari yang sama = satu.
   *Waktunya belanja lagi* = hari sejak belanja terakhir antara 1× dan 2× jarak biasanya. *Mulai menghilang* = lebih dari 2×
   jarak biasanya, khusus pembeli dengan **minimal 3 hari belanja** (dengan 2 hari, jaraknya baru satu angka).
3. **Daftar pembeli memuat semua pembeli** (tidak terbatas periode) — segmen dihitung dari hari ini. Periode hanya untuk kartu
   ringkasan (nanti pindah ke tab Laporan), segmen *Pertama kali di periode ini*, dan kolom ekspor "di Periode".
4. **Kemungkinan reseller** ditandai otomatis bila membeli ≥ 3 pcs barang yang sama dalam satu pesanan di ≥ 2 pesanan; tim PDC
   memutuskan *Ya, reseller* / *Bukan* (PR 2).
5. **Simpan saringan tidak dibuat** — saringan sudah ada di alamat halaman; cukup bookmark browser.
6. **Unduh PDF** = cetak browser (Simpan sebagai PDF) dengan tampilan cetak rapi; tanpa pustaka PDF.
7. **Ekspor Excel** tetap seperti sekarang.
8. **Penanda** (kenaikan harga, promo, kampanye) hanya Admin & peran PDC yang boleh menambah / menghapus; semua yang bisa membuka
   halaman boleh melihat.
9. **Tab Online di Analitik PDC** dipindah ke tab *Laporan* Pembeli Online setelah PR 4, lalu dihapus dari Analitik.

Data yang tidak bisa: nama pembeli Tokopedia tetap tersamar dari Jubelio; daerah dari alamat kirim terakhir; semua angka hanya
dari *Pesanan Selesai*.

## 3. Urutan PR

| PR | Isi | Migrasi |
|---|---|---|
| 1 | Daftar pembeli: segmen, lencana, biasanya tiap N hari, pohon daerah (centang beberapa), berapa kali belanja 1/2–4/5–19/20+, urutan Terbaru / Belanja terbesar / Paling sering | — |
| 2 | Profil pembeli: perkiraan belanja lagi + salin teks pengingat, grafik per bulan, riwayat per pesanan, barang favorit, reseller Ya/Bukan | 113 |
| 3 | Pola produk: siklus beli ulang (+ angka sendiri), produk pembuka, sering dibeli bersama (+ usulan paket), ikutkan reseller; tab halaman muncul di sini | 114 |
| 4 | Laporan 1: banding bulan, kembali vs baru, menghilang, top 5, daerah, peta jam, glosarium | — |
| 5 | Laporan 2: penanda + grafik harian sebelum/sesudah, rekomendasi, Unduh PDF | 115 |

Tab halaman (Laporan · Daftar pembeli · Pola produk) baru ditampilkan di PR 3, saat tab kedua sudah ada.

Catatan pengerjaan PR 3: *angka sendiri* siklus memakai **lama pakai di Pengaturan → Produk** (`pdc_item_durations`, sudah ada
sejak migrasi 080) — tanpa tabel baru, satu angka untuk toko & online. Migrasi 114 hanya untuk usulan paket (`online_bundles`).

Catatan pengerjaan PR 4: tab Online Analitik PDC dipindah utuh menjadi tab *Laporan* (alamat lama dialihkan). "Banding bulan" =
periode bawaan *Bulan ini* dibanding bulan lalu di tanggal yang sama; kartu *Pembeli ulang* (≥ 2 pesanan seumur) diganti *Pembeli
kembali* (pesanan pertama sebelum periode) agar sejalan dengan *kembali vs baru*. Kartu ringkasan Daftar pembeli dihapus.

Catatan pengerjaan PR 5 (migrasi 115, tabel `online_markers`): keputusan 8 dipenuhi dengan izin `pdc.online` yang sudah ada —
semua pemegangnya Admin atau peran PDC (Admin PDC, Supervisor PDC), jadi tanpa izin baru; yang bisa membuka Laporan juga bisa
menambah / menghapus penanda. Grafik sebelum / sesudah = **14 hari sebelum vs 14 hari mulai tanggal penanda**, rata-rata per
hari; hari yang belum lewat tidak dihitung, dan hari promo lain boleh diabaikan (centang). Rekomendasi = kalimat otomatis dari
angka di halaman (tanpa AI). Unduh PDF memakai `window.print()` dengan gaya cetak.

## 4. Revisi UI dari mockup (26 Des 2026)

Seri 4 PR setelah PR 5: A kepala bersama + Daftar pembeli · B Laporan · C Pola produk · D pencocokan wilayah "teks asli" otomatis.
Keputusan: tombol Kembali tetap (aturan seri revisi UI), toggle *Abaikan jam 00.00* + peringatan *Cek data* **tidak dibuat** (data
laptop: pesanan jam 00 jauh lebih banyak dari jam 01, tetapi tidak satu pun tepat 00:00:00 — flash sale tengah malam, bukan jam
kosong), *Gabungkan ke provinsi* manual tidak dibuat (pencocokan otomatis diperbaiki di PR D), dan *diingatkan hari ke-* = 85%
siklus hanya di Pola produk (segmen Daftar tetap 1×–2× jarak biasanya).

Catatan pengerjaan PR A: jumlah di tombol segmen hanya untuk Semua, Waktunya belanja lagi & Mulai menghilang (seperti mockup);
"jarak biasanya" tetap ditampilkan untuk 2 hari belanja disertai *baru 1 jarak* karena segmen Waktunya belanja lagi memakainya.
Pemilih periode & paginasi adalah partial bersama, jadi tampilan barunya juga muncul di Penjualan & Analitik.

Catatan pengerjaan PR B (Laporan, tanpa migrasi): lima kartu angka (tambah *Rata-rata per pesanan*); *Pembeli kembali* diberi
lencana **cek** + catatan bila data online baru mulai < 90 hari sebelum awal periode (pembeli lama sebelum itu terhitung baru).
*Rekomendasi* menjadi **Yang perlu dilakukan** (lencana angka, judul, penjelasan, tombol) dengan *Penanda* di sampingnya. Peta jam
& *Mulai menghilang* sebaris — tiap pembeli diberi batang "sudah N hari" dengan garis jarak biasanya dan lencana *data tipis* bila
baru 3 hari belanja. Area & tren sebaris; tren memakai batang per bulan bertumpuk per platform dan tabelnya satu kolom omzet (omzet
per platform di tooltip). Produk terlaris menjadi tabel dengan porsi online; *Arti istilah* selalu terbuka. Saran pasangan
produk per bundel dari mockup tidak dibuat (butuh hitungan baru di luar cakupan tampilan). Status sinkron yang sehat hanya titik
hijau di bawah 2xl (teks untuk pembaca layar & tooltip); gagal / terlambat tetap tertulis.

Catatan pengerjaan PR C (Pola produk, tanpa migrasi): *Perlu diingatkan* di Pola produk (daftar & detail barang) kini mulai di
**85%** siklus × pcs terakhir sampai 2× (`Online_pattern_model::REMIND`); kolom *Diingatkan hari ke-* memakai angka yang sama.
Empat kartu ringkasan, tabel siklus berurutan + kolom **Keyakinan** (Tinggi ≥ 10 jarak, Sedang 6–9, Rendah < 6; lama pakai sendiri
diberi label *Angka sendiri*), 15 barang dulu lalu *Tampilkan N barang lainnya*. Produk pembuka diberi batang jumlah pembeli dan
*Belum bisa dinilai* bila belum ada pembeli ≥ 90 hari; pasangan tampil sebagai kartu dengan batang % dan tombol *Usulkan*.

Catatan pengerjaan PR D (pencocokan wilayah, tanpa migrasi): `Region_match` membandingkan nama tanpa spasi, membuang akhiran kode
kurir kecamatan, menerima "X Kota", mengenali provinsi salah ketik dari kata terakhir (kecuali kata arah), dan untuk kota yang
bukan nama kabupaten mencari kabupaten lewat kecamatan pengiriman lalu kecamatan bernama kota itu — masing-masing hanya bila tepat
satu. Irisan keduanya sengaja tidak dipakai: uji coba di data laptop menunjukkan kecamatan salah ketik ("Purwosari" untuk Purwoasri)
bisa menunjuk kabupaten yang salah. Provinsi yang salah tetap membuat pencocokan gagal (tidak mencari ke provinsi lain). Dry-run di
data laptop: 136 dari 143 pembeli tanpa kabupaten kini dikenali. Data lama diperbaiki otomatis oleh setiap sinkron online
(`Online_order_model::rematch`), sehingga server ikut membaik pada sinkron pertama setelah rilis.

Catatan PR E (27 Des 2026, tanpa migrasi, dari mockup "Apa yang terjadi setelah harga naik?"): keputusan pengguna —
(1) diskon yang berlaku terus (bukan sehari) dicatat sebagai **perubahan harga**, jadi jenis *Kenaikan harga* berganti label
*Perubahan harga* (kunci `harga` tetap); (2) **hanya hari dengan harga yang sama** yang dibandingkan: sisi sesudah berhenti
sehari sebelum perubahan harga berikutnya, sisi sebelum mulai dari perubahan harga sebelumnya — kolom *Selesai* penanda harga
tidak dipakai untuk ini; (3) definisi pelanggan lama untuk kartu "Apakah pembeli kembali belanja?" (PR F) = pembeli periode itu
dengan ≥ 2 pesanan sampai akhir periode; (4) karena data hanya *Pesanan Selesai*, 7 hari terakhir ditandai *belum lengkap* dan
tidak dihitung (disetujui 27 Des) — menghitung pesanan yang masih berjalan dari Jubelio direncanakan sebagai PR tersendiri.
Jendela grafik bisa dipilih 7 / 10 / 14 hari (bawaan 10, sesuai mockup).

Catatan PR pesanan berjalan (27 Des 2026, migrasi 116): uji baca API (hanya status & jumlah) menunjukkan daftar
`sales/orders/` memuat pesanan yang belum Selesai — status internal PENDING / PROCESSING / CANCELED — sedangkan alamat lain
(ready-to-ship, shipped, …) tidak ada. Pesanan **PROCESSING** yang tidak batal (termasuk COD belum dibayar) disimpan di tabel
terpisah 14 hari terakhir dan ikut grafik penanda; batas *belum lengkap* turun dari 7 hari menjadi hari ini saja. Fitur lain
tetap hanya pesanan Selesai. Retur (`sales/orders/returned-list/`) belum dikurangkan — keputusan terpisah.

Catatan PR F (27 Des 2026, tanpa migrasi): kartu "Apakah pembeli kembali belanja?" di Laporan memakai keputusan 3 —
pelanggan lama = pembeli periode itu yang sampai akhir periode sudah ≥ 2 pesanan (termasuk dua pesanan di periode itu), pembeli
baru = baru 1 pesanan; periode lalu dihitung dengan cara yang sama. Tampil sebagai N dari 10 (dibulatkan) + persen. KPI *Pembeli
kembali* tetap. Seri mockup harga naik & pembeli kembali selesai.

Catatan revisi UI dari 2 mockup (27 Des 2026): seri PR G (Laporan atas) · H (dampak penanda) · I (Laporan bawah) · J (Pola
produk) · K (logo Shopee & Tokopedia di Daftar, file disiapkan pengguna di `assets/img/kanal/`). Keputusan: *Abaikan jam 00.00*,
*Cek data* peta jam & saran *Jam ramai belum bisa dipakai* tetap tidak dibuat (jam 00 = flash sale tengah malam); tombol
*Gabungkan* wilayah tetap diganti pencocokan otomatis (#199); banner hari sepi = 3 hari terakhir < 25% dari 14 hari sebelumnya. PR I: tab
area tetap bernama *Pembeli ulang* (bukan *Kembali*, karena *Pembeli kembali* di laporan ini berarti belanja pertama sebelum periode). PR J: *Perlu dicek* = keyakinan
data Rendah (< 6 jarak); kolom *Jadi pelanggan tetap* produk pembuka tetap ada (tidak ada di mockup) dan ikut diganti kotak *Mulai
terisi* selama belum ada pembeli matang; pemilih periode di mockup Pola tidak dibuat (Pola memakai seluruh riwayat). PR K: logo dari pengguna dipakai apa adanya; berkas *ShopTokopedia*
ternyata tulisan TikTok Shop putih (untuk latar gelap) → kotak gelap, hanya ikon not di kiri yang tampil. Seri G–K selesai.

Perbaikan pesanan dikirim (27 Des 2026, tanpa migrasi): cek API kedua membaca semua halaman `sales/orders/` 14 hari (656
baris) — uji pertama hanya halaman 1 (100 pesanan terbaru) sehingga status **SHIPPED** (*Shipped* / *To Confirm Receive*, ±100
pesanan berumur 3–14 hari) tidak terlihat dan ikut terlewat. Pengguna: pesanan yang sudah dikirim tapi belum diterima harus ikut
dihitung di tanggal pesanannya. Sejak perbaikan ini PROCESSING **dan** SHIPPED yang tidak batal disimpan sebagai pesanan berjalan;
RETURNED (retur) tetap tidak. Alamat `wms/sales/shipped/` & `sales/packlists/shipped/` juga ada (isi sama), tidak dipakai.
