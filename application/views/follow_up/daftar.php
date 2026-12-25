<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Tab "Daftar" halaman Follow up pemantau — Admin, TL (kotanya) & MR (Follow_up::_monitor; revisi UI 25 Des 2026). Baca saja:
 * hanya BA pemilik yang mengirim & menandai. Variabel: $f (tab, ba, toko), $counts, $rows, $total, $page_no, $pages, $per_page,
 * $bas, $store (toko dari Ringkasan), $due (lencana tab), $can_template.
 */
$link = function (array $over) use ($f) {
	$q = array_filter(array_merge(array('tab' => $f['tab'], 'ba' => $f['ba'] ? (string) $f['ba'] : '',
		'toko' => $f['toko'] ? (string) $f['toko'] : ''), $over), 'strlen');
	return site_url('follow-up').($q ? '?'.http_build_query($q) : '');
};
?>

<?php $this->load->view('follow_up/_tabs', array('active' => 'daftar')); ?>

<div class="mb-4 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
	<div class="min-w-0"><?php $this->load->view('follow_up/_pills', array('link' => $link)); ?></div>
	<div class="flex flex-wrap items-center gap-2">
		<?php if ($store): ?>
			<a href="<?= $link(array('toko' => '')) ?>" class="inline-flex min-h-11 items-center gap-1.5 rounded-full bg-brand-pink-50 px-3 text-sm text-accent-strong hover:underline"
				data-fu-store-chip aria-label="Hapus filter toko <?= html_escape($store['nama_toko']) ?>"><?= html_escape($store['nama_toko']) ?> <?= icon('x', 'h-4 w-4') ?></a>
		<?php endif; ?>
		<form method="get" action="<?= site_url('follow-up') ?>" class="w-full sm:w-64">
			<input type="hidden" name="tab" value="<?= html_escape($f['tab']) ?>">
			<?php if ($f['toko']): ?><input type="hidden" name="toko" value="<?= (int) $f['toko'] ?>"><?php endif; ?>
			<select name="ba" class="<?= UI_FILTER ?>" aria-label="BA" data-autosubmit data-fu-ba-filter>
				<option value="">Semua BA</option>
				<?php foreach ($bas as $b): ?>
					<option value="<?= $b['id'] ?>" <?= (int) $b['id'] === (int) $f['ba'] ? 'selected' : '' ?>>
						<?= html_escape($b['nama_lengkap']).((int) $b['status_aktif'] ? '' : ' (nonaktif)') ?></option>
				<?php endforeach; ?>
			</select>
		</form>
	</div>
</div>

<section class="<?= UI_CARD ?>">
	<?php if ( ! $rows): ?>
		<?= empty_state('Tidak ada follow up', $f['tab'] === 'jatuh_tempo' ? 'Semua follow up yang jatuh tempo sudah dikirim BA.'
			: 'Belum ada follow up di bagian ini.', 'send') ?>
	<?php else: ?>
		<ul class="divide-y divide-line-100" data-fu-list>
			<?php foreach ($rows as $fu) $this->load->view('follow_up/_item', array('fu' => $fu)); ?>
		</ul>
	<?php endif; ?>
	<?php $this->load->view('partials/pagination', array('page_no' => $page_no, 'pages' => $pages, 'total' => $total, 'per_page' => $per_page, 'base' => 'follow-up')); ?>
</section>
