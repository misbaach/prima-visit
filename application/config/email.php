<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/*
 * Pengiriman email surat permohonan (Request_letter). Sumber pengaturan, berurutan:
 *   1. environment variable SMTP_HOST, SMTP_PORT, SMTP_USER, SMTP_PASS, SMTP_CRYPTO, MAIL_FROM, MAIL_FROM_NAME
 *   2. application/config/email.local.php (TIDAK masuk git & paket update — unggah sendiri lewat File Manager cPanel;
 *      contoh isi: email.local.example.php) — dipakai untuk kolom yang tidak diisi environment variable.
 *      PF_EMAIL_LOCAL (path file) menggantikan lokasi itu — dipakai uji otomatis (tools/tests/run.sh) agar tidak pernah
 *      membaca akun SMTP sungguhan milik laptop.
 * Tanpa SMTP_HOST, email tidak dikirim melainkan disimpan sebagai .eml di application/cache/outbox/ (status "Disimpan").
 */
$email_env = array('smtp_host' => 'SMTP_HOST', 'smtp_port' => 'SMTP_PORT', 'smtp_user' => 'SMTP_USER', 'smtp_pass' => 'SMTP_PASS',
	'smtp_crypto' => 'SMTP_CRYPTO', 'mail_from' => 'MAIL_FROM', 'mail_from_name' => 'MAIL_FROM_NAME');
$email_local = array();
$email_file = getenv('PF_EMAIL_LOCAL') ?: __DIR__.'/email.local.php';
if (is_file($email_file)) include $email_file;   // mengisi $email_local
$email_value = function ($key, $default) use ($email_env, $email_local) {
	$env = getenv($email_env[$key]);
	if ($env !== FALSE && $env !== '') return $env;
	return isset($email_local[$key]) ? $email_local[$key] : $default;   // nilai yang ditulis selalu dipakai (mis. smtp_crypto '' = tanpa enkripsi)
};

$config['smtp_host']    = (string) $email_value('smtp_host', '');
$config['protocol']     = $config['smtp_host'] !== '' ? 'smtp' : 'mail';
$config['smtp_port']    = (int) $email_value('smtp_port', 587);
$config['smtp_user']    = (string) $email_value('smtp_user', '');
$config['smtp_pass']    = (string) $email_value('smtp_pass', '');
$config['smtp_crypto']  = (string) $email_value('smtp_crypto', 'tls');   // 'tls' (port 587), 'ssl' (port 465), '' (tanpa enkripsi — hanya uji lokal)
$config['smtp_timeout'] = 15;
$config['mailtype']     = 'html';
$config['charset']      = 'utf-8';
$config['newline']      = "\r\n";
$config['crlf']         = "\r\n";

$config['mail_from']      = (string) $email_value('mail_from', 'no-reply@primaderma.id');
$config['mail_from_name'] = (string) $email_value('mail_from_name', 'Prima Field · Primaderma');
unset($email_env, $email_local, $email_value, $email_file);
