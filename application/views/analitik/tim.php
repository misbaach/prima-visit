<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Tab Toko & tim Analitik gabungan (Analitik_laporan::tim, PR 8A), bagian menurut izin, masing-masing apa adanya dari halaman lamanya:
 * Retail (performa.view, wilayah akun) — toko & wilayah (_tim_toko) lalu produktivitas BA (_tim_ba), satu saringan periode + kota /
 * retailer / toko; Primaderma Center (pdc.sales) — kinerja per penjual (pdc/_penjualan_kinerja, sama dengan halaman Penjualan PDC).
 * Tab lain ikut membawa periode & saringan wilayah. Variabel: $team (retail, pdc), $base, $query, $tabs, $period; Retail: $f,
 * $sort, $can_export + board & report; PDC: $kinerja, $pdc_now, $can_link
 */
$label   = function ($text) { return '<h2 class="mb-3 mt-6 text-sm font-semibold uppercase tracking-wide text-ink-600 first:mt-0">'.$text.'</h2>'; };
$sort_q  = $team['retail'] && $sort !== 'nilai' ? array('urut' => $sort) : array();
$area_q  = $team['retail'] ? Sales_period::query($period) + Retail_area_filter::query($f) : array();
$actions = $team['retail'] && $can_export ? '<a href="'.site_url('analitik/ekspor_toko').'?'.http_build_query($area_q + $sort_q).'" class="'.UI_BTN.'" data-an-export>'
	.icon('download', 'h-4 w-4').' Ekspor Excel</a>' : '';
?>

<?= page_header('Analitik', 'Kinerja toko & BA Retail dari LogBook dan penjual Primaderma Center dari kasir Jubelio.', $actions) ?>

<?php if ($tabs) $this->load->view('analitik/_tabs', array('tab' => 'tim',
	'query' => $query + ($team['retail'] ? Retail_area_filter::query($f) : array()))); ?>

<?php if ($team['retail']): ?>
	<?php $this->load->view('analitik/_saring', array('keep' => $sort_q)); ?>
	<div data-an-team="retail">
		<?= $label('Toko Retail') ?>
		<?php $this->load->view('analitik/_tim_toko', array('area_q' => $area_q)); ?>
		<?= $label('Produktivitas BA') ?>
		<?php $this->load->view('analitik/_tim_ba'); ?>
	</div>
<?php else: ?>
	<?php $this->load->view('partials/period'); ?>
<?php endif; ?>

<?php if ($team['pdc']): ?>
	<div class="mt-6 grid grid-cols-1 lg:grid-cols-3" data-an-team="pdc">
		<div class="lg:col-span-3"><?= $label('Penjual Primaderma Center') ?></div>
		<?php $this->load->view('pdc/_penjualan_kinerja', array('now' => $pdc_now)); ?>
	</div>
<?php endif; ?>
