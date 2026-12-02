<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/*
 * Konfigurasi per server (dibaca application/config/config.php). Salin menjadi app.local.php di folder yang sama lalu isi.
 * Tidak masuk git & paket update. Laptop (mode development dari localhost / *.test) boleh tanpa file ini.
 */
$app_local = array(
	// WAJIB di server: domain situs yang sah, tanpa https:// dan tanpa garis miring. Domain pertama = utama.
	'hosts' => array('contoh-domain.com', 'www.contoh-domain.com'),
	// Kunci library Encryption CodeIgniter (saat ini belum dipakai; boleh dibiarkan kosong). Bila diisi: 32 karakter acak.
	'encryption_key' => '',
	// API data pabrik (United Farmatic) untuk sinkron toko, karyawan, absensi, jadwal (libraries/Ufi_api.php, cron per jam).
	// Kosongkan token bila vendor belum mewajibkannya. Jangan pernah menulis token asli di file contoh ini.
	'ufi_api' => array(
		'base_url'      => 'https://ufiapi.unitedfarmatic.com/api/ba-modules-report/',
		'token'         => '',   // header BZ-TOKEN
		'session_token' => '',   // header sessionToken
	),
);
