<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Performa BA (revisi UI 25 Des 2026): tab urutan, ringkasan satu baris, podium 3 teratas, daftar peringkat dengan garis waktu
 * berjalan, dan rapor BA terpilih (desktop menempel di kanan, HP lembar bawah — assets/js/performa.js).
 * $rows = board terurut (Performance_presenter::rank), $f = kota & urut, $rapor = data partial _rapor (BA terpilih), $open = ?ba= dibuka.
 */
$ym     = substr($periode, 0, 7);
$tab    = $f['urut'];
$q      = function (array $params) use ($ym, $f) {
	return site_url('performa').'?'.http_build_query(array_merge(array('periode' => $ym, 'kota' => $f['kota'] ?: NULL, 'urut' => $f['urut'] === 'target' ? NULL : $f['urut']), $params));
};
$podium = count($rows) >= 3 ? array_slice($rows, 0, 3, TRUE) : array();
$rest   = array_slice($rows, count($podium), NULL, TRUE);
$marker = $time['current'] && $tab !== 'konversi';
$sub    = tanggal_indo($periode, 'bulan').($time['current'] ? ' · hari ke-'.$time['elapsed'].' dari '.$time['days'].' ('.$time['pct'].'%)' : '');
$detail = function ($id) use ($ym) { return site_url('performa/ba/'.$id).'?periode='.$ym; };
$attrs  = function ($id, $r, $rank, $st) {   // kait data untuk uji & JS (angka mentah tiap metrik)
	return 'data-row data-rapor="'.$id.'" data-rank="'.$rank.'" data-v-nama="'.html_escape($r['ba']['nama_lengkap']).'" data-v-konsumen="'.$r['konsumen'].'" data-v-dilayani="'.$r['dilayani']
		.'" data-v-terjual="'.$r['terjual'].'" data-v-penjualan="'.round($r['penjualan']).'" data-v-konversi="'.$r['konversi'].'" data-v-target="'.($r['target_score'] === NULL ? -1 : $r['target_score'])
		.'" data-status="'.($st ?: 'tanpa').'"';
};
$pill = array(
	'sesuai'     => 'bg-brand-mint-50 text-brand-mint-800',
	'sedikit'    => 'bg-amber-50 text-amber-800',
	'tertinggal' => 'bg-brand-pink-50 text-accent-strong',
	''           => 'bg-line-100 text-ink-600',
);
$tab_cls    = 'inline-flex min-h-11 shrink-0 items-center whitespace-nowrap rounded-full border border-line-300 bg-white px-4 text-sm font-medium text-ink-800 hover:border-ink-500 mouse:lg:min-h-10 lg:rounded-md lg:border-0 lg:bg-transparent lg:px-4 lg:text-ink-600 lg:hover:text-ink-900';
$tab_on_cls = 'inline-flex min-h-11 shrink-0 items-center whitespace-nowrap rounded-full border border-accent bg-accent px-4 text-sm font-semibold text-white mouse:lg:min-h-10 lg:rounded-md lg:border-0 lg:bg-white lg:px-4 lg:text-ink-900 lg:shadow-sm lg:ring-1 lg:ring-line-300';

$actions = $can_export
	? '<a href="'.site_url('performa/export').'?'.http_build_query(array('periode' => $ym, 'kota' => $f['kota'] ?: NULL)).'" class="'.UI_BTN.'">'.icon('download', 'h-4 w-4').' Ekspor</a>'
	: '';
?>

<?= page_header('Performa BA', $sub, $actions) ?>

<div class="mb-6 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
	<form method="get" action="<?= site_url('performa') ?>" class="flex flex-wrap items-center gap-2" data-perf-filter>
		<?php if ($tab !== 'target'): ?><input type="hidden" name="urut" value="<?= $tab ?>"><?php endif; ?>
		<div class="flex shrink-0 items-center rounded-lg border border-line-300 bg-white">
			<a href="<?= $q(array('periode' => date('Y-m', strtotime($periode.' -1 month')))) ?>" class="<?= UI_ICON_BTN ?>" aria-label="Bulan sebelumnya"><?= icon('chevron-left', 'h-4 w-4') ?></a>
			<label for="periode" class="sr-only">Bulan</label>
			<select id="periode" name="periode" class="min-h-11 appearance-none border-0 bg-transparent bg-none px-2 text-center font-semibold text-ink-900 focus:ring-2 focus:ring-accent mouse:lg:min-h-10" data-autosubmit>
				<?php if ( ! in_array($ym, $months, TRUE)): ?><option value="<?= $ym ?>" selected><?= tanggal_indo($periode, 'bulan') ?></option><?php endif; ?>
				<?php foreach ($months as $m): ?><option value="<?= $m ?>" <?= $m === $ym ? 'selected' : '' ?>><?= tanggal_indo($m.'-01', 'bulan') ?></option><?php endforeach; ?>
			</select>
			<?php if ($ym < date('Y-m')): ?>
				<a href="<?= $q(array('periode' => date('Y-m', strtotime($periode.' +1 month')))) ?>" class="<?= UI_ICON_BTN ?>" aria-label="Bulan berikutnya"><?= icon('chevron-right', 'h-4 w-4') ?></a>
			<?php else: ?>
				<span class="<?= UI_ICON_BTN ?> pointer-events-none text-line-300" aria-hidden="true"><?= icon('chevron-right', 'h-4 w-4') ?></span>
			<?php endif; ?>
		</div>
		<?php if ( ! $wilayah || count($wilayah['kota_ids']) > 1): // wilayah satu kota: filter kota tidak perlu ?>
			<select name="kota" class="<?= UI_FILTER ?> !w-auto" data-autosubmit aria-label="Filter kota">
				<option value="">Semua kota</option>
				<?php foreach ($cities as $c): ?><option value="<?= $c['id'] ?>" <?= $f['kota'] === (int) $c['id'] ? 'selected' : '' ?>><?= html_escape($c['nama_kota']) ?></option><?php endforeach; ?>
			</select>
		<?php endif; ?>
	</form>
	<nav class="-mx-4 flex gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:px-0 lg:gap-1 lg:rounded-lg lg:bg-line-100 lg:p-1 lg:pb-1" aria-label="Urutkan peringkat">
		<?php foreach (Performance_presenter::TABS as $key => $label): ?>
			<a href="<?= $q(array('urut' => $key === 'target' ? NULL : $key)) ?>" class="<?= $key === $tab ? $tab_on_cls : $tab_cls ?>" <?= $key === $tab ? 'aria-current="page"' : '' ?> data-perf-tab="<?= $key ?>"><?= $label ?></a>
		<?php endforeach; ?>
	</nav>
</div>

<?php if ( ! $rows): ?>
	<section class="<?= UI_CARD ?>"><?= empty_state('Tidak ada BA', 'Tidak ada Beauty Advisor aktif pada filter ini.', 'users') ?></section>
	<?php return; ?>
<?php endif; ?>

<div class="group/perf grid grid-cols-1 gap-6 xl:grid-cols-[minmax(0,1fr)_24rem] xl:items-start xl:data-[closed]:grid-cols-1" data-perf-layout>
	<div class="min-w-0" id="perf-board">
		<p class="mb-5 text-ink-700" data-team-line><?= html_escape(Performance_presenter::team_line($rows, $team, $time, $tab)) ?></p>

		<?php if ($podium): ?>
		<ol class="mb-6 grid grid-cols-3 items-end gap-2 sm:gap-4 lg:gap-6" aria-label="Tiga teratas" data-podium>
			<?php $rank = 0; foreach ($podium as $id => $r): $rank++; $first = $rank === 1; $name = $r['ba']['nama_lengkap']; $st = Performance_presenter::status($r['p'], $time, $tab); ?>
				<li class="<?= $first ? 'order-2' : ($rank === 2 ? 'order-1' : 'order-3') ?>">
					<a href="<?= $detail($id) ?>" <?= $attrs($id, $r, $rank, $st) ?>
						class="flex flex-col items-center rounded-2xl px-2 text-center transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent focus-visible:ring-offset-2 sm:px-4 <?= $first ? 'bg-accent py-6 text-white shadow-lg shadow-accent/20 hover:bg-accent-strong sm:py-8' : 'border border-line-200 bg-white py-5 text-ink-900 hover:border-line-300 hover:shadow-sm sm:py-6' ?>">
						<span class="grid h-7 w-7 place-items-center rounded-full text-sm font-semibold tabular <?= $first ? 'bg-white text-accent-strong' : 'bg-line-100 text-ink-700' ?>"><?= $rank ?></span>
						<?= avatar($name, 'mt-2 text-base sm:text-lg '.($first ? 'h-14 w-14 !bg-white/20 !text-white !ring-white/30 sm:h-16 sm:w-16' : 'h-11 w-11 !bg-brand-pink-50 !text-accent-strong !ring-brand-pink-100 sm:h-14 sm:w-14')) ?>
						<span class="mt-2 w-full truncate text-sm font-semibold uppercase sm:text-base">
							<span class="sm:hidden"><?= html_escape(strtok($name, ' ')) ?></span><span class="hidden sm:inline"><?= html_escape($name) ?></span>
						</span>
						<span class="hidden w-full truncate text-sm sm:block <?= $first ? 'text-white/80' : 'text-ink-600' ?>"><?= html_escape($r['ba']['kota'] ?: '-') ?></span>
						<span class="mt-1 whitespace-nowrap font-semibold tabular <?= $tab === 'penjualan' ? ($first ? 'text-lg sm:text-4xl' : 'text-base sm:text-3xl') : ($first ? 'text-3xl sm:text-5xl' : 'text-2xl sm:text-4xl') ?>" data-value><?= Performance_presenter::value($r, $tab) ?></span>
						<span class="mt-1 text-xs tabular sm:text-sm <?= $first ? 'text-white/80' : 'text-ink-600' ?>">
							<span class="sm:hidden"><?= html_escape(Performance_presenter::sub($r, $tab, TRUE)) ?></span><span class="hidden sm:inline"><?= html_escape(Performance_presenter::sub($r, $tab)) ?></span>
						</span>
					</a>
				</li>
			<?php endforeach; ?>
		</ol>
		<?php endif; ?>

		<?php if ($rest): ?>
		<section class="<?= UI_CARD ?> overflow-hidden" data-perf-list>
			<div class="flex flex-wrap items-center justify-between gap-2 border-b border-line-200 px-4 py-3 text-sm text-ink-600 sm:px-6">
				<h2 class="font-semibold text-ink-700"><?= $podium ? 'Peringkat 4 – '.count($rows) : 'Peringkat' ?></h2>
				<?php if ($marker): ?><p class="flex items-center gap-2"><span class="h-4 w-0.5 rounded bg-ink-900" aria-hidden="true"></span>Garis = waktu berjalan <?= $time['pct'] ?>%</p><?php endif; ?>
			</div>
			<ol class="divide-y divide-line-100">
				<?php $rank = count($podium); foreach ($rest as $id => $r): $rank++; $st = Performance_presenter::status($r['p'], $time, $tab); ?>
					<li>
						<a href="<?= $detail($id) ?>" <?= $attrs($id, $r, $rank, $st) ?>
							class="grid grid-cols-[1.5rem_minmax(0,1fr)_auto] items-center gap-x-3 gap-y-2 px-4 py-4 transition-colors hover:bg-paper focus-visible:bg-paper focus-visible:outline-none aria-[current=true]:bg-brand-pink-50/60 sm:px-6 md:grid-cols-[1.5rem_2.5rem_minmax(0,1.2fr)_minmax(6rem,1fr)_5.5rem_9.5rem_1rem] md:gap-x-4">
							<span class="text-base font-semibold tabular text-ink-600"><?= $rank ?></span>
							<?= avatar($r['ba']['nama_lengkap'], 'hidden h-10 w-10 !bg-brand-pink-50 text-sm !text-accent-strong !ring-brand-pink-100 md:grid') ?>
							<span class="min-w-0">
								<span class="block truncate font-semibold uppercase text-ink-900"><?= html_escape($r['ba']['nama_lengkap']) ?></span>
								<span class="block truncate text-sm text-ink-600"><?= html_escape($r['ba']['kota'] ?: '-') ?></span>
							</span>
							<span class="relative h-2.5 rounded-full bg-line-100 max-md:col-start-2 max-md:row-start-2" aria-hidden="true">
								<?php if ($r['p'] !== NULL): ?><span class="absolute inset-y-0 left-0 rounded-full bg-accent" style="width: <?= min(100, $r['p']) ?>%"></span><?php endif; ?>
								<?php if ($marker && $r['p'] !== NULL): ?><span class="absolute -top-1.5 h-[1.375rem] w-0.5 rounded bg-ink-900" style="left: <?= $time['pct'] ?>%"></span><?php endif; ?>
							</span>
							<span class="whitespace-nowrap text-right text-lg font-semibold tabular text-ink-900 max-md:col-start-3 max-md:row-start-1" data-value><?= Performance_presenter::value($r, $tab) ?></span>
							<span class="justify-self-end max-md:col-start-3 max-md:row-start-2">
								<span class="inline-flex items-center gap-1 whitespace-nowrap rounded-full px-2.5 py-0.5 text-sm font-medium <?= $pill[(string) $st] ?>" data-pill>
									<?= $st === 'tertinggal' ? icon('warning', 'h-3.5 w-3.5') : '' ?><?= $st ? Performance_presenter::STATUS[$st] : 'Tanpa target' ?>
								</span>
							</span>
							<span class="hidden text-ink-500 md:block" aria-hidden="true"><?= icon('chevron-right', 'h-4 w-4') ?></span>
						</a>
					</li>
				<?php endforeach; ?>
			</ol>
		</section>
		<?php endif; ?>

		<p class="mt-4 max-w-xl text-sm text-ink-600" data-perf-note>
			Capaian target = rata-rata pencapaian KPI yang punya target (data konsumen, unit terjual, nilai penjualan, konversi).
			<?= $tab === 'konversi' ? 'Konversi dibanding targetnya: sesuai jalur bila mencapai target.' : 'Sesuai jalur bila pencapaian ≥ waktu berjalan; sedikit tertinggal bila kurang ≤ '.Performance_model::PACE_TOLERANCE.' poin.' ?>
			Ketuk BA untuk melihat rapornya.
		</p>
	</div>

	<?php if ($rapor): ?>
	<aside id="perf-rapor" class="fixed inset-0 z-50 hidden items-end bg-ink-900/40 xl:sticky xl:inset-auto xl:top-20 xl:z-auto xl:flex xl:bg-transparent xl:group-data-[closed]/perf:hidden"
		data-modal data-rapor-panel data-open="<?= $open ? 1 : 0 ?>" aria-labelledby="rapor-title">
		<div class="max-h-[88vh] w-full overflow-y-auto overscroll-contain rounded-t-2xl bg-white shadow-xl xl:max-h-[calc(100vh-6rem)] xl:rounded-lg xl:border xl:border-line-200 xl:shadow-none" data-rapor-body aria-live="polite">
			<?php $this->load->view('performa/_rapor', $rapor); ?>
		</div>
	</aside>
	<?php endif; ?>
</div>

<?= page_data('perf', array('rapor' => site_url('performa/rapor'), 'query' => array('periode' => $ym, 'kota' => $f['kota'] ?: NULL, 'urut' => $tab === 'target' ? NULL : $tab))) ?>
<?= page_script('performa') ?>
