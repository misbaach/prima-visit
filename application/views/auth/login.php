<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>Masuk · Prima Field</title>
	<meta name="application-name" content="Prima Field">
	<meta name="apple-mobile-web-app-title" content="Prima Field">
	<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns=%27http://www.w3.org/2000/svg%27 viewBox=%270 0 32 32%27%3E%3Crect width=%2732%27 height=%2732%27 rx=%277%27 fill=%27%239A3038%27/%3E%3Ctext x=%2716%27 y=%2722%27 text-anchor=%27middle%27 font-family=%27Arial,sans-serif%27 font-size=%2715%27 font-weight=%27700%27 fill=%27white%27%3EPF%3C/text%3E%3C/svg%3E">
	<link rel="preload" href="<?= base_url('assets/fonts/plus-jakarta-sans-latin-wght-normal.woff2') ?>" as="font" type="font/woff2" crossorigin>
	<link rel="stylesheet" href="<?= base_url('assets/css/app.css?v='.@filemtime(FCPATH.'assets/css/app.css')) ?>">
	<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns=%27http://www.w3.org/2000/svg%27 viewBox=%270 0 32 32%27%3E%3Crect width=%2732%27 height=%2732%27 rx=%277%27 fill=%27%239A3038%27/%3E%3Ctext x=%2716%27 y=%2723%27 text-anchor=%27middle%27 font-family=%27Arial,sans-serif%27 font-size=%2720%27 font-weight=%27700%27 fill=%27white%27%3EP%3C/text%3E%3C/svg%3E">
	<meta name="theme-color" content="#F7F6F6">
</head>
<body class="h-full bg-paper font-sans text-ink-900 antialiased">
<div class="flex min-h-full">

	<!-- Form -->
	<main class="flex flex-1 items-center justify-center px-4 py-10 sm:px-8">
		<div class="w-full max-w-sm">
			<div class="mb-10 flex items-center gap-3">
				<span class="grid h-10 w-10 place-items-center rounded-md bg-accent text-lg font-bold tracking-tight text-white" aria-hidden="true">PF</span>
				<div class="leading-tight">
					<p class="text-xl font-semibold text-ink-900">Prima Field</p>
					<p class="text-xs text-ink-600">by Primaderma</p>
				</div>
			</div>

			<h1 class="text-2xl text-ink-900">Masuk</h1>
			<p class="mt-1 text-sm text-ink-600">Gunakan email dan kata sandi yang diberikan Admin.</p>

			<?php if ($error): ?>
				<div class="mt-6 flex gap-2 rounded-md border border-red-700/40 bg-red-50 p-3 text-sm font-medium text-red-800" role="alert">
					<?= icon('x-circle', 'mt-0.5 h-4 w-4 shrink-0') ?><span><?= html_escape($error) ?></span>
				</div>
			<?php endif; ?>

			<?= form_open('login', array('class' => 'mt-6 space-y-5')) ?>
				<div>
					<label for="email" class="<?= UI_LABEL ?>">Email</label>
					<input id="email" name="email" type="email" required autocomplete="username" value="<?= html_escape($email) ?>"
						class="<?= UI_INPUT ?>" placeholder="nama@primaderma.id">
				</div>
				<div>
					<div class="flex items-center justify-between">
						<label for="password" class="<?= UI_LABEL ?>">Kata sandi</label>
						<span class="text-xs text-ink-600">Lupa? Hubungi Admin</span>
					</div>
					<div class="relative mt-1.5">
						<input id="password" name="password" type="password" required autocomplete="current-password"
							class="<?= UI_INPUT ?> !mt-0 pr-12">
						<button type="button" class="absolute inset-y-px right-px grid w-11 place-items-center rounded-r-[5px] text-ink-600 transition-colors hover:bg-paper hover:text-ink-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-accent" aria-controls="password" aria-pressed="false" aria-label="Tampilkan kata sandi" title="Tampilkan kata sandi" data-password-toggle><?= icon('eye', 'h-5 w-5') ?><span class="hidden" data-icon-hide><?= icon('eye-slash', 'h-5 w-5') ?></span></button>
					</div>
				</div>
				<label class="flex min-h-11 items-center gap-2.5 text-sm text-ink-700">
					<input type="checkbox" name="remember" class="h-4 w-4 rounded border-line-500 text-accent focus:ring-accent"> Ingat saya <span class="text-xs text-ink-600">(30 hari di perangkat ini)</span>
				</label>
				<button type="submit" class="<?= UI_BTN_PRIMARY ?> w-full min-h-11 text-base">Masuk</button>
				<?php if (is_https()): ?><p class="flex items-center justify-center gap-1.5 text-xs text-ink-600"><?= icon('lock', 'h-3.5 w-3.5') ?> Koneksi aman terenkripsi (HTTPS)</p><?php endif; ?>
			<?= form_close() ?>

			<?php if ($demo): ?>
			<!-- Masuk cepat (hanya ENVIRONMENT development) -->
			<div class="mt-10">
				<div class="flex items-center gap-3 text-xs font-medium text-ink-600">
					<span class="h-px flex-1 bg-line-300"></span>Masuk cepat (development)<span class="h-px flex-1 bg-line-300"></span>
				</div>
				<div class="mt-4 divide-y divide-line-200 rounded-lg border border-line-300 bg-white">
					<?php foreach ($demo as $key => $u): ?>
						<a href="<?= site_url('auth/as_role/'.$key) ?>" class="flex items-center gap-3 px-3 py-2.5 transition-colors first:rounded-t-lg last:rounded-b-lg hover:bg-paper">
							<?= avatar($u['nama_lengkap'], 'h-9 w-9 text-sm') ?>
							<span class="min-w-0 flex-1 leading-tight">
								<span class="block text-sm font-semibold text-ink-900"><?= html_escape($roles[$key]['nama_role']) ?></span>
								<span class="block truncate text-xs text-ink-600"><?= html_escape($u['nama_lengkap']) ?> · <?= html_escape($u['email']) ?></span>
							</span>
							<?= icon('chevron-right', 'h-4 w-4 text-ink-500') ?>
						</a>
					<?php endforeach; ?>
				</div>
				<p class="mt-3 text-center text-xs text-ink-600">Hanya tersedia di mode development — otomatis hilang di production.</p>
			</div>
			<?php endif; ?>
			<p class="mt-10 text-xs text-ink-600">&copy; <?= date('Y') ?> Primaderma · Penggunaan internal</p>
		</div>
	</main>
</div>
<?= page_script('login') ?>
</body>
</html>
