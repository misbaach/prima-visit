<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Bulan tanpa target: ajakan Atur target (+ Salin dari bulan lalu bila ada) dan realisasi apa adanya per BA untuk keempat KPI.
 * Variabel dari index.php: $month, $name, $atur, $time, $entities, $reals, $prev, $prev_count, $tab_kpis.
 */
$prev_name = tanggal_indo($prev, 'bulan');
$value = function ($m, array $re) {
	$zero = (float) $re[$m] == 0;
	return '<span class="'.($zero ? 'text-ink-500' : 'font-semibold text-ink-900').'">'.format_kpi($m, $re[$m]).'</span>';
};
$extra = function ($m, array $re) {
	return $m === 'konsumen' && $re['konsumen'] ? ' <span class="text-sm font-normal text-ink-600">'.$re['konsumen_baru'].' baru · '.$re['konsumen_loyal'].' loyal</span>' : '';
};
?>
<section class="<?= UI_CARD ?> mb-5 flex flex-col gap-4 p-5 sm:flex-row sm:items-center sm:gap-5" data-target-empty>
	<span class="hidden h-14 w-14 shrink-0 place-items-center rounded-xl bg-brand-pink-50 text-accent sm:grid" aria-hidden="true"><?= icon('trend-up', 'h-7 w-7') ?></span>
	<div class="min-w-0 flex-1">
		<h2 class="text-lg font-semibold text-ink-900"><?= $name ?> belum punya target</h2>
		<p class="mt-1 text-sm text-ink-700">Tanpa target, Performa BA hanya bisa membandingkan BA satu sama lain, bukan mengukur apakah mereka cukup.
			<?php if ($time['current']): ?>Bulan sudah berjalan <?= $time['elapsed'] ?> dari <?= $time['days'] ?> hari.<?php endif; ?></p>
	</div>
	<div class="flex shrink-0 flex-col gap-2 sm:items-end">
		<a href="<?= $atur ?>" class="<?= UI_BTN_PRIMARY ?>">Atur target <?= $name ?></a>
		<?php if ($prev_count): ?>
			<button type="button" class="<?= UI_BTN ?>" data-copy-prev data-confirm-title="Salin target bulan lalu?" data-confirm-ok="Salin" data-confirm-tone="primary"
				data-confirm-url="target/salin" data-confirm-data='{"periode":"<?= substr($periode, 0, 7) ?>"}'
				data-confirm="Target BA dari <?= $prev_name ?> akan disalin ke <?= $month ?> untuk BA yang belum punya target. Target yang sudah ada tidak diubah.">
				<?= icon('refresh', 'h-4 w-4') ?> Salin dari <?= $prev_name ?></button>
		<?php endif; ?>
	</div>
</section>

<?php $this->load->view('target/_kpi_tabs'); ?>

<section class="<?= UI_CARD ?> overflow-hidden" aria-labelledby="realisasi-title">
	<h2 id="realisasi-title" class="border-b border-line-200 px-5 py-4 text-base font-semibold text-ink-900">Realisasi <?= $name ?> <span class="font-normal text-ink-600">(belum ada target)</span></h2>
	<div class="hidden overflow-x-auto lg:block">
		<table class="min-w-full text-sm" id="target-table">
			<thead class="bg-paper text-sm text-ink-600">
				<tr class="border-b border-line-200">
					<th scope="col" class="px-5 py-3 text-left font-medium">Beauty Advisor</th>
					<?php foreach ($tab_kpis as $m): ?><th scope="col" class="px-5 py-3 text-right font-medium"><?= Target_presenter::LABEL[$m] ?></th><?php endforeach; ?>
				</tr>
			</thead>
			<tbody class="divide-y divide-line-100">
				<?php foreach ($entities as $id => $e): $re = $reals[$id]; ?>
					<tr data-entity="<?= $id ?>" data-konsumen="<?= $re['konsumen'] ?>" data-baru="<?= $re['konsumen_baru'] ?>" data-loyal="<?= $re['konsumen_loyal'] ?>">
						<td class="px-5 py-4"><div class="flex items-center gap-3"><?= avatar($e['nama'], 'h-10 w-10 text-sm') ?>
							<div class="min-w-0"><p class="font-semibold text-ink-900"><?= html_escape($e['nama']) ?></p><p class="text-sm text-ink-600"><?= html_escape($e['sub']) ?></p></div></div></td>
						<?php foreach ($tab_kpis as $m): ?>
							<td class="whitespace-nowrap px-5 py-4 text-right text-base tabular" data-cell="<?= $m ?>"><?= $value($m, $re).$extra($m, $re) ?></td>
						<?php endforeach; ?>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php foreach ($tab_kpis as $i => $m): ?>
		<ul class="divide-y divide-line-100 lg:hidden <?= $i ? 'max-lg:hidden' : '' ?>" data-kpi-panel="<?= $m ?>">
			<?php foreach ($entities as $id => $e): ?>
				<li class="flex items-center gap-3 px-4 py-3.5" data-ba="<?= $id ?>"><?= avatar($e['nama'], 'h-10 w-10 text-sm') ?>
					<div class="min-w-0 flex-1"><p class="font-semibold text-ink-900"><?= html_escape($e['nama']) ?></p><p class="text-sm text-ink-600"><?= html_escape($e['sub']) ?></p></div>
					<span class="shrink-0 text-base tabular"><?= $value($m, $reals[$id]) ?></span></li>
			<?php endforeach; ?>
		</ul>
	<?php endforeach; ?>
	<?php if ( ! $entities): ?><?= empty_state('Tidak ada BA', 'Tidak ada BA aktif yang cocok dengan saringan.') ?><?php endif; ?>
</section>
