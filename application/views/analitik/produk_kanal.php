<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Tab Produk Analitik gabungan (PR 6, Analitik_laporan::produk; revisi UI 28 Des 2026): kalimat ringkasan, lalu semua barang di
 * kanal terpilih digabung per kode barang (atau per nama tanpa ukuran — Gabungkan varian): batang per kanal (warna
 * Sales_channel::COLORS, panjang relatif terhadap barang terbanyak), barang, vs periode lalu, selisih, porsi. Klik baris membuka
 * rincian per kanal sesuai izin ($detail): Retail /analitik/produk/<id>, Primaderma Center /pdc/analitik/barang?b=<kunci>, Online
 * tab Siklus & paket (/pdc/analitik/laporan/siklus/produk?kode=<kode>). Variabel: _kanal_kepala + $items (halaman ini), $total,
 * $sum (Sales_channel_model::item_summary), $top (barang terbanyak), $f (cari, urut, varian), $can_export, $page_no, $pages, $per_page
 */
$chs   = $kanal['channels'];
$keep  = $query + ($kanal['pick'] === Sales_channel::ALL ? array() : array('kanal' => $kanal['pick']));
$state = array_filter(array('cari' => $f['cari'], 'urut' => $f['urut'], 'varian' => $f['varian']), 'strlen');
$sort  = function ($u) use ($base, $keep, $state) {
	return site_url($base).'?'.http_build_query($keep + array_filter(array('urut' => $u) + $state, 'strlen'));
};
$short = array('retail' => 'R', 'pdc' => 'PDC', 'shopee' => 'S', 'tokopedia' => 'T');
$qty   = function ($v) { return angka(round($v, 2)); };
$pct   = function ($v) { return preg_replace('/,0$/', '', angka($v, 1)).'%'; };
$links = function (array $it) use ($detail, $query) {
	$out = array();
	if ($detail['retail'] && $it['id'] && ! empty($it['per']['retail'])) $out['Retail'] = site_url('analitik/produk/'.$it['id']).'?'
		.http_build_query($query);
	if ($detail['pdc'] && ! empty($it['per']['pdc'])) $out['Primaderma Center'] = site_url('pdc/analitik/barang').'?'
		.http_build_query(array('b' => $it['k']) + $query);
	$online = ! empty($it['per']['shopee']) || ! empty($it['per']['tokopedia']);
	if ($detail['online'] && $online && $it['k'][0] !== '#') $out['Online'] = site_url('pdc/analitik/laporan/siklus/produk').'?'
		.http_build_query(array('kode' => $it['k']));
	return $out;
};
$see   = function (array $links) {
	return implode(' · ', array_map(function ($label, $href) {
		return '<a href="'.$href.'" class="font-medium text-accent-strong hover:underline" data-ap-detail="'.html_escape($label).'">'.$label.'</a>';
	}, array_keys($links), $links));
};
$bar   = function (array $it) use ($top, $chs, $short, $qty) {
	$fill = '';
	foreach ($it['per'] as $c => $n) if ($n > 0) $fill .= '<span class="'.Sales_channel::COLORS[$c].'" style="flex: '.$n.' 1 0%" title="'
		.Sales_channel::label($c).' '.$qty($n).'"></span>';
	$per = array_filter($it['per'], function ($n) { return $n > 0; });   // teks selebar tetap: lintasan batang sama panjang di semua baris
	return '<span class="block h-2.5 min-w-[4rem] flex-1 overflow-hidden rounded-full bg-line-100" aria-hidden="true"><span class="flex h-full gap-px"'
		.' style="width: '.round($it['qty'] * 100 / max(1, $top), 1).'%">'.$fill.'</span></span>'.(count($chs) > 1
		? '<span class="w-36 shrink-0 text-xs tabular text-ink-600" data-ap-per>'.implode(' · ', array_map(function ($c, $n) use ($short, $qty) {
			return '<abbr title="'.Sales_channel::label($c).'" class="no-underline">'.$short[$c].'</abbr> '.$qty($n); }, array_keys($per), $per)).'</span>' : '');
};
$trend = function (array $it) {
	if ($it['prev'] <= 0) return '<span class="text-ink-500" data-trend="baru">baru</span>';
	$small = $it['prev'] < 20 && $it['qty'] != $it['prev'];   // < 20 barang periode lalu: persen mudah melonjak
	return trend_persen($it['qty'], $it['prev'], 'panah').($small ? '<span class="block text-xs text-amber-800" data-ap-small>basis kecil</span>' : '');
};
$diff  = function ($d) use ($qty) {
	return $d == 0 ? '<span class="text-ink-600">0</span>'
		: '<span class="'.($d > 0 ? 'text-brand-mint-800">+' : 'text-brand-pink-800">−').$qty(abs($d)).'</span>';
};
$row   = 'grid grid-cols-[1.75rem_minmax(0,1fr)_auto_1rem] items-center gap-x-3 gap-y-1.5 px-5 py-3 '
	.'xl:grid-cols-[2rem_minmax(0,1.5fr)_minmax(0,1.3fr)_4rem_4.5rem_3.5rem_3.5rem_1rem]';
$lead  = '<b class="font-semibold text-ink-900">'.angka($sum['produk']).' produk</b> terjual <b class="font-semibold text-ink-900">'
	.$qty($sum['barang']).' barang</b>.';
$wins  = $sum['produk'] && count($chs) > 1 ? $sum['menang'] / $sum['produk'] : 0;
$tail  = array_filter(array(
	$sum['top10'] !== NULL ? '10 produk teratas menyumbang <b class="font-semibold text-ink-900">'.round($sum['top10']).'%</b>' : '',
	$wins >= 0.5 ? '<b class="font-semibold text-ink-900">'.Sales_channel::label($sum['kanal']).'</b> '
		.($wins >= 0.8 ? 'mendominasi hampir semua produk' : 'terbesar di sebagian besar produk') : ''));
$short_range = function ($a, $z) { return str_replace(' '.date('Y'), '', rentang_tanggal($a, $z)); };
$head_actions = $can_export ? '<a href="'.site_url($base.'/ekspor').'?'.http_build_query($keep + $state).'" class="'.UI_BTN.'" data-ap-export>'
	.icon('download', 'h-4 w-4').' Ekspor Excel</a>' : '';
$more  = array_filter(array(
	'Produk Retail' => $detail['retail'] && in_array('retail', $chs, TRUE) ? site_url('analitik').'?'.http_build_query($query) : NULL,
	'Produk Primaderma Center' => $detail['pdc'] && in_array('pdc', $chs, TRUE) ? site_url('pdc/analitik').'?'.http_build_query($query) : NULL,
	'Siklus & paket Online' => $detail['online'] && array_intersect(array('shopee', 'tokopedia'), $chs)
		? site_url('pdc/analitik/laporan/siklus') : NULL));
?>
<?php $this->load->view('analitik/_kanal_kepala', array('tab' => 'produk', 'head_actions' => $head_actions)); ?>

<?php if ($sum['produk']): ?>
	<div class="mb-6 flex flex-col gap-2 rounded-lg border border-line-200 bg-white px-5 py-4 sm:flex-row sm:items-center sm:justify-between sm:gap-6"
		data-ap-lead>
		<p class="text-lg leading-snug text-ink-700 text-balance"><?= $lead ?><?= $tail ? ' '.ucfirst(implode(', dan ', $tail)).'.' : '' ?></p>
		<p class="shrink-0 text-xs text-ink-600 sm:text-right"><?= $short_range($period['dari'], $period['sampai']) ?> vs
			<span class="sm:block"><?= $short_range($period['prev_dari'], $period['prev_sampai']) ?></span></p>
	</div>
<?php endif; ?>

<section class="<?= UI_CARD ?> mb-6 min-w-0" aria-labelledby="ap-title" data-ap-card>
	<div class="flex flex-wrap items-center justify-between gap-3 border-b border-line-200 px-5 py-4">
		<div class="min-w-0">
			<h2 id="ap-title" class="text-base font-semibold text-ink-900">Semua produk <span class="tabular text-accent-strong" data-ap-total><?= angka($total) ?></span></h2>
			<p class="text-sm text-ink-600">barang terjual per kanal · dibanding periode lalu</p>
		</div>
		<form method="get" action="<?= site_url($base) ?>" class="flex flex-wrap items-center gap-2" role="search" data-ap-search>
			<?php foreach ($keep + array_filter(array('urut' => $f['urut']), 'strlen') as $k => $v): ?>
				<input type="hidden" name="<?= html_escape($k) ?>" value="<?= html_escape($v) ?>">
			<?php endforeach; ?>
			<label class="relative">
				<span class="sr-only">Cari produk</span>
				<span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-ink-500" aria-hidden="true"><?= icon('search', 'h-4 w-4') ?></span>
				<input id="ap-cari" type="search" name="cari" value="<?= html_escape($f['cari']) ?>" placeholder="Cari nama atau kode" class="<?= UI_CONTROL ?> w-56 pl-9">
			</label>
			<label class="inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-lg border border-line-300 px-3 text-sm text-ink-700 mouse:lg:min-h-9">
				<span class="relative inline-flex shrink-0 items-center">
					<input type="checkbox" name="varian" value="1" <?= $f['varian'] ? 'checked' : '' ?> class="peer sr-only" data-autosubmit data-ap-variant>
					<span class="h-5 w-9 rounded-full bg-line-500 transition peer-checked:bg-accent peer-focus-visible:ring-2 peer-focus-visible:ring-accent peer-focus-visible:ring-offset-2"></span>
					<span class="absolute left-0.5 top-0.5 h-4 w-4 rounded-full bg-white shadow transition peer-checked:translate-x-4"></span>
				</span>
				Gabungkan varian
			</label>
			<nav class="<?= UI_TABS ?>" aria-label="Urutkan">
				<?php foreach (Sales_channel_model::ITEM_SORTS as $k => $label): $on = $f['urut'] === $k; ?>
					<a href="<?= $sort($k) ?>" class="<?= $on ? UI_TAB_ACTIVE : UI_TAB ?>" <?= $on ? 'aria-current="true"' : '' ?> data-ap-sort="<?= $k ?: 'terlaris' ?>"><?= $label ?></a>
				<?php endforeach; ?>
			</nav>
		</form>
	</div>
	<?php if ( ! $items): ?>
		<?= empty_state($f['cari'] !== '' ? 'Produk tidak ditemukan' : 'Belum ada barang terjual',
			$f['cari'] !== '' ? 'Coba kata lain atau hapus pencarian.' : 'Tidak ada penjualan di kanal terpilih pada periode ini.', 'cube') ?>
	<?php else: ?>
		<div class="<?= $row ?> border-b border-line-200 py-2.5 text-xs font-medium text-ink-600 max-xl:hidden" aria-hidden="true">
			<span>#</span><span>Produk</span><span>Per kanal</span><span class="text-right">Barang</span><span class="text-right">vs lalu</span>
			<span class="text-right">Selisih</span><span class="text-right">Porsi</span><span></span>
		</div>
		<ol class="divide-y divide-line-100">
			<?php foreach ($items as $i => $it): $go = $links($it); $n = ($page_no - 1) * $per_page + $i + 1; $vars = isset($it['items']) ? $it['items'] : array();
				$open = $go || $vars; ?>
				<li data-ap-item="<?= html_escape($it['k']) ?>">
					<?php if ($open): ?><details class="group"><summary class="<?= $row ?> cursor-pointer list-none hover:bg-paper [&::-webkit-details-marker]:hidden"
						data-ap-open><?php else: ?><div class="<?= $row ?>"><?php endif; ?>
						<span class="row-span-2 self-start text-sm tabular xl:row-span-1 xl:self-auto <?= $n <= 3 ? 'font-semibold text-accent-strong' : 'text-ink-600' ?>"><?= $n ?></span>
						<p class="line-clamp-2 min-w-0 font-medium text-ink-900 xl:line-clamp-none xl:truncate" title="<?= html_escape($it['nama']) ?>"><?= html_escape(nama_ringkas($it['nama'])) ?><?php if ($vars): ?>
							<span class="text-xs font-normal text-ink-600" data-ap-variants>· <?= count($vars) ?> varian</span><?php endif; ?></p>
						<span class="col-start-2 row-start-2 flex min-w-0 items-center gap-3 xl:col-start-auto xl:row-start-auto"><?= $bar($it) ?></span>
						<span class="col-start-3 row-span-2 row-start-1 text-right xl:col-start-auto xl:row-span-1 xl:row-start-auto">
							<span class="block text-base font-semibold tabular text-ink-900" data-ap-qty><?= $qty($it['qty']) ?></span>
							<span class="block text-xs xl:hidden"><?= $trend($it) ?></span></span>
						<span class="text-right text-sm font-semibold max-xl:hidden" data-ap-trend><?= $trend($it) ?></span>
						<span class="text-right text-sm tabular max-xl:hidden" data-ap-diff><?= $diff($it['qty'] - $it['prev']) ?></span>
						<span class="text-right text-sm tabular text-ink-600 max-xl:hidden" data-ap-share><?= $sum['barang'] > 0 ? $pct($it['qty'] * 100 / $sum['barang']) : '' ?></span>
						<span class="col-start-4 row-span-2 row-start-1 text-ink-500 xl:col-start-auto xl:row-span-1 xl:row-start-auto" aria-hidden="true"><?= $open
							? icon('chevron-right', 'h-4 w-4 transition group-open:rotate-90') : '' ?></span>
					<?php if ( ! $open): ?></div><?php else: ?></summary>
						<div class="border-t border-line-100 bg-paper px-5 py-3 text-sm text-ink-700 xl:pl-16" data-ap-drawer>
							<?php if ($vars): ?>
								<ul class="space-y-1.5">
									<?php foreach ($vars as $v): $vl = $links($v); ?>
										<li class="flex flex-wrap gap-x-3" data-ap-variant-row="<?= html_escape($v['k']) ?>"><span class="font-medium text-ink-900"><?= html_escape(nama_ringkas($v['nama'])) ?></span>
											<span class="tabular text-ink-600"><?= $qty($v['qty']) ?> barang</span><?php if ($vl): ?><span class="print:hidden">Rincian: <?= $see($vl) ?></span><?php endif; ?></li>
									<?php endforeach; ?>
								</ul>
							<?php else: ?>
								<p class="print:hidden">Rincian per kanal: <?= $see($go) ?></p>
							<?php endif; ?>
						</div>
					</details><?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ol>
		<?php $this->load->view('partials/pagination', array('page_no' => $page_no, 'pages' => $pages, 'total' => $total, 'per_page' => $per_page,
			'base' => $base, 'per_options' => Analitik_laporan::PER_OPTIONS, 'pager_extra' => count($chs) > 1 ? implode('', array_map(function ($c) {
				return '<span class="inline-flex items-center gap-1.5 text-xs"><span class="h-2.5 w-2.5 rounded-sm '.Sales_channel::COLORS[$c].'" aria-hidden="true"></span>'
					.Sales_channel::label($c).'</span>'; }, $chs)) : '')); ?>
	<?php endif; ?>
</section>

<?php if ($more): ?>
	<p class="text-sm text-ink-600 print:hidden" data-ap-more>Analisis produk per kanal (melambat, sering dibeli bersama):
		<?= implode(' · ', array_map(function ($label, $href) {
			return '<a href="'.$href.'" class="font-medium text-accent-strong hover:underline">'.$label.'</a>'; }, array_keys($more), $more)) ?></p>
<?php endif; ?>
