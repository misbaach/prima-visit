<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Tab Analitik Retail: Laporan (/analitik/laporan, gabungan kanal yang diizinkan — Analitik_laporan) | Produk & Waktu (gabungan, PR 6;
 * produk Retail lengkap /analitik — Tahap A — dibuka dari tab Produk) | Sample & tester (Tahap B) | Toko (Tahap C) | Pelanggan
 * (gabungan, PR 7A; pelanggan Retail lengkap /analitik/pelanggan — Tahap D — dibuka dari tab Pelanggan) | Produktivitas BA (Tahap E) | Follow up (Tahap F) | Stok (Tahap G).
 * Periode & saringan wilayah ikut pindah tab. Variabel: $tab (kunci $tabs), $query
 */
$tabs = array('laporan' => array('Laporan', 'chart', 'analitik/laporan'), 'produk' => array('Produk', 'cube', 'analitik/laporan/produk'),
	'waktu' => array('Waktu', 'clock', 'analitik/laporan/waktu'),
	'sample' => array('Sample & tester', 'beaker', 'analitik/sample'),
	'toko' => array('Toko', 'store', 'analitik/toko'), 'pelanggan' => array('Pelanggan', 'users', 'analitik/laporan/pelanggan'),
	'produktivitas' => array('Produktivitas BA', 'clock', 'analitik/produktivitas'),
	'follow-up' => array('Follow up', 'chat', 'analitik/follow-up'), 'stok' => array('Stok', 'database', 'analitik/stok'));
?>
<nav class="<?= UI_TABS ?> mb-5 w-fit max-w-full" aria-label="Jenis analitik" data-an-tabs="<?= $tab ?>">
	<?php foreach ($tabs as $k => $t): $on = $tab === $k; ?>
		<a href="<?= site_url($t[2]).($query ? '?'.http_build_query($query) : '') ?>" class="<?= $on ? UI_TAB_ACTIVE : UI_TAB ?>"
			<?= $on ? 'aria-current="page"' : '' ?> data-an-tab="<?= $k ?>"><?= icon($t[1], 'h-4 w-4') ?> <?= $t[0] ?></a>
	<?php endforeach; ?>
</nav>
