<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Foto laporan Mark-Vu (Tahap 2A) — salinan di server, tampil lewat URL bertanda tangan (skin_photo_src). Variabel: $photos
 * (Markvu_photo_model::for_check), $photo_pending (masih ada yang bisa diunduh → markvu.js meminta server mengunduh bertahap),
 * $m (untuk alamat unduh). Alamat foto di server vendor tidak pernah ditampilkan.
 * Laporan lengkap (Tahap 3B): dikelompokkan — wajah per sisi, 9 jenis cahaya, gambar indikator (dilipat), foto ringkasan lama.
 */
if ( ! $photos) return;
$titles = array('wajah' => 'Wajah per sisi', 'cahaya' => '9 jenis cahaya · sisi depan', 'indikator' => 'Gambar analisis per indikator · sisi depan',
	'' => 'Foto ringkasan');
$groups = array();
foreach ($photos as $p) $groups[(string) $p['jenis']][] = $p;
$groups = array_intersect_key(array_replace($titles, $groups), $groups);   // urutan $titles
$plain  = array_keys($groups) === array('');                             // hasil tanpa laporan lengkap: satu kisi tanpa judul
$grid   = function (array $list) {
	ob_start(); ?>
	<div class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
		<?php foreach ($list as $p): ?>
			<figure class="min-w-0" data-markvu-photo="<?= (int) $p['id'] ?>">
				<div class="aspect-[3/4] overflow-hidden rounded-lg bg-line-100">
					<?php if ($p['foto']): ?>
						<img src="<?= html_escape(skin_photo_src($p['foto'])) ?>" alt="<?= html_escape('Foto '.$p['label']) ?>" loading="lazy" decoding="async" class="h-full w-full object-contain">
					<?php else: ?>
						<p class="grid h-full place-items-center px-3 text-center text-sm text-ink-500" <?= $p['gagal'] ? 'data-markvu-photo-failed' : 'data-markvu-photo-waiting' ?>>
							<?= $p['gagal'] ? 'Foto tidak bisa diambil dari Mark-Vu' : 'Menunggu diambil…' ?></p>
					<?php endif; ?>
				</div>
				<figcaption class="mt-1.5 text-xs font-medium text-ink-700"><?= html_escape($p['label']) ?></figcaption>
			</figure>
		<?php endforeach; ?>
	</div>
	<?php return ob_get_clean();
};
?>
<section class="<?= UI_CARD ?> mt-6 p-5" aria-labelledby="markvu-photos" data-markvu-photos
	<?= $photo_pending ? 'data-markvu-photo-pending="analisis-kulit/unduh_foto/'.(int) $m['id'].'"' : '' ?>>
	<h2 id="markvu-photos" class="text-base font-semibold text-ink-900">Foto analisis</h2>
	<p class="mt-0.5 text-sm text-ink-600" data-markvu-photo-note><?= $photo_pending ? 'Sebagian foto sedang diambil dari Mark-Vu…' : 'Salinan foto dari alat Mark-Vu, tersimpan di Prima Field.' ?></p>
	<?php if ($plain): ?>
		<?= $grid($groups['']) ?>
	<?php else: foreach ($groups as $kind => $list): ?>
		<?php if ($kind === 'indikator'): ?>
			<details class="group mt-5 border-t border-line-100 pt-4" data-markvu-photo-group="indikator">
				<summary class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-3">
					<h3 class="text-sm font-semibold text-ink-900"><?= $titles[$kind] ?> <span class="font-normal text-ink-600">(<?= count($list) ?>)</span></h3>
					<?= icon('chevron-down', 'h-4 w-4 text-ink-500 transition-transform group-open:rotate-180') ?>
				</summary>
				<?= $grid($list) ?>
			</details>
		<?php else: ?>
			<div class="mt-5 border-t border-line-100 pt-4" data-markvu-photo-group="<?= $kind === '' ? 'ringkasan' : $kind ?>">
				<h3 class="text-sm font-semibold text-ink-900"><?= $titles[$kind] ?></h3>
				<?= $grid($list) ?>
			</div>
		<?php endif; ?>
	<?php endforeach; endif; ?>
</section>
