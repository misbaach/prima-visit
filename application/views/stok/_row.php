<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Satu baris produk di daftar stok toko (ringkas: ±2 baris di HP). Dirender ulang setelah simpan stok / kondisi tester.
 * Variabel: $p (Stock_model::store_items), $store (minimal id), $can_adjust (stok.manage), $can_tester (stok.kondisi_tester), $tester_options
 *
 * Produk Jual: jumlah stok + bilah batas minimum (minus = data lama sebelum penjualan dibatasi stok → perlu stok opname).
 * Tester: tanpa stok — hanya kondisi (isi, wadah, kualitas).
 */
$tester = $p['jenis'] === 'Tester';
if ( ! $tester)
{
	$max = max($p['batas_stok_minimum'] * 4, $p['stok'], 1);
	$pct = max(0, min(100, $p['stok'] / $max * 100));
	$bar = $p['status'] === 'Habis' ? 'bg-brand-pink-700' : ($p['status'] === 'Menipis' ? 'bg-brand-peach-500' : 'bg-brand-mint-600'); // warna = keluarga status
}
$cari = mb_strtolower($p['kode_barang'].' '.$p['nama_produk']);
?>
<li class="px-4 py-3 transition-colors duration-700 sm:px-5" data-row data-produk="<?= $p['id'] ?>" data-f-jenis="<?= $p['jenis'] ?>" data-f-status="<?= html_escape($p['status']) ?>" data-f-perhatian="<?= $p['perhatian'] ? '1' : '0' ?>" data-f-q="<?= html_escape($cari) ?>">
	<div class="flex items-start gap-3">
		<div class="min-w-0 flex-1">
			<p class="line-clamp-2 text-sm font-medium text-ink-900" title="<?= html_escape($p['nama_produk']) ?>">
				<span class="mr-1 font-mono text-xs font-normal text-ink-600"><?= html_escape($p['kode_barang']) ?></span>
				<?= html_escape(nama_ringkas($p['nama_produk'])) ?>
			</p>
			<?php if ($tester): $k = $p['kondisi']; ?>
				<div class="mt-1 flex flex-wrap items-center gap-1 text-xs" data-kondisi>
					<?php if ($k):
						// Isi selalu tampil (tingkat isi); wadah & kualitas hanya ditonjolkan bila bermasalah, sisanya diringkas "… baik"
						$baik = array(); ?>
						<?php foreach (array('isi' => 'Isi', 'wadah' => 'Wadah', 'kualitas' => 'Kualitas') as $key => $lbl): $bad = $tester_options[$key][$k[$key]] > 0; ?>
							<?php if ($key !== 'isi' && ! $bad): $baik[] = strtolower($lbl); continue; endif; ?>
							<span class="inline-flex items-center gap-1 rounded px-1.5 py-0.5 <?= $bad ? 'bg-brand-peach-100 font-medium text-brand-peach-800' : 'bg-line-100 text-ink-700' ?>"><?= $bad ? icon('warning', 'h-3 w-3 shrink-0') : '' ?><?= $lbl ?>: <?= html_escape($k[$key]) ?></span>
						<?php endforeach; ?>
						<span class="text-ink-600"><?= $baik ? '<span class="text-ink-700">'.implode(' &amp; ', $baik).' baik</span> · ' : '' ?>dicek <?= tanggal_indo(substr($k['dicatat_pada'], 0, 10), 'short') ?><?= $k['oleh'] !== '' ? ' · '.html_escape($k['oleh']) : '' ?></span>
						<?php if ($k['catatan'] !== ''): ?><span class="w-full text-ink-600">“<?= html_escape($k['catatan']) ?>”</span><?php endif; ?>
						<?php if ($k['isi'] === 'Habis'): ?><span class="w-full text-ink-600">Tidak muncul di form LogBook sampai tester diganti.</span><?php endif; ?>
					<?php else: ?>
						<span class="text-ink-600">Kondisi belum pernah dicatat di toko ini.</span>
					<?php endif; ?>
				</div>
			<?php else: ?>
				<div class="mt-1.5 flex items-center gap-2">
					<div class="relative h-1.5 w-14 shrink-0 rounded-full bg-line-100 sm:w-28" role="img" aria-label="Stok <?= $p['stok'] ?>, batas minimum <?= $p['batas_stok_minimum'] ?>">
						<div class="h-1.5 rounded-full <?= $bar ?>" style="width: <?= $pct ?>%"></div>
						<span class="absolute -top-1 h-3.5 w-0.5 rounded bg-ink-600" style="left: <?= min(100, $p['batas_stok_minimum'] / $max * 100) ?>%" title="Batas minimum <?= $p['batas_stok_minimum'] ?>"></span>
					</div>
					<span class="truncate text-xs text-ink-600" title="Terjual dalam 7 hari terakhir">Terjual <?= $p['terpakai'] ?> · min. <?= $p['batas_stok_minimum'] ?></span>
				</div>
				<?php if ($p['stok'] < 0): ?>
					<p class="mt-1 text-xs font-medium text-brand-peach-800" data-selisih>Stok minus <?= -$p['stok'] ?> <?= html_escape($p['satuan']) ?> (data lama) — perlu stok opname.</p>
				<?php endif; ?>
			<?php endif; ?>
		</div>

		<div class="flex shrink-0 items-center gap-1.5">
			<?php if ($tester): ?>
				<div class="flex flex-col items-end gap-1">
					<?= status_badge($p['status']) ?>
					<?php if ($can_tester): ?>
						<button type="button" class="inline-flex min-h-11 items-center gap-1 rounded-md px-2 text-sm font-medium text-accent-strong hover:bg-brand-pink-50 hover:text-brand-pink-800 lg:min-h-9"
							data-modal-open="#tester-modal" data-title="Kondisi Tester" data-tester-name="<?= html_escape($p['kode_barang'].' · '.$p['nama_produk']) ?>"
							data-fill="<?= json_attr(array('store_id' => $store['id'], 'produk_id' => $p['id'], 'isi' => $k ? $k['isi'] : '', 'wadah' => $k ? $k['wadah'] : 'Baik', 'kualitas' => $k ? $k['kualitas'] : 'Baik', 'catatan' => $k ? $k['catatan'] : '')) ?>"
							aria-label="<?= $k ? 'Ubah' : 'Catat' ?> kondisi <?= html_escape($p['nama_produk']) ?>"><?= icon('pencil', 'h-3.5 w-3.5') ?> <?= $k ? 'Ubah' : 'Catat' ?></button>
					<?php endif; ?>
				</div>
			<?php else: ?>
				<div class="flex flex-col items-end gap-0.5">
					<p class="whitespace-nowrap text-right"><span class="text-lg font-semibold leading-6 text-ink-900 tabular"><?= $p['stok'] ?></span> <span class="text-xs text-ink-500"><?= html_escape($p['satuan']) ?></span></p>
					<?php if ($p['status'] !== 'Aman'): ?><?= status_badge($p['status']) ?><?php endif; ?>
				</div>
				<?php if ($can_adjust): ?>
					<button type="button" class="<?= UI_ICON_BTN ?>" title="Stok opname" aria-label="Stok opname <?= html_escape($p['nama_produk']) ?>"
						data-modal-open="#stock-modal" data-title="Stok Opname" data-fill="<?= json_attr(array('store_id' => $store['id'], 'produk_id' => $p['id'], 'jenis' => 'Stok Opname')) ?>"><?= icon('adjust', 'h-4 w-4') ?></button>
					<button type="button" class="<?= UI_ICON_BTN ?>" title="Barang masuk" aria-label="Barang masuk <?= html_escape($p['nama_produk']) ?>"
						data-modal-open="#stock-modal" data-title="Barang Masuk" data-fill="<?= json_attr(array('store_id' => $store['id'], 'produk_id' => $p['id'], 'jenis' => 'Penambahan Manual')) ?>"><?= icon('plus', 'h-4 w-4') ?></button>
				<?php endif; ?>
			<?php endif; ?>
		</div>
	</div>
</li>
