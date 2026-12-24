<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Analitik transaksi PDC (Pdc_analitik::transaksi). Variabel: $period, $query (periode), $f (Pdc_order_filter::parse), $list
 * (transaksi | pelanggan), $sum & $prev (Pdc_order_analytics_model::summary periode ini & lalu, filter sama), $all (periode ini tanpa
 * filter; NULL bila tidak ada filter), $heatmap, $buckets, $rows (satu halaman), $items & $people (pilihan filter), $chips,
 * $can_export, $can_followup (pdc.serve: tombol follow up hasil filter, migrasi 099), $page_no, $pages, $per_page.
 */
$fq     = Pdc_order_filter::query($f);
$lq     = $list === 'pelanggan' ? array('lihat' => 'pelanggan') : array();
$url    = function (array $over = array(), array $drop = array(), $lihat = NULL) use ($query, $fq, $lq) {
	$q = array_filter(array_merge(array_diff_key($fq, array_flip($drop)), $over), 'strlen');   // hapus dulu, lalu tambah
	$l = $lihat === NULL ? $lq : ($lihat === 'pelanggan' ? array('lihat' => 'pelanggan') : array());
	return site_url('pdc/analitik/transaksi').'?'.http_build_query($query + $q + $l);
};
$pct    = function ($a, $b) { return $b > 0 ? str_replace('.', ',', (string) round($a * 100 / $b, 1)).'%' : '—'; };
$rp     = function ($v) { return $v === '' ? '' : number_format((int) $v, 0, ',', '.'); };
$avg_qty = $sum['transaksi'] ? str_replace('.', ',', (string) round($sum['qty'] / $sum['transaksi'], 1)) : '0';
$quick  = array(array('Belanja ≥ Rp200 rb', array('min' => '200000'), array('max')), array('≥ 3 barang', array('qty' => '3'), array()),
	array('Pelanggan baru', array('pembeli' => 'baru'), array()), array('Pembeli umum', array('pembeli' => 'umum'), array()));
$level  = function ($n) use ($heatmap) {
	if ( ! $n) return 'bg-line-100 text-ink-500';
	$r = $n / max(1, $heatmap['max']);
	if ($r > 0.75) return 'bg-accent font-semibold text-white hover:bg-accent-strong';
	if ($r > 0.5) return 'bg-brand-pink-400 font-semibold text-ink-900 hover:bg-brand-pink-500';
	return ($r > 0.25 ? 'bg-brand-pink-200' : 'bg-brand-pink-100').' text-ink-900 hover:bg-brand-pink-300';
};
$select = function ($name, $label, array $options, $all = 'Semua') use ($f) {
	$h = '<label class="block text-sm"><span class="'.UI_LABEL.'">'.$label.'</span><select name="'.$name.'" class="'.UI_FILTER.' mt-1.5">'
		.'<option value="">'.$all.'</option>';
	foreach ($options as $k => $v) $h .= '<option value="'.html_escape($k).'"'.((string) $k === $f[$name] ? ' selected' : '').'>'.html_escape($v).'</option>';
	return $h.'</select></label>';
};
$hours  = array();
for ($h = 0; $h < 24; $h++) $hours[$h] = sprintf('%02d.00', $h);
?>

<?= page_header('Analitik', 'Transaksi kasir Primaderma Center yang bisa disaring: nominal, jumlah barang, barang, penjual, data pelanggan, serta hari & jam.') ?>

<?php $this->load->view('pdc/_analitik_tabs', array('tab' => 'transaksi', 'query' => $query)); ?>

<?php $this->load->view('partials/period', array('period' => $period, 'base' => 'pdc/analitik/transaksi', 'keep' => $fq + $lq)); ?>

<details class="<?= UI_CARD ?> group mb-4" <?= $fq ? '' : 'open' ?> data-pdc-an-filter>
	<summary class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-3 px-5 py-3 [&::-webkit-details-marker]:hidden">
		<span class="inline-flex items-center gap-2 text-base font-semibold text-ink-900"><?= icon('filter', 'h-5 w-5 text-ink-500') ?> Filter transaksi
			<?php if ($fq): ?><span class="rounded-full bg-accent-soft px-2 py-0.5 text-xs font-semibold text-accent-strong" data-pdc-an-filter-count><?= count($chips) ?> aktif</span><?php endif; ?></span>
		<?= icon('chevron-down', 'h-5 w-5 text-ink-500 transition-transform group-open:rotate-180') ?>
	</summary>
	<form method="get" action="<?= site_url('pdc/analitik/transaksi') ?>" class="border-t border-line-200 px-5 pb-5 pt-4" data-pdc-an-filter-form>
		<?php foreach ($query + $lq as $k => $v): ?><input type="hidden" name="<?= html_escape($k) ?>" value="<?= html_escape($v) ?>"><?php endforeach; ?>
		<div class="grid gap-x-6 gap-y-5 lg:grid-cols-3">
			<fieldset class="space-y-3">
				<legend class="mb-3 text-xs font-semibold uppercase tracking-wide text-ink-600">Transaksi</legend>
				<div class="grid grid-cols-2 gap-3">
					<label class="text-sm"><span class="<?= UI_LABEL ?>">Belanja minimal (Rp)</span>
						<input type="text" inputmode="numeric" name="min" value="<?= $rp($f['min']) ?>" placeholder="mis. 200.000" class="<?= UI_FILTER ?> mt-1.5 tabular"></label>
					<label class="text-sm"><span class="<?= UI_LABEL ?>">Belanja maksimal (Rp)</span>
						<input type="text" inputmode="numeric" name="max" value="<?= $rp($f['max']) ?>" placeholder="tanpa batas" class="<?= UI_FILTER ?> mt-1.5 tabular"></label>
				</div>
				<label class="block text-sm"><span class="<?= UI_LABEL ?>">Jumlah barang minimal (pcs)</span>
					<input type="number" min="1" max="<?= Pdc_order_filter::QTY_MAX ?>" name="qty" value="<?= html_escape($f['qty']) ?>" placeholder="mis. 3" class="<?= UI_FILTER ?> mt-1.5 tabular"></label>
				<?= $select('barang', 'Berisi barang', $items, 'Semua barang') ?>
				<?= $select('penjual', 'Penjual', $people, 'Semua penjual') ?>
			</fieldset>
			<fieldset class="space-y-3">
				<legend class="mb-3 text-xs font-semibold uppercase tracking-wide text-ink-600">Pelanggan</legend>
				<?= $select('pembeli', 'Pembeli', Pdc_order_filter::BUYERS, 'Semua pembeli') ?>
				<div class="grid grid-cols-2 gap-3">
					<?= $select('gender', 'Gender', Pdc_order_filter::GENDERS) ?>
					<?= $select('usia', 'Usia', array_map(function ($a) { return $a[0]; }, Pdc_order_filter::AGES)) ?>
				</div>
				<?= $select('segmen', 'Segmen saat ini', array_map(function ($s) { return $s[0]; }, Rfm_segment::SEGMENTS), 'Semua segmen') ?>
			</fieldset>
			<fieldset class="space-y-3">
				<legend class="mb-3 text-xs font-semibold uppercase tracking-wide text-ink-600">Waktu</legend>
				<?= $select('hari', 'Hari', Pdc_order_filter::DAYS, 'Semua hari') ?>
				<div class="grid grid-cols-2 gap-3">
					<?= $select('jam_dari', 'Dari jam', array_slice($hours, 1, NULL, TRUE), '00.00') ?>
					<?= $select('jam_sampai', 'Sampai jam', array_map(function ($h) { return substr($h, 0, 2).'.59'; }, array_slice($hours, 0, 23, TRUE)), '23.59') ?>
				</div>
				<p class="<?= UI_HELP ?>">Gender, usia, segmen, dan pelanggan baru/lama hanya berlaku untuk pembeli yang punya nomor.</p>
			</fieldset>
		</div>
		<div class="mt-5 flex flex-wrap gap-2 border-t border-line-200 pt-4">
			<button type="submit" class="<?= UI_BTN_PRIMARY ?>"><?= icon('filter', 'h-4 w-4') ?> Terapkan filter</button>
			<?php if ($fq): ?><a href="<?= $url(array(), array_keys($fq)) ?>" class="<?= UI_BTN ?>" data-pdc-an-reset>Hapus semua filter</a><?php endif; ?>
		</div>
	</form>
</details>

<div class="mb-6 flex flex-wrap items-center gap-2 text-sm" data-pdc-an-chips>
	<?php foreach ($chips as $c): ?>
		<span class="inline-flex items-center gap-1 rounded-full border border-accent/30 bg-accent-soft py-1 pl-3 pr-1 font-medium text-accent-strong" data-pdc-an-chip>
			<?= html_escape($c['label']) ?>
			<a href="<?= $url(array(), $c['drop']) ?>" class="inline-grid h-8 w-8 place-items-center rounded-full hover:bg-brand-pink-200" aria-label="Hapus filter <?= html_escape($c['label']) ?>"><?= icon('x', 'h-4 w-4') ?></a>
		</span>
	<?php endforeach; ?>
	<?php $shown = 0; foreach ($quick as $qk): if (array_intersect_assoc($qk[1], $fq) === $qk[1]) continue; $shown++; ?>
		<?php if ($shown === 1): ?><span class="text-ink-600"><?= $chips ? 'Tambah:' : 'Contoh cepat:' ?></span><?php endif; ?>
		<a href="<?= $url($qk[1], $qk[2]) ?>" class="inline-flex min-h-11 items-center gap-1 rounded-full border border-line-300 bg-white px-3 font-medium text-ink-700 hover:border-accent hover:text-accent-strong mouse:lg:min-h-8" data-pdc-an-quick><?= icon('plus', 'h-3.5 w-3.5') ?> <?= $qk[0] ?></a>
	<?php endforeach; ?>
</div>

<section class="mb-6 grid grid-cols-2 gap-4 xl:grid-cols-4" aria-label="Ringkasan transaksi tersaring">
	<?= stat_tile('Transaksi', angka($sum['transaksi']), array('attr' => 'data-pdc-an-kpi="transaksi"', 'sub' => array_filter(array(
		trend_persen($sum['transaksi'], $prev['transaksi'], 'kata'),
		$all ? '<span data-pdc-an-share>'.$pct($sum['transaksi'], $all['transaksi']).'</span> dari '.angka($all['transaksi']).' transaksi' : '')))) ?>
	<?= stat_tile('Omzet', rupiah_singkat($sum['omzet']), array('attr' => 'data-pdc-an-kpi="omzet"', 'size' => 'whitespace-nowrap text-2xl',
		'value_attr' => 'title="'.rupiah($sum['omzet']).'"', 'sub' => array_filter(array(trend_persen($sum['omzet'], $prev['omzet'], 'kata'),
		$all ? $pct($sum['omzet'], $all['omzet']).' dari omzet periode ini' : '')))) ?>
	<?= stat_tile('Rata-rata per transaksi', rupiah_singkat($sum['rata']), array('attr' => 'data-pdc-an-kpi="rata"', 'size' => 'whitespace-nowrap text-2xl',
		'value_attr' => 'title="'.rupiah($sum['rata']).'"', 'sub' => array(trend_persen($sum['rata'], $prev['rata'], 'kata'), $avg_qty.' pcs per transaksi'))) ?>
	<?= stat_tile('Pelanggan', angka($sum['pelanggan']), array('attr' => 'data-pdc-an-kpi="pelanggan"',
		'sub' => array('yang punya nomor', $sum['umum'] ? '+ '.angka($sum['umum']).' transaksi tanpa nomor' : ''))) ?>
</section>

<div class="mb-6 grid gap-6 lg:grid-cols-5">
	<section class="<?= UI_CARD ?> min-w-0 lg:col-span-3" aria-labelledby="pdc-an-heat-title">
		<div class="border-b border-line-200 px-5 py-4">
			<h2 id="pdc-an-heat-title" class="text-base font-semibold text-ink-900">Hari &amp; jam ramai</h2>
			<p class="text-sm text-ink-600">Jumlah transaksi per jam. Pilih kotak untuk menyaring hari &amp; jam itu.</p>
		</div>
		<?php if ( ! $sum['transaksi']): ?>
			<?= empty_state('Belum ada transaksi', 'Tidak ada transaksi yang cocok dengan filter di periode ini.', 'clock') ?>
		<?php else: ?>
		<div class="scrollbar-thin overflow-x-auto px-4 pb-4 pt-3" tabindex="0" role="region" aria-label="Peta transaksi per hari dan jam">
			<table class="w-full min-w-[30rem] table-fixed border-separate border-spacing-1 text-xs mouse:lg:min-w-0" data-pdc-an-heatmap="<?= $heatmap['max'] ?>">
				<caption class="sr-only">Jumlah transaksi per hari (baris) dan jam (kolom)</caption>
				<thead>
					<tr>
						<th scope="col" class="w-10"><span class="sr-only">Hari</span></th>
						<?php foreach ($heatmap['hours'] as $h): ?><th scope="col" class="px-0.5 pb-1 text-center font-medium tabular text-ink-600"><?= sprintf('%02d', $h) ?></th><?php endforeach; ?>
					</tr>
				</thead>
				<tbody>
					<?php foreach (Pdc_order_filter::DAYS as $d => $day): ?>
						<tr>
							<th scope="row" class="pr-2 text-left font-medium text-ink-700"><abbr title="<?= $day ?>" class="no-underline"><?= mb_substr($day, 0, 3) ?></abbr></th>
							<?php foreach ($heatmap['hours'] as $h): $n = isset($heatmap['cells'][$d][$h]) ? $heatmap['cells'][$d][$h] : 0;
								$aria = $day.' '.Pdc_order_filter::hours_label((string) $h, (string) $h).': '.$n.' transaksi'; ?>
								<td class="p-0">
									<?php if ($n): ?>
										<a href="<?= $url(array('hari' => (string) $d, 'jam_dari' => (string) $h, 'jam_sampai' => (string) $h)) ?>"
											class="grid h-11 w-full place-items-center rounded tabular transition-colors mouse:lg:h-9 <?= $level($n) ?>"
											aria-label="<?= $aria ?>" title="<?= $aria ?>" data-pdc-an-heat="<?= $d.'-'.$h ?>"><?= $n ?></a>
									<?php else: ?>
										<span class="block h-11 w-full rounded mouse:lg:h-9 <?= $level(0) ?>" title="<?= $aria ?>"><span class="sr-only"><?= $aria ?></span></span>
									<?php endif; ?>
								</td>
							<?php endforeach; ?>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<p class="mt-3 flex items-center gap-2 text-xs text-ink-600" aria-hidden="true">Sepi
				<span class="h-3 w-5 rounded-sm bg-brand-pink-100"></span><span class="h-3 w-5 rounded-sm bg-brand-pink-200"></span>
				<span class="h-3 w-5 rounded-sm bg-brand-pink-400"></span><span class="h-3 w-5 rounded-sm bg-accent"></span> Ramai
				<span class="ml-2">· tertinggi <?= angka($heatmap['max']) ?> transaksi per jam</span></p>
		</div>
		<?php endif; ?>
	</section>

	<section class="<?= UI_CARD ?> lg:col-span-2" aria-labelledby="pdc-an-bucket-title">
		<div class="border-b border-line-200 px-5 py-4">
			<h2 id="pdc-an-bucket-title" class="text-base font-semibold text-ink-900">Sebaran nominal</h2>
			<p class="text-sm text-ink-600">Banyaknya transaksi & omzet per besar belanja. Pilih baris untuk menyaringnya.</p>
		</div>
		<ul class="divide-y divide-line-100" data-pdc-an-buckets>
			<?php $top = max(1, max(array_column($buckets, 'transaksi'))); foreach ($buckets as $i => $b): ?>
				<li>
					<a href="<?= $url(array('min' => $b['min'], 'max' => $b['max']), array('min', 'max')) ?>" class="block px-5 py-2.5 hover:bg-paper" data-pdc-an-bucket="<?= $i ?>">
						<span class="flex items-baseline justify-between gap-3 text-sm">
							<span class="font-medium text-ink-900"><?= $b['label'] ?></span>
							<span class="tabular text-ink-700"><span class="font-semibold text-ink-900" data-pdc-an-bucket-n><?= angka($b['transaksi']) ?></span> transaksi · <?= $pct($b['transaksi'], $sum['transaksi']) ?>
								<span class="text-ink-600">· <?= rupiah_singkat($b['omzet']) ?></span></span>
						</span>
						<span class="mt-1.5 block h-2 overflow-hidden rounded-full bg-line-100" aria-hidden="true">
							<span class="block h-full rounded-full bg-viz-series" style="width: <?= round($b['transaksi'] * 100 / $top, 1) ?>%"></span></span>
					</a>
				</li>
			<?php endforeach; ?>
		</ul>
	</section>
</div>

<section class="<?= UI_CARD ?>" aria-labelledby="pdc-an-list-title" data-pdc-an-list="<?= $list ?>">
	<div class="flex flex-wrap items-center justify-between gap-3 border-b border-line-200 px-5 py-4">
		<h2 id="pdc-an-list-title" class="sr-only">Hasil filter</h2>
		<nav class="<?= UI_TABS ?>" aria-label="Tampilkan daftar">
			<?php foreach (Pdc_analitik::LISTS as $k => $label): $on = $list === $k; $n = $k === 'pelanggan' ? $sum['pelanggan'] : $sum['transaksi']; ?>
				<a href="<?= $url(array(), array(), $k) ?>" class="<?= $on ? UI_TAB_ACTIVE : UI_TAB ?>" <?= $on ? 'aria-current="true"' : '' ?> data-pdc-an-list-tab="<?= $k ?>">
					<?= $label ?> <span class="rounded bg-line-100 px-1.5 text-xs font-medium tabular text-ink-700"><?= angka($n) ?></span></a>
			<?php endforeach; ?>
		</nav>
		<div class="flex flex-wrap gap-2">
			<?php if ($can_followup && $sum['pelanggan']): ?>
				<a href="<?= site_url('pdc/analitik/follow-up').'?'.http_build_query($query + $fq) ?>" class="<?= UI_BTN_ACCENT_OUTLINE ?>" data-pdc-an-followup>
					<?= icon('send', 'h-4 w-4') ?> Follow up <?= angka($sum['pelanggan']) ?> pelanggan</a>
			<?php endif; ?>
			<?php if ($can_export && $rows): ?>
				<a href="<?= site_url('pdc/analitik/ekspor').'?'.http_build_query($query + $fq + $lq) ?>" class="<?= UI_BTN ?>" data-pdc-an-export>
					<?= icon('download', 'h-4 w-4') ?> Ekspor Excel</a>
			<?php endif; ?>
		</div>
	</div>
	<?php if ( ! $rows): ?>
		<?= empty_state($list === 'pelanggan' ? 'Tidak ada pelanggan' : 'Tidak ada transaksi', $fq ? 'Coba longgarkan filter atau pilih periode lain.' : 'Tidak ada transaksi kasir Primaderma Center di periode ini.', $list === 'pelanggan' ? 'users' : 'chart') ?>
	<?php elseif ($list === 'transaksi'): ?>
		<?php $this->load->view('pdc/_penjualan_orders', array('orders' => $rows)); ?>
	<?php else: ?>
		<div class="<?= UI_TABLE_WRAP ?>">
			<table data-cards class="min-w-full divide-y divide-line-100 text-sm" data-pdc-an-customers>
				<thead class="bg-paper">
					<tr>
						<th scope="col" data-card="title" class="<?= UI_TH ?>">Pelanggan</th>
						<th scope="col" class="<?= UI_TH ?>">Segmen</th>
						<th scope="col" class="<?= UI_TH ?>">Gender · usia</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Transaksi</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Belanja</th>
						<th scope="col" class="<?= UI_TH ?>">Terakhir</th>
						<th scope="col" class="<?= UI_TH ?>">WhatsApp</th>
					</tr>
				</thead>
				<tbody class="divide-y divide-line-100">
					<?php foreach ($rows as $c): $new = $c['pertama'] >= $period['dari'].' 00:00:00'; ?>
						<tr class="hover:bg-paper" data-pdc-an-customer="<?= $c['id'] ?>">
							<td class="<?= UI_TD ?> whitespace-nowrap">
								<a href="<?= site_url('customer/lihat/'.$c['id']) ?>" class="font-medium text-ink-900 hover:text-accent-strong"><?= html_escape($c['nama_customer']) ?></a>
								<?php if ($new): ?><span class="ml-1 rounded bg-brand-mint-100 px-1.5 py-0.5 text-xs font-semibold text-brand-mint-800">Belanja pertama</span><?php endif; ?>
								<p class="text-xs text-ink-600"><span class="font-mono tabular"><?= html_escape($c['kode']) ?></span> · <?= format_hp($c['no_hp']) ?></p>
							</td>
							<td class="<?= UI_TD ?>"><?= status_badge(Rfm_segment::label($c['segmen'])) ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-ink-700"><?= $c['gender'] ? html_escape($c['gender']) : '<span class="text-ink-500">—</span>' ?>
								· <?= $c['usia'] !== NULL ? (int) $c['usia'].' th' : '<span class="text-ink-500">—</span>' ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700" data-pdc-an-customer-tx><?= angka($c['transaksi']) ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right font-semibold tabular text-ink-900" title="<?= rupiah($c['belanja']) ?>" data-pdc-an-customer-total><?= rupiah($c['belanja']) ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap tabular text-ink-700"><?= tanggal_indo($c['terakhir'], 'short') ?> <?= date('Y', strtotime($c['terakhir'])) ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-xs">
								<?php if ($c['jangan_hubungi_pada']): ?>
									<span class="inline-flex items-center gap-1 font-semibold text-brand-pink-800"><?= icon('x-circle', 'h-4 w-4') ?> Jangan dihubungi</span>
								<?php elseif ($c['wa_setuju_pada']): ?>
									<span class="inline-flex items-center gap-1 font-medium text-brand-mint-800"><?= icon('chat', 'h-4 w-4') ?> Setuju WA</span>
								<?php else: ?>
									<span class="text-ink-500">—</span>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php endif; ?>
	<?php if ($rows): ?>
		<?php $this->load->view('partials/pagination', array('page_no' => $page_no, 'pages' => $pages, 'per_page' => $per_page,
			'total' => $list === 'pelanggan' ? $sum['pelanggan'] : $sum['transaksi'], 'base' => 'pdc/analitik/transaksi')); ?>
	<?php endif; ?>
	<p class="border-t border-line-200 px-5 py-3 text-xs text-ink-600">
		<em>Pelanggan baru</em> = belanja pertamanya di Primaderma Center jatuh di periode ini; <em>lama</em> = sudah pernah belanja sebelumnya.
		Segmen = segmen pelanggan hari ini (sama dengan daftar Pembeli PDC); usia dihitung dari tanggal lahir.
		Angka di daftar pelanggan hanya dari transaksi yang cocok dengan filter.
	</p>
</section>
