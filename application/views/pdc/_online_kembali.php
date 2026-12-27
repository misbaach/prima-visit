<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Kartu "Berapa yang belanja lagi?" di Laporan Pembeli Online (PR F, tampilan revisi UI PR I; docs/keputusan/2026-12-26-pembeli-online-v2.md):
 * pelanggan lama (≥ 2 pesanan sampai akhir periode) vs pembeli baru, per 10 pembeli periode ini & lalu. Variabel: $sum & $prev
 * (Online_buyer_model::summary), $period, $thin & $mulai (data online baru mulai < 90 hari sebelum periode), $day & $pct (format).
 */
$l    = Online_analytics_model::loyal($sum, $prev);
// periode satu bulan kalender (Bulan ini/lalu) disebut dengan nama bulannya
$name = function ($a, $b, $else) {
	return substr($a, 8) === '01' && substr($a, 0, 7) === substr($b, 0, 7) ? explode(' ', tanggal_indo($a, 'bulan'))[0] : $else;
};
$now  = $name($period['dari'], $period['sampai'], 'periode ini');
$was  = $name($period['prev_dari'], $period['prev_sampai'], 'periode lalu');
$row  = function ($label, $ten, $pct, $size, $key) {
	$people = '';
	for ($i = 0; $i < 10; $i++) $people .= icon('person', $size.' shrink-0 '.($i < $ten ? 'fill-current text-accent' : 'text-ink-500'));
	$value = $ten === NULL ? '<span class="text-sm text-ink-600">belum ada pembeli</span>' : '<span class="flex" role="img" aria-label="'
		.$ten.' dari 10 pelanggan lama">'.$people.'</span><span class="ml-auto text-sm font-semibold tabular text-ink-900">'.round($pct).'%</span>';
	return '<div data-online-loyal-row="'.$key.'"><dt class="text-sm font-medium text-ink-700">'.ucfirst($label).'</dt>'
		.'<dd class="mt-1 flex items-center gap-3">'.$value.'</dd></div>';
};
$stat = function ($key, $label, $n, $was, $all, $tone, $hint) {
	return '<div class="rounded-lg p-4 '.$tone.'" data-online-loyal-stat="'.$key.'"><p class="text-sm font-medium text-ink-700">'.$label.'</p>'
		.'<p class="mt-1 text-2xl font-semibold tabular text-ink-900">'.angka($n).' <span class="text-base font-normal text-ink-600">· '
		.round($n * 100 / $all).'%</span></p><p class="text-xs text-ink-600">'.$hint.' · lalu '.angka($was).'</p></div>';
};
?>
<section class="<?= UI_CARD ?> min-w-0" aria-labelledby="online-an-loyal-title" data-online-loyal>
	<div class="flex flex-wrap items-baseline gap-x-3 border-b border-line-200 px-5 py-4">
		<h2 id="online-an-loyal-title" class="text-base font-semibold text-ink-900">Berapa yang belanja lagi?</h2>
		<p class="text-sm text-ink-600">pelanggan lama vs pembeli baru, per 10 pembeli</p>
	</div>
	<?php if ($l['ten'] === NULL): ?>
		<?= empty_state('Belum ada pembeli', 'Tidak ada pesanan online di periode ini.', 'users') ?>
	<?php else: ?>
		<div class="space-y-5 px-5 py-5">
			<div>
				<p class="text-balance text-lg font-semibold text-ink-900" data-online-loyal-headline><span class="tabular text-accent-strong"><?=
					$l['ten'] ?> dari 10</span> pembeli <?= $now ?> adalah pelanggan lama</p>
				<p class="mt-1 text-sm text-ink-700" data-online-loyal-change><?= $l['ubah'] ?></p>
			</div>
			<dl class="space-y-3">
				<?= $row($now, $l['ten'], $l['pct'], 'h-6 w-6 sm:h-8 sm:w-8', 'ini') ?>
				<?= $row($was, $l['ten_prev'], $l['pct_prev'], 'h-5 w-5 sm:h-6 sm:w-6', 'lalu') ?>
			</dl>
			<div class="grid gap-3 sm:grid-cols-2">
				<?= $stat('lama', 'Pelanggan lama', $sum['lama'], $prev['lama'], $sum['pembeli'], 'bg-accent-soft', '2 pesanan atau lebih') ?>
				<?= $stat('baru', 'Pembeli baru', $sum['pembeli'] - $sum['lama'], $prev['pembeli'] - $prev['lama'], $sum['pembeli'], 'bg-line-100',
					'baru 1 pesanan') ?>
			</div>
		</div>
		<p class="border-t border-line-200 px-5 py-3 text-xs text-ink-600" data-online-loyal-note>Beda dengan kartu Pembeli kembali <?=
			$pct($sum['kembali'], $sum['pembeli']) ?> di atas: di sini pembeli yang belanja 2× di dalam <?= $now ?> ikut dihitung sebagai pelanggan
			lama.<?php if ($thin): ?> <span class="text-amber-800">Data online baru mulai <?= $day($mulai) ?> — pelanggan lama sebelum itu terhitung
			baru.</span><?php endif; ?></p>
	<?php endif; ?>
</section>
