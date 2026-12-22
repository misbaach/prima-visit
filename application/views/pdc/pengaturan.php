<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Pengaturan Primaderma Center (Pdc_template, izin pdc.settings — keputusan 21 Des 2026): judul + baris tab, lalu isi tab $tab
 * (Pdc_template::TABS): pdc/template · pdc/aturan · pdc/lama_pakai · pdc/sinkronisasi · pdc/toko_tim. Variabel tiap tab ikut ke view isinya.
 */
$bodies = array('template' => 'pdc/template', 'aturan' => 'pdc/aturan', 'produk' => 'pdc/lama_pakai', 'sinkronisasi' => 'pdc/sinkronisasi',
	'toko' => 'pdc/toko_tim');
?>

<?= page_header('Pengaturan', 'Template pesan, aturan follow up, produk, sinkronisasi Jubelio, serta toko & tim Primaderma Center.') ?>

<nav class="<?= UI_TABS ?> mb-6 max-w-full" aria-label="Bagian pengaturan" data-settings-tabs>
	<?php foreach (Pdc_template::TABS as $key => $t): $on = $key === $tab; ?>
		<a href="<?= site_url($t[1]) ?>" class="<?= $on ? UI_TAB_ACTIVE : UI_TAB ?>" <?= $on ? 'aria-current="page"' : '' ?>
			data-settings-tab="<?= $key ?>"><?= icon($t[2], 'h-4 w-4') ?> <?= $t[0] ?></a>
	<?php endforeach; ?>
</nav>

<?php $this->load->view($bodies[$tab]); ?>
