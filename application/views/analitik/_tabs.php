<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Tab halaman Analitik kedua unit = submenu Analitik unit itu (config/menu.php, satu daftar — Analitik gabungan PR 8A): tab yang
 * submenunya tersembunyi karena izin ikut tersembunyi. Periode ikut pindah tab. Bergaris bawah, menyatu dengan kepala halaman
 * (page_header melepas garisnya bila diikuti tab ini). Variabel: $tab (kunci 'tab' submenu), $query; $menu dari layout
 */
$link = 'flex min-h-11 -mb-px items-center gap-1.5 whitespace-nowrap border-b-2 px-3 transition-colors mouse:lg:min-h-10 ';
$tabs = array();
foreach (isset($menu) ? $menu : array() as $section) foreach ($section['items'] as $item){
	if (in_array($item['key'], array('analitik', 'pdc_analitik'), TRUE) && ! empty($item['children'])) $tabs = $item['children'];
}
?>
<?php if ($tabs): ?>
<nav class="scrollbar-thin mb-5 flex gap-1 overflow-x-auto border-b border-line-200 text-sm font-medium print:hidden" aria-label="Jenis analitik"
	data-an-tabs="<?= $tab ?>">
	<?php foreach ($tabs as $t): $on = $tab === $t['tab']; ?>
		<a href="<?= site_url($t['url']).($query ? '?'.http_build_query($query) : '') ?>" class="<?= $link.($on ? 'border-accent font-semibold text-ink-900' : 'border-transparent text-ink-600 hover:border-line-300 hover:text-ink-900') ?>"
			<?= $on ? 'aria-current="page"' : '' ?> data-an-tab="<?= $t['tab'] ?>"><?= icon($t['icon'], 'h-4 w-4') ?> <?= $t['label'] ?></a>
	<?php endforeach; ?>
</nav>
<?php endif; ?>
