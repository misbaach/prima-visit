<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Tabel transaksi kasir PDC (halaman Penjualan: 5 terbaru; /pdc/penjualan/transaksi: semua per halaman).
 * Variabel: $orders (Pdc_sales_model::orders)
 */
?>
<div class="<?= UI_TABLE_WRAP ?>">
	<table data-cards class="min-w-full divide-y divide-line-100 text-sm">
		<thead class="bg-paper">
			<tr>
				<th scope="col" class="<?= UI_TH ?>">Waktu</th>
				<th scope="col" data-card="title" class="<?= UI_TH ?>">Pembeli</th>
				<th scope="col" class="<?= UI_TH ?>">Barang</th>
				<th scope="col" class="<?= UI_TH ?> text-right">Total</th>
			</tr>
		</thead>
		<tbody class="divide-y divide-line-100">
			<?php foreach ($orders as $o): $year = substr($o['tanggal'], 0, 4) !== date('Y') ? ' '.substr($o['tanggal'], 0, 4) : ''; ?>
				<tr class="align-top" data-pdc-sales-order="<?= html_escape($o['no']) ?>">
					<td class="<?= UI_TD ?> whitespace-nowrap tabular text-ink-700" title="<?= html_escape($o['no']) ?>">
						<?= tanggal_indo($o['tanggal'], 'short').$year ?>, <?= date('H.i', strtotime($o['tanggal'])) ?></td>
					<td class="<?= UI_TD ?>">
						<?php if ($o['customer_id']): ?>
							<a href="<?= site_url('customer/lihat/'.$o['customer_id']) ?>" class="font-medium text-ink-900 underline-offset-2 hover:underline"
								title="<?= html_escape($o['kode']) ?>"><?= html_escape($o['nama_customer']) ?></a>
						<?php else: ?>
							<span class="text-ink-700"><?= html_escape($o['nama_pembeli'] ?: 'Tanpa nama') ?></span>
							<span class="block text-xs text-ink-600">Pembeli umum</span>
						<?php endif; ?>
					</td>
					<td class="<?= UI_TD ?> text-ink-700">
						<?php foreach ($o['items'] as $it): ?>
							<span class="block" title="<?= html_escape($it['kode_barang']) ?>"><?= (float) $it['qty'] ? angka((float) $it['qty']).'× ' : '' ?><?= html_escape(nama_ringkas($it['nama_barang'] ?: $it['kode_barang'])) ?></span>
						<?php endforeach; ?>
						<?php if ( ! $o['items']): ?><span class="text-ink-500">—</span><?php endif; ?>
					</td>
					<td class="<?= UI_TD ?> whitespace-nowrap text-right font-semibold tabular text-ink-900"><?= rupiah($o['total']) ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
</div>
