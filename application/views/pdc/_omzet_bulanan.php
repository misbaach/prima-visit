<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Grafik batang "Omzet toko per bulan" (Beranda PDC, 22 Des 2026 — tata letak mengikuti contoh tampilan). Variabel: $months
 * (Pdc_sales_model::monthly — Y-m => omzet, transaksi; bulan terakhir = bulan berjalan), $attr (atribut kartu).
 * Pilihan Omzet | Transaksi tanpa JavaScript: dua tombol radio, panel dipilih lewat group-has-[…:checked]. Bulan lalu batang
 * muda, bulan berjalan warna aksen; angka di atas tiap batang; kalimat ringkas "Rata-rata … Bulan ini baru …"; tabel sr-only (dibungkus div: <table> tidak menyusut oleh sr-only).
 */
$keys  = array_keys($months);
$cur   = end($keys);
$past  = array_slice($months, 0, -1, TRUE);
$short = function ($ym) { return substr(tanggal_indo($ym.'-01', 'short'), -3); };
$jt    = function ($v, $dec) { return number_format($v / 1e6, $dec, ',', '.').' jt'; };
$series = array(
	/* [label, angka di atas batang ("16,7 jt", "5 jt", "450 rb"), angka di kalimat ringkas ("Rp 9,0 jt")] */
	'omzet' => array('Omzet', function ($v) use ($jt) {
		if ($v >= 1e6) return str_replace(',0 jt', ' jt', $jt($v, 1));
		return $v >= 1e3 ? number_format($v / 1e3, 0, ',', '.').' rb' : angka($v);
	}, function ($v) use ($jt) { return $v >= 1e6 ? 'Rp '.$jt($v, 1) : rupiah_singkat($v); }),
	'transaksi' => array('Transaksi', function ($v) { return angka($v); }, function ($v) { return angka(round($v)).' transaksi'; }),
);
$range = $past ? $short(key($past)).'–'.$short(array_keys($past)[count($past) - 1]) : '';
$month_name = explode(' ', tanggal_indo($cur.'-01', 'bulan'))[0];
$seg = 'flex min-h-11 cursor-pointer items-center rounded-md px-2.5 text-sm sm:px-3 font-medium text-ink-600 transition-colors hover:text-ink-900 mouse:lg:min-h-9 '
	.'peer-checked:bg-line-100 peer-checked:text-ink-900 peer-focus-visible:ring-2 peer-focus-visible:ring-accent';
?>
<section class="<?= UI_CARD ?> group/chart h-full p-5 sm:p-6" aria-labelledby="pdc-home-chart-title" <?= $attr ?>>
	<div class="flex flex-wrap items-center justify-between gap-3">
		<h2 id="pdc-home-chart-title" class="text-base font-semibold text-ink-900">Omzet toko per bulan</h2>
		<fieldset class="flex gap-1" data-pdc-home-chart-switch>
			<legend class="sr-only">Tampilkan grafik</legend>
			<?php foreach ($series as $key => $s): ?>
				<span><input type="radio" name="pdc-home-chart" id="pdc-home-chart-<?= $key ?>" value="<?= $key ?>" class="peer sr-only"
					<?= $key === 'omzet' ? 'checked' : '' ?>><label for="pdc-home-chart-<?= $key ?>" class="<?= $seg ?>"><?= $s[0] ?></label></span>
			<?php endforeach; ?>
		</fieldset>
	</div>

	<?php foreach ($series as $key => $s): list($label, $fmt, $avg_fmt) = $s;
		$values = array_column($months, $key);
		$ticks  = chart_ticks(max($values ?: array(0)) ?: 1); $top = end($ticks);
		$avg    = $past ? array_sum(array_column($past, $key)) / count($past) : 0;
		$shown  = $key === 'omzet' ? 'group-has-[#pdc-home-chart-transaksi:checked]/chart:hidden'
			: 'hidden group-has-[#pdc-home-chart-transaksi:checked]/chart:block'; ?>
		<div class="<?= $shown ?>" data-pdc-home-chart="<?= $key ?>">
			<p class="mt-1 text-sm text-ink-600" data-pdc-home-chart-insight><?php if ($range !== ''): ?>Rata-rata <?= $range ?> <?= $avg_fmt($avg) ?>.
				<?php endif; ?><?= $month_name ?> baru <?= $avg_fmt($months[$cur][$key]) ?>.</p>
			<div class="relative mt-8 h-44" aria-hidden="true">
				<?php foreach ($ticks as $t): ?><div class="absolute inset-x-0 border-t <?= $t == 0 ? 'border-line-300' : 'border-dashed border-line-200' ?>" style="bottom: <?= $t / $top * 100 ?>%"></div><?php endforeach; ?>
				<div class="absolute inset-0 flex items-end gap-3 sm:gap-5">
					<?php foreach ($keys as $ym): $v = $months[$ym][$key]; $now = $ym === $cur; ?>
						<div class="flex h-full flex-1 items-end justify-center">
							<div class="relative w-full max-w-[64px] rounded-md <?= $now ? 'bg-accent' : 'bg-brand-pink-100' ?>" style="height: <?= max($v / $top * 100, $v > 0 ? 2 : 0) ?>%"
								data-pdc-home-bar="<?= $ym ?>">
								<span class="absolute bottom-full left-1/2 mb-1.5 -translate-x-1/2 whitespace-nowrap text-xs tabular <?= $now ? 'font-semibold text-ink-900' : 'font-medium text-ink-600' ?>"><?= $fmt($v) ?></span>
							</div>
						</div>
					<?php endforeach; ?>
				</div>
			</div>
			<div class="mt-2 flex gap-3 text-xs sm:gap-5" aria-hidden="true">
				<?php foreach ($keys as $ym): $now = $ym === $cur; ?>
					<div class="flex-1 whitespace-nowrap text-center <?= $now ? 'font-semibold text-ink-900' : 'text-ink-600' ?>"><?= $short($ym) ?><?= $now ? '<span class="hidden min-[420px]:inline"> · berjalan</span>' : '' ?></div>
				<?php endforeach; ?>
			</div>
		</div>
	<?php endforeach; ?>

	<div class="sr-only"><table data-pdc-home-chart-table>
		<caption>Omzet & transaksi toko per bulan (<?= tanggal_indo($cur.'-01', 'bulan') ?> masih berjalan)</caption>
		<thead><tr><th scope="col">Bulan</th><th scope="col">Transaksi</th><th scope="col">Omzet</th></tr></thead>
		<tbody>
			<?php foreach ($months as $ym => $m): ?>
				<tr data-pdc-home-chart-row="<?= $ym ?>"><td><?= tanggal_indo($ym.'-01', 'bulan') ?></td><td><?= angka($m['transaksi']) ?></td><td><?= rupiah($m['omzet']) ?></td></tr>
			<?php endforeach; ?>
		</tbody>
	</table></div>
</section>
