<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/*
 * Sinkron penjualan POS Primaderma Center dari Jubelio (migrasi 069, libraries/Jubelio_api.php, Cron per jam).
 * Akun Jubelio di application/config/jubelio.local.php (TIDAK masuk git & paket update; contoh: jubelio.local.example.php).
 * PF_JUBELIO_LOCAL (path file) menggantikan lokasi itu dan PF_JUBELIO_BASE menimpa base_url — dipakai uji otomatis
 * (tools/tests/run.sh: berkas tiruan file://…) agar tidak pernah membaca akun atau memanggil API sungguhan.
 */
$jubelio_local = array();
$jubelio_file  = getenv('PF_JUBELIO_LOCAL') ?: __DIR__.'/jubelio.local.php';
if (is_file($jubelio_file)) include $jubelio_file;   // mengisi $jubelio_local

$config['jubelio'] = array_merge(array(
	'base_url' => 'https://api2.jubelio.com/',
	'email'    => '',
	'password' => '',
	'mulai'    => '2025-07-01',    // awal riwayat yang ditarik bertahap (awal memakai Jubelio)
	'kanal'    => 'JUBELIO-POS',   // kanal kasir Primaderma Center (sinkron POS)
	// Pembeli Online (migrasi 110, keputusan 25 Des 2026): store_name Jubelio → platform. Toko lain (INTERNAL, JUBELIO STORE, toko
	// marketplace yang belum disetujui) tidak ditarik. Dua toko Tokopedia memakai ID pembeli yang sama jenisnya → satu platform.
	'kanal_online' => array(
		'SHOPEE - Primaderma Official Store' => 'shopee',
		'Shop | Tokopedia - Primaderma'      => 'tokopedia',
		'TOKOPEDIA - Primaderma (TTS)'       => 'tokopedia',
	),
	'mulai_online' => '2025-07-01',   // awal riwayat pesanan online (toko terhubung ke Jubelio akhir Jul 2025)
), $jubelio_local);
if (getenv('PF_JUBELIO_BASE')) $config['jubelio']['base_url'] = getenv('PF_JUBELIO_BASE');
unset($jubelio_local, $jubelio_file);
