<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Tab Waktu Analitik gabungan (Analitik_laporan::waktu): kalimat ringkas, hari paling ramai per sumber (skala sendiri-sendiri karena
 * jumlahnya jauh berbeda), lalu peta hari × jam — Online selebar kartu (Shopee & Tokopedia terpilih dijumlah, jam pesanan dibuat),
 * Retail (LogBook berisi pembelian menurut jam kunjungan yang diisi BA) & Primaderma Center (jam transaksi kasir) berdampingan pada
 * sumbu jam buka bersama + kolom Luar (Sales_channel_model::open_grid). Variabel: _kanal_kepala + $heat (sumber => grid, hanya
 * sumber yang punya data)
 */
$chs     = $kanal['channels'];
$online  = array_values(array_intersect($chs, Sales_channel::of_group('online')));
$sources = array_filter(array(
	'retail' => in_array('retail', $chs, TRUE) ? array('Retail', 'LogBook', 'LogBook berisi pembelian menurut jam kunjungan yang diisi BA',
		Sales_channel::COLORS['retail']) : NULL,
	'pdc'    => in_array('pdc', $chs, TRUE) ? array('Primaderma Center', 'transaksi', 'Transaksi kasir menurut jam transaksi',
		Sales_channel::COLORS['pdc']) : NULL,
	'online' => $online ? array('Online', 'pesanan', implode(' & ', array_map('Sales_channel::label', $online))
		.' menurut jam pesanan dibuat (WIB)', Sales_channel::COLORS['online']) : NULL));
$few   = 50;   // di bawah ini satu-dua transaksi sudah menggeser sel teramai → peta diberi tanda "data sedikit"
$short = function ($d) { return mb_substr(Pdc_order_filter::DAYS[$d], 0, 3); };
$part  = function ($h) { return $h < 5 ? 'dini hari' : ($h < 11 ? 'pagi' : ($h < 15 ? 'siang' : ($h < 18 ? 'sore' : 'malam'))); };
$days  = $best = $peaks = array();
foreach ($sources as $src => $s) {
	$days[$src] = array_fill(1, 7, 0);
	if (isset($heat[$src])) foreach ($heat[$src]['cells'] as $d => $c) {
		$days[$src][$d] = array_sum($c) + (isset($heat[$src]['luar'][$d]) ? $heat[$src]['luar'][$d] : 0);
	}
	$best[$src]  = array_sum($days[$src]) ? array_keys($days[$src], max($days[$src])) : array();
	$peaks[$src] = isset($heat[$src]) ? Online_analytics_model::peak($heat[$src]) : NULL;
}
$lead = array();
foreach (array_filter($peaks) as $src => $p) $lead[] = '<b class="font-semibold text-ink-900">'.$sources[$src][0].'</b> paling ramai '
	.Pdc_order_filter::DAYS[$p['d']].' '.$part($p['h']).' ('.sprintf('%02d.00', $p['h']).')'
	.($best[$src] !== array($p['d']) ? ', hari teramai '.implode(' & ', array_map($short, $best[$src])) : '');
$occur = array_fill(1, 7, 0);
for ($t = strtotime($period['dari']); $t <= strtotime($period['sampai']); $t = strtotime('+1 day', $t)) $occur[(int) date('N', $t)]++;
$most  = array_keys($occur, max($occur));
$fair  = count($most) === 7 ? 'tiap hari muncul tepat '.max($occur).' kali'
	: implode(', ', array_map($short, $most)).' muncul '.max($occur).' kali, hari lain '.(max($occur) - 1).' kali';
$offline = array_diff_key($sources, array('online' => 1));
?>
<?php $this->load->view('analitik/_kanal_kepala', array('tab' => 'waktu')); ?>

<?php if ($lead): ?>
	<div class="mb-6 flex flex-col gap-2 rounded-lg border border-line-200 bg-white px-5 py-4 sm:flex-row sm:items-center sm:justify-between sm:gap-6"
		data-aw-lead>
		<p class="text-lg leading-snug text-ink-700 text-balance"><?= implode('. ', $lead) ?>.</p>
		<p class="shrink-0 text-xs text-ink-600 sm:max-w-[14rem] sm:text-right" data-aw-fair><?= str_replace(' '.date('Y'), '',
			rentang_tanggal($period['dari'], $period['sampai'])) ?>: <?= $fair ?></p>
	</div>
<?php endif; ?>

<section class="<?= UI_CARD ?> mb-6 min-w-0" aria-labelledby="aw-days-title" data-aw-days>
	<div class="border-b border-line-200 px-5 py-4">
		<h2 id="aw-days-title" class="text-base font-semibold text-ink-900">Hari paling ramai per kanal</h2>
		<p class="text-sm text-ink-600">Tiap kanal memakai skalanya sendiri — bandingkan polanya, bukan panjang batang antar-kanal.</p>
	</div>
	<div class="grid divide-y divide-line-200 md:divide-x md:divide-y-0 <?= array(1 => '', 2 => 'md:grid-cols-2', 3 => 'md:grid-cols-3')[count($sources)] ?>">
		<?php foreach ($days as $src => $per): $s = $sources[$src]; $total = array_sum($per); $top = max(1, max($per)); ?>
			<div class="flex min-w-0 flex-col px-5 py-4" data-aw-day-src="<?= $src ?>">
				<p class="mb-3 flex items-baseline gap-2 text-sm font-semibold text-ink-900">
					<span class="h-2.5 w-2.5 self-center rounded-sm <?= $s[3] ?>" aria-hidden="true"></span><?= $s[0] ?>
					<span class="text-xs font-medium text-ink-600"><?= $s[1] ?></span>
					<span class="ml-auto tabular" data-aw-day-total><?= angka($total) ?></span></p>
				<ul class="space-y-1.5">
					<?php foreach (Pdc_order_filter::DAYS as $d => $day): $on = in_array($d, $best[$src], TRUE); ?>
						<li class="flex items-center gap-3 text-sm <?= $on ? 'font-semibold text-ink-900' : 'text-ink-700' ?>" data-aw-day="<?= $src.'-'.$d ?>">
							<abbr title="<?= $day ?>" class="w-9 shrink-0 no-underline"><?= $short($d) ?></abbr>
							<span class="h-2.5 flex-1 overflow-hidden rounded-full bg-line-100" aria-hidden="true">
								<span class="block h-full rounded-full <?= $s[3] ?> <?= $on ? '' : 'opacity-40' ?>" style="width: <?= round($per[$d] * 100 / $top, 1) ?>%"></span></span>
							<span class="w-10 shrink-0 text-right tabular" data-aw-day-n><?= angka($per[$d]) ?></span>
						</li>
					<?php endforeach; ?>
				</ul>
				<p class="mt-auto pt-3 text-xs text-ink-600" data-aw-day-best><?= $total ? 'Paling ramai '.implode(' & ', array_map($short, $best[$src]))
					.' ('.angka(max($per)).' '.$s[1].') · rata-rata '.angka($total / array_sum($occur), 1).' per hari' : 'Belum ada '.$s[1].' di periode ini' ?></p>
			</div>
		<?php endforeach; ?>
	</div>
</section>

<?php foreach (array(array_intersect_key($sources, array('online' => 1)), $offline) as $group): if ( ! $group) continue; ?>
	<div class="mb-6 grid gap-6 <?= count($group) > 1 ? 'xl:grid-cols-2' : '' ?>">
		<?php foreach ($group as $src => $s): $grid = isset($heat[$src]) ? $heat[$src] : NULL; $p = $peaks[$src]; ?>
			<section class="<?= UI_CARD ?> min-w-0" aria-labelledby="aw-<?= $src ?>-title" data-aw-source="<?= $src ?>">
				<div class="flex flex-wrap items-start justify-between gap-x-4 gap-y-1 border-b border-line-200 px-5 py-4">
					<div class="min-w-0">
						<h2 id="aw-<?= $src ?>-title" class="flex items-center gap-2 text-base font-semibold text-ink-900">
							<span class="h-2.5 w-2.5 rounded-sm <?= $s[3] ?>" aria-hidden="true"></span><?= $s[0] ?>
							<?php if ($src !== 'online'): ?><span class="text-xs font-medium text-ink-600"><?= Sales_channel::GROUPS['offline'] ?></span><?php endif; ?>
							<?php if (array_sum($days[$src]) && array_sum($days[$src]) < $few): ?>
								<span class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-900" data-aw-few
									title="Kurang dari <?= $few ?> <?= $s[1] ?> — pola jam mudah berubah">data sedikit</span>
							<?php endif; ?></h2>
						<p class="text-sm text-ink-600"><?= html_escape($s[2]) ?></p>
					</div>
					<?php if ($p): ?><p class="text-sm font-medium text-ink-900" data-aw-peak>Paling ramai <?= Pdc_order_filter::DAYS[$p['d']] ?>
						<?= sprintf('%02d.00', $p['h']) ?> · <?= angka($p['n']).' '.$s[1] ?></p><?php endif; ?>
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
<?php endforeach; ?>
<?php if ($offline): list($from, $to) = Sales_channel_model::OPEN_HOURS; ?>
	<p class="-mt-3 mb-6 text-xs text-ink-600" data-aw-axis><?= count($offline) > 1 ? 'Retail dan Primaderma Center memakai sumbu jam yang sama ('
		.sprintf('%02d–%02d', $from, $to).') supaya bisa dibandingkan. ' : 'Sumbu jam '.sprintf('%02d–%02d', $from, $to).' = jam buka toko. ' ?>Kolom
		<b class="font-semibold text-amber-800">Luar</b> = di luar jam buka toko (sebelum <?= sprintf('%02d.00', $from) ?> atau setelah
		<?= sprintf('%02d.59', $to) ?>) dan tidak ikut skala warna.</p>
<?php endif; ?>
