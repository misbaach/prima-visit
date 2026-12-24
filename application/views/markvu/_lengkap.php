<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Laporan lengkap Mark-Vu per sisi wajah (Tahap 3B). Variabel: $sides (Markvu_full_report::read['sisi'] — depan/kiri/kanan),
 * $photos (Markvu_photo_model::for_check; kosong saat pratinjau). Tab memakai pola data-tabs app.js; satu sisi saja → tanpa tab.
 */
$labels = Markvu_full_report::SIDE_LABELS;
$tabbed = count($sides) > 1;
$first  = key($sides);
$tab    = 'flex min-h-11 mouse:lg:min-h-10 flex-1 items-center justify-center gap-1.5 rounded px-3 text-ink-600 hover:text-ink-900'
	.' aria-selected:bg-white aria-selected:font-semibold aria-selected:text-ink-900 aria-selected:ring-1 aria-selected:ring-line-300 sm:flex-none';
$images = array();   // sisi => kode indikator => foto yang sudah terunduh
foreach ($photos as $p) if ($p['jenis'] === 'indikator' && $p['foto']) $images[$p['sisi']][$p['kode']] = $p;
?>
<section aria-labelledby="markvu-sides-title" data-markvu-lengkap>
	<div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
		<h3 id="markvu-sides-title" class="text-base font-semibold text-ink-900">Laporan per sisi wajah</h3>
		<?php if ($tabbed): ?>
			<div class="<?= UI_TABS ?> w-full sm:w-fit" data-tabs role="tablist" aria-label="Sisi wajah">
				<?php foreach ($sides as $key => $s): ?>
					<button type="button" role="tab" id="markvu-tab-<?= $key ?>" data-tab="markvu-sisi-<?= $key ?>" aria-controls="markvu-sisi-<?= $key ?>"
						aria-selected="<?= $key === $first ? 'true' : 'false' ?>" class="<?= $tab ?>" data-markvu-side-tab="<?= $key ?>">
						<?= $labels[$key] ?><?php if ($s['skor'] !== NULL): ?> <span class="tabular text-ink-500"><?= (int) $s['skor'] ?></span><?php endif; ?>
					</button>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
	</div>
	<?php foreach ($sides as $key => $s): ?>
		<div id="markvu-sisi-<?= $key ?>" class="mt-4 <?= $key === $first ? '' : 'hidden' ?>" data-markvu-side="<?= $key ?>"
			<?= $tabbed ? 'role="tabpanel" aria-labelledby="markvu-tab-'.$key.'" data-tab-panel="markvu-sisi-'.$key.'"' : '' ?>>
			<?php $this->load->view('markvu/_sisi', array('key' => $key, 's' => $s,
				'images' => isset($images[$key]) ? $images[$key] : array())); ?>
		</div>
	<?php endforeach; ?>
</section>
