# Lembar keputusan — Revisi Tester Primaderma Center

| | |
|---|---|
| Tanggal | 23 Des 2026 |
| Diputuskan oleh | Pemilik aplikasi |
| Status | Disetujui |
| Berlaku sejak | rilis berikutnya (migrasi 095) |
| Mengubah | [2026-12-16-tester-pdc.md](2026-12-16-tester-pdc.md): batas *belum dicek* 14 → 7 hari dan dihitung terpisah; pajang banyak sekaligus; cakupan & tab *Tanpa tester* |

## 1. Masalah

Halaman Tester PDC hanya menampilkan tester yang sudah dipajang. Tim tidak tahu **produk mana yang belum punya tester**,
memajang tester satu per satu lewat modal yang panjang, dan tanda *perlu tindakan* mencampur tester bermasalah dengan tester
yang hanya lama belum dicek. Tampilan baru mengikuti 5 gambar contoh dari pemilik aplikasi.

## 2. Pilihan

| Hal | Pilihan | Dipilih |
|---|---|---|
| Daftar produk untuk cakupan | a. barang Jubelio terjual 90 hari terakhir · b. semua barang Jubelio · c. Master Produk aktif | **a** |
| Belum dicek | a. 7 hari, dihitung terpisah dari perlu tindakan · b. 14 hari, digabung (seperti sebelumnya) | **a** |
| Siapa boleh menandai "tidak perlu tester" | a. semua pemegang izin Tester · b. Supervisor & Admin PDC saja | **a** |

## 3. Keputusan

> Halaman Tester PDC punya tab **Dipajang / Tanpa tester / Ditarik**, ringkasan **cakupan tester** (berapa produk yang dijual
> sudah punya tester), **perlu tindakan**, **exp dalam 30 hari**, dan **belum dicek**. Tester bisa dipajang **beberapa
> sekaligus**, ditandai sudah dicek atau ditarik **sekaligus**, dan diganti dalam satu langkah. Produk yang memang tidak
> dipajang testernya bisa ditandai **tidak perlu tester**.

Rincian aturan:
- **Cakupan** = barang Jubelio yang terjual 90 hari terakhir, kecuali yang ditandai *tidak perlu tester*. Produk dihitung
  punya tester bila ada tester dipajang yang isinya **bukan Habis**.
- **Tanpa tester** menampilkan sisanya: *Belum pernah dipajang*, *Ditarik <tanggal>* (dengan alasan terakhir), atau *Tester
  habis* (tester masih dipajang tetapi isinya Habis, belum diganti).
- **Perlu tindakan** = exp ≤ 30 hari lagi (atau lewat) atau kondisi bermasalah. **Belum dicek** = terakhir dicek lebih dari
  **7 hari** lalu, dihitung terpisah. Lencana menu dan *Tugas Hari Ini* tetap menghitung **keduanya**.
- **Pajang tester** (2 langkah): pilih produk (yang sudah punya tester tidak bisa dipilih) → isi tanggal exp per produk dan
  kondisi awal yang berlaku untuk semuanya. Dari tab *Tanpa tester*, tombol *Pajang tester* langsung ke langkah 2.
- **Tandai sudah dicek** (satu dari menu ⋯ atau banyak dari bilah bawah): waktu cek diperbarui, exp & kondisi tetap.
- **Ganti tester**: tester lama ditarik dengan alasan *Diganti tester baru*, tester baru produk yang sama dipajang.
- **Tarik banyak**: satu alasan untuk semua tester yang dipilih. Bila salah satunya sudah ditarik orang lain, seluruhnya batal.
- **Tidak perlu tester**: boleh oleh semua pemegang izin Tester; siapa & kapan dicatat; bisa dibatalkan (*Perlu tester lagi*).
- Pilihan kondisi tetap sama dengan tester toko lapangan (mis. *Kotor/kusam*, *Tutup/pump hilang*) agar data lama cocok.

## 4. Contoh pemeriksaan

1. BA PDC → *Tester* → *Pajang tester* → centang 2 produk → *Lanjut dengan 2 produk* → isi exp masing-masing → *Pajang 2
   tester* → keduanya tampil; cakupan naik.
2. Tester yang terakhir dicek 8 hari lalu → label abu-abu *Belum dicek 8 hari*, sel *Belum dicek* = 1, *Perlu tindakan* tidak
   bertambah; lencana menu dan *Tugas Hari Ini* tetap menghitungnya.
3. Centang 2 tester → bilah bawah *2 tester dipilih* → *Tarik 2 tester* → isi alasan → keduanya pindah ke tab *Ditarik* dan
   produknya muncul di *Tanpa tester* sebagai *Ditarik*.
4. Tab *Tanpa tester* → *Tidak perlu tester* pada satu produk → produk hilang dari daftar, cakupan dihitung ulang, catatan
   "1 produk ditandai tidak perlu tester. Lihat" → *Perlu tester lagi* mengembalikannya.
5. BA toko lapangan → alamat `/pdc/tester` tetap ditolak.

## 5. Dampak

- Halaman yang berubah: *Tester* (`/pdc/tester`, tab baru *Tanpa tester*, `?tab=tanpa&lihat=tidak_perlu`), riwayat tester
  (warna label), *Tugas Hari Ini* (teks bagian tester).
- Data lama yang perlu disesuaikan (migrasi)? **Ya, kecil**: 095 menambah tabel `pdc_tester_skips`. Data tester lama tidak
  diubah; tester yang dicek 8–14 hari lalu kini langsung tampil sebagai *Belum dicek*.
- Perlu diumumkan ke: seluruh tim PDC.
- Baris di [ATURAN-AKSES.md](../ATURAN-AKSES.md) yang diubah: §3 (Tester, tidak perlu tester, Tugas Hari Ini).
