<?php defined('BASEPATH') OR exit('No direct script access allowed');
/** Bagian "Umum" halaman Pengaturan Retail & Primaderma Center (Admin, akses.users). Variabel: $general (Settings_hub::general) */
?>
<section aria-labelledby="set-umum" data-settings-section="umum">
	<h2 id="set-umum" class="mb-3 flex flex-wrap items-baseline gap-x-2 text-lg font-semibold text-ink-900">Umum
		<span class="text-sm font-normal text-ink-600">Berlaku untuk semua unit</span></h2>
	<?php $this->load->view('pengaturan/_kartu', array('cards' => $general, 'plain' => TRUE)); ?>
</section>
