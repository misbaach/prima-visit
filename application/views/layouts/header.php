<?php defined('BASEPATH') OR exit('No direct script access allowed');
/*
 * Navigasi mobile/tablet-first:
 * - HP (< 768px): bilah bawah = 4 menu utama per role + "Menu" (laci berisi semua menu).
 * - Tablet (768–1279px): rel ikon di kiri (semua menu, label pendek) — konten tidak terhimpit sidebar 256px.
 * - Desktop (≥ 1280px): sidebar penuh.
 */
$items     = array_values(array_filter($menu, function ($m) { return ! isset($m['heading']); }));
$priority  = array('dashboard', 'kunjungan_tl', 'logbook_add', 'stok', 'analisis_kulit', 'permohonan', 'penjualan', 'logbook', 'performa');
$primary   = array();
foreach ($priority as $k) foreach ($items as $it) if ($it['key'] === $k && count($primary) < 4) $primary[] = $it;
$prim_keys = array_column($primary, 'key');
$more_badge = 0;
$more_active = FALSE;
foreach ($items as $it)
{
	if (in_array($it['key'], $prim_keys, TRUE)) continue;
	$more_badge += ! empty($it['badge']) ? (int) $it['badge'] : 0;
	$more_active = $more_active || ! empty($it['active']);
}
$more_active = $more_active || in_array($page['active'], array('password', 'ttd', 'pin'), TRUE);
// Halaman dengan bilah aksi sendiri di bawah layar (form LogBook): bilah navigasi bawah disembunyikan agar tidak bertumpuk
$tabbar = $page['active'] !== 'logbook_add';
$badge_html = function ($n, $cls) { return $n ? '<span class="'.$cls.' grid min-w-[1.25rem] place-items-center rounded-full bg-accent px-1 text-xs font-semibold leading-5 text-white ring-2 ring-white tabular"><span class="sr-only">jumlah menunggu: </span>'.(int) $n.'</span>' : ''; };

// Tautan navigasi: aktif = latar pink-100 + bilah kiri aksen + teks tebal + aria-current (tidak hanya warna)
$nav_link = function ($url, $label, $ic, $active, $badge = 0) {
	return '<a href="'.site_url($url).'" class="group relative flex min-h-11 items-center gap-3 rounded-md px-3 py-2 text-sm transition-colors xl:min-h-10 '
		.($active ? 'bg-brand-pink-100 font-semibold text-ink-900' : 'font-medium text-ink-700 hover:bg-paper hover:text-ink-900').'"'
		.($active ? ' aria-current="page"' : '').'>'
		.($active ? '<span class="absolute inset-y-1 left-0 w-[3px] rounded-r bg-accent" aria-hidden="true"></span>' : '')
		.icon($ic, 'h-5 w-5 shrink-0 '.($active ? 'text-accent' : 'text-ink-500 group-hover:text-ink-700'))
		.'<span class="truncate">'.html_escape($label).'</span>'
		.($badge ? '<span class="ml-auto min-w-[1.5rem] rounded-md bg-accent px-1.5 py-0.5 text-center text-xs font-semibold text-white tabular"><span class="sr-only">jumlah menunggu: </span>'.(int) $badge.'</span>' : '')
		.'</a>';
};
?>
<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
	<title><?= html_escape($title) ?> · Prima Field</title>
	<meta name="application-name" content="Prima Field">
	<meta name="apple-mobile-web-app-title" content="Prima Field">

	<link rel="preload" href="<?= base_url('assets/fonts/plus-jakarta-sans-latin-wght-normal.woff2') ?>" as="font" type="font/woff2" crossorigin>
	<link rel="stylesheet" href="<?= base_url('assets/css/app.css?v='.@filemtime(FCPATH.'assets/css/app.css')) ?>">
	<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns=%27http://www.w3.org/2000/svg%27 viewBox=%270 0 32 32%27%3E%3Crect width=%2732%27 height=%2732%27 rx=%277%27 fill=%27%239A3038%27/%3E%3Ctext x=%2716%27 y=%2722%27 text-anchor=%27middle%27 font-family=%27Arial,sans-serif%27 font-size=%2715%27 font-weight=%27700%27 fill=%27white%27%3EPF%3C/text%3E%3C/svg%3E">
	<meta name="theme-color" content="#F7F6F6">
	<meta name="csrf-name" content="<?= $this->security->get_csrf_token_name() ?>">
	<meta name="csrf-hash" content="<?= $this->security->get_csrf_hash() ?>">
	<meta name="base-url" content="<?= rtrim(site_url(), '/') ?>">
</head>
<body class="h-full bg-paper font-sans text-ink-900 antialiased">

<a href="#konten" class="sr-only z-50 rounded-md bg-accent px-3 py-2 text-sm font-semibold text-white focus:not-sr-only focus:fixed focus:left-3 focus:top-3">Lewati ke konten</a>

<!-- Overlay laci menu (HP/tablet) -->
<div id="sidebar-overlay" class="fixed inset-0 z-40 hidden bg-ink-900/40 xl:hidden" data-sidebar-close></div>

<!-- Sidebar: laci di HP/tablet (dibuka dari "Menu"), tetap terlihat di desktop -->
<aside id="sidebar" aria-label="Menu lengkap"
	class="fixed inset-y-0 left-0 z-50 flex w-72 max-w-[85vw] -translate-x-full flex-col border-r border-line-200 bg-white transition-transform duration-200 xl:z-40 xl:w-64 xl:translate-x-0">

	<!-- Garis 4 warna brand: satu-satunya elemen dekoratif, identitas Primaderma (pemilik aplikasi Prima Field) -->
	<div class="flex h-1 shrink-0" aria-hidden="true"><span class="flex-1 bg-brand-pink-400"></span><span class="flex-1 bg-brand-peach-300"></span><span class="flex-1 bg-brand-cream-200"></span><span class="flex-1 bg-brand-mint-200"></span></div>

	<div class="flex h-16 shrink-0 items-center gap-3 border-b border-line-200 px-4">
		<a href="<?= site_url('dashboard') ?>" class="flex items-center gap-3 rounded-md">
			<span class="grid h-9 w-9 place-items-center rounded-md bg-accent text-base font-bold tracking-tight text-white" aria-hidden="true">PF</span>
			<span class="leading-tight">
				<span class="block text-lg font-semibold text-ink-900">Prima Field</span>
				<span class="block text-xs text-ink-600">by Primaderma</span>
			</span>
		</a>
		<button type="button" class="<?= UI_ICON_BTN ?> ml-auto xl:hidden" data-sidebar-close aria-label="Tutup menu">
			<?= icon('x', 'h-5 w-5') ?>
		</button>
	</div>

	<nav class="scrollbar-thin flex-1 overflow-y-auto px-3 py-4" aria-label="Menu utama">
		<ul class="space-y-0.5">
			<?php foreach ($menu as $i => $item): ?>
				<?php if (isset($item['heading'])): ?>
					<li class="px-3 pb-1.5 <?= $i ? 'pt-5' : '' ?> text-xs font-semibold text-ink-600"><?= html_escape($item['heading']) ?></li>
				<?php else: ?>
					<li><?= $nav_link($item['url'], $item['label'], $item['icon'], ! empty($item['active']), ! empty($item['badge']) ? $item['badge'] : 0) ?></li>
				<?php endif; ?>
			<?php endforeach; ?>
		</ul>
	</nav>

	<div class="space-y-0.5 border-t border-line-200 p-3 pb-[calc(0.75rem+env(safe-area-inset-bottom,0px))]">
		<?= $nav_link('akun/password', 'Ganti Password', 'key', $page['active'] === 'password') ?>
		<?php if ($can_sign): ?><?= $nav_link('akun/tanda_tangan', 'Tanda Tangan', 'pencil', $page['active'] === 'ttd') ?><?php endif; ?>
		<?php if ($can_pin): ?><?= $nav_link('akun/pin', 'PIN TTD', 'lock', $page['active'] === 'pin') ?><?php endif; ?>
		<?= $nav_link('logout', 'Keluar', 'logout', FALSE) ?>
	</div>
</aside>

<!-- Rel ikon (tablet 768–1279px): semua menu, label lengkap maks. 2 baris -->
<nav class="fixed inset-y-0 left-0 z-30 hidden w-24 flex-col border-r border-line-200 bg-white md:flex xl:hidden" aria-label="Menu utama">
	<div class="flex h-1 shrink-0" aria-hidden="true"><span class="flex-1 bg-brand-pink-400"></span><span class="flex-1 bg-brand-peach-300"></span><span class="flex-1 bg-brand-cream-200"></span><span class="flex-1 bg-brand-mint-200"></span></div>
	<a href="<?= site_url('dashboard') ?>" class="grid h-16 shrink-0 place-items-center border-b border-line-200" aria-label="Prima Field — Beranda">
		<span class="grid h-9 w-9 place-items-center rounded-md bg-accent text-base font-bold tracking-tight text-white" aria-hidden="true">PF</span>
	</a>
	<ul class="scrollbar-thin flex-1 space-y-1 overflow-y-auto px-1.5 py-2">
		<?php foreach ($items as $it): $on = ! empty($it['active']); ?>
			<li>
				<a href="<?= site_url($it['url']) ?>" title="<?= html_escape($it['label']) ?>" <?= $on ? 'aria-current="page"' : '' ?>
					class="relative flex min-h-16 flex-col items-center justify-center gap-1 rounded-md px-1 py-2 text-center text-xs leading-tight transition-colors active:bg-line-100 <?= $on ? 'bg-brand-pink-100 font-semibold text-ink-900' : 'font-medium text-ink-700 hover:bg-paper hover:text-ink-900' ?>">
					<?= icon($it['icon'], 'h-5 w-5 '.($on ? 'text-accent' : 'text-ink-500')) ?>
					<span class="line-clamp-2 w-full break-words"><?= html_escape($it['label']) ?></span>
					<?= $badge_html(! empty($it['badge']) ? $it['badge'] : 0, 'absolute right-1 top-1') ?>
				</a>
			</li>
		<?php endforeach; ?>
	</ul>
</nav>

<?php if ($tabbar): ?>
<!-- Bilah navigasi bawah (HP < 768px): maks. 4 menu utama + Menu -->
<nav class="fixed inset-x-0 bottom-0 z-30 border-t border-line-300 bg-white pb-safe md:hidden" aria-label="Menu utama">
	<ul class="grid" style="grid-template-columns: repeat(<?= count($primary) + 1 ?>, minmax(0, 1fr));">
		<?php foreach ($primary as $it): $on = ! empty($it['active']); ?>
			<li>
				<a href="<?= site_url($it['url']) ?>" <?= $on ? 'aria-current="page"' : '' ?>
					class="relative flex min-h-16 flex-col items-center justify-center gap-1 px-0.5 text-xs leading-none transition-colors active:bg-line-100 <?= $on ? 'font-semibold text-accent-strong' : 'font-medium text-ink-600' ?>">
					<?php if ($on): ?><span class="absolute inset-x-4 top-0 h-[3px] rounded-b bg-accent" aria-hidden="true"></span><?php endif; ?>
					<span class="relative"><?= icon($it['icon'], 'h-6 w-6') ?><?= $badge_html(! empty($it['badge']) ? $it['badge'] : 0, 'absolute -right-3 -top-2') ?></span>
					<span class="w-full truncate text-center tracking-tight"><?= html_escape(isset($it['short']) ? $it['short'] : $it['label']) ?></span>
				</a>
			</li>
		<?php endforeach; ?>
		<li>
			<button type="button" data-sidebar-open aria-controls="sidebar" aria-expanded="false"
				class="relative flex min-h-16 w-full flex-col items-center justify-center gap-1 px-1 text-xs leading-none transition-colors active:bg-line-100 <?= $more_active ? 'font-semibold text-accent-strong' : 'font-medium text-ink-600' ?>">
				<?php if ($more_active): ?><span class="absolute inset-x-4 top-0 h-[3px] rounded-b bg-accent" aria-hidden="true"></span><?php endif; ?>
				<span class="relative"><?= icon('menu', 'h-6 w-6') ?><?= $badge_html($more_badge, 'absolute -right-3 -top-2') ?></span>
				<span>Menu</span>
			</button>
		</li>
	</ul>
</nav>
<?php endif; ?>

<!-- Konten utama (ruang bawah untuk bilah navigasi HP) -->
<div class="md:pl-24 xl:pl-64 <?= $tabbar ? 'pb-[calc(4rem+env(safe-area-inset-bottom,0px))] md:pb-0' : '' ?>">

	<!-- Topbar -->
	<header class="sticky top-0 z-20 flex h-16 items-center gap-3 border-b border-line-200 bg-white px-4 sm:px-6">
		<!-- Merek di HP (rel/sidebar menampilkannya di layar lebih besar) -->
		<a href="<?= site_url('dashboard') ?>" class="flex min-h-11 items-center gap-2 md:hidden" aria-label="Prima Field — Beranda">
			<span class="grid h-8 w-8 place-items-center rounded-md bg-accent text-sm font-bold tracking-tight text-white" aria-hidden="true">PF</span>
			<span class="<?= $today_store !== FALSE ? 'hidden sm:inline' : '' ?> text-base font-semibold text-ink-900">Prima Field</span>
		</a>
		<?php if ( ! $tabbar): ?>
		<button type="button" class="<?= UI_ICON_BTN ?> -ml-2 order-first md:hidden" data-sidebar-open aria-controls="sidebar" aria-expanded="false" aria-label="Buka menu">
			<?= icon('menu', 'h-6 w-6') ?>
		</button>
		<?php endif; ?>

		<?php if ($can_search): ?>
		<form action="<?= site_url('logbook') ?>" method="get" class="relative hidden max-w-sm flex-1 md:block" role="search">
			<label for="cari-global" class="sr-only">Cari LogBook</label>
			<span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-ink-500"><?= icon('search', 'h-4 w-4') ?></span>
			<input id="cari-global" type="search" name="q" placeholder="Cari customer, no. HP, atau BA<?= $wilayah && $wilayah['nama'] ? ' di '.html_escape($wilayah['nama']) : '' ?>…"
				class="<?= UI_FILTER ?> bg-paper pl-9 focus:bg-white">
		</form>
		<?php endif; ?>

		<div class="relative ml-auto flex items-center gap-1 sm:gap-2">
			<?php if ($preview): ?>
			<!-- Ganti akun cepat (hanya development) -->
			<label class="hidden items-center gap-2 rounded-md border border-dashed border-line-500 px-2 py-1 text-xs text-ink-600 sm:flex">
				Dev
				<select class="rounded-md border-0 bg-transparent py-0.5 pl-1 pr-6 text-xs font-medium text-ink-700 focus:ring-2 focus:ring-accent"
				        data-navigate="<?= site_url('auth/as_role') ?>/" aria-label="Ganti akun (development)">
					<?php foreach ($roles as $key => $label): ?>
						<option value="<?= $key ?>" <?= $key === $role ? 'selected' : '' ?>><?= $label ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<?php endif; ?>

			<?php if ($today_store !== FALSE): ?>
			<a href="<?= site_url('toko-hari-ini') ?>" class="flex min-h-11 max-w-[9rem] items-center gap-1.5 rounded-full border border-line-200 bg-white px-3 text-xs font-medium text-ink-700 hover:bg-paper sm:max-w-[14rem] lg:min-h-10" data-today-chip
				aria-label="<?= $today_store ? 'Toko hari ini: '.html_escape($today_store['nama_toko']).' — ganti toko' : 'Pilih toko hari ini' ?>">
				<?= icon('map-pin', 'h-4 w-4 shrink-0 text-accent') ?><span class="truncate"><?= $today_store ? html_escape($today_store['nama_toko']) : 'Pilih toko' ?></span>
			</a>
			<?php endif; ?>

			<?php $unread = count(array_filter($notif, function ($n) { return ! $n['read']; })); ?>
			<div class="relative" data-notif>
				<button type="button" class="<?= UI_ICON_BTN ?> relative" aria-label="Notifikasi<?= $unread ? ' ('.$unread.' belum dibaca)' : '' ?>" data-dropdown-toggle="#notif-menu" data-notif-toggle>
					<?= icon('bell', 'h-5 w-5') ?>
					<?php if ($unread): ?><span class="absolute right-0.5 top-0.5 grid h-4 min-w-[1rem] place-items-center rounded-full bg-accent px-1 text-xs font-semibold leading-none text-white ring-2 ring-white tabular" data-notif-badge><?= $unread ?></span><?php endif; ?>
				</button>
				<div id="notif-menu" class="absolute -right-16 top-12 z-30 hidden w-80 max-w-[calc(100vw-2rem)] rounded-lg border border-line-300 bg-white shadow-lg sm:right-0" data-dropdown>
					<div class="flex items-center justify-between border-b border-line-200 px-4 py-3">
						<p class="text-sm font-semibold text-ink-900">Notifikasi</p>
						<?php if ($notif): ?><span class="text-xs text-ink-600" data-notif-status><?= $unread ? $unread.' belum dibaca' : 'Semua sudah dibaca' ?></span><?php endif; ?>
					</div>
					<?php if ( ! $notif): ?>
						<p class="px-4 py-6 text-center text-sm text-ink-600">Tidak ada notifikasi.</p>
					<?php else: ?>
					<ul class="max-h-96 divide-y divide-line-200 overflow-y-auto text-sm">
						<?php foreach ($notif as $n): ?>
							<li>
								<a href="<?= site_url($n['url']) ?>" class="flex gap-3 px-4 py-3 transition-colors hover:bg-paper <?= $n['read'] ? '' : 'bg-brand-pink-50' ?>" data-notif-item="<?= $n['read'] ? 'read' : 'unread' ?>">
									<?= icon($n['icon'], 'h-5 w-5 shrink-0 '.($n['read'] ? 'text-ink-500' : $n['color'])) ?>
									<span class="min-w-0 flex-1 text-ink-700"><?= $n['html'] ?></span>
									<?php if ( ! $n['read']): ?><span class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-accent" data-notif-dot aria-label="Belum dibaca"></span><?php endif; ?>
								</a>
							</li>
						<?php endforeach; ?>
					</ul>
					<p class="border-t border-line-200 px-4 py-2 text-xs text-ink-600">Notifikasi ditandai sudah dibaca saat dibuka.</p>
					<?php endif; ?>
				</div>
			</div>

			<div class="relative border-l border-line-200 pl-2 sm:pl-3">
				<button type="button" class="flex min-h-11 items-center gap-3 rounded-md px-1 text-left transition-colors hover:bg-paper lg:min-h-10" data-dropdown-toggle="#user-menu" aria-label="Menu akun <?= html_escape($user['nama_lengkap']) ?>">
					<?= avatar($user['nama_lengkap'], 'h-9 w-9 text-sm') ?>
					<span class="hidden leading-tight sm:block">
						<span class="block text-sm font-semibold text-ink-900"><?= html_escape($user['nama_lengkap']) ?></span>
						<span class="block text-xs text-ink-600"><?= html_escape($role_label) ?><?php if ($wilayah): ?> · <span data-wilayah><?= $wilayah['nama'] ? 'Wilayah '.html_escape($wilayah['nama']) : 'Belum ada wilayah' ?></span><?php endif; ?></span>
					</span>
					<?= icon('chevron-down', 'hidden h-4 w-4 text-ink-500 sm:block') ?>
				</button>
				<div id="user-menu" class="absolute right-0 top-12 z-30 hidden w-60 rounded-lg border border-line-300 bg-white py-1 shadow-lg" data-dropdown>
					<div class="border-b border-line-200 px-4 py-3">
						<p class="text-sm font-semibold text-ink-900"><?= html_escape($user['nama_lengkap']) ?></p>
						<p class="truncate text-xs text-ink-600"><?= html_escape($user['email']) ?></p>
					</div>
					<?php if ($today_store !== FALSE): ?><a href="<?= site_url('toko-hari-ini') ?>" class="flex min-h-11 lg:min-h-10 items-center gap-2 px-4 py-2 text-sm text-ink-700 hover:bg-paper"><?= icon('map-pin', 'h-4 w-4 text-ink-500') ?> Ganti Toko Hari Ini</a><?php endif; ?>
					<a href="<?= site_url('akun/password') ?>" class="flex min-h-11 lg:min-h-10 items-center gap-2 px-4 py-2 text-sm text-ink-700 hover:bg-paper"><?= icon('key', 'h-4 w-4 text-ink-500') ?> Ganti Password</a>
					<?php if ($can_sign): ?><a href="<?= site_url('akun/tanda_tangan') ?>" class="flex min-h-11 lg:min-h-10 items-center gap-2 px-4 py-2 text-sm text-ink-700 hover:bg-paper"><?= icon('pencil', 'h-4 w-4 text-ink-500') ?> Tanda Tangan</a><?php endif; ?>
					<?php if ($can_pin): ?><a href="<?= site_url('akun/pin') ?>" class="flex min-h-11 lg:min-h-10 items-center gap-2 px-4 py-2 text-sm text-ink-700 hover:bg-paper"><?= icon('lock', 'h-4 w-4 text-ink-500') ?> PIN TTD</a><?php endif; ?>
					<a href="<?= site_url('logout') ?>" class="flex min-h-11 lg:min-h-10 items-center gap-2 px-4 py-2 text-sm text-ink-700 hover:bg-paper"><?= icon('logout', 'h-4 w-4 text-ink-500') ?> Keluar</a>
				</div>
			</div>
		</div>
	</header>

	<main id="konten" class="mx-auto max-w-7xl px-4 py-5 sm:px-6 md:py-6 lg:py-8" tabindex="-1">
		<?php if ($preview): ?>
		<!-- Ganti akun cepat (mobile, hanya development) -->
		<div class="<?= UI_TABS ?> mb-4 text-xs sm:hidden">
			<?php foreach ($roles as $key => $label): ?>
				<a href="<?= site_url('auth/as_role/'.$key) ?>" class="flex-1 justify-center <?= $key === $role ? UI_TAB_ACTIVE : UI_TAB ?>"><?= $label ?></a>
			<?php endforeach; ?>
		</div>
		<?php endif; ?>

		<?php if ( ! empty($page['breadcrumbs'])): ?>
			<!-- Jejak navigasi (MY_Controller::_breadcrumbs); nama grup menu (tanpa tautan) disembunyikan di HP -->
			<nav class="mb-2 flex flex-wrap items-center gap-x-1 text-xs text-ink-600" aria-label="Breadcrumb" data-breadcrumb>
				<?php $n = count($page['breadcrumbs']); $k = 0; foreach ($page['breadcrumbs'] as $label => $url): $k++; $last = $k === $n; ?>
					<span class="<?= ! $url && ! $last ? 'hidden sm:inline-flex' : 'inline-flex' ?> min-w-0 items-center gap-1">
						<?php if ($url): ?><a href="<?= site_url($url) ?>" class="-my-3.5 rounded py-3.5 hover:text-ink-900 hover:underline lg:my-0 lg:py-0"><?= html_escape($label) ?></a>
						<?php elseif ($last): ?><span class="truncate font-medium text-ink-700" aria-current="page"><?= html_escape($label) ?></span>
						<?php else: ?><span><?= html_escape($label) ?></span><?php endif; ?>
						<?php if ( ! $last): ?><?= icon('chevron-right', 'h-3 w-3 shrink-0 text-ink-500') ?><?php endif; ?>
					</span>
				<?php endforeach; ?>
			</nav>
		<?php endif; ?>
