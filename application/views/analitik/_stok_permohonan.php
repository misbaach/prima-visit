<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Permohonan barang di tab Stok (revisi UI 28 Des 2026): rata-rata lama tiap tahap dibuat → diputuskan → diterima (garis putus =
 * belum ada surat yang sampai tahap itu), total, status surat per toko, lalu kiriman tertahan. Variabel: $permohonan,
 * $permohonan_toko, $terlambat (Retail_stock_analytics_model::report), $open (surat belum diterima & tidak ditolak), $can_requests.
 */
$M     = 'Retail_stock_analytics_model';
$rq    = $permohonan;
$days  = function ($v) { return $v === NULL ? '–' : str_replace('.', ',', (string) $v).' hari'; };
$node  = function ($label, $on) {
	return '<li class="flex w-20 shrink-0 flex-col items-center gap-1.5 text-xs font-semibold text-ink-900"><span class="h-3.5 w-3.5 rounded-full '
		.($on ? 'bg-ink-900' : 'border-2 border-line-300 bg-white').'" aria-hidden="true"></span>'.$label.'</li>';
};
$step  = function ($v, $attr) use ($days) {
	return '<li class="relative h-3.5 flex-1" '.$attr.'><span class="absolute inset-x-0 top-1/2 '.($v === NULL ? 'border-t-2 border-dashed border-line-300'
		: 'h-0.5 -translate-y-1/2 bg-ink-900').'"></span><span class="absolute inset-x-0 bottom-full mb-1 text-center text-sm font-semibold tabular text-ink-900">'
		.$days($v).'</span></li>';
};
?>
<section class="<?= UI_CARD ?> min-w-0" aria-labelledby="an-req-title" data-an-requests="<?= $rq['surat'] ?>">
	<div class="border-b border-line-200 px-5 py-4">
		<h2 id="an-req-title" class="text-base font-semibold text-ink-900">Permohonan barang</h2>
		<p class="text-sm text-ink-600">surat yang dibuat di periode ini · rata-rata lama tiap tahap</p>
	</div>
	<?php if ( ! $rq['surat']): ?>
		<p class="px-5 py-4 text-sm text-ink-600">Tidak ada surat permohonan yang dibuat di periode ini.</p>
	<?php else: ?>
		<div class="px-5 pb-4 pt-9">
			<ol class="flex items-start" aria-label="Rata-rata lama tiap tahap">
				<?= $node('Dibuat', TRUE) ?><?= $step($rq['putus'], 'data-an-req-step="putus"') ?><?= $node('Diputuskan', $rq['putus'] !== NULL) ?>
				<?= $step($rq['kirim'], 'data-an-req-step="kirim"') ?><?= $node('Diterima', $rq['kirim'] !== NULL) ?>
			</ol>
			<p class="mt-3 text-center text-xs text-ink-600" data-an-req-total><?= $rq['total'] === NULL
				? 'Total dibuat → diterima belum bisa dihitung: belum ada surat yang diterima'
				: 'Total dibuat → diterima rata-rata <span class="font-semibold text-ink-900" data-an-cell="total">'.$days($rq['total']).'</span>' ?></p>
		</div>
		<ul class="divide-y divide-line-100 border-t border-line-200">
			<?php foreach ($permohonan_toko as $r): $wait = $r['surat'] - $r['diterima'] - $r['ditolak']; ?>
				<li class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 px-5 py-3 text-sm" data-an-req="<?= html_escape($r['nama']) ?>">
					<span class="min-w-0"><span class="block font-medium text-ink-900"><?= html_escape($r['nama']) ?></span>
						<span class="block text-xs text-ink-600"><?= html_escape($r['kota']) ?></span></span>
					<span class="flex flex-wrap gap-x-4 tabular text-ink-700"><span><?= angka($r['surat']) ?> surat</span>
						<?= $r['diterima'] ? '<span>'.angka($r['diterima']).' diterima</span>' : '' ?>
						<?= $r['ditolak'] ? '<span class="font-medium text-brand-pink-800">'.angka($r['ditolak']).' ditolak</span>' : '' ?>
						<?= $wait ? '<span>'.angka($wait).' belum diterima</span>' : '' ?></span>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
	<?php if ($terlambat['rows']): ?>
		<h3 class="border-t border-line-200 px-5 pt-4 text-sm font-semibold text-ink-900">Disetujui tetapi belum diterima &gt; <?= $M::LATE_DAYS ?> hari</h3>
		<ul class="divide-y divide-line-100 px-5 pb-2 text-sm" data-an-late="<?= $terlambat['total'] ?>">
			<?php foreach ($terlambat['rows'] as $r): ?>
				<li class="flex items-center justify-between gap-3 py-2" data-an-late-item="<?= (int) $r['id'] ?>">
					<span class="min-w-0"><?= $can_requests ? '<a href="'.site_url('permohonan/lihat/'.(int) $r['id']).'" class="font-medium text-ink-900 underline-offset-2 hover:underline">'.html_escape($r['nomor']).'</a>'
						: '<span class="font-medium text-ink-900">'.html_escape($r['nomor']).'</span>' ?>
						<span class="block text-xs text-ink-600"><?= html_escape($r['toko']) ?> · <?= html_escape($r['kota']) ?></span></span>
					<span class="shrink-0 text-sm font-semibold tabular text-brand-pink-800"><?= angka($r['hari']) ?> hari</span>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php if ($terlambat['total'] > count($terlambat['rows'])): ?><p class="border-t border-line-200 px-5 py-3 text-sm text-ink-600">dan <?= angka($terlambat['total'] - count($terlambat['rows'])) ?> surat lainnya.</p><?php endif; ?>
	<?php endif; ?>
</section>
