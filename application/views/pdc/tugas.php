<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Tugas Hari Ini Primaderma Center (Pdc_tugas, migrasi 075 & 076). Variabel: $only (grup yang dibuka penuh atau ''), $due &
 * $due_total (follow up jatuh tempo), $tasks (grup => rows, total, group [judul, keterangan, template_id] — Pdc_task_model;
 * grup "aturan_<id>" = aturan N hari setelah belanja; grup "lengkapi" = data belum lengkap, migrasi 077; grup "habis" = barang
 * hampir habis per pelanggan & barang, migrasi 080), $testers (rows & total tester perlu tindakan, migrasi 081; NULL = tanpa izin),
 * $fu_templates, $fu_ba
 */
$days = function ($date) {
	$d = (int) ((strtotime($date) - strtotime(date('Y-m-d'))) / 86400);
	return $d === 0 ? 'hari ini' : ($d === 1 ? 'besok' : ($d > 0 ? $d.' hari lagi' : ($d === -1 ? 'kemarin' : angka(-$d).' hari lalu')));
};
$info = function ($type, array $r) use ($days) {
	$day = tanggal_indo($r['tanggal'], 'short');
	if ($type === 'ulang_tahun') {
		$age = (int) substr($r['tanggal'], 0, 4) - (int) substr($r['tanggal_lahir'], 0, 4);
		return 'Ulang tahun '.$day.' ('.$days($r['tanggal']).') · '.$age.' tahun';
	}
	if ($type === 'habis') {
		return html_escape($r['produk']).' · dibeli '.tanggal_indo($r['terakhir'], 'short').' · perkiraan habis '.$days($r['tanggal']);
	}
	$text = ($type === 'baru' ? 'Belanja pertama ' : 'Terakhir belanja ').$day.' · '.$days($r['tanggal']);
	return $type === 'lengkapi' ? $text.' · belum ada '.implode(', ', Pdc_customer_model::missing($r, $r)) : $text;
};
$empty = ! $due && ! array_filter(array_column($tasks, 'total')) && empty($testers['total']);
$until = array('ulang_tahun' => ' sampai ulang tahun berikutnya', 'baru' => '', 'habis' => ' sampai barang ini dibeli lagi');   // lainnya (aturan, perhatian): sampai belanja lagi
?>

<?= page_header('Tugas Hari Ini', 'Siapa yang perlu dihubungi hari ini. Tugas yang sudah di-follow up atau dilewati tidak muncul lagi.') ?>

<?php if ($only): ?>
	<p class="mb-4"><a href="<?= site_url('pdc/tugas') ?>" class="<?= UI_LINK ?>"><?= icon('arrow-left', 'h-4 w-4') ?> Semua tugas</a></p>
<?php endif; ?>

<?php if ($empty): ?>
	<section class="<?= UI_CARD ?>"><?= empty_state('Tidak ada tugas hari ini', 'Follow up yang direncanakan & pengingat pelanggan akan muncul di sini.', 'check-circle') ?></section>
<?php endif; ?>

<div class="grid grid-cols-1 gap-6 xl:grid-cols-2 xl:items-start">
	<?php if ($due): ?>
	<section class="<?= UI_CARD ?> xl:col-span-2" data-task-section="follow_up">
		<div class="flex flex-wrap items-baseline justify-between gap-2 border-b border-line-200 px-5 py-4">
			<div>
				<h2 class="text-base font-semibold text-ink-900">Follow up jatuh tempo <span class="text-sm font-normal tabular text-ink-600">(<?= angka($due_total) ?>)</span></h2>
				<p class="text-sm text-ink-600">Direncanakan hari ini atau terlambat — buka WhatsApp, kirim, lalu tandai terkirim.</p>
			</div>
			<?php if ($due_total > count($due)): ?><a href="<?= site_url('pdc/follow-up') ?>" class="<?= UI_LINK ?>">Lihat semua <?= icon('arrow-right', 'h-4 w-4') ?></a><?php endif; ?>
		</div>
		<ul class="divide-y divide-line-100">
			<?php foreach ($due as $fu) $this->load->view('pdc/_follow_up_item', array('fu' => $fu, 'show_customer' => TRUE)); ?>
		</ul>
	</section>
	<?php endif; ?>

	<?php if ( ! empty($testers['total'])): ?>
	<section class="<?= UI_CARD ?>" data-task-section="tester">
		<div class="flex flex-wrap items-baseline justify-between gap-2 border-b border-line-200 px-5 py-4">
			<div>
				<h2 class="text-base font-semibold text-ink-900">Tester perlu tindakan <span class="text-sm font-normal tabular text-ink-600" data-task-total>(<?= angka($testers['total']) ?>)</span></h2>
				<p class="text-sm text-ink-600">Exp ≤ <?= Pdc_tester_model::EXP_DAYS ?> hari, kondisi bermasalah, atau belum dicek <?= Pdc_tester_model::CHECK_DAYS ?> hari.</p>
			</div>
			<a href="<?= site_url('pdc/tester?perlu=1') ?>" class="<?= UI_LINK ?>" data-task-more>Buka Tester <?= icon('arrow-right', 'h-4 w-4') ?></a>
		</div>
		<ul class="divide-y divide-line-100">
			<?php foreach ($testers['rows'] as $tr): ?>
				<li class="px-5 py-3" data-task="tester" data-task-tester="<?= (int) $tr['id'] ?>">
					<a href="<?= site_url('pdc/tester/lihat/'.$tr['id']) ?>" class="font-medium text-ink-900 hover:text-accent-strong"><?= html_escape($tr['nama_barang']) ?></a>
					<p class="text-sm text-ink-600"><?= html_escape(implode(' · ', $tr['alasan'])) ?></p>
				</li>
			<?php endforeach; ?>
		</ul>
	</section>
	<?php endif; ?>

	<?php foreach ($tasks as $type => $t): if ( ! $t['total']) continue; list($title, $hint, $rule_tpl) = $t['group'];
		$rule = strpos($type, 'aturan_') === 0 ? substr($type, 7) : ''; ?>
	<section class="<?= UI_CARD ?><?= $only ? ' xl:col-span-2' : '' ?>" data-task-section="<?= $type ?>">
		<div class="flex flex-wrap items-baseline justify-between gap-2 border-b border-line-200 px-5 py-4">
			<div>
				<h2 class="text-base font-semibold text-ink-900"><?= $title ?> <span class="text-sm font-normal tabular text-ink-600" data-task-total>(<?= angka($t['total']) ?>)</span></h2>
				<p class="text-sm text-ink-600"><?= $hint ?></p>
			</div>
			<?php if ($t['total'] > count($t['rows'])): ?><a href="<?= site_url('pdc/tugas?bagian='.$type) ?>" class="<?= UI_LINK ?>" data-task-more>Lihat semua <?= icon('arrow-right', 'h-4 w-4') ?></a><?php endif; ?>
		</div>
		<ul class="divide-y divide-line-100">
			<?php foreach ($t['rows'] as $r): ?>
				<li class="flex flex-wrap items-center justify-between gap-3 px-5 py-3" data-task="<?= $type ?>" data-task-customer="<?= $r['id'] ?>" data-task-key="<?= html_escape($r['kunci']) ?>">
					<div class="min-w-0">
						<a href="<?= site_url('pdc/pelanggan/lihat/'.$r['id']) ?>" class="font-medium text-ink-900 hover:text-accent-strong"><?= html_escape($r['nama_customer']) ?></a>
						<p class="text-sm text-ink-600"><?= $info($type, $r) ?></p>
						<?php if ( ! $r['wa_setuju_pada'] && $type !== 'lengkapi'): ?><p class="text-xs text-brand-peach-800">Belum tercatat setuju WhatsApp</p><?php endif; ?>
					</div>
					<div class="flex shrink-0 flex-wrap gap-2">
						<?php if ($type === 'lengkapi'): ?>
							<a href="<?= site_url('pdc/pelanggan/lihat/'.$r['id']) ?>#lengkapi" class="<?= UI_BTN ?>" data-task-fill><?= icon('pencil', 'h-4 w-4') ?> Lengkapi</a>
						<?php else: ?>
							<?= followup_button($r, array('sumber' => $rule ? 'aturan' : $type, 'aturan_id' => $rule, 'template' => (string) $rule_tpl,
								'kunci' => $r['kunci'], 'produk' => (string) $r['produk'], 'terakhir' => $r['terakhir'])) ?>
						<?php endif; ?>
						<button type="button" class="<?= UI_BTN_TEXT ?> text-ink-600 hover:text-ink-900" data-confirm="Tugas ini tidak akan muncul lagi<?= isset($until[$type]) ? $until[$type] : ' sampai pelanggan belanja lagi' ?>."
							data-confirm-title="Lewati tugas?" data-confirm-ok="Lewati" data-confirm-tone="primary" data-confirm-url="pdc/tugas/lewati"
							data-confirm-data="<?= json_attr(array('customer_id' => $r['id'], 'jenis' => $type, 'kunci' => $r['kunci'])) ?>" data-task-skip>Lewati</button>
					</div>
				</li>
			<?php endforeach; ?>
		</ul>
	</section>
	<?php endforeach; ?>
</div>

<?php $this->load->view('pdc/_follow_up_modal'); ?>
<?= page_script('pdc-follow-up') ?>
