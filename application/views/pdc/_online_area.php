<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Peta area tab Online Analitik PDC: peringkat provinsi → kota → kecamatan menurut domisili pembeli (sama dengan saringan /pdc/online).
 * Variabel: $areas (rows, total, max, sort), $crumbs (kode => nama), $f, $query, $url (callable(over) → URL tab Online).
 */
$level = $f['kota'] !== '' ? 'kecamatan' : ($f['provinsi'] !== '' ? 'kota' : 'provinsi');
$head  = array('provinsi' => 'Provinsi', 'kota' => 'Kota / kabupaten', 'kecamatan' => 'Kecamatan');
$drill = function ($kode) use ($level, $url, $f) {
	if ($kode === '' || $level === 'kecamatan') return '';
	return $level === 'provinsi' ? $url(array('provinsi' => $kode, 'kota' => '')) : $url(array('provinsi' => $f['provinsi'], 'kota' => $kode));
};
$buyers = function ($kode) use ($level, $f, $query) {
	$q = $level === 'provinsi' ? array('provinsi' => $kode) : array('provinsi' => $f['provinsi'], 'kota' => $level === 'kota' ? $kode : $f['kota']);
	if ($level === 'kecamatan') $q['kecamatan'] = $kode;
	return site_url('pdc/online').'?'.http_build_query($query + array_filter(array('kanal' => $f['kanal']) + $q, 'strlen'));
};
$value = function ($r, $k) { return $k === 'omzet' ? rupiah_singkat($r[$k]) : angka($r[$k]); };
?>
<section class="<?= UI_CARD ?> mb-6 min-w-0" aria-labelledby="online-an-area-title" data-online-an-area="<?= $level ?>">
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
		<nav class="<?= UI_TABS ?> max-w-full" aria-label="Urutkan area">
			<?php foreach (Online_analytics_model::AREA_SORTS as $k => $text): $on = $areas['sort'] === $k; ?>
				<a href="<?= $url(array('area' => $k === 'pembeli' ? '' : $k)) ?>" class="<?= $on ? UI_TAB_ACTIVE : UI_TAB ?>"
					<?= $on ? 'aria-current="true"' : '' ?> data-online-an-area-sort="<?= $k ?>"><?= $text ?></a>
			<?php endforeach; ?>
		</nav>
	</div>
	<?php if ( ! $areas['rows']): ?>
		<?= empty_state('Belum ada pembeli', 'Tidak ada pembeli dengan domisili di wilayah ini pada periode yang dipilih.', 'map-pin') ?>
	<?php else: ?>
		<div class="<?= UI_TABLE_WRAP ?>">
			<table data-cards class="min-w-full divide-y divide-line-100 text-sm" data-online-an-area-rows>
				<thead class="bg-paper">
					<tr>
						<th scope="col" data-card="title" class="<?= UI_TH ?>"><?= $head[$level] ?></th>
						<?php foreach (Online_analytics_model::AREA_SORTS as $k => $text): ?>
							<th scope="col" class="<?= UI_TH ?> text-right"><?= $text ?></th>
						<?php endforeach; ?>
						<th scope="col" data-card="actions" class="<?= UI_TH ?>"><span class="sr-only">Tautan</span></th>
					</tr>
				</thead>
				<tbody class="divide-y divide-line-100">
					<?php foreach ($areas['rows'] as $r): $go = $drill($r['kode']);
						$share = $areas['max'] > 0 ? max(2, round($r[$areas['sort']] * 100 / $areas['max'], 1)) : 0; ?>
						<tr class="hover:bg-paper" data-online-an-area-row="<?= html_escape($r['kode'] !== '' ? $r['kode'] : '#'.$r['nama']) ?>">
							<td class="<?= UI_TD ?> min-w-[12rem]">
								<?php if ($go !== ''): ?><a href="<?= $go ?>" class="<?= UI_LINK ?> font-medium" data-online-an-area-drill><?= html_escape($r['nama']) ?></a>
								<?php else: ?><span class="font-medium text-ink-900"><?= html_escape($r['nama'] !== '' ? $r['nama'] : 'Tanpa wilayah') ?></span><?php endif; ?>
								<?php if ($r['asli']): ?><span class="text-xs text-ink-500" data-online-an-area-asli>(teks asli)</span><?php endif; ?>
								<span class="mt-1 block h-1.5 overflow-hidden rounded-full bg-line-100" aria-hidden="true">
									<span class="block h-full rounded-full bg-viz-series" style="width: <?= $share ?>%"></span></span>
							</td>
							<?php foreach (Online_analytics_model::AREA_SORTS as $k => $text): ?>
								<td class="<?= UI_TD ?> text-right tabular <?= $k === $areas['sort'] ? 'font-semibold text-ink-900' : '' ?>"
									<?= $k === 'omzet' ? 'title="'.rupiah($r['omzet']).'"' : '' ?>><?= $value($r, $k) ?></td>
							<?php endforeach; ?>
							<td class="<?= UI_TD ?> text-right">
								<?php if ($r['kode'] !== ''): ?><a href="<?= $buyers($r['kode']) ?>" class="<?= UI_LINK ?> whitespace-nowrap text-sm"
									data-online-an-area-buyers>Lihat pembeli</a><?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<p class="border-t border-line-200 px-5 py-3 text-xs text-ink-600">
			<?php if ($areas['total'] > count($areas['rows'])): ?>
				<span data-online-an-area-more><?= angka($areas['total'] - count($areas['rows'])) ?> wilayah lain tidak ditampilkan.</span>
			<?php endif; ?>
			Domisili = alamat kirim pesanan terakhir pembeli. Pesanan tanpa ID pembeli tidak ikut. Wilayah yang namanya tidak dikenali
			tampil dengan teks aslinya dan tidak bisa dibuka lebih dalam.</p>
	<?php endif; ?>
</section>
