<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Tugas Hari Ini Primaderma Center (Pdc_tugas, migrasi 075 & 076; revisi UI 17 Des 2026). Variabel: $only (grup yang dibuka
 * penuh atau ''), $due & $due_total (follow up jatuh tempo — termasuk follow up otomatis dari penjualan, migrasi 088), $tasks
 * (grup => rows, total, group [judul, keterangan] — Pdc_task_model: ulang tahun, siklus belanja (+ jarak, migrasi 101), perlu
 * diajak kembali, ajakan cek kulit ulang (migrasi 091), "lengkapi" = data belum lengkap, migrasi 077), $testers (rows & total tester perlu tindakan, migrasi 081; NULL = tanpa izin),
 * $kulit (customer_id => saran produk dari hasil cek kulit, migrasi 092), $fu_templates, $fu_ba. Lewati tanpa memuat ulang + Urungkan: assets/js/pdc-tugas.js
 */
$days = function ($date) {
	$d = (int) round((strtotime(substr($date, 0, 10)) - strtotime(date('Y-m-d'))) / 86400);
	return $d === 0 ? 'Hari ini' : ($d === 1 ? 'Besok' : ($d > 0 ? $d.' hari lagi' : ($d === -1 ? 'Kemarin' : angka(-$d).' hari lalu')));
};
$until = array('ulang_tahun' => 'sampai ulang tahun berikutnya', 'cek_kulit' => 'sampai cek kulit berikutnya');   // lainnya: sampai belanja lagi
$when  = array('ulang_tahun' => 'Ulang tahun', 'cek_kulit' => 'Cek kulit terakhir');   // lainnya: Terakhir belanja
$extra = function ($type, array $r) {   // keterangan kecil di bawah "N hari lalu"
	if ($type === 'ulang_tahun') return ' · '.((int) substr($r['tanggal'], 0, 4) - (int) substr($r['tanggal_lahir'], 0, 4)).' tahun';
	return $type === 'siklus' && $r['jarak'] ? '<span class="block" data-task-cycle>Biasanya tiap ±'.angka($r['jarak']).' hari</span>' : '';
};
$chip  = function ($text, $tone) {
	$tones = array('kuning' => 'bg-amber-100 text-amber-900', 'mint' => 'bg-brand-mint-50 text-brand-mint-900 ring-1 ring-inset ring-brand-mint-200');
	return '<span class="inline-flex whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-medium '.$tones[$tone].'">'.$text.'</span>';
};
$missing = function (array $r) use ($chip) {
	$labels = str_replace('persetujuan WhatsApp', 'izin WA', Pdc_customer_model::missing($r, $r));
	return implode(' ', array_map(function ($l) use ($chip) { return $chip(html_escape(ucfirst($l)), 'kuning'); }, $labels));
};

// bagian berurutan dari yang paling perlu dikerjakan: follow up jatuh tempo, tugas otomatis (lengkapi data terakhir), tester
$tiles = $due_total ? array('follow_up' => array($due_total, 'Follow up jatuh tempo')) : array();
foreach ($tasks as $type => $t) if ($t['total']) $tiles[$type] = array($t['total'], $t['group'][0]);
if ( ! empty($testers['total'])) $tiles['tester'] = array($testers['total'], 'Tester perlu tindakan');
$count = array_sum(array_column($tiles, 0));
$wa    = (bool) array_diff(array_keys($tiles), array('lengkapi', 'tester'));
$more  = function ($url, $type, $total) {
	return '<a href="'.site_url($url).'" class="'.UI_LINK.' shrink-0 underline underline-offset-2" data-task-more><span>Lihat semua (<span data-task-total="'
		.$type.'">'.angka($total).'</span>)</span></a>';
};
$head  = function ($title, $hint, $link = '') {
	return '<div class="flex flex-wrap items-start justify-between gap-x-4 gap-y-1 px-5 py-4"><div class="min-w-0">'
		.'<h2 class="text-base font-semibold text-ink-900">'.html_escape($title).'</h2>'
		.'<p class="text-sm text-ink-600">'.html_escape($hint).'</p></div>'.$link.'</div>';
};
$subtitle = $only ? angka($count).' tugas. '.$tasks[$only]['group'][1].'.' : angka($count).' tugas, diurutkan dari yang paling perlu dikerjakan dulu.';
?>

<?= page_header($only ? $tasks[$only]['group'][0] : 'Tugas Hari Ini', $count ? $subtitle : 'Siapa yang perlu dihubungi hari ini.') ?>

<?php if ( ! $count): ?>
	<section class="<?= UI_CARD ?>"><?= empty_state('Tidak ada tugas hari ini', 'Follow up yang direncanakan & pengingat pelanggan akan muncul di sini.', 'check-circle') ?></section>
<?php endif; ?>

<?php if ( ! $only && $tiles): ?>
	<nav class="mb-5 grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-[repeat(auto-fit,minmax(10rem,1fr))]" aria-label="Ringkasan tugas">
		<?php foreach ($tiles as $type => $tile): ?>
			<a href="#tugas-<?= $type ?>" class="<?= UI_CARD ?> block p-4 transition-colors hover:border-accent sm:p-5" data-task-tile="<?= $type ?>">
				<span class="block text-2xl font-bold tabular text-accent-strong" data-task-total="<?= $type ?>"><?= angka($tile[0]) ?></span>
				<span class="mt-1 block text-sm text-ink-900"><?= html_escape($tile[1]) ?></span>
			</a>
		<?php endforeach; ?>
	</nav>
<?php endif; ?>

<?php if ($wa): ?>
	<p class="mb-5 rounded-lg border border-amber-200 bg-amber-100/70 px-4 py-3 text-sm text-amber-900" data-task-consent-note>
		Sebelum mengirim WhatsApp, pastikan pelanggan sudah setuju dihubungi.</p>
<?php endif; ?>

<div class="space-y-6">
	<?php if ($due): ?>
	<section id="tugas-follow_up" class="<?= UI_CARD ?> scroll-mt-24" data-task-section="follow_up">
		<?= $head('Follow up jatuh tempo', 'Termasuk follow up otomatis dari penjualan — buka WhatsApp, kirim, lalu tandai terkirim.',
			$due_total > count($due) ? $more('pdc/follow-up', 'follow_up', $due_total) : '') ?>
		<ul class="divide-y divide-line-100 border-t border-line-200">
			<?php foreach ($due as $fu) $this->load->view('pdc/_follow_up_item', array('fu' => $fu, 'show_customer' => TRUE)); ?>
		</ul>
	</section>
	<?php endif; ?>

	<?php foreach ($tasks as $type => $t): if ( ! $t['total']) continue; list($title, $hint) = $t['group'];
		$fill = $type === 'lengkapi'; ?>
	<section id="tugas-<?= $type ?>" class="<?= UI_CARD ?> scroll-mt-24" data-task-section="<?= $type ?>">
		<?= $head($title, $hint, $t['total'] > count($t['rows']) ? $more('pdc/tugas?bagian='.$type, $type, $t['total']) : '') ?>
		<div class="<?= UI_TABLE_WRAP ?>">
			<table data-cards class="min-w-full divide-y divide-line-100 text-sm">
				<thead class="bg-paper">
					<tr>
						<th scope="col" data-card="title" class="<?= UI_TH ?> w-[28%]">Pelanggan</th>
						<th scope="col" class="<?= UI_TH ?> w-[22%]"><?= isset($when[$type]) ? $when[$type] : 'Terakhir belanja' ?></th>
						<th scope="col" class="<?= UI_TH ?>"><?= $fill ? 'Belum diisi' : 'Status' ?></th>
						<th scope="col" data-card="actions" class="<?= UI_TH ?> w-56">Aksi</th>
					</tr>
				</thead>
				<tbody class="divide-y divide-line-100">
					<?php foreach ($t['rows'] as $r): ?>
						<tr data-task="<?= $type ?>" data-task-customer="<?= $r['id'] ?>" data-task-key="<?= html_escape($r['kunci']) ?>">
							<td class="<?= UI_TD ?>">
								<a href="<?= site_url('customer/lihat/'.$r['id']) ?>" class="font-semibold text-ink-900 hover:text-accent-strong"><?= html_escape($r['nama_customer']) ?></a>							</td>
							<td class="<?= UI_TD ?> whitespace-nowrap">
								<span class="block font-semibold text-ink-900"><?= tanggal_indo($r['tanggal'], 'short') ?></span>
								<span class="block text-ink-600" data-task-when><?= $days($r['tanggal']) ?><?= $extra($type, $r) ?></span>
							</td>
							<td class="<?= UI_TD ?>">
								<div class="flex flex-wrap gap-1.5" data-task-status>
									<?= $fill ? $missing($r) : ($r['wa_setuju_pada'] ? $chip('Sudah izin WA', 'mint') : $chip('Belum ada izin WA', 'kuning')) ?>
								</div>
							</td>
							<td class="<?= UI_TD ?>">
								<div class="flex items-center gap-2">
									<?php if ($fill): ?>
										<a href="<?= site_url('customer/lihat/'.$r['id']) ?>#lengkapi" class="<?= UI_BTN_ACCENT_OUTLINE ?>" data-task-fill>Lengkapi</a>
									<?php else: ?>
										<?= followup_button($r, array('sumber' => $type,
											'kunci' => $r['kunci'], 'produk' => (string) $r['produk'], 'terakhir' => $r['terakhir'],
											'tanggal_cek' => $type === 'cek_kulit' ? $r['tanggal'] : NULL,
											'kulit' => isset($kulit[$r['id']]) ? $kulit[$r['id']] : NULL,
											'class' => UI_BTN_ACCENT_OUTLINE, 'icon' => '')) ?>
									<?php endif; ?>
									<button type="button" class="<?= UI_BTN_TEXT ?> text-ink-600 hover:text-ink-900"
										title="Sembunyikan tugas ini <?= isset($until[$type]) ? $until[$type] : 'sampai pelanggan belanja lagi' ?>"
										data-task-skip="<?= json_attr(array('customer_id' => $r['id'], 'jenis' => $type, 'kunci' => $r['kunci'])) ?>">Lewati</button>
								</div>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	</section>
	<?php endforeach; ?>

	<?php if ( ! empty($testers['total'])): ?>
	<section id="tugas-tester" class="<?= UI_CARD ?> scroll-mt-24" data-task-section="tester">
		<?= $head('Tester perlu tindakan', 'Exp ≤ '.Pdc_tester_model::EXP_DAYS.' hari, kondisi bermasalah, atau belum dicek lebih dari '
			.Pdc_tester_model::CHECK_DAYS.' hari.', $more('pdc/tester', 'tester', $testers['total'])) ?>
		<ul class="divide-y divide-line-100 border-t border-line-200">
			<?php foreach ($testers['rows'] as $tr): ?>
				<li class="px-5 py-3" data-task="tester" data-task-tester="<?= (int) $tr['id'] ?>">
					<a href="<?= site_url('pdc/tester/lihat/'.$tr['id']) ?>" class="font-semibold text-ink-900 hover:text-accent-strong"><?= html_escape($tr['nama_barang']) ?></a>
					<p class="text-sm text-ink-600"><?= html_escape(implode(' · ', $tr['alasan'])) ?></p>
				</li>
			<?php endforeach; ?>
		</ul>
	</section>
	<?php endif; ?>
</div>

<?php $this->load->view('pdc/_follow_up_modal'); ?>
<?= page_script('pdc-follow-up') ?>
<?= page_script('pdc-tugas') ?>
