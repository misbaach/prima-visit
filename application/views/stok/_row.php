<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Satu produk di Stok Toko (revisi UI 25 Des 2026: kartu — nama, keterangan, angka stok besar berwarna). Dirender ulang setelah
 * simpan kondisi tester. Variabel: $p (Stock_model::store_items), $store (minimal id), $can_tester, $tester_options.
 *
 * Produk Jual & Sample: stok + batas minimum & terpakai 7 hari (minus = data lama → perlu penyesuaian); diubah lewat Hitung ulang
 * stok (Admin), Stok opname (BA) atau penerimaan surat. Tester: tanpa stok — hanya kondisi (isi, wadah, kualitas).
 * data-f-group = Stock_presenter::group (perhatian | belum | aman) — stok.js memindahkan baris ke kelompoknya.
 */
$tester = $p['jenis'] === 'Tester';
$cari   = mb_strtolower($p['kode_barang'].' '.$p['nama_produk']);
$tones  = array('Habis' => 'text-accent-strong', 'Menipis' => 'text-amber-800');
$tone   = isset($tones[$p['status']]) ? $tones[$p['status']] : 'text-ink-900';
?>
<li class="rounded-xl border border-line-200 bg-white px-4 py-3 transition-colors duration-700 sm:px-5" data-row data-produk="<?= $p['id'] ?>"
	data-f-jenis="<?= $p['jenis'] ?>" data-f-status="<?= html_escape($p['status']) ?>" data-f-perhatian="<?= $p['perhatian'] ? '1' : '0' ?>"
	data-f-group="<?= Stock_presenter::group($p) ?>" data-f-q="<?= html_escape($cari) ?>">
	<div class="flex items-start gap-3">
		<?= product_thumb(product_photo_url($p), 'h-10 w-10') ?>
		<div class="min-w-0 flex-1">
			<p class="line-clamp-2 font-medium leading-snug text-ink-900" title="<?= html_escape($p['kode_barang'].' · '.$p['nama_produk']) ?>">
				<span class="mr-1 font-mono text-xs font-normal text-ink-600 max-sm:hidden"><?= html_escape($p['kode_barang']) ?></span><?= html_escape(nama_ringkas($p['nama_produk'])) ?>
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
				<p class="mt-0.5 text-sm text-ink-600" data-stock-meta>Batas min. <?= $p['batas_stok_minimum'] ?> · <?= $p['jenis'] === 'Sample' ? 'dibagikan' : 'laku' ?> <?= $p['terpakai'] ?> minggu ini</p>
				<?php if ($p['stok'] < 0): ?>
					<p class="mt-1 text-xs font-medium text-brand-peach-800" data-selisih>Stok minus <?= -$p['stok'] ?> <?= html_escape($p['satuan']) ?> (data lama) — perlu penyesuaian stok.</p>
				<?php endif; ?>
			<?php endif; ?>
		</div>

		<?php if ($tester): ?>
			<div class="flex shrink-0 flex-col items-end gap-1">
				<?= status_badge($p['status']) ?>
				<?php if ($can_tester): ?>
					<button type="button" class="<?= UI_BTN_TEXT ?>"
						data-modal-open="#tester-modal" data-title="Kondisi Tester" data-tester-name="<?= html_escape($p['kode_barang'].' · '.$p['nama_produk']) ?>"
						data-fill="<?= json_attr(array('store_id' => $store['id'], 'produk_id' => $p['id'], 'isi' => $k ? $k['isi'] : '', 'wadah' => $k ? $k['wadah'] : 'Baik', 'kualitas' => $k ? $k['kualitas'] : 'Baik', 'catatan' => $k ? $k['catatan'] : '')) ?>"
						aria-label="<?= $k ? 'Ubah' : 'Catat' ?> kondisi <?= html_escape($p['nama_produk']) ?>"><?= icon('pencil', 'h-3.5 w-3.5') ?> <?= $k ? 'Ubah' : 'Catat' ?></button>
				<?php endif; ?>
			</div>
		<?php elseif ($p['status'] === 'Belum diisi'): ?>
			<p class="shrink-0 text-right leading-tight"><span class="block text-2xl font-semibold text-ink-500">–</span><span class="text-xs text-ink-600">belum diisi</span></p>
		<?php else: ?>
			<p class="shrink-0 text-right leading-tight" aria-label="Stok <?= $p['stok'] ?> <?= html_escape($p['satuan']) ?>, <?= strtolower($p['status']) ?>">
				<span class="block text-2xl font-semibold tabular <?= $tone ?>"><?= $p['stok'] ?></span><span class="text-sm text-ink-600"><?= html_escape($p['satuan']) ?></span>
			</p>
		<?php endif; ?>
	</div>
</li>
