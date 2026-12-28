<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Tab Pelanggan Analitik gabungan (PR 7A, Analitik_laporan::pelanggan; revisi UI 28 Des 2026): kalimat ringkasan, pelanggan lama
 * (_laporan_kembali, analitik.dampak) di samping pembeli per sumber + satu baris yang belanja di lebih dari satu sumber, lalu bila
 * Online terpilih: mulai menghilang (pdc/_online_hilang) & area pembeli (pdc/_online_area). Halaman pelanggan Retail & PDC lengkap
 * dibuka dari tautan bawah ($open).
 * Variabel: _kanal_kepala + $period, $overlap (Sales_channel_model::overlap), $impact, $loyal & $loyal_prev, $open; Online: $f, $names,
 * $gone, $gone_rows, $gone_all, $areas, $crumbs
 */
$color = Sales_channel::COLORS;
$dot   = function ($k) use ($color) { return '<span class="h-2.5 w-2.5 shrink-0 rounded-sm '.$color[$k].'" aria-hidden="true"></span>'; };
$src   = array('retail' => 'Retail', 'pdc' => 'Primaderma Center', 'online' => 'Online');
$ov    = $overlap;
$many  = count($ov['per']) > 1;
$l     = $impact ? Online_analytics_model::loyal($loyal, $loyal_prev) : NULL;
$b     = function ($s) { return '<b class="font-semibold text-ink-900">'.$s.'</b>'; };
$short = function ($a, $z) { return str_replace(' '.date('Y'), '', rentang_tanggal($a, $z)); };   // tahun lalu tetap tertulis
$pct   = function ($n) use ($ov) { return $ov['pembeli'] ? $n * 100 / $ov['pembeli'] : 0; };
$keep  = $query + ($kanal['pick'] === Sales_channel::ALL ? array() : array('kanal' => $kanal['pick']));
$url   = isset($gone) ? function (array $over = array()) use ($base, $keep, $f, $areas) {
	$now = array('provinsi' => $f['provinsi'], 'kota' => $f['kota'], 'area' => $areas['sort'] === 'pembeli' ? '' : $areas['sort']);
	return site_url($base).'?'.http_build_query(array_filter(array_merge($keep + $now, $over), 'strlen'));
} : NULL;
$more  = array_filter(array(
	'Pelanggan Retail' => $open['retail'] && isset($ov['per']['retail']) ? site_url('analitik/pelanggan').'?'.http_build_query($query) : NULL,
	'Pelanggan Primaderma Center' => $open['pdc'] && isset($ov['per']['pdc'])
		? site_url('pdc/analitik/pelanggan').'?'.http_build_query($query) : NULL,
	'Daftar pembeli Online' => $open['online'] && isset($ov['per']['online']) ? site_url('pdc/online') : NULL));
?>
<?php $this->load->view('analitik/_kanal_kepala', array('tab' => 'pelanggan')); ?>

<?php if ( ! $many && ! $impact && ! isset($gone)): ?>
	<?= empty_state('Pilih Semua', 'Kartu pelanggan membandingkan beberapa kanal — pilih Semua untuk melihatnya.', 'users') ?>
<?php endif; ?>

<?php if (($many || $impact || isset($gone)) && $ov['pembeli']): ?>
	<div class="mb-6 flex flex-col gap-2 rounded-lg border border-line-200 bg-white px-5 py-4 sm:flex-row sm:items-center sm:justify-between sm:gap-6"
		data-ac-lead>
		<p class="text-lg leading-snug text-ink-700 text-balance"><?= $b(angka($ov['pembeli']).' pembeli') ?> periode ini<?php if ($l && $l['ten'] !== NULL): ?>,
			<?= $b($l['ten'].' dari 10') ?> pelanggan lama<?= $l['pct_prev'] !== NULL ? ' (periode lalu '.round($l['pct_prev']).'%)' : '' ?><?php endif; ?>.
			<?php if ( ! empty($gone)): ?><?= $b(angka($gone).' pembeli online') ?> sudah lewat 2× jarak belanja biasanya dan <?= Online_buyer_model::GONE_DAYS ?> hari.<?php endif; ?></p>
		<p class="shrink-0 text-xs text-ink-600 sm:text-right"><?= $short($period['dari'], $period['sampai']) ?> vs
			<span class="sm:block"><?= $short($period['prev_dari'], $period['prev_sampai']) ?></span></p>
	</div>
<?php endif; ?>

<?php if ($many || $impact): ?>
<div class="mb-6 grid grid-cols-1 gap-6 <?= $many && $impact ? 'xl:grid-cols-[minmax(0,7fr)_minmax(0,5fr)]' : '' ?>">
	<?php if ($impact) $this->load->view('analitik/_laporan_kembali', compact('dot', 'color') + array('loyal_split' => TRUE)); ?>
	<?php if ($many): ?>
		<section class="<?= UI_CARD ?> flex min-w-0 flex-col" aria-labelledby="ac-overlap-title" data-ac-overlap>
			<div class="flex items-start justify-between gap-3 border-b border-line-200 px-5 py-4">
				<div class="min-w-0">
					<h2 id="ac-overlap-title" class="text-base font-semibold text-ink-900">Pembeli per kanal</h2>
					<p class="text-sm text-ink-600">dihitung sekali per orang</p>
				</div>
				<p class="text-right"><span class="block text-2xl font-semibold tabular text-ink-900" data-ac-total><?= angka($ov['pembeli']) ?></span>
					<span class="text-xs text-ink-600">total pembeli</span></p>
			</div>
			<table class="w-full text-sm">
				<thead class="text-xs text-ink-600">
					<tr><th scope="col" class="px-5 pb-1 pt-4 text-left font-medium" colspan="2">Kanal</th>
						<th scope="col" class="pb-1 pl-4 pt-4 text-right font-medium">Orang</th><th scope="col" class="px-5 pb-1 pt-4 text-right font-medium">Porsi</th></tr>
				</thead>
				<tbody>
					<?php foreach ($ov['per'] as $s => $n): ?>
						<tr data-ac-src="<?= $s ?>">
							<th scope="row" class="py-3 pl-5 pr-3 text-left font-medium text-ink-900"><span class="flex items-center gap-2 whitespace-nowrap"><?=
								$dot($s) ?><?= $src[$s] ?></span></th>
							<td class="w-full py-3"><span class="block h-2.5 overflow-hidden rounded-full bg-line-100" aria-hidden="true"><span
								class="block h-full rounded-full <?= $color[$s] ?>" style="width: <?= $n ? max(1, round($pct($n), 1)) : 0 ?>%"></span></span></td>
							<td class="py-3 pl-4 text-right text-base font-semibold tabular text-ink-900" data-ac-src-n><?= angka($n) ?></td>
							<td class="px-5 py-3 text-right tabular text-ink-600"><?= angka($pct($n), 1) ?>%</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<p class="mt-auto border-t border-line-200 px-5 py-3 text-xs text-ink-600"><span data-ac-lintas><?= $ov['pembeli']
				? $b(angka($ov['lintas']).' dari '.angka($ov['pembeli'])).' pembeli belanja di 2 tempat atau lebih.' : 'Belum ada pembeli di periode ini.' ?></span>
				Batang berskala sama; pembeli online ikut bila tertaut ke Data Customer.</p>
		</section>
	<?php endif; ?>
</div>
<?php endif; ?>

<?php if (isset($gone)): ?>
	<div class="mb-6 grid gap-6 xl:grid-cols-[minmax(0,5fr)_minmax(0,7fr)]">
		<?php $this->load->view('pdc/_online_hilang'); ?>
		<?php $this->load->view('pdc/_online_area', array('url' => $url)); ?>
	</div>
<?php endif; ?>

<?php if ($more): ?>
	<p class="text-sm text-ink-600 print:hidden" data-ac-more>Rincian per kanal (kohort, perpindahan segmen, saring untuk follow up):
		<?= implode(' · ', array_map(function ($label, $href) {
			return '<a href="'.$href.'" class="font-medium text-accent-strong hover:underline">'.$label.'</a>'; }, array_keys($more), $more)) ?></p>
<?php endif; ?>
