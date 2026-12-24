<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Satu sisi wajah laporan lengkap Mark-Vu (Tahap 3B, di dalam markvu/_lengkap). Variabel: $key (depan|kiri|kanan), $s (ringkasan
 * sisi Markvu_full_report — skor, usia_kulit, masalah, indikator, baumann, teks, riwayat), $images (kode indikator => foto terunduh).
 * Indikator dikelompokkan per kategori (peta Markvu_full_report::CATEGORIES); rinciannya dibuka per indikator.
 */
$label    = Markvu_full_report::SIDE_LABELS[$key];
$problems = array_filter(array('Serius' => $s['masalah']['serius'], 'Sedang' => $s['masalah']['sedang'],
	'Umum' => $s['masalah']['umum']), 'strlen');
$cats     = array();
foreach ($s['indikator'] as $code => $i) $cats[$i['kategori']][$code] = $i;
$history  = count($s['riwayat']) > 1 ? $s['riwayat'] : array();
$texts    = markvu_texts($s['teks']);
$fact     = function ($name, $value) {
	return '<div><dt class="text-xs font-medium text-ink-600">'.$name.'</dt><dd class="mt-0.5 text-ink-900">'.$value.'</dd></div>';
};
?>
<div class="space-y-6">
	<dl class="grid grid-cols-2 gap-x-6 gap-y-3 rounded-lg bg-paper p-4 text-sm sm:grid-cols-4" data-markvu-side-summary>
		<?= $fact('Skor sisi '.strtolower($label), $s['skor'] !== NULL ? '<b class="tabular">'.(int) $s['skor'].'</b> / 100' : '—') ?>
		<?= $fact('Usia kulit', $s['usia_kulit'] !== NULL ? '<b class="tabular">'.(int) $s['usia_kulit'].'</b> tahun' : '—') ?>
		<?php foreach ($problems ?: array('Masalah' => '') as $level => $name): ?>
			<?= $fact($problems ? 'Masalah '.strtolower($level) : 'Masalah', html_escape($name !== '' ? $name : '—')) ?>
		<?php endforeach; ?>
	</dl>

	<?php if ($cats): ?>
	<div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-2">
		<?php foreach (Markvu_full_report::CATEGORIES as $cat => $title): if (empty($cats[$cat])) continue; ?>
			<section class="<?= UI_CARD ?>" data-markvu-category="<?= $cat ?>">
				<h4 class="px-5 pt-4 text-sm font-semibold text-ink-900"><?= $title ?></h4>
				<ul class="mt-1 divide-y divide-line-100">
					<?php foreach ($cats[$cat] as $code => $i): ?>
						<li><details class="group px-5 py-3" data-markvu-indicator="<?= (int) $code ?>">
							<summary class="flex min-h-11 cursor-pointer list-none flex-col justify-center">
								<span class="flex items-center justify-between gap-2 text-sm">
									<span class="min-w-0 truncate font-medium text-ink-900"><?= html_escape($i['nama']) ?></span>
									<span class="flex shrink-0 items-center gap-2"><?= markvu_level_badge($i['tingkat']) ?>
										<b class="w-8 text-right tabular text-ink-900"><?= $i['nilai'] !== NULL ? (int) $i['nilai'] : '—' ?></b>
										<?= icon('chevron-down', 'h-4 w-4 text-ink-500 transition-transform group-open:rotate-180') ?></span>
								</span>
								<?= markvu_bar($i['nama'], $i['nilai'], $i['tingkat']) ?>
							</summary>
							<div class="space-y-2 pt-3 text-sm text-ink-700">
								<?php if ($i['rentang'] !== ''): ?><p><b class="font-medium text-ink-900">Rentang:</b> <?= html_escape($i['rentang']) ?></p><?php endif; ?>
								<?php if ($i['uraian'] !== ''): ?><p class="whitespace-pre-line"><?= html_escape($i['uraian']) ?></p><?php endif; ?>
								<?php if ($i['perhatian'] !== ''): ?>
									<p class="whitespace-pre-line"><b class="font-medium text-ink-900">Perhatian:</b> <?= html_escape($i['perhatian']) ?></p>
								<?php endif; ?>
								<?php if (isset($images[$code])): ?>
									<img src="<?= html_escape(skin_photo_src($images[$code]['foto'])) ?>" alt="<?= html_escape('Gambar analisis '.$i['nama']) ?>"
										loading="lazy" decoding="async" class="mt-1 max-h-72 w-auto rounded-lg bg-line-100" data-markvu-indicator-image>
								<?php endif; ?>
							</div>
						</details></li>
					<?php endforeach; ?>
				</ul>
			</section>
		<?php endforeach; ?>
	</div>
	<?php endif; ?>

	<?php if ($s['baumann']) $this->load->view('markvu/_baumann', array('b' => $s['baumann'])); ?>

	<?php if ($texts !== '' || $history): ?>
		<section class="<?= UI_CARD ?> space-y-4 p-5" data-markvu-side-texts>
			<?= $texts ?>
			<?php if ($history): ?>
				<div data-markvu-history>
					<h3 class="text-sm font-semibold text-ink-900">Riwayat skor di alat</h3>
					<p class="mt-1 text-sm text-ink-700"><?= implode(' · ', array_map(function ($h) {
						return tanggal_indo($h['tanggal'], 'short').' <b class="tabular">'.(int) $h['skor'].'</b>';
					}, $history)) ?></p>
				</div>
			<?php endif; ?>
		</section>
	<?php endif; ?>
</div>
