<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Tab Toko & tim Analitik gabungan (Analitik_laporan::tim, PR 8A; revisi UI 28 Des 2026), bagian menurut izin:
 * Retail (performa.view, wilayah akun) — kalimat ringkasan, toko & per kota (_tim_toko) dengan hari & jam ramai (_tim_jam), lalu
 * topik edukasi (_tim_ba), satu saringan periode + kota / retailer / toko; Primaderma Center (pdc.sales) — kinerja per penjual
 * (pdc/_penjualan_kinerja, sama dengan halaman Penjualan PDC). Tab lain ikut membawa periode & saringan wilayah. Variabel: $team
 * (retail, pdc), $base, $query, $tabs, $period; Retail: $f, $sort, $topic_sort, $can_export + board & report; PDC: $kinerja,
 * $pdc_now, $can_link
 */
$label   = function ($text, $from) {
	return '<h2 class="mb-3 mt-6 text-sm font-semibold uppercase tracking-wide text-ink-600 first:mt-0">'.$text
		.' <span class="ml-1 text-xs font-normal normal-case tracking-normal text-ink-500">'.$from.'</span></h2>';
};
$sort_q  = $team['retail'] ? array_filter(array('urut' => $sort !== 'nilai' ? $sort : '', 'topik' => $topic_sort)) : array();
$area_q  = $team['retail'] ? Sales_period::query($period) + Retail_area_filter::query($f) : array();
$actions = $team['retail'] && $can_export ? '<a href="'.site_url('analitik/ekspor_toko').'?'.http_build_query($area_q + $sort_q).'" class="'.UI_BTN.'" data-an-export>'
	.icon('download', 'h-4 w-4').' Ekspor Excel</a>' : '';
?>

<?= page_header('Analitik', 'Toko & BA Retail, penjual Primaderma Center', $actions) ?>

<?php if ($tabs) $this->load->view('analitik/_tabs', array('tab' => 'tim',
	'query' => $query + ($team['retail'] ? Retail_area_filter::query($f) : array()))); ?>

<?php if ($team['retail']): $t = $totals; $ten = $t['konversi'] === NULL ? 0 : (int) round($t['konversi'] / 10);
	$b = function ($s) { return '<b class="font-semibold text-ink-900">'.$s.'</b>'; };
	$prev_n = array_sum(array_column($rows, 'kunjungan_lalu')); ?>
	<?php $this->load->view('analitik/_saring', array('keep' => $sort_q)); ?>
	<div data-an-team="retail">
		<div class="mb-6 flex flex-col gap-2 rounded-lg border border-line-200 bg-white px-5 py-4 sm:flex-row sm:items-center sm:justify-between sm:gap-6"
			data-an-lead>
			<p class="text-lg leading-snug text-ink-700 text-balance"><?php if ($t['kunjungan']): ?><?= $b(angka($t['kunjungan']).' kunjungan BA') ?> di
				<?= $b(angka($t['aktif']).' toko aktif') ?>, <?= $b(($ten ?: 'kurang dari 1').' dari 10') ?> kunjungan berujung pembelian senilai
				<?= $b(rupiah_singkat($t['nilai'])) ?>.<?php else: ?>Belum ada kunjungan BA di <?= $b(angka($t['aktif']).' toko aktif') ?> pada periode
				ini.<?php endif; ?>
				<?= $t['sepi'] ? $b(angka($t['sepi']).' toko').' punya BA bertugas tetapi tidak ada LogBook.' : '' ?>
				<?= $t['menurun'] ? $b(angka($t['menurun']).' toko').' nilainya turun ≥ '.Retail_store_analytics_model::DROP.'% dari periode lalu.' : '' ?></p>
			<p class="shrink-0 text-xs text-ink-600 sm:text-right"><?= rentang_tanggal($period['dari'], $period['sampai']) ?>
				<span class="sm:block"><?= $prev_n ? 'dibanding '.rentang_tanggal($period['prev_dari'], $period['prev_sampai']) : 'belum ada pembanding' ?></span></p>
		</div>
		<?= $label('Toko Retail', 'dari LogBook BA') ?>
		<?php $this->load->view('analitik/_tim_toko', array('area_q' => $area_q)); ?>
		<?php $this->load->view('analitik/_tim_ba', array('topic_q' => $area_q + array_diff_key($sort_q, array('topik' => 1)))); ?>
	</div>
<?php else: ?>
	<?php $this->load->view('partials/period'); ?>
<?php endif; ?>

<?php if ($team['pdc']): ?>
	<div class="mt-6 grid grid-cols-1 lg:grid-cols-3" data-an-team="pdc">
		<div class="lg:col-span-3"><?= $label('Penjual Primaderma Center', 'dari kasir Jubelio') ?></div>
		<?php $this->load->view('pdc/_penjualan_kinerja', array('now' => $pdc_now)); ?>
	</div>
<?php endif; ?>
