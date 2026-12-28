<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Tab Pelanggan Analitik gabungan (PR 7A, Analitik_laporan::pelanggan): pembeli per sumber & yang belanja di lebih dari satu sumber
 * (angka saja — keputusan §2), pelanggan lama (_laporan_kembali, analitik.dampak), lalu bila Online terpilih: mulai menghilang
 * (pdc/_online_hilang) & area pembeli (pdc/_online_area). Halaman pelanggan Retail & PDC lengkap dibuka dari tautan bawah ($open).
 * Variabel: _kanal_kepala + $overlap (Sales_channel_model::overlap), $impact, $loyal & $loyal_prev, $open; Online: $f, $names, $gone,
 * $gone_rows, $gone_all, $areas, $crumbs
 */
$chs   = $kanal['channels'];
$color = Sales_channel::COLORS;
$dot   = function ($k) use ($color) { return '<span class="h-2.5 w-2.5 shrink-0 rounded-sm '.$color[$k].'" aria-hidden="true"></span>'; };
$src   = array('retail' => 'Retail', 'pdc' => 'Primaderma Center', 'online' => 'Online');
$combo = function ($k) use ($src) { return implode(' & ', array_map(function ($s) use ($src) { return $src[$s]; }, explode('+', $k))); };
$ov    = $overlap;
$many  = count($ov['per']) > 1;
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

<?php if ($many): ?>
	<section class="<?= UI_CARD ?> mb-6 min-w-0" aria-labelledby="ac-overlap-title" data-ac-overlap>
		<div class="border-b border-line-200 px-5 py-4">
			<p class="text-xs font-semibold uppercase tracking-wide text-accent-strong">Belanja di lebih dari satu tempat</p>
			<h2 id="ac-overlap-title" class="mt-0.5 text-lg font-semibold text-ink-900 text-balance" data-ac-lintas><?= $ov['pembeli']
				? '<span class="tabular text-accent-strong">'.angka($ov['lintas']).' dari '.angka($ov['pembeli']).'</span> pembeli belanja di 2 tempat atau lebih.'
				: 'Belum ada pembeli di periode ini.' ?></h2>
		</div>
		<ul class="grid gap-3 px-5 py-4 sm:grid-cols-3">
			<?php foreach ($ov['per'] as $s => $n): ?>
				<li class="min-w-0" data-ac-src="<?= $s ?>"><p class="flex items-center gap-2 text-sm text-ink-700"><?= $dot($s) ?><?= $src[$s] ?></p>
					<p class="text-xl font-semibold tabular text-ink-900"><?= angka($n) ?> <span class="text-sm font-normal text-ink-600">pembeli</span></p></li>
			<?php endforeach; ?>
		</ul>
		<?php if ($ov['combos']): ?>
			<ul class="space-y-3 border-t border-line-200 px-5 py-4">
				<?php foreach ($ov['combos'] as $k => $n): ?>
					<li data-ac-combo="<?= $k ?>">
						<p class="flex items-baseline justify-between gap-3 text-sm"><span class="text-ink-900"><?= $combo($k) ?></span>
							<span class="font-semibold tabular text-ink-900" data-ac-combo-n><?= angka($n) ?></span></p>
						<span class="mt-1 flex h-2 gap-0.5 overflow-hidden rounded-full" style="width: <?= round($n * 100 / max($ov['combos']), 1) ?>%"
							aria-hidden="true"><?php foreach (explode('+', $k) as $s): ?><span class="flex-1 <?= $color[$s] ?>"></span><?php endforeach; ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
		<p class="border-t border-line-200 px-5 py-3 text-sm text-ink-700">Pembeli dikenali lewat Data Customer (dipakai Retail & Primaderma
			Center); pembeli online ikut dihitung bila sudah ditautkan ke customer. Pembeli umum kasir tidak dihitung.</p>
	</section>
<?php endif; ?>
<?php if ($impact): ?><div class="mb-6"><?php $this->load->view('analitik/_laporan_kembali', compact('dot', 'color')); ?></div><?php endif; ?>

<?php if (isset($gone)): ?>
	<div class="mb-6 grid gap-6 xl:grid-cols-2 xl:items-start">
		<?php $this->load->view('pdc/_online_hilang'); ?>
		<?php $this->load->view('pdc/_online_area', array('url' => $url)); ?>
	</div>
<?php endif; ?>

<?php if ($more): ?>
	<p class="text-sm text-ink-600 print:hidden" data-ac-more>Rincian per kanal (kohort, perpindahan segmen, saring untuk follow up):
		<?= implode(' · ', array_map(function ($label, $href) {
			return '<a href="'.$href.'" class="font-medium text-accent-strong hover:underline">'.$label.'</a>'; }, array_keys($more), $more)) ?></p>
<?php endif; ?>
