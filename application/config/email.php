<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/*
| Pengiriman email surat permohonan (library Email CodeIgniter).
| Atur lewat environment variable di server:
|   SMTP_HOST, SMTP_PORT (587), SMTP_USER, SMTP_PASS, SMTP_CRYPTO (tls|ssl), MAIL_FROM, MAIL_FROM_NAME
| Bila SMTP_HOST kosong (mis. development), email TIDAK dikirim: disimpan sebagai file .eml di
| application/cache/outbox/ dan tercatat berstatus "Disimpan" (lihat libraries/Request_letter.php).
*/
$config['protocol']     = getenv('SMTP_HOST') ? 'smtp' : 'mail';
$config['smtp_host']    = (string) getenv('SMTP_HOST');
$config['smtp_port']    = (int) (getenv('SMTP_PORT') ?: 587);
$config['smtp_user']    = (string) getenv('SMTP_USER');
$config['smtp_pass']    = (string) getenv('SMTP_PASS');
$config['smtp_crypto']  = getenv('SMTP_CRYPTO') ?: 'tls';
$config['smtp_timeout'] = 15;
$config['mailtype']     = 'html';
$config['charset']      = 'utf-8';
$config['newline']      = "\r\n";
$config['crlf']         = "\r\n";

// Kunci tambahan (bukan bawaan library Email)
$config['mail_from']      = getenv('MAIL_FROM') ?: 'no-reply@primaderma.id';
$config['mail_from_name'] = getenv('MAIL_FROM_NAME') ?: 'Prima Field · Primaderma';
