<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Pemilih periode (Sales_period) — Penjualan & Analitik PDC, Analitik Retail. Variabel: $period (Sales_period::resolve), $base (URL halaman),
 * $keep (opsional: query lain yang dipertahankan saat ganti periode, mis. urut / b), $side (opsional: HTML di ujung kanan baris, mis. pilihan
 * kanal Pembeli Online).
 */
$keep   = isset($keep) ? array_filter($keep, 'strlen') : array();
$custom = $period['kode'] === Sales_period::CUSTOM;
$url    = function (array $q) use ($base, $keep) { return site_url($base).'?'.http_build_query($q + $keep); };
$seg    = function ($on) {
	return 'flex min-h-11 items-center gap-1.5 whitespace-nowrap rounded px-3 py-1.5 mouse:lg:min-h-0 '
		.($on ? 'bg-accent font-semibold text-white' : 'text-ink-700 transition-colors hover:text-ink-900');
};
?>
<div class="mb-5 flex flex-wrap items-center gap-x-4 gap-y-3" data-pdc-sales-period="<?= html_escape($period['kode']) ?>">
	<nav class="flex max-w-full gap-1 overflow-x-auto rounded-md bg-line-100 p-1 text-sm font-medium" aria-label="Periode">
		<?php foreach (Sales_period::PRESETS as $kode => $preset): $on = $period['kode'] === $kode; ?>
			<a href="<?= $url(array('periode' => $kode)) ?>" class="<?= $seg($on) ?>" <?= $on ? 'aria-current="true"' : '' ?>><?= $preset[0] ?></a>
		<?php endforeach; ?>
		<?php // tanpa JS (CSP script-src 'self'): membuka rentang yang sedang tampil sebagai "pilih sendiri", formnya langsung terbuka ?>
		<a href="<?= $url(array('periode' => Sales_period::CUSTOM, 'dari' => $period['dari'], 'sampai' => $period['sampai'])) ?>"
			class="<?= $seg($custom) ?>" <?= $custom ? 'aria-current="true"' : '' ?> data-pdc-sales-custom-tab><?= icon('calendar', 'h-4 w-4') ?> Pilih tanggal</a>
	</nav>
	<p class="text-sm text-ink-600 <?= isset($side) ? 'xl:flex xl:flex-col' : '' ?>">
		<span class="font-semibold text-ink-900" data-pdc-sales-range><?= rentang_tanggal($period['dari'], $period['sampai']) ?></span>
		<span class="whitespace-nowrap">dibanding <?= rentang_tanggal($period['prev_dari'], $period['prev_sampai']) ?></span>
	</p>
	<?php if (isset($side)): ?><div class="min-w-0 max-w-full lg:ml-auto"><?= $side ?></div><?php endif; ?>
	<?php if ($custom): ?>
		<form method="get" action="<?= site_url($base) ?>" class="flex w-full flex-wrap items-end gap-3 rounded-lg border border-line-200 bg-white p-4" data-pdc-sales-custom-form>
			<input type="hidden" name="periode" value="<?= Sales_period::CUSTOM ?>">
			<?php foreach ($keep as $k => $v): ?><input type="hidden" name="<?= html_escape($k) ?>" value="<?= html_escape($v) ?>"><?php endforeach; ?>
			<label class="text-sm"><span class="<?= UI_LABEL ?>">Dari</span>
				<input type="date" name="dari" value="<?= $period['dari'] ?>" max="<?= date('Y-m-d') ?>" class="<?= UI_FILTER ?> mt-1.5 !w-auto" required></label>
			<label class="text-sm"><span class="<?= UI_LABEL ?>">Sampai</span>
				<input type="date" name="sampai" value="<?= $period['sampai'] ?>" max="<?= date('Y-m-d') ?>" class="<?= UI_FILTER ?> mt-1.5 !w-auto" required></label>
			<button type="submit" class="<?= UI_BTN_PRIMARY ?>">Tampilkan</button>
			<p class="<?= UI_HELP ?> w-full">Maksimal ±3 tahun. Rentang tidak sah kembali ke <em>Bulan ini</em>.</p>
		</form>
	<?php endif; ?>
</div>
