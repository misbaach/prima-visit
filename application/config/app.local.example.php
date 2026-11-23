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
);
