<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Ringkasan angka ekspor bulanan + hasil pencocokan dengan laporan harian (pratinjau unggah & halaman rincian, migrasi 085).
 * Variabel: $sum (platform + omzet, omzet_dibuat, pesanan, produk, sesi, durasi_detik), $periode ([awal, akhir]|NULL),
 * $match (Live_export_match::tiktok / ::shopee).
 */
$shopee = $sum['platform'] === 'shopee';
$items  = array(
	array($shopee ? 'Omzet final (Pesanan Siap Dikirim)' : 'Omzet final (Attributed GMV)', rupiah($sum['omzet']), 'omzet'),
	array('Pesanan', angka($sum['pesanan']), 'pesanan'),
	array('Produk terjual', angka($sum['produk']), 'produk'),
	array('Sesi live', angka($sum['sesi']), 'sesi'),
	array('Total durasi', jam_menit($sum['durasi_detik']), 'durasi'),
	array('Periode file', $periode ? rentang_tanggal($periode[0], $periode[1]) : '—', 'periode'),
);
if ($shopee) $items[] = array('Penjualan (Pesanan Dibuat)', rupiah($sum['omzet_dibuat']), 'dibuat');
$count = array_fill_keys(array_keys(Live_export_match::STATUS), 0);
if ( ! $shopee) foreach ($match as $r) $count[$r['status']]++;
$flags = Live_export_match::flags($sum['platform'], $match);
?>
<dl class="grid grid-cols-2 gap-x-4 gap-y-3 sm:grid-cols-3" data-export-sum>
	<?php foreach ($items as $it): ?>
		<div class="min-w-0">
			<dt class="text-xs text-ink-600"><?= html_escape($it[0]) ?></dt>
			<dd class="mt-0.5 font-semibold tabular text-ink-900" data-export-value="<?= $it[2] ?>"><?= $it[1] ?></dd>
		</div>
	<?php endforeach; ?>
</dl>

<div class="mt-4 rounded-lg border border-line-200 px-4 py-3" data-export-match="<?= $flags ?>">
	<p class="flex items-center gap-2 text-sm font-semibold text-ink-900">
		<?php if ($flags): ?>
			<span class="inline-flex shrink-0 items-center gap-1 whitespace-nowrap rounded bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-900"><?= icon('warning', 'h-3.5 w-3.5') ?> <?= $flags ?> tanda</span>
		<?php else: ?>
			<span class="inline-flex shrink-0 items-center gap-1 whitespace-nowrap rounded bg-brand-mint-50 px-2 py-0.5 text-xs font-medium text-brand-mint-800"><?= icon('check', 'h-3.5 w-3.5') ?> Cocok</span>
		<?php endif; ?>
		Pencocokan dengan laporan harian
	</p>
	<?php if ($shopee): ?>
		<ul class="mt-2 space-y-1 text-sm text-ink-700">
			<li class="<?= in_array('sesi', $match['tanda'], TRUE) ? 'text-amber-900' : '' ?>" data-export-check="sesi">Jumlah live: ekspor <b class="tabular"><?= angka($match['sesi_ekspor']) ?></b>, laporan BA <b class="tabular"><?= angka($match['sesi_laporan']) ?></b></li>
			<li class="<?= in_array('durasi', $match['tanda'], TRUE) ? 'text-amber-900' : '' ?>" data-export-check="durasi">Total durasi: ekspor <b class="tabular"><?= jam_menit($match['durasi_ekspor']) ?></b>, laporan BA <b class="tabular"><?= jam_menit($match['durasi_laporan']) ?></b> (batas beda <?= Live_export_match::PERCENT ?>%)</li>
		</ul>
	<?php else: ?>
		<ul class="mt-2 grid grid-cols-1 gap-1 text-sm text-ink-700 sm:grid-cols-2">
			<?php foreach (Live_export_match::STATUS as $key => $label): ?>
				<li class="<?= $key !== 'cocok' && $count[$key] ? 'text-amber-900' : '' ?>" data-export-count="<?= $key ?>"><?= $label ?>: <b class="tabular"><?= angka($count[$key]) ?></b></li>
			<?php endforeach; ?>
		</ul>
		<p class="mt-2 text-xs text-ink-600">Sesi dipasangkan bila jam mulainya selisih ≤ <?= Live_export_match::WINDOW / 60 ?> menit; durasi dianggap berbeda bila selisih &gt; <?= Live_export_match::DURATION_GAP / 60 ?> menit.</p>
	<?php endif; ?>
</div>
