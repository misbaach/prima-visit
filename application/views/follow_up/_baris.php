<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Satu baris daftar Follow up BA (revisi UI 25 Des 2026). Layar ≥ xl: seluruh baris tombol pembuka panel di kanan (terpilih = latar
 * merah muda + garis kiri, data-on). HP/tablet: kartu dengan tombol "Lihat pesan & kirim" (membuka laci) + menu ⋯.
 * Variabel: $fu, $vars, $c, $edit, $dnc, $context (lihat follow_up/index.php).
 */
$labels = array('direncanakan' => 'Lihat pesan & kirim', 'terkirim' => 'Tandai hasil', 'dibalas' => 'Tandai hasil');
$label  = isset($labels[$fu['status']]) ? $labels[$fu['status']] : 'Lihat detail';
?>
<li class="relative rounded-lg border border-line-200 bg-white p-4 transition-colors xl:rounded-none xl:border-0 xl:border-l-4 xl:border-transparent xl:py-3.5 xl:pl-4 xl:pr-4 xl:hover:bg-paper xl:data-[on]:border-accent xl:data-[on]:bg-brand-pink-50"
	data-fu-row="<?= $fu['id'] ?>">
	<div class="flex gap-3">
		<span class="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-brand-pink-50 text-sm font-semibold text-accent-strong" aria-hidden="true"><?= html_escape(initials($fu['nama_customer'])) ?></span>
		<div class="min-w-0 flex-1">
			<div class="flex items-center gap-2 xl:justify-between">
				<p class="min-w-0 truncate font-semibold text-ink-900"><?= html_escape($fu['nama_customer']) ?></p>
				<?= retail_followup_pill($fu) ?>
			</div>
			<p class="mt-0.5 text-sm text-ink-700"><?= retail_followup_source($fu) ?></p>
			<?php if ($context): ?><p class="text-sm text-ink-600"><?= html_escape($context) ?></p><?php endif; ?>
		</div>
	</div>
	<button type="button" class="absolute inset-0 hidden focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-accent xl:block"
		data-fu-open="<?= $fu['id'] ?>" data-fu-open-row aria-current="false"><span class="sr-only">Lihat follow up <?= html_escape($fu['nama_customer']) ?></span></button>
	<div class="mt-3 flex gap-2 xl:hidden">
		<button type="button" class="<?= $fu['status'] === 'direncanakan' ? UI_BTN_PRIMARY : UI_BTN ?> flex-1" data-fu-open="<?= $fu['id'] ?>"><?= icon('chat', 'h-4 w-4') ?> <?= $label ?></button>
		<?php $this->load->view('follow_up/_aksi', array('menu_id' => 'fu-more-c'.$fu['id'], 'hooks' => FALSE)); ?>
	</div>
</li>
