<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/*
| -------------------------------------------------------------------------
| URI ROUTING
| -------------------------------------------------------------------------
| This file lets you re-map URI requests to specific controller functions.
|
| Typically there is a one-to-one relationship between a URL string
| and its corresponding controller class/method. The segments in a
| URL normally follow this pattern:
|
|	example.com/class/method/id/
|
| In some instances, however, you may want to remap this relationship
| so that a different class/function is called than the one
| corresponding to the URL.
|
| Please see the user guide for complete details:
|
|	https://codeigniter.com/userguide3/general/routing.html
|
| -------------------------------------------------------------------------
| RESERVED ROUTES
| -------------------------------------------------------------------------
|
| There are three reserved routes:
|
|	$route['default_controller'] = 'welcome';
|
| This route indicates which controller class should be loaded if the
| URI contains no data. In the above example, the "welcome" class
| would be loaded.
|
|	$route['404_override'] = 'errors/page_missing';
|
| This route will tell the Router which controller/method to use if those
| provided in the URL cannot be matched to a valid route.
|
|	$route['translate_uri_dashes'] = FALSE;
|
| This is not exactly a route, but allows you to automatically route
| controller and method names that contain dashes. '-' isn't a valid
| class or method name character, so it requires translation.
| When you set this option to TRUE, it will replace ALL dashes in the
| controller and method URI segments.
|
| Examples:	my-controller/index	-> my_controller/index
|		my-controller/my-method	-> my_controller/my_method
*/
$route['default_controller'] = 'dashboard';
$route['404_override'] = 'halaman/tidak_ditemukan';
$route['translate_uri_dashes'] = FALSE;

$route['login']  = 'auth/login';
$route['logout'] = 'auth/logout';

// File tanda tangan (wajib login): segmen URL = config/signature.php 'route'
$route['tanda-tangan/(:any)'] = 'tanda_tangan/lihat/$1';
// Persetujuan Manager Retail tanpa login (link WhatsApp + PIN TTD)
$route['ttd/([A-Za-z0-9_-]+)/lampiran/(surat|kondisi|tester[0-9]+)'] = 'ttd/lampiran/$1/$2';
$route['ttd/([A-Za-z0-9_-]+)'] = 'ttd/index/$1';
$route['kunjungan-tl']          = 'kunjungan_tl/index';
$route['kunjungan-tl/(.+)']    = 'kunjungan_tl/$1';   // (.+): juga lihat/<id> & foto/<id>/<bagian>
$route['foto-produk/(.+)']     = 'foto_produk/$1';    // lihat/<id>, simpan/<id>, hapus/<id> (migrasi 056)
$route['laporan/kiriman']        = 'kiriman/index';     // Laporan Kiriman (MR & Admin)
$route['absensi-pabrik']         = 'absensi_pabrik/index';   // Log absensi dari sistem pabrik (MR & Admin, migrasi 063)
$route['jadwal-pabrik']          = 'jadwal_pabrik/index';    // Jadwal & Kehadiran dari sistem pabrik (semua peran, migrasi 064)
$route['penugasan-ba']           = 'penugasan_ba/index';     // Penugasan BA ke toko (Admin, MR, TL; migrasi 066)
$route['stok/rekap-selisih']        = 'rekap_selisih/index';    // Rekap selisih stok opname per bulan (TL, MR, Admin)
$route['stok/rekap-selisih/ekspor'] = 'rekap_selisih/ekspor';
// Stok Toko dipecah per halaman (refactor Tahap 2, 8 Des 2026) — URL lama tetap
$route['stok/(penyesuaian|masuk|opname|simpan_massal|simpan_opname)'] = 'stok_massal/$1';
$route['stok/selisih']                                  = 'selisih_stok/index';
$route['stok/verifikasi_selisih']                       = 'selisih_stok/verifikasi';
$route['stok/foto_selisih/(:num)']                      = 'selisih_stok/foto/$1';
$route['stok/rekap']                                    = 'rekap_stok/index';
$route['stok/(rekap_export|stok_export|riwayat_export)'] = 'rekap_stok/$1';
$route['stok-tl']                             = 'stok_tl/index';   // Stok sample & tester di TL (migrasi 124)
$route['stok-tl/(koreksi|simpan_koreksi)']    = 'stok_tl/$1';
$route['stok-tl/kiriman']                     = 'kiriman_tl/index';   // Kiriman PE → TL (migrasi 125)
$route['stok-tl/kiriman/(baru|simpan|putuskan)'] = 'kiriman_tl/$1';
$route['stok-tl/kiriman/(lihat|terima|batal|foto)/(:num)'] = 'kiriman_tl/$1/$2';
$route['penugasan-ba/(:any)']    = 'penugasan_ba/$1';
$route['laporan/kiriman/export'] = 'kiriman/export';
$route['analisis-kulit']             = 'markvu/index';          // Analisis Kulit Mark-Vu Retail (migrasi 102)
$route['analisis-kulit/arsip']       = 'analisis_kulit/index';  // arsip LineVu lapangan (migrasi 052, Admin)
$route['analisis-kulit/arsip/(.+)']  = 'analisis_kulit/$1';
$route['analisis-kulit/(.+)']        = 'markvu/$1';
// Toko hari ini BA (wajib dipilih sekali per hari, Session_guard::require_today_store)
$route['pdc/penjualan']         = 'pdc_penjualan/index';    // Penjualan Primaderma Center (POS Jubelio, migrasi 073)
$route['pdc/penjualan/ekspor']  = 'pdc_penjualan/ekspor';
$route['pdc/penjualan/transaksi'] = 'pdc_penjualan/transaksi';   // semua transaksi periode (revisi UI 17 Des 2026)
$route['analitik/laporan']               = 'analitik_laporan/index/retail';   // Laporan gabungan Retail + PDC + Online (migrasi 117)
$route['analitik/laporan/(penanda|hapus_penanda)'] = 'analitik_laporan/$1';   // penanda berkanal (migrasi 118)
$route['analitik/laporan/(produk|waktu|pelanggan|tim|kulit)'] = 'analitik_laporan/$1/retail';
$route['analitik/laporan/produk/ekspor'] = 'analitik_laporan/produk_ekspor/retail';   // Excel tab Produk (28 Des 2026)   // tab gabungan (PR 6, 7A, 8A, 8B)
$route['analitik/laporan/follow-up']   = 'analitik_laporan/follow_up/retail';   // Follow up & kampanye (PR 8B)
$route['analitik/(toko|produktivitas)'] = 'analitik_laporan/lama/retail/tim';   // alamat lama → tab Toko & tim (PR 8A); detail /analitik/toko/<id> tetap
$route['analitik/follow-up']            = 'analitik_laporan/lama/retail/follow-up';   // alamat lama → Follow up & kampanye (PR 8B)
$route['analitik/follow-up/buat']       = 'analitik_follow_up/index';       // follow up dari pencarian Ajak kembali (migrasi 109)
$route['analitik/follow-up/simpan']     = 'analitik_follow_up/simpan';
$route['pdc/analitik']          = 'pdc_analitik/index';     // analitik barang & transaksi PDC (23 Des 2026)
$route['pdc/analitik/follow-up'] = 'pdc_analitik_follow_up/index';   // follow up WA dari hasil filter (migrasi 099)
$route['pdc/analitik/follow-up/simpan'] = 'pdc_analitik_follow_up/simpan';
$route['pdc/analitik/kampanye'] = 'analitik_laporan/lama/pdc/follow-up';   // alamat lama → Follow up & kampanye (PR 8B)
$route['pdc/analitik/kulit']    = 'analitik_laporan/lama/pdc/kulit';   // alamat lama → tab Profil kulit (PR 8B), ?b= ikut
$route['pdc/analitik/kampanye/(:num)'] = 'pdc_analitik_kampanye/lihat/$1';
$route['pdc/analitik/online'] = 'analitik_laporan/online_lama';   // alamat lama tab Online → Laporan kanal Online (PR 7B)
$route['pdc/analitik/laporan'] = 'analitik_laporan/index/pdc';   // Laporan gabungan, tab Analitik PDC
$route['pdc/analitik/laporan/(produk|waktu|pelanggan|tim|kulit)'] = 'analitik_laporan/$1/pdc';
$route['pdc/analitik/laporan/produk/ekspor'] = 'analitik_laporan/produk_ekspor/pdc';
$route['pdc/analitik/laporan/follow-up'] = 'analitik_laporan/follow_up/pdc';
$route['pdc/analitik/laporan/siklus'] = 'pdc_online_pola/index';   // tab Siklus & paket = Pola produk Online (PR 7B)
$route['pdc/analitik/laporan/siklus/(:any)'] = 'pdc_online_pola/$1';
$route['pdc/analitik/(.+)']     = 'pdc_analitik/$1';
$route['pdc/online']            = 'pdc_online/index';       // Pembeli Online Shopee & Tokopedia (migrasi 110, pdc.online)
$route['pdc/online/(:num)']     = 'pdc_online/lihat/$1';
$route['pdc/online/laporan']     = 'analitik_laporan/online_lama';   // alamat lama Laporan Pembeli Online & Pola produk (PR 7B)
$route['pdc/online/pola']        = 'pdc_online_pola/pindah';
$route['pdc/online/pola/(:any)'] = 'pdc_online_pola/pindah/$1';
$route['pdc/online/(.+)']       = 'pdc_online/$1';
$route['pdc/ringkasan']         = 'pdc_ringkasan/index';    // ringkasan mingguan PDC (Analitik tahap H, 24 Des 2026)
$route['pdc/penjual']           = 'pdc_penjual/index';      // tautan penjual Jubelio ↔ akun (migrasi 078)
$route['pdc/penjual/simpan']    = 'pdc_penjual/simpan';
$route['pdc/pelanggan']         = 'pdc_pelanggan/index';    // dialihkan ke Data Customer (16 Des 2026); aksi catatan, status kontak, lengkapi tetap di sini
$route['pdc/pelanggan/(.+)']    = 'pdc_pelanggan/$1';
$route['pdc/tugas']             = 'pdc_tugas/index';        // Tugas Hari Ini & follow up WhatsApp (migrasi 075)
$route['pdc/tugas/(.+)']        = 'pdc_tugas/$1';
// Follow up WhatsApp Retail (migrasi 094)
$route['follow-up']                  = 'follow_up/index';
$route['follow-up/template']         = 'follow_up_template/index';
$route['follow-up/template/(.+)']    = 'follow_up_template/$1';
$route['follow-up/pantau']           = 'follow_up_pantau/index';     // rekap TL / MR / Admin (098)
$route['follow-up/aturan']           = 'follow_up_template/aturan';  // tab Aturan otomatis Admin (revisi UI 25 Des 2026)
$route['follow-up/pindah']           = 'follow_up_pindah/index';     // pindahkan follow up BA nonaktif (098)
$route['follow-up/pindah/(.+)']      = 'follow_up_pindah/$1';
$route['follow-up/(.+)']             = 'follow_up/$1';
$route['pdc/follow-up/template'] = 'pdc_template/template';   // Template WA & Aturan PDC di modul Follow up (24 Des 2026, pdc.settings)
$route['pdc/follow-up/aturan']   = 'pdc_template/daftar_aturan';
$route['pdc/follow-up']         = 'pdc_follow_up/index';
$route['pdc/follow-up/(.+)']    = 'pdc_follow_up/$1';
$route['pdc/pengaturan']        = 'pdc_template/index';     // Pengaturan PDC: kartu Produk | Sinkronisasi | Toko & Tim + Umum (pdc.settings, 24 Des 2026)
$route['pdc/pengaturan/aturan'] = 'pdc_template/pindah/aturan';   // URL lama → pdc/follow-up/aturan
$route['pdc/pengaturan/produk'] = 'pdc_template/lama_pakai';
$route['pdc/pengaturan/sinkronisasi'] = 'pdc_template/sinkronisasi';
$route['pdc/pengaturan/toko'] = 'pdc_template/toko';   // Toko & Tim (pindahan dari Beranda PDC, 22 Des 2026)
$route['pdc/template']          = 'pdc_template/pindah/template';   // URL lama → pdc/follow-up/template; aksi simpan tetap di pdc/template/...
$route['pdc/template/lama-pakai'] = 'pdc_template/pindah/produk';   // URL lama barang Jubelio (migrasi 080) → pdc/pengaturan/produk
$route['pdc/template/(.+)']     = 'pdc_template/$1';
$route['pdc/tanpa-nomor']       = 'pdc_tanpa_nomor/index';  // antrean pembeli tanpa nomor (migrasi 077)
$route['pdc/tanpa-nomor/(.+)']  = 'pdc_tanpa_nomor/$1';
$route['pdc/tester']            = 'pdc_tester/index';       // tester PDC (migrasi 081)
$route['pdc/tester/(.+)']       = 'pdc_tester/$1';
$route['pdc/analisis-kulit']      = 'pdc_analisis/index';   // Analisis Kulit LineVu PDC (migrasi 082)
$route['pdc/analisis-kulit/(.+)'] = 'pdc_analisis/$1';
$route['pdc/live']                    = 'pdc_live/index';              // live selling BA PDC (migrasi 084)
$route['pdc/live/pengaturan']         = 'pdc_live_pengaturan/index';
$route['pdc/live/pengaturan/(.+)']    = 'pdc_live_pengaturan/$1';
$route['pdc/live/ekspor/(.+)']        = 'pdc_live_ekspor/$1';        // ekspor bulanan Seller Center (migrasi 085)
$route['pdc/live/verifikasi/(.+)']    = 'pdc_live_verifikasi/$1';    // verifikasi bulanan (migrasi 086)
$route['pdc/live/rekap']              = 'pdc_live_verifikasi/rekap';
$route['pdc/live/(.+)']               = 'pdc_live/$1';
$route['pdc/gabung']            = 'pdc_gabung/index';       // pelanggan ganda (migrasi 079)
$route['pdc/gabung/(.+)']       = 'pdc_gabung/$1';
$route['toko-hari-ini']        = 'toko_hari_ini/index';
$route['toko-hari-ini/(.+)']   = 'toko_hari_ini/$1';
