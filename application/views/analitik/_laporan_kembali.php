<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Kartu "Apakah pembeli kembali?" (Laporan Analitik PR 2B & tab Pelanggan; izin analitik.dampak): pelanggan lama (≥ 2 pesanan sampai
 * akhir periode) per 10 pembeli periode ini, total & per kanal (titik berwarna kanal), lalu porsi periode lalu & selisih poinnya. Revisi UI
 * R4. Variabel: $loyal & $loyal_prev (Sales_channel_model::loyal), $dot, $color; $loyal_split (opsional, tab Pelanggan 28 Des 2026):
 * per kanal di kolom kanan sejak md, titik lonjong agar muat
 */
$split = ! empty($loyal_split);
$l    = Online_analytics_model::loyal($loyal, $loyal_prev);
$poin = $l['pct'] !== NULL && $l['pct_prev'] !== NULL ? (int) round($l['pct']) - (int) round($l['pct_prev']) : NULL;
$size = $split ? 'h-3.5 w-2' : 'h-3 w-3 sm:h-3.5 sm:w-3.5';
$gap  = $split ? 'gap-0.5' : 'gap-0.5 sm:gap-1';
$ten  = function ($t) { return $t['pembeli'] ? (int) round($t['lama'] * 10 / $t['pembeli']) : NULL; };
$dots = function ($n, $c) use ($color, $size, $gap) {
	$out = '';
	for ($i = 0; $i < 10; $i++) $out .= '<span class="shrink-0 rounded-full '.$size.' '.($i < $n ? $color[$c] : 'bg-line-100').'"></span>';
	return '<span class="flex '.$gap.'" role="img" aria-label="'.$n.' dari 10 pembeli adalah pelanggan lama">'.$out.'</span>';
};
$box  = function ($key, $label, $n, $note, $tone) {
	return '<div class="min-w-0 rounded-lg p-3 '.$tone[0].'" data-al-loyal-stat="'.$key.'"><dt class="text-xs font-semibold '.$tone[1].'">'.$label
		.'</dt><dd class="mt-1 text-2xl font-semibold tabular text-ink-900">'.angka($n).'</dd><dd class="text-xs text-ink-600">'.$note.'</dd></div>';
};
?>
<section class="<?= UI_CARD ?> min-w-0" aria-labelledby="al-loyal-title" data-al-loyal>
	<div class="border-b border-line-200 px-5 py-4">
		<h2 id="al-loyal-title" class="text-base font-semibold text-ink-900">Apakah pembeli kembali?</h2>
		<p class="text-sm text-ink-600">Pelanggan lama per 10 pembeli di periode ini</p>
	</div>
	<div class="<?= $split ? 'grid md:grid-cols-2' : '' ?>">
		<div class="px-5 py-5">
			<p class="text-xl font-semibold leading-snug text-ink-900 text-balance" data-al-loyal-headline><?php if ($l['ten'] === NULL): ?>Belum ada
				pembeli di periode ini.<?php else: ?><span class="tabular text-accent-strong"><?= $l['ten'] ?> dari 10</span> pembeli adalah pelanggan lama<?php endif; ?></p>
			<?php if ($poin !== NULL): ?>
				<p class="mt-2 text-sm text-ink-700" data-al-loyal-change>periode lalu <?= round($l['pct_prev']) ?>% ·
					<?= $poin === 0 ? 'sama' : '<span class="font-semibold '.($poin > 0 ? 'text-brand-mint-800">▲ ' : 'text-brand-pink-800">▼ ').abs($poin).' poin</span>' ?></p>
			<?php endif; ?>
			<?php if ($l['ten'] !== NULL): ?>
				<dl class="mt-4 grid grid-cols-2 gap-3">
					<?= $box('lama', 'Pelanggan lama', $loyal['lama'], 'sudah belanja 2× atau lebih', array('bg-accent-soft', 'text-accent-strong')) ?>
					<?= $box('baru', 'Pembeli baru', $loyal['pembeli'] - $loyal['lama'], 'baru sekali belanja', array('bg-paper', 'text-ink-700')) ?>
				</dl>
			<?php endif; ?>
		</div>
		<?php if ($l['ten'] !== NULL && count($loyal['per']) > 1): ?>
			<div class="<?= $split ? 'border-t border-line-200 px-5 py-5 md:border-l md:border-t-0' : 'px-5 pb-5' ?>">
				<h3 class="text-xs font-semibold uppercase tracking-wide text-ink-500">Per kanal</h3>
				<ul class="mt-2 space-y-3 sm:space-y-2.5">
					<?php foreach ($loyal['per'] as $c => $t): $n = $ten($t); ?>
						<li class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3 gap-y-1.5 text-sm sm:grid-cols-[minmax(0,1fr)_auto_4.5rem]"
							data-al-loyal-row="<?= $c ?>">
							<span class="flex min-w-0 items-center gap-2 text-ink-900"><?= $dot($c) ?><span class="<?= $split ? '' : 'truncate' ?>"><?=
								Sales_channel::label($c) ?></span></span>
							<span class="order-last col-span-2 sm:order-none sm:col-span-1"><?= $n === NULL ? '' : $dots($n, $c) ?></span>
							<span class="text-right font-semibold tabular text-ink-900" data-al-loyal-ten><?= $n === NULL ? '—' : $n.' dari 10' ?></span>
						</li>
					<?php endforeach; ?>
				</ul>
			</div>
		<?php endif; ?>
	</div>
</section>
