<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Pembeli tanpa nomor Primaderma Center (Pdc_tanpa_nomor::index, migrasi 077). Variabel: $tab (antrean | diproses), $counts,
 * $rows (Pdc_buyer_model::search), $can_unlink (Admin / Admin PDC), $total, $page_no, $pages, $per_page
 */
$day  = function ($date) { return tanggal_indo($date, 'short').' '.date('Y', strtotime($date)); };
$kind = function ($kunci) { return $kunci[0] === 'k' ? 'Kontak Jubelio' : 'Tanpa kontak · 1 order'; };
?>

<?= page_header('Pembeli tanpa nomor', 'Transaksi kasir yang nomor HP pembelinya tersamar atau tidak valid, jadi belum masuk ke pelanggan mana pun.') ?>

<nav class="<?= UI_TABS ?> mb-4" aria-label="Status pembeli" data-buyer-tabs>
	<?php foreach (Pdc_buyer_model::TABS as $kode => $label): $on = $tab === $kode; ?>
		<a href="<?= site_url('pdc/tanpa-nomor').($kode === 'antrean' ? '' : '?tab='.$kode) ?>" class="<?= $on ? UI_TAB_ACTIVE : UI_TAB ?>"
			<?= $on ? 'aria-current="page"' : '' ?> data-buyer-tab="<?= $kode ?>"><?= $label ?>
			<span class="rounded bg-line-100 px-1.5 text-xs font-medium tabular text-ink-700" data-buyer-tab-count><?= angka($counts[$kode]) ?></span></a>
	<?php endforeach; ?>
</nav>

<section class="<?= UI_CARD ?>">
	<?php if ( ! $rows): ?>
		<?= $tab === 'antrean'
			? empty_state('Antrean kosong', 'Semua transaksi kasir sudah punya pelanggan atau ditandai pembeli umum.', 'check-circle')
			: empty_state('Belum ada yang diproses', 'Pembeli yang dikaitkan atau ditandai umum muncul di sini.', 'users') ?>
	<?php else: ?>
	<div class="<?= UI_TABLE_WRAP ?>">
		<table data-cards class="min-w-full divide-y divide-line-100 text-sm" data-buyer-table>
			<thead class="bg-paper">
				<tr>
					<th scope="col" data-card="title" class="<?= UI_TH ?>">Pembeli (nama di kasir)</th>
					<th scope="col" class="<?= UI_TH ?> text-right">Belanja</th>
					<th scope="col" class="<?= UI_TH ?>">Terakhir belanja</th>
					<?php if ($tab === 'diproses'): ?><th scope="col" class="<?= UI_TH ?>">Hasil</th><?php endif; ?>
					<th scope="col" data-card="actions" class="<?= UI_TH ?>"><span class="sr-only">Aksi</span></th>
				</tr>
			</thead>
			<tbody class="divide-y divide-line-100">
				<?php foreach ($rows as $r): $url = site_url('pdc/tanpa-nomor/kaitkan/'.$r['kunci']); ?>
					<tr class="hover:bg-paper" data-buyer-row="<?= $r['kunci'] ?>">
						<td class="<?= UI_TD ?>">
							<?php if ($tab === 'antrean'): ?>
								<a href="<?= $url ?>" class="font-medium text-ink-900 hover:text-accent-strong"><?= html_escape($r['nama'] ?: 'Tanpa nama') ?></a>
							<?php else: ?>
								<span class="font-medium text-ink-900"><?= html_escape($r['nama'] ?: 'Tanpa nama') ?></span>
							<?php endif; ?>
							<p class="text-xs text-ink-600"><?= $kind($r['kunci']) ?></p>
						</td>
						<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular" title="<?= rupiah($r['belanja']) ?>">
							<p class="text-ink-900"><?= rupiah_singkat($r['belanja']) ?></p>
							<p class="text-xs text-ink-600"><?= angka($r['transaksi']) ?> transaksi</p>
						</td>
						<td class="<?= UI_TD ?> whitespace-nowrap"><?= $day($r['terakhir']) ?></td>
						<?php if ($tab === 'diproses'): ?>
							<td class="<?= UI_TD ?>" data-buyer-result="<?= html_escape((string) $r['kaitan']) ?>">
								<?php if ($r['kaitan'] === 'pelanggan' && $r['customer_id']): ?>
									<a href="<?= site_url('pdc/pelanggan/lihat/'.$r['customer_id']) ?>" class="font-medium text-ink-900 hover:text-accent-strong"><?= html_escape($r['nama_customer']) ?></a>
								<?php else: ?>
									<span class="font-medium text-ink-900">Pembeli umum</span>
								<?php endif; ?>
								<p class="text-xs text-ink-600"><?= html_escape((string) $r['oleh'] ?: 'Pengguna terhapus') ?> · <?= $r['pada'] ? waktu_lalu($r['pada']) : '' ?></p>
							</td>
						<?php endif; ?>
						<td class="<?= UI_TD ?> text-right">
							<?php if ($tab === 'antrean'): ?>
								<a href="<?= $url ?>" class="<?= UI_BTN ?> py-1.5" data-buyer-open><?= icon('users', 'h-4 w-4') ?> Kaitkan</a>
							<?php elseif ($can_unlink): ?>
								<button type="button" class="<?= UI_BTN_TEXT ?> text-ink-600 hover:text-ink-900" data-confirm-title="Batalkan kaitan?"
									data-confirm="Transaksi kembali ke antrean dan dikeluarkan dari belanja pelanggan. Tanggal bergabung pelanggan tidak berubah."
									data-confirm-ok="Batalkan kaitan" data-confirm-url="pdc/tanpa-nomor/batal"
									data-confirm-data="<?= json_attr(array('kunci' => $r['kunci'])) ?>" data-buyer-unlink>Batalkan</button>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php endif; ?>
	<?php $this->load->view('partials/pagination', array('page_no' => $page_no, 'pages' => $pages, 'total' => $total, 'per_page' => $per_page, 'base' => 'pdc/tanpa-nomor')); ?>
	<p class="border-t border-line-200 px-5 py-3 text-xs text-ink-600">
		Pembeli dikelompokkan per kontak Jubelio: kaitan berlaku untuk semua transaksinya, termasuk yang masuk berikutnya.
		Membatalkan kaitan hanya Admin atau Admin PDC.
	</p>
</section>
