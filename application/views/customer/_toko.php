<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Toko yang dikunjungi — satu kartu (keputusan 17 Des 2026; revisi UI 17 Des 2026: cukup nama toko & frekuensinya). Semua toko yang
 * pernah didatangi (retail & PDC), kunjungan terbanyak di atas: "N kali · Rp total". Tautan bawah: Lihat semua transaksi (tab Riwayat
 * belanja, pdc.serve) & Semua di Riwayat LogBook (izin LogBook).
 * Variabel: $c, $toko (Customer_model::stores_of), $can_pdc, $can_logbook
 */
$all = $can_pdc && (int) $c['pdc_kunjungan'] > 0;
$lb  = $can_logbook && (int) $c['kunjungan'] > 0;
?>
<section class="<?= UI_CARD ?> p-5" aria-labelledby="toko-title" data-customer-stores>
	<h2 id="toko-title" class="text-base font-semibold text-ink-900">Toko yang dikunjungi</h2>
	<?php if ( ! $toko): ?>
		<p class="mt-2 text-sm text-ink-600">Belum ada kunjungan ke toko.</p>
	<?php else: ?>
		<ul class="mt-3 divide-y divide-line-100 border-t border-line-100">
			<?php foreach ($toko as $t): ?>
				<li class="flex items-baseline justify-between gap-3 py-3 text-sm" data-store-item="<?= (int) $t['store_id'] ?>">
					<span class="min-w-0 text-ink-900"><?= html_escape($t['nama_toko']) ?></span>
					<span class="shrink-0 tabular text-ink-700"><?= angka($t['kunjungan']) ?> kali · <?= rupiah($t['total_belanja']) ?></span>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
	<?php if ($all || $lb): ?>
		<p class="mt-3 flex flex-wrap gap-x-5">
			<?php if ($all): ?><a href="<?= site_url('customer/lihat/'.$c['id'].'?tab=riwayat') ?>" class="<?= UI_LINK ?> underline underline-offset-2" data-customer-all-orders>Lihat semua transaksi</a><?php endif; ?>
			<?php if ($lb): ?><a href="<?= site_url('logbook').'?'.http_build_query(array('q' => $c['no_hp'], 'dari' => $c['bergabung_pada'])) ?>" class="<?= UI_LINK ?> underline underline-offset-2">Semua di Riwayat LogBook</a><?php endif; ?>
		</p>
	<?php endif; ?>
</section>
