<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/*
 * Akun Jubelio untuk sinkron penjualan POS Primaderma Center (dibaca application/config/jubelio.php).
 * Salin menjadi jubelio.local.php di folder yang sama, lalu isi email & kata sandi akun Jubelio Anda.
 * jubelio.local.php TIDAK masuk git & paket update — di server unggah/ketik sendiri lewat File Manager cPanel.
 * Jangan pernah menulis kata sandi asli di file contoh ini, dan jangan mengirimkannya lewat chat.
 */
$jubelio_local = array(
	'email'    => 'email-akun-jubelio@contoh.com',
	'password' => 'ISI-KATA-SANDI-JUBELIO',
	// Opsional — biarkan bila tidak perlu diubah:
	// 'mulai' => '2025-07-01',      // tanggal awal riwayat yang ditarik (awal memakai Jubelio)
	// 'kanal' => 'JUBELIO-POS',     // nama kanal/toko Jubelio untuk kasir Primaderma Center
	// 'online_batas' => 300,        // pesanan online (Shopee & Tokopedia) yang detailnya dibaca per jalan Cron (migrasi 110)
);
