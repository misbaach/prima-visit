<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/*
 * Menu per grup; item tampil bila akun memegang salah satu 'perm' (tanpa perm = semua). Grup milik satu unit kerja
 * (group_units, core/Work_unit.php) hanya tampil di unit itu — Admin berpindah unit lewat pemilih di header; grup tanpa unit
 * (Data Customer, Akun & Akses) tampil di kedua unit. Fitur Primaderma Center baru: grup 'Primaderma Center' & URL /pdc/...
 */
$config['groups'] = array(
	'Utama' => array(
		array('key' => 'dashboard',   'label' => 'Dashboard',          'short' => 'Beranda',    'icon' => 'home',     'url' => 'dashboard'),
		array('key' => 'kunjungan_tl', 'label' => 'Kunjungan Toko',    'short' => 'Kunjungan',  'icon' => 'map-pin',  'url' => 'kunjungan-tl',   'perm' => 'kunjungan_tl.record'),
		array('key' => 'logbook_add', 'label' => 'Input LogBook',      'short' => 'LogBook',    'icon' => 'plus',     'url' => 'logbook/tambah', 'perm' => 'logbook.create'),
		array('key' => 'stok',        'label' => 'Stok Toko',          'short' => 'Stok',       'icon' => 'beaker',   'url' => 'stok',           'perm' => 'stok.view'),
		array('key' => 'analisis_kulit', 'label' => 'Analisis Kulit',    'short' => 'Analisis',   'icon' => 'sparkles', 'url' => 'analisis-kulit',  'perm' => 'markvu.view'),   // Mark-Vu (102); arsip LineVu lama di analisis-kulit/arsip (Admin)
		array('key' => 'follow_up',   'label' => 'Follow up WA',       'short' => 'Follow up',  'icon' => 'send',     'url' => 'follow-up',      'perm' => 'followup.manage', 'badge' => 'retail_followup_due'),   // BA (094)
		array('key' => 'permohonan',  'label' => 'Permohonan Produk',  'short' => 'Permohonan', 'icon' => 'document', 'url' => 'permohonan',     'perm' => Permission_model::REQUEST_ACCESS, 'badge' => 'pending_requests'),
	),
	'Riwayat & Laporan' => array(
		array('key' => 'pantau_tl',   'label' => 'Kunjungan TL',       'short' => 'Kunj. TL',   'icon' => 'map-pin',  'url' => 'kunjungan-tl/pantau', 'perm' => 'kunjungan_tl.view'),
		array('key' => 'follow_up_pantau', 'label' => 'Follow up',     'short' => 'Follow up',  'icon' => 'send',     'url' => 'follow-up/pantau',  'perm' => 'followup.view_all', 'badge' => 'retail_followup_handover'),   // TL, MR, Admin (098)
		array('key' => 'performa',    'label' => 'Performa BA',        'short' => 'Performa',   'icon' => 'users',    'url' => 'performa',          'perm' => 'performa.view'),
		array('key' => 'logbook',     'label' => 'Riwayat LogBook',    'short' => 'Riwayat',    'icon' => 'book',     'url' => 'logbook',           'perm' => array('logbook.view_own', 'logbook.view_all')),
		array('key' => 'target',      'label' => 'Target & KPI',       'short' => 'Target',     'icon' => 'trend-up', 'url' => 'target',            'perm' => 'target.manage'),
		array('key' => 'penjualan',   'label' => 'Laporan Penjualan',  'short' => 'Penjualan',  'icon' => 'chart',    'url' => 'laporan/penjualan', 'perm' => 'laporan.penjualan'),
		array('key' => 'kiriman',     'label' => 'Laporan Kiriman',    'short' => 'Kiriman',    'icon' => 'send',     'url' => 'laporan/kiriman',   'perm' => 'permohonan.approve_mr'),   // MR & Admin
		array('key' => 'selisih',     'label' => 'Selisih Stok',       'short' => 'Selisih',    'icon' => 'warning',  'url' => 'stok/selisih',      'perm' => 'stok.verifikasi_selisih', 'badge' => 'pending_selisih'),   // TL, MR, Admin (067)
		array('key' => 'jadwal_pabrik', 'label' => 'Jadwal & Kehadiran', 'short' => 'Jadwal',   'icon' => 'calendar', 'url' => 'jadwal-pabrik',     'perm' => 'jadwal_pabrik.view'),   // semua peran (migrasi 064); Admin & MR + tab Log absensi
	),
	'Data Master' => array(
		array('key' => 'm_kota',      'label' => 'Kota',               'short' => 'Kota',       'icon' => 'map-pin',  'url' => 'master/kota',     'perm' => 'master.kota'),
		array('key' => 'm_retailer',  'label' => 'Retailer',           'short' => 'Retailer',   'icon' => 'bag',      'url' => 'master/retailer', 'perm' => 'master.kota'),
		array('key' => 'm_toko',      'label' => 'Toko',               'short' => 'Toko',       'icon' => 'store',    'url' => 'master/toko',     'perm' => 'master.toko'),
		array('key' => 'penugasan_ba', 'label' => 'Penugasan BA',      'short' => 'Penugasan',  'icon' => 'users',    'url' => 'penugasan-ba',    'perm' => 'penugasan.ba'),   // migrasi 066
		array('key' => 'm_produk',    'label' => 'Produk',             'short' => 'Produk',     'icon' => 'cube',     'url' => 'master/produk',   'perm' => 'master.produk'),
		array('key' => 'm_ba',        'label' => 'Beauty Advisor',     'short' => 'BA',         'icon' => 'users',    'url' => 'master/ba',       'perm' => 'master.ba'),
	),
	'Primaderma Center' => array(
		array('key' => 'pdc',         'label' => 'Beranda',            'short' => 'Beranda',    'icon' => 'home',     'url' => 'pdc'),   // toko, tim & Jubelio (068/069)
		array('key' => 'pdc_tugas',     'label' => 'Tugas Hari Ini',   'short' => 'Tugas',      'icon' => 'check-circle', 'url' => 'pdc/tugas', 'perm' => 'pdc.serve', 'badge' => 'pdc_followup_due'),   // 075
		array('key' => 'pdc_tanpa_nomor', 'label' => 'Pembeli tanpa nomor', 'short' => 'Tanpa nomor', 'icon' => 'phone', 'url' => 'pdc/tanpa-nomor', 'perm' => 'pdc.serve', 'badge' => 'pdc_unlinked'),   // 077
		array('key' => 'pdc_gabung', 'label' => 'Pelanggan ganda', 'short' => 'Ganda', 'icon' => 'users', 'url' => 'pdc/gabung', 'perm' => 'pdc.merge'),   // 079
		array('key' => 'pdc_analisis', 'label' => 'Analisis Kulit', 'short' => 'Analisis', 'icon' => 'sparkles', 'url' => 'pdc/analisis-kulit', 'perm' => 'pdc.linevu'),   // LineVu (082)
		array('key' => 'pdc_tester', 'label' => 'Tester', 'short' => 'Tester', 'icon' => 'beaker', 'url' => 'pdc/tester', 'perm' => 'pdc.tester', 'badge' => 'pdc_tester_due'),   // 081
		array('key' => 'pdc_live', 'label' => 'Live selling', 'short' => 'Live', 'icon' => 'play', 'url' => 'pdc/live', 'perm' => 'pdc.live'),   // 084
		array('key' => 'pdc_follow_up', 'label' => 'Follow up',        'short' => 'Follow up',  'icon' => 'send',     'url' => 'pdc/follow-up', 'perm' => 'pdc.serve'),   // WhatsApp (075)
		array('key' => 'pdc_penjualan', 'label' => 'Penjualan',        'short' => 'Penjualan',  'icon' => 'chart',    'url' => 'pdc/penjualan', 'perm' => 'pdc.sales'),   // POS Jubelio (073)
		array('key' => 'pdc_analitik', 'label' => 'Analitik',          'short' => 'Analitik',   'icon' => 'trend-up', 'url' => 'pdc/analitik', 'perm' => 'pdc.sales'),   // barang & transaksi (23 Des 2026)
		array('key' => 'pdc_pengaturan', 'label' => 'Pengaturan',      'short' => 'Pengaturan', 'icon' => 'adjust',   'url' => 'pdc/pengaturan', 'perm' => 'pdc.settings'),   // Template WA, aturan, produk, sinkronisasi (075/090)
	),
	'Data Bersama' => array(
		array('key' => 'customer',    'label' => 'Data Customer',      'short' => 'Customer',   'icon' => 'user',     'url' => 'customer',          'perm' => 'customer.view'),   // buku bersama (071); + Pelanggan PDC (16 Des 2026)
	),
	'Akun & Akses' => array(
		array('key' => 'pengguna',    'label' => 'Pengguna & Role',    'short' => 'Pengguna',   'icon' => 'user',     'url' => 'pengguna',   'perm' => 'akses.users'),
		array('key' => 'permission',  'label' => 'Permission',         'short' => 'Akses',      'icon' => 'key',      'url' => 'permission', 'perm' => 'akses.permission'),
		array('key' => 'log_ekspor',  'label' => 'Log Ekspor',         'short' => 'Log Ekspor', 'icon' => 'download', 'url' => 'pengguna/log_ekspor', 'perm' => 'akses.users'),
		array('key' => 'pengaturan',  'label' => 'Pengaturan',         'short' => 'Pengaturan', 'icon' => 'adjust',   'url' => 'pengaturan', 'perm' => 'akses.users'),
	),
);

/** Unit kerja pemilik grup (Work_unit); grup yang tidak disebut tampil di semua unit */
$config['group_units'] = array(
	'Utama'             => Work_unit::RETAIL,
	'Riwayat & Laporan' => Work_unit::RETAIL,
	'Data Master'       => Work_unit::RETAIL,
	'Primaderma Center' => Work_unit::PDC,
);
