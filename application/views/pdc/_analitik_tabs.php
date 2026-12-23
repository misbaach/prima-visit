<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Tab halaman Analitik PDC: Barang (/pdc/analitik) | Transaksi (/pdc/analitik/transaksi) | Pelanggan (/pdc/analitik/pelanggan,
 * retensi) | Kampanye (/pdc/analitik/kampanye, migrasi 100). Periode ikut pindah tab.
 * Variabel: $tab ('barang' | 'transaksi' | 'pelanggan' | 'kampanye'), $query (Sales_period::query)
 */
$tabs = array('barang' => array('Barang', 'cube', 'pdc/analitik'), 'transaksi' => array('Transaksi', 'bag', 'pdc/analitik/transaksi'),
	'pelanggan' => array('Pelanggan', 'users', 'pdc/analitik/pelanggan'), 'kampanye' => array('Kampanye', 'send', 'pdc/analitik/kampanye'));
?>
<nav class="<?= UI_TABS ?> mb-5 w-fit max-w-full" aria-label="Jenis analitik" data-pdc-an-tabs="<?= $tab ?>">
	<?php foreach ($tabs as $k => $t): $on = $tab === $k; ?>
		<a href="<?= site_url($t[2]).($query ? '?'.http_build_query($query) : '') ?>" class="<?= $on ? UI_TAB_ACTIVE : UI_TAB ?>"
			<?= $on ? 'aria-current="page"' : '' ?> data-pdc-an-tab="<?= $k ?>"><?= icon($t[1], 'h-4 w-4') ?> <?= $t[0] ?></a>
	<?php endforeach; ?>
</nav>
