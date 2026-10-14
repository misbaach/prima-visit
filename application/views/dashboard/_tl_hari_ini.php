<?php defined('BASEPATH') OR exit('No direct script access allowed');
/** Ringkasan kunjungan Team Leader hari ini (dashboard Manager Retail / Admin). Variabel: $tl_today */
$active = count(array_filter($tl_today, function ($t) { return $t['di_toko']; }));
?>
<section class="<?= UI_CARD ?>" aria-labelledby="tl-today-title">
	<div class="flex flex-wrap items-center justify-between gap-3 border-b border-line-200 px-5 py-4">
		<div>
			<h2 id="tl-today-title" class="text-base font-semibold text-ink-900">Kunjungan Team Leader hari ini</h2>
			<p class="text-sm text-ink-600"><?= $tl_today ? $active.' dari '.count($tl_today).' Team Leader sedang di toko' : 'Belum ada Team Leader aktif' ?></p>
		</div>
		<a href="<?= site_url('kunjungan-tl/pantau') ?>" class="text-sm font-medium text-accent-strong hover:text-brand-pink-800">Lihat semua</a>
	</div>
	<?php if ($tl_today): ?>
	<ul class="grid grid-cols-1 divide-y divide-line-100 sm:grid-cols-2 sm:divide-y-0 xl:grid-cols-3">
		<?php foreach ($tl_today as $t): ?>
			<li class="flex items-center gap-3 px-5 py-3">
				<?= avatar($t['tl'], 'h-9 w-9 text-xs') ?>
				<div class="min-w-0 flex-1 text-sm">
					<p class="truncate font-medium text-ink-900"><?= html_escape($t['tl']) ?> <span class="font-normal text-ink-500">· <?= html_escape($t['kota'] ?: 'tanpa kota') ?></span></p>
					<p class="truncate <?= $t['di_toko'] ? 'text-brand-mint-800' : 'text-ink-600' ?>"><?= $t['di_toko'] ? 'Sedang di '.html_escape($t['di_toko']) : ($t['kunjungan'] ? $t['kunjungan'].' kunjungan selesai' : 'Belum ada kunjungan') ?></p>
				</div>
			</li>
		<?php endforeach; ?>
	</ul>
	<?php endif; ?>
</section>
