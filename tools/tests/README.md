# Uji otomatis Prima Field

Semua uji dijalankan lewat satu skrip dari **Git Bash** di folder aplikasi:

```bash
npm install                          # sekali: playwright-core & axe-core (Chrome yang terpasang dipakai langsung)
bash tools/tests/run.sh e2e          # semua uji E2E (35 suite, ±1000 cek, ±15 menit)
bash tools/tests/run.sh e2e smoke security   # hanya suite tertentu
```

| Perintah | Isi |
|---|---|
| `e2e [suite …]` | Uji end-to-end (default Chrome). Database uji di-*migrate fresh* (data demo) sebelum tiap suite. |
| `perf` | Ukur kecepatan semua halaman per role (waktu server, query, ukuran HTML, tampil di HP 4G) → `perf/hasil/*.json`. Situs live: `node tools/tests/perf/speed.js live <url>`; bandingkan: `python tools/tests/perf/compare.py <sebelum.json> <sesudah.json>`. |
| `baseline` | Simpan snapshot semua halaman (6 akun, ±300 halaman) + 13 ekspor Excel — **sebelum** mengubah kode. |
| `compare [--ignore-scripts]` | Ambil ulang lalu bandingkan dengan baseline; setiap beda dilaporkan per halaman / berkas. `--ignore-scripts` mengabaikan `<script>` (bila yang diubah hanya JavaScript). |
| `js` | Jelajahi halaman tiap role di browser: error JS, pelanggaran CSP, aset gagal dimuat. |
| `audit` | E2E sambil merekam log MySQL, lalu cari `UPDATE`/`DELETE` tanpa `WHERE` (perangkap Query Builder). Perlu akun MySQL dengan hak `SUPER`. |
| `methods` | Konvensi kode: method maks. 15 baris (kecuali alat seed `Migrate` & `Dummy_data`), baris maks. 140 karakter. Baris panjang lama ada di `regression/line-length-baseline.txt` (dicocokkan per file + sidik isi baris); baris panjang **baru** membuat uji gagal. Setelah merapikan: `php tools/tests/regression/method-stats.php --prune-baseline` (daftar hanya bisa berkurang). |
| `unit` | Unit test PHP murni di `unit/*.php`, tanpa database & server (beberapa detik). |
| `all` | `methods` + `unit` + `e2e` + `js` (+ `compare` bila baseline ada). Kode keluar ≠ 0 bila ada yang gagal. |
| `serve` | Nyalakan server uji (data demo baru) untuk dicoba manual di browser; Ctrl+C untuk berhenti. |
| `clean` | Hapus database uji, hasil uji, dan berkas tanda tangan uji. |

**GitHub Actions** ([.github/workflows/cek.yml](../../.github/workflows/cek.yml)) menjalankan `methods`, `unit`, dan `php -l` semua berkas PHP (PHP 8.1 & 8.3) di tiap push ke `main` & tiap PR — tanpa `run.sh` (yang mencari Laragon), tanpa database, tanpa akun sungguhan.

**Alur saat mengubah kode:** `run.sh baseline` → ubah kode → `run.sh compare` (tampilan & ekspor tidak berubah tanpa disengaja) → `run.sh e2e`. Data demo dibuat relatif terhadap tanggal hari ini, jadi baseline & compare harus di hari yang sama.

## Keamanan data

- Hanya database berakhiran **`_test`** (default `offline_primaderma_test`) — skrip menolak nama lain. Database aplikasi yang dipakai tidak pernah disentuh.
- Server uji menulis tanda tangan & outbox email ke `tools/tests/.storage/` (environment variable `PF_STORAGE_DIR`), bukan ke `application/uploads` / `application/cache`.
- Server uji hanya mendengar di `127.0.0.1` dan dimatikan otomatis setelah uji. Jangan jalankan dua uji bersamaan (keduanya memakai database & port yang sama).

## Isi folder

| Folder | Isi |
|---|---|
| `e2e/` | 79 suite: alur surat permohonan (dengan & tanpa Team Leader), keamanan (login, brute force, CSRF, IDOR, header), injeksi (SQL, XSS, path traversal, open redirect), stok & filter, LogBook & ekspor, tanda tangan (gambar & unggah), kunjungan Team Leader & Manager Retail, Admin Wilayah, UI responsif, proporsi tata letak & aksesibilitas (axe), sanitasi output, smoke semua halaman. |
| `arsip/` | Uji fitur yang sedang diarsipkan — **tidak** dijalankan `run.sh e2e`: `analisis-kulit.js`, `analisis-produk.js` (impor LineVu). Jalankan manual (`node tools/tests/arsip/<file>.js` dengan server uji menyala) setelah fiturnya dibuka kembali. |
| `perf/` | `speed.js` (ukur kecepatan), `compare.py` (bandingkan dua hasil), `hasil/` (JSON pengukuran), `BASELINE-2026-10-21.md` (baseline & cara membaca). |
| `unit/` | Unit test PHP tanpa PHPUnit: satu berkas per class, cetak `PASS …` / `FAIL …`, keluar 1 bila gagal. Kelas model hanya dideklarasikan (tanpa objek) bila konstantanya dibutuhkan. Sekarang: `http_stream.php` (status & penyebab galat stream HTTPS tanpa curl), `live_durasi.php` (durasi & target harian live selling PDC), `live_ekspor.php` (pembaca CSV ekspor Shopee/TikTok, pencocokan dengan laporan harian, tanggal kunci, omzet final per BA & alur status verifikasi — data rekaan), `jubelio_api.php` (coba ulang galat sesaat, HTTP tiruan), `jubelio_map.php`, `nomor_mirip.php` (kandidat pelanggan ganda nomor HP beda satu digit), `normalize_hp.php`, `produk_follow_up.php` ({produk} & {cara_pakai} follow up otomatis dari penjualan PDC), `region_scope.php`, `rfm_segment.php` (segmen pelanggan PDC), `saran_kulit.php` (ringkasan & saran produk dari hasil cek kulit PDC), `request_timeline.php`, `sales_period.php` (periode & pembanding Penjualan PDC), `ufi_api.php`, `wa_message.php` (variabel pesan, nama panggilan & tautan `api.whatsapp.com` follow up PDC), `work_unit.php` (pemilih unit kerja), `xlsx_jadwal.php`. |
| `regression/` | `snapshot.js`, `exports.js` + `compare-xlsx.php`, `js-check.js`, `sql-audit.php`, `method-stats.php`. |
| `lib/env.js` | Konfigurasi bersama (URL, database, path PHP/MySQL/Chrome, helper `sql()`), dipakai semua suite. |
| `fixtures/` | Gambar contoh untuk uji unggah tanda tangan; `ufi*/` = jawaban tiruan API data pabrik (data karangan, bukan data asli). |
| `.out/` | Log per suite, snapshot, ekspor, unduhan (tidak di-commit). |

## Pengaturan (environment variable)

| Variabel | Default |
|---|---|
| `PF_TEST_DB` | `offline_primaderma_test` (wajib berakhiran `_test`) |
| `PF_TEST_DB_USER` / `PF_TEST_DB_PASS` | `root` / kosong — isi bila root MySQL sudah berkata sandi |
| `PF_TEST_PORT` / `PF_TEST_PORT_PLAIN` | `8099` (mode production via `tools/router.php`) / `8098` (tanpa router, seperti Laragon) |
| `PHP_BIN`, `MYSQL_BIN`, `CHROME_PATH` | dicari otomatis di `C:\laragon\bin` / Chrome terpasang. Uji versi PHP lain: `PHP_BIN=/c/laragon/bin/php/php-8.3.36-Win32-vs16-x64/php.exe` |
| `PF_BROWSER` | `chrome` (default), `edge`, `firefox`, atau `webkit` (mesin Safari). Firefox & WebKit memakai build Playwright: `npx playwright-core install firefox webkit`; bila unduhannya timeout, unduh zip dari `playwright.download.prss.microsoft.com` ke `%LOCALAPPDATA%\ms-playwright\<nama>-<revisi>\` lalu buat file `INSTALLATION_COMPLETE` |
| `PF_TEST_TIMEOUT` | `300` detik per suite |
| `PF_JUBELIO_BASE`, `PF_JUBELIO_LOCAL` | Selalu diatur `run.sh`: API Jubelio dibaca dari berkas tiruan di `.storage/jubelio/<path>.json` yang ditulis suite `pdc-jubelio.js`, akun dari berkas yang tidak ada — uji tidak pernah membaca `jubelio.local.php` atau memanggil Jubelio. |
| `PF_UFI_API_BASE` | Selalu `file://…/fixtures/ufi/` di `run.sh`: sinkron data pabrik membaca berkas tiruan `<endpoint>.json`, tidak pernah memanggil API pabrik. Uji memakai folder lain lewat `env.ufiFixture('ufi-kosong')` dsb. |
| `PF_EXPORT_STRICT` | Selalu `1` di `run.sh`: ekspor Excel gagal bila jumlah kolom suatu baris tidak sama dengan judulnya (`Exporter::_check_columns`). Di produksi tidak diset, sehingga ketidaksejajaran hanya dicatat ke log. |
| `PF_DEMO_SEED` | Kosong = benih tetap `prima-field`: data demo/uji (`Dummy_data`, `migrate demo`) **sama setiap hari** — tanggal tetap relatif terhadap hari ini, tetapi pilihan acaknya (customer, barang, jumlah, permohonan, stok, kondisi tester) tidak berganti. Isi teks lain untuk sengaja mencoba data berbeda, mis. `PF_DEMO_SEED=coba-2 bash tools/tests/run.sh e2e` — uji yang gagal hanya dengan benih tertentu berarti bergantung pada kebetulan data. |

## Menambah suite

Buat `e2e/<nama>.js` dengan pola yang sama (lihat `e2e/smoke.js`): `require('../lib/env')`, buka browser dengan `env.launch()` (mengikuti `PF_BROWSER`), cetak `PASS …` / `FAIL …` per cek, dan keluar dengan `process.exit(gagal ? 1 : 0)`. `run.sh e2e` otomatis menjalankannya.

Tanggal di uji: pakai `env.today(n)` (Y-m-d WIB, `n` hari dari hari ini) dan `env.month(n)` (Y-m WIB), bukan
`new Date().toISOString()` — itu UTC, sehingga uji yang dijalankan pukul 00.00–07.00 WIB menghitung tanggal (dan pada tanggal 1:
bulan) yang berbeda dengan aplikasi. Di SQL cukup `CURDATE()` (MySQL lokal ber-WIB, sama dengan PHP).
LogBook & pergerakan stok demo hari ini tidak pernah berjam di masa depan (dipotong ke jam data dibuat), jadi uji pagi dan sore
melihat urutan & sisa stok yang sama; skenario kunjungan hari ini (check-in ±10.00) tetap jam tetap.
