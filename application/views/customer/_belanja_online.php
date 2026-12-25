<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Bagian "Belanja online" di tab Riwayat belanja profil Data Customer (migrasi 110): akun Shopee / Tokopedia yang ditautkan ke customer
 * ini (menu Pembeli Online) + pesanan online terbaru. Hanya pemegang izin pdc.online. Variabel: $online (Online_profile_model::for_customer:
 * buyers, orders), $day.
 */
?>
<section class="<?= UI_CARD ?> mt-6 overflow-hidden" aria-labelledby="online-history-title" data-customer-online>
	<div class="px-5 py-4">
		<h2 id="online-history-title" class="text-base font-semibold text-ink-900">Belanja online</h2>
		<p class="text-sm text-ink-600">Akun marketplace yang ditautkan ke customer ini. Nilai = nilai barang, tanpa ongkir.</p>
	</div>
	<ul class="divide-y divide-line-100 border-t border-line-200">
		<?php foreach ($online['buyers'] as $b): ?>
			<li class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 px-5 py-3 text-sm" data-customer-online-buyer="<?= $b['id'] ?>">
				<span class="min-w-0">
					<a href="<?= site_url('pdc/online/'.$b['id']) ?>" class="font-semibold text-ink-900 hover:text-accent-strong"><?= html_escape(Online_profile_model::name($b)) ?></a>
					<span class="text-ink-600">· <?= Online_buyer_filter::PLATFORMS[$b['platform']] ?></span>
				</span>
				<span class="tabular text-ink-700"><?= angka($b['jumlah_pesanan']) ?> pesanan · <span class="font-semibold text-ink-900"><?= rupiah($b['total_belanja']) ?></span>
					<?= $b['pesanan_terakhir'] ? '· terakhir '.$day($b['pesanan_terakhir']) : '' ?></span>
			</li>
		<?php endforeach; ?>
	</ul>
	<?php if ($online['orders']): ?>
		<h3 class="border-t border-line-200 bg-paper px-5 py-2 text-sm font-semibold text-ink-700">Pesanan online terbaru</h3>
		<ul class="divide-y divide-line-100">
			<?php foreach ($online['orders'] as $o): ?>
				<li class="px-5 py-3 text-sm" data-customer-online-order="<?= html_escape($o['salesorder_no']) ?>">
					<p class="flex flex-wrap items-baseline justify-between gap-x-3">
						<span><span class="font-semibold text-ink-900"><?= $day($o['tanggal']) ?></span> <span class="text-ink-600">· <?= html_escape($o['toko']) ?></span></span>
						<span class="font-semibold tabular text-ink-900"><?= rupiah($o['nilai_barang']) ?></span>
					</p>
					<?php if ($o['items']): ?>
						<p class="mt-1 text-xs text-ink-600"><?= html_escape(implode(', ', array_map(function ($it) {
							return ((float) $it['qty'] ? angka((float) $it['qty']).'× ' : '').nama_ringkas((string) ($it['nama_barang'] ?: $it['kode_barang']));
						}, $o['items']))) ?></p>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</section>
