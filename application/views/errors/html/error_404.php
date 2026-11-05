<?php
defined('BASEPATH') OR exit('No direct script access allowed');
$home = function_exists('site_url') ? site_url('dashboard') : '/';
?><!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Halaman tidak ditemukan · Prima Field</title>
<style>
	@font-face { font-family: 'Plus Jakarta Sans Variable'; font-style: normal; font-display: swap; font-weight: 200 800;
		src: url('<?php echo function_exists('base_url') ? base_url('assets/fonts/plus-jakarta-sans-latin-wght-normal.woff2') : '/assets/fonts/plus-jakarta-sans-latin-wght-normal.woff2'; ?>') format('woff2'); }
	/* Palet Primaderma (lihat tailwind.config.js) — inline karena halaman ini bisa tampil tanpa CSS aplikasi */
	body { margin: 0; min-height: 100vh; display: flex; flex-direction: column; background: #F7F6F6; color: #1F1B1D;
		font: 15px/1.6 "Plus Jakarta Sans Variable", "Plus Jakarta Sans", system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
	.stripe { display: flex; height: 6px; } .stripe span { flex: 1; }
	main { flex: 1; display: flex; align-items: center; justify-content: center; padding: 48px 20px; }
	.box { max-width: 520px; width: 100%; }
	h1 { margin: 0; font-weight: 700; font-size: 28px; line-height: 1.2; letter-spacing: -0.02em; color: #1F1B1D; }
	.msg { margin-top: 12px; color: #433C3F; } .msg p { margin: 0 0 8px; }
	.detail { margin-top: 16px; padding: 12px 14px; border: 1px solid #D3CDD0; border-radius: 8px; background: #fff; font-size: 13px; color: #433C3F; overflow-wrap: anywhere; }
	a.btn { display: inline-flex; align-items: center; min-height: 44px; margin-top: 24px; padding: 0 16px; border-radius: 6px;
		background: #9A3038; color: #fff; font-weight: 600; font-size: 14px; text-decoration: none; }
	a.btn:hover { background: #7A1623; }
	a.btn:focus-visible { outline: 2px solid #9A3038; outline-offset: 2px; }
	footer { padding: 16px 20px; font-size: 12px; color: #5A5357; text-align: center; }
</style>
</head>
<body>
	<div class="stripe" aria-hidden="true"><span style="background:#FF9D9D"></span><span style="background:#FFC5AA"></span><span style="background:#EEF8CD"></span><span style="background:#BBF1D2"></span></div>
	<main>
		<div class="box">
			<h1>Halaman tidak ditemukan</h1>
			<div class="msg"><p>Alamat yang Anda buka tidak tersedia, sudah dipindahkan, atau berada di luar wilayah akses akun Anda (kode 404).</p></div>
			<a class="btn" href="<?php echo htmlspecialchars($home, ENT_QUOTES, 'UTF-8'); ?>">Kembali ke Dashboard</a>
		</div>
	</main>
	<footer>Prima Field · Primaderma</footer>
</body>
</html>
