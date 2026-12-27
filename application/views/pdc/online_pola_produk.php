<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Pola beli ulang satu barang (Pdc_online_pola::produk). Variabel: $kode, $c (Online_pattern_model::cycle_row), $buyers (id, platform,
 * buyer_id, username, nama — urut $c['ingatkan']), $items, $reseller, $can_settings.
 */
$hist  = array_values($c['hist']);
$top   = max(1, max($hist));
$lows  = Online_pattern_model::BUCKETS;
$range = function ($i) use ($lows) { return isset($lows[$i + 1]) ? $lows[$i].'–'.($lows[$i + 1] - 1).' hari' : '≥ '.$lows[$i].' hari'; };
$day   = function ($d) { return tanggal_indo($d, 'short').' '.date('Y', strtotime($d)); };
$setup = site_url('pdc/pengaturan/produk').'?q='.rawurlencode($kode);
?>

<?= page_header($items[$kode], 'Pola beli ulang dari pesanan Shopee & Tokopedia'.($reseller ? ', termasuk reseller.' : ', tanpa reseller.')) ?>

<section class="mb-6 grid grid-cols-2 gap-4 xl:grid-cols-4" aria-label="Ringkasan barang">
	<?= stat_tile('Pembeli', angka($c['pembeli'])) ?>
	<?= stat_tile('Siklus per pcs', $c['siklus'] ? angka($c['siklus']) : '—', array('unit' => $c['siklus'] ? 'hari' : '', 'attr' => 'data-online-product-cycle',
		'sub' => array($c['hari'] ? 'angka sendiri' : ($c['median'] ? 'dari data' : 'belum cukup data')))) ?>
	<?= stat_tile('Jarak terkumpul', angka($c['sampel']), array('sub' => array('perlu ≥ 3 untuk siklus dari data'))) ?>
	<?= stat_tile('Perlu diingatkan', angka(count($c['ingatkan'])), array('attr' => 'data-online-product-due',
		'tone' => $c['ingatkan'] ? 'text-accent-strong' : 'text-ink-900')) ?>
</section>

<div class="grid gap-6 lg:grid-cols-5">
	<section class="<?= UI_CARD ?> p-5 lg:col-span-2" aria-labelledby="pola-sebaran-title" data-online-hist>
		<h2 id="pola-sebaran-title" class="text-base font-semibold text-ink-900">Sebaran jarak beli ulang</h2>
		<p class="mt-1 text-sm text-ink-600">Hari antar-pembelian per pcs, dari pembeli yang sama.</p>
		<ul class="mt-4 space-y-2 text-sm">
			<?php foreach ($hist as $i => $n): ?>
				<li class="grid grid-cols-[6.5rem_1fr_2.5rem] items-center gap-2" data-online-hist-bucket="<?= $lows[$i] ?>">
					<span class="text-ink-700"><?= $range($i) ?></span>
					<span class="h-3 rounded bg-line-100"><span class="block h-3 rounded bg-accent" style="width: <?= round($n * 100 / $top) ?>%"></span></span>
					<span class="text-right tabular text-ink-900"><?= angka($n) ?></span>
				</li>
			<?php endforeach; ?>
		</ul>
		<div class="mt-5 border-t border-line-200 pt-4 text-sm text-ink-700" data-online-own>
			<?php if ($c['hari']): ?>
				Siklus memakai <strong>angka sendiri <?= angka($c['hari']) ?> hari</strong> dari Pengaturan → Produk<?= $c['median'] ? '; data menunjukkan '.angka($c['median']).' hari.' : '.' ?>
			<?php elseif ($c['median']): ?>
				Siklus dari data: median <?= angka($c['median']) ?> hari per pcs. Tim bisa memakai angka sendiri bila tahu lama pakai sebenarnya.
			<?php else: ?>
				Belum cukup data untuk siklus. Isi lama pakai sendiri agar pembeli bisa diingatkan.
			<?php endif; ?>
			<?php if ($can_settings): ?><a href="<?= $setup ?>" class="mt-2 flex w-fit items-center gap-1 font-medium text-accent-strong hover:underline" data-online-own-link>Atur lama pakai di Pengaturan → Produk</a><?php endif; ?>
		</div>
	</section>

	<section class="<?= UI_CARD ?> lg:col-span-3" aria-labelledby="pola-ingatkan-title" data-online-remind>
		<div class="border-b border-line-200 px-5 py-4">
			<h2 id="pola-ingatkan-title" class="text-base font-semibold text-ink-900">Pembeli yang perlu diingatkan</h2>
			<p class="mt-1 text-sm text-ink-600">Sudah lewat 85% siklus × pcs terakhir (sebelum habis), belum sampai 2×. Buka profil untuk menyalin teks pengingat.</p>
		</div>
		<?php if ( ! $buyers): ?>
			<?= empty_state('Tidak ada yang perlu diingatkan', $c['siklus'] ? 'Semua pembeli barang ini belum waktunya atau sudah lewat 2× siklus.' : 'Siklus barang ini belum ada.', 'bell') ?>
		<?php else: ?>
			<div class="<?= UI_TABLE_WRAP ?>">
				<table data-cards class="min-w-full divide-y divide-line-100 text-sm">
					<thead class="bg-paper">
						<tr>
							<th scope="col" data-card="title" class="<?= UI_TH ?>">Pembeli</th>
							<th scope="col" class="<?= UI_TH ?>">Beli terakhir</th>
							<th scope="col" class="<?= UI_TH ?>">Diingatkan sejak</th>
						</tr>
					</thead>
					<tbody class="divide-y divide-line-100">
						<?php foreach ($buyers as $b): $p = $c['ingatkan'][$b['id']]; ?>
							<tr data-online-remind-row="<?= $b['id'] ?>">
								<td class="<?= UI_TD ?>"><a href="<?= site_url('pdc/online/'.$b['id']) ?>" class="font-medium text-ink-900 hover:text-accent-strong"><?= html_escape(Online_profile_model::name($b)) ?></a>
									<p class="text-xs text-ink-600"><?= Online_buyer_filter::PLATFORMS[$b['platform']] ?></p></td>
								<td class="<?= UI_TD ?> whitespace-nowrap tabular text-ink-700"><?= $day($p['terakhir']) ?> · <?= angka($p['qty']) ?> pcs</td>
								<td class="<?= UI_TD ?> whitespace-nowrap tabular text-ink-900"><?= $day($p['jatuh_tempo']) ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>
	</section>
</div>
