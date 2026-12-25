<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Follow up WhatsApp BA (Follow_up, migrasi 094; revisi UI 25 Des 2026 — docs/keputusan/2026-12-25-revisi-ui-follow-up-retail.md).
 * Daftar per status (pil) + panel pesan: menempel di kanan pada layar ≥ xl (baris pertama langsung terbuka), laci di HP/tablet
 * (follow_up/_detail.php, assets/js/follow-up.js). Follow up dibuat dari LogBook (tanggal follow-up), profil customer, atau otomatis.
 * Variabel: $f (tab), $counts, $rows, $total, $page_no, $pages, $per_page, $stores (toko BA), $sender (nama panggilan BA),
 * $fu_templates (template yang bisa dipakai: pribadi dulu, lalu bersama).
 */
$link = function (array $over) use ($f) {
	$q = array_filter(array_merge(array('tab' => $f['tab']), $over), 'strlen');
	return site_url('follow-up').($q ? '?'.http_build_query($q) : '');
};
$names = array_column($stores, 'nama_toko');
$where = count($names) > 2 ? $names[0].' +'.(count($names) - 1).' toko' : implode(', ', $names);
$hints = array(
	'jatuh_tempo' => 'Customer yang sudah waktunya dihubungi, paling lama dulu.',
	'terjadwal'   => 'Follow up yang direncanakan setelah hari ini — pesannya boleh disiapkan dari sekarang.',
	'menunggu'    => 'Pesan sudah terkirim. Tandai bila customer membalas atau membeli lagi.',
	'selesai'     => 'Customer yang membeli lagi, atau follow up yang dibatalkan.',
);
// Data bersama baris daftar & panel detail
$prep = function (array $fu) use ($sender) {
	$vars = Retail_followup_model::vars($fu);
	$dnc  = (bool) $fu['jangan_hubungi_pada'];
	$recent = $fu['status'] === 'direncanakan' && ! $dnc ? retail_followup_recent($fu['pdc_terakhir'], $fu['retail_terakhir']) : '';
	$edit = array('fill' => array('id' => (int) $fu['id'], 'template_id' => (string) $fu['template_id'], 'produk' => (string) $fu['produk'],
		'catatan' => (string) $fu['catatan'], 'tanggal_rencana' => max(date('Y-m-d'), $fu['tanggal_rencana'])),
		'vars' => $vars + array('jenis' => 'umum', 'template' => (string) $fu['template_id']) + ($fu['pesan'] !== NULL ? array('pesan' => $fu['pesan']) : array()),
		'recent' => $recent, 'title' => 'Ubah follow up');
	return array('fu' => $fu, 'vars' => $vars, 'dnc' => $dnc, 'edit' => $edit, 'recent' => $recent, 'context' => retail_followup_context($fu, $vars),
		'c' => array('id' => $fu['customer_id'], 'nama_customer' => $fu['nama_customer'], 'no_hp' => $fu['no_hp']),
		'pesan' => Retail_followup_model::message($fu, $sender));
};
$items = array_map($prep, $rows);
?>

<div class="mb-4 flex items-start justify-between gap-3 border-b border-line-200 pb-4 md:mb-5 md:pb-5">
	<div class="min-w-0">
		<h1 class="text-2xl text-ink-900 sm:leading-tight">Follow up<span class="max-sm:hidden"> WhatsApp</span></h1>
		<p class="mt-1 truncate text-sm text-ink-600" data-fu-who><?= html_escape($user['nama_lengkap']).($where !== '' ? ' · '.html_escape($where) : '') ?></p>
	</div>
	<a href="<?= site_url('follow-up/template') ?>" class="<?= UI_BTN ?> shrink-0" data-fu-templates><?= icon('document', 'h-4 w-4') ?> Template saya</a>
</div>

<div class="group/fu xl:grid xl:grid-cols-[minmax(0,26rem)_minmax(0,1fr)] xl:items-start xl:gap-6 2xl:grid-cols-[minmax(0,30rem)_minmax(0,1fr)]" data-fu-layout>
	<div class="min-w-0 xl:overflow-hidden xl:rounded-lg xl:border xl:border-line-200 xl:bg-white">
		<div class="xl:border-b xl:border-line-200 xl:p-4">
			<?php $this->load->view('follow_up/_pills', array('link' => $link, 'labels' => array('jatuh_tempo' => 'Perlu dikirim'))); ?>
			<p class="mt-3 text-sm text-ink-600 xl:hidden" data-fu-hint><?= $hints[$f['tab']] ?></p>
		</div>
		<?php if ( ! $items): ?>
			<div class="mt-4 rounded-lg border border-line-200 bg-white xl:mt-0 xl:rounded-none xl:border-0">
				<?= empty_state('Tidak ada follow up', $f['tab'] === 'jatuh_tempo'
					? 'Semua follow up hari ini sudah dikirim. Isi tanggal follow-up di LogBook, atau buat dari profil customer.'
					: 'Belum ada follow up di bagian ini.', 'send') ?>
			</div>
		<?php else: ?>
			<ul class="mt-4 space-y-3 xl:mt-0 xl:space-y-0 xl:divide-y xl:divide-line-100" data-fu-list>
				<?php foreach ($items as $d) $this->load->view('follow_up/_baris', $d); ?>
			</ul>
		<?php endif; ?>
		<?php $this->load->view('partials/pagination', array('page_no' => $page_no, 'pages' => $pages, 'total' => $total, 'per_page' => $per_page, 'base' => 'follow-up')); ?>
	</div>

	<?php if ($items): ?>
		<aside id="fu-detail" data-modal role="dialog" aria-modal="true" aria-label="Pesan follow up"
			class="fixed inset-0 z-50 hidden justify-end bg-ink-900/40 xl:sticky xl:inset-auto xl:top-20 xl:z-auto xl:flex xl:bg-transparent">
			<div class="scrollbar-thin h-full w-full max-w-xl translate-x-full overflow-y-auto bg-paper p-4 shadow-xl transition-transform duration-200 sm:p-6 xl:h-auto xl:max-w-none xl:translate-x-0 xl:overflow-visible xl:bg-transparent xl:p-0 xl:shadow-none"
				data-drawer-panel>
				<?php foreach ($items as $d) $this->load->view('follow_up/_detail', $d + array('sender' => $sender, 'fu_templates' => $fu_templates)); ?>
			</div>
		</aside>
	<?php endif; ?>
</div>

<?php $this->load->view('follow_up/_modal', array('fu_templates' => $fu_templates)); ?>
<?= page_script('pdc-follow-up') ?>
<?= page_script('follow-up') ?>
