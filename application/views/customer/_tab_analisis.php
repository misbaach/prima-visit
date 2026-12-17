<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Tab Analisis Kulit (Admin & pemegang pdc.linevu; tata letak keputusan 17 Des 2026): rekap skin check, usia kulit & kelembapan,
 * per metrik vs kelompok usia, pembanding dua tanggal (foto, rata-rata, kondisi Baik/Normal/Buruk dari LineVu).
 * Variabel: $c, $history (Skin_analysis_model::history — terlama dulu), $metric, $before, $after (id), $groups
 * (Skin_analysis_model::age_group_averages), $can_linevu, $skin_base, $day
 */
$M      = Skin_analysis_model::METRICS;
$short  = function ($key) use ($M) { return preg_replace('/\s*\(.*\)$/', '', $M[$key]['label']); };
$age_at = function ($a) { return $a['tanggal_lahir'] ? (int) date_diff(date_create($a['tanggal_lahir']), date_create($a['tanggal_pemeriksaan']))->y : NULL; };
$labels = array_map(function ($a) { return date('d/m/y', strtotime($a['tanggal_pemeriksaan'])); }, array_values($history));
$last   = $history ? end($history) : NULL;
$first  = $history ? reset($history) : NULL;
$keep   = array('tab' => 'analisis', 'metrik' => $metric, 'sebelum' => $before, 'sesudah' => $after);
$hidden = function (array $skip) use ($keep) {
	$out = '';
	foreach (array_diff_key($keep, array_flip($skip)) as $k => $v) $out .= '<input type="hidden" name="'.$k.'" value="'.html_escape((string) $v).'">';
	return $out;
};
$metric_select = function ($id) use ($M, $metric) {
	$out = '<select id="'.$id.'" name="metrik" class="'.UI_INPUT.'" data-autosubmit>';
	foreach ($M as $k => $m) $out .= '<option value="'.$k.'"'.($k === $metric ? ' selected' : '').'>'.html_escape($m['label']).'</option>';
	return $out.'</select>';
};
?>
<section class="<?= UI_CARD ?> mb-6 flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-center sm:justify-between" data-pdc-profile-analyses>
	<div>
		<h2 class="text-base font-semibold text-ink-900">Analisis Kulit</h2>
		<p class="text-sm text-ink-600"><?= $history ? angka(count($history)).'× skin check · terakhir '.$day($last['tanggal_pemeriksaan']) : 'Belum ada hasil skin check.' ?></p>
	</div>
	<?php if ($can_linevu): ?>
		<a href="<?= site_url('pdc/analisis-kulit/tambah?hp='.rawurlencode($c['no_hp'])) ?>" class="<?= UI_BTN_PRIMARY ?> shrink-0" data-pdc-linevu-import>
			<?= icon('upload', 'h-4 w-4') ?> Impor LineVu</a>
	<?php endif; ?>
</section>

<?php if ( ! $history): ?>
	<div class="<?= UI_CARD ?>"><?= empty_state('Belum ada hasil Analisis Kulit', $can_linevu ? 'Impor laporan PDF mesin LineVu lewat tombol di atas.' : 'Hasil cek kulit LineVu akan tampil di sini.', 'sparkles') ?></div>
<?php return; endif; ?>

<!-- Rekap skin check -->
<section class="<?= UI_CARD ?> mb-6" aria-labelledby="skin-recap" data-skin-recap>
	<h2 id="skin-recap" class="border-b border-line-200 px-5 py-4 text-base font-semibold text-ink-900">Rekap skin check</h2>
	<div class="<?= UI_TABLE_WRAP ?>">
		<table data-cards class="min-w-full divide-y divide-line-100 text-sm">
			<thead class="bg-paper"><tr>
				<th scope="col" data-card="title" class="<?= UI_TH ?>">Tanggal</th>
				<th scope="col" class="<?= UI_TH ?>">Usia kulit</th>
				<th scope="col" class="<?= UI_TH ?>">Tipe</th>
				<th scope="col" class="<?= UI_TH ?>">Kelembapan (T / U)</th>
				<th scope="col" class="<?= UI_TH ?>">Perlu perhatian</th>
			</tr></thead>
			<tbody class="divide-y divide-line-100">
				<?php foreach (array_reverse($history, TRUE) as $id => $a):
					$bad = array_keys(array_filter($a['results'] ?? array(), function ($r) { return $r['status'] === 'Buruk'; })); ?>
					<tr data-pdc-profile-analysis="<?= (int) $id ?>">
						<td class="<?= UI_TD ?> whitespace-nowrap font-medium"><a href="<?= site_url($skin_base.'/lihat/'.(int) $id) ?>" class="<?= UI_LINK ?>"><?= $day($a['tanggal_pemeriksaan']) ?></a></td>
						<td class="<?= UI_TD ?> whitespace-nowrap tabular text-ink-900"><?= skin_value($a['usia_kulit'], ' th') ?><?php if ($age_at($a) !== NULL): ?> <span class="text-xs text-ink-600">(usia <?= $age_at($a) ?>)</span><?php endif; ?></td>
						<td class="<?= UI_TD ?>"><?= html_escape((string) $a['tipe_kulit']) ?: '—' ?></td>
						<td class="<?= UI_TD ?> whitespace-nowrap tabular"><?= skin_value($a['kelembapan_total'], '%') ?> <span class="text-ink-600">(<?= skin_value($a['kelembapan_t']) ?> / <?= skin_value($a['kelembapan_u']) ?>)</span></td>
						<td class="<?= UI_TD ?>" data-skin-attention><?= $bad ? html_escape(implode(', ', array_map($short, $bad))) : '<span class="text-ink-600">—</span>' ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
</section>

<div class="mb-6 grid grid-cols-1 gap-6 xl:grid-cols-2">
	<!-- Usia kulit & kelembapan -->
	<section class="<?= UI_CARD ?> p-5" aria-labelledby="skin-age" data-skin-age>
		<h2 id="skin-age" class="text-base font-semibold text-ink-900">Usia kulit & kelembapan</h2>
		<dl class="mt-3 grid grid-cols-2 gap-3">
			<?php $real = $age_at($last); $gap = $real !== NULL && $last['usia_kulit'] !== NULL ? (int) $last['usia_kulit'] - $real : NULL; ?>
			<div class="rounded-md bg-paper p-3" data-skin-age-now>
				<dt class="text-xs text-ink-600">Usia kulit terakhir</dt>
				<dd class="text-xl font-semibold tabular text-ink-900"><?= skin_value($last['usia_kulit'], ' th') ?></dd>
				<?php if ($gap !== NULL): ?><dd class="text-xs text-ink-700"><?= $gap === 0 ? 'sama dengan usia' : abs($gap).' th lebih '.($gap < 0 ? 'muda' : 'tua').' dari usia ('.$real.')' ?></dd><?php endif; ?>
			</div>
			<?php $move = $last['kelembapan_total'] !== NULL && $first['kelembapan_total'] !== NULL ? (int) $last['kelembapan_total'] - (int) $first['kelembapan_total'] : NULL; ?>
			<div class="rounded-md bg-paper p-3" data-skin-moist-now>
				<dt class="text-xs text-ink-600">Kelembapan terakhir</dt>
				<dd class="text-xl font-semibold tabular text-ink-900"><?= skin_value($last['kelembapan_total'], '%') ?></dd>
				<?php if ($move !== NULL && count($history) > 1): ?><dd class="text-xs text-ink-700"><?= $move === 0 ? 'tetap' : ($move > 0 ? 'naik ' : 'turun ').abs($move).' poin' ?> sejak <?= tanggal_indo($first['tanggal_pemeriksaan'], 'short') ?></dd><?php endif; ?>
			</div>
		</dl>
		<div class="mt-4">
			<?= line_chart($labels, array(
				array('label' => 'Usia kulit (th)', 'values' => array_column($history, 'usia_kulit'), 'tone' => 'pink'),
				array('label' => 'Kelembapan (%)', 'values' => array_column($history, 'kelembapan_total'), 'tone' => 'mint', 'unit' => '%'),
			), 'Grafik usia kulit dan kelembapan per tanggal cek') ?>
		</div>
	</section>

	<!-- Per metrik vs kelompok usia -->
	<?php
	$group = array();
	foreach ($history as $a) {
		$g = $age_at($a) === NULL ? NULL : intdiv($age_at($a), Skin_analysis_model::AGE_GROUP_YEARS);
		$v = $g !== NULL && isset($groups[$g][$metric]) && $groups[$g][$metric]['n'] >= Skin_analysis_model::AGE_GROUP_MIN ? $groups[$g][$metric]['rata'] : NULL;
		$group[] = $v;
	}
	$band = $real === NULL ? NULL : intdiv($real, Skin_analysis_model::AGE_GROUP_YEARS) * Skin_analysis_model::AGE_GROUP_YEARS;
	$series = array(array('label' => 'Pelanggan (rata-rata)', 'values' => array_map(function ($a) use ($metric) { return $a['results'][$metric]['rata_rata'] ?? NULL; }, array_values($history)), 'tone' => 'pink'));
	if (array_filter($group, 'is_numeric')) $series[] = array('label' => 'Rata-rata kelompok usia'.($band !== NULL ? ' '.$band.'–'.($band + 9).' th' : ''), 'values' => $group, 'tone' => 'ink', 'dash' => TRUE);
	?>
	<section class="<?= UI_CARD ?> p-5" aria-labelledby="skin-metric" data-skin-metric="<?= $metric ?>">
		<form method="get" action="<?= site_url('customer/lihat/'.$c['id']) ?>" class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
			<h2 id="skin-metric" class="text-base font-semibold text-ink-900">Per metrik vs kelompok usia</h2>
			<?= $hidden(array('metrik')) ?>
			<label for="skin-metric-pick" class="sr-only">Metrik</label>
			<div class="sm:w-56"><?= $metric_select('skin-metric-pick') ?></div>
		</form>
		<div class="mt-4"><?= line_chart($labels, $series, 'Grafik '.$M[$metric]['label'].' pelanggan dibanding rata-rata kelompok usia') ?></div>
		<?php if (count($series) === 1): ?><p class="mt-2 text-xs text-ink-600" data-skin-group-empty>Rata-rata kelompok usia muncul setelah ada <?= Skin_analysis_model::AGE_GROUP_MIN ?> hasil dari customer seusia (tanggal lahir terisi).</p><?php endif; ?>
	</section>
</div>

<!-- Pembanding dua tanggal -->
<?php $pair = array('Sebelum' => $history[$before], 'Sesudah' => $history[$after]); ?>
<section class="<?= UI_CARD ?> p-5" aria-labelledby="skin-compare" data-skin-compare>
	<h2 id="skin-compare" class="text-base font-semibold text-ink-900">Pembanding dua tanggal</h2>
	<form method="get" action="<?= site_url('customer/lihat/'.$c['id']) ?>" class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-3">
		<?= $hidden(array('sebelum', 'sesudah', 'metrik')) ?>
		<?php foreach (array('sebelum' => $before, 'sesudah' => $after) as $name => $sel): ?>
			<div>
				<label for="skin-<?= $name ?>" class="<?= UI_LABEL ?>"><?= ucfirst($name) ?></label>
				<select id="skin-<?= $name ?>" name="<?= $name ?>" class="<?= UI_INPUT ?>" data-autosubmit>
					<?php foreach ($history as $id => $a): ?><option value="<?= (int) $id ?>" <?= (int) $id === (int) $sel ? 'selected' : '' ?>><?= $day($a['tanggal_pemeriksaan']) ?></option><?php endforeach; ?>
				</select>
			</div>
		<?php endforeach; ?>
		<div><label for="skin-compare-metric" class="<?= UI_LABEL ?>">Metrik</label><?= $metric_select('skin-compare-metric') ?></div>
	</form>
	<?php $verdict = isset($pair['Sebelum']['results'][$metric], $pair['Sesudah']['results'][$metric]) && $before !== $after
		? Skin_analysis_model::verdict($pair['Sebelum']['results'][$metric]['status'], $pair['Sesudah']['results'][$metric]['status'], $M[$metric]['skala']) : NULL; ?>
	<?php if ($verdict): ?><p class="mt-3" data-skin-verdict="<?= $verdict ?>"><?= skin_verdict_chip($verdict) ?></p><?php endif; ?>
	<div class="mt-3 grid max-w-3xl grid-cols-2 gap-3 lg:gap-6">
		<?php foreach ($pair as $label => $a): $r = $a['results'][$metric] ?? NULL; ?>
			<figure class="min-w-0" data-skin-side="<?= strtolower($label) ?>">
				<figcaption class="mb-2 flex flex-wrap items-center gap-x-2 gap-y-1 text-sm">
					<span class="font-semibold text-ink-900"><?= $day($a['tanggal_pemeriksaan']) ?></span>
					<?= $r ? skin_status_badge($r['status']) : '' ?>
					<span class="text-ink-600">Rata-rata <b class="tabular text-ink-900"><?= $r ? skin_value($r['rata_rata']) : '—' ?></b></span>
				</figcaption>
				<div class="aspect-[3/4] overflow-hidden rounded-lg bg-ink-900">
					<?php if ($r && $r['foto']): ?>
						<img src="<?= html_escape(skin_photo_src($r['foto'])) ?>" alt="Foto <?= html_escape($M[$metric]['label'].' '.$label.' '.$day($a['tanggal_pemeriksaan'])) ?>" loading="lazy" decoding="async" class="h-full w-full object-contain">
					<?php endif; ?>
				</div>
			</figure>
		<?php endforeach; ?>
	</div>
</section>
