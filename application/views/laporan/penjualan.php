<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Laporan Penjualan Retail (revisi UI 25 Des 2026, docs/keputusan/2026-12-25-revisi-ui-laporan-penjualan.md): saringan Periode · Kota ·
 * Toko · BA (HP: Periode + tombol "Toko & BA"), ringkasan 4 angka + periode sebelumnya, tab Harian · Per produk · Transaksi.
 * Periode: 7 · 14 · 30 · 90 hari atau Pilih tanggal (isian Dari–Sampai + Tampilkan; tanpa JS: memilih "Pilih tanggal" memuat ulang
 * dengan rentang yang sedang tampil). Variabel: $f (periode = jumlah hari, custom, dari, sampai, kota, toko, ba), $tab,
 * $kpi & $kpi_prev (omzet, trx, unit, customer), $prev (rentang pembanding),
 * $products, isi tab aktif ($daily | $unsold | $trx), $cities, $stores, $bas, $can_export, $can_logbook,
 * $analytics (query Analitik produk | NULL bila tanpa izin performa.view)
 */
$keep  = Sales_presenter::period_query($f) + array_filter(array('kota' => $f['kota'], 'toko' => $f['toko'], 'ba' => $f['ba']));
$today = date('Y-m-d');
$tab_q = function ($t) use ($keep) { return http_build_query($keep + ($t === 'harian' ? array() : array('tab' => $t))); };
$multi = ! $wilayah || count($wilayah['kota_ids']) > 1;   // wilayah satu kota: saringan kota tidak perlu
$name  = function (array $rows, $id, $key, $all) { return $id && isset($rows[$id]) ? $rows[$id][$key] : $all; };
$counts = array('harian' => $f['periode'].' hari', 'produk' => angka(count($products)), 'transaksi' => angka($kpi['trx']));
$prev_label = Sales_presenter::range_label($prev['dari'], $prev['sampai']);
$tiles = array(
	'omzet' => array('Omzet', $kpi['omzet'], $kpi_prev['omzet'], TRUE),
	'trx'   => array('Transaksi', $kpi['trx'], $kpi_prev['trx'], FALSE),
	'unit'  => array('Unit terjual', $kpi['unit'], $kpi_prev['unit'], FALSE),
	'rata'  => array('<span class="sm:hidden">Rata-rata/transaksi</span><span class="max-sm:hidden">Rata-rata per transaksi</span>', Sales_presenter::average($kpi), Sales_presenter::average($kpi_prev), TRUE),
);
$money = function ($v, $is_money) { return $is_money ? rupiah_singkat($v) : angka($v); };

$actions = '<button type="button" class="'.UI_BTN.' max-sm:hidden print:hidden" data-print>'.icon('printer', 'h-4 w-4').' Cetak</button>';
if ($can_export){
	$actions .= '<a href="'.site_url('laporan/export').'?'.$tab_q($tab).'" class="'.UI_BTN_PRIMARY.' print:hidden" data-sales-export>'.icon('download', 'h-4 w-4')
		.' <span class="sm:hidden">Ekspor</span><span class="max-sm:hidden">Ekspor Excel</span></a>';
}
$label_cls = UI_LABEL.' mb-1.5';
?>

<?= page_header('Laporan Penjualan', 'Sumber: transaksi yang dicatat BA di LogBook', $actions) ?>

<form method="get" action="<?= site_url('laporan/penjualan') ?>" data-filter-form data-sales-filter
	class="mb-5 grid grid-cols-[minmax(0,1fr)_auto] items-end gap-x-2 gap-y-3 md:gap-x-3 print:hidden <?= $multi ? 'md:grid-cols-[minmax(0,1.4fr)_repeat(3,minmax(0,1fr))]' : 'md:grid-cols-[minmax(0,1.4fr)_repeat(2,minmax(0,1fr))]' ?>">
	<?php if ($tab !== 'harian'): ?><input type="hidden" name="tab" value="<?= $tab ?>"><?php endif; ?>
	<div data-filter-main>
		<label for="lp-periode" class="<?= $label_cls ?> max-md:sr-only">Periode</label>
		<select id="lp-periode" name="periode" class="<?= UI_FILTER ?>" data-autosubmit>
			<?php foreach (Sales_presenter::PERIODS as $p): ?>
				<option value="<?= $p ?>" <?= ! $f['custom'] && $f['periode'] === $p ? 'selected' : '' ?>><?= $p ?> hari · <?= Sales_presenter::range_label(date('Y-m-d', strtotime($today.' -'.($p - 1).' days')), $today) ?></option>
			<?php endforeach; ?>
			<option value="<?= Sales_presenter::CUSTOM ?>" <?= $f['custom'] ? 'selected' : '' ?>>Pilih tanggal<?= $f['custom'] ? ' · '.Sales_presenter::range_label($f['dari'], $f['sampai']) : '…' ?></option>
		</select>
	</div>
	<?php if ( ! $f['custom']): // memilih "Pilih tanggal" (tanpa JS) membawa rentang yang sedang tampil ?>
		<input type="hidden" name="dari" value="<?= $f['dari'] ?>"><input type="hidden" name="sampai" value="<?= $f['sampai'] ?>">
	<?php endif; ?>
	<button type="button" class="<?= UI_BTN ?> md:hidden" aria-expanded="false" data-filter-toggle data-filter-actions><?= icon('adjust', 'h-4 w-4') ?> Toko &amp; BA</button>
	<?php if ($multi): ?>
	<div class="col-span-2 md:col-span-1">
		<label for="lp-kota" class="<?= $label_cls ?>">Kota</label>
		<select id="lp-kota" name="kota" class="<?= UI_FILTER ?>" data-autosubmit>
			<option value="">Semua kota</option>
			<?php foreach ($cities as $c): ?><option value="<?= $c['id'] ?>" <?= $f['kota'] === $c['id'] ? 'selected' : '' ?>><?= html_escape($c['nama_kota']) ?></option><?php endforeach; ?>
		</select>
	</div>
	<?php endif; ?>
	<div class="col-span-2 md:col-span-1">
		<label for="lp-toko" class="<?= $label_cls ?>">Toko</label>
		<select id="lp-toko" name="toko" class="<?= UI_FILTER ?>" data-autosubmit>
			<option value="">Semua toko</option>
			<?php foreach ($stores as $s): ?><option value="<?= $s['id'] ?>" <?= $f['toko'] === $s['id'] ? 'selected' : '' ?>><?= html_escape($s['nama_toko']) ?></option><?php endforeach; ?>
		</select>
	</div>
	<div class="col-span-2 md:col-span-1">
		<label for="lp-ba" class="<?= $label_cls ?>">BA</label>
		<select id="lp-ba" name="ba" class="<?= UI_FILTER ?>" data-autosubmit>
			<option value="">Semua BA</option>
			<?php foreach ($bas as $b): ?><option value="<?= $b['id'] ?>" <?= $f['ba'] === (int) $b['id'] ? 'selected' : '' ?>><?= html_escape($b['nama_lengkap']).($b['status_aktif'] ? '' : ' (nonaktif)') ?></option><?php endforeach; ?>
		</select>
	</div>
	<?php if ($f['custom']): ?>
	<div class="col-span-full flex flex-wrap items-end gap-3 rounded-lg border border-line-200 bg-white p-3 sm:p-4" data-filter-main data-sales-custom>
		<div class="min-w-36 flex-1 sm:flex-none">
			<label for="lp-dari" class="<?= $label_cls ?>">Dari</label>
			<input type="date" id="lp-dari" name="dari" value="<?= $f['dari'] ?>" max="<?= $today ?>" class="<?= UI_FILTER ?>" required>
		</div>
		<div class="min-w-36 flex-1 sm:flex-none">
			<label for="lp-sampai" class="<?= $label_cls ?>">Sampai</label>
			<input type="date" id="lp-sampai" name="sampai" value="<?= $f['sampai'] ?>" max="<?= $today ?>" class="<?= UI_FILTER ?>" required>
		</div>
		<button type="submit" class="<?= UI_BTN_PRIMARY ?> max-sm:w-full">Tampilkan</button>
		<p class="<?= UI_HELP ?> w-full sm:w-auto sm:self-center">Maks. <?= Sales_presenter::MAX_DAYS ?> hari, paling lambat hari ini;
			pembanding = jumlah hari yang sama tepat sebelumnya.</p>
	</div>
	<?php endif; ?>
</form>

<!-- Cetak: saringan diganti satu baris keterangan -->
<p class="mb-4 hidden text-sm text-ink-700 print:block">
	<?= rentang_tanggal($f['dari'], $f['sampai']) ?> · <?= html_escape($name($cities, $f['kota'], 'nama_kota', 'Semua kota')) ?> ·
	<?= html_escape($name($stores, $f['toko'], 'nama_toko', 'Semua toko')) ?> · <?= html_escape($name($bas, $f['ba'], 'nama_lengkap', 'Semua BA')) ?>
</p>

<section class="<?= UI_CARD ?> mb-6 grid grid-cols-2 gap-px overflow-hidden !bg-line-200 lg:grid-cols-4" aria-label="Ringkasan penjualan">
	<?php foreach ($tiles as $k => $t): ?>
		<div class="bg-white p-4 sm:px-5" data-stat-tile data-sales-kpi="<?= $k ?>">
			<p class="text-sm text-ink-600"><?= $t[0] ?></p>
			<p class="mt-1 whitespace-nowrap text-xl font-semibold tabular text-ink-900 sm:text-2xl" <?= $t[3] ? 'title="'.rupiah($t[1]).'"' : '' ?> data-value><?= $money($t[1], $t[3]) ?></p>
			<p class="mt-1 text-xs tabular text-ink-600" data-prev><?= $prev_label ?>: <span class="whitespace-nowrap"><?= $money($t[2], $t[3]) ?></span></p>
		</div>
	<?php endforeach; ?>
</section>

<section class="<?= UI_CARD ?> overflow-hidden print:overflow-visible" data-sales-sheet="<?= $tab ?>">
	<div class="flex items-end justify-between gap-4 border-b border-line-200 px-2 sm:px-5">
		<nav class="flex flex-1 sm:flex-none sm:gap-7" aria-label="Lembar laporan">
			<?php foreach (Sales_presenter::TABS as $k => $label): $on = $k === $tab; ?>
				<a href="<?= site_url('laporan/penjualan').'?'.$tab_q($k) ?>" <?= $on ? 'aria-current="page"' : '' ?> data-sales-tab="<?= $k ?>"
					class="-mb-px flex min-h-12 flex-1 items-center justify-center gap-1.5 whitespace-nowrap border-b-2 px-2 text-sm transition-colors sm:flex-none sm:px-1 <?= $on ? 'border-accent font-semibold text-accent-strong' : 'border-transparent text-ink-600 hover:border-line-300 hover:text-ink-900' ?>">
					<?= $label ?> <span class="font-normal tabular <?= $on ? 'text-accent-strong' : 'text-ink-600' ?>"><?= $counts[$k] ?></span>
				</a>
			<?php endforeach; ?>
		</nav>
		<?php if ($tab !== 'harian' || $can_export): ?><p class="hidden pb-3.5 text-sm text-ink-600 md:block print:hidden" data-sales-hint><?= Sales_presenter::HINTS[$tab] ?></p><?php endif; ?>
	</div>
	<?php $this->load->view('laporan/_penjualan_'.$tab); ?>
</section>

<?= page_script('laporan-penjualan') ?>
