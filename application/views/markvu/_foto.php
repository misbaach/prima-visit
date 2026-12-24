<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Foto laporan Mark-Vu (Tahap 2A) — salinan di server, tampil lewat URL bertanda tangan (skin_photo_src). Variabel: $photos
 * (Markvu_photo_model::for_check), $photo_pending (masih ada yang bisa diunduh → markvu.js meminta server mengunduh sekali),
 * $m (untuk alamat unduh). Alamat foto di server vendor tidak pernah ditampilkan.
 */
if ( ! $photos) return;
?>
<section class="<?= UI_CARD ?> mt-6 p-5" aria-labelledby="markvu-photos" data-markvu-photos
	<?= $photo_pending ? 'data-markvu-photo-pending="analisis-kulit/unduh_foto/'.(int) $m['id'].'"' : '' ?>>
	<h2 id="markvu-photos" class="text-base font-semibold text-ink-900">Foto analisis</h2>
	<p class="mt-0.5 text-sm text-ink-600" data-markvu-photo-note><?= $photo_pending ? 'Sebagian foto sedang diambil dari Mark-Vu…' : 'Salinan foto dari alat Mark-Vu, tersimpan di Prima Field.' ?></p>
	<div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
		<?php foreach ($photos as $p): ?>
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
</section>
