<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Area pembeli di Laporan Pembeli Online (daftar berbatang sejak revisi UI PR I): peringkat provinsi → kota → kecamatan menurut
 * domisili pembeli (sama dengan saringan /pdc/online); juga di tab Pelanggan Analitik (PR 7A). Variabel: $areas (rows, total, max, sort),
 * $crumbs (kode => nama), $f, $query, $url (callable(over) → URL halaman ini), $names (opsional; FALSE = tanpa tautan Lihat pembeli).
 */
$level = $f['kota'] !== '' ? 'kecamatan' : ($f['provinsi'] !== '' ? 'kota' : 'provinsi');
$drill = function ($kode) use ($level, $url, $f) {
	if ($kode === '' || $level === 'kecamatan') return '';
	return $level === 'provinsi' ? $url(array('provinsi' => $kode, 'kota' => '')) : $url(array('provinsi' => $f['provinsi'], 'kota' => $kode));
};
$buyers = function ($kode) use ($f, $query) {
	return site_url('pdc/online').'?'.http_build_query($query + array_filter(array('kanal' => $f['kanal'], 'wil' => $kode), 'strlen'));
};
$unit  = array('pembeli' => ' pembeli', 'pesanan' => ' pesanan', 'ulang' => ' pembeli ulang');
$value = function ($r, $k) use ($unit) {
	return $k === 'omzet' ? '<span title="'.rupiah($r[$k]).'">'.rupiah_singkat($r[$k]).'</span>' : angka($r[$k]).$unit[$k];
};
?>
<section class="<?= UI_CARD ?> min-w-0" aria-labelledby="online-an-area-title" data-online-an-area="<?= $level ?>">
	<div class="flex flex-wrap items-start justify-between gap-3 border-b border-line-200 px-5 py-4">
		<div class="min-w-0">
			<h2 id="online-an-area-title" class="text-base font-semibold text-ink-900">Area pembeli</h2>
			<nav aria-label="Tingkat wilayah" class="mt-1 text-sm" data-online-an-area-crumbs>
				<ol class="flex flex-wrap items-center gap-1 text-ink-600">
					<li><?php if ($crumbs): ?><a href="<?= $url(array('provinsi' => '', 'kota' => '')) ?>" class="<?= UI_LINK ?>">Semua provinsi</a>
						<?php else: ?><span class="font-medium text-ink-900" aria-current="page">Semua provinsi</span><?php endif; ?></li>
					<?php $i = 0; foreach ($crumbs as $kode => $nama): $last = ++$i === count($crumbs); ?>
						<li aria-hidden="true"><?= icon('chevron-right', 'h-3.5 w-3.5') ?></li>
						<li><?php if ( ! $last): ?><a href="<?= $url(array('provinsi' => $kode, 'kota' => '')) ?>" class="<?= UI_LINK ?>"><?= html_escape($nama) ?></a>
							<?php else: ?><span class="font-medium text-ink-900" aria-current="page"><?= html_escape($nama) ?></span><?php endif; ?></li>
					<?php endforeach; ?>
				</ol>
			</nav>
		</div>
		<nav class="<?= UI_TABS ?> max-w-full print:hidden" aria-label="Urutkan area">
			<?php foreach (Online_analytics_model::AREA_SORTS as $k => $text): $on = $areas['sort'] === $k; ?>
				<a href="<?= $url(array('area' => $k === 'pembeli' ? '' : $k)) ?>" class="<?= $on ? UI_TAB_ACTIVE : UI_TAB ?>"
					<?= $on ? 'aria-current="true"' : '' ?> data-online-an-area-sort="<?= $k ?>"><?= $text ?></a>
			<?php endforeach; ?>
		</nav>
	</div>
	<?php if ( ! $areas['rows']): ?>
		<?= empty_state('Belum ada pembeli', 'Tidak ada pembeli dengan domisili di wilayah ini pada periode yang dipilih.', 'map-pin') ?>
	<?php else: ?>
		<ul class="divide-y divide-line-100" data-online-an-area-rows>
			<?php foreach ($areas['rows'] as $r): $go = $drill($r['kode']);
				$share = $areas['max'] > 0 ? max(2, round($r[$areas['sort']] * 100 / $areas['max'], 1)) : 0; ?>
				<li class="px-5 py-3" data-online-an-area-row="<?= html_escape($r['kode'] !== '' ? $r['kode'] : '#'.$r['nama']) ?>">
					<div class="flex items-baseline justify-between gap-3">
						<p class="min-w-0"><?php if ($go !== ''): ?><a href="<?= $go ?>" class="<?= UI_LINK ?> font-medium" data-online-an-area-drill><?=
							html_escape($r['nama']) ?></a><?php else: ?><span class="font-medium text-ink-900"><?= html_escape($r['nama'] !== ''
							? $r['nama'] : 'Tanpa wilayah') ?></span><?php endif; ?>
							<?php if ($r['asli']): ?><span class="text-xs text-ink-500" data-online-an-area-asli>(teks asli)</span><?php endif; ?></p>
						<span class="whitespace-nowrap text-sm font-semibold text-ink-900"><?= $value($r, $areas['sort']) ?></span>
					</div>
					<span class="mt-2 block h-2 overflow-hidden rounded-full bg-line-100" aria-hidden="true">
						<span class="block h-full rounded-full bg-viz-series" style="width: <?= $share ?>%"></span></span>
					<p class="mt-1 flex flex-wrap justify-between gap-x-3 text-xs text-ink-600">
						<span><?= implode(' · ', array_map(function ($k) use ($r, $value) { return $value($r, $k); },
							array_diff(array_keys(Online_analytics_model::AREA_SORTS), array($areas['sort'])))) ?></span>
						<?php if ($r['kode'] !== '' && ( ! isset($names) || $names)): ?><a href="<?= $buyers($r['kode']) ?>" class="<?= UI_LINK ?> whitespace-nowrap print:hidden"
							data-online-an-area-buyers>Lihat pembeli</a><?php endif; ?>
					</p>
				</li>
			<?php endforeach; ?>
		</ul>
		<p class="border-t border-line-200 px-5 py-3 text-xs text-ink-600">
			<?php if ($areas['total'] > count($areas['rows'])): ?>
				<span data-online-an-area-more><?= angka($areas['total'] - count($areas['rows'])) ?> wilayah lain tidak ditampilkan.</span>
			<?php endif; ?>
			Domisili = alamat kirim pesanan terakhir pembeli. Pesanan tanpa ID pembeli tidak ikut. Wilayah yang namanya tidak dikenali
			tampil dengan teks aslinya dan tidak bisa dibuka lebih dalam.</p>
	<?php endif; ?>
</section>
