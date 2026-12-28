<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Tab Follow up & kampanye Analitik gabungan (Analitik_laporan::follow_up, PR 8B), bagian menurut izin, masing-masing apa adanya dari
 * halaman lamanya: Retail (performa.view, wilayah akun) — hasil follow up WhatsApp (dulu tab Follow up, tahap F) dengan saringan
 * periode + kota / retailer / toko; Primaderma Center (pdc.sales) — hasil kampanye (analitik/_kampanye, dulu tab Kampanye).
 * Variabel: $team (retail, pdc), $base, $query, $tabs, $period; Retail: $f, $total (summarize), $sumber & $ba (group_by) —
 * Retail_followup_analytics_model::report; $cities, $retailers, $stores, $can_campaign (tautan Ajak kembali); PDC: lihat _kampanye.
 */
$M     = 'Retail_followup_analytics_model';   // konstantanya hanya dipakai di bagian Retail (model tidak dimuat tanpa performa.view)
$t     = $team['retail'] ? $total : array();
$label = function ($text) { return '<h2 class="mb-3 mt-6 text-sm font-semibold uppercase tracking-wide text-ink-600 first:mt-0">'.$text.'</h2>'; };
$rate = function (array $r) use ($M) {
	if ($r['persen'] === NULL) return '<span class="text-ink-600">—</span>';
	return '<span class="font-semibold text-ink-900">'.$r['persen'].'%</span><span class="block text-xs text-ink-600">'.angka($r['kembali']).' dari '
		.angka($r['matang']).($r['matang'] < $M::FEW ? ' · <span data-an-few>data sedikit</span>' : '').'</span>';
};
$head = function ($id, $title, $desc) {
	return '<div class="border-b border-line-200 px-5 py-4"><h2 id="'.$id.'" class="text-base font-semibold text-ink-900">'.$title.'</h2>'
		.'<p class="text-sm text-ink-600">'.$desc.'</p></div>';
};
$actions = $team['retail'] && $can_campaign ? '<a href="'.site_url('analitik/pelanggan').'?'.http_build_query($query).'#an-cari" class="'.UI_BTN.'" data-an-to-finder>'
	.icon('chat', 'h-4 w-4').' Ajak kembali customer</a>' : '';
$desc    = array_filter(array($team['retail'] ? 'Follow up WhatsApp Retail: berapa customer yang kembali membeli dalam '.$M::WINDOW.' hari.' : '',
	$team['pdc'] ? 'Kampanye Primaderma Center: berapa yang dikirim, dibalas, dan akhirnya membeli.' : ''));
?>

<?= page_header('Analitik', implode(' ', $desc), $actions) ?>

<?php if ($tabs) $this->load->view('analitik/_tabs', array('tab' => 'follow-up',
	'query' => $query + ($team['retail'] ? Retail_area_filter::query($f) : array()))); ?>

<?php if ($team['retail']): ?>
<?php $this->load->view('analitik/_saring'); ?>
<div data-an-team="retail">
<?= $label('Follow up WhatsApp Retail') ?>

<section class="mb-6 grid grid-cols-2 gap-4 xl:grid-cols-4" aria-label="Ringkasan follow up">
	<?= stat_tile('Follow up terkirim', angka($t['terkirim']), array('attr' => 'data-an-kpi="terkirim"',
		'sub' => array(angka($t['berjalan']).' masih berjalan (belum '.$M::WINDOW.' hari)'))) ?>
	<?= stat_tile('Kembali membeli ≤ '.$M::WINDOW.' hari', $t['persen'] === NULL ? '—' : $t['persen'].'%', array('attr' => 'data-an-kpi="persen"',
		'sub' => array(angka($t['kembali']).' dari '.angka($t['matang']).' follow up yang sudah '.$M::WINDOW.' hari'))) ?>
	<?= stat_tile('Nilai pembelian kembali', rupiah_singkat($t['nilai']), array('attr' => 'data-an-kpi="nilai"', 'value_attr' => 'title="'.rupiah($t['nilai']).'"',
		'sub' => array($t['kembali'] ? 'rata-rata '.rupiah_singkat($t['nilai'] / $t['kembali']).' per customer kembali' : 'belum ada yang kembali membeli'))) ?>
	<?= stat_tile('Ditandai dibalas', $t['persen_balas'] === NULL ? '—' : $t['persen_balas'].'%', array('attr' => 'data-an-kpi="dibalas"',
		'sub' => array(angka($t['dibalas']).' dibalas · '.angka($t['membeli']).' ditandai membeli oleh BA'))) ?>
</section>

<?php foreach (array('sumber' => array('Per pemicu', 'Pemicu', $sumber), 'ba' => array('Per BA', 'BA', $ba)) as $key => $g): ?>
	<section class="<?= UI_CARD ?> mb-6" aria-labelledby="an-fu-<?= $key ?>-title" data-an-fu-group="<?= $key ?>">
		<?= $head('an-fu-'.$key.'-title', $g[0], $key === 'sumber' ? 'Asal follow up: dari LogBook, manual, pemicu otomatis, atau dibuat dari Analitik.'
			: 'BA pemilik follow up — yang paling banyak mengirim di atas.') ?>
		<?php if ( ! $g[2]): ?>
			<?= empty_state('Belum ada follow up terkirim', 'Tidak ada follow up yang terkirim di periode & saringan ini.', 'chat') ?>
		<?php else: ?>
			<div class="<?= UI_TABLE_WRAP ?>" tabindex="0" role="region" aria-label="<?= $g[0] ?>">
				<table data-cards class="min-w-full divide-y divide-line-100 text-sm">
					<thead class="bg-paper">
						<tr>
							<th scope="col" data-card="title" class="<?= UI_TH ?>"><?= $g[1] ?></th>
							<th scope="col" class="<?= UI_TH ?> text-right">Terkirim</th>
							<th scope="col" class="<?= UI_TH ?> text-right">Kembali membeli ≤ <?= $M::WINDOW ?> hari</th>
							<th scope="col" class="<?= UI_TH ?> text-right">Nilai</th>
							<th scope="col" class="<?= UI_TH ?> text-right">Ditandai BA</th>
						</tr>
					</thead>
					<tbody class="divide-y divide-line-100">
						<?php foreach ($g[2] as $r): ?>
							<tr data-an-fu-row="<?= html_escape($r['kunci']) ?>">
								<td class="<?= UI_TD ?> min-w-44 font-medium text-ink-900"><?= html_escape($r['label']) ?></td>
								<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700"><span data-an-cell="terkirim"><?= angka($r['terkirim']) ?></span>
									<?php if ($r['berjalan']): ?><span class="block text-xs text-ink-600"><?= angka($r['berjalan']) ?> masih berjalan</span><?php endif; ?></td>
								<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular" data-an-cell="persen"><?= $rate($r) ?></td>
								<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-900" data-an-cell="nilai"><?= $r['nilai'] > 0 ? rupiah_singkat($r['nilai']) : '—' ?></td>
								<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700" data-an-cell="tanda"><?= angka($r['dibalas']) ?> dibalas
									<span class="block text-xs text-ink-600"><?= angka($r['membeli']) ?> membeli</span></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>
	</section>
<?php endforeach; ?>

<p class="text-xs text-ink-600"><em>Kembali membeli</em> = customer mencatat pembelian di LogBook toko Retail mana pun setelah pesan terkirim, paling lambat <?= $M::WINDOW ?> hari
	kemudian. Persentase hanya dari follow up yang <?= $M::WINDOW ?> harinya sudah lewat. <em>Ditandai BA</em> = status yang dipilih BA di menu Follow up.</p>
</div>
<?php else: ?>
	<?php $this->load->view('partials/period'); ?>
<?php endif; ?>

<?php if ($team['pdc']): ?>
	<div class="mt-6" data-an-team="pdc">
		<?= $label('Kampanye Primaderma Center') ?>
		<?php $this->load->view('analitik/_kampanye'); ?>
	</div>
<?php endif; ?>
