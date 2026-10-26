<?php

defined('BASEPATH') OR exit('No direct script access allowed');

$config['roles'] = array(
	'ba'             => array('id' => 1, 'nama_role' => 'Beauty Advisor', 'deskripsi' => 'Menjalankan kunjungan harian dan mengisi LogBook customer'),
	'tl'             => array('id' => 2, 'nama_role' => 'Team Leader', 'deskripsi' => 'Mengatur jadwal tim dan memantau kinerja BA di wilayahnya'),
	'admin'          => array('id' => 3, 'nama_role' => 'Admin', 'deskripsi' => 'Mengelola data master, akun, dan permission'),
	'admin_wilayah'  => array('id' => 4, 'nama_role' => 'Admin Wilayah', 'deskripsi' => 'Barang masuk & stok opname Produk Jual dan validasi surat permohonan produk jual di provinsinya'),
	'manager_retail' => array('id' => 5, 'nama_role' => 'Manager Retail', 'deskripsi' => 'Memvalidasi surat permohonan, memantau kunjungan TL & BA di kota tanpa TL, dan mengelola kota, retailer, toko'),
);

$config['permissions'] = array(
	array('kode_fitur' => 'kunjungan.today',     'nama_fitur' => 'Lihat & jalankan kunjungan hari ini', 'modul' => 'Kunjungan'),
	array('kode_fitur' => 'logbook.create',      'nama_fitur' => 'Input LogBook customer',              'modul' => 'LogBook'),
	array('kode_fitur' => 'logbook.view_own',    'nama_fitur' => 'Lihat LogBook milik sendiri',         'modul' => 'LogBook'),
	array('kode_fitur' => 'logbook.view_all',    'nama_fitur' => 'Lihat LogBook seluruh tim',           'modul' => 'LogBook'),
	array('kode_fitur' => 'stok.view',           'nama_fitur' => 'Lihat stok toko & kondisi tester',    'modul' => 'Stok'),
	array('kode_fitur' => 'stok.manage',         'nama_fitur' => 'Tambah stok & stok opname Produk Jual', 'modul' => 'Stok'),
	array('kode_fitur' => 'stok.kondisi_tester', 'nama_fitur' => 'Catat kondisi tester (BA: toko jadwal hari ini)', 'modul' => 'Stok'),
	array('kode_fitur' => 'jadwal.view',         'nama_fitur' => 'Lihat jadwal tim',                    'modul' => 'Jadwal'),
	array('kode_fitur' => 'jadwal.manage',       'nama_fitur' => 'Buat jadwal manual & rotasi',         'modul' => 'Jadwal'),
	array('kode_fitur' => 'jadwal.holiday',      'nama_fitur' => 'Atur hari libur',                     'modul' => 'Jadwal'),
	array('kode_fitur' => 'target.manage',       'nama_fitur' => 'Atur target / KPI toko & BA',         'modul' => 'Target'),
	array('kode_fitur' => 'target.view_own',     'nama_fitur' => 'Lihat target & pencapaian sendiri',   'modul' => 'Target'),
	array('kode_fitur' => 'performa.view',       'nama_fitur' => 'Lihat performa Beauty Advisor',       'modul' => 'Laporan'),
	array('kode_fitur' => 'laporan.kunjungan',   'nama_fitur' => 'Riwayat kunjungan',                   'modul' => 'Laporan'),
	array('kode_fitur' => 'laporan.penjualan',   'nama_fitur' => 'Laporan penjualan & sample',          'modul' => 'Laporan'),
	array('kode_fitur' => 'laporan.export',      'nama_fitur' => 'Ekspor laporan (Excel)',          'modul' => 'Laporan'),
	array('kode_fitur' => 'permohonan.create',   'nama_fitur' => 'Buat surat permohonan produk',        'modul' => 'Permohonan'),
	array('kode_fitur' => 'permohonan.approve',  'nama_fitur' => 'Validasi surat permohonan — tahap Team Leader', 'modul' => 'Permohonan'),
	array('kode_fitur' => 'permohonan.approve_mr', 'nama_fitur' => 'Validasi surat permohonan — tahap Manager Retail', 'modul' => 'Permohonan'),
	array('kode_fitur' => 'permohonan.approve_aw', 'nama_fitur' => 'Validasi surat permohonan produk jual — tahap Admin Wilayah', 'modul' => 'Permohonan'),
	array('kode_fitur' => 'master.kota',         'nama_fitur' => 'Kelola kota & retailer',              'modul' => 'Data Master'),
	array('kode_fitur' => 'master.toko',         'nama_fitur' => 'Kelola toko',                         'modul' => 'Data Master'),
	array('kode_fitur' => 'master.produk',       'nama_fitur' => 'Kelola produk & stok',                'modul' => 'Data Master'),
	array('kode_fitur' => 'master.ba',           'nama_fitur' => 'Kelola Beauty Advisor',               'modul' => 'Data Master'),
	array('kode_fitur' => 'akses.users',         'nama_fitur' => 'Kelola pengguna & role',              'modul' => 'Akun & Akses'),
	array('kode_fitur' => 'akses.permission',    'nama_fitur' => 'Atur permission',                     'modul' => 'Akun & Akses'),
	array('kode_fitur' => 'kunjungan_tl.record', 'nama_fitur' => 'Catat kunjungan Team Leader ke toko', 'modul' => 'Kunjungan'),
	array('kode_fitur' => 'kunjungan_tl.view',   'nama_fitur' => 'Pantau kunjungan Team Leader',       'modul' => 'Laporan'),
	array('kode_fitur' => 'analisis_kulit.import', 'nama_fitur' => 'Impor laporan analisis kulit (LineVu)', 'modul' => 'Analisis Kulit'),
	array('kode_fitur' => 'analisis_kulit.view_all', 'nama_fitur' => 'Lihat semua hasil analisis kulit', 'modul' => 'Analisis Kulit'),
	array('kode_fitur' => 'analisis_kulit.delete', 'nama_fitur' => 'Hapus hasil analisis kulit', 'modul' => 'Analisis Kulit'),
);

$config['role_permissions'] = array(
	'ba'    => array('kunjungan.today', 'logbook.create', 'logbook.view_own', 'stok.view', 'stok.kondisi_tester', 'target.view_own', 'laporan.kunjungan', 'permohonan.create', 'analisis_kulit.import'),
	'tl'    => array('logbook.view_all', 'stok.view', 'jadwal.view', 'jadwal.manage', 'jadwal.holiday', 'target.manage',
	                 'performa.view', 'laporan.kunjungan', 'laporan.penjualan', 'laporan.export', 'master.produk', 'permohonan.approve', 'kunjungan_tl.record'),
	'admin' => array_values(array_diff(array_column($config['permissions'], 'kode_fitur'),
		array('kunjungan.today', 'logbook.create', 'logbook.view_own', 'target.view_own', 'permohonan.create', 'stok.manage', 'kunjungan_tl.record'))),
	'admin_wilayah' => array('stok.view', 'stok.manage', 'permohonan.approve_aw'),
	// Manager Retail: memantau TL; memantau BA hanya di kota tanpa TL (cakupan otomatis, MY_Controller::$ba_monitoring)
	'manager_retail' => array('permohonan.approve_mr', 'kunjungan_tl.view', 'master.kota', 'master.toko', 'jadwal.view', 'jadwal.manage',
	                          'jadwal.holiday', 'target.manage', 'performa.view', 'logbook.view_all', 'laporan.kunjungan'),
);
