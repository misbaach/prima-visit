<?php 

defined('BASEPATH') OR exit('No direct script access allowed');

$tone = array(
	'masuk'   => array('bg-brand-mint-50 text-brand-mint-700', 'plus', 'bg-brand-mint-50 text-brand-mint-800'),
	'terjual' => array('bg-line-100 text-ink-600', 'bag', 'bg-line-100 text-ink-700'),
	'opname'  => array('bg-brand-peach-50 text-brand-peach-700', 'adjust', 'bg-brand-peach-50 text-brand-peach-800'),
);
$day_label = function ($day) {
	$when = $day === date('Y-m-d') ? 'Hari ini' : ($day === date('Y-m-d', strtotime('-1 day')) ? 'Kemarin' : substr(tanggal_indo($day), 0, strpos(tanggal_indo($day), ',')));
	return $when.' · '.tanggal_indo($day, 'short').(substr($day, 0, 4) === date('Y') ? '' : ' '.substr($day, 0, 4));
};
$prev_day = NULL;
foreach ($movements as $m):
	$day = substr($m['waktu'], 0, 10);
	if ($day !== $prev_day): $prev_day = $day; ?>
		<li class="sticky top-16 z-[1] border-b border-line-100 bg-paper/95 px-5 py-1.5 text-xs font-semibold text-ink-600 backdrop-blur" data-mv-day="<?= $day ?>"><?= $day_label($day) ?></li>
	<?php endif;
	list($tile, $ic, $badge) = $tone[$m['tipe']];
	$in   = $m['jenis_pergerakan'] === 'Masuk';
	$ref  = $m['tipe'] === 'terjual' ? 'LogBook #'.$m['referensi_id'] : ($m['surat_nomor'] ? 'Surat '.$m['surat_nomor'] : '');
	$note = $m['catatan'] !== NULL && $m['catatan'] !== '' ? $m['catatan'] : ''; ?>
	<li class="flex items-center gap-3 px-5 py-3" data-mv data-mv-id="<?= (int) $m['id'] ?>" data-mv-type="<?= $m['tipe'] ?>">
		<span class="grid h-9 w-9 shrink-0 place-items-center rounded-lg <?= $tile ?>" aria-hidden="true"><?= icon($ic, 'h-4 w-4') ?></span>
		<div class="min-w-0 flex-1">
			<p class="truncate text-sm font-medium text-ink-900" title="<?= html_escape($m['produk']) ?>"><?= html_escape(nama_ringkas($m['produk'])) ?></p>
			<p class="mt-0.5 flex flex-wrap items-center gap-x-1.5 gap-y-0.5 text-xs text-ink-600">
				<span class="rounded px-1.5 py-px font-medium <?= $badge ?>"><?= Stock_presenter::movement_label($m['sumber'], $m['jenis']) ?></span>
				<?php if ($ref !== ''): ?><span><?= html_escape($ref) ?></span><span aria-hidden="true">·</span><?php endif; ?>
				<span><?= html_escape($m['oleh']) ?></span><span aria-hidden="true">·</span><span class="tabular"><?= substr($m['waktu'], 11, 5) ?></span>
			</p>
			<?php if ($note !== '' && $m['tipe'] !== 'terjual'): ?><p class="mt-0.5 truncate text-xs italic text-ink-600" title="<?= html_escape($note) ?>">“<?= html_escape($note) ?>”</p><?php endif; ?>
		</div>
		<div class="shrink-0 text-right">
			<p class="text-base font-semibold tabular <?= $in ? 'text-brand-mint-800' : 'text-ink-900' ?>"><span class="sr-only"><?= $in ? 'bertambah' : 'berkurang' ?> </span><?= $in ? '+' : '−' ?><?= number_format((int) $m['jumlah'], 0, ',', '.') ?></p>
			<?php if (isset($m['sisa'])): ?><p class="text-xs text-ink-600 tabular">sisa <?= number_format((int) $m['sisa'], 0, ',', '.') ?></p><?php endif; ?>
		</div>
	</li>
<?php endforeach; ?>
