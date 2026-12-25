<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Tab Riwayat belanja kasir PDC (semua peran sejak 25 Des 2026; tata letak revisi UI 17 Des 2026 — docs/keputusan/2026-12-17-revisi-ui-data-customer.md):
 * deret angka (total, transaksi, rata-rata di kasir PDC), filter Cari produk & Periode, transaksi dikelompokkan per bulan — ketuk
 * untuk melihat jam, nomor nota & barangnya — lalu tombol "Tampilkan N transaksi lainnya".
 * Variabel: $c, $sum (Pdc_customer_model::summary), $orders, $order_total (cocok filter), $shown, $of (q, hari), $day,
 * $cycle (Pdc_shopping_cycle_model::for_customer — siklus belanja pribadi, Analitik tahap G; NULL = < 3 hari belanja),
 * $online (Online_profile_model::for_customer — akun Shopee/Tokopedia yang tertaut & pesanan terbarunya; NULL tanpa izin pdc.online,
 * migrasi 110) → bagian "Belanja online" (views/customer/_belanja_online.php).
 */
$late = $cycle ? (int) round((strtotime(date('Y-m-d')) - strtotime($cycle['perkiraan'])) / 86400) : 0;
$this->load->view('customer/_stat_strip', array('attr' => 'data-pdc-profile-stats', 'stats' => array(
	array('Total belanja', rupiah($sum['belanja']), '', ''),
	array('Transaksi', angka($sum['transaksi']).' kali', '', ''),
	array('Rata-rata', $sum['transaksi'] ? rupiah((int) round($sum['rata'])) : '—', '', ''),
	array('Biasanya belanja', $cycle ? 'Tiap ±'.angka($cycle['jarak']).' hari' : '—', 'data-pdc-profile-cycle',
		! $cycle ? 'Perlu ≥ '.Pdc_shopping_cycle_model::MIN_DAYS.' hari belanja' : ($late > 0 ? 'Lewat '.angka($late).' hari dari perkiraan'
		: 'Perkiraan kembali '.$day($cycle['perkiraan']))),
)));
$url   = site_url('customer/lihat/'.$c['id']);
$keep  = array_filter(array('tab' => 'riwayat', 'q' => $of['q'], 'periode' => $of['hari']), 'strlen');
$more  = $shown >= Pdc_customer_model::ORDERS_MAX ? 0 : min($order_total - count($orders), Pdc_customer_model::ORDERS_PAGE);
$month = NULL;
?>
<?php if ($sum['transaksi']): ?>
<form method="get" action="<?= $url ?>" role="search" class="<?= UI_CARD ?> mb-6 grid grid-cols-1 gap-4 p-5 sm:grid-cols-[minmax(0,1fr)_16rem]" data-pdc-order-filter>
	<input type="hidden" name="tab" value="riwayat">
	<div>
		<label for="order-q" class="<?= UI_LABEL ?>">Cari produk</label>
		<input type="search" id="order-q" name="q" value="<?= html_escape($of['q']) ?>" maxlength="100" placeholder="Contoh: Nutri Cream" class="<?= UI_INPUT ?>">
	</div>
	<div>
		<label for="order-period" class="<?= UI_LABEL ?>">Periode</label>
		<select id="order-period" name="periode" class="<?= UI_INPUT ?>" data-autosubmit>
			<?php foreach (Pdc_customer_model::ORDER_PERIODS as $k => $label): ?><option value="<?= $k ?>" <?= (string) $k === $of['hari'] ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?>
		</select>
	</div>
	<button type="submit" class="sr-only">Cari</button>
</form>
<?php endif; ?>

<section class="<?= UI_CARD ?> overflow-hidden" aria-labelledby="riwayat-title" data-pdc-profile-history>
	<div class="flex flex-wrap items-baseline justify-between gap-2 px-5 py-4">
		<h2 id="riwayat-title" class="text-base font-semibold text-ink-900">Riwayat belanja kasir</h2>
		<?php if ($of['q'] !== '' || $of['hari'] !== ''): ?>
			<p class="text-sm text-ink-600"><?= angka($order_total) ?> transaksi cocok · <a href="<?= $url.'?tab=riwayat' ?>" class="<?= UI_LINK ?>">Hapus filter</a></p>
		<?php endif; ?>
	</div>
	<?php if ( ! $sum['transaksi']): ?>
		<div class="border-t border-line-200"><?= empty_state('Belum ada transaksi', 'Pelanggan ini belum pernah belanja di kasir Primaderma Center.', 'bag') ?></div>
	<?php elseif ( ! $orders): ?>
		<div class="border-t border-line-200" data-pdc-order-nomatch><?= empty_state('Tidak ada transaksi yang cocok', 'Ubah kata kunci produk atau periode.', 'search') ?></div>
	<?php else: ?>
		<?php foreach ($orders as $i => $o): $n = count($o['items']); $m = tanggal_indo($o['tanggal'], 'bulan'); ?>
			<?php if ($m !== $month): $month = $m; ?>
				<h3 class="border-t border-line-200 bg-paper px-5 py-2 text-sm font-semibold text-ink-700" data-pdc-order-month><?= $m ?></h3>
			<?php endif; ?>
			<details id="trx-<?= $i ?>" class="group border-t border-line-100" data-pdc-profile-order="<?= html_escape($o['salesorder_no']) ?>">
				<summary class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-3 px-5 py-3 text-sm hover:bg-paper [&::-webkit-details-marker]:hidden">
					<span class="flex min-w-0 items-center gap-2">
						<span class="text-ink-500 transition-transform group-open:rotate-90"><?= icon('chevron-right', 'h-4 w-4') ?></span>
						<span class="font-semibold text-ink-900"><?= $day($o['tanggal']) ?></span>
						<span class="text-ink-600"><?= angka($n) ?> produk</span>
					</span>
					<span class="shrink-0 font-semibold tabular text-ink-900"><?= rupiah($o['grand_total']) ?></span>
				</summary>
				<div class="px-5 pb-4 pl-11 pt-1" data-pdc-order-detail>
					<p class="text-xs text-ink-600">Pukul <?= date('H.i', strtotime($o['tanggal'])) ?>, nota <?= html_escape($o['salesorder_no']) ?></p>
					<?php if ($o['items']): ?>
						<ul class="mt-2 divide-y divide-line-100 rounded-md ring-1 ring-line-200">
							<?php foreach ($o['items'] as $it): ?>
								<li class="flex items-baseline justify-between gap-3 px-4 py-2.5 text-sm" title="<?= html_escape($it['kode_barang']) ?>">
									<span class="min-w-0 text-ink-900"><?= html_escape($it['nama_barang'] ?: $it['kode_barang']) ?></span>
									<span class="shrink-0 font-medium tabular text-ink-900"><?= (float) $it['qty'] ? angka((float) $it['qty']).'×' : '' ?></span>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</div>
			</details>
		<?php endforeach; ?>
		<?php if ($more > 0): ?>
			<div class="border-t border-line-200 px-5 py-4 text-center">
				<a href="<?= $url.'?'.http_build_query($keep + array('tampil' => $shown + Pdc_customer_model::ORDERS_PAGE)).'#trx-'.count($orders) ?>" class="<?= UI_BTN ?>"
					data-pdc-order-more>Tampilkan <?= angka($more) ?> transaksi lainnya</a>
			</div>
		<?php endif; ?>
	<?php endif; ?>
</section>
<?php if ( ! empty($online['buyers'])) $this->load->view('customer/_belanja_online', array('online' => $online, 'day' => $day)); ?>
