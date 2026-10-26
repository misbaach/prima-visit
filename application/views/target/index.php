<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Input target / KPI bulanan per toko atau per BA + realisasi.
 * Variabel: $periode (Y-m-01), $type (toko|ba), $kota, $entities, $targets, $real, $metrics, $summary,
 *           $elapsed, $days_in, $prev, $prev_count, $counts, $cities
 */
$ym       = substr($periode, 0, 7);
$is_toko  = $type === 'toko';
$noun     = $is_toko ? 'toko' : 'BA';
$time_pct = $days_in ? round($elapsed / $days_in * 100) : 0;
// Nilai input: Rupiah pakai titik ribuan, persen tanpa nol berlebih, lainnya bilangan bulat
$input_value = function ($m, $def, $v) {
	if ($v === NULL) return '';
	if ( ! empty($def['currency'])) return number_format((float) $v, 0, ',', '.');
	return $def['decimal'] ? rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.') : (string) $v;
};
$link     = function ($params) use ($ym, $type, $kota) {
	return site_url('target').'?'.http_build_query(array_merge(array('periode' => $ym, 'tab' => $type, 'kota' => $kota ?: NULL), $params));
};

$actions = $prev_count
	? '<button type="button" class="'.UI_BTN.'" data-copy-prev data-confirm="Target '.$noun.' dari '.tanggal_indo($prev, 'bulan').' akan disalin ke '.tanggal_indo($periode, 'bulan').' untuk '.$noun.' yang belum punya target. Target yang sudah ada tidak diubah." data-confirm-title="Salin target bulan lalu?" data-confirm-ok="Salin">'.icon('refresh', 'h-4 w-4').' Salin dari '.tanggal_indo($prev, 'bulan').'</button>'
	: '';
?>

<?= page_header('Target & KPI', 'Target bulanan per toko dan per Beauty Advisor. Setiap toko/BA boleh punya target berbeda; kolom kosong = tidak ada target untuk KPI itu.', $actions) ?>

<!-- Periode, tab, filter -->
<div class="mb-6 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
	<div class="flex flex-wrap items-center gap-2">
		<form method="get" action="<?= site_url('target') ?>" class="flex items-center gap-1">
			<input type="hidden" name="tab" value="<?= $type ?>">
			<?php if ($kota): ?><input type="hidden" name="kota" value="<?= $kota ?>"><?php endif; ?>
			<a href="<?= $link(array('periode' => date('Y-m', strtotime($periode.' -1 month')))) ?>" class="<?= UI_ICON_BTN ?> border border-line-200 bg-white" aria-label="Bulan sebelumnya"><?= icon('chevron-left', 'h-4 w-4') ?></a>
			<label for="periode" class="sr-only">Periode</label>
			<input id="periode" type="month" name="periode" value="<?= $ym ?>" class="<?= UI_FILTER ?> !w-44" data-autosubmit>
			<a href="<?= $link(array('periode' => date('Y-m', strtotime($periode.' +1 month')))) ?>" class="<?= UI_ICON_BTN ?> border border-line-200 bg-white" aria-label="Bulan berikutnya"><?= icon('chevron-right', 'h-4 w-4') ?></a>
		</form>
		<div class="flex gap-1 rounded-lg bg-line-100 p-1 text-sm font-medium">
			<?php foreach (array('toko' => 'Per Toko', 'ba' => 'Per BA') as $t => $label): ?>
				<a href="<?= $link(array('tab' => $t)) ?>" class="flex items-center gap-1.5 rounded-md px-3 py-1.5 <?= $type === $t ? 'bg-white text-ink-900 ring-1 ring-line-300' : 'text-ink-600 hover:text-ink-700' ?>" <?= $type === $t ? 'aria-current="page"' : '' ?>>
					<?= $label ?> <span class="rounded-full px-1.5 text-xs tabular <?= $type === $t ? 'bg-brand-pink-50 text-accent-strong' : 'bg-line-200/70' ?>"><?= $counts[$t] ?></span>
				</a>
			<?php endforeach; ?>
		</div>
	</div>
	<div class="flex flex-col gap-2 sm:flex-row">
		<form method="get" action="<?= site_url('target') ?>">
			<input type="hidden" name="periode" value="<?= $ym ?>"><input type="hidden" name="tab" value="<?= $type ?>">
			<?php if ( ! $wilayah): // TL: data sudah dibatasi wilayahnya ?>
			<select name="kota" class="<?= UI_FILTER ?> sm:!w-44" data-autosubmit aria-label="Filter kota">
				<option value="">Semua kota</option>
				<?php foreach ($cities as $c): ?><option value="<?= $c['id'] ?>" <?= $kota === $c['id'] ? 'selected' : '' ?>><?= html_escape($c['nama_kota']) ?></option><?php endforeach; ?>
			</select>
			<?php endif; ?>
		</form>
		<div class="relative">
			<span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-ink-500"><?= icon('search', 'h-4 w-4') ?></span>
			<input type="search" placeholder="Cari <?= $noun ?>…" class="<?= UI_FILTER ?> pl-9 sm:!w-56" data-table-search="#target-table" aria-label="Cari">
		</div>
	</div>
</div>

<!-- Ringkasan -->
<section class="mb-6 grid grid-cols-2 gap-4 lg:grid-cols-3 xl:grid-cols-7"><!-- 1 kartu periode + 6 KPI: periode penuh di HP/tablet, 1 baris di layar lebar -->
	<div class="<?= UI_CARD ?> col-span-2 p-4 lg:col-span-3 xl:col-span-1">
		<p class="text-sm text-ink-600"><?= tanggal_indo($periode, 'bulan') ?></p>
		<?php if ($elapsed && $elapsed < $days_in): ?>
			<p class="mt-1 text-2xl font-semibold text-ink-900">Hari ke-<?= $elapsed ?> <span class="text-sm font-normal text-ink-500">/ <?= $days_in ?></span></p>
			<div class="mt-2 h-1.5 rounded-full bg-line-100"><div class="h-1.5 rounded-full bg-ink-500" style="width: <?= $time_pct ?>%"></div></div>
			<p class="mt-1 text-xs text-ink-600"><?= $time_pct ?>% waktu berjalan</p>
		<?php else: ?>
			<p class="mt-1 text-2xl font-semibold text-ink-900"><?= $elapsed ? 'Selesai' : 'Belum mulai' ?></p>
			<p class="mt-1 text-xs text-ink-600"><?= $summary['punya'] ?> dari <?= $summary['total'] ?> <?= $noun ?> punya target</p>
		<?php endif; ?>
	</div>
	<?php foreach ($metrics as $m => $def): $sm = $summary['metrics'][$m]; ?>
		<div class="<?= UI_CARD ?> p-4">
			<p class="text-sm text-ink-600"><?= $def['label'] ?></p>
			<p class="mt-1 text-2xl font-semibold text-ink-900"><?= $sm['tercapai'] ?> <span class="text-sm font-normal text-ink-500">/ <?= $sm['target'] ?> tercapai</span></p>
			<p class="mt-1 text-xs text-ink-600"><?= $sm['target'] ? $sm['target'].' '.$noun.' punya target' : 'Belum ada target' ?></p>
		</div>
	<?php endforeach; ?>
</section>

<form class="<?= UI_CARD ?>" data-target-form data-noun="<?= html_escape($noun) ?>" action="<?= site_url('target/simpan') ?>" novalidate>
	<input type="hidden" name="periode" value="<?= $ym ?>" data-keep>
	<input type="hidden" name="tab" value="<?= $type ?>" data-keep>
	<div class="<?= UI_TABLE_WRAP ?>">
		<table data-matrix class="min-w-full text-sm" id="target-table">
			<thead class="bg-paper">
				<tr class="border-b border-line-200">
					<th scope="col" class="<?= UI_TH ?> min-w-[14rem]"><?= $is_toko ? 'Toko' : 'Beauty Advisor' ?></th>
					<?php foreach ($metrics as $m => $def): ?>
						<th scope="col" class="<?= UI_TH ?> min-w-[9.5rem]"><?= $def['label'] ?><?= $def['unit'] === '%' ? ' (%)' : (! empty($def['currency']) ? ' (Rp)' : '') ?></th>
					<?php endforeach; ?>
				</tr>
			</thead>
			<tbody class="divide-y divide-line-100">
				<!-- Isi semua -->
				<tr class="bg-brand-pink-50/40">
					<td class="px-4 py-3">
						<p class="text-sm font-medium text-ink-900">Isi semua</p>
						<p class="text-xs text-ink-600">Terapkan nilai ke semua <?= $noun ?> yang tampil</p>
					</td>
					<?php foreach ($metrics as $m => $def): ?>
						<td class="px-4 py-3">
							<div class="flex items-center gap-1">
								<input <?= ! empty($def['currency']) ? 'type="text" inputmode="numeric" data-currency placeholder="Rp"' : 'type="number" min="0" max="'.$def['max'].'" step="'.($def['decimal'] ? '0.1' : '1').'"' ?> class="<?= ! empty($def['currency']) ? 'w-28' : 'w-20' ?> rounded-lg border border-line-300 bg-white px-2 py-1.5 text-sm tabular focus:border-brand-pink-600 focus:outline-none focus:ring-2 focus:ring-brand-pink-100" data-fill-all="<?= $m ?>" aria-label="Isi semua <?= $def['label'] ?>">
								<button type="button" class="inline-flex min-h-11 items-center rounded-md px-3 text-xs font-medium text-accent-strong hover:bg-brand-pink-100 lg:min-h-8" data-apply-all="<?= $m ?>">Terapkan</button>
							</div>
						</td>
					<?php endforeach; ?>
				</tr>

				<?php foreach ($entities as $id => $e):
					$t = isset($targets[$id]) ? $targets[$id] : NULL;
					$r = isset($real[$id]) ? $real[$id] : array('kunjungan' => 0, 'konsumen' => 0, 'konsumen_baru' => 0, 'konsumen_loyal' => 0, 'logbook' => 0, 'terjual' => 0, 'penjualan' => 0, 'konversi' => 0); ?>
					<tr class="hover:bg-paper/60" data-row data-entity="<?= $id ?>">
						<td class="px-4 py-3 align-top">
							<div class="flex items-center gap-3">
								<?= $is_toko ? '<span class="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-line-100 text-ink-600">'.icon('store', 'h-4 w-4').'</span>' : avatar($e['nama']) ?>
								<div class="min-w-0">
									<p class="truncate font-medium text-ink-900"><?= html_escape($e['nama']) ?></p>
									<p class="truncate text-xs text-ink-600"><?= html_escape($e['sub']) ?></p>
									<?php if ($t): ?><p class="mt-0.5 text-xs text-ink-500">Diubah <?= html_escape($t['diperbarui_nama']) ?> · <?= tanggal_indo($t['diperbarui_pada'], 'short') ?></p><?php endif; ?>
								</div>
							</div>
						</td>
						<?php foreach ($metrics as $m => $def):
							$tv  = $t ? $t[$m] : NULL;
							$rv  = $r[$m];
							$pct = $tv ? min(999, round($rv / $tv * 100)) : NULL; ?>
							<td class="px-4 py-3 align-top" data-field>
								<input name="rows[<?= $id ?>][<?= $m ?>]" value="<?= $input_value($m, $def, $tv) ?>"
									<?= ! empty($def['currency']) ? 'type="text" inputmode="numeric" data-currency' : 'type="number" min="0" max="'.$def['max'].'" step="'.($def['decimal'] ? '0.1' : '1').'"' ?> placeholder="—"
									class="<?= ! empty($def['currency']) ? 'w-32' : 'w-24' ?> rounded-lg border border-line-300 bg-white px-2.5 py-1.5 text-sm tabular placeholder:text-ink-500 focus:border-brand-pink-600 focus:outline-none focus:ring-2 focus:ring-brand-pink-100"
									data-m="<?= $m ?>" data-initial="<?= $input_value($m, $def, $tv) ?>"
									aria-label="Target <?= $def['label'] ?> <?= html_escape($e['nama']) ?>">
								<p class="mt-1.5 text-xs text-ink-600 tabular">
									Real <span class="font-medium text-ink-700"><?= format_kpi($m, $rv) ?></span>
									<?php if ($pct !== NULL): ?> · <span class="<?= $pct >= 100 ? 'font-medium text-brand-mint-800' : '' ?>"><?= $pct ?>%</span><?php endif; ?>
								</p>
								<?php if ($m === 'konsumen'): ?><p class="text-xs text-ink-500 tabular"><?= $r['konsumen_baru'] ?> baru · <?= $r['konsumen_loyal'] ?> loyal</p><?php endif; ?>
								<?php if ($pct !== NULL): ?>
									<div class="relative mt-1 h-1.5 w-24 rounded-full bg-line-100" role="img" aria-label="Pencapaian <?= $pct ?>%">
										<div class="h-1.5 rounded-full <?= $pct >= 100 ? 'bg-brand-mint-600' : 'bg-viz-series' ?>" style="width: <?= min(100, $pct) ?>%"></div>
										<?php if ($elapsed && $elapsed < $days_in && $def['unit'] !== '%'): ?>
											<span class="absolute -top-0.5 h-2.5 w-px bg-ink-600" style="left: <?= $time_pct ?>%" title="Target sesuai waktu berjalan: <?= $time_pct ?>%"></span>
										<?php endif; ?>
									</div>
								<?php endif; ?>
							</td>
						<?php endforeach; ?>
					</tr>
				<?php endforeach; ?>
				<tr class="hidden" data-empty-row><td colspan="<?= count($metrics) + 1 ?>"><?= empty_state('Tidak ada '.$noun, 'Tidak ada '.$noun.' aktif yang cocok dengan filter.') ?></td></tr>
			</tbody>
		</table>
	</div>
	<div class="flex flex-col gap-2 border-t border-line-200 px-5 py-3 text-xs text-ink-600 sm:flex-row sm:items-center sm:gap-5">
		<span class="inline-flex items-center gap-1.5"><span class="h-1.5 w-5 rounded-full bg-viz-series"></span> Pencapaian</span>
		<span class="inline-flex items-center gap-1.5"><span class="h-1.5 w-5 rounded-full bg-brand-mint-600"></span> Tercapai (≥ 100%)</span>
		<?php if ($elapsed && $elapsed < $days_in): ?><span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-px bg-ink-600"></span> Posisi waktu berjalan (<?= $time_pct ?>%)</span><?php endif; ?>
		<span>Realisasi: kunjungan = check-in, data konsumen = customer baru + customer lama yang membeli ≥ 1 produk (1× per customer per bulan), customer = entri LogBook, terjual = qty produk dibeli, nilai penjualan = qty × harga jual, konversi = % LogBook dengan pembelian.</span>
	</div>

	<!-- Bar simpan -->
	<div class="sticky bottom-0 flex flex-col gap-3 rounded-b-xl border-t border-line-200 bg-white/95 px-5 py-3 backdrop-blur sm:flex-row sm:items-center sm:justify-between">
		<p class="text-sm text-ink-600" data-dirty-text>Belum ada perubahan.</p>
		<div class="flex gap-2">
			<button type="button" class="<?= UI_BTN ?>" data-reset disabled>Batalkan</button>
			<button type="submit" class="<?= UI_BTN_PRIMARY ?>" data-save disabled><?= icon('check', 'h-4 w-4') ?> Simpan Target</button>
		</div>
	</div>
</form>

<?= page_script('target') ?>
