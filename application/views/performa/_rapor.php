<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Rapor satu BA di Performa BA (revisi UI 25 Des 2026) — dirender di halaman (BA terpilih) dan lewat GET performa/rapor/<id>.
 * $r = baris board + 'p', $id, $rank & $of (peringkat di tab aktif), $weeks (Performance_model::weekly_consumers), $time,
 * $periode, $logbook & $follow_up (URL; NULL = tanpa izin).
 */
$name  = $r['ba']['nama_lengkap'];
$score = $r['target_score'];
$st    = Performance_presenter::status($score, $time, 'target');
$pill  = array('sesuai' => 'bg-brand-mint-50 text-brand-mint-800', 'sedikit' => 'bg-amber-50 text-amber-800', 'tertinggal' => 'bg-brand-pink-50 text-accent-strong');
$ring  = 2 * M_PI * 52;
$tiles = array(
	'konsumen'  => array('Data konsumen', angka($r['konsumen'])),
	'penjualan' => array('Nilai penjualan', rupiah_singkat($r['penjualan'])),
	'terjual'   => array('Unit terjual', angka($r['terjual'])),
	'konversi'  => array('Konversi', angka($r['konversi'], 1).'%'),
);
$top   = max(1, max(array_map('intval', array_column($weeks, 'nilai'))));
$link  = 'flex min-h-12 items-center justify-between gap-3 py-3 text-ink-900 hover:text-accent-strong';
?>
<div data-rapor="<?= (int) $id ?>">
	<span class="mx-auto mt-2 block h-1.5 w-10 rounded-full bg-line-300 xl:hidden" aria-hidden="true"></span>
	<div class="flex items-start gap-4 border-b border-line-200 px-5 pb-4 pt-3 xl:pt-5">
		<?= avatar($name, 'h-14 w-14 !bg-accent text-lg !text-white !ring-accent') ?>
		<div class="min-w-0 flex-1">
			<p class="text-sm font-medium text-accent-strong" data-rapor-rank>Rapor · peringkat <?= $rank ?> dari <?= $of ?></p>
			<h2 id="rapor-title" class="truncate text-xl font-semibold uppercase text-ink-900"><?= html_escape($name) ?></h2>
			<p class="truncate text-sm text-ink-600"><?= html_escape($r['ba']['kota'] ?: '-') ?></p>
		</div>
		<button type="button" class="<?= UI_ICON_BTN ?> -mr-2" data-rapor-close aria-label="Tutup rapor"><?= icon('x', 'h-5 w-5') ?></button>
	</div>

	<div class="space-y-6 p-5">
		<div class="flex items-center gap-4">
			<div class="relative h-28 w-28 shrink-0">
				<svg viewBox="0 0 120 120" class="h-full w-full -rotate-90" aria-hidden="true">
					<circle cx="60" cy="60" r="52" fill="none" stroke-width="11" class="stroke-line-100"></circle>
					<?php if ($score !== NULL): ?>
						<circle cx="60" cy="60" r="52" fill="none" stroke-width="11" stroke-linecap="round" class="stroke-accent"
							stroke-dasharray="<?= round($ring, 2) ?>" stroke-dashoffset="<?= round($ring * (1 - min(100, $score) / 100), 2) ?>"></circle>
					<?php endif; ?>
				</svg>
				<span class="absolute inset-0 grid place-items-center text-2xl font-semibold tabular text-ink-900" data-rapor-score><?= $score === NULL ? '—' : $score.'%' ?></span>
			</div>
			<div class="min-w-0">
				<p class="text-sm text-ink-600">Capaian target</p>
				<p class="font-semibold text-ink-900"><?= html_escape(Performance_presenter::sub($r, 'target')) ?></p>
				<?php if ($st): ?><span class="mt-1 inline-flex rounded-full px-2.5 py-0.5 text-sm font-medium <?= $pill[$st] ?>" data-rapor-status><?= Performance_presenter::STATUS[$st] ?></span><?php endif; ?>
				<p class="mt-1 text-sm text-ink-600"><?= html_escape(Performance_presenter::pace_note($r, $time)) ?></p>
			</div>
		</div>

		<dl class="grid grid-cols-2 gap-3">
			<?php foreach ($tiles as $metric => $t): $p = $r['pct'][$metric]; ?>
				<div class="rounded-lg bg-paper p-4" data-rapor-tile="<?= $metric ?>">
					<dt class="text-sm text-ink-600"><?= $t[0] ?></dt>
					<dd class="mt-0.5 text-2xl font-semibold tabular text-ink-900"><?= $t[1] ?></dd>
					<?php if ($p !== NULL): ?><dd class="mt-0.5 text-xs tabular text-ink-600"><?= $p ?>% dari <?= format_kpi($metric, $r['target'][$metric]) ?></dd><?php endif; ?>
				</div>
			<?php endforeach; ?>
		</dl>

		<section aria-labelledby="rapor-week">
			<h3 id="rapor-week" class="text-xs font-semibold uppercase tracking-wider text-ink-600">Data konsumen per minggu</h3>
			<div class="mt-4 flex h-36 items-end gap-3 border-b border-line-300" data-rapor-weeks>
				<?php foreach ($weeks as $w): ?>
					<div class="flex h-full flex-1 flex-col items-center justify-end gap-1">
						<span class="text-sm font-semibold tabular text-ink-900"><?= $w['nilai'] === NULL ? '' : angka($w['nilai']) ?></span>
						<span class="w-full max-w-[3.5rem] rounded-t <?= $w['berjalan'] ? 'bg-brand-pink-300' : 'bg-accent' ?>" style="height: <?= $w['nilai'] ? round($w['nilai'] / $top * 80) : 0 ?>%"></span>
					</div>
				<?php endforeach; ?>
			</div>
			<div class="mt-1.5 flex gap-3 text-center text-xs text-ink-600">
				<?php foreach ($weeks as $w): ?><span class="flex-1"><?= $w['label'] ?><?= $w['berjalan'] ? '<span class="block">(berjalan)</span>' : '' ?></span><?php endforeach; ?>
			</div>
			<table class="sr-only">
				<caption>Data konsumen per minggu</caption>
				<?php foreach ($weeks as $w): ?><tr><th scope="row"><?= $w['label'] ?></th><td><?= $w['nilai'] === NULL ? 'belum mulai' : $w['nilai'] ?></td></tr><?php endforeach; ?>
			</table>
		</section>

		<ul class="divide-y divide-line-100 border-t border-line-200" data-rapor-links>
			<li><a href="<?= $logbook ?>" class="<?= $link ?>">Riwayat LogBook <?= icon('chevron-right', 'h-4 w-4 text-ink-500') ?></a></li>
			<?php if ($follow_up): ?><li><a href="<?= $follow_up ?>" class="<?= $link ?>">Follow up <?= icon('chevron-right', 'h-4 w-4 text-ink-500') ?></a></li><?php endif; ?>
			<li><a href="<?= site_url('performa/ba/'.(int) $id).'?periode='.substr($periode, 0, 7) ?>" class="<?= $link ?>" data-rapor-detail>Lihat detail lengkap <?= icon('chevron-right', 'h-4 w-4 text-ink-500') ?></a></li>
		</ul>
	</div>
</div>
