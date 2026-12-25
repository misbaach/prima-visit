<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Bulan ber-target: kartu Waktu berjalan + total tim per KPI dipakai, lalu Capaian per BA (tabel di ≥ lg, daftar per tab KPI di bawahnya).
 * Variabel dari index.php: $kpis, $team, $rows, $reals, $entities, $targets, $time, $running, $pill, $bar, $tone, $tab_kpis.
 */
$grid = array(1 => 'lg:grid-cols-[minmax(0,16rem)_minmax(0,1fr)]', 2 => 'lg:grid-cols-[minmax(0,16rem)_repeat(2,minmax(0,1fr))]',
	3 => 'lg:grid-cols-[minmax(0,14rem)_repeat(3,minmax(0,1fr))]', 4 => 'lg:grid-cols-[minmax(0,12rem)_repeat(4,minmax(0,1fr))]');
$big  = count($kpis) > 2 ? 'text-2xl' : 'text-3xl';   // 3–4 kartu KPI sejajar: angka lebih kecil agar tidak terlipat
$pct  = function ($p) { return $p === NULL ? '—' : angka($p, $p < 10 && floor($p) != $p ? 1 : 0).'%'; };
$of   = function ($m, array $c) { return format_kpi($m, $c['real']).($c['goal'] === NULL ? '' : ' <span class="text-sm font-normal text-ink-600">/ '.format_kpi($m, $c['goal']).'</span>'); };
$legend = $running ? '<p class="flex items-center gap-2 text-sm text-ink-600"><span class="h-3.5 w-0.5 rounded-full bg-ink-900" aria-hidden="true"></span>'
	.'Garis = waktu berjalan '.$time['pct'].'%. Di kiri garis berarti tertinggal.</p>' : '';
?>
<?php $this->load->view('target/_kpi_tabs'); ?>

<section class="mb-5 grid gap-4 <?= $grid[count($kpis)] ?>" aria-label="Ringkasan tim">
	<?= stat_tile('Waktu berjalan', $time['pct'].'%', array('size' => $big, 'class' => 'hidden p-5 lg:block',
		'sub' => array($time['current'] ? 'hari ke-'.$time['elapsed'].' dari '.$time['days'] : ($time['elapsed'] ? 'Bulan selesai' : 'Belum mulai')))) ?>
	<?php foreach ($kpis as $i => $m): $t = $team[$m]; ?>
		<div class="<?= UI_CARD ?> flex flex-col p-5 <?= $i ? 'max-lg:hidden' : '' ?>" data-kpi-panel="<?= $m ?>" data-team="<?= $m ?>">
			<p class="text-sm text-ink-600"><?= Target_presenter::LABEL[$m] ?> · total tim</p>
			<p class="mt-1 font-semibold text-ink-900 tabular <?= $big ?>"><?= format_kpi($m, $t['real']) ?>
				<span class="whitespace-nowrap text-base font-normal text-ink-600">dari <?= format_kpi($m, $t['goal']) ?></span></p>
			<div class="mt-auto pt-1"><?= $bar($t, $m) ?></div>
			<div class="mt-2 flex items-baseline justify-between gap-3 text-sm">
				<p class="font-semibold <?= $t['status'] ? $tone($t['status'], 1) : 'text-ink-600' ?>"><?= $t['status'] ? Performance_presenter::STATUS[$t['status']] : 'Belum mulai' ?></p>
				<p class="text-base font-semibold text-ink-900 tabular"><?= $pct($t['pct']) ?></p>
			</div>
			<?php if ($legend): ?><div class="mt-3 lg:hidden"><?= $legend ?></div><?php endif; ?>
		</div>
	<?php endforeach; ?>
</section>

<section class="<?= UI_CARD ?> overflow-hidden" aria-labelledby="capaian-title">
	<div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 border-b border-line-200 px-5 py-4">
		<h2 id="capaian-title" class="text-base font-semibold text-ink-900">Capaian per BA</h2>
		<?php if ($legend): ?><div class="hidden lg:block"><?= $legend ?></div><?php endif; ?>
	</div>

	<div class="hidden overflow-x-auto lg:block">
		<table class="min-w-full text-sm" id="target-table">
			<thead class="bg-paper text-left text-sm text-ink-600">
				<tr class="border-b border-line-200">
					<th scope="col" class="px-5 py-3 font-medium">Beauty Advisor</th>
					<?php foreach ($kpis as $m): ?><th scope="col" class="px-4 py-3 font-medium"><?= Target_presenter::LABEL[$m] ?></th><?php endforeach; ?>
					<th scope="col" class="px-5 py-3 font-medium">Status</th>
				</tr>
			</thead>
			<tbody class="divide-y divide-line-100">
				<?php foreach ($entities as $id => $e): $r = $rows[$id]; $re = $reals[$id]; ?>
					<tr data-entity="<?= $id ?>" data-konsumen="<?= $re['konsumen'] ?>" data-baru="<?= $re['konsumen_baru'] ?>" data-loyal="<?= $re['konsumen_loyal'] ?>">
						<td class="px-5 py-4">
							<div class="flex items-center gap-3"><?= avatar($e['nama'], 'h-10 w-10 text-sm') ?>
								<div class="min-w-0"><p class="font-semibold text-ink-900"><?= html_escape($e['nama']) ?></p>
									<p class="text-sm text-ink-600"><?= html_escape($e['sub']) ?></p></div></div>
						</td>
						<?php foreach ($r['cells'] as $m => $c): ?>
							<td class="min-w-[11rem] px-4 py-4 align-middle" data-cell="<?= $m ?>">
								<?php if ($c['goal'] === NULL): ?>
									<p class="text-base font-semibold text-ink-900 tabular"><?= format_kpi($m, $c['real']) ?></p><p class="text-sm text-ink-600">Tanpa target</p>
								<?php else: ?>
									<div class="flex items-baseline justify-between gap-3 tabular"><p class="text-base font-semibold text-ink-900"><?= $of($m, $c) ?></p>
										<p class="font-semibold text-ink-900"><?= $pct($c['pct']) ?></p></div>
									<?= $bar($c, $m) ?>
								<?php endif; ?>
							</td>
						<?php endforeach; ?>
						<td class="px-5 py-4"><?= $pill($r['status']) ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>

	<?php foreach ($kpis as $i => $m): ?>
		<ul class="divide-y divide-line-100 lg:hidden <?= $i ? 'max-lg:hidden' : '' ?>" data-kpi-panel="<?= $m ?>">
			<?php foreach ($entities as $id => $e): $c = $rows[$id]['cells'][$m]; ?>
				<li class="flex gap-3 px-4 py-4" data-ba="<?= $id ?>">
					<?= avatar($e['nama'], 'h-10 w-10 text-sm') ?>
					<div class="min-w-0 flex-1">
						<div class="flex items-start justify-between gap-3">
							<div class="min-w-0"><p class="font-semibold text-ink-900"><?= html_escape($e['nama']) ?></p>
								<p class="text-sm text-ink-600"><?= html_escape($e['sub']) ?></p></div>
							<div class="shrink-0 text-right tabular"><p class="text-base font-semibold text-ink-900"><?= $of($m, $c) ?></p>
								<?= $c['goal'] === NULL ? '<p class="text-sm text-ink-600">Tanpa target</p>' : ($c['status'] ? '<p class="mt-1">'.$pill($c['status']).'</p>' : '') ?></div>
						</div>
						<?php if ($c['goal'] !== NULL): ?>
							<div class="mt-1 flex items-center gap-3"><div class="flex-1"><?= $bar($c, $m) ?></div>
								<span class="w-12 text-right text-sm font-semibold text-ink-900 tabular"><?= $pct($c['pct']) ?></span></div>
						<?php endif; ?>
					</div>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endforeach; ?>
	<?php if ( ! $entities): ?><?= empty_state('Tidak ada BA', 'Tidak ada BA aktif yang cocok dengan saringan.') ?><?php endif; ?>
</section>
