<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Tab halaman Analitik kedua unit = submenu Analitik unit itu (config/menu.php, satu daftar — Analitik gabungan PR 8A): tab yang
 * submenunya tersembunyi karena izin ikut tersembunyi. Periode ikut pindah tab. Variabel: $tab (kunci 'tab' submenu), $query;
 * $menu dari layout
 */
$tabs = array();
foreach (isset($menu) ? $menu : array() as $section) foreach ($section['items'] as $item){
	if (in_array($item['key'], array('analitik', 'pdc_analitik'), TRUE) && ! empty($item['children'])) $tabs = $item['children'];
}
?>
<?php if ($tabs): ?>
<nav class="<?= UI_TABS ?> mb-5 w-fit max-w-full" aria-label="Jenis analitik" data-an-tabs="<?= $tab ?>">
	<?php foreach ($tabs as $t): $on = $tab === $t['tab']; ?>
		<a href="<?= site_url($t['url']).($query ? '?'.http_build_query($query) : '') ?>" class="<?= $on ? UI_TAB_ACTIVE : UI_TAB ?>"
			<?= $on ? 'aria-current="page"' : '' ?> data-an-tab="<?= $t['tab'] ?>"><?= icon($t['icon'], 'h-4 w-4') ?> <?= $t['label'] ?></a>
	<?php endforeach; ?>
</nav>
<?php endif; ?>
