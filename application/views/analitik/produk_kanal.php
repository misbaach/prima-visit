<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Tab Produk Analitik gabungan (PR 6, Analitik_laporan::produk): semua barang di kanal terpilih digabung per kode barang — terjual,
 * porsi per kanal (warna Sales_channel::COLORS, panjang relatif terhadap barang teratas), perubahan dari periode pembanding. Rincian
 * per kanal sesuai izin ($detail): Retail /analitik/produk/<id>, Primaderma Center /pdc/analitik/barang?b=<kunci>, Online
 * tab Siklus & paket (/pdc/analitik/laporan/siklus/produk?kode=<kode>). Variabel: _kanal_kepala + $items (halaman ini), $total, $f (cari, urut), $page_no, $pages,
 * $per_page
 */
$chs   = $kanal['channels'];
$keep  = $query + ($kanal['pick'] === Sales_channel::ALL ? array() : array('kanal' => $kanal['pick']));
$sort  = function ($u) use ($base, $keep, $f) {
	return site_url($base).'?'.http_build_query($keep + array_filter(array('cari' => $f['cari'], 'urut' => $u), 'strlen'));
};
$qty   = function ($v) { return angka(round($v, 2)); };
$top   = $items ? max(1, max(array_column($items, 'qty'))) : 1;
$links = function (array $it) use ($detail, $query) {
	$out = array();
	if ($detail['retail'] && $it['id'] && ! empty($it['per']['retail'])) $out['Retail'] = site_url('analitik/produk/'.$it['id']).'?'
		.http_build_query($query);
	if ($detail['pdc'] && ! empty($it['per']['pdc'])) $out['Primaderma Center'] = site_url('pdc/analitik/barang').'?'
		.http_build_query(array('b' => $it['k']) + $query);
	$online = ! empty($it['per']['shopee']) || ! empty($it['per']['tokopedia']);
	if ($detail['online'] && $online && $it['k'][0] !== '#') $out['Online'] = site_url('pdc/analitik/laporan/siklus/produk').'?'
		.http_build_query(array('kode' => $it['k']));
	return $out;
};
$more  = array_filter(array(
	'Produk Retail' => $detail['retail'] && in_array('retail', $chs, TRUE) ? site_url('analitik').'?'.http_build_query($query) : NULL,
	'Produk Primaderma Center' => $detail['pdc'] && in_array('pdc', $chs, TRUE) ? site_url('pdc/analitik').'?'.http_build_query($query) : NULL,
	'Siklus & paket Online' => $detail['online'] && array_intersect(array('shopee', 'tokopedia'), $chs)
		? site_url('pdc/analitik/laporan/siklus') : NULL));
?>
<?php $this->load->view('analitik/_kanal_kepala', array('tab' => 'produk')); ?>

<section class="<?= UI_CARD ?> mb-6 min-w-0" aria-labelledby="ap-title" data-ap-card>
	<div class="flex flex-wrap items-end justify-between gap-3 border-b border-line-200 px-5 py-4">
		<div class="min-w-0">
			<h2 id="ap-title" class="text-base font-semibold text-ink-900">Semua produk <span class="font-normal text-ink-600" data-ap-total><?= angka($total) ?></span></h2>
			<p class="text-sm text-ink-600">Barang terjual per kanal · dibanding periode sebelumnya</p>
		</div>
		<form method="get" action="<?= site_url($base) ?>" class="flex flex-wrap items-center gap-2" role="search" data-ap-search>
			<?php foreach ($keep + array_filter(array('urut' => $f['urut']), 'strlen') as $k => $v): ?>
				<input type="hidden" name="<?= html_escape($k) ?>" value="<?= html_escape($v) ?>">
			<?php endforeach; ?>
			<label class="sr-only" for="ap-cari">Cari produk</label>
			<input id="ap-cari" type="search" name="cari" value="<?= html_escape($f['cari']) ?>" placeholder="Cari nama / kode…" class="<?= UI_CONTROL ?> w-56">
			<nav class="<?= UI_TABS ?>" aria-label="Urutkan">
				<?php foreach (Sales_channel_model::ITEM_SORTS as $k => $label): $on = $f['urut'] === $k; ?>
					<a href="<?= $sort($k) ?>" class="<?= $on ? UI_TAB_ACTIVE : UI_TAB ?>" <?= $on ? 'aria-current="true"' : '' ?> data-ap-sort="<?= $k ?: 'terlaris' ?>"><?= $label ?></a>
				<?php endforeach; ?>
			</nav>
		</form>
	</div>
	<?php if ( ! $items): ?>
		<?= empty_state($f['cari'] !== '' ? 'Produk tidak ditemukan' : 'Belum ada barang terjual',
			$f['cari'] !== '' ? 'Coba kata lain atau hapus pencarian.' : 'Tidak ada penjualan di kanal terpilih pada periode ini.', 'cube') ?>
	<?php else: ?>
		<ol class="divide-y divide-line-100">
			<?php foreach ($items as $i => $it): $see = $links($it); ?>
				<li class="flex gap-3 px-5 py-3" data-ap-item="<?= html_escape($it['k']) ?>">
					<span class="w-7 shrink-0 text-sm tabular text-ink-600"><?= ($page_no - 1) * $per_page + $i + 1 ?></span>
					<div class="min-w-0 flex-1">
						<div class="flex items-baseline justify-between gap-3">
							<p class="min-w-0 truncate font-medium text-ink-900" title="<?= html_escape($it['nama']) ?>"><?= html_escape(nama_ringkas($it['nama'])) ?></p>
							<span class="flex shrink-0 items-baseline gap-2">
								<span class="font-semibold tabular text-ink-900" data-ap-qty><?= $qty($it['qty']) ?></span>
								<span data-ap-trend><?= trend_persen($it['qty'], $it['prev'], 'chip') ?></span>
							</span>
						</div>
						<span class="mt-2 flex h-2 gap-0.5 overflow-hidden rounded-full" style="width: <?= round($it['qty'] * 100 / $top, 1) ?>%"
							aria-hidden="true"><?php foreach ($it['per'] as $c => $n): if ($n <= 0) continue; ?>
							<span class="<?= Sales_channel::COLORS[$c] ?>" style="flex: <?= $n ?> 1 0%" title="<?= Sales_channel::label($c).' '.$qty($n) ?>"></span><?php endforeach; ?></span>
						<p class="mt-1 flex flex-wrap gap-x-3 gap-y-1 text-xs text-ink-600">
							<?php if (count($chs) > 1): ?>
								<span data-ap-per><?= implode(' · ', array_map(function ($c, $n) use ($qty) { return Sales_channel::label($c).' '.$qty($n); },
									array_keys($it['per']), $it['per'])) ?></span>
							<?php endif; ?>
							<?php if ($see): ?>
								<span class="print:hidden">Rincian:
									<?php foreach ($see as $label => $href): ?>
										<a href="<?= $href ?>" class="font-medium text-accent-strong hover:underline" data-ap-detail="<?= html_escape($label) ?>"><?= $label ?></a>
									<?php endforeach; ?></span>
							<?php endif; ?>
						</p>
					</div>
				</li>
			<?php endforeach; ?>
		</ol>
		<?php $this->load->view('partials/pagination', array('page_no' => $page_no, 'pages' => $pages, 'total' => $total, 'per_page' => $per_page,
			'base' => $base)); ?>
		<?php if (count($chs) > 1): ?>
			<p class="flex flex-wrap gap-x-4 gap-y-1 border-t border-line-200 px-5 py-3 text-xs text-ink-600">
				<?php foreach ($chs as $c): ?><span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm <?= Sales_channel::COLORS[$c] ?>"
					aria-hidden="true"></span><?= Sales_channel::label($c) ?></span><?php endforeach; ?>
			</p>
		<?php endif; ?>
	<?php endif; ?>
</section>

<?php if ($more): ?>
	<p class="text-sm text-ink-600 print:hidden" data-ap-more>Analisis produk per kanal (melambat, sering dibeli bersama, ekspor Excel):
		<?= implode(' · ', array_map(function ($label, $href) {
			return '<a href="'.$href.'" class="font-medium text-accent-strong hover:underline">'.$label.'</a>'; }, array_keys($more), $more)) ?></p>
<?php endif; ?>
