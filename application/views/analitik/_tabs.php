<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Tab Analitik Retail: Produk (/analitik, Tahap A) | Sample & tester (/analitik/sample, Tahap B) | Toko (/analitik/toko, Tahap C).
 * Periode & saringan ikut pindah tab. Variabel: $tab ('produk' | 'sample' | 'toko'), $query
 */
$tabs = array('produk' => array('Produk', 'cube', 'analitik'), 'sample' => array('Sample & tester', 'beaker', 'analitik/sample'),
	'toko' => array('Toko', 'store', 'analitik/toko'));
?>
<nav class="<?= UI_TABS ?> mb-5 w-fit max-w-full" aria-label="Jenis analitik" data-an-tabs="<?= $tab ?>">
	<?php foreach ($tabs as $k => $t): $on = $tab === $k; ?>
		<a href="<?= site_url($t[2]).($query ? '?'.http_build_query($query) : '') ?>" class="<?= $on ? UI_TAB_ACTIVE : UI_TAB ?>"
			<?= $on ? 'aria-current="page"' : '' ?> data-an-tab="<?= $k ?>"><?= icon($t[1], 'h-4 w-4') ?> <?= $t[0] ?></a>
	<?php endforeach; ?>
</nav>
