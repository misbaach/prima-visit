<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Tab Waktu Analitik gabungan (PR 6, Analitik_laporan::waktu): peta hari × jam per sumber karena artinya berbeda — Retail = LogBook
 * berisi pembelian menurut jam kunjungan yang diisi BA, Primaderma Center = jam transaksi kasir, Online = jam pesanan dibuat
 * (Shopee & Tokopedia terpilih dijumlah); lalu pesanan per hari dalam seminggu bertumpuk per sumber. Variabel: _kanal_kepala +
 * $heat (sumber => Pdc_order_analytics_model::grid, hanya sumber yang punya data)
 */
$chs     = $kanal['channels'];
$online  = array_values(array_intersect($chs, Sales_channel::of_group('online')));
$sources = array_filter(array(
	'retail' => in_array('retail', $chs, TRUE) ? array('Retail', 'LogBook', 'LogBook berisi pembelian menurut jam kunjungan yang diisi BA',
		Sales_channel::COLORS['retail']) : NULL,
	'pdc'    => in_array('pdc', $chs, TRUE) ? array('Primaderma Center', 'transaksi', 'Transaksi kasir menurut jam transaksi',
		Sales_channel::COLORS['pdc']) : NULL,
	'online' => $online ? array('Online', 'pesanan', implode(' & ', array_map('Sales_channel::label', $online)).' menurut jam pesanan dibuat',
		Sales_channel::COLORS['online']) : NULL));
$per_day = function ($src) use ($heat) { return isset($heat[$src]) ? array_map('array_sum', $heat[$src]['cells']) : array_fill(1, 7, 0); };
$days    = array_map($per_day, array_combine(array_keys($sources), array_keys($sources)));
$busiest = max(1, max(array_map(function ($d) use ($days) { return array_sum(array_column($days, $d)); }, range(1, 7))));
?>
<?php $this->load->view('analitik/_kanal_kepala', array('tab' => 'waktu')); ?>

<div class="mb-6 grid gap-6 <?= count($sources) > 1 ? 'xl:grid-cols-2' : '' ?>">
	<?php foreach ($sources as $src => $s): $grid = isset($heat[$src]) ? $heat[$src] : NULL; ?>
		<section class="<?= UI_CARD ?> min-w-0" aria-labelledby="aw-<?= $src ?>-title" data-aw-source="<?= $src ?>">
			<div class="border-b border-line-200 px-5 py-4">
				<h2 id="aw-<?= $src ?>-title" class="flex items-center gap-2 text-base font-semibold text-ink-900">
					<span class="h-2.5 w-2.5 rounded-sm <?= $s[3] ?>" aria-hidden="true"></span><?= $s[0] ?>
					<span class="text-xs font-medium text-ink-600"><?= Sales_channel::GROUPS[$src === 'online' ? 'online' : 'offline'] ?></span></h2>
				<p class="text-sm text-ink-600"><?= html_escape($s[2]) ?>.
					<?php if ($grid): ?><span class="font-medium text-ink-900" data-aw-peak><?= Online_analytics_model::peak_text($grid, $s[1]) ?></span><?php endif; ?></p>
			</div>
			<?php if ( ! $grid): ?>
				<?= empty_state('Belum ada '.$s[1], 'Tidak ada '.$s[1].' '.$s[0].' di periode ini.', 'clock') ?>
			<?php else: ?>
				<?php $this->load->view('pdc/_peta_jam', array('heat' => $grid, 'unit' => $s[1], 'name' => 'aw-'.$src,
					'label' => 'Peta '.$s[1].' '.$s[0].' per hari dan jam', 'href' => NULL)); ?>
			<?php endif; ?>
		</section>
	<?php endforeach; ?>
</div>

<section class="<?= UI_CARD ?> mb-6 min-w-0" aria-labelledby="aw-days-title" data-aw-days>
	<div class="border-b border-line-200 px-5 py-4">
		<h2 id="aw-days-title" class="text-base font-semibold text-ink-900">Per hari dalam seminggu</h2>
		<p class="text-sm text-ink-600">Jumlah di periode ini · <?= html_escape(implode(', ', array_map(function ($s) { return $s[0].' = '.$s[1]; }, $sources))) ?></p>
	</div>
	<ul class="space-y-2 px-5 py-4">
		<?php foreach (Pdc_order_filter::DAYS as $d => $day): $total = array_sum(array_column($days, $d)); ?>
			<li class="flex items-center gap-3 text-sm" data-aw-day="<?= $d ?>">
				<span class="w-14 shrink-0 font-medium text-ink-700"><?= mb_substr($day, 0, 3) ?></span>
				<span class="flex h-3 flex-1 overflow-hidden rounded-full bg-line-100" aria-hidden="true">
					<span class="flex h-full gap-0.5" style="width: <?= round($total * 100 / $busiest, 1) ?>%">
						<?php foreach ($days as $src => $per): if ( ! $per[$d]) continue; ?>
							<span class="<?= $sources[$src][3] ?>" style="flex: <?= $per[$d] ?> 1 0%" title="<?= $sources[$src][0].' '.angka($per[$d]) ?>"></span>
						<?php endforeach; ?>
					</span>
				</span>
				<span class="w-40 shrink-0 text-right text-xs tabular text-ink-700" data-aw-day-n><?= implode(' · ', array_map(function ($src) use ($days, $d) {
					return angka($days[$src][$d]); }, array_keys($days))) ?></span>
			</li>
		<?php endforeach; ?>
	</ul>
	<?php if (count($sources) > 1): ?>
		<p class="flex flex-wrap gap-x-4 gap-y-1 border-t border-line-200 px-5 py-3 text-xs text-ink-600">
			<?php foreach ($sources as $s): ?><span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm <?= $s[3] ?>"
				aria-hidden="true"></span><?= $s[0] ?></span><?php endforeach; ?>
		</p>
	<?php endif; ?>
</section>
