<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Kartu ringkasan stok toko. Dirender ulang setelah simpan (Stok::_fragments).
 * Variabel: $summary (Stock_model::summarize) — stok hanya Produk Jual; tester = kondisi.
 */
?>
<section class="mb-6 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4" data-stock-summary>
	<div class="<?= UI_CARD ?> p-3 sm:p-4">
		<p class="text-sm text-ink-600">Stok produk jual</p>
		<p class="mt-0.5 text-xl font-semibold text-ink-900 sm:mt-1 sm:text-2xl"><?= number_format($summary['jual_qty'], 0, ',', '.') ?> <span class="text-sm font-normal text-ink-500">pcs</span></p>
		<p class="text-xs text-ink-600"><?= $summary['jual_produk'] ?> produk<?= $summary['selisih'] ? ' · <span class="font-medium text-brand-peach-800">'.$summary['selisih'].' perlu stok opname</span>' : '' ?></p>
	</div>
	<div class="<?= UI_CARD ?> p-3 sm:p-4">
		<p class="text-sm text-ink-600">Tester kondisi baik</p>
		<p class="mt-0.5 text-xl font-semibold text-ink-900 sm:mt-1 sm:text-2xl"><?= $summary['tester_baik'] ?> <span class="text-sm font-normal text-ink-500">/ <?= $summary['tester_total'] ?></span></p>
		<p class="text-xs text-ink-600"><?= $summary['tester_masalah'] ?> kurang baik<?= $summary['tester_belum_dicek'] ? ' · '.$summary['tester_belum_dicek'].' belum dicek' : '' ?></p>
	</div>
	<div class="<?= UI_CARD ?> p-3 sm:p-4">
		<p class="flex items-center gap-1.5 text-sm text-ink-600"><?= icon('warning', 'h-4 w-4 text-brand-peach-600') ?> Menipis</p>
		<p class="mt-0.5 text-xl font-semibold text-ink-900 sm:mt-1 sm:text-2xl"><?= $summary['menipis'] ?></p>
		<p class="text-xs text-ink-600">Produk jual</p>
	</div>
	<div class="<?= UI_CARD ?> p-3 sm:p-4">
		<p class="flex items-center gap-1.5 text-sm text-ink-600"><?= icon('x-circle', 'h-4 w-4 text-red-500') ?> Habis</p>
		<p class="mt-0.5 text-xl font-semibold text-ink-900 sm:mt-1 sm:text-2xl"><?= $summary['habis'] ?></p>
		<p class="text-xs text-ink-600">Produk jual</p>
	</div>
</section>
