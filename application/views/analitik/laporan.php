<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Laporan Analitik gabungan (Analitik_laporan::index). Variabel: $unit (retail | pdc: tab unit), $base (alamat halaman), $period,
 * $query (periode), $kanal (Sales_channel::resolve), $options (Sales_channel::options), $now & $prev (Sales_channel_model::totals),
 * $monthly (Sales_channel_model::monthly), $scope (Nasional / Kota … / N kota), $impact (izin analitik.dampak: penanda & kartu dampaknya,
 * Online_marker_model::impact + $mark_keep, $can_mark, $marker_items — PR 2A; + $loyal & $loyal_prev — PR 2B), $attention
 * (Sales_channel_model::attention, PR 2B), $items (Sales_channel_model::top_items, PR 3). Unduh PDF = cetak browser; navigasi
 * & tombol print:hidden. $exec (analitik.eksekutif, PR 4): kesimpulan + hal penting, tanpa produk teratas; $tabs (izin tab unit).
 */
$color  = Sales_channel::COLORS;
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
$on     = array_values(array_intersect($chs, Sales_channel::of_group('online')));
$top    = array_reduce($chs, function ($a, $c) use ($now) { return $a === NULL || $now['per'][$c]['barang'] > $now['per'][$a]['barang'] ? $c : $a; });
$share  = function ($n) use ($now) { return round($n * 100 / $now['barang']); };
$tile   = function ($group, $label, $value, $attr, $trend, $note, $full = '') {
	return stat_tile($label, $value, array('attr' => $attr, 'size' => 'text-3xl', 'value_attr' => $full ? 'title="'.$full.'"' : '',
		'label_html' => '<span class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-ink-500">'.$group.'</span>'.html_escape($label),
		'sub' => strpos($trend, 'data-trend="baru"') === FALSE ? array($trend.' <span class="text-ink-600">'.$note.'</span>')
			: array($trend, $note)));   // tanpa pembanding: keterangan di baris sendiri
};
$trend  = function ($a, $b) { return trend_persen($a, $b, 'panah'); };
$on_dir = array_values(array_intersect($direct, $on));
$dir_by = implode(' + ', array_merge(array_map('Sales_channel::label', array_diff($direct, $on_dir)),
	count($on_dir) > 1 ? array('online') : array_map('Sales_channel::label', $on_dir)));
?>

<?= page_header('Analitik', $scope.' · '.(count($chs) > 1 ? count($chs).' kanal' : Sales_channel::label($chs[0])),
	'<button type="button" class="'.UI_BTN.' print:hidden" data-print data-al-pdf>'.icon('download', 'h-4 w-4').' Unduh PDF</button>') ?>
<?php if ($tabs) $this->load->view('analitik/_tabs', array('tab' => 'laporan', 'query' => $query)); ?>
<p class="mb-4 hidden text-sm text-ink-700 print:block" data-al-print-period>Periode <?= $day($period['dari']) ?> – <?= $day($period['sampai']) ?>
	dibanding <?= $day($period['prev_dari']) ?> – <?= $day($period['prev_sampai']) ?> · dicetak <?= $day(date('Y-m-d')) ?></p>

<div class="print:hidden">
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
<div class="mb-5 flex flex-col gap-2 rounded-lg border border-l-4 border-line-200 border-l-accent bg-white px-5 py-4 sm:flex-row sm:items-center
	sm:justify-between sm:gap-6" data-al-lead>
	<p class="text-lg leading-snug text-ink-700 text-balance">
		<b class="font-semibold text-ink-900"><?= angka($now['barang']) ?> barang</b> terjual ke
		<b class="font-semibold text-ink-900"><?= angka($now['pembeli']) ?> pembeli</b><?php if ($prev['barang'] > 0): ?>,
			<?= $change === 0 ? 'sama dengan' : '<b class="font-semibold '.($change > 0 ? 'text-brand-mint-800' : 'text-brand-pink-800').'">'
				.($change > 0 ? 'naik' : 'turun').' '.abs($change).'%</b> dari' ?> periode lalu<?php endif; ?>.
		<?php if ($both && $now['barang'] > 0): ?>
			Online menyumbang <b class="font-semibold text-ink-900"><?= $share($online) ?>%</b> barang<?php if (count($on) > 1 && in_array($top, $on, TRUE)): ?>,
				<?= html_escape(Sales_channel::label($top)) ?> sendiri <b class="font-semibold text-ink-900"><?= $share($now['per'][$top]['barang']) ?>%</b><?php endif; ?>.
		<?php endif; ?>
	</p>
	<?php if ($period['sampai'] >= date('Y-m-d')): ?>
		<p class="shrink-0 text-xs text-ink-600 sm:text-right" data-al-running><?= strtok(tanggal_indo($period['sampai'], 'bulan'), ' ') ?> berjalan
			<span class="block"><?= (int) date('j') ?> dari <?= (int) date('t') ?> hari</span></p>
	<?php endif; ?>
</div>
<?php endif; ?>

<section class="mb-6 grid grid-cols-2 gap-4 xl:grid-cols-4" aria-label="Angka utama">
	<?= $tile("Volume", "Barang terjual", angka($now["barang"]), "data-al-kpi=\"barang\"", $trend($now["barang"], $prev["barang"]),
		$kanal["pick"] === Sales_channel::ALL ? "semua kanal" : html_escape(implode(" + ", array_map("Sales_channel::label", $chs)))) ?>
	<?= $tile("Volume", "Pembeli", angka($now["pembeli"]), "data-al-kpi=\"pembeli\"", $trend($now["pembeli"], $prev["pembeli"]),
		$now["lintas"] ? angka($now["lintas"])." belanja di lebih dari satu kanal" : "dihitung sekali per orang") ?>
	<?php if ( ! $direct || ! in_array("retail", $chs, TRUE)): ?>
		<?= $tile("Volume", "Pesanan", angka($sum($now, "pesanan")), "data-al-kpi=\"pesanan\"", $trend($sum($now, "pesanan"), $sum($prev, "pesanan")),
			in_array("retail", $chs, TRUE) ? "LogBook berisi pembelian" : "transaksi kasir & pesanan online") ?>
	<?php endif; ?>
	<?php if ($direct): ?>
		<?= $tile("Uang masuk", "Omzet langsung", rupiah_singkat($sum($now, "nilai", $direct)), "data-al-kpi=\"omzet\"",
			$trend($sum($now, "nilai", $direct), $sum($prev, "nilai", $direct)), html_escape($dir_by), rupiah($sum($now, "nilai", $direct))) ?>
	<?php endif; ?>
	<?php if (in_array("retail", $chs, TRUE)): ?>
		<?= $tile("Nilai di toko mitra", "Penjualan Retail", rupiah_singkat($now["per"]["retail"]["nilai"]), "data-al-kpi=\"retail\"",
			$trend($now["per"]["retail"]["nilai"], $prev["per"]["retail"]["nilai"]), "harga jual toko, bukan uang masuk",
			rupiah($now["per"]["retail"]["nilai"])) ?>
	<?php endif; ?>
</section>

<div class="mb-6 grid grid-cols-1 gap-5 <?= count($chs) > 1 ? 'xl:grid-cols-[minmax(0,5fr)_minmax(0,7fr)]' : '' ?>">
	<?php if (count($chs) > 1) $this->load->view('analitik/_laporan_porsi', compact('chs', 'now', 'prev', 'dot', 'color', 'url')); ?>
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
