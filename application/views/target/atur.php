<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Atur target sebulan (revisi UI 26 Des 2026). KPI yang dipakai = chip (≥ lg) / tab (HP); KPI yang tidak dipakai dikosongkan untuk
 * semua BA saat disimpan, jadi tidak dihitung di Performa BA. Satu set isian untuk semua ukuran layar: kolom [data-kpi-col] disembunyikan
 * bila KPI tidak dipakai (hidden) atau bukan tab aktif di HP (max-lg:hidden) — assets/js/target.js.
 * Variabel: $periode, $kota, $entities, $time, $metrics, $targets, $real, $kpis (KPI terpilih), $late (sisa hari | NULL), $last,
 *           $prev, $prev_count.
 */
$ym     = substr($periode, 0, 7);
$month  = tanggal_indo($periode, 'bulan');
$when   = $time['current'] ? 'hari ke-'.$time['elapsed'].' dari '.$time['days'].' ('.$time['pct'].'%)' : ($time['elapsed'] ? 'bulan selesai' : 'belum mulai');
$by     = $last && $last['diperbarui_nama'] ? ' · terakhir diubah '.$last['diperbarui_nama'].', '.tanggal_indo($last['diperbarui_pada'], 'short') : '';
$back   = site_url('target').'?'.http_build_query(array('periode' => $ym, 'kota' => $kota ?: NULL));
$tab    = $kpis[0];
$on     = array_flip($kpis);
$col    = function ($m, $extra = '') use ($on, $tab) {
	return trim($extra.(isset($on[$m]) ? '' : ' hidden').($m === $tab ? '' : ' max-lg:hidden'));
};
$value  = function ($m, $v) use ($metrics) {   // Rupiah bertitik ribuan, persen tanpa nol berlebih
	if ($v === NULL) return '';
	if ( ! empty($metrics[$m]['currency'])) return number_format((float) $v, 0, ',', '.');
	return $metrics[$m]['decimal'] ? rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.') : (string) $v;
};
$attrs  = function ($m) use ($metrics) {
	$d = $metrics[$m];
	return ! empty($d['currency']) ? 'type="text" inputmode="numeric" data-currency'
		: 'type="number" inputmode="'.($d['decimal'] ? 'decimal' : 'numeric').'" min="0" max="'.$d['max'].'" step="'.($d['decimal'] ? '0.1' : '1').'"';
};
$hint   = array('konsumen' => 'mis. 90', 'penjualan' => 'mis. 5.000.000', 'terjual' => 'mis. 150', 'konversi' => 'mis. 30');
$box    = 'block h-12 w-full rounded-lg border bg-white py-2 text-lg font-semibold text-ink-900 tabular transition-colors placeholder:font-normal '
	.'placeholder:text-ink-500 focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent';
$affix  = function ($m) {
	if ($m === 'penjualan') return '<span class="pointer-events-none absolute inset-y-0 left-4 flex items-center text-base text-ink-600">Rp</span>';
	return '<span class="pointer-events-none absolute inset-y-0 right-4 flex items-center text-base text-ink-600">'.Target_presenter::UNIT[$m].'</span>';
};
$grow   = function ($m) { return $m === 'penjualan' ? 'lg:flex-[1.4]' : 'lg:flex-1'; };   // Rupiah butuh kolom lebih lebar
$pad    = function ($m) { return $m === 'penjualan' ? 'pl-11 pr-4' : 'pl-4 pr-14'; };
$chip   = 'group inline-flex min-h-11 cursor-pointer items-center gap-1.5 rounded-full border border-line-300 bg-white px-4 text-sm font-semibold '
	.'text-ink-700 transition-colors hover:border-line-500 has-[:checked]:border-accent has-[:checked]:bg-accent-soft has-[:checked]:text-accent-strong '
	.'has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-accent mouse:lg:min-h-10';
$copy   = $prev_count && ! $targets ? '<button type="button" class="'.UI_BTN.'" data-copy-prev data-confirm-title="Salin target bulan lalu?" data-confirm-ok="Salin"'
	.' data-confirm-tone="primary" data-confirm-url="target/salin" data-confirm-data=\'{"periode":"'.$ym.'"}\''
	.' data-confirm="Target BA dari '.tanggal_indo($prev, 'bulan').' akan disalin ke '.$month.' untuk BA yang belum punya target.">'
	.icon('refresh', 'h-4 w-4').' Salin dari '.tanggal_indo($prev, 'bulan').'</button>' : '';
?>

<?= page_header('Atur target · '.$month, $month.' · '.$when.$by, $copy.$this->load->view('target/_periode', array('base' => 'target/atur'), TRUE)) ?>

<form action="<?= site_url('target/simpan') ?>" class="pb-4" data-target-form data-kpi-current="<?= $tab ?>" novalidate>
	<input type="hidden" name="periode" value="<?= $ym ?>">
	<input type="hidden" name="kota" value="<?= $kota ?: '' ?>">

	<div class="<?= UI_CARD ?> mb-4 hidden flex-wrap items-center gap-x-4 gap-y-3 px-5 py-4 lg:flex">
		<p class="font-semibold text-ink-900" id="kpi-use-label">KPI yang dipakai bulan ini</p>
		<div class="flex flex-wrap gap-2" role="group" aria-labelledby="kpi-use-label">
			<?php foreach (Target_presenter::LABEL as $m => $label): ?>
				<label class="<?= $chip ?>"><input type="checkbox" class="sr-only" value="<?= $m ?>" <?= isset($on[$m]) ? 'checked' : '' ?> data-kpi-use>
					<span class="group-has-[:checked]:hidden" aria-hidden="true">+</span><span class="hidden group-has-[:checked]:inline" aria-hidden="true">✓</span><?= $label ?></label>
			<?php endforeach; ?>
		</div>
		<p class="ml-auto text-sm text-ink-600">KPI yang tidak dipilih tidak dihitung di Performa BA.</p>
	</div>

	<div class="-mx-4 mb-4 flex gap-2 overflow-x-auto px-4 pb-1 lg:hidden" role="tablist" aria-label="KPI">
		<?php foreach (Target_presenter::LABEL as $m => $label): ?>
			<button type="button" role="tab" aria-selected="<?= $m === $tab ? 'true' : 'false' ?>" <?= $m === $tab ? '' : 'tabindex="-1"' ?> data-kpi-edit-tab="<?= $m ?>" <?= isset($on[$m]) ? 'data-used' : '' ?>
				class="inline-flex min-h-11 shrink-0 items-center gap-1 whitespace-nowrap rounded-full border border-line-300 bg-white px-4 text-sm font-semibold text-ink-600 data-[used]:text-ink-900 aria-selected:border-accent aria-selected:bg-accent aria-selected:!text-white">
				<span class="hidden" data-used-mark aria-hidden="true">✓</span><?= $label ?></button>
		<?php endforeach; ?>
	</div>

	<?php if ($late !== NULL): ?>
		<p class="mb-4 rounded-lg border border-brand-peach-300 bg-brand-peach-25 px-4 py-3 text-sm text-brand-peach-900" data-target-late>
			Target ini berlaku untuk <b class="font-semibold">seluruh <?= explode(' ', $month)[0] ?></b> (1–<?= $time['days'] ?>), padahal hari ini sudah
			hari ke-<?= $time['elapsed'] ?>. BA hanya punya <?= $late ?> hari tersisa untuk mengejarnya.</p>
	<?php endif; ?>

	<div class="<?= UI_CARD ?> mb-4 hidden px-5 py-6 text-center lg:hidden" data-kpi-off>
		<p class="font-semibold text-ink-900"><span data-kpi-off-name></span> belum dipakai bulan ini</p>
		<p class="mt-1 text-sm text-ink-600">KPI yang tidak dipakai tidak dihitung di Performa BA.</p>
		<button type="button" class="<?= UI_BTN_PRIMARY ?> mt-4" data-kpi-on>Pakai KPI ini</button>
	</div>

	<div class="<?= UI_CARD ?> group/m overflow-hidden" data-matrix <?= count($kpis) > 2 ? 'data-many' : '' ?>>
		<div class="flex flex-col gap-3 border-b border-line-200 bg-paper px-5 py-4 lg:flex-row lg:items-end lg:gap-4" data-fill-row>
			<p class="text-sm font-semibold text-ink-900 lg:w-56 lg:shrink-0 lg:self-center"><span class="lg:hidden">Samakan untuk semua BA</span><span class="hidden lg:inline">Beauty Advisor</span></p>
			<?php foreach (Target_presenter::LABEL as $m => $label): ?>
				<div class="<?= $col($m, 'min-w-0 '.$grow($m)) ?>" data-kpi-col="<?= $m ?>">
					<p class="mb-1.5 hidden text-sm font-semibold text-ink-900 lg:block">Target <?= $label ?></p>
					<div class="flex gap-2">
						<input <?= $attrs($m) ?> placeholder="<?= $hint[$m] ?>" aria-label="Samakan target <?= $label ?> untuk semua BA" data-fill-all="<?= $m ?>"
							class="h-11 min-w-0 flex-1 rounded-md border border-dashed border-line-500 bg-white px-2.5 text-base text-ink-900 placeholder:text-ink-500 focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent">
						<button type="button" class="h-11 shrink-0 whitespace-nowrap rounded-md border border-accent bg-white px-3 text-sm font-semibold text-accent-strong transition-colors hover:bg-brand-pink-50"
							data-apply-all="<?= $m ?>" aria-label="Isi semua: <?= $label ?>"><span class="lg:group-data-[many]/m:hidden">Isi semua</span><span class="hidden lg:group-data-[many]/m:inline" aria-hidden="true">Isi</span></button>
					</div>
					<button type="button" class="mt-2 min-h-11 text-sm font-medium text-ink-600 underline-offset-2 hover:underline lg:hidden" data-kpi-drop="<?= $m ?>">Jangan pakai <?= $label ?> bulan ini</button>
				</div>
			<?php endforeach; ?>
		</div>
		<p class="border-b border-line-200 px-5 py-3 font-semibold text-ink-900 lg:hidden">Target <span data-tab-label><?= Target_presenter::LABEL[$tab] ?></span> per BA</p>

		<div class="divide-y divide-line-100" id="target-table">
			<?php foreach ($entities as $id => $e): $t = isset($targets[$id]) ? $targets[$id] : NULL; $re = Target_presenter::real($real, $id); ?>
				<div class="flex items-center gap-4 px-5 py-3.5" data-row data-entity="<?= $id ?>">
					<div class="flex min-w-0 flex-1 items-center gap-3 lg:w-56 lg:flex-none">
						<span class="hidden lg:contents"><?= avatar($e['nama'], 'h-10 w-10 text-sm') ?></span>
						<div class="min-w-0">
							<p class="font-semibold text-ink-900"><?= html_escape($e['nama']) ?></p>
							<p class="hidden text-sm text-ink-600 lg:block"><?= html_escape($e['sub']) ?></p>
							<?php foreach (Target_presenter::LABEL as $m => $label): ?>
								<p class="<?= $col($m, 'text-sm text-ink-600 lg:hidden') ?>" data-kpi-col="<?= $m ?>">Real sekarang <b class="font-semibold text-ink-900 tabular"><?= format_kpi($m, $re[$m]) ?></b></p>
							<?php endforeach; ?>
						</div>
					</div>
					<?php foreach (Target_presenter::LABEL as $m => $label): $v = $value($m, $t ? $t[$m] : NULL); ?>
						<div class="<?= $col($m, 'w-40 shrink-0 sm:w-52 lg:w-auto lg:min-w-0 '.$grow($m)) ?>" data-kpi-col="<?= $m ?>" data-field>
							<div class="relative">
								<input name="rows[<?= $id ?>][<?= $m ?>]" value="<?= $v ?>" <?= $attrs($m) ?> placeholder="—" data-m="<?= $m ?>" data-initial="<?= $v ?>"
									class="<?= $box ?> <?= $pad($m) ?> border-line-300" aria-label="Target <?= $label ?> <?= html_escape($e['nama']) ?>">
								<?= $affix($m) ?>
							</div>
							<p class="mt-1.5 hidden text-sm text-ink-600 lg:block">Real sekarang <b class="font-semibold text-ink-900 tabular"><?= format_kpi($m, $re[$m]) ?></b></p>
						</div>
					<?php endforeach; ?>
				</div>
			<?php endforeach; ?>
			<?php if ( ! $entities): ?><?= empty_state('Tidak ada BA', 'Tidak ada BA aktif yang cocok dengan saringan.') ?><?php endif; ?>
		</div>
	</div>

	<div class="sticky bottom-[calc(4rem+env(safe-area-inset-bottom,0px))] z-10 md:bottom-0 -mx-4 mt-4 flex items-center justify-between gap-3 border-t border-line-200 bg-white/95 px-4 py-3 backdrop-blur sm:mx-0 sm:rounded-lg sm:border sm:px-5">
		<p class="min-w-0 text-sm text-ink-600"><b class="block font-semibold text-ink-900 sm:inline" data-dirty-text>Belum ada perubahan</b>
			<span class="hidden sm:inline">·</span> kosong = tanpa target untuk KPI itu</p>
		<div class="flex shrink-0 gap-2">
			<a href="<?= $back ?>" class="<?= UI_BTN ?> hidden sm:inline-flex">Batal</a>
			<button type="submit" class="<?= UI_BTN_PRIMARY ?>" data-save disabled>Simpan target</button>
		</div>
	</div>
</form>

<?= page_script('target') ?>
