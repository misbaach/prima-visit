<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Riwayat tester di toko ini (Tester_audit_model::for_request) — angka pembanding untuk penyetuju, tanpa tanda merah/tuduhan.
 * Dipakai di halaman surat (permohonan/lihat) dan halaman link TTD Manager Retail (ttd/index). Variabel: $audit, $class (opsional)
 */
$short = function ($dt) { return tanggal_indo(substr($dt, 0, 10), 'short'); };
$reasons = Stock_request_model::TESTER_REASONS;
?>
<section class="<?= UI_CARD ?> <?= isset($class) ? $class : '' ?>" aria-labelledby="tester-audit-title" data-tester-audit>
	<div class="border-b border-line-200 px-5 py-4">
		<h2 id="tester-audit-title" class="flex items-center gap-2 text-base font-semibold text-ink-900"><?= icon('beaker', 'h-5 w-5 text-ink-500') ?> Riwayat tester di toko ini</h2>
		<p class="mt-1 text-xs text-ink-600">Bahan pertimbangan dari surat & LogBook sebelumnya — bukan tuduhan. Tester tumpah atau rusak juga membuat umurnya pendek.</p>
	</div>
	<ul class="divide-y divide-line-100">
		<?php foreach ($audit as $a): $b = $a['pembanding']; ?>
			<li class="px-5 py-4" data-tester-audit-item>
				<p class="flex flex-wrap items-center gap-2 text-sm font-medium text-ink-900"><?= html_escape($a['produk']) ?>
					<?php if ($a['alasan']): ?><span class="rounded bg-line-100 px-1.5 py-0.5 text-xs font-medium text-ink-700" data-audit-alasan><?= html_escape($reasons[$a['alasan']]) ?></span><?php endif; ?>
				</p>
				<dl class="mt-2 grid grid-cols-3 gap-2 text-center">
					<div class="rounded-md bg-paper p-2">
						<dt class="text-xs text-ink-600">Tester sebelumnya</dt>
						<dd class="mt-0.5 text-sm font-semibold text-ink-900 tabular" data-audit-hari><?= $a['sebelumnya'] ? $a['hari'].' hari lalu' : 'Belum ada' ?></dd>
						<?php if ($a['sebelumnya']): ?><dd class="text-xs text-ink-600"><?= $short($a['sebelumnya']) ?></dd><?php endif; ?>
					</div>
					<div class="rounded-md bg-paper p-2">
						<dt class="text-xs text-ink-600">Dicoba customer</dt>
						<dd class="mt-0.5 text-sm font-semibold text-ink-900 tabular" data-audit-dicoba><?= $a['sebelumnya'] ? $a['dicoba'].' customer' : '—' ?></dd>
						<dd class="text-xs text-ink-600">sejak tester sebelumnya</dd>
					</div>
					<div class="rounded-md bg-paper p-2">
						<dt class="text-xs text-ink-600">Diajukan</dt>
						<dd class="mt-0.5 text-sm font-semibold text-ink-900 tabular" data-audit-pengajuan><?= (int) $a['pengajuan'] ?>×</dd>
						<dd class="text-xs text-ink-600">90 hari terakhir</dd>
					</div>
				</dl>
				<p class="mt-2 text-xs text-ink-700" data-audit-kondisi>Kondisi terakhir dicek: <?= $a['kondisi'] ? '<b class="font-medium">'.html_escape($a['kondisi']['isi']).'</b> · '.$short($a['kondisi']['dicatat_pada']) : 'belum pernah dicek di Stok Toko' ?></p>
				<p class="mt-1 text-xs text-ink-700" data-audit-pembanding>
					<?php if ($b['hari'] !== NULL): ?>
						Produk ini di semua toko: rata-rata (median) <b class="font-medium"><?= $b['hari'] ?> hari</b> &amp; <b class="font-medium"><?= $b['dicoba'] ?> customer</b> per tester (dari <?= $b['n'] ?> tester).
					<?php else: ?>
						Pembanding antartoko belum cukup (<?= $b['n'] ?> dari minimal <?= Tester_audit_model::MIN_CYCLES ?> tester tercatat setahun terakhir).
					<?php endif; ?>
				</p>
			</li>
		<?php endforeach; ?>
	</ul>
</section>
