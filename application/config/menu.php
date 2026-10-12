<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/*
| Menu navigasi per kelompok. Item tampil bila pengguna punya salah satu 'perm' (tanpa 'perm' = semua pengguna).
| 'short' = label 2 baris di rail tablet & bottom nav ponsel. 'badge' = nama sumber angka badge (lihat MY_Controller::_menu_badge).
*/
$config['groups'] = array(
	'Utama' => array(
		array('key' => 'dashboard',   'label' => 'Dashboard',          'short' => 'Beranda',    'icon' => 'home',     'url' => 'dashboard'),
		array('key' => 'kunjungan',   'label' => 'Kunjungan Hari Ini', 'short' => 'Kunjungan',  'icon' => 'store',    'url' => 'kunjungan',      'perm' => 'kunjungan.today'),
		array('key' => 'logbook_add', 'label' => 'Input LogBook',      'short' => 'LogBook',    'icon' => 'plus',     'url' => 'logbook/tambah', 'perm' => 'logbook.create'),
		array('key' => 'jadwal',      'label' => 'Jadwal Tim',         'short' => 'Jadwal',     'icon' => 'calendar', 'url' => 'jadwal',         'perm' => 'jadwal.view'),
		array('key' => 'stok',        'label' => 'Stok Toko',          'short' => 'Stok',       'icon' => 'beaker',   'url' => 'stok',           'perm' => 'stok.view'),
		array('key' => 'permohonan',  'label' => 'Permohonan Produk',  'short' => 'Permohonan', 'icon' => 'document', 'url' => 'permohonan',     'perm' => Permission_model::REQUEST_ACCESS, 'badge' => 'pending_requests'),
	),
	'Riwayat & Laporan' => array(
		array('key' => 'performa',    'label' => 'Performa BA',        'short' => 'Performa',   'icon' => 'users',    'url' => 'performa',          'perm' => 'performa.view'),
		array('key' => 'logbook',     'label' => 'Riwayat LogBook',    'short' => 'Riwayat',    'icon' => 'book',     'url' => 'logbook',           'perm' => array('logbook.view_own', 'logbook.view_all')),
		array('key' => 'r_kunjungan', 'label' => 'Riwayat Kunjungan',  'short' => 'Kunjungan',  'icon' => 'clock',    'url' => 'riwayat/kunjungan', 'perm' => 'laporan.kunjungan'),
		array('key' => 'target',      'label' => 'Target & KPI',       'short' => 'Target',     'icon' => 'trend-up', 'url' => 'target',            'perm' => 'target.manage'),
		array('key' => 'penjualan',   'label' => 'Laporan Penjualan',  'short' => 'Penjualan',  'icon' => 'chart',    'url' => 'laporan/penjualan', 'perm' => 'laporan.penjualan'),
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
	),
);
