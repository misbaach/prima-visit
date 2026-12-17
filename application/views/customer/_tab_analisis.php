<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Tab Analisis kulit (Admin & pemegang pdc.linevu; isi keputusan 17 Des 2026, tata letak revisi UI 17 Des 2026 —
 * docs/keputusan/2026-12-17-revisi-ui-data-customer.md): rekap skin check, grafik Usia kulit | Kelembapan, grafik metrik terpilih
 * vs rata-rata kelompok usia (selebar kartu), Bandingkan dua tanggal (foto, skor rata-rata, kondisi Baik/Normal/Buruk dari LineVu).
 * Metrik dipilih di kartu Bandingkan dan berlaku juga untuk grafik metrik.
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
$card_head = function ($id, $title, $sub) {
	return '<h2 id="'.$id.'" class="text-base font-semibold text-ink-900">'.$title.'</h2><p class="mt-0.5 text-sm text-ink-600">'.$sub.'</p>';
};
?>
<section class="<?= UI_CARD ?> mb-6 flex flex-col gap-3 p-5 sm:flex-row sm:items-center sm:justify-between" data-pdc-profile-analyses>
	<div>
		<h2 class="text-base font-semibold text-ink-900">Analisis kulit</h2>
		<p class="mt-0.5 text-sm text-ink-600"><?= $history ? angka(count($history)).' kali skin check, terakhir '.$day($last['tanggal_pemeriksaan']) : 'Belum ada hasil skin check.' ?></p>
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
<section class="<?= UI_CARD ?> mb-6 overflow-hidden" aria-labelledby="skin-recap" data-skin-recap>
	<h2 id="skin-recap" class="px-5 py-4 text-base font-semibold text-ink-900">Rekap skin check</h2>
	<div class="<?= UI_TABLE_WRAP ?>">
		<table data-cards class="min-w-full divide-y divide-line-100 text-sm">
			<thead class="bg-paper"><tr>
				<th scope="col" data-card="title" class="<?= UI_TH ?>">Tanggal</th>
				<th scope="col" class="<?= UI_TH ?>">Usia kulit</th>
				<th scope="col" class="<?= UI_TH ?>">Tipe</th>
				<th scope="col" class="<?= UI_TH ?>">Kelembapan</th>
				<th scope="col" class="<?= UI_TH ?>">Perlu perhatian</th>
			</tr></thead>
			<tbody class="divide-y divide-line-100">
				<?php foreach (array_reverse($history, TRUE) as $id => $a):
					$bad = array_keys(array_filter($a['results'] ?? array(), function ($r) { return $r['status'] === 'Buruk'; })); ?>
					<tr data-pdc-profile-analysis="<?= (int) $id ?>">
						<td class="<?= UI_TD ?> whitespace-nowrap"><a href="<?= site_url($skin_base.'/lihat/'.(int) $id) ?>" class="<?= UI_LINK ?> font-semibold"><?= $day($a['tanggal_pemeriksaan']) ?></a></td>
						<td class="<?= UI_TD ?> whitespace-nowrap tabular text-ink-900"><?= skin_value($a['usia_kulit'], ' th') ?><?php if ($age_at($a) !== NULL): ?> <span class="text-ink-600">(usia <?= $age_at($a) ?>)</span><?php endif; ?></td>
						<td class="<?= UI_TD ?> text-ink-900"><?= html_escape((string) $a['tipe_kulit']) ?: '—' ?></td>
						<td class="<?= UI_TD ?> whitespace-nowrap tabular text-ink-900" title="T <?= skin_value($a['kelembapan_t']) ?> / U <?= skin_value($a['kelembapan_u']) ?>"><?= skin_value($a['kelembapan_total'], '%') ?></td>
						<td class="<?= UI_TD ?>" data-skin-attention>
							<?php if ( ! $bad): ?><span class="text-ink-600">—</span><?php else: ?>
								<span class="flex flex-wrap gap-1.5"><?php foreach ($bad as $k): ?><span class="whitespace-nowrap rounded-full bg-brand-peach-100 px-2 py-0.5 text-xs font-medium text-brand-peach-800"><?= html_escape($short($k)) ?></span><?php endforeach; ?></span>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
</section>

<!-- Usia kulit | Kelembapan -->
<?php
$real = $age_at($last);
$gap  = $real !== NULL && $last['usia_kulit'] !== NULL ? (int) $last['usia_kulit'] - $real : NULL;
$age_note  = 'Terakhir '.skin_value($last['usia_kulit'], ' th').($gap === NULL ? '' : ', '.($gap === 0 ? 'sama dengan usia' : abs($gap).' tahun lebih '.($gap < 0 ? 'muda' : 'tua').' dari usia'));
$move = count($history) > 1 && $last['kelembapan_total'] !== NULL && $first['kelembapan_total'] !== NULL ? (int) $last['kelembapan_total'] - (int) $first['kelembapan_total'] : NULL;
$moist_note = 'Terakhir '.skin_value($last['kelembapan_total'], '%').($move === NULL ? '' : ', '.($move === 0 ? 'sama dengan ' : ($move > 0 ? 'naik ' : 'turun ').abs($move).' poin sejak ').$day($first['tanggal_pemeriksaan']));
?>
<div class="mb-6 grid grid-cols-1 gap-6 xl:grid-cols-2">
	<section class="<?= UI_CARD ?> p-5" aria-labelledby="skin-age" data-skin-age>
		<?= $card_head('skin-age', 'Usia kulit', $age_note) ?>
		<div class="mt-4"><?= line_chart($labels, array(array('label' => 'Usia kulit (th)', 'values' => array_column($history, 'usia_kulit'), 'tone' => 'pink')), 'Grafik usia kulit per tanggal cek', 520) ?></div>
	</section>
	<section class="<?= UI_CARD ?> p-5" aria-labelledby="skin-moist" data-skin-moist>
		<?= $card_head('skin-moist', 'Kelembapan', $moist_note) ?>
		<div class="mt-4"><?= line_chart($labels, array(array('label' => 'Kelembapan (%)', 'values' => array_column($history, 'kelembapan_total'), 'tone' => 'mint', 'unit' => '%')), 'Grafik kelembapan per tanggal cek', 520) ?></div>
	</section>
</div>

<!-- Metrik terpilih vs rata-rata kelompok usia -->
<?php
$group = array();
foreach ($history as $a) {
	$g = $age_at($a) === NULL ? NULL : intdiv($age_at($a), Skin_analysis_model::AGE_GROUP_YEARS);
	$group[] = $g !== NULL && isset($groups[$g][$metric]) && $groups[$g][$metric]['n'] >= Skin_analysis_model::AGE_GROUP_MIN ? $groups[$g][$metric]['rata'] : NULL;
}
$band   = $real === NULL ? NULL : intdiv($real, Skin_analysis_model::AGE_GROUP_YEARS) * Skin_analysis_model::AGE_GROUP_YEARS;
$series = array(array('label' => 'Skor pelanggan', 'values' => array_map(function ($a) use ($metric) { return $a['results'][$metric]['rata_rata'] ?? NULL; }, array_values($history)), 'tone' => 'pink'));
$has_group = (bool) array_filter($group, 'is_numeric');
if ($has_group) $series[] = array('label' => 'Rata-rata kelompok usia', 'values' => $group, 'tone' => 'ink', 'dash' => TRUE);
$group_now = $has_group ? end($group) : NULL;
$metric_note = $has_group ? 'Garis putus: rata-rata usia '.($band !== NULL ? $band.'–'.($band + 9) : 'sekelompok').($group_now !== NULL ? ' ('.angka(round($group_now)).')' : '')
	: 'Skor rata-rata per tanggal cek.';
?>
<section class="<?= UI_CARD ?> mb-6 p-5" aria-labelledby="skin-metric" data-skin-metric="<?= $metric ?>">
	<?= $card_head('skin-metric', html_escape($short($metric)), $metric_note) ?>
	<div class="mt-4"><?= line_chart($labels, $series, 'Grafik '.$M[$metric]['label'].' pelanggan dibanding rata-rata kelompok usia', 960) ?></div>
	<?php if ( ! $has_group): ?><p class="mt-2 text-xs text-ink-600" data-skin-group-empty>Rata-rata kelompok usia muncul setelah ada <?= Skin_analysis_model::AGE_GROUP_MIN ?> hasil dari customer seusia (tanggal lahir terisi).</p><?php endif; ?>
</section>

<!-- Bandingkan dua tanggal -->
<?php
$pair  = array('Sebelum' => $history[$before], 'Sesudah' => $history[$after]);
$score = function ($a) use ($metric) { return isset($a['results'][$metric]['rata_rata']) && is_numeric($a['results'][$metric]['rata_rata']) ? (float) $a['results'][$metric]['rata_rata'] : NULL; };
$both  = isset($pair['Sebelum']['results'][$metric], $pair['Sesudah']['results'][$metric]) && $before !== $after;
$verdict = $both ? Skin_analysis_model::verdict($pair['Sebelum']['results'][$metric]['status'], $pair['Sesudah']['results'][$metric]['status'], $M[$metric]['skala']) : NULL;
$delta = $both && $score($pair['Sebelum']) !== NULL && $score($pair['Sesudah']) !== NULL ? (int) round($score($pair['Sesudah']) - $score($pair['Sebelum'])) : NULL;
$delta_note = $delta === NULL ? '' : ($delta === 0 ? 'skor sama' : 'skor '.($delta < 0 ? 'turun ' : 'naik ').abs($delta));
?>
<section class="<?= UI_CARD ?> p-5" aria-labelledby="skin-compare" data-skin-compare>
	<h2 id="skin-compare" class="text-base font-semibold text-ink-900">Bandingkan dua tanggal</h2>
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
		<div>
			<label for="skin-compare-metric" class="<?= UI_LABEL ?>">Metrik</label>
			<select id="skin-compare-metric" name="metrik" class="<?= UI_INPUT ?>" data-autosubmit>
				<?php foreach ($M as $k => $m): ?><option value="<?= $k ?>" <?= $k === $metric ? 'selected' : '' ?>><?= html_escape($m['label']) ?></option><?php endforeach; ?>
			</select>
		</div>
	</form>
	<?php if ($verdict): ?>
		<p class="mt-3 flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-ink-600" data-skin-verdict="<?= $verdict ?>"><?= skin_verdict_chip($verdict, $delta_note) ?>
			<?php if ($M[$metric]['skala'] === 'status'): ?><span>Membaik atau memburuk menurut kondisi Baik/Normal/Buruk dari LineVu.</span><?php endif; ?></p>
	<?php endif; ?>
	<div class="mx-auto mt-4 grid max-w-3xl grid-cols-2 gap-3 lg:gap-6">
		<?php foreach ($pair as $label => $a): $r = $a['results'][$metric] ?? NULL; ?>
			<figure class="min-w-0" data-skin-side="<?= strtolower($label) ?>">
				<figcaption class="mb-2 flex flex-wrap items-center gap-x-2 gap-y-1 text-sm">
					<span class="font-semibold text-ink-900"><?= $day($a['tanggal_pemeriksaan']) ?></span>
					<?= $r ? skin_status_badge($r['status']) : '' ?>
					<span class="text-ink-600">Skor <span class="tabular text-ink-900"><?= $r ? skin_value($r['rata_rata']) : '—' ?></span></span>
				</figcaption>
				<div class="aspect-[3/4] overflow-hidden rounded-lg bg-line-100">
					<?php if ($r && $r['foto']): ?>
						<img src="<?= html_escape(skin_photo_src($r['foto'])) ?>" alt="Foto <?= html_escape($M[$metric]['label'].' '.$label.' '.$day($a['tanggal_pemeriksaan'])) ?>" loading="lazy" decoding="async" class="h-full w-full object-contain">
					<?php else: ?>
						<p class="grid h-full place-items-center px-4 text-center text-sm text-ink-500">Foto tidak tersedia</p>
					<?php endif; ?>
				</div>
			</figure>
		<?php endforeach; ?>
	</div>
</section>
