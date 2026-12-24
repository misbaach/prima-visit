<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Follow up WhatsApp Primaderma Center (Pdc_follow_up, migrasi 075). Variabel: $f (tab, saya), $counts (per tab), $rows,
 * $total, $page_no, $pages, $per_page, $recap (Pdc_followup_model::recap — 30 hari, migrasi 076), $fu_ba (pengisi {nama_ba}, 093). Follow up dibuat dari profil
 * pelanggan atau Tugas Hari Ini. $can_settings (pdc.settings): tombol Template WA & Aturan (pindahan dari Pengaturan, 24 Des 2026).
 */
$link = function (array $over) use ($f) {
	$q = array_filter(array_merge(array('tab' => $f['tab'], 'saya' => $f['saya'] ? '1' : ''), $over), 'strlen');
	return site_url('pdc/follow-up').($q ? '?'.http_build_query($q) : '');
};
?>

<?php $actions = $can_settings ? '<a href="'.site_url('pdc/follow-up/template').'" class="'.UI_BTN.'" data-fu-templates>'.icon('chat', 'h-4 w-4')
	.' Template WA</a><a href="'.site_url('pdc/follow-up/aturan').'" class="'.UI_BTN.'" data-fu-rules>'.icon('clock', 'h-4 w-4').' Aturan</a>' : ''; ?>
<?= page_header('Follow up', 'Pesan WhatsApp ke pelanggan: buka WhatsApp, kirim sendiri, lalu tandai hasilnya. Satu daftar untuk seluruh tim.', $actions) ?>

<?php if ((int) $recap['total']['terkirim']) $this->load->view('pdc/_follow_up_recap', array('recap' => $recap)); ?>

<div class="mb-4 flex flex-wrap items-center gap-3">
	<nav class="<?= UI_TABS ?>" aria-label="Status follow up" data-fu-tabs>
		<?php foreach (Pdc_followup_model::TABS as $kode => $t): $on = $f['tab'] === $kode; ?>
			<a href="<?= $link(array('tab' => $kode)) ?>" class="<?= $on ? UI_TAB_ACTIVE : UI_TAB ?>" title="<?= html_escape($t[1]) ?>" <?= $on ? 'aria-current="true"' : '' ?>
				data-fu-tab="<?= $kode ?>"><?= $t[0] ?> <span class="rounded bg-line-100 px-1.5 text-xs font-medium tabular text-ink-700" data-fu-tab-count><?= angka($counts[$kode]) ?></span></a>
		<?php endforeach; ?>
	</nav>
	<a href="<?= $link(array('saya' => $f['saya'] ? '' : '1')) ?>" class="<?= $f['saya'] ? UI_BTN_PRIMARY : UI_BTN ?>" <?= $f['saya'] ? 'aria-current="true"' : '' ?> data-fu-mine>
		<?= icon('user', 'h-4 w-4') ?> Milik saya</a>
</div>

<section class="<?= UI_CARD ?>">
	<?php if ( ! $rows): ?>
		<?= empty_state('Tidak ada follow up', $f['tab'] === 'jatuh_tempo' ? 'Semua follow up hari ini sudah ditangani. Cek Tugas Hari Ini untuk tugas baru.' : 'Belum ada follow up di bagian ini.', 'send') ?>
	<?php else: ?>
		<ul class="divide-y divide-line-100" data-fu-list>
			<?php foreach ($rows as $fu) $this->load->view('pdc/_follow_up_item', array('fu' => $fu, 'show_customer' => TRUE)); ?>
		</ul>
	<?php endif; ?>
	<?php $this->load->view('partials/pagination', array('page_no' => $page_no, 'pages' => $pages, 'total' => $total, 'per_page' => $per_page, 'base' => 'pdc/follow-up')); ?>
</section>
<?= page_script('pdc-follow-up') ?>
