<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Toko yang dikunjungi — satu kartu (keputusan 17 Des 2026; tata letak revisi UI 17 Des 2026): semua toko yang pernah didatangi
 * (retail & PDC), kunjungan terbanyak di atas, baris ringkas "N kali · Rp total"; ketuk satu toko untuk melihat kunjungan terakhirnya
 * (LogBook retail / transaksi kasir PDC, dari 10 terbaru masing-masing). Tautan bawah: Lihat semua transaksi (tab Riwayat belanja,
 * pdc.serve) & Riwayat LogBook (izin LogBook).
 * Variabel: $c, $toko (Customer_model::stores_of), $riwayat (LogBook), $pdc (Jubelio_order_model::for_customer), $can_pdc,
 * $can_logbook, $day
 */
$tags = function (array $t, $i) use ($c, $toko) {
	$out = (int) $t['store_id'] === (int) $c['bergabung_store_id'] ? ' <span class="rounded bg-brand-mint-50 px-1.5 py-0.5 font-medium text-brand-mint-800">Tempat bergabung</span>' : '';
	return $out.($i === 0 && count($toko) > 1 && $t['kunjungan'] > 0 ? ' <span class="rounded bg-brand-peach-50 px-1.5 py-0.5 font-medium text-brand-peach-800">Paling sering</span>' : '');
};
$chip = function ($text, $title = '') { return '<span class="rounded bg-line-100 px-1.5 py-0.5 text-sm text-ink-700" title="'.html_escape($title).'">'.$text.'</span>'; };
?>
<section class="<?= UI_CARD ?> p-5" aria-labelledby="toko-title" data-customer-stores>
	<h2 id="toko-title" class="text-base font-semibold text-ink-900">Toko yang dikunjungi</h2>
	<?php if ( ! $toko): ?>
		<p class="mt-2 text-sm text-ink-600">Belum ada kunjungan ke toko.</p>
	<?php else: ?>
	<ul class="-mx-5 mt-3 divide-y divide-line-100 border-y border-line-100">
		<?php foreach ($toko as $i => $t):
			$sid    = (int) $t['store_id'];
			$visits = array_filter($riwayat, function ($lb) use ($sid) { return (int) $lb['store_id'] === $sid; });
			$orders = array_filter($pdc, function ($o) use ($sid) { return (int) $o['store_id'] === $sid; }); ?>
			<li data-store-item="<?= $sid ?>">
				<details class="group">
					<summary class="flex min-h-11 cursor-pointer list-none items-start justify-between gap-3 px-5 py-3 hover:bg-paper [&::-webkit-details-marker]:hidden">
						<span class="flex min-w-0 items-start gap-2">
							<span class="mt-0.5 text-ink-500 transition group-open:rotate-90"><?= icon('chevron-right', 'h-4 w-4') ?></span>
							<span class="min-w-0">
								<span class="block font-medium text-ink-900"><?= html_escape($t['nama_toko']) ?></span>
								<span class="flex flex-wrap items-center gap-1.5 text-xs text-ink-600"><?= html_escape($t['nama_kota']) ?><?= $tags($t, $i) ?></span>
							</span>
						</span>
						<span class="shrink-0 text-right text-sm">
							<span class="block tabular text-ink-900"><?= angka($t['kunjungan']) ?> kali · <?= rupiah($t['total_belanja']) ?></span>
							<span class="block text-xs tabular text-ink-600"><?= tanggal_indo($t['pertama_datang'], 'short') ?> – <?= tanggal_indo($t['terakhir_datang'], 'short') ?></span>
						</span>
					</summary>
					<div class="space-y-3 px-5 pb-4 pl-11" data-store-visits>
						<?php if ( ! $visits && ! $orders): ?>
							<p class="text-sm text-ink-600">Tidak ada di 10 kunjungan terakhir.</p>
						<?php endif; ?>
						<?php foreach ($visits as $lb): ?>
							<div class="flex gap-3" data-store-visit="logbook">
								<?php if ($lb['foto_url']): ?>
									<a href="<?= $lb['foto_url'] ?>" target="_blank" rel="noopener" class="shrink-0" data-history-photo>
										<img src="<?= $lb['foto_url'] ?>" alt="Foto bersama <?= html_escape($c['nama_customer']).' '.tanggal_indo($lb['tanggal'], 'short') ?>" loading="lazy" class="h-14 w-14 rounded-md border border-line-200 bg-line-100 object-cover">
									</a>
								<?php endif; ?>
								<div class="min-w-0 flex-1">
									<p class="text-sm"><span class="font-semibold text-ink-900"><?= $day($lb['tanggal']) ?></span> <span class="text-ink-600">· <?= html_escape($lb['ba_nama']) ?><?= $lb['topik_edukasi'] ? ' · '.html_escape($lb['topik_edukasi']) : '' ?></span></p>
									<div class="mt-1 flex flex-wrap gap-1.5">
										<?php foreach ($lb['items_view'] as $it): ?>
											<span class="inline-flex items-center gap-1.5 rounded bg-line-100 px-1.5 py-0.5 text-sm text-ink-700" title="<?= html_escape($it['produk']) ?>"><?= type_badge($it['jenis']) ?> <?= $it['jumlah'] === NULL ? '' : $it['jumlah'].'× ' ?><?= html_escape(nama_ringkas($it['produk'])) ?></span>
										<?php endforeach; ?>
									</div>
								</div>
							</div>
						<?php endforeach; ?>
						<?php foreach ($orders as $o): ?>
							<div data-store-visit="pdc" data-pdc-order="<?= html_escape($o['salesorder_no']) ?>">
								<p class="flex flex-wrap items-baseline justify-between gap-x-3 text-sm">
									<span class="font-semibold text-ink-900"><?= $day($o['tanggal']) ?></span>
									<span class="font-medium tabular text-ink-900"><?= rupiah($o['grand_total']) ?></span>
								</p>
								<?php if ($o['items']): ?>
									<div class="mt-1 flex flex-wrap gap-1.5">
										<?php foreach ($o['items'] as $it): ?><?= $chip(((float) $it['qty'] ? angka((float) $it['qty']).'× ' : '').html_escape($it['nama_barang'] ?: $it['kode_barang']), $it['kode_barang']) ?><?php endforeach; ?>
									</div>
								<?php endif; ?>
							</div>
						<?php endforeach; ?>
					</div>
				</details>
			</li>
		<?php endforeach; ?>
	</ul>
	<?php endif; ?>
	<?php $all = $can_pdc && $pdc; $lb = $can_logbook && $riwayat; ?>
	<?php if ($all || $lb): ?>
		<p class="mt-3 flex flex-wrap gap-x-5">
			<?php if ($all): ?><a href="<?= site_url('customer/lihat/'.$c['id'].'?tab=riwayat') ?>" class="<?= UI_LINK ?> underline underline-offset-2" data-customer-all-orders>Lihat semua transaksi</a><?php endif; ?>
			<?php if ($lb): ?><a href="<?= site_url('logbook').'?'.http_build_query(array('q' => $c['no_hp'], 'dari' => $c['bergabung_pada'])) ?>" class="<?= UI_LINK ?> underline underline-offset-2">Semua di Riwayat LogBook</a><?php endif; ?>
		</p>
	<?php endif; ?>
</section>
