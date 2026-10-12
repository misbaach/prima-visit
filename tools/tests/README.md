# Uji otomatis Prima Field

Semua uji dijalankan lewat satu skrip dari **Git Bash** di folder aplikasi:

```bash
npm install                          # sekali: playwright-core & axe-core (Chrome yang terpasang dipakai langsung)
bash tools/tests/run.sh e2e          # semua uji E2E (±8 menit)
bash tools/tests/run.sh e2e smoke security   # hanya suite tertentu
```

| Perintah | Isi |
|---|---|
| `e2e [suite …]` | Uji end-to-end di Chrome. Database uji di-*migrate fresh* (data demo) sebelum tiap suite. |
| `baseline` | Simpan snapshot semua halaman (6 akun, ±300 halaman) + 13 ekspor Excel — **sebelum** mengubah kode. |
| `compare [--ignore-scripts]` | Ambil ulang lalu bandingkan dengan baseline; setiap beda dilaporkan per halaman / berkas. `--ignore-scripts` mengabaikan `<script>` (bila yang diubah hanya JavaScript). |
| `js` | Jelajahi halaman tiap role di browser: error JS, pelanggaran CSP, aset gagal dimuat. |
| `audit` | E2E sambil merekam log MySQL, lalu cari `UPDATE`/`DELETE` tanpa `WHERE` (perangkap Query Builder). Perlu akun MySQL dengan hak `SUPER`. |
| `methods` | Konvensi panjang method: maks. 10 baris (kecuali alat seed `Migrate` & `Dummy_data`). |
| `all` | `methods` + `e2e` + `js` (+ `compare` bila baseline ada). Kode keluar ≠ 0 bila ada yang gagal. |
| `serve` | Nyalakan server uji (data demo baru) untuk dicoba manual di browser; Ctrl+C untuk berhenti. |
| `clean` | Hapus database uji, hasil uji, dan berkas tanda tangan uji. |

**Alur saat mengubah kode:** `run.sh baseline` → ubah kode → `run.sh compare` (tampilan & ekspor tidak berubah tanpa disengaja) → `run.sh e2e`. Data demo dibuat relatif terhadap tanggal hari ini, jadi baseline & compare harus di hari yang sama.

## Keamanan data

- Hanya database berakhiran **`_test`** (default `offline_primaderma_test`) — skrip menolak nama lain. Database aplikasi yang dipakai tidak pernah disentuh.
- Server uji menulis tanda tangan & outbox email ke `tools/tests/.storage/` (environment variable `PF_STORAGE_DIR`), bukan ke `application/uploads` / `application/cache`.
- Server uji hanya mendengar di `127.0.0.1` dan dimatikan otomatis setelah uji. Jangan jalankan dua uji bersamaan (keduanya memakai database & port yang sama).

## Isi folder

| Folder | Isi |
|---|---|
| `e2e/` | 13 suite: alur surat permohonan, keamanan (login, brute force, CSRF, IDOR, header), stok & filter, LogBook & ekspor, tanda tangan, Admin Wilayah, UI responsif & aksesibilitas (axe), sanitasi output, smoke semua halaman. |
| `regression/` | `snapshot.js`, `exports.js` + `compare-xlsx.php`, `js-check.js`, `sql-audit.php`, `method-stats.php`. |
| `lib/env.js` | Konfigurasi bersama (URL, database, path PHP/MySQL/Chrome, helper `sql()`), dipakai semua suite. |
| `fixtures/` | Gambar contoh untuk uji unggah tanda tangan. |
| `.out/` | Log per suite, snapshot, ekspor, unduhan (tidak di-commit). |

## Pengaturan (environment variable)

| Variabel | Default |
|---|---|
| `PF_TEST_DB` | `offline_primaderma_test` (wajib berakhiran `_test`) |
| `PF_TEST_DB_USER` / `PF_TEST_DB_PASS` | `root` / kosong — isi bila root MySQL sudah berkata sandi |
| `PF_TEST_PORT` / `PF_TEST_PORT_PLAIN` | `8099` (mode production via `tools/router.php`) / `8098` (tanpa router, seperti Laragon) |
| `PHP_BIN`, `MYSQL_BIN`, `CHROME_PATH` | dicari otomatis di `C:\laragon\bin` / Chrome terpasang |
| `PF_TEST_TIMEOUT` | `300` detik per suite |

## Menambah suite

Buat `e2e/<nama>.js` dengan pola yang sama (lihat `e2e/smoke.js`): `require('../lib/env')`, cetak `PASS …` / `FAIL …` per cek, dan keluar dengan `process.exit(gagal ? 1 : 0)`. `run.sh e2e` otomatis menjalankannya.
