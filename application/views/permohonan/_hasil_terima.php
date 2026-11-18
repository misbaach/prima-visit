<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Hasil penerimaan kiriman per produk (migrasi 046) — tampil setelah surat dicatat diterima.
 * Variabel: $r (Stock_request_model::find), $foto (URL foto kiriman | NULL)
 */
$tone = array('Sesuai' => 'bg-brand-mint-100 text-brand-mint-800', 'Kurang' => 'bg-brand-peach-100 text-brand-peach-800', 'Rusak' => 'bg-brand-pink-100 text-brand-pink-800');
?>
<section class="<?= UI_CARD ?>" aria-labelledby="hasil-terima-title" data-receipt>
	<div class="flex flex-wrap items-center justify-between gap-2 border-b border-line-200 px-5 py-4">
		<h2 id="hasil-terima-title" class="flex items-center gap-2 text-base font-semibold text-ink-900"><?= icon('bag', 'h-5 w-5 text-ink-500') ?> Hasil penerimaan</h2>
		<p class="text-xs text-ink-600">Dicatat <?= html_escape((string) $r['penerima_barang']) ?> · <?= tanggal_indo(substr($r['diterima_pada'], 0, 10), 'short') ?> <?= substr($r['diterima_pada'], 11, 5) ?></p>
	</div>
	<ul class="divide-y divide-line-100">
		<?php foreach ($r['items'] as $it): $k = $it['kondisi_terima']; ?>
			<li class="flex items-start gap-3 px-5 py-3" data-receipt-item="<?= html_escape((string) $k) ?>">
				<div class="min-w-0 flex-1">
					<p class="text-sm font-medium text-ink-900"><?= html_escape(nama_ringkas($it['nama_produk'])) ?></p>
					<?php if ($it['alasan_terima']): ?><p class="mt-0.5 text-xs text-ink-600"><?= html_escape($it['alasan_terima']) ?></p><?php endif; ?>
				</div>
				<div class="shrink-0 text-right">
					<?php if ($k): ?><span class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium <?= $tone[$k] ?>"><?= $k === 'Rusak' ? 'Rusak / ditolak' : $k ?></span><?php endif; ?>
					<p class="mt-1 text-sm font-semibold text-ink-900 tabular"><?= $it['jumlah_diterima'] !== NULL ? number_format((int) $it['jumlah_diterima'], 0, ',', '.') : '—' ?> <span class="font-normal text-ink-600">/ <?= number_format((int) $it['jumlah'], 0, ',', '.') ?> <?= html_escape($it['satuan']) ?></span></p>
				</div>
			</li>
		<?php endforeach; ?>
	</ul>
	<?php if ($r['catatan_terima'] || $foto): ?>
		<div class="flex items-start gap-3 border-t border-line-200 px-5 py-4">
			<?php if ($foto): ?><a href="<?= $foto ?>" target="_blank" rel="noopener" class="shrink-0"><img src="<?= $foto ?>" alt="Foto kiriman surat <?= html_escape($r['nomor']) ?>" loading="lazy" class="h-20 w-20 rounded-md border border-line-200 bg-line-100 object-cover"></a><?php endif; ?>
			<?php if ($r['catatan_terima']): ?><p class="min-w-0 text-sm text-ink-700"><?= nl2br(html_escape($r['catatan_terima'])) ?></p><?php endif; ?>
		</div>
	<?php endif; ?>
</section>
