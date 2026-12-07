<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Posisi & aktivitas BA hari ini (dashboard Admin / Team Leader / Manager Retail): toko hari ini yang dipilih BA
 * (migrasi 040) + LogBook-nya; absensi BA ada di aplikasi lain (migrasi 030). Variabel: $ba_today (Dashboard_model::ba_today), $today
 */
$shown   = 12; // sisanya lewat Performa BA
$working = count(array_filter($ba_today, function ($b) { return $b['logbook']; }));
$placed  = count(array_filter($ba_today, function ($b) { return $b['posisi']; }));
$hidden  = max(0, count($ba_today) - $shown);
$log_url = function ($ba_id = NULL) use ($today) { return site_url('logbook').'?'.http_build_query(array('dari' => $today, 'sampai' => $today, 'ba' => $ba_id)); };
?>
<section class="<?= UI_CARD ?>" aria-labelledby="ba-today-title" data-ba-today>
	<div class="flex flex-wrap items-center justify-between gap-3 border-b border-line-200 px-5 py-4">
		<div>
			<h2 id="ba-today-title" class="text-base font-semibold text-ink-900">Aktivitas BA hari ini</h2>
			<p class="text-sm text-ink-600"><?= $ba_today ? $placed.' dari '.count($ba_today).' BA sudah memilih toko · '.$working.' mencatat LogBook' : 'Belum ada BA aktif' ?></p>
		</div>
		<a href="<?= $log_url() ?>" class="<?= UI_LINK ?>">LogBook hari ini</a>
	</div>
	<?php if ($ba_today): ?>
	<ul class="grid grid-cols-1 divide-y divide-line-100 lg:grid-cols-2 lg:divide-y-0 xl:grid-cols-3">   <!-- tablet: 1 kolom, nama toko tidak terpotong -->
		<?php foreach (array_slice($ba_today, 0, $shown) as $b): ?>
			<li>
				<a href="<?= $log_url($b['id']) ?>" class="flex min-h-11 items-center gap-3 px-5 py-3 hover:bg-paper" data-ba-today-row>
					<?= avatar($b['ba'], 'h-9 w-9 text-xs') ?>
					<span class="min-w-0 flex-1 text-sm">
						<span class="block truncate font-medium text-ink-900"><?= html_escape($b['ba']) ?> <span class="font-normal text-ink-500">· <?= html_escape($b['kota'] ?: 'tanpa kota') ?></span></span>
						<?php if ($b['logbook']): ?>
							<span class="block truncate text-brand-mint-800"><?= $b['logbook'] ?> customer · <?= html_escape($b['posisi'] ?: $b['toko']) ?></span>
						<?php elseif ($b['posisi']): ?>
							<span class="block truncate text-ink-700" data-ba-posisi>Di <?= html_escape($b['posisi']) ?> · belum ada LogBook</span>
						<?php else: ?>
							<span class="block truncate text-brand-peach-800" data-ba-posisi>Belum memilih toko hari ini</span>
						<?php endif; ?>
					</span>
					<?php if ($b['logbook'] || $b['posisi']): ?><span class="w-14 shrink-0 text-right text-xs text-ink-500"><span class="block"><?= $b['logbook'] ? 'terakhir' : 'sejak' ?></span><span class="tabular text-ink-700"><?= $b['logbook'] ? $b['terakhir'] : $b['jam_pilih'] ?></span></span><?php endif; ?>
				</a>
			</li>
		<?php endforeach; ?>
	</ul>
	<?php if ($hidden): ?><p class="border-t border-line-200 px-5 py-3 text-sm text-ink-600"><?= $hidden ?> BA lainnya — lihat <a href="<?= site_url('performa') ?>" class="font-medium text-accent-strong hover:text-brand-pink-800">Performa BA</a>.</p><?php endif; ?>
	<?php endif; ?>
</section>
