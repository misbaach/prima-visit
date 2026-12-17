<?php defined('BASEPATH') OR exit('No direct script access allowed');
/** Tab Follow up WhatsApp (pdc.serve). Variabel: $followups, $contact */
?>
<section class="<?= UI_CARD ?>" data-pdc-profile-followups>
	<div class="border-b border-line-200 px-5 py-4">
		<h2 class="text-base font-semibold text-ink-900">Follow up WhatsApp</h2>
		<p class="text-sm text-ink-600">Semua follow up pelanggan ini, terbaru di atas.</p>
	</div>
	<?php if ( ! $followups): ?>
		<?= empty_state('Belum ada follow up', $contact['jangan_hubungi_pada'] ? 'Pelanggan meminta tidak dihubungi.' : 'Tekan "Follow up" di atas untuk menyiapkan pesan WhatsApp.', 'send') ?>
	<?php else: ?>
		<ul class="divide-y divide-line-100">
			<?php foreach ($followups as $fu) $this->load->view('pdc/_follow_up_item', array('fu' => $fu, 'show_customer' => FALSE)); ?>
		</ul>
	<?php endif; ?>
</section>

