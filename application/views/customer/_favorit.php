<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Produk yang sering dibeli — retail (LogBook) & kasir Primaderma Center jadi satu daftar (keputusan 17 Des 2026). Barang Jubelio
 * yang ditautkan Admin ke Master Produk (migrasi 083) dihitung bersama produknya. Variabel: $produk (Customer_model::top_products)
 */
?>
<section class="<?= UI_CARD ?> p-5" data-customer-favorites>
	<h2 class="text-base font-semibold text-ink-900">Produk yang sering dibeli</h2>
	<?php if ( ! $produk): ?>
		<p class="mt-2 text-sm text-ink-600">Belum pernah membeli produk.</p>
	<?php else: ?>
		<ol class="mt-3 divide-y divide-line-100 border-t border-line-100">
			<?php foreach ($produk as $p): ?>
				<li class="flex items-baseline justify-between gap-3 py-3 text-sm" data-customer-product="<?= html_escape(implode(',', $p['sumber'])) ?>">
					<span class="min-w-0 text-ink-900" title="<?= html_escape($p['nama']) ?>"><?= html_escape(nama_ringkas($p['nama'])) ?></span>
					<span class="shrink-0 tabular text-ink-700"><?= angka($p['kali']) ?> kali · <?= tanggal_indo($p['terakhir'], 'short') ?></span>
				</li>
			<?php endforeach; ?>
		</ol>
	<?php endif; ?>
</section>
