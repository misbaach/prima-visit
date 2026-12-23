<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Follow up WhatsApp Retail (Follow_up, migrasi 094). Variabel: $f (tab, ba, toko), $counts (per tab), $rows, $total, $page_no, $pages,
 * $per_page, $manage (BA: tombol aksi & modal), $all (pemantau — Admin/TL/MR: semua BA di wilayah + filter BA), $bas,
 * $store (toko terpilih dari menu Follow up, 098), $can_template,
 * $fu_templates (template yang bisa dipakai BA). Follow up dibuat dari LogBook (tanggal follow-up) atau dari profil customer.
 */
$link = function (array $over) use ($f) {
	$q = array_filter(array_merge(array('tab' => $f['tab'], 'ba' => $f['ba'] ? (string) $f['ba'] : '',
		'toko' => $f['toko'] ? (string) $f['toko'] : ''), $over), 'strlen');
	return site_url('follow-up').($q ? '?'.http_build_query($q) : '');
};
$intro = $manage ? 'Pesan WhatsApp ke customer yang Anda layani: buka WhatsApp, kirim dari HP Anda, lalu tandai hasilnya.'
	: 'Follow up WhatsApp BA Retail di wilayah Anda. Hanya BA pemiliknya yang mengirim dan menandai hasil.';
$action = $can_template ? '<a href="'.site_url('follow-up/template').'" class="'.UI_BTN.'" data-fu-templates>'.icon('document', 'h-4 w-4').' Template WA</a>' : '';
?>

<?= page_header('Follow up WhatsApp', $intro, $action) ?>

<div class="mb-4 flex flex-wrap items-center gap-3">
	<nav class="<?= UI_TABS ?>" aria-label="Status follow up" data-fu-tabs>
		<?php foreach (Retail_followup_model::TABS as $kode => $t): $on = $f['tab'] === $kode; ?>
			<a href="<?= $link(array('tab' => $kode)) ?>" class="<?= $on ? UI_TAB_ACTIVE : UI_TAB ?>" title="<?= html_escape($t[1]) ?>" <?= $on ? 'aria-current="true"' : '' ?>
				data-fu-tab="<?= $kode ?>"><?= $t[0] ?> <span class="rounded bg-line-100 px-1.5 text-xs font-medium tabular text-ink-700" data-fu-tab-count><?= angka($counts[$kode]) ?></span></a>
		<?php endforeach; ?>
	</nav>
	<?php if ($all): ?>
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
		<?php if ($store): ?>
			<a href="<?= $link(array('toko' => '')) ?>" class="inline-flex min-h-11 items-center gap-1.5 rounded-full bg-brand-pink-50 px-3 text-sm text-accent-strong hover:underline"
				data-fu-store-chip aria-label="Hapus filter toko <?= html_escape($store['nama_toko']) ?>"><?= html_escape($store['nama_toko']) ?> <?= icon('x', 'h-4 w-4') ?></a>
		<?php endif; ?>
	<?php endif; ?>
</div>

<section class="<?= UI_CARD ?>">
	<?php if ( ! $rows): ?>
		<?= empty_state('Tidak ada follow up', $f['tab'] === 'jatuh_tempo'
			? 'Semua follow up hari ini sudah ditangani. Isi tanggal follow-up di LogBook, atau buat dari profil customer.'
			: 'Belum ada follow up di bagian ini.', 'send') ?>
	<?php else: ?>
		<ul class="divide-y divide-line-100" data-fu-list>
			<?php foreach ($rows as $fu) $this->load->view('follow_up/_item', array('fu' => $fu, 'manage' => $manage, 'all' => $all)); ?>
		</ul>
	<?php endif; ?>
	<?php $this->load->view('partials/pagination', array('page_no' => $page_no, 'pages' => $pages, 'total' => $total, 'per_page' => $per_page, 'base' => 'follow-up')); ?>
</section>
<?php if ($manage): ?>
	<?php $this->load->view('follow_up/_modal', array('fu_templates' => $fu_templates)); ?>
	<?= page_script('pdc-follow-up') ?>
<?php endif; ?>
