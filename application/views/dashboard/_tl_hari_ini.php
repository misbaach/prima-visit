<?php defined('BASEPATH') OR exit('No direct script access allowed');
/** Posisi & kunjungan Team Leader hari ini (dashboard Manager Retail / Admin). Variabel: $tl_today (Dashboard_model::team_leaders_today) */
$active = count(array_filter($tl_today, function ($t) { return $t['di_toko']; }));
$visited = count(array_filter($tl_today, function ($t) { return $t['kunjungan']; }));
?>
<section class="<?= UI_CARD ?>" aria-labelledby="tl-today-title">
	<div class="flex flex-wrap items-center justify-between gap-3 border-b border-line-200 px-5 py-4">
		<div>
			<h2 id="tl-today-title" class="text-base font-semibold text-ink-900">Kunjungan Team Leader hari ini</h2>
			<p class="text-sm text-ink-600"><?= $tl_today ? $visited.' dari '.count($tl_today).' Team Leader sudah kunjungan · '.$active.' sedang kunjungan' : 'Belum ada Team Leader aktif' ?></p>
		</div>
		<a href="<?= site_url('kunjungan-tl/pantau') ?>" class="<?= UI_LINK ?>">Lihat semua</a>
	</div>
	<?php if ($tl_today): ?>
	<ul class="grid grid-cols-1 divide-y divide-line-100 sm:grid-cols-2 sm:divide-y-0 xl:grid-cols-3">
		<?php foreach ($tl_today as $t): ?>
			<li class="flex min-h-11 items-center gap-3 px-5 py-3">
				<?= avatar($t['tl'], 'h-9 w-9 text-xs') ?>
				<div class="min-w-0 flex-1 text-sm">
					<p class="truncate font-medium text-ink-900"><?= html_escape($t['tl']) ?> <span class="font-normal text-ink-500">· <?= html_escape($t['kota'] ?: 'tanpa kota') ?></span></p>
					<?php if ($t['di_toko']): ?>
						<p class="truncate text-brand-mint-800">Sedang kunjungan di <?= html_escape($t['di_toko']) ?></p>
					<?php elseif ($t['terakhir_di']): ?>
						<p class="truncate text-ink-700" data-tl-posisi>Terakhir di <?= html_escape($t['terakhir_di']) ?> · <?= $t['kunjungan'] ?> kunjungan selesai</p>
					<?php else: ?>
						<p class="truncate text-brand-peach-800" data-tl-posisi>Belum ada kunjungan hari ini</p>
					<?php endif; ?>
				</div>
				<?php if ($t['jam_keluar'] && ! $t['di_toko']): ?><span class="w-14 shrink-0 text-right text-xs text-ink-500"><span class="block">selesai</span><span class="tabular text-ink-700"><?= $t['jam_keluar'] ?></span></span><?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ul>
	<?php endif; ?>
</section>
