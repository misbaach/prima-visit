<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Kartu "Apakah pembeli kembali belanja?" di Laporan Pembeli Online (PR F, docs/keputusan/2026-12-26-pembeli-online-v2.md): pelanggan
 * lama (≥ 2 pesanan sampai akhir periode) vs pembeli baru, per 10 pembeli periode ini & lalu. Variabel: $sum & $prev
 * (Online_buyer_model::summary), $thin & $mulai (data online baru mulai < 90 hari sebelum periode), $day (format tanggal).
 */
$l   = Online_analytics_model::loyal($sum, $prev);
$row = function ($label, $ten, $pct, $size, $key) {
	$people = '';
	for ($i = 0; $i < 10; $i++) $people .= icon('person', $size.' shrink-0 '.($i < $ten ? 'fill-current text-accent' : 'text-ink-500'));
	$value = $ten === NULL ? '<span class="text-sm text-ink-600">belum ada pembeli</span>' : '<span class="flex" role="img" aria-label="'
		.$ten.' dari 10 pelanggan lama">'.$people.'</span><span class="text-sm font-semibold tabular text-ink-900">'.round($pct).'%</span>';
	return '<div class="flex flex-wrap items-center gap-x-4 gap-y-1" data-online-loyal-row="'.$key.'"><dt class="w-full text-sm font-medium'
		.' text-ink-700 sm:w-24">'.$label.'</dt><dd class="flex items-center gap-3">'.$value.'</dd></div>';
};
$stat = function ($key, $label, $n, $was, $all, $ic, $hint) {
	return '<div class="rounded-lg border border-line-300 p-4" data-online-loyal-stat="'.$key.'"><p class="flex items-center gap-2 text-sm'
		.' font-medium text-ink-700">'.icon('person', 'h-4 w-4 '.$ic).$label.'</p><p class="mt-1 text-2xl font-semibold tabular text-ink-900">'
		.angka($n).' <span class="text-base font-normal text-ink-600">pembeli · '.round($n * 100 / $all).'%</span></p><p class="text-xs'
		.' text-ink-600">'.$hint.' · periode lalu '.angka($was).'</p></div>';
};
?>
<section class="<?= UI_CARD ?> min-w-0 xl:col-span-3" aria-labelledby="online-an-loyal-title" data-online-loyal>
	<div class="border-b border-line-200 px-5 py-4">
		<h2 id="online-an-loyal-title" class="text-base font-semibold text-ink-900">Apakah pembeli kembali belanja?</h2>
		<p class="text-sm text-ink-600">Pelanggan lama dibanding pembeli baru, per 10 pembeli.</p>
	</div>
	<?php if ($l['ten'] === NULL): ?>
		<?= empty_state('Belum ada pembeli', 'Tidak ada pesanan online di periode ini.', 'users') ?>
	<?php else: ?>
		<div class="grid gap-6 px-5 py-5 lg:grid-cols-5">
			<div class="min-w-0 lg:col-span-3">
				<p class="text-balance text-lg font-semibold text-ink-900" data-online-loyal-headline><span class="tabular text-accent-strong"><?=
					$l['ten'] ?> dari 10</span> pembeli adalah pelanggan lama</p>
				<p class="mt-1 text-sm text-ink-700" data-online-loyal-change><?= $l['ubah'] ?></p>
				<dl class="mt-4 space-y-3">
					<?= $row('Periode ini', $l['ten'], $l['pct'], 'h-6 w-6 sm:h-8 sm:w-8', 'ini') ?>
					<?= $row('Periode lalu', $l['ten_prev'], $l['pct_prev'], 'h-5 w-5 sm:h-6 sm:w-6', 'lalu') ?>
				</dl>
			</div>
			<div class="grid content-start gap-3 sm:grid-cols-2 lg:col-span-2 lg:grid-cols-1">
				<?= $stat('lama', 'Pelanggan lama', $sum['lama'], $prev['lama'], $sum['pembeli'], 'fill-current text-accent', 'Sudah 2 pesanan atau lebih') ?>
				<?= $stat('baru', 'Pembeli baru', $sum['pembeli'] - $sum['lama'], $prev['pembeli'] - $prev['lama'], $sum['pembeli'], 'text-ink-500',
					'Baru 1 pesanan') ?>
			</div>
		</div>
		<p class="border-t border-line-200 px-5 py-3 text-xs text-ink-600" data-online-loyal-note>Dihitung sampai akhir periode, termasuk yang dua kali
			belanja di periode ini — beda dengan Pembeli kembali (belanja pertama sebelum periode).<?php if ($thin): ?>
			<span class="text-amber-800">Data online baru mulai <?= $day($mulai) ?> — pelanggan lama sebelum itu terhitung baru.</span><?php endif; ?></p>
	<?php endif; ?>
</section>
