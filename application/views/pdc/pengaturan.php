<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Pengaturan Primaderma Center (Pdc_template::index, izin pdc.settings — kartu sejak 24 Des 2026): bagian Primaderma Center
 * (Produk, Sinkronisasi Jubelio, Toko & Tim). Bagian Umum hanya di Pengaturan Retail; Template WA & Aturan di modul Follow up.
 * Variabel: $cards (Settings_hub::pdc)
 */
?>

<?= page_header('Pengaturan', 'Primaderma Center') ?>

<section aria-labelledby="set-pdc" data-settings-section="pdc">
	<h2 id="set-pdc" class="mb-3 text-lg font-semibold text-ink-900">Primaderma Center</h2>
	<?php $this->load->view('pengaturan/_kartu', array('cards' => $cards, 'plain' => FALSE)); ?>
</section>
