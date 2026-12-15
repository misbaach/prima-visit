# Sistem Desain Primaderma — MASTER

Acuan tunggal tampilan aplikasi **Prima Field** (by Primaderma). Token ada di `tailwind.config.js`, komponen di
`application/helpers/ui_helper.php` (konstanta `UI_*` + helper), CSS kustom hanya di `assets/src/app.css`.
Halaman baru **memakai token & konstanta ini**, bukan warna/kelas mentah.

Arah: Minimalism & Swiss — padat informasi, garis pemisah & spacing lebih diutamakan daripada bayangan dan dekorasi.

## 1. Warna

### Palet brand (skala diturunkan di OKLCH, hue tetap; ★ = warna asli)

| Token | 50 | 100 | 200 | 300 | 400 | 600 | 700 | 800 |
|---|---|---|---|---|---|---|---|---|
| `brand-pink` | `#FFF4F3` | `#FFE8E8` | `#FFD6D5` | `#FFBEBD` | `#FF9D9D`★ | `#BF4B51` | `#9A3038` | `#7A1623` |
| `brand-peach` | `#FFF4F0` | `#FFEAE0` | `#FFD8C6` | `#FFC5AA`★ | `#E9A586` | `#A56546` | `#83492D` | `#663217` |
| `brand-cream` | `#F4FCDA` | `#EEF8CD`★ | `#DDE8B4` | `#CCD8A5` | `#B3BE8E` | `#737D4E` | `#576034` | `#3F471E` |
| `brand-mint` | `#E4FFEF` | `#D2FAE3` | `#BBF1D2`★ | `#A0E3BD` | `#89C8A5` | `#468766` | `#2C694B` | `#124E34` |

**Aturan:** step 50–200 hanya untuk **latar**. Keempat warna asli gagal sebagai teks di atas putih (1,1–2,0:1).

| Peran | Warna |
|---|---|
| Identitas, menu aktif | pink (latar 100, bilah aksen 700) |
| Status menunggu | peach |
| Status terkirim/berjalan, info | cream |
| Status disetujui/berhasil | mint |
| Seri grafik | `viz-series` = pink-600 (tervalidasi dataviz: semua cek PASS) |

### Aksen utama — `accent` = `#9A3038` (brand-pink-700)
Tombol primer, fokus, menu aktif. Teks putih 7,4:1; outline fokus vs putih 7,4:1. Hover `accent-strong` `#7A1623`.
Dipilih dari pink karena paling melekat pada citra kosmetik Primaderma; mint/cream yang digelapkan menjadi zaitun.

### Netral (wajib — palet brand terlalu terang untuk teks & garis)
Nyaris abu murni dengan sedikit rona pink brand — **bukan krem/beige** (diganti Okt 2026: latar krem + serif + aksen terakota
terbaca seperti templat AI). Warna brand hanya muncul lewat aksen, status, dan tint latar.

| Token | Hex | Peran | Kontras |
|---|---|---|---|
| `paper` | `#F7F6F6` | latar halaman | — |
| `ink-900` | `#1F1B1D` | teks utama | 17:1 di putih |
| `ink-700` | `#433C3F` | teks sekunder | ≥ 4,5:1 di semua tint |
| `ink-600` | `#5A5357` | teks muted — **minimum untuk teks** | ≥ 5,6:1 di semua tint |
| `ink-500` | `#716A6E` | ikon & placeholder saja | 5,3:1 di putih, 4,9:1 di paper |
| `line-100/200/300` | `#F1EFF0` / `#E5E1E3` / `#D3CDD0` | latar sekunder (tab, chip, avatar), pemisah, border kartu/tabel | dekoratif |
| `line-500` | `#8A8286` | **border input & kontrol** | 3,7:1 di putih, 3,5:1 di paper (WCAG 1.4.11) |

Merah Tailwind (`red-700`) khusus untuk error validasi & aksi destruktif.

## 2. Status (warna + label + ikon — aman buta warna)

| Keluarga | Gaya | Ikon | Dipakai untuk |
|---|---|---|---|
| Draft | putih, garis putus-putus, `ink-700` | pensil | Draft, Belum Mulai, Nonaktif, Dibatalkan, Belum diisi, Belum dicek (tester) |
| Terkirim | `cream-100` / `cream-800` | kirim | Terkirim, Berjalan, Terjadwal |
| Menunggu | `peach-100` / `peach-800` | jam | Menunggu, Menipis, Ditutup Otomatis, Kurang baik (tester) |
| Disetujui | `mint-100` / `mint-800` | centang | Disetujui, Selesai, Aman, Aktif, Baik (tester) |
| Ditolak | `pink-100` / `pink-800` + garis tegas | silang | Ditolak, Habis |

Selalu lewat `status_badge($status)`. Jenis produk (`type_badge`) memakai badge netral + penanda warna kecil, **bukan** warna status.

## 3. Tipografi (1 keluarga, di-host sendiri di `assets/fonts`, lisensi OFL)
- **Plus Jakarta Sans** (Tokotype, Indonesia) — seluruh UI termasuk judul & wordmark; angka tabel `.tabular`.
- Hierarki lewat **ukuran & bobot**, bukan keluarga kedua. `h1` otomatis bobot 700 + tracking −0,02em (`app.css`).
- Label dan header tabel **sentence case** — tanpa `uppercase` + `tracking-wide` (eyebrow kapital).
- **Subjudul halaman** = konteks (cakupan, periode, aturan inti) maks. ±2 baris di HP 390px — penjelasan alur ada di linimasa/halamannya, bukan di subjudul.

| Elemen | Ukuran |
|---|---|
| Judul halaman (`h1`, bobot 700) | 24 px |
| Judul seksi | 16 px semibold |
| Isi & tabel, **label angka KPI**, isi chip produk (nama via `nama_ringkas()`, lengkap di `title`) | 14 px |
| Meta: cap waktu, header tabel, badge, sumbu grafik, bantuan isian, catatan kaki | 12 px |
| Input | 16 px di layar kecil (cegah zoom iOS), 14 px ≥ sm |
| Minimum | 12 px (`text-xs`) — tidak ada 10–11 px |

## 4. Spacing & bentuk
Grid 4 px. Sel tabel `px-4 py-2.5`. Jarak antarseksi 24 px. Sudut: kontrol 6 px (`rounded-md`), kontainer 8 px (`rounded-lg`), pill hanya untuk penghitung.
Bayangan **hanya** untuk elemen melayang (modal, dropdown, toast).

## 5. Komponen (`ui_helper.php`)
| Konstanta | Fungsi |
|---|---|
| `UI_CARD` | kartu: border `line-200`, tanpa bayangan |
| `UI_LABEL`, `UI_HELP`, `UI_INPUT`, `UI_FILTER` | form; input border `line-500`, fokus cincin aksen, merah otomatis saat `aria-invalid` |
| `UI_BTN_PRIMARY` | aksi utama (ajukan, setujui, simpan, kirim) — min. tinggi 40 px |
| `UI_BTN` | aksi sekunder (batal, kembali, unduh PDF, periksa) |
| `UI_BTN_DANGER_OUTLINE` | **pemicu** aksi destruktif (tolak, hapus) — selalu diikuti konfirmasi |
| `UI_BTN_DANGER` | tombol **final** destruktif di dalam dialog |
| `UI_ICON_BTN` | tombol ikon 40 px, wajib `aria-label` |
| `UI_TABLE_WRAP`, `UI_TH`, `UI_TD` | tabel: scroll di dalam wrapper, header sticky |
| `UI_TABS`, `UI_TAB`, `UI_TAB_ACTIVE` | segmen/tab (aktif = latar putih + cincin) — **semua** tab/segmen memakai ini (bukan kelas buatan sendiri), 44px di layar sentuh |
| `UI_CONTROL` | isian ringkas di dalam tabel/baris (target, produk LogBook, pengecualian izin): border `line-500` & fokus aksen seperti `UI_INPUT`, 44px di layar sentuh; lebar & padding ditambah sendiri |
| `UI_LINK` | tautan mandiri (bukan di dalam kalimat), mis. "Lihat semua" di kepala kartu — area sentuh 44px di bawah desktop |

Helper: `page_header()` (judul & subjudul **selalu di-escape**), `status_badge()`, `type_badge()`, `role_badge()`, `avatar()`, `empty_state()`.

**Ubin angka KPI = `stat_tile($label, $value_html, $opsi)`** (16 Des 2026) — jangan tulis markup ubin sendiri. Label `text-sm ink-600` (di-escape; ikon/span lewat `label_html`), angka `text-2xl font-semibold tabular` (`size` untuk varian, `tone` untuk warna peringatan), satuan kecil `unit` (`ink-500`), subteks `sub` (string atau array baris, masing-masing `mt-1 text-xs ink-600`), `href` → wadah `<a>`, `extra` untuk bilah progres. Wadah bertanda `data-stat-tile` (dijaga uji `proporsi`: angka tabular & jarak subteks seragam). Pengecualian yang sengaja berbeda: ubin dasbor berikon/`sm:text-3xl` (Admin/TL/MR/BA), ringkasan Stok (ringkas `p-3` di HP), kartu periode Target (bilah waktu di tengah).

## 6. Pola interaksi
- **Aksi:** primer di kanan; Tolak/Hapus = outline destruktif. Urutan dalam dialog: Batal, lalu aksi.
- **Baris aksi header halaman** (`page_header` / `back_button()`): **Kembali** (otomatis, paling kiri) → aksi sekunder `UI_BTN` (Rekap, LogBook, **Ekspor Excel/PDF** — ekspor selalu sekunder, ikon `download`) → **satu** aksi utama `UI_BTN_PRIMARY` paling kanan (**Tambah …** / **Input …** / **Buat …** / **Impor …**, ikon `plus`/`upload`). Tiap tombol berikon. Tombol hanya ada bila halaman memang punya aksinya (mis. Ekspor hanya bila ada endpoint ekspor & izinnya) — jangan menambah tombol kosong demi keseragaman.
- **Konfirmasi:** `data-confirm="…" data-confirm-url="…"`; nada primer (bukan merah) untuk aksi non-destruktif: `data-confirm-tone="primary"`. Dari JS: `confirmAction({title, text, ok, tone, onConfirm})`.
- **Form:** label di atas input, error di bawah field (otomatis `aria-invalid` + `aria-describedby`), **satu tombol submit per form**, state loading otomatis (spinner + `aria-busy`).
- **Tabel:** header sticky, kolom aksi paling kanan, angka rata kanan, state kosong lewat `empty_state()`.
- **Navigasi:** aktif = latar `pink-100` + bilah kiri aksen 3 px + teks tebal + `aria-current="page"`; menu mengikuti permission (role).
- **Jejak navigasi (breadcrumb)** otomatis di semua halaman kecuali Dashboard & gerbang *Toko hari ini* (`MY_Controller::_breadcrumbs`, dari `config/menu.php`): *Beranda › grup menu › halaman menu › halaman ini*. Nama grup (tanpa tautan) disembunyikan di HP; hanya halaman ini yang `aria-current`. Halaman anak cukup memberi `'breadcrumbs' => array('Induk' => 'url', 'Judul' => NULL)` bila induknya bukan halaman menu aktif.
- **Kembali** = halaman induk di jejak (bukan `history.back()` buta): tombol otomatis hanya di halaman anak (detail, form, rekap); bila pengguna datang dari induk, JS memakai `history.back()` agar filter & posisi gulir induk tetap; ada isian `[data-guard-unsaved]` yang belum disimpan → konfirmasi dulu. Jangan menulis tombol kembali manual di view.
- **Data di `<script>`:** selalu `js_json()`; HTML yang dirakit JS memakai `escapeHtml()`.
- **Dropdown panjang / data bertingkat** (mis. provinsi → kab/kota → kecamatan): `<select data-combobox data-placeholder="Cari…" data-empty="Pilih … dulu">` — otomatis menjadi combobox ARIA (ketik untuk mencari, ↑↓ Enter Esc). Select asli tetap menyimpan nilai; setelah mengganti opsi panggil `select._cb.refresh()`.
- **Pilihan tunggal ≤ 4 opsi** (mis. kondisi tester): radio berbentuk kartu 2 kolom, min. 40 px, terpilih = `border-accent` + `bg-brand-pink-50` (`has-[:checked]:`), dikelompokkan `fieldset` + `legend`.
- **Filter daftar:** dimensi utama = tab (`UI_TABS`, di HP membagi lebar rata), dimensi kedua = chip (`aria-pressed`), keduanya menampilkan jumlah; selalu ada teks "Menampilkan X dari Y" + "Hapus filter" saat filter aktif, dan state kosong menyebut filternya. Filter di URL, bukan diingat diam-diam antar kunjungan.
- **Simpan di daftar yang terfilter:** perbarui baris di tempat (tanpa reload); baris yang tak lagi cocok ditahan dengan keterangan sampai filter diubah; fokus kembali ke tombol pemicu.
- **Ringkasan di dashboard:** tampilkan hanya yang perlu tindakan (maks. 3 per kelompok, paling mendesak dulu) + "Selengkapnya" ke halaman lengkap yang sudah terfilter; kelompok kosong menampilkan konfirmasi "aman", bukan disembunyikan.
- **Alur bertingkat** (mis. validasi surat): linimasa `<ol data-timeline>` per tahap dengan state `done / current / rejected / todo / skip` — status ditulis sebagai teks ("Menunggu Manager Retail"), bukan hanya warna; tab daftar "Perlu tindakan" berisi yang menunggu pengguna ini saja.
- **Tanda tangan di layar (kanvas):** `window.signaturePad(root)` (layout) — kanvas lebar penuh (`touch-action:none`, skala HiDPI), petunjuk "Tanda tangan di sini" yang hilang saat mulai menggambar, tombol *Ulangi*; kanvas kosong = pesan error, bukan dikirim. Skrip halaman yang memakainya dijalankan pada `DOMContentLoaded` (helper global didefinisikan di footer). Di HP, menggambar = opsi default; unggah foto = tab kedua.
- **Prasyarat di tengah form** (mis. tanda tangan pemohon sebelum kirim surat): kartu prasyarat di atas tombol kirim + modal untuk memenuhinya **tanpa meninggalkan form** (`data-reload="false"`, perbarui kartu dari respons); kirim tanpa prasyarat → pesan di kartu + fokus ke tombolnya.
- **Daftar panjang di HP** (mis. Stok Toko): pisahkan jenis berbeda ke tab (jangan dicampur), **bilah tab + cari menempel** (`sticky top-16`, di bawah topbar h-16), urutkan yang perlu tindakan di atas, baris ringkas (nama `line-clamp-2`, merek berulang dibuang lewat `nama_ringkas()` dengan nama lengkap di `title`, metadata satu baris), chip status tetap **wrap** (bukan scroll horizontal yang memotong label).
- **Pilihan yang tidak tersedia** (mis. produk stok 0): tetap tampil tetapi `disabled`, alasan di labelnya ("— stok habis"), diletakkan di bawah yang tersedia; batas jumlah di tombol +/− dan pesan merah di baris bila diketik melebihi; server tetap memvalidasi & mengirim nilai terbaru agar form diperbarui tanpa reload.
- **Konteks pendukung keputusan** (mis. riwayat customer repeat): panel terpisah di bawah ringkasan/aksi utama di desktop (aksi utama tidak bergeser), dipindah tepat di bawah bagian pemicunya di HP (`matchMedia`), angka besar diringkas ("Rp 3,9 jt") dengan nilai lengkap di `title`, aksi cepat kontekstual ("Beli lagi").
- **Gambar di dalam teks rata tengah** (mis. tanda tangan di surat): `display:inline-block` — preflight Tailwind membuat `img` menjadi block sehingga `text-align:center` tidak berlaku.

## 6a. Responsif — mobile/tablet-first

BA bekerja di HP, TL & Admin sering di tablet. Rancang dari HP dulu, lalu tambah breakpoint.

| Layar | Lebar | Navigasi | Daftar data |
|---|---|---|---|
| HP | < 768px | **Bilah bawah** (`nav.md:hidden`): maks. 4 menu utama per role (urutan prioritas di `layouts/header.php`) + **Menu** → laci berisi semua menu. Badge menu tersembunyi dijumlah ke tombol Menu. | Kartu 1 kolom |
| Tablet | 768–1279px | **Rel ikon** 96px (`nav.md:flex xl:hidden`), semua menu, label lengkap maks. 2 baris | Kartu 2 kolom |
| Desktop | ≥ 1280px | Sidebar penuh 256px | Tabel |

- **Tabel daftar** = `<table data-cards>`; label kolom otomatis dari `<th>` (skrip layout). `<th data-card="title">` = judul kartu, `<th data-card="actions">` = baris tombol, `data-card-label` mengganti label. Kolom yang bisa diurutkan di desktop perlu pilihan **Urutkan** untuk HP/tablet (lihat Performa).
  - **Prioritas kolom** (15 Des 2026): `<th data-card="more">` = kolom sekunder — di kartu (HP & tablet) terlipat di balik tombol **Info lainnya (n)** (44px, sebaris dengan tombol aksi; tanpa kolom aksi = selebar kartu, `aria-expanded`), di desktop tetap tampil. Pilih 2–3 kolom yang jarang dibaca sekilas (mis. wilayah, tanggal dibuat, catatan); judul, status, angka utama & aksi jangan dilipat. Kartu jadi ±20–30% lebih pendek. Data Master (`master/crud.php`): tandai di definisi kolom entitas dengan `'more' => TRUE`.
  - **Desktop lebih lebar dari wadah** (1280–1440px, nama panjang): otomatis digulir menyamping, kolom pertama menempel & tepi kanan memudar (`data-overflow` / `data-more-left` / `data-more-right` pada wadah, `app.js tableEdges`). Baris bertanda pakai warna **padat** (mis. `bg-brand-peach-25`, bukan `/40`) agar kolom menempel tidak tembus.
  - HP: tombol aksi kartu melebar mengisi baris (jangkauan jempol). Dijaga uji `tabel-responsif`.
- **Tabel matriks** (jadwal, permission, target) = `<table data-matrix>`: tetap digulir menyamping, kolom pertama menempel. Bila dipakai harian di HP, sediakan tampilan alternatif (Jadwal → agenda per hari, `xl:hidden`).
- **Filter** = `<form data-filter-form>`; elemen `[data-filter-main]` (cari/tanggal) & `[data-filter-actions]` selalu terlihat, sisanya dilipat di HP di balik tombol **Filter** (jumlah filter aktif ditampilkan). Desktop: kolom terakhir grid = `auto` untuk tombol (`xl:grid-cols-[repeat(N,minmax(0,1fr))_auto]` + `xl:flex-nowrap` pada `[data-filter-actions]`) agar *Terapkan* tidak turun sendirian ke baris kedua.
- **Proporsi dasbor & laporan** (15 Des 2026): kartu berisi tidak sama panjang (grafik, daftar, tabel) **jangan** dijajarkan per baris grid — kartu pendek meregang & berlubang. Pakai dua tumpukan kolom: `grid lg:grid-cols-3 lg:items-start` berisi `<div class="contents lg:col-span-2 lg:flex lg:flex-col lg:gap-6">` (kiri) dan `<div class="contents lg:flex lg:flex-col lg:gap-6">` (kanan); tiap kartu diberi `order-1…4` supaya urutan baca di HP tetap (grafik → ringkasan kanan → tabel → daftar kanan). Ubin KPI sebaris boleh sama tinggi.
- **Lebar baca**: teks bantuan/keterangan dibatasi ± 65–75 karakter — subjudul halaman `max-w-2xl` (`page_header`), catatan kaki kartu & bantuan form `max-w-xl`, info callout `max-w-2xl`. Kartu boleh selebar layar, kalimatnya jangan.
- **Tabel angka bertingkat** (angka + persen/subteks per sel): baris `align-top`, agar angka utama sejajar antar-kolom walau jumlah baris subteks berbeda.
- **Kontrol ringkas sebaris** (isian + tombol di sel tabel): tinggi sama di desktop bermouse (`UI_CONTROL` = `mouse:lg:min-h-9` → tombolnya juga `mouse:lg:min-h-9`). Dijaga uji `proporsi`.
- **Target sentuh — tablet-first untuk BA & TL** (23 Nov 2026): 44px di **semua perangkat sentuh, berapa pun lebarnya** (tablet mendatar ≥ 1024 px juga). Ukuran ringkas desktop hanya untuk perangkat ber-mouse: tulis **`mouse:lg:…`**, jangan `lg:…` saja — mis. `min-h-11 mouse:lg:min-h-10`, `h-11 w-11 mouse:lg:h-10 mouse:lg:w-10`, `mouse:lg:min-h-0`, breadcrumb `-my-3.5 py-3.5 mouse:lg:my-0 mouse:lg:py-0`. Varian `mouse` = `@media (hover: hover) and (pointer: fine)` (`tailwind.config.js`). Dijaga uji `tablet-sentuh` & audit `run.sh ui-audit`. `UI_ICON_BTN` 44px, bilah bawah 64px, + umpan balik ketuk `active:bg-line-100`. Berlaku juga untuk input/select (`UI_INPUT`), tab, kartu radio, sakelar (label 44px, sakelar di dalamnya), tautan mandiri (`UI_LINK`) dan breadcrumb (padding + margin negatif agar baris tidak bertambah tinggi). Aksi utama baris daftar di HP = tombol (`UI_BTN`/`UI_BTN_PRIMARY`), bukan tautan teks. Kontrol isian tidak boleh ber-border `line-200/300` (kontras < 3:1, WCAG 1.4.11).
- **Isian 16px** di semua perangkat sentuh (`@media (pointer: coarse)` di `app.css`) agar iOS tidak memperbesar halaman; tetap 14px untuk mouse di desktop.
- **Area aman**: `viewport-fit=cover`; bilah yang menempel di bawah memakai `pb-safe` / `env(safe-area-inset-bottom)`. Toast naik di atas bilah bawah.
- **Halaman tugas berbilah aksi sendiri** (form LogBook): bilah bawah disembunyikan, menu lewat tombol ☰ di header.
- **Header HP**: bila chip *Toko hari ini* tampil, merek cukup logo "PF" (teks "Prima Field" mulai `sm`) agar tidak pecah dua baris.
- **Konteks yang sudah dipilih** (mis. toko hari ini BA): satu baris ringkas + tautan **Ganti** ke halaman pemilihnya (`?kembali=` ke halaman asal), bukan dropdown berulang di tiap form; konten utama halaman harus mulai di layar pertama HP.
- **Urutan halaman "Hari ini"**: angka hari ini dulu, target bulanan sesudahnya. Kolom waktu di daftar posisi/aktivitas selalu di kanan (lebar tetap), teks di kiri boleh terpotong.
- **Judul grup form**: judul + aksi di satu baris, keterangan selebar kartu di bawahnya (bukan kolom sempit di samping tombol); jangan ulang nama grup sebagai lencana.
- **Detail dengan aksi** (surat permohonan): urutan HP/tablet = **status ringkas** (langkah sekarang + "x dari y langkah selesai" + bilah progres; alur lengkap dilipat) → **kartu aksi** → isi yang terbaca (*Rincian produk*, bukan dokumen A4 yang mengecil) → bukti (lampiran, riwayat) → **dokumen cetak dilipat** (`<details data-open-xl>`, terbuka otomatis ≥1280px). Tablet: status & aksi berdampingan. Desktop: dokumen di kolom kiri, status + aksi di kolom kanan `sticky`; alur dibuka otomatis hanya bila pengguna tidak punya aksi (agar aksi tetap di layar pertama).
- **Riwayat / log aktivitas** (mis. pergerakan stok): kelompokkan per tanggal dengan judul `sticky top-16` (*Hari ini / Kemarin / Kamis · 5 Nov*); baris = ubin ikon berwarna per jenis + nama (tanpa awalan merek) + lencana jenis + rujukan · pelaku · jam, angka ± rata kanan `tabular` dengan saldo kecil di bawahnya; saring jenis dengan chip `aria-pressed` satu baris (geser di HP); muat bertahap ("Muat lebih banyak"), bukan daftar tanpa batas.
- **Bilah aksi menempel** (HP/tablet, `[data-action-bar]`): muncul saat tombol kartu aksi (`[data-action-target]`) tidak terlihat — tergulir keluar atau tertutup menu bawah; posisinya di atas menu bawah HP. Tombol utama di bilah memanggil tombol kartu yang sama; bila belum bisa (mis. centang lampiran belum diisi) bilah menggulir ke kartu aksi, bukan melewati syaratnya.
- Uji: 320 (setara zoom 200%), 375, 390, 768, 1024 (sentuh & mouse), 844×390 lanskap — tanpa gulir horizontal. Audit menyeluruh: `bash tools/tests/run.sh ui-audit` (semua halaman × peran × HP / tablet tegak / tablet mendatar / desktop: status HTTP, error JS, halaman kosong, jalan buntu, gulir horizontal, elemen keluar layar, target < 44px, teks < 12px, teks terpotong, gambar rusak, axe).

## 7. Jangan
Gradient, lingkaran dekoratif, ikon dalam kotak tanpa fungsi, emoji, ungu, teks marketing, warna mentah (`#…`, `slate-*`, `stone-*`) di view, teks `ink-500` di latar tint-200, status yang hanya dibedakan warna.

Pola "templat AI" yang sudah dibuang (Okt 2026) — jangan dikembalikan:
- Serif display untuk judul + latar krem + aksen terakota.
- Sapaan sebagai judul ("Selamat datang, …", "Halo, …", "Semangat …!"). Judul dashboard = **Hari ini**, subjudul = tanggal · cakupan data.
- Eyebrow kapital kecil berjarak lebar di atas judul/kartu/grup menu.
- Login split-screen dengan panel daftar fitur/peran — login cukup wordmark + form.
- Subjudul kartu yang hanya mengulang judul ("LogBook Terbaru / Entri terakhir dari BA"). Subjudul hanya bila menambah info (filter, batas, periode).
- Persentase perubahan terhadap nol ("+0% vs kemarin (0)") — tampilkan teks biasa.
- Avatar inisial berwarna di setiap baris tabel — avatar netral (`line-100`), warna brand untuk status saja.

## 8. Verifikasi (Oktober 2026)
- axe-core 4.13 (WCAG 2 A/AA) di 14 halaman 3 role: **0 pelanggaran** (termasuk kontras).
- Tes e2e: v12–13 (kode barang, stok hanya produk jual + stok opname, kondisi tester oleh BA, tanpa validasi, profil customer & wilayah, Excel) 73, filter stok 31, UI/UX 23, permohonan bertingkat v14 (TL → MR → Admin Wilayah → TTD Toko kanvas → email + PDF) 65, sanitasi 35, smoke 4 role 27 — semua lulus (254).
- Tes e2e v15 (tanda tangan BA gambar/unggah + wajib di surat, lokasi toko tanpa retailer, sample tanpa kode, stok produk jual tidak bisa minus di LogBook, riwayat customer + Beli lagi) 42, Stok Toko baru (tab terpisah, cari, bilah menempel, baris ringkas ±86 px, axe HP & desktop) 42, v12 diperbarui 75, permohonan 65, UI/UX 23, sanitasi 35, smoke 27 — semua lulus (309), dijalankan di database uji terpisah.
- Tes e2e v16 (Admin Wilayah provinsi: toko/surat/email lintas kota se-provinsi & bukan provinsi lain, form pengguna & kota, kebutuhan kulit tidak otomatis, riwayat customer ringkas, kartu stok dashboard BA, axe) 43 — seluruh 8 suite 353 cek lulus; migrasi 016 diuji naik-turun pada salinan data nyata.
- **Kartu ringkasan berisi tugas + informasi** (mis. Stok di Toko Hari Ini): pisahkan bagian *tugas* (progres "X dari Y", satu tombol utama ke daftar yang sudah terfilter) dari bagian *informasi* (jumlah per status, maks. 3 contoh, siapa yang mengurus); masalah ditampilkan sebagai label terpisah, bukan kalimat bersambung.
- Crawl semua halaman 5 role (termasuk Manager Retail & surat di tiap tahap): tanpa error.
- Audit responsif 37 halaman × 3 ukuran (Oktober 2026): tabel yang harus digulir menyamping di HP 30 → 6 (sisa = tabel matriks dengan kolom menempel), isian < 16px di perangkat sentuh 130 → 0, tanpa gulir horizontal di 320/375/390/768/1024/lanskap. Tes e2e UI responsif 37 cek lulus; seluruh suite lain tetap lulus.
