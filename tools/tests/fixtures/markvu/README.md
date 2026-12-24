# Laporan Mark-Vu fiktif

Tiruan jawaban API Mark-Vu (`GetReportResultItemNewVersion` = `laporan.json`, `GetSkinMeasurement` = `pengukuran.json`) untuk
`tools/tests/unit/markvu_laporan.php` dan `tools/tests/e2e/markvu.js`. Struktur mengikuti laporan asli (24 Des 2026), **isinya
karangan** — nama, nomor HP, kode, dan angka bukan milik customer mana pun. Jangan ganti dengan laporan customer sungguhan.

Tautan QR padanannya:
`https://aisiausa.umersoft.com:8861/index.html?activeKey=2&jgbm=aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee&cfxh=11111111-2222-4333-8444-555555555555&xtyy=Indonesia`

`foto/`: gambar tiruan berwarna polos (bukan wajah) untuk Tahap 2A — `run.sh` mengarahkan unduhan foto ke folder ini lewat
`PF_MARKVU_FOTO_BASE` (nama berkas = nama berkas di alamat foto laporan). `putih.jpg` sengaja 1600×2000 (uji pengecilan ke 1200 px);
`bukan-gambar.jpg` berisi teks (uji penolakan).

Laporan lengkap 3 sisi (Tahap 3A, `tools/tests/unit/markvu_lengkap.php` & `tools/tests/e2e/markvu-lengkap.js`), isinya juga karangan:
`sisi.json` (`GetCfxxkByCffz` — kiri `22222222-…`, depan = kode di atas, kanan `33333333-…`), `baumann.json` (`GetJffxResultItems`),
`cahaya.json` (`GetFacePhotosNew`, 9 jenis cahaya), `indikator.json` (`GetPfjcResultItem`; `{kode}` diganti kode indikator).
Uji mengganti kode pemeriksaan & folder `/uji/uji/` per sisi agar alamat foto tiap sisi berbeda (nama berkas tetap → `foto/`).
