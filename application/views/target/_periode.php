<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Pemilih bulan ‹ Desember 2026 › untuk Target & KPI dan Atur target. Variabel: $periode (Y-m-01), $kota, $base ('target' | 'target/atur').
 */
$ym   = substr($periode, 0, 7);
$step = function ($months) use ($periode, $kota, $base) {
	return site_url($base).'?'.http_build_query(array('periode' => date('Y-m', strtotime($periode.' '.$months.' month')), 'kota' => $kota ?: NULL));
};
$arrow = 'grid h-full w-11 shrink-0 place-items-center text-ink-600 transition-colors hover:bg-paper hover:text-ink-900';
?>
<form method="get" action="<?= site_url($base) ?>" class="flex h-11 items-stretch overflow-hidden rounded-md border border-line-300 bg-white mouse:lg:h-10" data-target-periode>
	<?php if ($kota): ?><input type="hidden" name="kota" value="<?= $kota ?>"><?php endif; ?>
	<a href="<?= $step('-1') ?>" class="<?= $arrow ?>" aria-label="Bulan sebelumnya"><?= icon('chevron-left', 'h-4 w-4') ?></a>
	<label for="periode" class="sr-only">Periode</label>
	<input id="periode" type="month" name="periode" value="<?= $ym ?>" data-autosubmit
		class="w-40 min-w-0 border-0 bg-transparent px-1 text-center text-base font-semibold text-ink-900 focus:outline-none focus:ring-2 focus:ring-inset focus:ring-accent lg:text-sm">
	<a href="<?= $step('+1') ?>" class="<?= $arrow ?>" aria-label="Bulan berikutnya"><?= icon('chevron-right', 'h-4 w-4') ?></a>
</form>
