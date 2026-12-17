<?php defined('BASEPATH') OR exit('No direct script access allowed');
/** Tab Riwayat belanja kasir PDC (pdc.serve). Variabel: $c, $sum, $orders, $page_no, $pages, $per_page, $day */
?>
<section class="<?= UI_CARD ?>" data-pdc-profile-history>
	<div class="border-b border-line-200 px-5 py-4">
		<h2 class="text-base font-semibold text-ink-900">Riwayat belanja kasir</h2>
		<p class="text-sm text-ink-600">Transaksi POS dari Jubelio, terbaru di atas. Barang = kode & nama Jubelio.</p>
	</div>
	<?php if ( ! $orders): ?>
		<?= empty_state('Belum ada transaksi', 'Pelanggan ini belum pernah belanja di kasir Primaderma Center.', 'bag') ?>
	<?php else: ?>
		<ul class="divide-y divide-line-100">
			<?php foreach ($orders as $o): ?>
				<li class="px-5 py-3" data-pdc-profile-order="<?= html_escape($o['salesorder_no']) ?>">
					<p class="flex flex-wrap items-baseline justify-between gap-x-3 text-sm">
						<span><span class="font-semibold text-ink-900"><?= $day($o['tanggal']) ?></span>
							<span class="text-ink-600">· <?= date('H.i', strtotime($o['tanggal'])) ?> · <?= html_escape($o['salesorder_no']) ?></span></span>
						<span class="font-medium tabular text-ink-900"><?= rupiah($o['grand_total']) ?></span>
					</p>
					<?php if ($o['items']): ?>
						<div class="mt-1.5 flex flex-wrap gap-1.5">
							<?php foreach ($o['items'] as $it): ?>
								<span class="rounded bg-line-100 px-1.5 py-0.5 text-sm text-ink-700" title="<?= html_escape($it['kode_barang']) ?>"><?= (float) $it['qty'] ? angka((float) $it['qty']).'× ' : '' ?><?= html_escape($it['nama_barang'] ?: $it['kode_barang']) ?></span>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php $this->load->view('partials/pagination', array('page_no' => $page_no, 'pages' => $pages, 'total' => $sum['transaksi'], 'per_page' => $per_page, 'base' => 'customer/lihat/'.$c['id'])); ?>
	<?php endif; ?>
</section>

