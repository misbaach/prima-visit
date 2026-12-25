<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Tab Analisis kulit (semua peran sejak Mark-Vu Tahap 1B, keputusan 24 Des 2026: bagian Mark-Vu — customer/_tab_markvu — lalu
 * bagian LineVu; isi LineVu keputusan 17 Des 2026, tata letak revisi UI 17 Des 2026 —
 * docs/keputusan/2026-12-17-revisi-ui-data-customer.md): rekap skin check, grafik Usia kulit | Kelembapan, grafik metrik terpilih
 * vs rata-rata kelompok usia (selebar kartu), Bandingkan dua tanggal (foto, skor rata-rata, kondisi Baik/Normal/Buruk dari LineVu).
 * Grafik metrik & kartu Bandingkan punya pilihan metrik sendiri (grafik / metrik) yang ditukar tanpa memuat ulang (revisi 17 Des 2026).
 * Variabel: $c, $history (Skin_analysis_model::history — terlama dulu), $metric (Bandingkan), $chart (grafik), $before, $after (id), $groups
 * (Skin_analysis_model::age_group_averages), $can_linevu, $skin_base (NULL = tanggal tanpa tautan), $day, $markvu
 * (Markvu_model::for_customer)
 * Progres kulit (23 Des 2026): $skin_summary (compare semua metrik, NULL bila tanggal sama), $skin_between (belanja kasir PDC di antara
 * kedua tanggal; semua peran sejak 25 Des 2026, sama dengan tab Riwayat belanja).
 */
$M      = Skin_analysis_model::METRICS;
$short  = function ($key) use ($M) { return preg_replace('/\s*\(.*\)$/', '', $M[$key]['label']); };
$age_at = function ($a) { return $a['tanggal_lahir'] ? (int) date_diff(date_create($a['tanggal_lahir']), date_create($a['tanggal_pemeriksaan']))->y : NULL; };
$labels = array_map(function ($a) { return date('d/m/y', strtotime($a['tanggal_pemeriksaan'])); }, array_values($history));
$last   = $history ? end($history) : NULL;
$first  = $history ? reset($history) : NULL;
$dates  = array_merge(array_column($history, 'tanggal_pemeriksaan'), array_column($markvu, 'tanggal_pemeriksaan'));
$counts = array_filter(array(
	$markvu ? angka(count($markvu)).' kali cek Mark-Vu' : '',
	$history ? angka(count($history)).' kali skin check LineVu' : '',
));
$keep   = array('tab' => 'analisis', 'metrik' => $metric, 'grafik' => $chart, 'sebelum' => $before, 'sesudah' => $after);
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
		<p class="mt-0.5 text-sm text-ink-600"><?= $dates ? implode(' · ', $counts).', terakhir '.$day(max($dates)) : 'Belum ada hasil skin check.' ?></p>
	</div>
	<?php if ($can_linevu): ?>
		<a href="<?= site_url('pdc/analisis-kulit/tambah?hp='.rawurlencode($c['no_hp'])) ?>" class="<?= UI_BTN_PRIMARY ?> shrink-0" data-pdc-linevu-import>
			<?= icon('upload', 'h-4 w-4') ?> Impor LineVu</a>
	<?php endif; ?>
</section>

<?php if ($markvu) $this->load->view('customer/_tab_markvu', array('markvu' => $markvu, 'day' => $day)); ?>

<?php if ( ! $history): ?>
	<?php if ( ! $markvu): ?>
		<div class="<?= UI_CARD ?>"><?= empty_state('Belum ada hasil Analisis Kulit', $can_linevu ? 'Impor laporan PDF mesin LineVu lewat tombol di atas.' : 'Hasil cek kulit Mark-Vu (toko) dan LineVu (Primaderma Center) akan tampil di sini.', 'sparkles') ?></div>
	<?php endif; ?>
<?php return; endif; ?>

<!-- Rekap skin check LineVu -->
<section class="<?= UI_CARD ?> mb-6 overflow-hidden" aria-labelledby="skin-recap" data-skin-recap>
	<div class="px-5 py-4">
		<h2 id="skin-recap" class="text-base font-semibold text-ink-900">Skin check LineVu</h2>
		<p class="mt-0.5 text-sm text-ink-600">Dari mesin LineVu Primaderma Center. Grafik &amp; perbandingan di bawah hanya untuk hasil LineVu.</p>
	</div>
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
						<td class="<?= UI_TD ?> whitespace-nowrap"><?php if ($skin_base): ?><a href="<?= site_url($skin_base.'/lihat/'.(int) $id) ?>" class="<?= UI_LINK ?> font-semibold"><?= $day($a['tanggal_pemeriksaan']) ?></a><?php else: ?><span class="font-semibold text-ink-900"><?= $day($a['tanggal_pemeriksaan']) ?></span><?php endif; ?></td>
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

<!-- Grafik per metrik vs rata-rata kelompok usia: semua metrik dirender, dropdown hanya menukar yang tampil (tanpa memuat ulang,
     revisi 17 Des 2026); pilihan grafik tidak mengubah kartu Bandingkan (param grafik, bukan metrik) -->
<?php
$metric_chart = function ($k) use ($history, $groups, $age_at, $real, $labels, $M) {
	$group = array();
	foreach ($history as $a) {
		$g = $age_at($a) === NULL ? NULL : intdiv($age_at($a), Skin_analysis_model::AGE_GROUP_YEARS);
		$group[] = $g !== NULL && isset($groups[$g][$k]) && $groups[$g][$k]['n'] >= Skin_analysis_model::AGE_GROUP_MIN ? $groups[$g][$k]['rata'] : NULL;
	}
	$series = array(array('label' => 'Skor pelanggan', 'values' => array_map(function ($a) use ($k) { return $a['results'][$k]['rata_rata'] ?? NULL; }, array_values($history)), 'tone' => 'pink'));
	$has    = (bool) array_filter($group, 'is_numeric');
	if ($has) $series[] = array('label' => 'Rata-rata kelompok usia', 'values' => $group, 'tone' => 'ink', 'dash' => TRUE);
	$band = $real === NULL ? NULL : intdiv($real, Skin_analysis_model::AGE_GROUP_YEARS) * Skin_analysis_model::AGE_GROUP_YEARS;
	$now  = $has ? end($group) : NULL;
	$note = $has ? 'Garis putus: rata-rata usia '.($band !== NULL ? $band.'–'.($band + 9) : 'sekelompok').($now !== NULL ? ' ('.angka(round($now)).')' : '')
		: 'Rata-rata kelompok usia muncul setelah ada '.Skin_analysis_model::AGE_GROUP_MIN.' hasil dari customer seusia (tanggal lahir terisi).';
	return array($note, line_chart($labels, $series, 'Grafik '.$M[$k]['label'].' pelanggan dibanding rata-rata kelompok usia', 960), $has);
};
$metric_options = function ($selected) use ($M) {
	$out = '';
	foreach ($M as $k => $m) $out .= '<option value="'.$k.'"'.($k === $selected ? ' selected' : '').'>'.html_escape($m['label']).'</option>';
	return $out;
};
?>
<section class="<?= UI_CARD ?> mb-6 p-5" aria-labelledby="skin-metric-label" data-skin-metric="<?= $chart ?>" data-skin-scope="grafik">
	<div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
		<?php foreach ($M as $k => $m): list($note, , $has) = $chart_data[$k] = $metric_chart($k); ?>
			<div data-skin-panel="<?= $k ?>" <?= $k === $chart ? '' : 'hidden' ?>>
				<h2 class="text-base font-semibold text-ink-900"><?= html_escape($short($k)) ?></h2>
				<p class="mt-0.5 text-sm text-ink-600"<?= $has ? '' : ' data-skin-group-empty' ?>><?= $note ?></p>
			</div>
		<?php endforeach; ?>
		<div class="shrink-0 sm:w-60">
			<label id="skin-metric-label" for="skin-chart-metric" class="sr-only">Metrik grafik</label>
			<select id="skin-chart-metric" class="<?= UI_INPUT ?> !mt-0" data-skin-pick><?= $metric_options($chart) ?></select>
		</div>
	</div>
	<?php foreach ($M as $k => $m): ?>
		<div class="mt-4" data-skin-panel="<?= $k ?>" <?= $k === $chart ? '' : 'hidden' ?>><?= $chart_data[$k][1] ?></div>
	<?php endforeach; ?>
</section>

<!-- Bandingkan dua tanggal: ganti tanggal memuat ulang (kembali ke kartu ini), ganti metrik hanya menukar panel (tanpa memuat ulang) -->
<?php
$pair  = array('Sebelum' => $history[$before], 'Sesudah' => $history[$after]);
$score = function ($a, $k) { return isset($a['results'][$k]['rata_rata']) && is_numeric($a['results'][$k]['rata_rata']) ? (float) $a['results'][$k]['rata_rata'] : NULL; };
$compare = function ($k) use ($pair, $before, $after, $score, $M) {
	$both = isset($pair['Sebelum']['results'][$k], $pair['Sesudah']['results'][$k]) && $before !== $after;
	if ( ! $both) return array(NULL, '');
	$verdict = Skin_analysis_model::verdict($pair['Sebelum']['results'][$k]['status'], $pair['Sesudah']['results'][$k]['status'], $M[$k]['skala']);
	$s0 = $score($pair['Sebelum'], $k); $s1 = $score($pair['Sesudah'], $k);
	$delta = $s0 === NULL || $s1 === NULL ? NULL : (int) round($s1 - $s0);
	return array($verdict, $delta === NULL ? '' : ($delta === 0 ? 'skor sama' : 'skor '.($delta < 0 ? 'turun ' : 'naik ').abs($delta)));
};
?>
<section class="<?= UI_CARD ?> scroll-mt-4 p-5" id="skin-compare-card" aria-labelledby="skin-compare" data-skin-compare data-skin-scope="banding">
	<h2 id="skin-compare" class="text-base font-semibold text-ink-900">Bandingkan dua tanggal</h2>
	<form method="get" action="<?= site_url('customer/lihat/'.$c['id']) ?>#skin-compare-card" class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-3">
		<?= $hidden(array('sebelum', 'sesudah', 'metrik', 'grafik')) ?>
		<input type="hidden" name="grafik" value="<?= $chart ?>" data-skin-keep="grafik">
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
			<select id="skin-compare-metric" name="metrik" class="<?= UI_INPUT ?>" data-skin-pick><?= $metric_options($metric) ?></select>
		</div>
	</form>
	<?php foreach ($M as $k => $m): list($verdict, $delta_note) = $compare($k); ?>
		<div data-skin-panel="<?= $k ?>" <?= $k === $metric ? '' : 'hidden' ?>>
			<?php if ($verdict): ?>
				<p class="mt-3 flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-ink-600" data-skin-verdict="<?= $verdict ?>"><?= skin_verdict_chip($verdict, $delta_note) ?>
					<?php if ($m['skala'] === 'status'): ?><span>Membaik atau memburuk menurut kondisi Baik/Normal/Buruk dari LineVu.</span><?php endif; ?></p>
			<?php endif; ?>
			<div class="mx-auto mt-4 grid max-w-3xl grid-cols-2 gap-3 lg:gap-6">
				<?php foreach ($pair as $label => $a): $r = $a['results'][$k] ?? NULL; ?>
					<figure class="min-w-0" data-skin-side="<?= strtolower($label) ?>">
						<figcaption class="mb-2 flex flex-wrap items-center gap-x-2 gap-y-1 text-sm">
							<span class="font-semibold text-ink-900"><?= $day($a['tanggal_pemeriksaan']) ?></span>
							<?= $r ? skin_status_badge($r['status']) : '' ?>
							<span class="text-ink-600">Skor <span class="tabular text-ink-900"><?= $r ? skin_value($r['rata_rata']) : '—' ?></span></span>
						</figcaption>
						<div class="aspect-[3/4] overflow-hidden rounded-lg bg-line-100">
							<?php if ($r && $r['foto']): ?>
								<img src="<?= html_escape(skin_photo_src($r['foto'])) ?>" alt="Foto <?= html_escape($m['label'].' '.$label.' '.$day($a['tanggal_pemeriksaan'])) ?>" loading="lazy" decoding="async" class="h-full w-full object-contain">
							<?php else: ?>
								<p class="grid h-full place-items-center px-4 text-center text-sm text-ink-500">Foto tidak tersedia</p>
							<?php endif; ?>
						</div>
					</figure>
				<?php endforeach; ?>
			</div>
		</div>
	<?php endforeach; ?>
	<?php if ($skin_summary): $sum = $skin_summary['jumlah']; ?>
		<div class="mt-5 border-t border-line-200 pt-4" data-skin-summary>
			<p class="flex flex-wrap items-center gap-2 text-sm text-ink-700"><span class="font-medium text-ink-900">Semua metrik:</span>
				<?php foreach (array('membaik', 'memburuk', 'tetap', 'berubah') as $v): if ( ! $sum[$v]) continue; ?>
					<span data-skin-summary-count="<?= $v ?>"><?= skin_verdict_chip($v, $sum[$v].' metrik') ?></span>
				<?php endforeach; ?></p>
			<?php if ($skin_between !== NULL): ?>
				<h3 class="mt-4 text-sm font-semibold text-ink-900">Belanja di Primaderma Center di antara kedua tanggal</h3>
				<?php if ( ! $skin_between): ?>
					<p class="mt-1 text-sm text-ink-600" data-skin-between-empty>Tidak ada belanja di kasir Primaderma Center di antara kedua cek.</p>
				<?php else: ?>
					<ul class="mt-2 divide-y divide-line-100 rounded-md border border-line-200 text-sm" data-skin-between>
						<?php foreach ($skin_between as $o): ?>
							<li class="flex flex-wrap justify-between gap-x-4 gap-y-1 px-3 py-2">
								<span class="min-w-0"><span class="font-medium text-ink-900"><?= $day(substr($o['tanggal'], 0, 10)) ?></span>
									<span class="text-ink-700">· <?= html_escape(implode(', ', array_map(function ($i) { return nama_ringkas($i['nama']).($i['qty'] > 1 ? ' ×'.angka($i['qty']) : ''); }, $o['barang'])) ?: 'tanpa rincian barang') ?></span></span>
								<span class="whitespace-nowrap tabular text-ink-900"><?= rupiah($o['grand_total']) ?></span>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			<?php endif; ?>
		</div>
	<?php endif; ?>
</section>
<?= page_script('customer-analisis') ?>
