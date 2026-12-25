<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Menu ⋯ follow up milik BA (revisi UI 25 Des 2026): Ubah rencana (modal follow up), profil customer, minta tidak dihubungi, batalkan.
 * Variabel: $fu, $c (id, nama_customer, no_hp), $edit (opsi retail_followup_button), $menu_id, $hooks (TRUE = panel detail:
 * atribut data-fu-dnc / data-fu-cancel untuk uji; kartu HP memakai salinan tanpa atribut itu), $dnc.
 */
$open  = in_array($fu['status'], Retail_followup_model::OPEN, TRUE);
$item  = 'flex min-h-11 w-full items-center gap-2 px-3 text-left text-sm text-ink-800 transition-colors hover:bg-paper mouse:lg:min-h-9';
$label = 'Aksi lain — '.$fu['nama_customer'];
?>
<div class="relative">
	<button type="button" class="<?= UI_BTN ?> w-11 !px-0" aria-label="<?= html_escape($label) ?>" aria-haspopup="true" data-dropdown-toggle="#<?= $menu_id ?>"
		<?= $hooks ? 'data-fu-more' : '' ?>><?= icon('dots', 'h-5 w-5') ?></button>
	<div id="<?= $menu_id ?>" class="absolute right-0 top-12 z-30 hidden w-64 rounded-lg border border-line-300 bg-white py-1 shadow-lg" data-dropdown>
		<?php if ($fu['status'] === 'direncanakan' && ! $dnc): ?>
			<?= retail_followup_button($c, array('label' => 'Ubah rencana', 'class' => $item, 'icon' => 'calendar') + $edit) ?>
		<?php endif; ?>
		<a href="<?= site_url('customer/lihat/'.$fu['customer_id']) ?>" class="<?= $item ?>"><?= icon('user', 'h-4 w-4 text-ink-500') ?> Lihat profil customer</a>
		<?php if ($open && ! $dnc): ?>
			<button type="button" class="<?= $item ?>" <?= $hooks ? 'data-fu-dnc' : '' ?>
				data-confirm="Customer tidak akan dihubungi lagi lewat WhatsApp — oleh BA Retail maupun tim Primaderma Center. Follow up terbuka Anda untuk customer ini ikut dibatalkan."
				data-confirm-title="Customer minta tidak dihubungi?" data-confirm-ok="Ya, catat" data-confirm-url="follow-up/jangan_hubungi/<?= $fu['id'] ?>"><?= icon('x-circle', 'h-4 w-4 text-ink-500') ?> Minta tidak dihubungi</button>
		<?php endif; ?>
		<?php if ($open): ?>
			<button type="button" class="<?= $item ?> text-red-700" <?= $hooks ? 'data-fu-cancel' : '' ?> data-confirm="Follow up ini dibatalkan dan tidak perlu dikirim lagi."
				data-confirm-title="Batalkan follow up?" data-confirm-ok="Batalkan" data-confirm-url="follow-up/status/<?= $fu['id'] ?>"
				data-confirm-data="<?= json_attr(array('status' => 'batal')) ?>"><?= icon('trash', 'h-4 w-4') ?> Batalkan follow up</button>
		<?php endif; ?>
	</div>
</div>
