<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Kerangka halaman tanpa sesi aplikasi: Masuk (auth/login) & Buat kata sandi baru (auth/sandi_baru).
 * Ponsel/tablet: ilustrasi di atas, kartu putih bersudut membulat menumpuk di bawahnya. Desktop (lg): panel kiri ilustrasi
 * + tagline, panel kanan form di tengah. Variabel: $konten (view isi), $judul (judul tab).
 */
?>
<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title><?= html_escape($judul) ?> · Prima Field</title>
	<meta name="application-name" content="Prima Field">
	<meta name="apple-mobile-web-app-title" content="Prima Field">
	<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns=%27http://www.w3.org/2000/svg%27 viewBox=%270 0 32 32%27%3E%3Crect width=%2732%27 height=%2732%27 rx=%277%27 fill=%27%239A3038%27/%3E%3Ctext x=%2716%27 y=%2722%27 text-anchor=%27middle%27 font-family=%27Arial,sans-serif%27 font-size=%2715%27 font-weight=%27700%27 fill=%27white%27%3EPF%3C/text%3E%3C/svg%3E">
	<link rel="preload" href="<?= base_url('assets/fonts/plus-jakarta-sans-latin-wght-normal.woff2') ?>" as="font" type="font/woff2" crossorigin>
	<link rel="stylesheet" href="<?= base_url('assets/css/app.css?v='.@filemtime(FCPATH.'assets/css/app.css')) ?>">
	<meta name="theme-color" content="#FFE8E8">
</head>
<body class="min-h-full bg-white font-sans text-ink-900 antialiased">
<div class="flex min-h-screen flex-col lg:flex-row">

	<!-- Ilustrasi & merek -->
	<div class="relative flex flex-col overflow-hidden bg-gradient-to-br from-brand-pink-200 via-brand-pink-100 to-brand-peach-100 pb-10 lg:sticky lg:top-0 lg:h-screen lg:w-1/2 lg:pb-0" data-auth-hero>
		<div class="flex items-center gap-3 px-5 pt-5 sm:px-8 lg:px-12 lg:pt-10">
			<span class="grid h-10 w-10 shrink-0 place-items-center rounded-lg bg-accent text-base font-bold tracking-tight text-white shadow-sm" aria-hidden="true">PF</span>
			<span class="flex flex-col leading-tight">
				<span class="text-lg font-bold text-ink-900">Prima Field</span>
				<span class="text-xs font-medium text-ink-700">by Primaderma</span>
			</span>
		</div>
		<div class="mx-auto w-52 pt-1 sm:w-60 lg:my-auto lg:w-full lg:max-w-lg lg:px-12 lg:pt-0">
			<?php $this->load->view('auth/_ilustrasi'); ?>
		</div>
		<div class="hidden px-12 pb-12 lg:block">
			<p class="max-w-md text-3xl font-bold leading-tight tracking-tight text-accent-strong">Catat setiap konsultasi, rawat setiap pelanggan.</p>
		</div>
	</div>

	<!-- Form -->
	<main class="relative -mt-6 flex flex-1 flex-col rounded-t-3xl bg-white px-5 pb-6 pt-8 sm:px-8 lg:mt-0 lg:rounded-none lg:px-12 lg:py-10">
		<div class="mx-auto w-full max-w-md lg:my-auto">
			<?php $this->load->view($konten); ?>
		</div>
		<p class="mt-auto pt-10 text-center text-xs text-ink-600 lg:mt-0">&copy; <?= date('Y') ?> Primaderma · Khusus karyawan</p>
	</main>
</div>
<?= page_script('login') ?>
</body>
</html>
