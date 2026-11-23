<?php

defined('BASEPATH') OR exit('No direct script access allowed');

const PF_SECURITY_HEADERS = array(
	'X-Content-Type-Options: nosniff',
	'X-Frame-Options: DENY',
	'Referrer-Policy: same-origin',
	'Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=(), interest-cohort=()',
	"Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self'; connect-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'; object-src 'none'",
	'X-Robots-Tag: noindex, nofollow',
	'Cache-Control: no-store, private',
	'Pragma: no-cache',
);

function pf_security_headers()
{
	if (PHP_SAPI === 'cli' || headers_sent()){
		return;
	}
	foreach (PF_SECURITY_HEADERS as $line){
		header($line);
	}
	if (is_https()){
		header('Strict-Transport-Security: max-age=31536000');
	}
	header_remove('X-Powered-By');
	if (config_item('pf_app_hosts_missing')){
		log_message('error', 'PF_APP_HOSTS belum diisi: isi $app_local[\'hosts\'] di application/config/app.local.php (domain situs) — tautan sementara memakai localhost.');
	}
}
