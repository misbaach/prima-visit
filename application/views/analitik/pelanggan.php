<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Analitik pelanggan & retensi Retail (Analitik::pelanggan, tahap D). Variabel: $period, $f, $query, $c (Retail_customer_filter),
 * $ringkasan & $ringkasan_lalu, $kohort & $kohort_total, $tren, $profil, $multi, $cari & $cari_total, $produk_opsi, $data_awal
 * (Retail_customer_analytics_model::report), $cities, $retailers, $stores (saringan), $can_campaign, $can_customer.
 */
$M      = 'Retail_customer_analytics_model';
$few    = $M::FEW;
$s      = $ringkasan;
$cq     = Retail_customer_filter::query($c);
$start  = $data_awal ? substr($data_awal, 0, 7) : '';
$month  = function ($ym) { return tanggal_indo($ym.'-01', 'bulan'); };
$heat   = function ($rate) {
	if ($rate === NULL) return 'text-ink-500';
	if ($rate >= 60) return 'bg-brand-mint-400 font-semibold text-ink-900';
	if ($rate >= 40) return 'bg-brand-mint-300 font-semibold text-ink-900';
	if ($rate >= 20) return 'bg-brand-mint-200 text-ink-900';
	return ($rate > 0 ? 'bg-brand-mint-100' : 'bg-line-100').' text-ink-900';
};
$rate_cell = function (array $r, $n) use ($heat, $few) {
	$rate = $r['rate_'.$n];
	$tip  = $rate === NULL ? 'belum waktunya' : angka($r['kembali_'.$n]).' dari '.angka($r['layak_'.$n]).' customer datang lagi, '
		.angka($r['beli_'.$n]).' membeli';
	return '<td class="px-2 py-1.5 text-center"><span class="block rounded-md px-2 py-1.5 tabular '.$heat($rate).'" title="'.$tip.'" data-an-rate="'.$n.'">'
		.($rate === NULL ? '—' : $rate.'%<span class="block text-xs font-normal" data-an-buy-rate="'.$n.'">beli '.$r['beli_rate_'.$n].'%</span>')
		.((int) $r['layak_'.$n] > 0 && (int) $r['layak_'.$n] < $few ? '<span class="block text-[11px] font-normal" data-an-few>data sedikit</span>' : '')
		.'</span></td>';
};
$head   = function ($id, $title, $desc) {
	return '<div class="border-b border-line-200 px-5 py-4"><h2 id="'.$id.'" class="text-base font-semibold text-ink-900">'.$title.'</h2>'
		.'<p class="text-sm text-ink-600">'.$desc.'</p></div>';
};
$peak   = max(1, max(array_column($tren, 'datang') ?: array(0)));
$share  = $s['dilayani'] ? (int) round($s['kembali'] * 100 / $s['dilayani']) : 0;
$select = function ($name, $label, array $options, $value, $all) {
	$h = '<label class="block text-sm"><span class="'.UI_LABEL.'">'.$label.'</span><select name="'.$name.'" class="'.UI_FILTER.' mt-1.5" data-an-find="'.$name.'">'
		.'<option value="">'.$all.'</option>';
	foreach ($options as $k => $v) $h .= '<option value="'.html_escape($k).'"'.((string) $k === (string) $value ? ' selected' : '').'>'.html_escape($v).'</option>';
	return $h.'</select></label>';
};
$hidden = Sales_period::query($period) + Retail_area_filter::query($f);
?>

<?= page_header('Analitik', 'Customer yang datang kembali, tumbuhnya customer baru dan loyal, siapa pembeli tiap produk, dan customer yang perlu diajak kembali.') ?>

<?php $this->load->view('analitik/_tabs', array('tab' => 'pelanggan', 'query' => $query)); ?>

<?php $this->load->view('analitik/_saring', array('base' => 'analitik/pelanggan', 'keep' => $cq)); ?>

<section class="mb-6 grid grid-cols-2 gap-4 xl:grid-cols-4" aria-label="Ringkasan pelanggan">
	<?= stat_tile('Customer dilayani', angka($s['dilayani']), array('attr' => 'data-an-kpi="dilayani"',
		'sub' => array(trend_persen($s['dilayani'], $ringkasan_lalu['dilayani'], 'kata'), $s['rata_hari'] === NULL ? 'belum ada kunjungan'
			: str_replace('.', ',', (string) $s['rata_hari']).' hari datang per customer'))) ?>
	<?= stat_tile('Customer baru', angka($s['baru']), array('attr' => 'data-an-kpi="baru"',
		'sub' => array(trend_persen($s['baru'], $ringkasan_lalu['baru'], 'kata'), 'kunjungan pertama di Retail'))) ?>
	<?= stat_tile('Customer kembali', angka($s['kembali']), array('attr' => 'data-an-kpi="kembali"',
		'sub' => array($share.'% dari customer dilayani', 'sudah pernah datang sebelumnya'))) ?>
	<?= stat_tile('Datang lagi ≤ 60 hari', $kohort_total['rate_60'] === NULL ? '—' : $kohort_total['rate_60'].'%', array('attr' => 'data-an-kpi="rate"',
		'sub' => array('dari '.angka($kohort_total['layak_60']).' customer baru dalam '.$M::MONTHS.' bulan', $kohort_total['beli_rate_60'] === NULL ? 'yang sudah lewat 60 hari'
			: $kohort_total['beli_rate_60'].'% membeli lagi'))) ?>
</section>

<section class="<?= UI_CARD ?> mb-6" aria-labelledby="an-cohort-title" data-an-cohorts>
	<?= $head('an-cohort-title', 'Datang lagi per bulan pertama', 'Customer dikelompokkan menurut bulan kunjungan pertamanya di Retail (toko dalam saringan). Kolom ≤ 30/60/90 hari = persentase yang datang lagi ke toko Retail mana pun; di bawahnya yang juga membeli.') ?>
	<?php if ( ! $kohort): ?>
		<?= empty_state('Belum ada customer baru', 'Tidak ada customer dengan kunjungan pertama dalam '.$M::MONTHS.' bulan sampai akhir periode ini.', 'users') ?>
	<?php else: ?>
		<div class="<?= UI_TABLE_WRAP ?>" tabindex="0" role="region" aria-label="Tabel datang lagi per bulan pertama">
			<table class="w-full min-w-[36rem] text-sm">
				<thead class="bg-paper">
					<tr>
						<th scope="col" class="<?= UI_TH ?>">Bulan pertama</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Customer baru</th>
						<?php foreach ($M::WINDOWS as $n): ?><th scope="col" class="<?= UI_TH ?> text-center">≤ <?= $n ?> hari</th><?php endforeach; ?>
					</tr>
				</thead>
				<tbody class="divide-y divide-line-100">
					<?php foreach ($kohort as $k): ?>
						<tr data-an-cohort="<?= $k['bulan'] ?>">
							<th scope="row" class="<?= UI_TD ?> min-w-[9rem] text-left font-medium text-ink-900"><?= $month($k['bulan']) ?>
								<?php if ($k['bulan'] === $start): ?><span class="block text-xs font-normal text-ink-600" data-an-start>awal data — ada customer lama</span><?php endif; ?></th>
							<td class="<?= UI_TD ?> text-right tabular text-ink-700" data-an-cell="baru"><?= angka($k['baru']) ?></td>
							<?php foreach ($M::WINDOWS as $n) echo $rate_cell($k, $n); ?>
						</tr>
					<?php endforeach; ?>
				</tbody>
				<tfoot class="border-t-2 border-line-200 bg-paper">
					<tr data-an-cohort-total>
						<th scope="row" class="<?= UI_TD ?> text-left font-semibold text-ink-900"><?= $M::MONTHS ?> bulan</th>
						<td class="<?= UI_TD ?> text-right font-semibold tabular text-ink-900"><?= angka($kohort_total['baru']) ?></td>
						<?php foreach ($M::WINDOWS as $n) echo $rate_cell($kohort_total, $n); ?>
					</tr>
				</tfoot>
			</table>
		</div>
		<p class="border-t border-line-200 px-5 py-3 text-xs text-ink-600">"—" = jendela hari itu belum lewat untuk customer bulan tersebut, jadi belum dihitung.</p>
	<?php endif; ?>
</section>

<div class="mb-6 grid grid-cols-1 items-start gap-6 xl:grid-cols-2">
	<section class="<?= UI_CARD ?>" aria-labelledby="an-trend-title" data-an-trend>
		<?= $head('an-trend-title', 'Baru, kembali & loyal per bulan', 'Customer yang datang tiap bulan: <em>baru</em> = kunjungan pertama bulan itu, <em>loyal</em> = sudah datang ≥ '.$M::LOYAL.' hari, <em>kembali</em> = sisanya.') ?>
		<ul class="space-y-2 px-5 py-4 text-sm">
			<?php foreach ($tren as $t): ?>
				<li class="grid grid-cols-[5.5rem_1fr_3rem] items-center gap-3" data-an-trend-month="<?= $t['bulan'] ?>">
					<span class="text-ink-700"><?= mb_substr(tanggal_indo($t['bulan'].'-01', 'bulan'), 0, 3).' '.substr($t['bulan'], 0, 4) ?></span>
					<span class="flex h-5 overflow-hidden rounded bg-line-100" title="<?= angka($t['baru']) ?> baru · <?= angka($t['kembali']) ?> kembali · <?= angka($t['loyal']) ?> loyal">
						<?php foreach (array('baru' => 'bg-brand-pink-300', 'kembali' => 'bg-brand-mint-300', 'loyal' => 'bg-accent') as $k => $tone): if ( ! $t[$k]) continue; ?>
							<span class="<?= $tone ?>" style="width: <?= round($t[$k] * 100 / $peak, 2) ?>%" data-an-trend-part="<?= $k ?>"></span>
						<?php endforeach; ?>
					</span>
					<span class="text-right font-medium tabular text-ink-900"><?= angka($t['datang']) ?></span>
				</li>
			<?php endforeach; ?>
		</ul>
		<p class="flex flex-wrap items-center gap-3 border-t border-line-200 px-5 py-3 text-xs text-ink-600" aria-hidden="true">
			<span><span class="mr-1 inline-block h-3 w-4 rounded-sm bg-brand-pink-300 align-middle"></span>Baru</span>
			<span><span class="mr-1 inline-block h-3 w-4 rounded-sm bg-brand-mint-300 align-middle"></span>Kembali</span>
			<span><span class="mr-1 inline-block h-3 w-4 rounded-sm bg-accent align-middle"></span>Loyal</span></p>
	</section>

	<section class="<?= UI_CARD ?>" aria-labelledby="an-multi-title" data-an-multi="<?= $multi['multi'] ?>">
		<?= $head('an-multi-title', 'Belanja di lebih dari satu toko', angka($multi['multi']).' dari '.angka($multi['pembeli']).' pembeli periode ini pernah membeli di ≥ 2 toko Retail (sepanjang riwayat).') ?>
		<?php if ( ! $multi['multi']): ?><p class="px-5 py-4 text-sm text-ink-600">Belum ada pembeli yang membeli di lebih dari satu toko.</p><?php else: ?>
			<h3 class="px-5 pt-4 text-sm font-semibold text-ink-900">Pasangan toko yang paling sering berbagi customer</h3>
			<ul class="divide-y divide-line-100 px-5 text-sm">
				<?php foreach ($multi['pasangan'] as $pr): ?>
					<li class="flex items-center justify-between gap-3 py-2" data-an-pair><span class="min-w-0 text-ink-900"><?= html_escape($pr['a']) ?> <span class="text-ink-500">&amp;</span> <?= html_escape($pr['b']) ?></span>
						<span class="shrink-0 tabular text-ink-700"><?= angka($pr['n']) ?> customer</span></li>
				<?php endforeach; ?>
			</ul>
			<h3 class="border-t border-line-200 px-5 pt-4 text-sm font-semibold text-ink-900">Customer</h3>
			<ul class="divide-y divide-line-100 px-5 pb-2 text-sm">
				<?php foreach ($multi['daftar'] as $r): ?>
					<li class="py-2" data-an-multi-customer="<?= (int) $r['id'] ?>">
						<?= $can_customer ? '<a href="'.site_url('customer/lihat/'.(int) $r['id']).'" class="font-medium text-ink-900 underline-offset-2 hover:underline">'.html_escape($r['nama']).'</a>'
							: '<span class="font-medium text-ink-900">'.html_escape($r['nama']).'</span>' ?>
						<span class="block text-xs text-ink-600"><?= angka($r['toko']) ?> toko · <?= html_escape($r['nama_toko']) ?></span></li>
				<?php endforeach; ?>
			</ul>
			<?php if ($multi['multi'] > count($multi['daftar'])): ?><p class="border-t border-line-200 px-5 py-3 text-sm text-ink-600">dan <?= angka($multi['multi'] - count($multi['daftar'])) ?> customer lainnya.</p><?php endif; ?>
		<?php endif; ?>
	</section>
</div>

<section class="mb-6" aria-labelledby="an-profile-title" data-an-profile>
	<h2 id="an-profile-title" class="mb-1 text-base font-semibold text-ink-900">Profil pembeli &amp; produk pilihannya</h2>
	<p class="mb-4 text-sm text-ink-600">Pembeli periode ini per kelompok, dan <?= $M::PICKS ?> produk yang paling banyak dibeli kelompok itu (persen dari pembeli kelompok).</p>
	<div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-2">
		<?php foreach ($M::DIMENSIONS as $dim => $label): ?>
			<div class="<?= UI_CARD ?>" data-an-dim="<?= $dim ?>">
				<h3 class="border-b border-line-200 px-5 py-3 text-sm font-semibold text-ink-900"><?= $label ?></h3>
				<?php if ( ! $profil[$dim]): ?><p class="px-5 py-4 text-sm text-ink-600">Belum ada pembeli di periode ini.</p><?php endif; ?>
				<ul class="divide-y divide-line-100">
					<?php foreach ($profil[$dim] as $g): ?>
						<li class="px-5 py-3 text-sm" data-an-group="<?= html_escape($g['label']) ?>">
							<p class="flex justify-between gap-3"><span class="font-medium text-ink-900"><?= html_escape($g['label']) ?></span>
								<span class="tabular text-ink-700"><?= angka($g['pembeli']) ?> pembeli<?= $g['pembeli'] < $few ? ' · <span data-an-few>data sedikit</span>' : '' ?></span></p>
							<ol class="mt-1 space-y-0.5 text-xs text-ink-600">
								<?php foreach ($g['produk'] as $i => $pp): ?>
									<li class="flex justify-between gap-3"><span class="min-w-0 truncate"><?= $i + 1 ?>. <?= html_escape(nama_ringkas($pp['nama'])) ?></span>
										<span class="shrink-0 tabular"><?= $pp['persen'] ?>%</span></li>
								<?php endforeach; ?>
							</ol>
						</li>
					<?php endforeach; ?>
				</ul>
			</div>
		<?php endforeach; ?>
	</div>
</section>

<section class="<?= UI_CARD ?> mb-6 scroll-mt-24" id="an-cari" aria-labelledby="an-find-title" data-an-finder="<?= $cari_total ?>">
	<?= $head('an-find-title', 'Ajak kembali', 'Cari customer yang datang di periode & saringan ini, lalu buatkan follow up WhatsApp ke BA yang terakhir melayaninya.') ?>
	<form method="get" action="<?= site_url('analitik/pelanggan') ?>#an-cari" class="grid grid-cols-1 gap-4 border-b border-line-200 px-5 py-4 sm:grid-cols-2 xl:grid-cols-4" data-an-find-form>
		<?php foreach ($hidden as $k => $v): ?><input type="hidden" name="<?= html_escape($k) ?>" value="<?= html_escape($v) ?>"><?php endforeach; ?>
		<?= $select('produk', 'Membeli produk (di periode)', array_map('nama_ringkas', $produk_opsi), $c['produk'] ?: '', 'Produk apa saja') ?>
		<?= $select('absen', 'Tidak datang lagi', array_combine(Retail_customer_filter::ABSENT, array_map(function ($n) { return '≥ '.$n.' hari'; }, Retail_customer_filter::ABSENT)), $c['absen'] ?: '', 'Tidak disaring') ?>
		<?= $select('gender', 'Gender', array_combine(Customer_model::GENDERS, Customer_model::GENDERS), $c['gender'], 'Semua') ?>
		<?= $select('usia', 'Kelompok usia', array_combine(array_keys($M::AGES), array_keys($M::AGES)), $c['usia'], 'Semua') ?>
		<?= $select('kulit', 'Tipe kulit', array_combine(Customer_model::SKIN_TYPES, Customer_model::SKIN_TYPES), $c['kulit'], 'Semua') ?>
		<label class="flex min-h-11 items-center gap-2 self-end text-sm text-ink-900"><input type="checkbox" name="sekali" value="1" <?= $c['sekali'] ? 'checked' : '' ?> class="h-5 w-5 rounded border-line-300 text-accent" data-an-find="sekali"> Baru sekali datang</label>
		<div class="flex flex-wrap items-end gap-2 sm:col-span-2">
			<button type="submit" class="<?= UI_BTN ?>"><?= icon('search', 'h-4 w-4') ?> Cari customer</button>
			<?php if ($cq): ?><a href="<?= site_url('analitik/pelanggan').'?'.http_build_query($hidden) ?>#an-cari" class="<?= UI_BTN_TEXT ?>" data-an-find-clear>Hapus saringan customer</a><?php endif; ?>
		</div>
	</form>
	<div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
		<p class="text-sm text-ink-700"><span class="text-2xl font-semibold tabular text-ink-900" data-an-find-count><?= angka($cari_total) ?></span> customer cocok</p>
		<?php if ($can_campaign && $cari_total): ?>
			<a href="<?= site_url('analitik/follow-up/buat').'?'.http_build_query($hidden + $cq) ?>" class="<?= UI_BTN_PRIMARY ?>" data-an-campaign><?= icon('chat', 'h-4 w-4') ?> Buat follow up</a>
		<?php endif; ?>
	</div>
	<?php if ( ! $cari): ?>
		<?= empty_state('Tidak ada customer', 'Tidak ada customer yang cocok dengan saringan ini di periode ini.', 'users') ?>
	<?php else: ?>
		<div class="<?= UI_TABLE_WRAP ?>" tabindex="0" role="region" aria-label="Customer yang cocok">
			<table data-cards class="min-w-full divide-y divide-line-100 text-sm" data-an-find-table>
				<thead class="bg-paper">
					<tr>
						<th scope="col" data-card="title" class="<?= UI_TH ?>">Customer</th>
						<th scope="col" class="<?= UI_TH ?>">Terakhir datang</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Hari datang</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Belanja periode ini</th>
					</tr>
				</thead>
				<tbody class="divide-y divide-line-100">
					<?php foreach ($cari as $r): ?>
						<tr data-an-find-row="<?= (int) $r['id'] ?>">
							<td class="<?= UI_TD ?> min-w-48"><?= $can_customer ? '<a href="'.site_url('customer/lihat/'.(int) $r['id']).'" class="font-medium text-ink-900 underline-offset-2 hover:underline">'.html_escape($r['nama_customer']).'</a>'
								: '<span class="font-medium text-ink-900">'.html_escape($r['nama_customer']).'</span>' ?>
								<?php if ($r['jangan_hubungi_pada']): ?><span class="block text-xs text-brand-pink-800" data-an-dnc>meminta tidak dihubungi</span><?php endif; ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-ink-700"><?= tanggal_indo($r['terakhir'], 'short') ?> <?= substr($r['terakhir'], 0, 4) ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700"><?= angka($r['hari']) ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-900"><?= (float) $r['nilai'] > 0 ? rupiah_singkat($r['nilai']) : '—' ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php if ($cari_total > count($cari)): ?><p class="border-t border-line-200 px-5 py-3 text-sm text-ink-600">Menampilkan <?= angka(count($cari)) ?> customer yang paling lama tidak datang dari <?= angka($cari_total) ?>.</p><?php endif; ?>
	<?php endif; ?>
</section>
