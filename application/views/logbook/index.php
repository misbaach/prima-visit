<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Riwayat LogBook (revisi UI 25 Des 2026, docs/keputusan/2026-12-25-revisi-ui-riwayat-logbook.md): daftar per hari kerja, baris
 * membuka detail — menempel di kanan pada layar ≥ xl (daftar selebar halaman sampai baris dipilih), laci di HP/tablet
 * (partials/logbook_drawer.php).
 * Variabel: $rows, $f (filter), $total, $page_no, $pages, $per_page, $all, $stores, $bas, $can_export, $can_edit (logbook.edit)
 */
$q = $_GET;
unset($q['page']);
$today   = date('Y-m-d');
$ranges  = array('Hari ini' => 0, '7 hari' => 6, '14 hari' => 13, '30 hari' => 29);
$presets = array();
foreach ($ranges as $label => $back) $presets[$label] = array(date('Y-m-d', strtotime("-$back days")), $today);
$presets['Bulan ini'] = array(date('Y-m-01'), $today);
$range    = str_replace(' '.date('Y'), '', rentang_tanggal($f['dari'], $f['sampai']));
$default  = $f['dari'] === $presets['14 hari'][0] && $f['sampai'] === $today;
$filtered = $f['q'] !== '' || $f['toko'] || $f['ba'] || ! $default;
// "Hari ini · Jumat, 25 Des" / "Rabu, 23 Des" (tahun hanya bila bukan tahun ini)
$day = function ($d) use ($today) {
	$label = explode(',', tanggal_indo($d))[0].', '.tanggal_indo($d, 'short').(substr($d, 0, 4) === date('Y') ? '' : ' '.substr($d, 0, 4));
	$rel   = $d === $today ? 'Hari ini · ' : ($d === date('Y-m-d', strtotime('-1 day')) ? 'Kemarin · ' : '');
	return $rel.$label;
};
$tones = array('Beli' => 'bg-brand-mint-100 text-brand-mint-800', 'Sample' => 'bg-brand-cream-100 text-brand-cream-800',
	'Tester' => 'bg-line-100 text-ink-700');
// Isi baris lewat grid area (kelas ditulis utuh agar terbaca Tailwind) — susun (HP, tablet, xl selama panel detail terbuka): nama ·
// no. HP (≥ md) | jam, topik, BA · toko + pil (satu pembungkus fleks); lebar (lg+, 2xl walau berpanel): nama/no. HP | topik/BA · toko
// | pil | jam (pembungkus = contents). Panel terbuka = [data-split] pada wadah group/lb.
$grid = "grid min-w-0 flex-1 gap-x-3 gap-y-0.5 grid-cols-[minmax(0,max-content)_minmax(0,1fr)_auto] [grid-template-areas:'n_h_t'_'p_p_p'_'x_x_x']"
	." lg:grid-cols-[minmax(0,12rem)_minmax(0,1fr)_auto_auto] lg:items-center lg:gap-x-4 lg:[grid-template-areas:'n_p_b_t'_'h_m_b_t']"
	." xl:group-data-[split]/lb:grid-cols-[minmax(0,max-content)_minmax(0,1fr)_auto] xl:group-data-[split]/lb:items-stretch"
	." xl:group-data-[split]/lb:gap-x-3 xl:group-data-[split]/lb:[grid-template-areas:'n_h_t'_'p_p_p'_'x_x_x']"
	." 2xl:group-data-[split]/lb:grid-cols-[minmax(0,12rem)_minmax(0,1fr)_auto_auto] 2xl:group-data-[split]/lb:items-center"
	." 2xl:group-data-[split]/lb:gap-x-4 2xl:group-data-[split]/lb:[grid-template-areas:'n_p_b_t'_'h_m_b_t']";
$wrap = 'flex min-w-0 items-center justify-between gap-2 [grid-area:x] lg:contents xl:group-data-[split]/lb:flex 2xl:group-data-[split]/lb:contents';
$days = array();
foreach ($rows as $lb) $days[$lb['tanggal']][] = $lb;
$last = $rows ? end($rows)['id'] : 0;
?>

<div class="mb-5 flex items-center justify-between gap-3 border-b border-line-200 pb-4 md:mb-6 md:items-end md:pb-5">
	<h1 class="min-w-0 text-2xl text-ink-900 sm:leading-tight">Riwayat LogBook</h1>
	<div class="flex shrink-0 gap-2">
		<?php if ($can_export): ?>
			<a href="<?= site_url('logbook/export').'?'.http_build_query($q) ?>" class="<?= UI_BTN ?> max-sm:w-11 max-sm:px-0" title="Ekspor Excel">
				<?= icon('download', 'h-4 w-4') ?><span class="max-sm:sr-only">Ekspor Excel</span></a>
		<?php endif; ?>
		<?php if ( ! $all): ?>
			<a href="<?= site_url('logbook/tambah') ?>" class="<?= UI_BTN_PRIMARY ?>"><?= icon('plus', 'h-4 w-4') ?> Input<span class="max-sm:hidden"> LogBook</span></a>
		<?php endif; ?>
	</div>
</div>

<!-- Filter: HP = cari + "Filter" (toko/BA terlipat, app.js) lalu chip tanggal; desktop = satu baris -->
<form method="get" action="<?= site_url('logbook') ?>" data-filter-form data-lb-filter
	class="mb-4 flex flex-wrap items-center gap-2 md:mb-5 md:gap-3">
	<div class="relative min-w-0 flex-1 md:basis-full lg:max-w-sm lg:basis-auto" data-filter-main>
		<span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-ink-500"><?= icon('search', 'h-4 w-4') ?></span>
		<input type="search" name="q" value="<?= html_escape($f['q']) ?>" placeholder="Cari nama, no. HP, atau topik" class="<?= UI_FILTER ?> pl-9"
			aria-label="Cari nama, no. HP, topik, atau nomor LogBook">
	</div>
	<div class="md:hidden" data-filter-actions><?= filter_toggle() ?></div>
	<span class="h-0 basis-full md:hidden" aria-hidden="true" data-filter-main></span>
	<div class="relative" data-filter-main>
		<button type="button" data-dropdown-toggle="#lb-dates" aria-haspopup="true" data-lb-range-label
			class="inline-flex min-h-11 items-center gap-2 whitespace-nowrap rounded-full bg-brand-pink-50 px-4 text-sm font-semibold text-accent-strong transition-colors hover:bg-brand-pink-100 md:rounded-md md:border md:border-brand-pink-200 mouse:lg:min-h-10">
			<?= icon('calendar', 'hidden h-4 w-4 md:block') ?><span class="sr-only">Rentang tanggal: </span><?= html_escape($range) ?>
		</button>
		<div id="lb-dates" data-dropdown class="absolute left-0 top-full z-30 mt-2 hidden w-[min(20rem,calc(100vw-2rem))] rounded-lg border border-line-300 bg-white p-4 shadow-lg">
			<p class="text-xs font-semibold uppercase tracking-wider text-ink-600">Rentang tanggal</p>
			<div class="mt-2 flex flex-wrap gap-1.5">
				<?php foreach ($presets as $label => $pr): $on = $pr[0] === $f['dari'] && $pr[1] === $f['sampai']; ?>
					<button type="button" data-lb-range="<?= $pr[0].'|'.$pr[1] ?>" <?= $on ? 'aria-pressed="true"' : 'aria-pressed="false"' ?>
						class="min-h-11 rounded-full border px-3 text-sm font-medium transition-colors mouse:lg:min-h-8 <?= $on ? 'border-accent bg-accent text-white' : 'border-line-300 text-ink-700 hover:bg-paper' ?>"><?= $label ?></button>
				<?php endforeach; ?>
			</div>
			<div class="mt-3 grid grid-cols-2 gap-2">
				<label class="text-xs text-ink-600">Dari<input type="date" name="dari" value="<?= $f['dari'] ?>" class="<?= UI_FILTER ?> mt-1"></label>
				<label class="text-xs text-ink-600">Sampai<input type="date" name="sampai" value="<?= $f['sampai'] ?>" class="<?= UI_FILTER ?> mt-1"></label>
			</div>
			<button type="submit" class="<?= UI_BTN_PRIMARY ?> mt-3 w-full">Terapkan</button>
		</div>
	</div>
	<select name="toko" class="<?= UI_FILTER ?> max-md:order-last md:w-40 lg:w-44 xl:w-48" aria-label="Toko" data-autosubmit>
		<option value="">Semua toko</option>
		<?php foreach ($stores as $s): ?><option value="<?= $s['id'] ?>" <?= $f['toko'] === $s['id'] ? 'selected' : '' ?>><?= html_escape($s['nama_toko']) ?></option><?php endforeach; ?>
	</select>
	<?php if ($all): ?>
	<select name="ba" class="<?= UI_FILTER ?> max-md:order-last md:w-40 lg:w-44 xl:w-48" aria-label="Beauty Advisor" data-autosubmit>
		<option value="">Semua BA</option>
		<?php foreach ($bas as $b): ?><option value="<?= $b['id'] ?>" <?= $f['ba'] === $b['id'] ? 'selected' : '' ?>><?= html_escape($b['nama_lengkap']) ?></option><?php endforeach; ?>
	</select>
	<?php endif; ?>
	<div class="ml-auto flex items-center gap-1 text-sm text-ink-600" data-filter-main>
		<?php if ($filtered): ?><a href="<?= site_url('logbook') ?>" class="<?= UI_BTN_TEXT ?>">Reset</a><?php endif; ?>
		<span class="whitespace-nowrap" data-lb-total><span class="tabular"><?= angka($total) ?></span> catatan</span>
	</div>
</form>

<div class="group/lb xl:grid xl:items-start xl:gap-6 xl:data-[split]:grid-cols-[minmax(0,1fr)_25rem]" data-lb-layout>
	<div class="min-w-0">
		<?php if ( ! $rows): ?>
			<div class="<?= UI_CARD ?>"><?= empty_state('Tidak ada LogBook', 'Coba ubah rentang tanggal atau filter lainnya.', 'book') ?></div>
		<?php else: ?>
		<div class="space-y-4 md:space-y-0 md:rounded-lg md:border md:border-line-200 md:bg-white" data-lb-list>
			<?php $first = TRUE; foreach ($days as $date => $list): ?>
			<section aria-labelledby="lb-day-<?= $date ?>" data-lb-day="<?= $date ?>">
				<h2 id="lb-day-<?= $date ?>" class="sticky top-16 z-10 bg-paper/95 px-1 py-2 text-sm font-semibold text-ink-600 backdrop-blur md:border-b md:border-line-200 md:px-5 <?= $first ? 'md:rounded-t-lg' : 'md:border-t' ?>"><?= $day($date) ?></h2>
				<ul class="space-y-2 md:space-y-0 md:divide-y md:divide-line-100">
					<?php foreach ($list as $lb): ?>
					<li class="overflow-hidden rounded-xl border border-line-200 bg-white md:rounded-none md:border-0 md:bg-transparent <?= $lb['id'] === $last && $pages <= 1 ? 'md:rounded-b-lg' : '' ?>" data-lb-row="<?= $lb['id'] ?>">
						<button type="button" data-lb-open="<?= json_attr($lb) ?>" aria-controls="lb-drawer"
							class="flex w-full items-center gap-3 px-4 py-3.5 text-left transition-colors hover:bg-paper focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-accent aria-[current=true]:bg-brand-pink-50 md:gap-4 md:px-5">
							<span class="grid h-11 w-11 shrink-0 place-items-center rounded-full bg-brand-pink-100 text-sm font-semibold text-accent-strong" aria-hidden="true"><?= html_escape(initials($lb['nama_customer'])) ?></span>
							<span class="<?= $grid ?>">
								<span class="flex min-w-0 items-center gap-1.5 [grid-area:n]">
									<span class="truncate font-semibold text-ink-900"><?= html_escape($lb['nama_customer']) ?></span>
									<?php if ($lb['foto_url']): ?><span class="shrink-0 text-ink-500" title="Ada foto bersama customer" data-lb-has-photo><?= icon('camera', 'h-4 w-4') ?><span class="sr-only">(ada foto)</span></span><?php endif; ?>
								</span>
								<span class="hidden truncate text-sm text-ink-600 tabular [grid-area:h] md:block" data-lb-hp><?= html_escape($lb['no_hp']) ?></span>
								<span class="truncate text-ink-700 [grid-area:p]"><?= html_escape($lb['topik_edukasi']) ?></span>
								<span class="justify-self-end text-sm text-ink-600 tabular [grid-area:t]"><span class="sr-only">Jam </span><?= str_replace(':', '.', $lb['jam_kunjungan']) ?></span>
								<span class="<?= $wrap ?>">
									<span class="min-w-0 truncate text-xs text-ink-600 [grid-area:m]"><?= $all ? html_escape($lb['ba_nama']).' · ' : '' ?><?= html_escape($lb['toko_nama']) ?></span>
									<span class="flex shrink-0 justify-end gap-1 justify-self-end [grid-area:b]">
										<?php foreach (array_reverse($lb['ringkas']) as $r): list($n, $kind) = explode(' ', $r, 2); ?>
											<span class="whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-semibold <?= $tones[$kind] ?>"><?= $n.' '.strtolower($kind) ?></span>
										<?php endforeach; ?>
									</span>
								</span>
							</span>
						</button>
					</li>
					<?php endforeach; ?>
				</ul>
			</section>
			<?php $first = FALSE; endforeach; ?>
			<?php if ($pages > 1): ?>
			<div class="overflow-hidden rounded-xl border border-line-200 bg-white md:rounded-none md:rounded-b-lg md:border-0">
				<?php $this->load->view('partials/pagination', array('page_no' => $page_no, 'pages' => $pages, 'total' => $total, 'per_page' => $per_page, 'base' => 'logbook')); ?>
			</div>
			<?php endif; ?>
		</div>
		<?php endif; ?>
	</div>

	<?php $this->load->view('partials/logbook_drawer', array('can_edit' => $can_edit)); ?>
</div>
