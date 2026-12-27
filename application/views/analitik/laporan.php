<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Laporan Analitik gabungan (Analitik_laporan::index). Variabel: $unit (retail | pdc: tab unit), $base (alamat halaman), $period,
 * $query (periode), $kanal (Sales_channel::resolve), $options (Sales_channel::options), $now & $prev (Sales_channel_model::totals),
 * $monthly (Sales_channel_model::monthly), $scope (Nasional / Kota … / N kota), $impact (izin analitik.dampak: penanda & kartu dampaknya,
 * Online_marker_model::impact + $mark_keep, $can_mark, $marker_items — PR 2A; + $loyal & $loyal_prev — PR 2B), $attention
 * (Sales_channel_model::attention, PR 2B), $items (Sales_channel_model::top_items, PR 3). Unduh PDF = cetak browser; navigasi
 * & tombol print:hidden. $exec (analitik.eksekutif, PR 4): kesimpulan + hal penting, tanpa produk teratas; $tabs (izin tab unit).
 * Warna kanal: Offline = keluarga mint (Retail tua, PDC muda), Online = keluarga mawar (Shopee tua, Tokopedia muda).
 */
$color  = array('retail' => 'bg-brand-mint-700', 'pdc' => 'bg-brand-mint-400', 'shopee' => 'bg-brand-pink-700',
	'tokopedia' => 'bg-brand-pink-400', 'offline' => 'bg-brand-mint-700', 'online' => 'bg-brand-pink-700');
$dot    = function ($k) use ($color) { return '<span class="h-2.5 w-2.5 shrink-0 rounded-sm '.$color[$k].'" aria-hidden="true"></span>'; };
$chs    = $kanal['channels'];
$url    = function ($pick) use ($base, $query) {
	return site_url($base).'?'.http_build_query($query + ($pick === Sales_channel::ALL ? array() : array('kanal' => $pick)));
};
$sum    = function (array $t, $k, array $only = NULL) use ($chs) {
	return array_sum(array_map(function ($c) use ($t, $k) { return $t['per'][$c][$k]; }, $only === NULL ? $chs : array_intersect($chs, $only)));
};
$direct = array_values(array_intersect($chs, array('pdc', 'shopee', 'tokopedia')));
$online = $sum($now, 'barang', Sales_channel::of_group('online'));
$change = Sales_period::change($now['barang'], $prev['barang']);
$both   = count(Sales_channel::groups($chs)) > 1;
$side   = $this->load->view('analitik/_kanal', compact('options', 'kanal', 'url', 'dot'), TRUE);
$day    = function ($t) { return tanggal_indo($t, 'short').' '.date('Y', strtotime($t)); };
?>

<?= page_header('Analitik', $scope.' · '.implode(', ', array_map('Sales_channel::label', $chs)),
	'<button type="button" class="'.UI_BTN.' print:hidden" data-print data-al-pdf>'.icon('download', 'h-4 w-4').' Unduh PDF</button>') ?>
<p class="mb-4 hidden text-sm text-ink-700 print:block" data-al-print-period>Periode <?= $day($period['dari']) ?> – <?= $day($period['sampai']) ?>
	dibanding <?= $day($period['prev_dari']) ?> – <?= $day($period['prev_sampai']) ?> · dicetak <?= $day(date('Y-m-d')) ?></p>

<div class="print:hidden">
<?php if ($tabs) $this->load->view($unit === 'pdc' ? 'pdc/_analitik_tabs' : 'analitik/_tabs', array('tab' => 'laporan', 'query' => $query)); ?>

<?php $this->load->view('partials/period', array('base' => $base, 'side' => $side,
	'keep' => $kanal['pick'] === Sales_channel::ALL ? array() : array('kanal' => $kanal['pick']))); ?>
</div>

<?php if ($exec): ?>
	<div class="mb-5 rounded-lg bg-ink-900 px-5 py-4 text-white sm:px-6 sm:py-5 print:border print:border-line-300 print:bg-white print:text-ink-900"
		data-al-conclusion>
		<p class="text-xs font-semibold uppercase tracking-wide text-white/70 print:text-ink-600">Kesimpulan</p>
		<p class="mt-1 text-xl font-semibold leading-snug text-balance sm:text-2xl"><?= html_escape(Sales_channel_model::conclusion($now, $prev, $chs)) ?></p>
	</div>
<?php else: ?>
<p class="mb-5 max-w-3xl text-[15px] leading-relaxed text-ink-700" data-al-lead>
	<b class="font-semibold text-ink-900"><?= angka($now['barang']) ?> barang</b> terjual ke
	<b class="font-semibold text-ink-900"><?= angka($now['pembeli']) ?> pembeli</b><?php if ($prev['barang'] > 0): ?>,
		<?= $change === 0 ? 'sama dengan' : ($change > 0 ? 'naik' : 'turun').' '.abs($change).'% dari' ?> periode sebelumnya<?php endif; ?>.
	<?php if ($both && $now['barang'] > 0): ?>
		Online menyumbang <b class="font-semibold text-ink-900"><?= round($online * 100 / $now['barang']) ?>%</b> barang terjual.
	<?php endif; ?>
</p>
<?php endif; ?>

<section class="mb-6 grid grid-cols-2 gap-4 xl:grid-cols-4" aria-label="Angka utama">
	<?= stat_tile('Barang terjual', angka($now['barang']), array('attr' => 'data-al-kpi="barang"',
		'sub' => array(trend_persen($now['barang'], $prev['barang'], 'chip')))) ?>
	<?= stat_tile('Pembeli', angka($now['pembeli']), array('attr' => 'data-al-kpi="pembeli"', 'sub' => array(trend_persen($now['pembeli'],
		$prev['pembeli'], 'chip'), $now['lintas'] ? angka($now['lintas']).' belanja di lebih dari satu kanal' : 'dihitung sekali per orang'))) ?>
	<?php if ( ! $direct || ! in_array('retail', $chs, TRUE)): ?>
		<?= stat_tile('Pesanan', angka($sum($now, 'pesanan')), array('attr' => 'data-al-kpi="pesanan"', 'sub' => array(trend_persen($sum($now,
			'pesanan'), $sum($prev, 'pesanan'), 'chip'), in_array('retail', $chs, TRUE) ? 'LogBook berisi pembelian' : 'transaksi kasir & pesanan online'))) ?>
	<?php endif; ?>
	<?php if ($direct): ?>
		<?= stat_tile('Omzet langsung', rupiah_singkat($sum($now, 'nilai', $direct)), array('attr' => 'data-al-kpi="omzet"',
			'value_attr' => 'title="'.rupiah($sum($now, 'nilai', $direct)).'"', 'sub' => array(trend_persen($sum($now, 'nilai', $direct),
			$sum($prev, 'nilai', $direct), 'chip'), implode(' · ', array_map('Sales_channel::label', $direct))))) ?>
	<?php endif; ?>
	<?php if (in_array('retail', $chs, TRUE)): ?>
		<?= stat_tile('Penjualan Retail', rupiah_singkat($now['per']['retail']['nilai']), array('attr' => 'data-al-kpi="retail"',
			'value_attr' => 'title="'.rupiah($now['per']['retail']['nilai']).'"', 'sub' => array(trend_persen($now['per']['retail']['nilai'],
			$prev['per']['retail']['nilai'], 'chip'), 'tercatat BA di LogBook · harga jual di toko'))) ?>
	<?php endif; ?>
</section>

<div class="mb-6 grid grid-cols-1 gap-5 <?= count($chs) > 1 ? 'xl:grid-cols-[minmax(0,5fr)_minmax(0,7fr)]' : '' ?>">
	<?php if (count($chs) > 1) $this->load->view('analitik/_laporan_porsi', compact('chs', 'now', 'prev', 'dot', 'color')); ?>
	<?php $this->load->view('analitik/_laporan_tren', compact('chs', 'monthly', 'dot', 'color')); ?>
</div>

<div class="mb-6 grid grid-cols-1 gap-6 xl:grid-cols-3">
	<?php $this->load->view('analitik/_laporan_perhatian', array('span' => $impact ? 'xl:col-span-2' : 'xl:col-span-3')); ?>
	<?php if ($impact) $this->load->view('pdc/_online_penanda', array('mark_base' => $base, 'scope_default' => Sales_channel::ALL,
		'url' => function (array $over) use ($base, $mark_keep) { return site_url($base).'?'.http_build_query(array_filter($over + $mark_keep, 'strlen')); })); ?>
</div>
<?php if ($impact) $this->load->view('analitik/_laporan_kembali'); ?>
<div class="mb-6 grid grid-cols-1 gap-6 xl:items-start <?= $exec ? '' : 'xl:grid-cols-2' ?>">
	<?php if ( ! $exec) $this->load->view('analitik/_laporan_produk', compact('items', 'chs', 'dot', 'color')); ?>
	<?php $this->load->view('analitik/_laporan_istilah', compact('chs', 'direct', 'impact')); ?>
</div>

<p class="text-xs text-ink-600" data-al-source>
	<?= implode(' · ', array_filter(array(in_array('retail', $chs, TRUE) ? 'Retail dari LogBook BA (barang = item Purchase, nilai = harga jual di toko)' : '',
		in_array('pdc', $chs, TRUE) ? 'Primaderma Center dari kasir Jubelio' : '',
		array_intersect($chs, Sales_channel::of_group('online')) ? 'Online = pesanan selesai Shopee & Tokopedia lewat Jubelio (tanpa ongkir)' : ''))) ?>
</p>
