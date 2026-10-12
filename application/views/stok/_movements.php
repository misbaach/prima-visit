<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Daftar riwayat pergerakan stok toko. Dirender ulang setelah simpan stok.
 * Variabel: $movements (Stock_model::movements)
 */
?>
<div data-stock-movements>
	<?php if ( ! $movements): ?>
		<p class="px-5 py-6 text-center text-sm text-ink-600">Belum ada pergerakan stok di toko ini.</p>
	<?php endif; ?>
	<ul class="divide-y divide-line-100">
		<?php foreach ($movements as $m): $in = $m['jenis_pergerakan'] === 'Masuk'; ?>
			<li class="flex items-start gap-3 px-5 py-3 text-sm">
				<span class="mt-0.5 grid h-8 w-8 shrink-0 place-items-center rounded-full <?= $in ? 'bg-brand-mint-50 text-brand-mint-700' : 'bg-line-100 text-ink-600' ?>"><?= icon($in ? 'trend-up' : 'trend-down', 'h-4 w-4') ?></span>
				<div class="min-w-0 flex-1">
					<p class="truncate font-medium text-ink-900"><?= html_escape($m['produk']) ?></p>
					<p class="text-xs text-ink-600"><?= $m['sumber'] ?><?= $m['referensi_id'] ? ' #'.$m['referensi_id'] : '' ?> · <?= html_escape($m['oleh']) ?> · <?= tanggal_indo($m['waktu'], 'short') ?> <?= substr($m['waktu'], 11, 5) ?></p>
					<?php if ($m['catatan']): ?><p class="mt-0.5 text-xs text-ink-600">“<?= html_escape($m['catatan']) ?>”</p><?php endif; ?>
				</div>
				<span class="shrink-0 font-semibold tabular <?= $in ? 'text-brand-mint-800' : 'text-ink-700' ?>"><?= $in ? '+' : '−' ?><?= $m['jumlah'] ?></span>
			</li>
		<?php endforeach; ?>
	</ul>
</div>
