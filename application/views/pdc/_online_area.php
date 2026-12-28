<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Area pembeli di tab Pelanggan Analitik (PR 7A; dulu Laporan Pembeli Online; tabel sejak revisi UI 28 Des 2026): peringkat
 * provinsi → kota → kecamatan menurut domisili pembeli (sama dengan saringan /pdc/online). Nama wilayah membuka tingkat di bawahnya,
 * jumlah pembeli membuka daftar Pembeli Online. $show baris pertama tampil, sisanya lewat tombol (app.js, data-show-rows). Variabel:
 * $areas (rows, total, max, sort), $crumbs (kode => nama), $f, $query, $url (callable(over) → URL halaman ini), $names (FALSE = tanpa
 * tautan daftar pembeli).
 */
$level = $f['kota'] !== '' ? 'kecamatan' : ($f['provinsi'] !== '' ? 'kota' : 'provinsi');
$drill = function ($kode) use ($level, $url, $f) {
	if ($kode === '' || $level === 'kecamatan') return '';
	return $level === 'provinsi' ? $url(array('provinsi' => $kode, 'kota' => '')) : $url(array('provinsi' => $f['provinsi'], 'kota' => $kode));
};
$buyers = function ($kode) use ($f, $query) {
	return site_url('pdc/online').'?'.http_build_query($query + array_filter(array('kanal' => $f['kanal'], 'wil' => $kode), 'strlen'));
};
$word  = array('provinsi' => 'provinsi', 'kota' => 'kota/kabupaten', 'kecamatan' => 'kecamatan');
$rows  = $areas['rows'];
$show  = 9;
$rest  = max(0, count($rows) - $show);
$hint  = array('provinsi' => 'Klik provinsi untuk melihat kotanya', 'kota' => 'Klik kota untuk melihat kecamatannya', 'kecamatan' => '');
$raw   = count(array_filter($rows, function ($r) { return $r['asli']; }));
$cell  = function ($r, $k) use ($areas) {
	$v = $k === 'omzet' ? '<span title="'.rupiah($r[$k]).'">'.rupiah_singkat($r[$k]).'</span>' : angka($r[$k]);
	return '<td class="whitespace-nowrap py-2.5 pl-4 text-right tabular '.($k === $areas['sort'] ? 'font-semibold text-ink-900 max-sm:pr-5' : 'text-ink-700 max-sm:hidden').'">'.$v.'</td>';
};
?>
<section class="<?= UI_CARD ?> min-w-0" aria-labelledby="online-an-area-title" data-online-an-area="<?= $level ?>">
	<div class="flex flex-wrap items-start justify-between gap-3 border-b border-line-200 px-5 py-4">
		<div class="min-w-0">
			<h2 id="online-an-area-title" class="text-base font-semibold text-ink-900">Area pembeli online</h2>
			<p class="text-sm text-ink-600">alamat kirim pesanan terakhir · <?= angka($areas['total']) ?> <?= $word[$level] ?></p>
			<?php if ($crumbs): ?>
				<nav aria-label="Tingkat wilayah" class="mt-1 text-sm" data-online-an-area-crumbs>
					<ol class="flex flex-wrap items-center gap-1 text-ink-600">
						<li><a href="<?= $url(array('provinsi' => '', 'kota' => '')) ?>" class="<?= UI_LINK ?>">Semua provinsi</a></li>
						<?php $i = 0; foreach ($crumbs as $kode => $nama): $last = ++$i === count($crumbs); ?>
							<li aria-hidden="true"><?= icon('chevron-right', 'h-3.5 w-3.5') ?></li>
							<li><?php if ( ! $last): ?><a href="<?= $url(array('provinsi' => $kode, 'kota' => '')) ?>" class="<?= UI_LINK ?>"><?= html_escape($nama) ?></a>
								<?php else: ?><span class="font-medium text-ink-900" aria-current="page"><?= html_escape($nama) ?></span><?php endif; ?></li>
						<?php endforeach; ?>
					</ol>
				</nav>
			<?php endif; ?>
		</div>
		<nav class="<?= UI_TABS ?> max-w-full print:hidden" aria-label="Urutkan area">
			<?php foreach (Online_analytics_model::AREA_SORTS as $k => $text): $on = $areas['sort'] === $k; ?>
				<a href="<?= $url(array('area' => $k === 'pembeli' ? '' : $k)) ?>" class="<?= $on ? UI_TAB_ACTIVE : UI_TAB ?>"
					<?= $on ? 'aria-current="true"' : '' ?> data-online-an-area-sort="<?= $k ?>"><?= $text ?></a>
			<?php endforeach; ?>
		</nav>
	</div>
	<?php if ( ! $rows): ?>
		<?= empty_state('Belum ada pembeli', 'Tidak ada pembeli dengan domisili di wilayah ini pada periode yang dipilih.', 'map-pin') ?>
	<?php else: ?>
		<table class="w-full text-sm" data-online-an-area-rows>
			<thead class="border-b border-line-200 text-xs text-ink-600">
				<tr><th scope="col" class="py-2.5 pl-5 text-left font-medium">#</th>
					<th scope="col" class="py-2.5 pl-3 text-left font-medium"><?= ucfirst(strtok($word[$level], '/')) ?></th>
					<th scope="col" class="w-1/4"><span class="sr-only">Batang</span></th>
					<?php foreach (Online_analytics_model::AREA_SORTS as $k => $text): ?>
						<th scope="col" class="py-2.5 pl-4 text-right font-medium <?= $k === $areas['sort'] ? 'max-sm:pr-5' : 'max-sm:hidden' ?> last:pr-5"><?= $text ?></th>
					<?php endforeach; ?>
				</tr>
			</thead>
			<tbody class="divide-y divide-line-100">
				<?php foreach ($rows as $i => $r): $go = $drill($r['kode']);
					$share = $areas['max'] > 0 ? max(2, round($r[$areas['sort']] * 100 / $areas['max'], 1)) : 0; ?>
					<tr class="<?= $i < $show ? '' : 'hidden print:table-row' ?> [&>td:last-child]:pr-5" <?= $i < $show ? '' : 'data-row-extra' ?>
						data-online-an-area-row="<?= html_escape($r['kode'] !== '' ? $r['kode'] : '#'.$r['nama']) ?>">
						<td class="py-2.5 pl-5 tabular text-ink-600"><?= $i + 1 ?></td>
						<th scope="row" class="py-2.5 pl-3 text-left font-medium"><?php if ($go !== ''): ?><a href="<?= $go ?>" class="<?= UI_LINK ?>"
							data-online-an-area-drill><?= html_escape($r['nama']) ?></a><?php else: ?><span class="text-ink-900"><?= html_escape($r['nama'] !== ''
							? $r['nama'] : 'Tanpa wilayah') ?></span><?php endif; ?>
							<?php if ($r['asli']): ?><span class="block text-xs font-normal text-ink-500" data-online-an-area-asli>(teks asli)</span><?php endif; ?></th>
						<td class="pl-4"><span class="block h-2 overflow-hidden rounded-full bg-line-100" aria-hidden="true">
							<span class="block h-full rounded-full bg-accent" style="width: <?= $share ?>%"></span></span></td>
						<?php if ($r['kode'] !== '' && $names): ?>
							<td class="py-2.5 pl-4 text-right tabular <?= $areas['sort'] === 'pembeli' ? 'font-semibold max-sm:pr-5' : 'max-sm:hidden' ?>"><a href="<?=
								$buyers($r['kode']) ?>" class="<?= UI_LINK ?>" title="Lihat pembeli <?= html_escape($r['nama']) ?>"
								data-online-an-area-buyers><?= angka($r['pembeli']) ?></a></td>
						<?php else: ?><?= $cell($r, 'pembeli') ?><?php endif; ?>
						<?= $cell($r, 'pesanan') ?><?= $cell($r, 'omzet') ?><?= $cell($r, 'ulang') ?>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<div class="flex flex-wrap items-center gap-x-4 gap-y-1 border-t border-line-200 px-5 py-2">
			<?php if ($rest): ?>
				<button type="button" class="inline-flex min-h-11 items-center text-sm font-semibold text-accent-strong hover:underline print:hidden"
					data-show-rows data-online-an-area-show>Tampilkan <?= angka($rest) ?> <?= $word[$level] ?> lainnya</button>
			<?php endif; ?>
			<?php if ($raw): ?>
				<span class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-900" title="Ditampilkan dengan teks aslinya, tidak bisa dibuka lebih dalam"
					data-online-an-area-raw><?= angka($raw) ?> nama wilayah belum dikenali</span>
			<?php endif; ?>
			<p class="min-w-0 flex-1 py-1 text-xs text-ink-600 max-sm:basis-full sm:text-right"><?php if ($areas['total'] > count($rows)): ?><span data-online-an-area-more><?=
				angka($areas['total'] - count($rows)) ?> wilayah lain tidak ditampilkan. </span><?php endif; ?><?= implode(' · ', array_filter(array($hint[$level],
				$names ? 'jumlah pembeli membuka daftarnya' : ''))) ?></p>
		</div>
	<?php endif; ?>
</section>
