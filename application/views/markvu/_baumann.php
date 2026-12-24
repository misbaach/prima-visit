<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Kartu tipe kulit Baumann satu sisi (Tahap 3B, di dalam markvu/_sisi). Variabel: $b (Markvu_full_report::_baumann — tipe mis.
 * OSPW, nama, skala huruf => nama/nilai/batas, kesimpulan, perhatian, saran). Tiap sumbu menampilkan dua kutubnya; kutub yang
 * masuk tipe ditandai (teks "terpilih", tidak hanya warna).
 */
$axes  = array('Minyak' => array('O', 'D'), 'Sensitivitas' => array('S', 'R'), 'Pigmen' => array('P', 'N'), 'Kerutan' => array('W', 'T'));
$texts = markvu_texts($b);
$pole  = function ($letter) use ($b) {
	if ( ! isset($b['skala'][$letter])) return '<span class="text-ink-500">—</span>';
	$x  = $b['skala'][$letter];
	$on = $b['tipe'] !== '' && strpos($b['tipe'], $letter) !== FALSE;
	return '<span class="'.($on ? 'rounded-md bg-brand-pink-50 px-2 py-1 font-semibold text-ink-900 ring-1 ring-inset ring-accent' : 'px-2 py-1 text-ink-700')
		.'" data-markvu-pole="'.$letter.'"'.($on ? ' data-markvu-pole-on' : '').'>'.html_escape($x['nama']).' ('.$letter.')'
		.($x['nilai'] !== NULL ? ' <b class="tabular">'.(int) $x['nilai'].'</b>' : '').($on ? '<span class="sr-only"> — terpilih</span>' : '').'</span>';
};
?>
<section class="<?= UI_CARD ?> p-5" aria-label="Tipe kulit Baumann" data-markvu-baumann>
	<div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
		<h4 class="text-sm font-semibold text-ink-900">Tipe kulit Baumann</h4>
		<?php if ($b['tipe'] !== ''): ?><span class="text-2xl font-semibold tracking-widest text-ink-900" data-markvu-baumann-type><?= html_escape($b['tipe']) ?></span><?php endif; ?>
		<?php if ($b['nama'] !== ''): ?><span class="text-sm text-ink-600"><?= html_escape($b['nama']) ?></span><?php endif; ?>
	</div>
	<ul class="mt-4 grid grid-cols-1 gap-2 text-sm sm:grid-cols-2">
		<?php foreach ($axes as $axis => $pair): ?>
			<li class="rounded-lg border border-line-200 p-3" data-markvu-axis="<?= $pair[0].$pair[1] ?>">
				<p class="text-xs font-medium text-ink-600"><?= $axis ?></p>
				<p class="mt-1.5 flex flex-wrap items-center gap-2"><?= $pole($pair[0]) ?><span class="text-ink-500" aria-hidden="true">·</span><?= $pole($pair[1]) ?></p>
			</li>
		<?php endforeach; ?>
	</ul>
	<?php if ($texts !== ''): ?><div class="mt-4 space-y-4"><?= $texts ?></div><?php endif; ?>
</section>
