<?php defined('BASEPATH') OR exit('No direct script access allowed');
/*
 * Sidebar (redesign 24 Des 2026): laci di HP/tablet (dibuka dari "Menu"), tetap di desktop ≥ 1280px — lebar 256px atau ciut
 * 72px (rel ikon: tooltip label, titik lencana & flyout submenu; assets/js/sidebar.js + app.css .sb-ciut; status di cookie
 * pf_sidebar supaya tidak berkedip saat dimuat). Bagian dari config/menu.php (Layout::_menu): judul huruf kapital kecil, bagian
 * terlipat (Data Master, Akun & Akses) & submenu (Analitik) memakai <details>, bagian 'bottom' di kaki sidebar.
 * Akun dua unit: pemilih Retail | Primaderma Center di bawah logo (sidebar ciut / layar < 1280px: pemilih di topbar).
 */
$row   = 'group relative flex min-h-11 w-full items-center gap-3 rounded-md px-3 py-2 text-sm transition-colors mouse:xl:min-h-9 mouse:xl:py-1.5';
$idle  = 'font-medium text-ink-700 hover:bg-paper hover:text-ink-900';
$badge = function ($n) {
	return $n ? '<span class="min-w-[1.5rem] shrink-0 rounded-md bg-accent px-1.5 py-0.5 text-center text-xs font-semibold text-white tabular"'
		.' data-sb-badge><span class="sr-only">jumlah menunggu: </span>'.(int) $n.'</span>' : '';
};
// Tautan menu; $group = judul induk (submenu: tanpa ikon, menjorok sejajar label induk; ikut tampil di saran kotak cari)
$link = function (array $it, $group = '') use ($row, $idle, $badge) {
	$on = ! empty($it['active']);
	return '<a href="'.site_url($it['url']).'" class="'.$row.' '.($group !== '' ? 'pl-11 ' : '')
		.($on ? 'bg-brand-pink-100 font-semibold text-ink-900' : $idle).'"'.($on ? ' aria-current="page"' : '')
		.' data-sb-item'.($group !== '' ? ' data-sb-group="'.html_escape($group).'"' : ' data-sb-link').'>'
		.($on ? '<span class="absolute inset-y-1 left-0 w-[3px] rounded-r bg-accent" aria-hidden="true"></span>' : '')
		.($group !== '' ? '' : icon($it['icon'], 'h-5 w-5 shrink-0 '.($on ? 'text-accent' : 'text-ink-500 group-hover:text-ink-700')))
		.'<span class="min-w-0 flex-1 truncate" data-sb-text>'.html_escape($it['label']).'</span>'
		.$badge(! empty($it['badge']) ? $it['badge'] : 0).'</a>';
};
// Baris terlipat (bagian Data Master / Akun & Akses, atau item ber-submenu): terbuka bila memuat halaman aktif
$fold = function ($label, $ic, array $children) use ($row, $idle, $badge, $link) {
	$on  = (bool) array_filter(array_column($children, 'active'));
	$sum = array_sum(array_map('intval', array_column($children, 'badge')));
	$out = '<details class="group/fold"'.($on ? ' open data-sb-on' : '').' data-sb-fold>'
		.'<summary class="'.$row.' cursor-pointer list-none [&::-webkit-details-marker]:hidden '
		.($on ? 'font-semibold text-ink-900 hover:bg-paper' : $idle).'" data-sb-link>'
		.icon($ic, 'h-5 w-5 shrink-0 '.($on ? 'text-accent' : 'text-ink-500 group-hover:text-ink-700'))
		.'<span class="min-w-0 flex-1 truncate" data-sb-text>'.html_escape($label).'</span>'.$badge($sum)
		.icon('chevron-right', 'h-4 w-4 shrink-0 text-ink-500 transition-transform group-open/fold:rotate-90')
		.'</summary><ul class="mt-0.5 space-y-0.5" data-sb-sub>';
	foreach ($children as $c) $out .= '<li>'.$link($c, $label).'</li>';
	return $out.'</ul></details>';
};
// Satu bagian: judul (disembunyikan saat ciut, diganti garis pemisah) + daftar item
$section = function (array $s, $first) use ($link, $fold) {
	if ($s['fold']) return '<div class="'.($first ? '' : 'mt-0.5').'">'.$fold($s['heading'], $s['icon'], $s['items']).'</div>';
	$out = $first ? '' : '<span class="mx-2 my-2 hidden h-px bg-line-200" aria-hidden="true" data-sb-sep></span>';
	if ($s['heading'] !== '') $out .= '<p class="px-3 pb-1.5 '.($first ? 'pt-1' : 'pt-4').' text-[11px] font-semibold uppercase '
		.'tracking-wider text-ink-600" data-sb-heading>'.html_escape($s['heading']).'</p>';
	$out .= '<ul class="space-y-0.5'.($s['heading'] === '' && ! $first ? ' pt-3' : '').'" data-sb-list>';
	foreach ($s['items'] as $it) $out .= '<li>'.(empty($it['children']) ? $link($it) : $fold($it['label'], $it['icon'], $it['children'])).'</li>';
	return $out.'</ul>';
};
$main   = array_values(array_filter($menu, function ($s) { return ! $s['bottom']; }));
$bottom = array_values(array_filter($menu, function ($s) { return $s['bottom']; }));
?>
<aside id="sidebar" aria-label="Menu lengkap" data-sidebar
	class="fixed inset-y-0 left-0 z-50 flex w-72 max-w-[85vw] -translate-x-full flex-col border-r border-line-200 bg-white transition-[transform,width] duration-200 xl:z-40 xl:w-64 xl:translate-x-0">

	<!-- Garis 4 warna brand: satu-satunya elemen dekoratif, identitas Primaderma (pemilik aplikasi Prima Field) -->
	<div class="flex h-1 shrink-0" aria-hidden="true"><span class="flex-1 bg-brand-pink-400"></span><span class="flex-1 bg-brand-peach-300"></span><span class="flex-1 bg-brand-cream-200"></span><span class="flex-1 bg-brand-mint-200"></span></div>

	<div class="flex h-16 shrink-0 items-center gap-3 border-b border-line-200 px-4" data-sb-brand>
		<a href="<?= site_url('dashboard') ?>" class="flex min-w-0 items-center gap-3 rounded-md" aria-label="Prima Field — Beranda">
			<span class="grid h-9 w-9 shrink-0 place-items-center rounded-md bg-accent text-base font-bold tracking-tight text-white" aria-hidden="true">PF</span>
			<span class="leading-tight" data-sb-text>
				<span class="block text-lg font-semibold text-ink-900">Prima Field</span>
				<span class="block text-xs text-ink-600">by Primaderma</span>
			</span>
		</a>
		<button type="button" class="<?= UI_ICON_BTN ?> ml-auto xl:hidden" data-sidebar-close aria-label="Tutup menu">
			<?= icon('x', 'h-5 w-5') ?>
		</button>
	</div>

	<?php if (count($units) > 1): ?>
	<!-- Pemilih unit kerja (Work_unit): menu & beranda mengikuti unit aktif; unit diingat untuk login berikutnya -->
	<div class="shrink-0 border-b border-line-200 p-3" data-sb-units>
		<nav class="<?= UI_TABS ?>" aria-label="Unit kerja" data-unit-switch="sidebar">
			<?php foreach ($units as $code => $label): $on = $code === $unit; ?>
				<a href="<?= site_url('dashboard/unit/'.$code) ?>" class="<?= $on ? UI_TAB_ACTIVE : UI_TAB ?> flex-auto justify-center px-2.5"
					data-unit="<?= $code ?>" <?= $on ? 'aria-current="true"' : '' ?>><?= html_escape($label) ?></a>
			<?php endforeach; ?>
		</nav>
	</div>
	<?php endif; ?>

	<nav class="scrollbar-thin flex flex-1 flex-col overflow-y-auto px-3 pb-[calc(0.75rem+env(safe-area-inset-bottom,0px))] pt-3" aria-label="Menu utama" data-sb-nav>
		<div><?php foreach ($main as $i => $s) echo $section($s, $i === 0); ?></div>
		<?php if ($bottom): ?>
		<div class="mt-auto pt-4">
			<div class="space-y-0.5 border-t border-line-200 pt-3" data-sb-bottom><?php foreach ($bottom as $s) echo $section($s, TRUE); ?></div>
		</div>
		<?php endif; ?>
	</nav>
</aside>
