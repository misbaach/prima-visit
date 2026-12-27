<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Kartu "Yang perlu diperhatikan" (Laporan Analitik, PR 2B). Variabel: $attention (Sales_channel_model::attention), $url (kanal → URL
 * Laporan), $query (periode), $dot, $span (kelas lebar kolom)
 */
$tags = Sales_channel::GROUPS + array(Sales_channel::ALL => 'Semua kanal');
$tag  = function ($t) use ($tags, $dot) {
	return ($t === Sales_channel::ALL ? '' : $dot($t)).(isset($tags[$t]) ? $tags[$t] : Sales_channel::label($t));
};
$go   = function ($link) use ($url, $query) {
	if (strpos($link, 'kanal:') === 0) { $c = substr($link, 6); return array($url($c), 'Lihat '.Sales_channel::label($c)); }
	$to = array('toko' => array(site_url('analitik/toko').'?'.http_build_query($query), 'Toko'), 'dampak' => array('#online-an-compare', 'Lihat dampak'),
		'kembali' => array('#al-loyal-title', 'Lihat pelanggan'));
	return $to[$link];
};
?>
<section class="<?= UI_CARD ?> min-w-0 <?= $span ?>" aria-labelledby="al-attn-title" data-al-attention>
	<div class="flex flex-wrap items-baseline gap-x-3 border-b border-line-200 px-5 py-4">
		<h2 id="al-attn-title" class="text-base font-semibold text-ink-900">Yang perlu diperhatikan</h2>
		<p class="text-sm text-ink-600">dibanding periode sebelumnya · keputusan tetap di tim</p>
	</div>
	<?php if ( ! $attention): ?>
		<p class="px-5 py-4 text-sm text-ink-600" data-al-attn-empty>Tidak ada yang perlu diperhatikan di periode ini.</p>
	<?php else: ?>
		<ul class="divide-y divide-line-100">
			<?php foreach ($attention as $a): list($href, $label) = $go($a['link']); ?>
				<li class="flex flex-wrap items-start gap-x-4 gap-y-2 px-5 py-3 sm:flex-nowrap" data-al-attn="<?= html_escape($a['link']) ?>">
					<span class="inline-flex shrink-0 items-center gap-1.5 rounded bg-line-100 px-2 py-0.5 text-xs font-medium text-ink-700 sm:mt-0.5 sm:w-36"><?= $tag($a['tag']) ?></span>
					<div class="min-w-0 flex-1 basis-60">
						<p class="font-medium text-ink-900"><?= html_escape($a['judul']) ?></p>
						<p class="text-sm text-ink-600"><?= html_escape($a['teks']) ?></p>
					</div>
					<a href="<?= $href ?>" class="<?= UI_BTN ?> shrink-0 print:hidden"><?= $label ?></a>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</section>
