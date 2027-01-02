<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/*
 * Sidebar per unit kerja (core/Work_unit.php; redesign sidebar 24 Des 2026). Tiap unit = daftar bagian:
 *   heading — judul bagian (huruf kapital kecil di sidebar, ikut jejak navigasi); tanpa heading = tanpa judul
 *   fold    — bagian terlipat (Data Master, Akun & Akses): baris berikon + panah, isi tampil saat dibuka / flyout di sidebar ciut
 *   bottom  — ditaruh di kaki sidebar
 * Item tampil bila akun memegang salah satu 'perm' (tanpa perm = semua) dan tidak memegang 'hide'. Item dengan 'children' (Analitik) membuka submenu;
 * anak aktif = pola 'match' terpanjang yang cocok dengan URL. Item yang ada di kedua unit (Data Customer, Akun & Akses) = halaman
 * umum: unitnya mengikuti unit terakhir akun.
 */
/*
 * Submenu Analitik = tab halaman Analitik (views/analitik/_tabs.php), satu daftar untuk kedua unit (Analitik gabungan PR 8A):
 * tab bersama berawalan unit ($base), lalu tab khusus unit ($own). 'tab' = kunci tab di halaman, $perm = izin tab bersama unit itu
 * ($own_perm: izin khusus satu tab, mis. Profil kulit = pdc.sales; $fu_match: alamat lain yang menandai Follow up & kampanye).
 */
$analitik = function ($base, $perm, array $own, array $fu_match = array()) {
	$tab = function ($label, $url, array $match, $key, $icon, $own_perm = NULL) use ($base, $perm) {
		return array('label' => $label, 'url' => $base.$url, 'match' => array_map(function ($m) use ($base) { return $base.$m; }, $match),
			'perm' => $own_perm ?: $perm, 'tab' => $key, 'icon' => $icon);
	};
	return array_merge(array(
		$tab('Laporan', '/laporan', array('/laporan'), 'laporan', 'chart'),
		$tab('Produk', '/laporan/produk', array('/laporan/produk', '', '/produk', '/barang'), 'produk', 'cube'),
		$tab('Waktu', '/laporan/waktu', array('/laporan/waktu'), 'waktu', 'clock'),
		$tab('Pelanggan', '/laporan/pelanggan', array('/laporan/pelanggan', '/pelanggan'), 'pelanggan', 'users'),
		$tab('Toko & tim', '/laporan/tim', array('/laporan/tim', '/toko'), 'tim', 'store'),
		$tab('Follow up & kampanye', '/laporan/follow-up', array_merge(array('/laporan/follow-up', '/kampanye'), $fu_match), 'follow-up', 'send'),
		$tab('Profil kulit', '/laporan/kulit', array('/laporan/kulit'), 'kulit', 'sparkles', 'pdc.sales'),   // data PDC (LineVu)
	), $own);
};
$customer = array('key' => 'customer', 'label' => 'Data Customer', 'short' => 'Customer', 'icon' => 'user', 'url' => 'customer',
	'perm' => 'customer.view');   // buku bersama (071); + Pelanggan PDC (16 Des 2026)
$account  = array(
	array('key' => 'pengguna',   'label' => 'Pengguna & Role', 'short' => 'Pengguna',   'icon' => 'user',     'url' => 'pengguna',   'perm' => 'akses.users'),
	array('key' => 'permission', 'label' => 'Permission',      'short' => 'Akses',      'icon' => 'key',      'url' => 'permission', 'perm' => 'akses.permission'),
	array('key' => 'log_ekspor', 'label' => 'Log Ekspor',      'short' => 'Log Ekspor', 'icon' => 'download', 'url' => 'pengguna/log_ekspor', 'perm' => 'akses.users'),
);
$settings = array('key' => 'pengaturan', 'label' => 'Pengaturan', 'short' => 'Pengaturan', 'icon' => 'adjust', 'url' => 'pengaturan',
	'perm' => 'akses.users');   // kartu Umum: SMTP, sinkron pabrik, tugas harian (di unit PDC: bagian Umum Pengaturan PDC)

$config['units'] = array(
	Work_unit::RETAIL => array(
		array('items' => array(
			array('key' => 'dashboard', 'label' => 'Dashboard', 'short' => 'Beranda', 'icon' => 'home', 'url' => 'dashboard',
				'hide' => 'analitik.eksekutif'),   // Direktur & Manager PE: hanya Analitik (119)
		)),
		array('heading' => 'Tim Lapangan', 'items' => array(
			array('key' => 'kunjungan_tl', 'label' => 'Kunjungan Toko', 'short' => 'Kunjungan', 'icon' => 'map-pin', 'url' => 'kunjungan-tl',
				'perm' => 'kunjungan_tl.record'),
			array('key' => 'pantau_tl', 'label' => 'Kunjungan TL', 'short' => 'Kunj. TL', 'icon' => 'map-pin', 'url' => 'kunjungan-tl/pantau',
				'perm' => 'kunjungan_tl.view'),
			array('key' => 'jadwal_pabrik', 'label' => 'Jadwal & Kehadiran', 'short' => 'Jadwal', 'icon' => 'calendar', 'url' => 'jadwal-pabrik',
				'perm' => 'jadwal_pabrik.view'),   // semua peran (064); Admin & MR + tab Log absensi
		)),
		array('heading' => 'Pelanggan', 'items' => array(
			$customer,
			array('key' => 'logbook_add', 'label' => 'Input LogBook', 'short' => 'LogBook', 'icon' => 'plus', 'url' => 'logbook/tambah',
				'perm' => 'logbook.create'),
			array('key' => 'logbook', 'label' => 'Riwayat LogBook', 'short' => 'Riwayat', 'icon' => 'book', 'url' => 'logbook',
				'perm' => array('logbook.view_own', 'logbook.view_all')),
			array('key' => 'follow_up', 'label' => 'Follow up WA', 'short' => 'Follow up', 'icon' => 'send', 'url' => 'follow-up',
				'perm' => 'followup.manage', 'badge' => 'retail_followup_due'),   // BA (094)
			array('key' => 'follow_up_pantau', 'label' => 'Follow up', 'short' => 'Follow up', 'icon' => 'send', 'url' => 'follow-up/pantau',
				'perm' => 'followup.view_all', 'badge' => 'retail_followup_handover'),   // TL, MR, Admin (098)
			array('key' => 'analisis_kulit', 'label' => 'Analisis Kulit', 'short' => 'Analisis', 'icon' => 'sparkles', 'url' => 'analisis-kulit',
				'perm' => 'markvu.view'),   // Mark-Vu (102); arsip LineVu lama di analisis-kulit/arsip (Admin)
		)),
		array('heading' => 'Produk & Stok', 'items' => array(
			array('key' => 'permohonan', 'label' => 'Permohonan Produk', 'short' => 'Permohonan', 'icon' => 'document', 'url' => 'permohonan',
				'perm' => Permission_model::REQUEST_ACCESS, 'badge' => 'pending_requests'),
			array('key' => 'stok', 'label' => 'Stok Toko', 'short' => 'Stok', 'icon' => 'beaker', 'url' => 'stok', 'perm' => 'stok.view'),
			array('key' => 'stok_tl', 'label' => 'Stok TL', 'short' => 'Stok TL', 'icon' => 'cube', 'url' => 'stok-tl', 'perm' => 'stok_tl.view'),   // 124
			array('key' => 'kiriman_tl', 'label' => 'Kiriman TL', 'short' => 'Kiriman', 'icon' => 'truck', 'url' => 'stok-tl/kiriman', 'perm' => 'stok_tl.view'),   // 125
			array('key' => 'selisih', 'label' => 'Selisih Stok', 'short' => 'Selisih', 'icon' => 'warning', 'url' => 'stok/selisih',
				'perm' => 'stok.verifikasi_selisih', 'badge' => 'pending_selisih'),   // MR, Admin (067; TL dicabut 108)
			array('key' => 'kiriman', 'label' => 'Laporan Kiriman', 'short' => 'Kiriman', 'icon' => 'send', 'url' => 'laporan/kiriman',
				'perm' => 'permohonan.approve_mr'),   // MR & Admin
		)),
		array('heading' => 'Kinerja', 'items' => array(
			array('key' => 'penjualan', 'label' => 'Laporan Penjualan', 'short' => 'Penjualan', 'icon' => 'chart', 'url' => 'laporan/penjualan',
				'perm' => 'laporan.penjualan'),
			array('key' => 'performa', 'label' => 'Performa BA', 'short' => 'Performa', 'icon' => 'users', 'url' => 'performa',
				'perm' => 'performa.view'),
			array('key' => 'target', 'label' => 'Target & KPI', 'short' => 'Target', 'icon' => 'trend-up', 'url' => 'target',
				'perm' => 'target.manage'),
			array('key' => 'analitik', 'label' => 'Analitik', 'short' => 'Analitik', 'icon' => 'chart-pie', 'url' => 'analitik/laporan',
				'perm' => array('performa.view', 'analitik.retail'), 'children' => $analitik('analitik', 'performa.view', array(   // tanpa performa.view (eksekutif): tanpa submenu
					array('label' => 'Sample & tester', 'url' => 'analitik/sample', 'match' => array('analitik/sample'), 'perm' => 'performa.view',
						'tab' => 'sample', 'icon' => 'beaker'),
					array('label' => 'Stok', 'url' => 'analitik/stok', 'match' => array('analitik/stok'), 'perm' => 'performa.view',
						'tab' => 'stok', 'icon' => 'database'),
				), array('/follow-up'))),   // /analitik/follow-up/buat (Ajak kembali) menandai Follow up & kampanye
		)),
		array('heading' => 'Data Master', 'icon' => 'database', 'fold' => TRUE, 'bottom' => TRUE, 'items' => array(
			array('key' => 'm_kota', 'label' => 'Kota', 'short' => 'Kota', 'icon' => 'map-pin', 'url' => 'master/kota', 'perm' => 'master.kota'),
			array('key' => 'm_retailer', 'label' => 'Retailer', 'short' => 'Retailer', 'icon' => 'bag', 'url' => 'master/retailer',
				'perm' => 'master.kota'),
			array('key' => 'm_toko', 'label' => 'Toko', 'short' => 'Toko', 'icon' => 'store', 'url' => 'master/toko', 'perm' => 'master.toko'),
			array('key' => 'penugasan_ba', 'label' => 'Penugasan BA', 'short' => 'Penugasan', 'icon' => 'users', 'url' => 'penugasan-ba',
				'perm' => 'penugasan.ba'),   // 066
			array('key' => 'm_produk', 'label' => 'Produk', 'short' => 'Produk', 'icon' => 'cube', 'url' => 'master/produk', 'perm' => 'master.produk'),
			array('key' => 'm_ba', 'label' => 'Beauty Advisor', 'short' => 'BA', 'icon' => 'users', 'url' => 'master/ba', 'perm' => 'master.ba'),
		)),
		array('heading' => 'Akun & Akses', 'icon' => 'shield', 'fold' => TRUE, 'bottom' => TRUE, 'items' => $account),
		array('bottom' => TRUE, 'items' => array($settings)),
	),
	Work_unit::PDC => array(
		array('items' => array(
			array('key' => 'pdc', 'label' => 'Beranda', 'short' => 'Beranda', 'icon' => 'home', 'url' => 'pdc'),   // ringkasan, toko & tim (068/069)
			array('key' => 'pdc_tugas', 'label' => 'Tugas Hari Ini', 'short' => 'Tugas', 'icon' => 'check-circle', 'url' => 'pdc/tugas',
				'perm' => 'pdc.serve', 'badge' => 'pdc_followup_due'),   // 075
		)),
		array('heading' => 'Pelanggan', 'items' => array(
			$customer,
			array('key' => 'pdc_follow_up', 'label' => 'Follow up', 'short' => 'Follow up', 'icon' => 'send', 'url' => 'pdc/follow-up',
				'perm' => 'pdc.serve'),   // WhatsApp (075)
			array('key' => 'pdc_analisis', 'label' => 'Analisis Kulit', 'short' => 'Analisis', 'icon' => 'sparkles', 'url' => 'pdc/analisis-kulit',
				'perm' => 'pdc.linevu'),   // LineVu (082)
			array('key' => 'pdc_online', 'label' => 'Pembeli Online', 'short' => 'Online', 'icon' => 'bag', 'url' => 'pdc/online',
				'perm' => 'pdc.online'),   // Shopee & Tokopedia dari Jubelio (110)
		)),
		array('heading' => 'Rapikan Data', 'items' => array(
			array('key' => 'pdc_tanpa_nomor', 'label' => 'Pembeli tanpa nomor', 'short' => 'Tanpa nomor', 'icon' => 'phone', 'url' => 'pdc/tanpa-nomor',
				'perm' => 'pdc.serve', 'badge' => 'pdc_unlinked'),   // 077
			array('key' => 'pdc_gabung', 'label' => 'Pelanggan ganda', 'short' => 'Ganda', 'icon' => 'users', 'url' => 'pdc/gabung',
				'perm' => 'pdc.merge'),   // 079
		)),
		array('heading' => 'Penjualan', 'items' => array(
			array('key' => 'pdc_penjualan', 'label' => 'Penjualan', 'short' => 'Penjualan', 'icon' => 'chart', 'url' => 'pdc/penjualan',
				'perm' => 'pdc.sales'),   // POS Jubelio (073)
			array('key' => 'pdc_live', 'label' => 'Live selling', 'short' => 'Live', 'icon' => 'play', 'url' => 'pdc/live', 'perm' => 'pdc.live'),   // 084
			array('key' => 'pdc_tester', 'label' => 'Tester', 'short' => 'Tester', 'icon' => 'beaker', 'url' => 'pdc/tester', 'perm' => 'pdc.tester',
				'badge' => 'pdc_tester_due'),   // 081
		)),
		array('items' => array(
			array('key' => 'pdc_analitik', 'label' => 'Analitik', 'short' => 'Analitik', 'icon' => 'trend-up', 'url' => 'pdc/analitik/laporan',
				'perm' => 'pdc.sales', 'children' => $analitik('pdc/analitik', array('analitik.pdc', 'analitik.online'), array(
					array('label' => 'Transaksi', 'url' => 'pdc/analitik/transaksi', 'match' => array('pdc/analitik/transaksi', 'pdc/analitik/follow-up'),
						'tab' => 'transaksi', 'icon' => 'bag'),
					array('label' => 'Siklus & paket', 'url' => 'pdc/analitik/laporan/siklus', 'match' => array('pdc/analitik/laporan/siklus'),
						'perm' => 'pdc.online', 'tab' => 'siklus', 'icon' => 'refresh'),   // Pola produk Online (PR 7B)
				))),
		)),
		array('heading' => 'Akun & Akses', 'icon' => 'shield', 'fold' => TRUE, 'bottom' => TRUE, 'items' => $account),
		array('bottom' => TRUE, 'items' => array(
			array('key' => 'pdc_pengaturan', 'label' => 'Pengaturan', 'short' => 'Pengaturan', 'icon' => 'adjust', 'url' => 'pdc/pengaturan',
				'perm' => 'pdc.settings'),   // kartu Produk, Sinkronisasi Jubelio, Toko & Tim; Template WA & Aturan di Follow up
		)),
	),
);
