<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Isi laporan Mark-Vu (pratinjau & halaman hasil). Variabel: $d (Markvu_report::normalize — tanggal, nomor_cek, skor, usia_kulit,
 * masalah_utama, permukaan, dalam, rincian, teks; + lengkap = laporan 3 sisi, Tahap 3A), $photos (opsional, halaman hasil:
 * Markvu_photo_model::for_check — gambar indikator). Laporan lengkap (Tahap 3B): ringkasan dari sisi depan, lalu tab per sisi
 * (markvu/_lengkap). Teks vendor selalu di-escape.
 */
$full   = ! empty($d['lengkap']['sisi']);
$main   = Markvu_full_report::main($d);
$groups = array('permukaan' => 'Permukaan kulit', 'dalam' => 'Lapisan dalam');
$tile   = function ($label, $value, $attr) {
	return '<div class="rounded-lg border border-line-200 bg-white p-4" '.$attr.'><p class="text-xs font-medium text-ink-600">'.$label.'</p>'
		.'<p class="mt-1 text-2xl font-semibold tabular text-ink-900">'.$value.'</p></div>';
};
$unit = function ($n, $suffix) { return $n !== NULL ? (int) $n.'<span class="text-sm font-normal text-ink-600"> '.$suffix.'</span>' : '—'; };
?>
<div class="space-y-6" data-markvu-hasil>
	<div>
		<div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
			<?= $tile('Skor kulit', $unit($main['skor'], '/ 100'), 'data-markvu-skor') ?>
			<?= $tile('Usia kulit', $unit($main['usia_kulit'], 'tahun'), 'data-markvu-usia') ?>
			<?= $tile('Masalah utama', '<span class="text-lg">'.html_escape($main['masalah_utama'] !== '' ? $main['masalah_utama'] : '—').'</span>',
				'data-markvu-masalah') ?>
			<?= $tile('Tanggal cek', '<span class="text-lg">'.tanggal_indo($d['tanggal'], 'short').'</span>', 'data-markvu-tanggal') ?>
		</div>
		<?php if ($full && isset($d['lengkap']['sisi']['depan'])): ?>
			<p class="mt-2 text-xs text-ink-600" data-markvu-main-note>Ringkasan dari foto sisi depan.</p>
		<?php endif; ?>
	</div>

	<?php if ($full): ?>
		<?php $this->load->view('markvu/_lengkap', array('sides' => $d['lengkap']['sisi'], 'photos' => isset($photos) ? $photos : array())); ?>
	<?php else: ?>
	<div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
		<?php foreach ($groups as $key => $title): ?>
			<section class="<?= UI_CARD ?> p-5" data-markvu-group="<?= $key ?>">
				<h3 class="text-base font-semibold text-ink-900"><?= $title ?></h3>
				<?php if ( ! $d[$key]): ?>
					<p class="mt-3 text-sm text-ink-600">Tidak ada di laporan.</p>
				<?php else: ?>
					<ul class="mt-3 space-y-3">
						<?php foreach ($d[$key] as $s): ?>
							<li data-markvu-score="<?= html_escape($s['kode']) ?>">
								<div class="flex items-center justify-between gap-2 text-sm">
									<span class="min-w-0 truncate font-medium text-ink-900"><?= html_escape($s['nama']) ?></span>
									<span class="flex shrink-0 items-center gap-2"><?= markvu_level_badge($s['tingkat'], $s['keterangan']) ?>
										<b class="w-8 text-right tabular text-ink-900"><?= (int) $s['nilai'] ?></b></span>
								</div>
								<?= markvu_bar($s['nama'], $s['nilai'], $s['tingkat']) ?>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</section>
		<?php endforeach; ?>
	</div>

	<?php if ($d['rincian']): ?>
		<section class="<?= UI_CARD ?> divide-y divide-line-100" data-markvu-rincian>
			<?php foreach ($d['rincian'] as $key => $r): ?>
				<details class="group p-5" data-markvu-detail="<?= $key ?>">
					<summary class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-3">
						<span class="min-w-0">
							<span class="block font-medium text-ink-900"><?= html_escape($r['nama']) ?></span>
							<?php if ($r['ringkas'] !== ''): ?><span class="block text-sm text-ink-600"><?= html_escape($r['ringkas']) ?></span><?php endif; ?>
						</span>
						<span class="flex shrink-0 items-center gap-2"><?= markvu_level_badge($r['tingkat']) ?>
							<?php if ($r['nilai'] !== NULL): ?><b class="tabular text-ink-900"><?= (int) $r['nilai'] ?>%</b><?php endif; ?>
							<?= icon('chevron-down', 'h-4 w-4 text-ink-500 transition-transform group-open:rotate-180') ?></span>
					</summary>
					<?php foreach (array('uraian' => '', 'perhatian' => 'Perhatian: ') as $k => $prefix): if ($r[$k] === '') continue; ?>
						<p class="mt-3 whitespace-pre-line text-sm text-ink-700">
							<?= $prefix ? '<b class="font-medium text-ink-900">'.$prefix.'</b>' : '' ?><?= html_escape($r[$k]) ?></p>
					<?php endforeach; ?>
				</details>
			<?php endforeach; ?>
		</section>
	<?php endif; ?>

	<?php $texts = markvu_texts($d['teks']); ?>
	<?php if ($texts !== ''): ?><section class="<?= UI_CARD ?> space-y-4 p-5" data-markvu-teks><?= $texts ?></section><?php endif; ?>
	<?php endif; ?>
</div>
