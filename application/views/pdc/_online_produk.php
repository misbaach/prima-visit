<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * 5 produk terlaris online, Laporan Pembeli Online (tampilan revisi UI PR I): nilai, pcs online (Shopee + Tokopedia) vs pcs kasir toko
 * fisik (kode barang sama) dalam satu batang porsi. Variabel: $items (Online_analytics_model::top_items), $f (kanal).
 */
$qty = function ($v) { return angka(round($v, 2)); };
?>
<section class="<?= UI_CARD ?> min-w-0" aria-labelledby="online-an-items-title" data-online-an-items>
	<div class="flex flex-wrap items-baseline gap-x-3 border-b border-line-200 px-5 py-4">
		<h2 id="online-an-items-title" class="text-base font-semibold text-ink-900">5 produk terlaris online</h2>
		<p class="text-sm text-ink-600">urut nilai penjualan · dibanding kasir toko fisik</p>
	</div>
	<?php if ( ! $items): ?>
		<?= empty_state('Belum ada produk terjual', 'Tidak ada pesanan online di periode ini.', 'cube') ?>
	<?php else: ?>
		<ol class="divide-y divide-line-100">
			<?php foreach ($items as $i => $it): $all = $it['toko'] === NULL ? 0 : $it['qty'] + $it['toko'];
				$share = $all ? round($it['qty'] * 100 / $all) : NULL; ?>
				<li class="flex gap-3 px-5 py-3" data-online-an-item="<?= html_escape($it['k']) ?>">
					<span class="grid h-7 w-7 shrink-0 place-items-center rounded-full bg-line-100 text-sm font-semibold tabular text-ink-700"><?= $i + 1 ?></span>
					<div class="min-w-0 flex-1">
						<div class="flex items-baseline justify-between gap-3">
							<p class="min-w-0 font-medium text-ink-900"><?= html_escape(nama_ringkas($it['nama'])) ?></p>
							<span class="whitespace-nowrap font-semibold tabular text-ink-900" title="<?= rupiah($it['nilai']) ?>"><?= rupiah_singkat($it['nilai']) ?></span>
						</div>
						<span class="mt-2 flex h-2 overflow-hidden rounded-full bg-line-100" aria-hidden="true"><?php if ($share !== NULL): ?>
							<span class="bg-brand-pink-700" style="width: <?= $share ?>%"></span><span class="flex-1 bg-brand-mint-700"></span><?php endif; ?></span>
						<p class="mt-1 flex flex-wrap justify-between gap-x-3 text-xs text-ink-600">
							<span><span data-online-an-item-qty<?= $f['kanal'] === '' ? ' title="Shopee '.$qty($it['shopee']).' · Tokopedia '.$qty($it['tokopedia']).'"'
								: '' ?>><?= $qty($it['qty']) ?> online</span> · <span data-online-an-item-pos><?= $it['toko'] === NULL ? 'tanpa kode barang'
								: $qty($it['toko']).' toko' ?></span></span>
							<?php if ($share !== NULL): ?><span class="font-medium tabular text-ink-900" data-online-an-item-share><?= $share ?>% online</span><?php endif; ?>
						</p>
					</div>
				</li>
			<?php endforeach; ?>
		</ol>
		<p class="border-t border-line-200 px-5 py-3 text-xs text-ink-600">Batang merah = porsi online, hijau = porsi toko fisik. Pcs online = Shopee
			+ Tokopedia.</p>
	<?php endif; ?>
</section>
