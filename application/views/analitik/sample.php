<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Analitik sample & tester Retail (Analitik::sample, Tahap B). Variabel: $period, $f, $query, $total, $compare, $produk, $ba, $toko,
 * $after, $tester, $stock, $unlinked, $ripe (Retail_sample_analytics_model::report), $cities, $retailers, $stores, $can_master.
 */
$t     = $total;
$days  = Retail_sample_analytics_model::SAMPLE_DAYS;
$few   = function ($basis, $unit = 'pemberian') {
	return $basis > 0 && $basis < Retail_sample_analytics_model::FEW
		? '<span class="block text-xs text-ink-600" data-an-few>data sedikit ('.angka($basis).' '.$unit.')</span>' : '';
};
$pct   = function ($v) { return $v === NULL ? '—' : $v.'%'; };
$beli  = function ($r) use ($pct, $few) {
	return $r['matang'] ? $pct($r['beli_pct']).$few($r['matang']) : '<span class="text-xs text-ink-600" data-an-running>masih berjalan</span>';
};
$per   = function ($r) { return $r['per_pembeli'] === NULL ? ($r['matang'] ? 'belum ada pembeli' : '—') : str_replace('.', ',', (string) $r['per_pembeli']).' pcs'; };
$item  = function ($nama, $kode = '') {
	return '<span class="block font-medium text-ink-900">'.html_escape(nama_ringkas($nama)).'</span>'
		.($kode !== '' && $kode !== NULL ? '<span class="block font-mono text-xs text-ink-600">'.html_escape($kode).'</span>' : '');
};
$place = function ($nama, $kota) {
	return '<span class="block font-medium text-ink-900">'.html_escape($nama).'</span><span class="block text-xs text-ink-600">'.html_escape($kota).'</span>';
};
$row   = 'flex flex-col gap-1 px-5 py-3 text-sm sm:flex-row sm:items-center sm:justify-between sm:gap-3';
$head  = function ($id, $title, $desc) {
	return '<div class="border-b border-line-200 px-5 py-4"><h2 id="'.$id.'" class="text-base font-semibold text-ink-900">'.$title.'</h2>'
		.'<p class="text-sm text-ink-600">'.$desc.'</p></div>';
};
$running = $t['pemberian'] - $t['matang'];
?>

<?= page_header('Analitik', 'Seberapa efektif sample & tester yang diberikan BA: berapa yang berujung pembelian, produk / BA / toko mana yang paling boros, dan stok sample tiap toko.') ?>

<?php $this->load->view('analitik/_tabs', array('tab' => 'sample', 'query' => $query)); ?>

<?php $this->load->view('analitik/_saring', array('base' => 'analitik/sample')); ?>

<?php if ($unlinked): ?>
	<p class="<?= UI_CARD ?> mb-6 flex items-start gap-3 p-4 text-sm text-ink-700" data-an-unlinked="<?= (int) $unlinked ?>">
		<?= icon('info', 'mt-0.5 h-5 w-5 shrink-0 text-ink-500') ?>
		<span><?= angka($unlinked) ?> produk sample / tester aktif belum ditautkan ke produk Jual aslinya, jadi kolom <em>Membeli produk aslinya</em> belum
			terhitung untuk produk itu.<?php if ($can_master): ?> Atur di <a href="<?= site_url('master/produk') ?>" class="font-medium text-accent-strong underline">Data Master → Produk</a> (kolom “Produk Jual aslinya”).<?php else: ?> Minta Admin mengisinya di Data Master → Produk.<?php endif; ?></span>
	</p>
<?php endif; ?>

<section class="mb-6 grid grid-cols-2 gap-4 xl:grid-cols-4" aria-label="Ringkasan sample">
	<?= stat_tile('Sample terpakai', angka($t['pcs']), array('unit' => 'pcs', 'attr' => 'data-an-kpi="pcs"',
		'sub' => array(angka($t['pemberian']).' kunjungan · '.angka($t['customer']).' customer'))) ?>
	<?= stat_tile('Langsung membeli', $pct($t['langsung_pct']), array('attr' => 'data-an-kpi="langsung"',
		'sub' => array('membeli di kunjungan yang sama'))) ?>
	<?= stat_tile('Membeli ≤ '.$days.' hari', $t['matang'] ? $pct($t['beli_pct']) : '—', array('attr' => 'data-an-kpi="beli"',
		'sub' => array($t['matang'] ? 'dari '.angka($t['matang']).' pemberian yang sudah lewat '.$days.' hari' : 'semua pemberian masih berjalan'))) ?>
	<?= stat_tile('Pcs per 1 pembeli', $t['per_pembeli'] === NULL ? '—' : str_replace('.', ',', (string) $t['per_pembeli']),
		array('unit' => $t['per_pembeli'] === NULL ? '' : 'pcs', 'attr' => 'data-an-kpi="per"', 'sub' => array('makin kecil makin efisien'))) ?>
</section>

<?php if ($running > 0): ?>
	<p class="-mt-3 mb-6 text-sm text-ink-600" data-an-running-note><?= angka($running) ?> pemberian sesudah <?= rentang_tanggal($ripe, $ripe) ?> masih berjalan — belum
		<?= $days ?> hari, jadi belum ikut dihitung di <em>Membeli ≤ <?= $days ?> hari</em>. Pilih <em>Bulan lalu</em> untuk hasil lengkap.</p>
<?php endif; ?>

<section class="<?= UI_CARD ?> mb-6" aria-labelledby="an-compare-title" data-an-compare>
	<?= $head('an-compare-title', 'Dibanding kunjungan tanpa sample', 'Persentase kunjungan yang langsung membeli. Bila selisihnya kecil, sample mungkin
		hanya diberikan ke customer yang memang akan membeli.') ?>
	<div class="<?= UI_TABLE_WRAP ?>" tabindex="0" role="region" aria-label="Pembanding sample">
		<table data-cards class="min-w-full divide-y divide-line-100 text-sm">
			<thead class="bg-paper">
				<tr>
					<th scope="col" data-card="title" class="<?= UI_TH ?>">Customer</th>
					<th scope="col" class="<?= UI_TH ?> text-right">Dengan sample</th>
					<th scope="col" class="<?= UI_TH ?> text-right">Tanpa sample & tester</th>
				</tr>
			</thead>
			<tbody class="divide-y divide-line-100">
				<?php foreach (array(1 => 'Customer baru', 0 => 'Customer lama') as $k => $label): ?>
					<tr data-an-compare-row="<?= $k ? 'baru' : 'lama' ?>">
						<td class="<?= UI_TD ?> font-medium text-ink-900"><?= $label ?></td>
						<?php foreach (array('sample', 'tanpa') as $side): $c = $compare[$k][$side]; ?>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular" data-an-cell="<?= $side ?>">
								<span class="font-semibold text-ink-900"><?= $pct($c['pct']) ?></span>
								<span class="block text-xs text-ink-600"><?= angka($c['beli']) ?> dari <?= angka($c['n']) ?> kunjungan</span></td>
						<?php endforeach; ?>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
</section>

<section class="<?= UI_CARD ?> mb-6" aria-labelledby="an-sample-title">
	<?= $head('an-sample-title', 'Per produk sample', 'Pemberian, hasil pembelian, dan produk Jual yang paling sering dibeli dalam '.$days.' hari sesudahnya.') ?>
	<?php if ( ! $produk): ?>
		<?= empty_state('Belum ada sample diberikan', 'Tidak ada sample yang dicatat di LogBook pada periode & saringan ini.', 'beaker') ?>
	<?php else: ?>
		<div class="<?= UI_TABLE_WRAP ?>" tabindex="0" role="region" aria-label="Per produk sample">
			<table data-cards class="min-w-full divide-y divide-line-100 text-sm" data-an-samples>
				<thead class="bg-paper">
					<tr>
						<th scope="col" data-card="title" class="<?= UI_TH ?>">Produk sample</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Pcs</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Langsung</th>
						<th scope="col" class="<?= UI_TH ?> text-right">≤ <?= $days ?> hari</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Pcs/pembeli</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Produk aslinya</th>
						<th scope="col" class="<?= UI_TH ?>">Sesudahnya membeli</th>
					</tr>
				</thead>
				<tbody class="divide-y divide-line-100">
					<?php foreach ($produk as $r): $next = isset($after[$r['id']]) ? $after[$r['id']] : array(); ?>
						<tr data-an-sample="<?= (int) $r['id'] ?>">
							<td class="<?= UI_TD ?> min-w-44"><?= $item($r['nama'], $r['kode']) ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular"><span class="font-medium text-ink-900" data-an-cell="pcs"><?= angka($r['pcs']) ?></span>
								<span class="block text-xs text-ink-600"><span data-an-cell="pemberian"><?= angka($r['pemberian']) ?></span> pemberian</span></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700" data-an-cell="langsung"><?= $pct($r['langsung_pct']) ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700" data-an-cell="beli"><?= $beli($r) ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700" data-an-cell="per"><?= $per($r) ?></td>
							<td class="<?= UI_TD ?> text-right tabular text-ink-700" data-an-cell="asli">
								<?php if ($r['asli_nama'] === NULL): ?><span class="text-xs text-ink-600">belum ditautkan</span>
								<?php else: ?><?= $r['matang'] ? $pct($r['asli_pct']) : '<span class="text-xs text-ink-600">masih berjalan</span>' ?>
									<span class="block text-xs text-ink-600"><?= html_escape(nama_ringkas($r['asli_nama'])) ?></span><?php endif; ?></td>
							<td class="<?= UI_TD ?> min-w-36 text-ink-700" data-an-cell="after">
								<?php if ( ! $next): ?><span class="text-xs text-ink-600">—</span><?php endif; ?>
								<?php foreach ($next as $n): ?><span class="block text-xs"><?= html_escape(nama_ringkas($n['nama'])) ?> <span class="text-ink-600">· <?= angka($n['n']) ?>×</span></span><?php endforeach; ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<p class="border-t border-line-200 px-5 py-3 text-xs text-ink-600"><em>Pemberian</em> = kunjungan (LogBook) berisi sample itu. <em>Membeli ≤ <?= $days ?> hari</em>
			= customer yang sama membeli di toko Retail mana pun pada hari itu s.d. <?= $days ?> hari sesudahnya, hanya dari pemberian yang sudah lewat
			<?= $days ?> hari. <em>Pcs per pembeli</em> = pcs sample ÷ pemberian yang berujung pembelian.</p>
	<?php endif; ?>
</section>

<?php if ($produk): ?>
	<div class="mb-6 grid grid-cols-1 items-start gap-6 lg:grid-cols-2">
		<?php foreach (array('ba' => array('Per BA', $ba, 'BA'), 'toko' => array('Per toko', $toko, 'Toko')) as $key => $g): ?>
			<section class="<?= UI_CARD ?>" aria-labelledby="an-<?= $key ?>-title" data-an-waste="<?= $key ?>">
				<?= $head('an-'.$key.'-title', $g[0], 'Paling boros dulu — banyak pcs, sedikit yang berujung pembelian ('.Retail_sample_analytics_model::TOP.' teratas).') ?>
				<ul class="divide-y divide-line-100">
					<?php foreach ($g[1] as $r): ?>
						<li class="<?= $row ?>" data-an-waste-item="<?= (int) $r['id'] ?>">
							<span class="min-w-0"><?= isset($r['kota']) ? $place($r['nama'], $r['kota']) : $item($r['nama']) ?></span>
							<span class="tabular sm:shrink-0 sm:text-right">
								<span class="block font-semibold text-ink-900" data-an-cell="per"><?= $per($r) ?></span>
								<span class="block text-xs text-ink-600"><?= angka($r['pcs']) ?> pcs · <?= angka($r['pemberian']) ?> pemberian ·
									<?= $r['matang'] ? $pct($r['beli_pct']).' membeli' : 'masih berjalan' ?></span>
							</span>
						</li>
					<?php endforeach; ?>
				</ul>
			</section>
		<?php endforeach; ?>
	</div>
<?php endif; ?>

<section class="<?= UI_CARD ?> mb-6" aria-labelledby="an-tester-title" data-an-tester>
	<?= $head('an-tester-title', 'Tester', 'Kunjungan yang memakai tester dibanding yang tidak, dan hasil per produk tester.') ?>
	<div class="grid grid-cols-2 gap-px border-b border-line-200 bg-line-200">
		<?php foreach (array('pakai' => 'Memakai tester', 'tanpa' => 'Tanpa tester') as $k => $label): $c = $tester[$k]; ?>
			<div class="bg-white px-5 py-4" data-an-tester-side="<?= $k ?>">
				<p class="text-sm text-ink-600"><?= $label ?></p>
				<p class="mt-1 text-2xl font-semibold tabular text-ink-900"><?= $pct($c['pct']) ?></p>
				<p class="mt-1 text-xs text-ink-600">langsung membeli · <?= angka($c['beli']) ?> dari <?= angka($c['n']) ?> kunjungan</p>
			</div>
		<?php endforeach; ?>
	</div>
	<?php if ( ! $tester['rows']): ?><p class="px-5 py-4 text-sm text-ink-600">Belum ada tester yang dicatat di periode ini.</p><?php endif; ?>
	<ul class="divide-y divide-line-100">
		<?php foreach ($tester['rows'] as $r): ?>
			<li class="<?= $row ?>" data-an-tester-item="<?= (int) $r['k'] ?>">
				<span class="min-w-0"><?= $item($r['nama'], $r['kode']) ?></span>
				<span class="tabular sm:shrink-0 sm:text-right">
					<span class="block font-semibold text-ink-900"><?= $pct($r['pct']) ?> membeli</span>
					<span class="block text-xs text-ink-600"><?= angka($r['kunjungan']) ?> kunjungan<?= $r['asli_nama'] !== NULL
						? ' · '.$pct($r['asli_pct']).' membeli '.html_escape(nama_ringkas($r['asli_nama'])) : '' ?></span>
				</span>
			</li>
		<?php endforeach; ?>
	</ul>
</section>

<section class="<?= UI_CARD ?>" aria-labelledby="an-stock-title">
	<?= $head('an-stock-title', 'Stok sample per toko', 'Sample masuk (penerimaan surat permohonan) di periode ini dibanding yang terpakai di LogBook, dan sisa stok sekarang.
		Toko yang menerima jauh lebih banyak daripada yang dipakai ada di atas.') ?>
	<?php if ( ! $stock): ?>
		<p class="px-5 py-4 text-sm text-ink-600">Belum ada stok sample di toko pada saringan ini.</p>
	<?php else: ?>
		<div class="<?= UI_TABLE_WRAP ?>" tabindex="0" role="region" aria-label="Stok sample per toko">
			<table data-cards class="min-w-full divide-y divide-line-100 text-sm" data-an-stock>
				<thead class="bg-paper">
					<tr>
						<th scope="col" data-card="title" class="<?= UI_TH ?>">Toko</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Masuk</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Terpakai</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Selisih</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Sisa stok</th>
					</tr>
				</thead>
				<tbody class="divide-y divide-line-100">
					<?php foreach ($stock as $r): $gap = $r['masuk'] - $r['pakai']; ?>
						<tr data-an-stock-row="<?= (int) $r['id'] ?>">
							<td class="<?= UI_TD ?> min-w-44"><?= $place($r['nama'], $r['kota']) ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700" data-an-cell="masuk"><?= angka($r['masuk']) ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700" data-an-cell="pakai"><?= angka($r['pakai']) ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular font-medium <?= $gap > 0 ? 'text-brand-pink-800' : 'text-ink-900' ?>" data-an-cell="selisih"><?= ($gap > 0 ? '+' : '').angka($gap) ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700" data-an-cell="sisa"><?= angka($r['sisa']) ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<p class="border-t border-line-200 px-5 py-3 text-xs text-ink-600">Dalam pcs, semua produk sample. <em>Masuk</em> = sample diterima dari surat permohonan
			(bukan penyesuaian stok Admin). <em>Selisih</em> positif = sample lebih banyak diterima daripada dipakai di periode ini.</p>
	<?php endif; ?>
</section>
