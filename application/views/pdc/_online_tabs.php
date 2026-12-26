<?php defined('BASEPATH') OR exit('No direct script access allowed');
/** Tab Pembeli Online (seri v2). Variabel: $current ('laporan' | 'daftar' | 'pola') */
$tabs = array('laporan' => array('pdc/online/laporan', 'Laporan'), 'daftar' => array('pdc/online', 'Daftar pembeli'), 'pola' => array('pdc/online/pola', 'Pola produk'));
?>
<nav class="<?= UI_TABS ?> mb-4 w-full sm:w-fit" aria-label="Halaman Pembeli Online" data-online-tabs>
	<?php foreach ($tabs as $key => $t): $on = $key === $current; ?>
		<a href="<?= site_url($t[0]) ?>" class="<?= $on ? UI_TAB_ACTIVE : UI_TAB ?> flex-1 justify-center sm:flex-none" <?= $on ? 'aria-current="page"' : '' ?>
			data-online-tab="<?= $key ?>"><?= $t[1] ?></a>
	<?php endforeach; ?>
</nav>
