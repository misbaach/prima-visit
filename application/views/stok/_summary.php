<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Tiga angka Stok Toko (revisi UI 25 Des 2026): Produk jual (pcs) · Menipis (kuning bila ada) · Habis (pink bila ada).
 * Dirender ulang setelah simpan (Stok::_fragments). Variabel: $summary (Stock_presenter::summarize) — stok hanya Produk Jual.
 */
$tile = 'rounded-xl px-4 py-3 sm:px-5 sm:py-4';
?>
<section class="mb-6 grid grid-cols-3 gap-2 sm:gap-4" aria-label="Ringkasan stok produk jual" data-stock-summary>
	<div class="<?= $tile ?> border border-line-200 bg-white">
		<p class="text-sm text-ink-600">Produk jual</p>
		<p class="mt-0.5 text-2xl font-semibold tabular text-ink-900 sm:text-3xl"><?= angka($summary['jual_qty']) ?> <span class="text-sm font-normal text-ink-600">pcs</span></p>
		<?php if ($summary['selisih']): ?><p class="text-xs font-medium text-brand-peach-800"><?= $summary['selisih'] ?> perlu penyesuaian</p><?php endif; ?>
	</div>
	<div class="<?= $tile ?> <?= $summary['menipis'] ? 'border border-amber-200 bg-amber-50' : 'border border-line-200 bg-white' ?>" data-stock-low>
		<p class="text-sm <?= $summary['menipis'] ? 'text-amber-900' : 'text-ink-600' ?>">Menipis</p>
		<p class="mt-0.5 text-2xl font-semibold tabular sm:text-3xl <?= $summary['menipis'] ? 'text-amber-800' : 'text-ink-900' ?>"><?= $summary['menipis'] ?></p>
	</div>
	<div class="<?= $tile ?> <?= $summary['habis'] ? 'border border-brand-pink-200 bg-brand-pink-50' : 'border border-line-200 bg-white' ?>" data-stock-out>
		<p class="text-sm <?= $summary['habis'] ? 'text-brand-pink-800' : 'text-ink-600' ?>">Habis</p>
		<p class="mt-0.5 text-2xl font-semibold tabular sm:text-3xl <?= $summary['habis'] ? 'text-accent-strong' : 'text-ink-900' ?>"><?= $summary['habis'] ?></p>
	</div>
</section>
