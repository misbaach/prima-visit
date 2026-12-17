<?php defined('BASEPATH') OR exit('No direct script access allowed');
/** Kartu produk retail yang sering dibeli (LogBook). Variabel: $favorit (Customer_model::overview) */
?>
	<!-- Produk favorit -->
	<section class="<?= UI_CARD ?> p-5" data-customer-favorites>
		<h2 class="text-base font-semibold text-ink-900">Sering dibeli di toko retail</h2>
		<?php if ( ! $favorit): ?>
			<p class="mt-3 text-sm text-ink-600">Belum pernah membeli produk.</p>
		<?php else: ?>
		<ul class="mt-3 space-y-2.5">
			<?php foreach ($favorit as $p): ?>
				<li class="text-sm">
					<p class="truncate font-medium text-ink-900" title="<?= html_escape($p['nama']) ?>"><?= html_escape($p['nama']) ?></p>
					<p class="text-xs text-ink-600"><?= $p['kali'] ?>× dibeli · <?= $p['qty'] ?> <?= html_escape($p['satuan']) ?> · terakhir <?= $p['terakhir'] ?></p>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php endif; ?>
	</section>

