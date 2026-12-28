<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Kepala tab Produk, Waktu (PR 6) & Pelanggan (PR 7A) Analitik gabungan: judul + cakupan, tab unit (bila $tabs), periode & bilah
 * kanal — sama dengan Laporan. Variabel: $tab (kunci tab), $unit, $base, $scope, $kanal, $options, $query, $tabs; $head_actions
 * (opsional, tombol kanan judul — Ekspor Excel tab Produk)
 */
$url  = function ($pick) use ($base, $query) {
	return site_url($base).'?'.http_build_query($query + ($pick === Sales_channel::ALL ? array() : array('kanal' => $pick)));
};
$dot  = function ($k) { return '<span class="h-2.5 w-2.5 shrink-0 rounded-sm '.Sales_channel::COLORS[$k].'" aria-hidden="true"></span>'; };
$side = $this->load->view('analitik/_kanal', compact('options', 'kanal', 'url', 'dot'), TRUE);
?>
<?= page_header('Analitik', $scope.' · '.(count($kanal['channels']) > 1 ? count($kanal['channels']).' kanal' : Sales_channel::label($kanal['channels'][0])),
	isset($head_actions) ? $head_actions : '') ?>
<?php if ($tabs) $this->load->view('analitik/_tabs', array('tab' => $tab, 'query' => $query)); ?>
<?php $this->load->view('partials/period', array('base' => $base, 'side' => $side,
	'keep' => $kanal['pick'] === Sales_channel::ALL ? array() : array('kanal' => $kanal['pick']))); ?>
