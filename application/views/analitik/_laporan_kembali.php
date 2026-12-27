<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Kartu "Apakah pembeli kembali belanja?" (Laporan Analitik, PR 2B; izin analitik.dampak): pelanggan lama (≥ 2 pesanan sampai akhir
 * periode) per 10 pembeli, total & per kanal. Variabel: $loyal & $loyal_prev (Sales_channel_model::loyal), $dot
 */
$l      = Online_analytics_model::loyal($loyal, $loyal_prev);
$people = function ($ten, $size) {
	$out = '';
	for ($i = 0; $i < 10; $i++) $out .= icon('person', $size.' shrink-0 '.($i < $ten ? 'fill-current text-ink-900' : 'text-line-300'));
	return '<span class="flex" role="img" aria-label="'.$ten.' dari 10 pembeli adalah pelanggan lama">'.$out.'</span>';
};
$ten    = function ($t) { return $t['pembeli'] ? (int) round($t['lama'] * 10 / $t['pembeli']) : NULL; };
?>
<section class="<?= UI_CARD ?> mb-6 min-w-0" aria-labelledby="al-loyal-title" data-al-loyal>
	<div class="border-b border-line-200 px-5 py-4">
		<p class="text-xs font-semibold uppercase tracking-wide text-accent-strong">Apakah pembeli kembali belanja?</p>
		<h2 id="al-loyal-title" class="mt-0.5 text-lg font-semibold text-ink-900 text-balance" data-al-loyal-headline><?= $l['ten'] === NULL
			? 'Belum ada pembeli di periode ini.' : '<span class="tabular text-accent-strong">'.$l['ten'].' dari 10</span> pembeli periode ini adalah pelanggan lama.' ?></h2>
	</div>
	<?php if ($l['ten'] !== NULL): ?>
		<div class="grid gap-6 px-5 py-5 <?= count($loyal['per']) > 1 ? 'lg:grid-cols-2 lg:divide-x lg:divide-line-200' : '' ?>">
			<div class="min-w-0">
				<?= $people($l['ten'], 'h-8 w-8 sm:h-10 sm:w-10') ?>
				<dl class="mt-4 grid grid-cols-2 gap-4">
					<div data-al-loyal-stat="lama"><dt class="sr-only">Pelanggan lama</dt><dd class="text-2xl font-semibold tabular text-ink-900"><?= angka($loyal['lama']) ?>
						<span class="text-base font-normal text-ink-700">pelanggan lama</span></dd><dd class="text-sm text-ink-600">sudah belanja 2 kali atau lebih</dd></div>
					<div data-al-loyal-stat="baru"><dt class="sr-only">Pembeli baru</dt><dd class="text-2xl font-semibold tabular text-ink-900"><?=
						angka($loyal['pembeli'] - $loyal['lama']) ?> <span class="text-base font-normal text-ink-700">pembeli baru</span></dd>
						<dd class="text-sm text-ink-600">baru sekali belanja</dd></div>
				</dl>
			</div>
			<?php if (count($loyal['per']) > 1): ?>
				<div class="min-w-0 lg:pl-6">
					<h3 class="text-xs font-semibold uppercase tracking-wide text-ink-600">Per kanal</h3>
					<ul class="mt-3 space-y-3">
						<?php foreach ($loyal['per'] as $c => $t): $n = $ten($t); ?>
							<li data-al-loyal-row="<?= $c ?>">
								<p class="flex items-center gap-2 text-sm text-ink-900"><?= $dot($c) ?><?= Sales_channel::label($c) ?>
									<span class="ml-auto font-semibold tabular" data-al-loyal-ten><?= $n === NULL ? '—' : $n.' dari 10' ?></span></p>
								<?php if ($n !== NULL): ?><div class="mt-1"><?= $people($n, 'h-5 w-5') ?></div><?php endif; ?>
							</li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endif; ?>
		</div>
		<p class="border-t border-line-200 px-5 py-3 text-sm text-ink-700" data-al-loyal-change><?= $l['ubah'] ?> Pelanggan lama = pembeli periode ini yang
			sampai akhir periode sudah punya 2 pesanan atau lebih; per kanal dihitung dari pesanan di kanal itu.</p>
	<?php endif; ?>
</section>
