<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/*
 * CONTOH — salin menjadi email.local.php (folder yang sama), isi, lalu unggah ke server lewat File Manager cPanel.
 * email.local.php berisi kata sandi: jangan dimasukkan ke git, jangan dibagikan, jangan ikut paket update.
 *
 * Akun email cPanel (Email → Email Accounts → … → Connect Devices): server keluar biasanya mail.<domain>,
 * port 465 dengan SSL (atau 587 dengan TLS). Alamat pengirim (mail_from) HARUS sama dengan akun SMTP-nya,
 * dan domainnya harus lolos SPF & DKIM (cPanel → Email → Email Deliverability).
 * Setelah diunggah: Pengaturan → "Kirim email uji" untuk memastikan.
 */
$email_local = array(
	'smtp_host'      => 'mail.ufienterprise.com',
	'smtp_port'      => 465,
	'smtp_crypto'    => 'ssl',
	'smtp_user'      => 'produk@ufienterprise.com',
	'smtp_pass'      => 'ISI-KATA-SANDI-AKUN-EMAIL',
	'mail_from'      => 'produk@ufienterprise.com',
	'mail_from_name' => 'Primaderma · Produk',
);
