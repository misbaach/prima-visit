<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Tester Primaderma Center (Pdc_tester::index, migrasi 081; revisi 23 Des 2026, migrasi 095 — docs/keputusan/2026-12-23-revisi-tester-pdc.md).
 * Variabel: $f (tab, chip, q, lihat), $stats (Pdc_tester_model::stats), $cover (covered, total), $missing_counts, $catalog (barang
 * Jubelio + ada), $skips (tidak perlu tester); tab dipajang/ditarik: $rows, $page_no, $pages, $total, $per_page; tab tanpa: $missing.
 * Skrip: assets/js/pdc-tester.js (pilih banyak, modal pajang dua langkah, menu ⋯, modal tarik).
 */
$tab   = $f['tab'];
$link  = function (array $over) use ($f) {
	$q = array_filter($over + array('tab' => $f['tab'] === 'dipajang' ? '' : $f['tab'], 'f' => $f['chip'], 'q' => $f['q']), 'strlen');
	return site_url('pdc/tester').($q ? '?'.http_build_query($q) : '');
};
$pct   = $cover['total'] ? (int) round($cover['covered'] * 100 / $cover['total']) : 0;
$near  = $stats['exp_min'] === NULL ? 'tidak ada' : ($stats['exp_min'] < 0 ? 'ada yang sudah lewat exp'
	: ($stats['exp_min'] === 0 ? 'paling dekat hari ini' : 'paling dekat '.$stats['exp_min'].' hari lagi'));
$cells = array(
	array('cakupan', 'Cakupan tester', angka($cover['covered']).' dari '.angka($cover['total']), $pct.'% produk punya tester'),
	array('perlu', 'Perlu tindakan', angka($stats['perlu']), 'exp, habis, atau rusak'),
	array('exp', 'Exp dalam '.Pdc_tester_model::EXP_DAYS.' hari', angka($stats['exp']), $near),
	array('idle', 'Belum dicek', angka($stats['idle']), 'lebih dari '.Pdc_tester_model::CHECK_DAYS.' hari'),
);
$counts = $tab === 'tanpa' ? $missing_counts
	: array('' => $stats['dipajang'], 'perlu' => $stats['perlu'], 'exp' => $stats['exp'], 'idle' => $stats['idle']);
$chips = $tab === 'tanpa' ? Pdc_tester_model::MISSING : ($tab === 'dipajang' ? Pdc_tester_model::CHIPS : array());
$intro = array('dipajang' => 'Tester yang dipajang di Primaderma Center: exp, kondisi, dan siapa yang terakhir mengecek.',
	'tanpa' => 'Barang yang terjual '.Pdc_tester_model::SOLD_DAYS.' hari terakhir tetapi belum punya tester. Pajang tester atau tandai tidak perlu.',
	'ditarik' => 'Tester yang sudah ditarik dari pajangan, beserta siapa, kapan, dan alasannya.');
$add = '<button type="button" class="'.UI_BTN_PRIMARY.'" data-modal-open="#tester-add-modal" data-tester-add>'.icon('plus', 'h-4 w-4').' Pajang tester</button>';
?>

<?= page_header('Tester', $intro[$tab], $add) ?>

<nav class="mb-6 flex gap-6 overflow-x-auto border-b border-line-200 px-1 text-sm font-medium" aria-label="Status tester" data-tester-tabs>
	<?php foreach (Pdc_tester_model::TABS as $kode => $label): $on = $tab === $kode;
		$n = $kode === 'dipajang' ? $stats['dipajang'] : ($kode === 'tanpa' ? $missing_counts[''] : NULL); ?>
		<a href="<?= $link(array('tab' => $kode === 'dipajang' ? '' : $kode, 'f' => '', 'q' => '')) ?>" <?= $on ? 'aria-current="page"' : '' ?> data-tester-tab="<?= $kode ?>"
			class="-mb-px flex min-h-11 items-center gap-1.5 whitespace-nowrap border-b-2 transition-colors <?= $on ? 'border-accent font-semibold text-ink-900' : 'border-transparent text-ink-600 hover:border-line-300 hover:text-ink-900' ?>">
			<?= $label ?><?php if ($n !== NULL): ?> <span class="tabular font-normal text-ink-500" data-tester-tab-count><?= angka($n) ?></span><?php endif; ?></a>
	<?php endforeach; ?>
</nav>

<section aria-label="Ringkasan tester" class="mb-6 grid grid-cols-2 gap-px overflow-hidden rounded-lg border border-line-200 bg-line-200 lg:grid-cols-4" data-tester-stats>
	<?php foreach ($cells as $c): ?>
		<div class="bg-white px-5 py-5 sm:px-6" data-tester-stat="<?= $c[0] ?>">
			<p class="text-sm text-ink-600"><?= $c[1] ?></p>
			<p class="mt-1.5 whitespace-nowrap text-2xl font-semibold tabular tracking-tight text-ink-900 sm:text-3xl" data-tester-stat-value><?= $c[2] ?></p>
			<p class="mt-1.5 text-sm text-ink-600"><?= $c[3] ?></p>
			<?php if ($c[0] === 'cakupan'): ?>
				<div class="mt-3 h-1.5 overflow-hidden rounded-full bg-line-100" role="progressbar" aria-label="Cakupan tester" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= $pct ?>">
					<div class="h-full rounded-full bg-accent" style="width: <?= $pct ?>%"></div>
				</div>
			<?php endif; ?>
		</div>
	<?php endforeach; ?>
</section>

<?php if ($f['lihat'] !== 'tidak_perlu'): ?>
<form method="get" action="<?= site_url('pdc/tester') ?>" class="mb-3" role="search" data-tester-search>
	<?php if ($tab !== 'dipajang'): ?><input type="hidden" name="tab" value="<?= $tab ?>"><?php endif; ?>
	<?php if ($f['chip'] !== ''): ?><input type="hidden" name="f" value="<?= html_escape($f['chip']) ?>"><?php endif; ?>
	<label for="tester-q" class="sr-only">Cari nama atau kode produk</label>
	<div class="relative">
		<span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-ink-500"><?= icon('search', 'h-5 w-5') ?></span>
		<input id="tester-q" type="search" name="q" value="<?= html_escape($f['q']) ?>" maxlength="60" placeholder="Cari nama atau kode produk…" class="<?= UI_FILTER ?> pl-10">
	</div>
</form>
<?php if ($chips): ?>
<div class="mb-5 flex flex-wrap gap-2" role="group" aria-label="Saring tester" data-tester-chips>
	<?php foreach ($chips as $kode => $label): $on = $f['chip'] === $kode; ?>
		<a href="<?= $link(array('f' => $kode)) ?>" <?= $on ? 'aria-current="true"' : '' ?> data-tester-chip="<?= $kode === '' ? 'semua' : $kode ?>"
			class="inline-flex min-h-11 items-center gap-1.5 whitespace-nowrap rounded-full border px-4 text-sm font-medium transition-colors mouse:lg:min-h-9 <?= $on ? 'border-accent bg-brand-pink-50 text-accent-strong' : 'border-line-300 bg-white text-ink-800 hover:border-line-500' ?>">
			<?= $label ?> <span class="tabular"><?= angka($counts[$kode]) ?></span></a>
	<?php endforeach; ?>
</div>
<?php endif; ?>
<?php endif; ?>

<?php if ($tab === 'tanpa'): ?>
	<?php $this->load->view('pdc/_tester_missing', array('f' => $f, 'missing' => $missing, 'skips' => $skips, 'link' => $link)); ?>
<?php else: ?>
<section class="<?= UI_CARD ?> overflow-hidden">
	<?php if ( ! $rows): ?>
		<?= empty_state($f['q'] !== '' || $f['chip'] !== '' ? 'Tidak ada tester yang cocok' : ($tab === 'dipajang' ? 'Belum ada tester dipajang' : 'Belum ada tester ditarik'),
			$tab === 'dipajang' && $f['q'] === '' && $f['chip'] === '' ? 'Tekan "Pajang tester" saat memajang tester baru, lalu cek kondisinya secara berkala.' : '', 'beaker') ?>
	<?php else: ?>
		<ul class="divide-y divide-line-200" data-tester-list>
			<?php foreach ($rows as $t) $this->load->view('pdc/_tester_item', array('t' => $t)); ?>
		</ul>
		<?php $this->load->view('partials/pagination', array('page_no' => $page_no, 'pages' => $pages, 'total' => $total, 'per_page' => $per_page, 'base' => 'pdc/tester')); ?>
	<?php endif; ?>
</section>
<?php endif; ?>

<?php if ($tab === 'dipajang'): ?>
<div class="fixed inset-x-0 bottom-[calc(4rem+env(safe-area-inset-bottom,0px))] z-20 hidden border-t border-ink-900 bg-ink-900 px-4 py-3 text-white md:bottom-0 md:left-24 md:pb-[calc(0.75rem+env(safe-area-inset-bottom,0px))] xl:left-64"
	data-tester-bulk role="region" aria-label="Tester dipilih">
	<div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-3">
		<p class="text-sm font-semibold" aria-live="polite"><span class="tabular" data-tester-bulk-count>0</span> tester dipilih</p>
		<div class="flex flex-wrap gap-2">
			<button type="button" class="inline-flex min-h-11 items-center rounded-md border border-white/40 px-3.5 text-sm font-semibold text-white transition-colors hover:bg-white/10 mouse:lg:min-h-10" data-tester-bulk-check>Tandai sudah dicek</button>
			<button type="button" class="<?= UI_BTN_PRIMARY ?>" data-modal-open="#tester-pull-modal" data-tester-bulk-pull>Tarik <span class="tabular" data-tester-bulk-pull-count>0</span> tester</button>
		</div>
	</div>
</div>
<?php endif; ?>

<?php $this->load->view('pdc/_tester_modals', array('catalog' => $catalog)); ?>
<?= page_script('pdc-tester') ?>
