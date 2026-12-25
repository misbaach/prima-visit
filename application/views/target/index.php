<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Target & KPI (revisi UI 26 Des 2026): bulan ber-target → ringkasan tim per KPI + capaian per BA (_capaian); bulan tanpa
 * target → ajakan Atur target + realisasi apa adanya (_realisasi). Di bawah lg satu KPI per tab (_kpi_tabs).
 * Variabel: $periode, $kota, $entities, $time (Target_model::progress), $metrics, $targets, $kpis (KPI dipakai), $reals, $rows,
 *           $team, $prev, $prev_count, $cities.
 */
$ym      = substr($periode, 0, 7);
$month   = tanggal_indo($periode, 'bulan');
$name    = explode(' ', $month)[0];
$running = $time['current'] && $time['elapsed'] < $time['days'];
$when    = $time['current'] ? 'hari ke-'.$time['elapsed'].' dari '.$time['days'].' ('.$time['pct'].'%)'
	: ($time['elapsed'] ? 'bulan selesai' : 'belum mulai');
$atur    = site_url('target/atur').'?'.http_build_query(array('periode' => $ym, 'kota' => $kota ?: NULL));
$tones   = array(
	'sesuai'     => array('bg-brand-mint-600', 'text-brand-mint-800', 'bg-brand-mint-100 text-brand-mint-800'),
	'sedikit'    => array('bg-brand-peach-500', 'text-brand-peach-800', 'bg-brand-peach-100 text-brand-peach-800'),
	'tertinggal' => array('bg-accent', 'text-accent-strong', 'bg-brand-pink-100 text-brand-pink-800'),
);
$tone    = function ($status, $i) use ($tones) { return $status ? $tones[$status][$i] : array('bg-line-500', 'text-ink-600', '')[$i]; };
$pill    = function ($status) use ($tone) {
	if ( ! $status) return '<span class="text-sm text-ink-600">Belum ada target</span>';
	return '<span class="inline-flex whitespace-nowrap rounded-full px-2.5 py-0.5 text-sm font-semibold '.$tone($status, 2).'">'
		.Performance_presenter::STATUS[$status].'</span>';
};
$bar     = function (array $c, $metric) use ($tone, $running, $time) {
	$mark = $running && $metric !== 'konversi'
		? '<span class="absolute -top-1 h-3.5 w-0.5 rounded-full bg-ink-900" style="left: '.$time['pct'].'%" aria-hidden="true"></span>' : '';
	return '<div class="relative mt-2 h-1.5 rounded-full bg-line-100" role="img" aria-label="Capaian '.angka($c['pct']).'%">'
		.'<div class="h-1.5 rounded-full '.$tone($c['status'], 0).'" style="width: '.$c['bar'].'%"></div>'.$mark.'</div>';
};
$kota_select = '';
if ( ! $wilayah || count($wilayah['kota_ids']) > 1){   // wilayah satu kota: saringan kota tidak perlu
	$opts = '<option value="">Semua kota</option>';
	foreach ($cities as $c) $opts .= '<option value="'.$c['id'].'" '.($kota === $c['id'] ? 'selected' : '').'>'.html_escape($c['nama_kota']).'</option>';
	$kota_select = '<form method="get" action="'.site_url('target').'"><input type="hidden" name="periode" value="'.$ym.'">'
		.'<select name="kota" class="'.UI_FILTER.' sm:!w-40" data-autosubmit aria-label="Saringan kota">'.$opts.'</select></form>';
}
$button  = $kpis
	? '<a href="'.$atur.'" class="'.UI_BTN.'" data-target-edit>'.icon('pencil', 'h-4 w-4').'<span class="sm:hidden">Ubah</span><span class="hidden sm:inline">Ubah target</span></a>'
	: '<a href="'.$atur.'" class="'.UI_BTN_PRIMARY.'" data-target-edit>'.icon('pencil', 'h-4 w-4').' Atur target</a>';
$actions = $this->load->view('target/_periode', array('base' => 'target'), TRUE).$kota_select.$button;
$shared  = compact('month', 'name', 'running', 'pill', 'bar', 'tone', 'atur');
?>

<?= page_header('Target & KPI', $month.' · '.$when, $actions) ?>

<?php if ($kpis): ?>
	<?php $this->load->view('target/_capaian', $shared + array('tab_kpis' => $kpis)); ?>
<?php else: ?>
	<?php $this->load->view('target/_realisasi', $shared + array('tab_kpis' => array_keys(Target_presenter::LABEL))); ?>
<?php endif; ?>

<p class="mt-4 text-xs text-ink-600">Data konsumen = customer baru + loyal (beli ke-2 kali atau lebih), 1× per customer per bulan · Unit = jumlah
	produk dibeli · Nilai = unit × harga jual · Konversi = % data konsumen yang membeli.</p>

<?= page_script('target') ?>
