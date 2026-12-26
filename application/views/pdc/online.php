<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Pembeli Online PDC (Pdc_online::index, migrasi 110). Variabel: $period, $query (periode), $f (Online_buyer_filter::parse), $sort,
 * $sync, $can_sync, $can_settings (_online_sinkron.php), $sum & $prev (Online_buyer_model::summary periode ini & lalu, saringan sama),
 * $total & $rows (semua pembeli yang cocok saringan, satu halaman), $stores, $items, $tree (Online_buyer_model::region_tree), $chips,
 * $can_export, $page_no, $pages, $per_page. Hanya data marketplace: tanpa nomor HP & alamat.
 */
$fq     = Online_buyer_filter::query($f);
$sq     = $sort === 'terakhir' ? array() : array('urut' => $sort);
$url    = function (array $over = array(), array $drop = array(), $urut = NULL) use ($query, $fq, $sq) {
	$q = array_filter(array_merge(array_diff_key($fq, array_flip($drop)), $over), 'strlen');
	$s = $urut === NULL ? $sq : ($urut === 'terakhir' ? array() : array('urut' => $urut));
	return site_url('pdc/online').'?'.http_build_query($query + $q + $s);
};
$pct    = function ($a, $b) { return $b > 0 ? str_replace('.', ',', (string) round($a * 100 / $b, 1)).'%' : '—'; };
$rp     = function ($v) { return $v === '' ? '' : number_format((int) $v, 0, ',', '.'); };
$day    = function ($t) { return tanggal_indo($t, 'short').' '.date('Y', strtotime($t)); };
$select = function ($name, $label, array $options, $all = 'Semua') use ($f) {
	$h = '<label class="block text-sm"><span class="'.UI_LABEL.'">'.$label.'</span><select name="'.$name.'" class="'.UI_FILTER.' mt-1.5">'
		.'<option value="">'.$all.'</option>';
	foreach ($options as $k => $v) $h .= '<option value="'.html_escape($k).'"'.((string) $k === $f[$name] ? ' selected' : '').'>'.html_escape($v).'</option>';
	return $h.'</select></label>';
};
$label  = function ($a) { return $a[0]; };
$segments = array('' => array('Semua', 'Semua pembeli Shopee & Tokopedia sejak data Jubelio pertama.'),
	'waktunya' => array('Waktunya belanja lagi', 'Sudah lewat jarak belanja biasanya, belum sampai 2×. Saat yang pas untuk diingatkan.'),
	'ulang' => array('Pelanggan lama', 'Sudah belanja 2× atau lebih.'), 'baru' => array('Baru', 'Baru belanja 1×.'),
	'pertama' => array('Pertama kali di periode ini', 'Pesanan pertamanya jatuh di periode terpilih.'),
	'menghilang' => array('Mulai menghilang', 'Belum belanja lagi lebih dari 2× jarak biasanya (minimal 3 hari belanja).'),
	'reseller' => array('Reseller', 'Ditandai reseller oleh tim PDC, atau kemungkinan reseller (≥ 3 pcs barang yang sama di ≥ 2 pesanan) yang belum diputuskan di profilnya.'));
$badge  = array('Loyal' => 'bg-brand-mint-100 text-brand-mint-800', 'Sering belanja' => 'bg-brand-cream-100 text-brand-cream-800',
	'Mulai kembali' => 'bg-brand-peach-100 text-brand-peach-800', 'Baru' => 'bg-brand-pink-50 text-brand-pink-800',
	'menghilang' => 'bg-amber-100 text-amber-900', 'waktunya' => 'bg-accent-soft text-accent-strong',
	'ya' => 'bg-sky-50 text-sky-800', 'mungkin' => 'border border-dashed border-sky-300 bg-white text-sky-800');
$pill   = function ($text, $key) use ($badge) {
	return '<span class="ml-1 whitespace-nowrap rounded px-1.5 py-0.5 text-xs font-semibold '.$badge[$key].'" data-online-badge="'.html_escape($key).'">'.$text.'</span>';
};
$picked = $f['wil'] === '' ? array() : explode(',', $f['wil']);
$wil    = function ($code, array $n) use (&$wil, $picked) {
	$box  = '<label class="flex min-h-11 min-w-0 flex-1 cursor-pointer items-center gap-2 mouse:lg:min-h-8"><input type="checkbox" name="wil[]" value="'.$code.'"'
		.(in_array($code, $picked, TRUE) ? ' checked' : '').' class="h-4 w-4 shrink-0 rounded border-line-500 text-accent focus:ring-accent">'
		.'<span class="min-w-0 flex-1 truncate">'.html_escape($n['nama']).'</span></label><span class="tabular text-xs text-ink-600">'.angka($n['n']).'</span>';
	if ( ! $n['anak']) return '<li class="flex items-center gap-2 pr-11">'.$box.'</li>';
	$open = (bool) array_filter($picked, function ($c) use ($code) { return strpos($c, $code.'.') === 0; });
	$h = '<li><details'.($open ? ' open' : '').'><summary class="flex cursor-pointer list-none items-center gap-2 [&::-webkit-details-marker]:hidden">'
		.$box.'<span class="inline-grid h-11 w-11 shrink-0 place-items-center rounded-lg text-ink-500 transition-transform hover:bg-paper mouse:lg:h-8 mouse:lg:w-8 [details[open]>summary>&]:rotate-180" aria-hidden="true">'
		.icon('chevron-down', 'h-4 w-4').'</span></summary><ul class="ml-6 border-l border-line-200 pl-3">';
	foreach ($n['anak'] as $k => $child) $h .= $wil($k, $child);
	return $h.'</ul></details></li>';
};
?>

<?= page_header('Pembeli Online', 'Pembeli Shopee & Tokopedia dari Jubelio: siapa, dari mana, seberapa sering belanja. Nomor HP & alamat tidak disimpan.',
	$this->load->view('pdc/_online_sinkron', array(), TRUE)) ?>

<?php $this->load->view('pdc/_online_tabs', array('current' => 'daftar')); ?>

<?php $this->load->view('partials/period', array('period' => $period, 'base' => 'pdc/online', 'keep' => $fq + $sq)); ?>

<section class="mb-6 grid grid-cols-2 gap-4 xl:grid-cols-4" aria-label="Ringkasan pembeli online di periode ini">
	<?= stat_tile('Pembeli', angka($sum['pembeli']), array('attr' => 'data-online-kpi="pembeli"',
		'sub' => array(trend_persen($sum['pembeli'], $prev['pembeli'], 'kata'), angka($sum['baru']).' pembeli baru'))) ?>
	<?= stat_tile('Pembeli ulang', $pct($sum['ulang'], $sum['pembeli']), array('attr' => 'data-online-kpi="ulang"',
		'sub' => array(angka($sum['ulang']).' pembeli dengan ≥ 2 pesanan', 'periode lalu '.$pct($prev['ulang'], $prev['pembeli'])))) ?>
	<?= stat_tile('Pesanan', angka($sum['pesanan']), array('attr' => 'data-online-kpi="pesanan"',
		'sub' => array(trend_persen($sum['pesanan'], $prev['pesanan'], 'kata')))) ?>
	<?= stat_tile('Omzet', rupiah_singkat($sum['omzet']), array('attr' => 'data-online-kpi="omzet"', 'size' => 'whitespace-nowrap text-2xl',
		'value_attr' => 'title="'.rupiah($sum['omzet']).'"', 'sub' => array(trend_persen($sum['omzet'], $prev['omzet'], 'kata'),
		'rata-rata '.rupiah_singkat($sum['rata']).' per pesanan'))) ?>
</section>

<nav class="mb-2 flex flex-wrap gap-2 text-sm" aria-label="Segmen pembeli" data-online-segments>
	<?php foreach ($segments as $k => $s): $on = $f['pembeli'] === $k; ?>
		<a href="<?= $url(array('pembeli' => $k)) ?>" class="inline-flex min-h-11 items-center rounded-full border px-4 font-medium mouse:lg:min-h-9 <?= $on
			? 'border-accent bg-accent text-white' : 'border-line-300 bg-white text-ink-700 hover:border-accent hover:text-accent-strong' ?>"
			<?= $on ? 'aria-current="true"' : '' ?> data-online-segment="<?= $k ?>"><?= $s[0] ?></a>
	<?php endforeach; ?>
</nav>
<p class="mb-4 text-sm text-ink-600" data-online-segment-help><?= $segments[$f['pembeli']][1] ?></p>

<details class="<?= UI_CARD ?> group mb-4" <?= array_diff_key($fq, array('pembeli' => 1)) ? '' : 'open' ?> data-online-filter>
	<summary class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-3 px-5 py-3 [&::-webkit-details-marker]:hidden">
		<span class="inline-flex items-center gap-2 text-base font-semibold text-ink-900"><?= icon('filter', 'h-5 w-5 text-ink-500') ?> Saring pembeli
			<?php if ($chips): ?><span class="rounded-full bg-accent-soft px-2 py-0.5 text-xs font-semibold text-accent-strong" data-online-filter-count><?= count($chips) ?> aktif</span><?php endif; ?></span>
		<?= icon('chevron-down', 'h-5 w-5 text-ink-500 transition-transform group-open:rotate-180') ?>
	</summary>
	<form method="get" action="<?= site_url('pdc/online') ?>" class="border-t border-line-200 px-5 pb-5 pt-4" data-online-filter-form>
		<?php foreach ($query + $sq + array_filter(array('pembeli' => $f['pembeli']), 'strlen') as $k => $v): ?><input type="hidden" name="<?= html_escape($k) ?>" value="<?= html_escape($v) ?>"><?php endforeach; ?>
		<div class="grid gap-x-6 gap-y-5 lg:grid-cols-3">
			<fieldset class="space-y-3">
				<legend class="mb-3 text-xs font-semibold uppercase tracking-wide text-ink-600">Pesanan</legend>
				<label class="block text-sm"><span class="<?= UI_LABEL ?>">Cari username, nama, ID pembeli, atau no. pesanan</span>
					<input type="search" name="q" value="<?= html_escape($f['q']) ?>" maxlength="100" class="<?= UI_FILTER ?> mt-1.5"></label>
				<div class="grid grid-cols-2 gap-3">
					<?= $select('kanal', 'Platform', Online_buyer_filter::PLATFORMS) ?>
					<?= $select('toko', 'Toko', array_combine($stores, $stores), 'Semua toko') ?>
				</div>
				<?= $select('barang', 'Pernah membeli', $items, 'Semua barang') ?>
			</fieldset>
			<fieldset class="min-w-0 space-y-3" data-online-wil>
				<legend class="mb-3 text-xs font-semibold uppercase tracking-wide text-ink-600">Daerah</legend>
				<?php if ($tree): ?>
					<ul class="max-h-80 overflow-y-auto rounded-xl border border-line-300 px-3 py-1 text-sm text-ink-900"><?php foreach ($tree as $k => $n) echo $wil($k, $n); ?></ul>
				<?php else: ?><p class="text-sm text-ink-600">Belum ada pembeli dengan daerah yang dikenali.</p><?php endif; ?>
				<p class="<?= UI_HELP ?>">Centang satu atau beberapa daerah; ketuk panah untuk melihat kota & kecamatan. Angka = jumlah pembeli.
					Daerah = alamat kirim pesanan terakhir; yang namanya tidak dikenali tidak ikut.</p>
			</fieldset>
			<fieldset class="space-y-3">
				<legend class="mb-3 text-xs font-semibold uppercase tracking-wide text-ink-600">Pembeli</legend>
				<div class="grid grid-cols-2 gap-3">
					<?= $select('pesanan', 'Berapa kali belanja', array_map($label, Online_buyer_filter::ORDERS)) ?>
					<?= $select('diam', 'Terakhir belanja', array_map(function ($v) { return str_replace('Tidak belanja lagi ', '', $v); }, Online_buyer_filter::IDLE), 'Kapan saja') ?>
				</div>
				<div class="grid grid-cols-2 gap-3">
					<label class="text-sm"><span class="<?= UI_LABEL ?>">Total belanja min. (Rp)</span>
						<input type="text" inputmode="numeric" name="min" value="<?= $rp($f['min']) ?>" placeholder="mis. 500.000" class="<?= UI_FILTER ?> mt-1.5 tabular"></label>
					<label class="text-sm"><span class="<?= UI_LABEL ?>">Total belanja maks. (Rp)</span>
						<input type="text" inputmode="numeric" name="max" value="<?= $rp($f['max']) ?>" placeholder="tanpa batas" class="<?= UI_FILTER ?> mt-1.5 tabular"></label>
				</div>
				<?= $select('tautan', 'Customer', Online_buyer_filter::LINKS) ?>
			</fieldset>
		</div>
		<div class="mt-5 flex flex-wrap gap-2 border-t border-line-200 pt-4">
			<button type="submit" class="<?= UI_BTN_PRIMARY ?>"><?= icon('filter', 'h-4 w-4') ?> Terapkan saringan</button>
			<?php if ($chips): ?><a href="<?= $url(array(), array_diff(array_keys($fq), array('pembeli'))) ?>" class="<?= UI_BTN ?>" data-online-reset>Hapus semua saringan</a><?php endif; ?>
		</div>
	</form>
</details>

<?php if ($chips): ?>
	<div class="mb-6 flex flex-wrap items-center gap-2 text-sm" data-online-chips>
		<?php foreach ($chips as $c): ?>
			<span class="inline-flex items-center gap-1 rounded-full border border-accent/30 bg-accent-soft py-1 pl-3 pr-1 font-medium text-accent-strong" data-online-chip>
				<?= html_escape($c['label']) ?>
				<a href="<?= $url(array(), $c['drop']) ?>" class="inline-grid h-8 w-8 place-items-center rounded-full hover:bg-brand-pink-200" aria-label="Hapus saringan <?= html_escape($c['label']) ?>"><?= icon('x', 'h-4 w-4') ?></a>
			</span>
		<?php endforeach; ?>
	</div>
<?php endif; ?>

<section class="<?= UI_CARD ?>" aria-labelledby="online-list-title" data-online-list>
	<div class="flex flex-wrap items-center justify-between gap-3 border-b border-line-200 px-5 py-4">
		<h2 id="online-list-title" class="text-base font-semibold text-ink-900" data-online-count><?= angka($total) ?> pembeli</h2>
		<div class="flex min-w-0 max-w-full flex-wrap items-center gap-2">
			<nav class="<?= UI_TABS ?> max-w-full" aria-label="Urutkan">
				<?php foreach (Pdc_online::SORTS as $k => $text): $on = $sort === $k; ?>
					<a href="<?= $url(array(), array(), $k) ?>" class="<?= $on ? UI_TAB_ACTIVE : UI_TAB ?>" <?= $on ? 'aria-current="true"' : '' ?> data-online-sort="<?= $k ?>"><?= $text ?></a>
				<?php endforeach; ?>
			</nav>
			<?php if ($can_export && $rows): ?>
				<a href="<?= site_url('pdc/online/ekspor').'?'.http_build_query($query + $fq + $sq) ?>" class="<?= UI_BTN ?>" data-online-export>
					<?= icon('download', 'h-4 w-4') ?> Ekspor Excel</a>
			<?php endif; ?>
		</div>
	</div>
	<?php if ( ! $rows): ?>
		<?= empty_state('Tidak ada pembeli', $fq ? 'Coba longgarkan saringan atau pilih segmen lain.' : 'Belum ada pesanan online selesai.', 'bag') ?>
	<?php else: ?>
		<div class="<?= UI_TABLE_WRAP ?>">
			<table data-cards class="min-w-full divide-y divide-line-100 text-sm" data-online-rows>
				<thead class="bg-paper">
					<tr>
						<th scope="col" data-card="title" class="<?= UI_TH ?>">Pembeli</th>
						<th scope="col" class="<?= UI_TH ?>">Daerah</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Belanja</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Total belanja</th>
						<th scope="col" class="<?= UI_TH ?>">Terakhir belanja</th>
					</tr>
				</thead>
				<tbody class="divide-y divide-line-100">
					<?php foreach ($rows as $b): $level = Online_buyer_filter::level((int) $b['jumlah_pesanan']); ?>
						<tr class="hover:bg-paper" data-online-row="<?= $b['id'] ?>">
							<td class="<?= UI_TD ?>">
								<a href="<?= site_url('pdc/online/'.$b['id']) ?>" class="font-medium text-ink-900 hover:text-accent-strong"><?= html_escape(Online_profile_model::name($b)) ?></a>
								<?= $level !== '' ? $pill($level, $level) : '' ?>
								<?php if ($b['status'] === 'menghilang'): ?><?= $pill('Menghilang', 'menghilang') ?><?php endif; ?>
								<?php if ($b['status'] === 'waktunya'): ?><?= $pill('Waktunya belanja lagi', 'waktunya') ?><?php endif; ?>
								<?php if ($b['tanda_reseller']): ?><?= $pill($b['tanda_reseller'] === 'ya' ? 'Reseller' : 'Reseller?', $b['tanda_reseller']) ?><?php endif; ?>
								<?php if ($b['customer_id']): ?><span class="ml-1 rounded bg-brand-mint-100 px-1.5 py-0.5 text-xs font-semibold text-brand-mint-800" data-online-linked>Tertaut</span><?php endif; ?>
								<p class="text-xs text-ink-600"><?= Online_buyer_filter::PLATFORMS[$b['platform']] ?><?= $b['username'] && $b['nama'] ? ' · '.html_escape($b['nama']) : '' ?></p>
							</td>
							<td class="<?= UI_TD ?> text-ink-700">
								<?php if ($b['kota'] || $b['kecamatan']): ?>
									<?= html_escape(trim((string) $b['kecamatan'].($b['kecamatan'] && $b['kota'] ? ', ' : '').(string) $b['kota'])) ?>
									<?php if ( ! $b['kabupaten_kode']): ?><span class="text-xs text-ink-500" title="Nama wilayah tidak dikenali di daftar wilayah">(teks asli)</span><?php endif; ?>
								<?php else: ?><span class="text-ink-500">—</span><?php endif; ?>
							</td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700" data-online-orders><?= angka($b['jumlah_pesanan']) ?>×</td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right font-semibold tabular text-ink-900" data-online-total><?= rupiah($b['total_belanja']) ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap tabular text-ink-700"><?= $b['pesanan_terakhir'] ? $day($b['pesanan_terakhir']) : '—' ?>
								<?php if ($b['jarak'] !== NULL): ?><p class="text-xs text-ink-600" data-online-gap>biasanya tiap <?= angka($b['jarak']) ?> hari</p><?php endif; ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php $this->load->view('partials/pagination', array('page_no' => $page_no, 'pages' => $pages, 'per_page' => $per_page,
			'total' => $total, 'base' => 'pdc/online')); ?>
	<?php endif; ?>
	<p class="border-t border-line-200 px-5 py-3 text-xs text-ink-600">
		Daftar memuat semua pembeli yang cocok saringan, tidak terbatas periode; kartu ringkasan di atas = pesanan di periode terpilih. Belanja &
		total belanja = seumur pembeli (nilai barang setelah diskon, tanpa ongkir). Lencana: Baru 1×, Mulai kembali 2–4×, Sering belanja 5–19×,
		Loyal 20× ke atas; <em>Reseller?</em> = kemungkinan reseller yang belum diputuskan. <em>Biasanya tiap N hari</em> = rata-rata jarak
		antarhari belanja. Ekspor untuk promo di dalam aplikasi marketplace.
	</p>
</section>
