<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Isi laporan Mark-Vu (pratinjau & halaman hasil). Variabel: $d (Markvu_report::normalize — tanggal, nomor_cek, skor, usia_kulit,
 * masalah_utama, permukaan, dalam, rincian, teks). Teks vendor selalu di-escape; foto menyusul (Tahap 2).
 */
$groups = array('permukaan' => 'Permukaan kulit', 'dalam' => 'Lapisan dalam');
$tile   = function ($label, $value, $attr) {
	return '<div class="rounded-lg border border-line-200 bg-white p-4" '.$attr.'><p class="text-xs font-medium text-ink-600">'.$label.'</p>'
		.'<p class="mt-1 text-2xl font-semibold tabular text-ink-900">'.$value.'</p></div>';
};
$texts = array('kesimpulan' => 'Kesimpulan', 'perhatian' => 'Yang perlu diperhatikan', 'saran' => 'Saran perawatan');
?>
<div class="space-y-6" data-markvu-hasil>
	<div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
		<?= $tile('Skor kulit', $d['skor'] !== NULL ? (int) $d['skor'].'<span class="text-sm font-normal text-ink-600"> / 100</span>' : '—', 'data-markvu-skor') ?>
		<?= $tile('Usia kulit', $d['usia_kulit'] !== NULL ? (int) $d['usia_kulit'].'<span class="text-sm font-normal text-ink-600"> tahun</span>' : '—', 'data-markvu-usia') ?>
		<?= $tile('Masalah utama', '<span class="text-lg">'.html_escape($d['masalah_utama'] !== '' ? $d['masalah_utama'] : '—').'</span>', 'data-markvu-masalah') ?>
		<?= $tile('Tanggal cek', '<span class="text-lg">'.tanggal_indo($d['tanggal'], 'short').'</span>', 'data-markvu-tanggal') ?>
	</div>

	<div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
		<?php foreach ($groups as $key => $title): ?>
			<section class="<?= UI_CARD ?> p-5" data-markvu-group="<?= $key ?>">
				<h3 class="text-base font-semibold text-ink-900"><?= $title ?></h3>
				<?php if ( ! $d[$key]): ?>
					<p class="mt-3 text-sm text-ink-600">Tidak ada di laporan.</p>
				<?php else: ?>
					<ul class="mt-3 space-y-3">
						<?php foreach ($d[$key] as $s): ?>
							<li data-markvu-score="<?= html_escape($s['kode']) ?>">
								<div class="flex items-center justify-between gap-2 text-sm">
									<span class="min-w-0 truncate font-medium text-ink-900"><?= html_escape($s['nama']) ?></span>
									<span class="flex shrink-0 items-center gap-2"><?= markvu_level_badge($s['tingkat'], $s['keterangan']) ?>
										<b class="w-8 text-right tabular text-ink-900"><?= (int) $s['nilai'] ?></b></span>
								</div>
								<div class="mt-1.5 h-2 overflow-hidden rounded-full bg-line-100" role="img" aria-label="<?= html_escape($s['nama']).' '.(int) $s['nilai'] ?> dari 100">
									<div class="h-full rounded-full <?= markvu_bar_class($s['tingkat']) ?>" style="width: <?= max(2, (int) $s['nilai']) ?>%"></div>
								</div>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</section>
		<?php endforeach; ?>
	</div>

	<?php if ($d['rincian']): ?>
		<section class="<?= UI_CARD ?> divide-y divide-line-100" data-markvu-rincian>
			<?php foreach ($d['rincian'] as $key => $r): ?>
				<details class="group p-5" data-markvu-detail="<?= $key ?>">
					<summary class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-3">
						<span class="min-w-0">
							<span class="block font-medium text-ink-900"><?= html_escape($r['nama']) ?></span>
							<?php if ($r['ringkas'] !== ''): ?><span class="block text-sm text-ink-600"><?= html_escape($r['ringkas']) ?></span><?php endif; ?>
						</span>
						<span class="flex shrink-0 items-center gap-2"><?= markvu_level_badge($r['tingkat']) ?>
							<?php if ($r['nilai'] !== NULL): ?><b class="tabular text-ink-900"><?= (int) $r['nilai'] ?>%</b><?php endif; ?>
							<?= icon('chevron-down', 'h-4 w-4 text-ink-500 transition-transform group-open:rotate-180') ?></span>
					</summary>
					<?php foreach (array('uraian' => '', 'perhatian' => 'Perhatian: ') as $k => $prefix): if ($r[$k] === '') continue; ?>
						<p class="mt-3 whitespace-pre-line text-sm text-ink-700"><?= $prefix ? '<b class="font-medium text-ink-900">'.$prefix.'</b>' : '' ?><?= html_escape($r[$k]) ?></p>
					<?php endforeach; ?>
				</details>
			<?php endforeach; ?>
		</section>
	<?php endif; ?>

	<?php $shown = array_filter($d['teks'], 'strlen'); ?>
	<?php if ($shown): ?>
		<section class="<?= UI_CARD ?> space-y-4 p-5" data-markvu-teks>
			<?php foreach ($shown as $key => $t): ?>
				<div>
					<h3 class="text-sm font-semibold text-ink-900"><?= $texts[$key] ?></h3>
					<p class="mt-1 whitespace-pre-line text-sm text-ink-700"><?= html_escape($t) ?></p>
				</div>
			<?php endforeach; ?>
		</section>
	<?php endif; ?>
</div>
