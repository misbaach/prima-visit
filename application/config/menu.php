<?php

defined('BASEPATH') OR exit('No direct script access allowed');

$config['groups'] = array(
	'Utama' => array(
		array('key' => 'dashboard',   'label' => 'Dashboard',          'short' => 'Beranda',    'icon' => 'home',     'url' => 'dashboard'),
		array('key' => 'kunjungan_tl', 'label' => 'Kunjungan Toko',    'short' => 'Kunjungan',  'icon' => 'map-pin',  'url' => 'kunjungan-tl',   'perm' => 'kunjungan_tl.record'),
		array('key' => 'logbook_add', 'label' => 'Input LogBook',      'short' => 'LogBook',    'icon' => 'plus',     'url' => 'logbook/tambah', 'perm' => 'logbook.create'),
		array('key' => 'stok',        'label' => 'Stok Toko',          'short' => 'Stok',       'icon' => 'beaker',   'url' => 'stok',           'perm' => 'stok.view'),
		array('key' => 'analisis_kulit', 'label' => 'Analisis Kulit',    'short' => 'Analisis',   'icon' => 'sparkles', 'url' => 'analisis-kulit',  'perm' => 'analisis_kulit.view_all'),   // arsip: Admin membaca data lama
		array('key' => 'permohonan',  'label' => 'Permohonan Produk',  'short' => 'Permohonan', 'icon' => 'document', 'url' => 'permohonan',     'perm' => Permission_model::REQUEST_ACCESS, 'badge' => 'pending_requests'),
	),
	'Riwayat & Laporan' => array(
		array('key' => 'pantau_tl',   'label' => 'Kunjungan TL',       'short' => 'Kunj. TL',   'icon' => 'map-pin',  'url' => 'kunjungan-tl/pantau', 'perm' => 'kunjungan_tl.view'),
		array('key' => 'performa',    'label' => 'Performa BA',        'short' => 'Performa',   'icon' => 'users',    'url' => 'performa',          'perm' => 'performa.view'),
		array('key' => 'customer',    'label' => 'Data Customer',      'short' => 'Customer',   'icon' => 'user',     'url' => 'customer',          'perm' => 'customer.view'),
		array('key' => 'logbook',     'label' => 'Riwayat LogBook',    'short' => 'Riwayat',    'icon' => 'book',     'url' => 'logbook',           'perm' => array('logbook.view_own', 'logbook.view_all')),
		array('key' => 'target',      'label' => 'Target & KPI',       'short' => 'Target',     'icon' => 'trend-up', 'url' => 'target',            'perm' => 'target.manage'),
		array('key' => 'penjualan',   'label' => 'Laporan Penjualan',  'short' => 'Penjualan',  'icon' => 'chart',    'url' => 'laporan/penjualan', 'perm' => 'laporan.penjualan'),
		array('key' => 'kiriman',     'label' => 'Laporan Kiriman',    'short' => 'Kiriman',    'icon' => 'send',     'url' => 'laporan/kiriman',   'perm' => 'permohonan.approve_mr'),   // MR & Admin
		array('key' => 'absensi_pabrik', 'label' => 'Absensi Pabrik',  'short' => 'Absensi',    'icon' => 'clock',    'url' => 'absensi-pabrik',    'perm' => 'absensi_pabrik.view'),   // MR & Admin (migrasi 063)
	),
	'Data Master' => array(
		array('key' => 'm_kota',      'label' => 'Kota',               'short' => 'Kota',       'icon' => 'map-pin',  'url' => 'master/kota',     'perm' => 'master.kota'),
		array('key' => 'm_retailer',  'label' => 'Retailer',           'short' => 'Retailer',   'icon' => 'bag',      'url' => 'master/retailer', 'perm' => 'master.kota'),
		array('key' => 'm_toko',      'label' => 'Toko',               'short' => 'Toko',       'icon' => 'store',    'url' => 'master/toko',     'perm' => 'master.toko'),
		array('key' => 'm_produk',    'label' => 'Produk',             'short' => 'Produk',     'icon' => 'cube',     'url' => 'master/produk',   'perm' => 'master.produk'),
		array('key' => 'm_ba',        'label' => 'Beauty Advisor',     'short' => 'BA',         'icon' => 'users',    'url' => 'master/ba',       'perm' => 'master.ba'),
	),
	'Akun & Akses' => array(
		array('key' => 'pengguna',    'label' => 'Pengguna & Role',    'short' => 'Pengguna',   'icon' => 'user',     'url' => 'pengguna',   'perm' => 'akses.users'),
		array('key' => 'permission',  'label' => 'Permission',         'short' => 'Akses',      'icon' => 'key',      'url' => 'permission', 'perm' => 'akses.permission'),
		array('key' => 'log_ekspor',  'label' => 'Log Ekspor',         'short' => 'Log Ekspor', 'icon' => 'download', 'url' => 'pengguna/log_ekspor', 'perm' => 'akses.users'),
		array('key' => 'pengaturan',  'label' => 'Pengaturan',         'short' => 'Pengaturan', 'icon' => 'adjust',   'url' => 'pengaturan', 'perm' => 'akses.users'),
	),
);
