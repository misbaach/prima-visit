<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Pilihan daftar Data Customer bagi pemegang pdc.serve (keputusan 16 Des 2026): Pembeli Primaderma Center | Semua customer.
 * Variabel: $lists (Customer::_list_links — NULL bila tidak berhak), $on (pdc | semua)
 */
if ( ! $lists) return;
?>
<nav class="<?= UI_TABS ?> mb-4 w-fit max-w-full" aria-label="Pilih daftar customer" data-customer-lists>
	<?php foreach ($lists as $key => $l): $active = $on === $key; ?>
		<a href="<?= $l[1] ?>" class="<?= $active ? UI_TAB_ACTIVE : UI_TAB ?>" <?= $active ? 'aria-current="page"' : '' ?> data-customer-list="<?= $key ?>">
			<?= icon($key === 'pdc' ? 'bag' : 'users', 'h-4 w-4') ?> <?= $l[0] ?></a>
	<?php endforeach; ?>
</nav>
