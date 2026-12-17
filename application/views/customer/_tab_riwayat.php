<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Tab Riwayat belanja kasir PDC (pdc.serve). Tiap transaksi ringkas (tanggal, jumlah barang, total); ketuk untuk melihat jam, nomor
 * order & barangnya (keputusan 17 Des 2026). Variabel: $c, $sum, $orders, $page_no, $pages, $per_page, $day
 */
?>
<section class="<?= UI_CARD ?>" data-pdc-profile-history>
	<div class="border-b border-line-200 px-5 py-4">
		<h2 class="text-base font-semibold text-ink-900">Riwayat belanja kasir</h2>
	</div>
	<?php if ( ! $orders): ?>
		<?= empty_state('Belum ada transaksi', 'Pelanggan ini belum pernah belanja di kasir Primaderma Center.', 'bag') ?>
	<?php else: ?>
		<ul class="divide-y divide-line-100">
			<?php foreach ($orders as $o): $n = count($o['items']); ?>
				<li data-pdc-profile-order="<?= html_escape($o['salesorder_no']) ?>">
					<details class="group">
						<summary class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-3 px-5 py-3 text-sm hover:bg-paper [&::-webkit-details-marker]:hidden">
							<span class="flex min-w-0 items-center gap-2">
								<span class="text-ink-500 transition group-open:rotate-90"><?= icon('chevron-right', 'h-4 w-4') ?></span>
								<span class="font-semibold text-ink-900"><?= $day($o['tanggal']) ?></span>
								<span class="text-ink-600">· <?= angka($n) ?> barang</span>
							</span>
							<span class="shrink-0 font-medium tabular text-ink-900"><?= rupiah($o['grand_total']) ?></span>
						</summary>
						<div class="px-5 pb-4 pl-11" data-pdc-order-detail>
							<p class="text-xs text-ink-600"><?= date('H.i', strtotime($o['tanggal'])) ?> · <?= html_escape($o['salesorder_no']) ?></p>
							<?php if ($o['items']): ?>
								<ul class="mt-2 divide-y divide-line-100 rounded-md ring-1 ring-line-200">
									<?php foreach ($o['items'] as $it): ?>
										<li class="flex items-baseline justify-between gap-3 px-3 py-2 text-sm" title="<?= html_escape($it['kode_barang']) ?>">
											<span class="min-w-0 text-ink-900"><?= html_escape($it['nama_barang'] ?: $it['kode_barang']) ?></span>
											<span class="shrink-0 tabular text-ink-600"><?= (float) $it['qty'] ? angka((float) $it['qty']).'×' : '' ?></span>
										</li>
									<?php endforeach; ?>
								</ul>
							<?php endif; ?>
						</div>
					</details>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php $this->load->view('partials/pagination', array('page_no' => $page_no, 'pages' => $pages, 'total' => $sum['transaksi'], 'per_page' => $per_page, 'base' => 'customer/lihat/'.$c['id'])); ?>
	<?php endif; ?>
</section>
