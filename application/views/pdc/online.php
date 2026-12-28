<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Daftar pembeli Pembeli Online PDC (Pdc_online::index, migrasi 110; revisi UI 26 Des 2026). Variabel: $period, $query (periode),
 * $f (Online_buyer_filter::parse), $sort, $seg_n (jumlah per segmen), $sync, $can_sync, $can_settings (_online_sinkron.php), $total
 * & $rows (semua pembeli yang cocok saringan, satu halaman), $stores, $items, $tree (Online_buyer_model::region_tree), $chips,
 * $can_export, $page_no, $pages, $per_page. Hanya data marketplace: tanpa nomor HP & alamat.
 */
$fq     = Online_buyer_filter::query($f);
$pq     = $per_page === 50 ? array() : array('per' => $per_page);
$sq     = ($sort === 'terakhir' ? array() : array('urut' => $sort)) + $pq;
$url    = function (array $over = array(), array $drop = array(), $urut = NULL) use ($query, $fq, $sq, $pq) {
	$q = array_filter(array_merge(array_diff_key($fq, array_flip($drop)), $over), 'strlen');
	$s = $urut === NULL ? $sq : ($urut === 'terakhir' ? array() : array('urut' => $urut)) + $pq;
	return site_url('pdc/online').'?'.http_build_query($query + $q + $s);
};
$rp     = function ($v) { return $v === '' ? '' : number_format((int) $v, 0, ',', '.'); };
$day    = function ($t) { return tanggal_indo($t, 'short').' '.date('Y', strtotime($t)); };
$ago    = function ($t) {
	$d = (int) round((strtotime(date('Y-m-d')) - strtotime(substr($t, 0, 10))) / 86400);
	return $d < 1 ? 'hari ini' : ($d === 1 ? 'kemarin' : $d.' hari lalu');
};
$chip   = function (array $fields) use ($chips) {
	foreach ($chips as $c) if (array_intersect($c['drop'], $fields)) return $c['label'];
	return NULL;
};
$panel  = 'z-50 space-y-3 rounded-lg border border-line-300 bg-white p-4 text-sm shadow-lg max-sm:fixed max-sm:inset-x-4 max-sm:bottom-4 '
	.'max-sm:max-h-[70vh] max-sm:overflow-y-auto sm:absolute sm:left-0 sm:top-full sm:mt-2 sm:w-80';
// Tombol saringan bertingkap: panel di bawah tombol (layar lebar) atau lembar bawah (HP); app.js menutup yang lain & klik di luar
$pop    = function ($key, $label, array $fields, $body, $prefix = FALSE) use ($chip, $panel) {
	$on = $chip($fields);
	return '<details class="relative" data-pop="'.$key.'"><summary class="inline-flex min-h-11 cursor-pointer list-none items-center gap-2 rounded-md border px-3.5 text-sm mouse:lg:min-h-10 [&::-webkit-details-marker]:hidden '
		.($on ? 'border-accent bg-accent-soft font-semibold text-accent-strong' : 'border-line-500 bg-white font-medium text-ink-900 hover:bg-paper').'">'
		.html_escape($on === NULL ? $label : ($prefix ? $label.': '.$on : $on)).icon('chevron-down', 'h-4 w-4 shrink-0').'</summary>'
		.'<div class="'.$panel.'">'.$body.'</div></details>';
};
$radios = function ($name, array $options, $all) use ($f) {
	$h = '<fieldset><legend class="sr-only">'.$all.'</legend>';
	foreach (array('' => $all) + $options as $k => $v) {
		$h .= '<label class="flex min-h-11 cursor-pointer items-center gap-2 mouse:lg:min-h-8"><input type="radio" name="'.$name.'" value="'.html_escape($k).'"'
			.((string) $k === $f[$name] ? ' checked' : '').' data-autosubmit class="h-4 w-4 border-line-500 text-accent focus:ring-accent">'.html_escape($v).'</label>';
	}
	return $h.'</fieldset>';
};
$apply  = '<button type="submit" class="'.UI_BTN_PRIMARY.' w-full">Terapkan</button>';
$label  = function ($a) { return $a[0]; };
$segments = array('' => array('Semua', 'Semua pembeli Shopee & Tokopedia sejak data Jubelio pertama.'),
	'waktunya' => array('Waktunya belanja lagi', 'Sudah lewat jarak belanja biasanya, belum sampai 2× jarak itu atau '.Online_buyer_model::GONE_DAYS.' hari. Saat yang pas untuk diingatkan.'),
	'ulang' => array('Pelanggan lama', 'Sudah belanja 2× atau lebih.'), 'baru' => array('Baru', 'Baru belanja 1×.'),
	'pertama' => array('Pertama kali di periode ini', 'Pesanan pertamanya jatuh di periode terpilih.'),
	'menghilang' => array('Mulai menghilang', 'Belum belanja lagi lebih dari 2× jarak biasanya dan lebih dari '.Online_buyer_model::GONE_DAYS.' hari (minimal 3 hari belanja).'),
	'reseller' => array('Reseller', 'Ditandai reseller oleh tim PDC, atau kemungkinan reseller (≥ 3 pcs barang yang sama di ≥ 2 pesanan) yang belum diputuskan di profilnya.'));
$badge  = array('Loyal' => 'bg-brand-mint-100 text-brand-mint-800', 'Sering belanja' => 'bg-brand-cream-100 text-brand-cream-800',
	'Mulai kembali' => 'bg-brand-peach-100 text-brand-peach-800', 'Baru' => 'bg-brand-pink-50 text-brand-pink-800',
	'menghilang' => 'bg-amber-100 text-amber-900', 'waktunya' => 'bg-accent-soft text-accent-strong',
	'ya' => 'bg-sky-50 text-sky-800', 'mungkin' => 'border border-dashed border-sky-300 bg-white text-sky-800');
$pill   = function ($text, $key) use ($badge) {
	return '<span class="ml-1 whitespace-nowrap rounded px-1.5 py-0.5 text-xs font-semibold '.$badge[$key].'" data-online-badge="'.html_escape($key).'">'.$text.'</span>';
};
// logo dari tim PDC (revisi UI PR K); berkas TikTok Shop berupa tulisan putih → latar gelap, dipotong ke ikon not di kirinya
$mark   = array('shopee' => array('shopee.svg', 'bg-orange-50', 'h-5 w-5 object-contain'),
	'tokopedia' => array('shoptokopedia.svg', 'bg-ink-900', 'h-5 w-4 object-cover object-left'));
$picked = $f['wil'] === '' ? array() : explode(',', $f['wil']);
$wil    = function ($code, array $n) use (&$wil, $picked) {
	$box  = '<label class="flex min-h-11 min-w-0 flex-1 cursor-pointer items-center gap-2 mouse:lg:min-h-8"><input type="checkbox" name="wil[]" value="'.$code.'"'
		.(in_array($code, $picked, TRUE) ? ' checked' : '').' class="h-4 w-4 shrink-0 rounded border-line-500 text-accent focus:ring-accent">'
		.'<span class="min-w-0 flex-1 truncate">'.html_escape($n['nama']).'</span></label><span class="tabular text-xs text-ink-600">'.angka($n['n']).'</span>';
	$row  = '<div class="flex items-center gap-2 pr-11">'.$box.'</div>';
	if ( ! $n['anak']) return '<li>'.$row.'</li>';
	$open = (bool) array_filter($picked, function ($c) use ($code) { return strpos($c, $code.'.') === 0; });
	// panah = summary tersendiri di ujung baris (kotak centang tidak boleh di dalam summary — elemen interaktif bersarang)
	$h = '<li class="relative">'.$row.'<details'.($open ? ' open' : '').'><summary class="absolute right-0 top-0 inline-grid h-11 w-11 cursor-pointer list-none place-items-center rounded-lg text-ink-500 transition-transform hover:bg-paper mouse:lg:h-8 mouse:lg:w-8 [details[open]>&]:rotate-180 [&::-webkit-details-marker]:hidden"'
		.' aria-label="Kota &amp; kecamatan di '.html_escape($n['nama']).'">'.icon('chevron-down', 'h-4 w-4').'</summary><ul class="ml-6 border-l border-line-200 pl-3">';
	foreach ($n['anak'] as $k => $child) $h .= $wil($k, $child);
	return $h.'</ul></details></li>';
};
$more   = count(array_filter(array($f['barang'], $f['tautan']), 'strlen'));
?>

<?php $this->load->view('pdc/_online_head', array('actions' => $can_export && $rows
	? '<a href="'.site_url('pdc/online/ekspor').'?'.http_build_query($query + $fq + $sq).'" class="'.UI_BTN.'" data-online-export>'.icon('download', 'h-4 w-4').' Ekspor Excel</a>' : '')); ?>

<nav class="mb-2 flex flex-wrap gap-2 text-sm" aria-label="Segmen pembeli" data-online-segments>
	<?php foreach ($segments as $k => $s): $on = $f['pembeli'] === $k; ?>
		<a href="<?= $url(array('pembeli' => $k)) ?>" class="inline-flex min-h-11 items-center gap-2 rounded-full border px-4 font-semibold mouse:lg:min-h-9 <?= $on
			? 'border-accent bg-accent text-white' : 'border-line-300 bg-white text-ink-900 hover:border-accent hover:text-accent-strong' ?>"
			<?= $on ? 'aria-current="true"' : '' ?> data-online-segment="<?= $k ?>"><?= $s[0] ?><?php if (isset($seg_n[$k])): ?>
			<span class="font-medium tabular <?= $on ? 'text-white' : 'text-ink-600' ?>" data-online-segment-n><?= angka($seg_n[$k]) ?></span><?php endif; ?></a>
	<?php endforeach; ?>
</nav>
<?php if ($f['pembeli'] !== ''): ?><p class="mb-2 text-sm text-ink-600" data-online-segment-help><?= $segments[$f['pembeli']][1] ?></p><?php endif; ?>
<?php if ($f['pembeli'] === 'pertama'): ?>
	<div class="mt-4"><?php $this->load->view('partials/period', array('period' => $period, 'base' => 'pdc/online', 'keep' => $fq + $sq)); ?></div>
<?php endif; ?>

<section class="<?= UI_CARD ?> mt-4" aria-labelledby="online-list-title" data-online-list>
	<form method="get" action="<?= site_url('pdc/online') ?>" class="flex flex-wrap items-center gap-2 border-b border-line-200 px-5 py-4" data-online-filter-form>
		<?php foreach ($query + $sq + array_filter(array('pembeli' => $f['pembeli']), 'strlen') as $k => $v): ?><input type="hidden" name="<?= html_escape($k) ?>" value="<?= html_escape($v) ?>"><?php endforeach; ?>
		<label class="relative min-w-0 basis-full sm:basis-80">
			<span class="sr-only">Cari username, nama, ID pembeli, atau no. pesanan</span>
			<span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-ink-500" aria-hidden="true"><?= icon('search', 'h-4 w-4') ?></span>
			<input type="search" name="q" value="<?= html_escape($f['q']) ?>" maxlength="100" placeholder="Username, nama, ID, no. pesanan" class="<?= UI_FILTER ?> pl-9">
		</label>
		<button type="submit" class="sr-only">Cari</button>
		<?= $pop('kanal', 'Platform', array('kanal'), $radios('kanal', Online_buyer_filter::PLATFORMS, 'Semua platform'), TRUE) ?>
		<?= $pop('toko', 'Toko', array('toko'), $radios('toko', array_combine($stores, $stores), 'Semua toko')) ?>
		<?= $pop('daerah', 'Daerah', array('wil'), ($tree
			? '<ul class="max-h-72 overflow-y-auto rounded-md border border-line-300 px-3 py-1 text-ink-900" data-online-wil>'.implode('', array_map($wil, array_keys($tree), $tree)).'</ul>'
			: '<p class="text-ink-600">Belum ada pembeli dengan daerah yang dikenali.</p>')
			.'<p class="'.UI_HELP.'">Centang satu atau beberapa; ketuk panah untuk kota & kecamatan. Angka = jumlah pembeli. Daerah = alamat kirim pesanan terakhir.</p>'.$apply) ?>
		<?= $pop('pesanan', 'Berapa kali belanja', array('pesanan'), $radios('pesanan', array_map($label, Online_buyer_filter::ORDERS), 'Berapa saja')) ?>
		<?= $pop('diam', 'Terakhir belanja', array('diam'), $radios('diam', Online_buyer_filter::IDLE, 'Kapan saja')) ?>
		<?= $pop('total', 'Total belanja', array('min', 'max'), '<div class="grid grid-cols-2 gap-3">'
			.'<label><span class="'.UI_LABEL.'">Min. (Rp)</span><input type="text" inputmode="numeric" name="min" value="'.$rp($f['min']).'" placeholder="mis. 500.000" class="'.UI_FILTER.' mt-1.5 tabular"></label>'
			.'<label><span class="'.UI_LABEL.'">Maks. (Rp)</span><input type="text" inputmode="numeric" name="max" value="'.$rp($f['max']).'" placeholder="tanpa batas" class="'.UI_FILTER.' mt-1.5 tabular"></label>'
			.'</div>'.$apply) ?>
		<details class="relative" data-pop="lain">
			<summary class="inline-flex min-h-11 cursor-pointer list-none items-center gap-1 px-1 text-sm font-semibold text-accent-strong hover:underline mouse:lg:min-h-10 [&::-webkit-details-marker]:hidden">
				<?= icon('plus', 'h-4 w-4') ?> Saring lainnya<?= $more ? ' ('.$more.')' : '' ?></summary>
			<div class="<?= $panel ?>">
				<label class="block"><span class="<?= UI_LABEL ?>">Pernah membeli</span>
					<select name="barang" data-autosubmit class="<?= UI_FILTER ?> mt-1.5"><option value="">Semua barang</option>
						<?php foreach ($items as $k => $v): ?><option value="<?= html_escape($k) ?>" <?= (string) $k === $f['barang'] ? 'selected' : '' ?>><?= html_escape($v) ?></option><?php endforeach; ?>
					</select></label>
				<p class="<?= UI_LABEL ?>">Customer</p>
				<?= $radios('tautan', Online_buyer_filter::LINKS, 'Semua') ?>
			</div>
		</details>
	</form>

	<div class="flex flex-wrap items-center justify-between gap-3 border-b border-line-200 bg-paper px-5 py-3">
		<div class="flex min-w-0 flex-wrap items-center gap-2 text-sm">
			<h2 id="online-list-title" class="mr-1 text-base font-semibold text-ink-900" data-online-count><?= angka($total) ?> pembeli</h2>
			<?php foreach ($chips as $c): ?>
				<span class="inline-flex items-center gap-1 rounded-full border border-accent/30 bg-accent-soft py-0.5 pl-3 pr-0.5 font-medium text-accent-strong" data-online-chip>
					<?= html_escape($c['label']) ?>
					<a href="<?= $url(array(), $c['drop']) ?>" class="inline-grid h-8 w-8 place-items-center rounded-full hover:bg-brand-pink-200" aria-label="Hapus saringan <?= html_escape($c['label']) ?>"><?= icon('x', 'h-4 w-4') ?></a>
				</span>
			<?php endforeach; ?>
			<?php if ($chips): ?><a href="<?= $url(array(), array_diff(array_keys($fq), array('pembeli'))) ?>" class="<?= UI_LINK ?> font-semibold" data-online-reset>Hapus semua saringan</a><?php endif; ?>
		</div>
		<div class="flex min-w-0 max-w-full items-center gap-2">
			<span class="hidden text-sm text-ink-600 sm:inline">Urutkan</span>
			<nav class="<?= UI_TABS ?> max-w-full" aria-label="Urutkan">
				<?php foreach (Pdc_online::SORTS as $k => $text): $on = $sort === $k; ?>
					<a href="<?= $url(array(), array(), $k) ?>" class="<?= $on ? UI_TAB_ACTIVE : UI_TAB ?>" <?= $on ? 'aria-current="true"' : '' ?> data-online-sort="<?= $k ?>"><?= $text ?></a>
				<?php endforeach; ?>
			</nav>
		</div>
	</div>
	<?php if ( ! $rows): ?>
		<?= empty_state('Tidak ada pembeli', $fq ? 'Coba longgarkan saringan atau pilih segmen lain.' : 'Belum ada pesanan online selesai.', 'bag') ?>
	<?php else: ?>
		<div class="<?= UI_TABLE_WRAP ?>">
			<table data-cards class="min-w-full divide-y divide-line-100 text-sm" data-online-rows>
				<thead class="bg-white">
					<tr>
						<th scope="col" data-card="title" class="<?= UI_TH ?>">Pembeli</th>
						<th scope="col" class="<?= UI_TH ?>">Daerah</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Belanja</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Total belanja</th>
						<th scope="col" class="<?= UI_TH ?>">Terakhir belanja</th>
						<th scope="col" class="<?= UI_TH ?>">Jarak biasanya</th>
						<th scope="col" class="<?= UI_TH ?> max-xl:!hidden"><span class="sr-only">Profil</span></th>
					</tr>
				</thead>
				<tbody class="divide-y divide-line-100">
					<?php foreach ($rows as $b): $level = Online_buyer_filter::level((int) $b['jumlah_pesanan']); $name = Online_profile_model::name($b);
						$masked = ! $b['username'] && strpos((string) $b['nama'], '*') !== FALSE; ?>
						<tr class="hover:bg-paper" data-online-row="<?= $b['id'] ?>">
							<td class="<?= UI_TD ?>">
								<div class="flex items-start gap-3">
									<span class="mt-0.5 grid h-7 w-7 shrink-0 place-items-center rounded-md <?= $mark[$b['platform']][1] ?>" aria-hidden="true"
										data-online-logo="<?= $b['platform'] ?>"><img src="<?= base_url('assets/img/kanal/'.$mark[$b['platform']][0]) ?>" alt=""
										class="<?= $mark[$b['platform']][2] ?>"></span>
									<div class="min-w-0">
										<a href="<?= site_url('pdc/online/'.$b['id']) ?>" class="font-semibold text-ink-900 hover:text-accent-strong"><?= html_escape($name) ?></a>
										<span class="sr-only">(<?= Online_buyer_filter::PLATFORMS[$b['platform']] ?>)</span>
										<?= $level !== '' ? $pill($level, $level) : '' ?>
										<?php if ($b['status'] === 'menghilang'): ?><?= $pill('Menghilang', 'menghilang') ?><?php endif; ?>
										<?php if ($b['status'] === 'waktunya'): ?><?= $pill('Waktunya belanja lagi', 'waktunya') ?><?php endif; ?>
										<?php if ($b['tanda_reseller']): ?><?= $pill($b['tanda_reseller'] === 'ya' ? 'Reseller' : 'Reseller?', $b['tanda_reseller']) ?><?php endif; ?>
										<?php if ($b['customer_id']): ?><span class="ml-1 rounded bg-brand-mint-100 px-1.5 py-0.5 text-xs font-semibold text-brand-mint-800" data-online-linked>Tertaut</span><?php endif; ?>
										<p class="text-xs text-ink-600"><?= $masked ? 'Nama disamarkan Tokopedia' : ($b['username'] && $b['nama'] ? html_escape($b['nama']) : '') ?></p>
									</div>
								</div>
							</td>
							<td class="<?= UI_TD ?>">
								<?php if ($b['kota'] || $b['kecamatan']): ?>
									<p class="text-ink-900"><?= html_escape($b['kecamatan'] ?: $b['kota']) ?></p>
									<p class="text-xs <?= $b['kabupaten_kode'] ? 'text-ink-600' : 'text-amber-800' ?>"><?= $b['kecamatan'] ? html_escape($b['kota']) : '' ?><?=
										$b['kabupaten_kode'] ? '' : ($b['kecamatan'] && $b['kota'] ? ' · ' : '').'<span title="Nama wilayah tidak dikenali di daftar wilayah" data-online-raw>belum dikenali</span>' ?></p>
								<?php else: ?><span class="text-ink-500">—</span><?php endif; ?>
							</td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right font-medium tabular text-ink-900" data-online-orders><?= angka($b['jumlah_pesanan']) ?>×</td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right font-semibold tabular text-ink-900" data-online-total><?= rupiah($b['total_belanja']) ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap tabular text-ink-900"><?php if ($b['pesanan_terakhir']): ?><?= $day($b['pesanan_terakhir']) ?>
								<p class="text-xs text-ink-600" data-online-ago><?= $ago($b['pesanan_terakhir']) ?></p><?php else: ?>—<?php endif; ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap" data-online-gap><?php if ($b['jarak'] !== NULL): ?>
								<span class="text-ink-900">tiap <?= angka($b['jarak']) ?> hari</span>
								<?php if ((int) $b['hari'] === 2): ?><p class="text-xs text-ink-600">baru 1 jarak</p><?php endif; ?>
								<?php else: ?><span class="text-ink-500">—</span><?php endif; ?></td>
							<td class="<?= UI_TD ?> w-10 text-right max-xl:!hidden"><a href="<?= site_url('pdc/online/'.$b['id']) ?>" class="inline-grid h-8 w-8 place-items-center rounded-md text-ink-500 hover:bg-line-100 hover:text-ink-900"
								tabindex="-1" aria-hidden="true"><?= icon('chevron-right', 'h-4 w-4') ?></a></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php $this->load->view('partials/pagination', array('page_no' => $page_no, 'pages' => $pages, 'per_page' => $per_page,
			'total' => $total, 'base' => 'pdc/online', 'per_options' => Pdc_online::PER_PAGE)); ?>
	<?php endif; ?>
</section>
<p class="mt-3 text-xs text-ink-600">
	Daftar berisi semua pembeli yang cocok saringan sejak data Jubelio pertama (tidak terbatas periode; periode hanya untuk segmen Pertama kali
	&amp; kolom ekspor). Belanja &amp; total belanja = seumur pembeli (nilai barang setelah diskon, tanpa ongkir). Lencana: Baru 1× · Mulai
	kembali 2–4× · Sering belanja 5–19× · Loyal 20×+; <em>Reseller?</em> = kemungkinan reseller yang belum diputuskan. <em>Jarak biasanya</em> =
	rata-rata jarak antarhari belanja; dengan 2 hari belanja baru ada 1 jarak. Nomor HP &amp; alamat tidak disimpan; ekspor untuk promo di
	dalam aplikasi marketplace.
</p>
