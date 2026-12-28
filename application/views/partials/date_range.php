<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Tombol rentang tanggal + panel (Riwayat LogBook, Laporan Penjualan): pilihan cepat Hari ini · 7 · 14 · 30 hari · Bulan ini (klik =
 * isi Dari–Sampai lalu kirim formulir, app.js [data-range]), isian Dari–Sampai, Terapkan. Harus di dalam <form> yang punya saringan lain.
 * Variabel (nama khusus: variabel view CI menempel ke view berikutnya): $range_id (id panel), $range_dari, $range_sampai (Y-m-d)
 */
$today   = date('Y-m-d');
$presets = array();
foreach (array('Hari ini' => 0, '7 hari' => 6, '14 hari' => 13, '30 hari' => 29) as $label => $back){
	$presets[$label] = array(date('Y-m-d', strtotime("-$back days")), $today);
}
$presets['Bulan ini'] = array(date('Y-m-01'), $today);
?>
<div class="relative" data-filter-main>
	<button type="button" data-dropdown-toggle="#<?= $range_id ?>" aria-haspopup="true" data-range-label
		class="inline-flex min-h-11 items-center gap-2 whitespace-nowrap rounded-full bg-brand-pink-50 px-4 text-sm font-semibold text-accent-strong transition-colors hover:bg-brand-pink-100 md:rounded-md md:border md:border-brand-pink-200 mouse:lg:min-h-10">
		<?= icon('calendar', 'hidden h-4 w-4 md:block') ?><span class="sr-only">Rentang tanggal: </span><?= html_escape(str_replace(' '.date('Y'), '', rentang_tanggal($range_dari, $range_sampai))) ?>
	</button>
	<div id="<?= $range_id ?>" data-dropdown class="absolute left-0 top-full z-30 mt-2 hidden w-[min(20rem,calc(100vw-2rem))] rounded-lg border border-line-300 bg-white p-4 shadow-lg">
		<p class="text-xs font-semibold uppercase tracking-wider text-ink-600">Rentang tanggal</p>
		<div class="mt-2 flex flex-wrap gap-1.5">
			<?php foreach ($presets as $label => $pr): $on = $pr[0] === $range_dari && $pr[1] === $range_sampai; ?>
				<button type="button" data-range="<?= $pr[0].'|'.$pr[1] ?>" <?= $on ? 'aria-pressed="true"' : 'aria-pressed="false"' ?>
					class="min-h-11 rounded-full border px-3 text-sm font-medium transition-colors mouse:lg:min-h-8 <?= $on ? 'border-accent bg-accent text-white' : 'border-line-300 text-ink-700 hover:bg-paper' ?>"><?= $label ?></button>
			<?php endforeach; ?>
		</div>
		<div class="mt-3 grid grid-cols-2 gap-2">
			<label class="text-xs text-ink-600">Dari<input type="date" name="dari" value="<?= $range_dari ?>" max="<?= $today ?>" class="<?= UI_FILTER ?> mt-1"></label>
			<label class="text-xs text-ink-600">Sampai<input type="date" name="sampai" value="<?= $range_sampai ?>" max="<?= $today ?>" class="<?= UI_FILTER ?> mt-1"></label>
		</div>
		<button type="submit" class="<?= UI_BTN_PRIMARY ?> mt-3 w-full">Terapkan</button>
	</div>
</div>
