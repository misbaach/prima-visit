<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Analitik waktu & produktivitas BA Retail (Analitik::produktivitas, tahap E). Variabel: $period, $f, $query, $peta (heat_grid),
 * $hadir (attendance_rows), $belum_tertaut, $topik (topic_rows) — Retail_ba_analytics_model::report; $cities, $retailers, $stores,
 * $can_absensi (tautan Jadwal & Kehadiran).
 */
$M     = 'Retail_ba_analytics_model';
$few   = $M::FEW;
$t     = $hadir['total'];
$all   = $topik['semua'];
$level = function ($n) use ($peta) {
	if ( ! $n) return 'bg-line-100 text-ink-500';
	$r = $n / max(1, $peta['max']);
	if ($r > 0.75) return 'bg-accent font-semibold text-white';
	if ($r > 0.5) return 'bg-brand-pink-400 font-semibold text-ink-900';
	return ($r > 0.25 ? 'bg-brand-pink-200' : 'bg-brand-pink-100').' text-ink-900';
};
$head  = function ($id, $title, $desc) {
	return '<div class="border-b border-line-200 px-5 py-4"><h2 id="'.$id.'" class="text-base font-semibold text-ink-900">'.$title.'</h2>'
		.'<p class="text-sm text-ink-600">'.$desc.'</p></div>';
};
$day_peak  = $peta['hari'] ? array_search(max(array_column($peta['hari'], 'n')), array_map(function ($c) { return $c['n']; }, $peta['hari']), TRUE) : NULL;
$hour_peak = $peta['per_jam'] ? array_search(max(array_column($peta['per_jam'], 'n')), array_map(function ($c) { return $c['n']; }, $peta['per_jam']), TRUE) : NULL;
$num   = function ($v) { return str_replace('.', ',', (string) $v); };
?>

<?= page_header('Analitik', 'Kapan toko ramai, hari hadir BA yang tanpa LogBook, dan topik edukasi yang paling sering berujung pembelian.') ?>

<?php $this->load->view('analitik/_tabs', array('tab' => 'produktivitas', 'query' => $query)); ?>

<?php $this->load->view('analitik/_saring', array('base' => 'analitik/produktivitas')); ?>

<section class="mb-6 grid grid-cols-2 gap-4 xl:grid-cols-4" aria-label="Ringkasan produktivitas">
	<?= stat_tile('Hari paling ramai', $day_peak === NULL ? '—' : $M::DAYS[$day_peak], array('attr' => 'data-an-kpi="hari"',
		'sub' => array($day_peak === NULL ? 'belum ada kunjungan' : angka($peta['hari'][$day_peak]['n']).' kunjungan'))) ?>
	<?= stat_tile('Jam paling ramai', $hour_peak === NULL ? '—' : sprintf('%02d.00', $hour_peak), array('attr' => 'data-an-kpi="jam"',
		'sub' => array($hour_peak === NULL ? 'belum ada kunjungan' : angka($peta['per_jam'][$hour_peak]['n']).' kunjungan'))) ?>
	<?= stat_tile('Hari hadir tanpa LogBook', angka($t['kosong']), array('attr' => 'data-an-kpi="kosong"',
		'sub' => array($t['persen_kosong'] === NULL ? 'belum ada absensi tertaut' : $t['persen_kosong'].'% dari '.angka($t['hadir']).' hari hadir'))) ?>
	<?= stat_tile('Kunjungan per hari hadir', $t['per_hari'] === NULL ? '—' : $num($t['per_hari']), array('attr' => 'data-an-kpi="per_hari"',
		'sub' => array($t['hadir'] ? rupiah_singkat($t['nilai_per_hari']).' per hari hadir' : 'belum ada absensi tertaut'))) ?>
</section>

<section class="<?= UI_CARD ?> mb-6 min-w-0" aria-labelledby="an-heat-title" data-an-heatmap="<?= $peta['max'] ?>">
	<?= $head('an-heat-title', 'Hari &amp; jam ramai', 'Jumlah kunjungan (LogBook) per jam kunjungan; arahkan ke kotak untuk melihat konversinya. Bantu menyusun jadwal BA.') ?>
	<?php if ( ! $peta['max']): ?>
		<?= empty_state('Belum ada kunjungan', 'Tidak ada LogBook di periode & saringan ini.', 'clock') ?>
	<?php else: ?>
	<div class="scrollbar-thin overflow-x-auto px-4 pb-4 pt-3" tabindex="0" role="region" aria-label="Peta kunjungan per hari dan jam">
		<table class="w-full min-w-[34rem] table-fixed border-separate border-spacing-1 text-xs mouse:lg:min-w-0">
			<caption class="sr-only">Jumlah kunjungan per hari (baris) dan jam (kolom)</caption>
			<thead>
				<tr>
					<th scope="col" class="w-10"><span class="sr-only">Hari</span></th>
					<?php foreach ($peta['jam'] as $h): ?><th scope="col" class="px-0.5 pb-1 text-center font-medium tabular text-ink-600"><?= sprintf('%02d', $h) ?></th><?php endforeach; ?>
				</tr>
			</thead>
			<tbody>
				<?php foreach ($M::DAYS as $d => $day): ?>
					<tr data-an-heat-day="<?= $d ?>">
						<th scope="row" class="pr-2 text-left font-medium text-ink-700"><abbr title="<?= $day ?>" class="no-underline"><?= mb_substr($day, 0, 3) ?></abbr></th>
						<?php foreach ($peta['jam'] as $h): $cell = $peta['sel'][$d][$h] ?? array('n' => 0, 'beli' => 0);
							$conv = $M::pct_of($cell['beli'], $cell['n']);
							$tip  = $day.' '.sprintf('%02d.00', $h).': '.$cell['n'].' kunjungan'.($cell['n'] ? ', '.$conv.'% membeli' : ''); ?>
							<td class="p-0"><span class="grid h-11 w-full place-items-center rounded tabular mouse:lg:h-9 <?= $level($cell['n']) ?>" title="<?= $tip ?>"
								data-an-heat="<?= $d.'-'.$h ?>"><span aria-hidden="true"><?= $cell['n'] ?: '' ?></span><span class="sr-only"><?= $tip ?></span></span></td>
						<?php endforeach; ?>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<p class="mt-3 flex flex-wrap items-center gap-2 text-xs text-ink-600"><span aria-hidden="true" class="flex items-center gap-2">Sepi
			<span class="h-3 w-5 rounded-sm bg-brand-pink-100"></span><span class="h-3 w-5 rounded-sm bg-brand-pink-200"></span>
			<span class="h-3 w-5 rounded-sm bg-brand-pink-400"></span><span class="h-3 w-5 rounded-sm bg-accent"></span> Ramai</span>
			<span>· tertinggi <?= angka($peta['max']) ?> kunjungan per jam</span></p>
	</div>
	<?php endif; ?>
</section>

<section class="<?= UI_CARD ?> mb-6" aria-labelledby="an-attend-title" data-an-attendance="<?= count($hadir['rows']) ?>">
	<?= $head('an-attend-title', 'Hadir &amp; LogBook per BA', 'Hari hadir = absensi pabrik yang valid dan sudah tertaut ke akun &amp; toko. "Tanpa LogBook" = BA hadir tetapi tidak mencatat LogBook apa pun di hari itu.') ?>
	<?php if ($belum_tertaut): ?>
		<p class="border-b border-line-200 bg-brand-peach-50 px-5 py-3 text-sm text-brand-peach-800" data-an-unlinked="<?= $belum_tertaut ?>">
			<?= angka($belum_tertaut) ?> absensi valid di periode ini belum tertaut ke akun atau toko, jadi belum bisa dihitung per BA.
			<?php if ($can_absensi): ?><a href="<?= site_url('absensi-pabrik') ?>" class="font-medium underline">Lihat Absensi pabrik</a><?php endif; ?></p>
	<?php endif; ?>
	<?php if ( ! $hadir['rows']): ?>
		<?= empty_state('Belum ada absensi tertaut', 'Tidak ada absensi pabrik yang valid & tertaut di toko dalam saringan ini.', 'calendar') ?>
	<?php else: ?>
		<div class="<?= UI_TABLE_WRAP ?>" tabindex="0" role="region" aria-label="Hadir dan LogBook per BA">
			<table data-cards class="min-w-full divide-y divide-line-100 text-sm">
				<thead class="bg-paper">
					<tr>
						<th scope="col" data-card="title" class="<?= UI_TH ?>">BA</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Hari hadir</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Tanpa LogBook</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Kunjungan / hari</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Nilai / hari</th>
					</tr>
				</thead>
				<tbody class="divide-y divide-line-100">
					<?php foreach ($hadir['rows'] as $r): ?>
						<tr data-an-ba="<?= $r['id'] ?>">
							<td class="<?= UI_TD ?> min-w-44"><span class="font-medium text-ink-900"><?= html_escape($r['nama']) ?></span>
								<?php if ( ! $r['aktif']): ?><span class="block text-xs text-ink-600">nonaktif</span><?php endif; ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700" data-an-cell="hadir"><?= angka($r['hadir']) ?></td>
							<td class="<?= UI_TD ?> text-right tabular"><span class="font-medium <?= $r['kosong'] ? 'text-brand-pink-800' : 'text-ink-700' ?>" data-an-cell="kosong"><?= angka($r['kosong']) ?><?= $r['persen_kosong'] ? ' · '.$r['persen_kosong'].'%' : '' ?></span>
								<?php if ($r['tanggal_kosong']): ?><span class="block text-xs text-ink-600" data-an-cell="tanggal"><?= implode(', ', array_map(function ($d) { return tanggal_indo($d, 'short'); }, $r['tanggal_kosong'])) ?><?= $r['kosong'] > count($r['tanggal_kosong']) ? ', …' : '' ?></span><?php endif; ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700" data-an-cell="per_hari"><?= $r['per_hari'] === NULL ? '—' : $num($r['per_hari']) ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-900" data-an-cell="nilai_per_hari"><?= rupiah_singkat($r['nilai_per_hari']) ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php endif; ?>
</section>

<section class="<?= UI_CARD ?> mb-6" aria-labelledby="an-topic-title" data-an-topics="<?= $topik['jumlah'] ?>">
	<?= $head('an-topic-title', 'Topik edukasi → pembelian', 'Topik di LogBook dipecah per koma; per topik: kunjungan, persen yang membeli, dan nilai per kunjungan dibanding rata-rata semua kunjungan'
		.($all['konversi'] === NULL ? '.' : ' ('.$all['konversi'].'% membeli, '.rupiah_singkat($all['per_kunjungan']).' per kunjungan).')) ?>
	<?php if ( ! $topik['rows']): ?>
		<?= empty_state('Belum ada topik edukasi', 'Tidak ada LogBook bertopik edukasi di periode & saringan ini.', 'book') ?>
	<?php else: ?>
		<div class="<?= UI_TABLE_WRAP ?>" tabindex="0" role="region" aria-label="Topik edukasi">
			<table data-cards class="min-w-full divide-y divide-line-100 text-sm">
				<thead class="bg-paper">
					<tr>
						<th scope="col" data-card="title" class="<?= UI_TH ?>">Topik</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Kunjungan</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Membeli</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Nilai / kunjungan</th>
					</tr>
				</thead>
				<tbody class="divide-y divide-line-100">
					<?php foreach ($topik['rows'] as $r): ?>
						<tr data-an-topic="<?= html_escape(mb_strtolower($r['label'])) ?>">
							<td class="<?= UI_TD ?> min-w-56 font-medium text-ink-900"><?= html_escape($r['label']) ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700" data-an-cell="n"><?= angka($r['n']) ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-900" data-an-cell="konversi"><?= $r['konversi'] === NULL ? '—' : $r['konversi'].'%' ?>
								<?php if ($r['selisih'] !== NULL && $r['selisih'] !== 0): ?><span class="block text-xs <?= $r['selisih'] > 0 ? 'text-brand-mint-800' : 'text-brand-pink-800' ?>" data-an-cell="selisih"><?= ($r['selisih'] > 0 ? '+' : '−').abs($r['selisih']) ?> poin dari rata-rata</span><?php endif; ?>
								<?php if ($r['n'] < $few): ?><span class="block text-xs text-ink-600" data-an-few>data sedikit</span><?php endif; ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700" data-an-cell="per_kunjungan"><?= rupiah_singkat($r['per_kunjungan']) ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<p class="border-t border-line-200 px-5 py-3 text-xs text-ink-600"><?= angka($topik['jumlah']) ?> topik berbeda<?= $topik['jumlah'] > count($topik['rows']) ? ' (ditampilkan '.count($topik['rows']).' teratas)' : '' ?>.
			<?= $topik['tanpa'] ? angka($topik['tanpa']).' kunjungan tanpa topik edukasi.' : '' ?> Satu kunjungan bisa membahas beberapa topik.</p>
	<?php endif; ?>
</section>
