<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Kartu "Yang perlu diperhatikan" (Laporan Analitik, PR 2B; butir pembeli online PR 3). Variabel: $attention
 * (Sales_channel_model::attention), $url (kanal → URL Laporan), $query (periode), $dot, $span (kelas lebar kolom), $exec
 * (tampilan eksekutif, PR 4: "Hal penting", maks. 3, tanpa tombol). Revisi UI R3: lencana angka berwarna di kiri (nada butir), tag kanal
 * sebaris dengan judul.
 */
$tags = Sales_channel::GROUPS + array(Sales_channel::ALL => 'Semua kanal');
$tag  = function ($t) use ($tags, $dot) {
	return ($t === Sales_channel::ALL ? '' : $dot($t)).(isset($tags[$t]) ? $tags[$t] : Sales_channel::label($t));
};
$go   = function (array $a) use ($url, $query) {
	list($kind, $arg) = explode(':', $a['link'].':');
	if ($kind === 'kanal') return array($url($arg), 'Lihat '.Sales_channel::label($arg));
	if ($kind === 'pembeli') return array(site_url('pdc/online').'?'.http_build_query(array_filter(array('pembeli' => $arg,
		'kanal' => isset(Online_buyer_filter::PLATFORMS[$a['tag']]) ? $a['tag'] : '', 'urut' => $arg === 'menghilang' ? 'belanja' : ''), 'strlen')), 'Lihat pembeli');
	$to = array('toko' => array(site_url('analitik/laporan/tim').'?'.http_build_query($query), 'Lihat toko'), 'dampak' => array('#online-an-compare', 'Lihat dampak'),
		'kembali' => array('#al-loyal-title', 'Lihat pelanggan'), 'sinkron' => array(site_url('pdc/pengaturan/sinkronisasi'), 'Cek sinkron'));
	return $kind === '' ? NULL : $to[$kind];
};
$tone = array('turun' => 'bg-brand-pink-50 text-brand-pink-800', 'naik' => 'bg-brand-mint-50 text-brand-mint-800',
	'netral' => 'bg-line-100 text-ink-900', 'peringatan' => 'bg-amber-100 text-amber-900');
?>
<section class="<?= UI_CARD ?> min-w-0 <?= $span ?>" aria-labelledby="al-attn-title" data-al-attention>
	<div class="flex flex-wrap items-baseline gap-x-3 border-b border-line-200 px-5 py-4">
		<h2 id="al-attn-title" class="text-base font-semibold text-ink-900"><?= $exec ? 'Hal penting' : 'Yang perlu diperhatikan' ?></h2>
		<p class="text-sm text-ink-600">dibanding periode sebelumnya · keputusan tetap di tim</p>
	</div>
	<?php if ( ! $attention): ?>
		<p class="px-5 py-4 text-sm text-ink-600" data-al-attn-empty>Tidak ada yang perlu diperhatikan di periode ini.</p>
	<?php else: ?>
		<ul class="divide-y divide-line-100">
			<?php foreach ($exec ? array_slice($attention, 0, 3) : $attention as $a): $btn = $exec ? NULL : $go($a); ?>
				<li class="flex flex-wrap items-center gap-x-4 gap-y-2 px-5 py-3 sm:flex-nowrap" data-al-attn="<?= html_escape($a['link'] ?: 'info') ?>">
					<span class="grid h-11 w-[4.5rem] shrink-0 place-items-center rounded-md text-base font-semibold tabular <?= $tone[$a['nada']] ?>"
						data-al-attn-badge="<?= $a['nada'] ?>"><?= $a['angka'] !== '' ? $a['angka'] : icon('warning', 'h-5 w-5') ?></span>
					<div class="min-w-0 flex-1 basis-56">
						<div class="flex flex-wrap items-center gap-x-2 gap-y-1">
							<span class="inline-flex shrink-0 items-center gap-1.5 rounded bg-line-100 px-1.5 py-0.5 text-xs font-medium text-ink-700"><?=
								$tag($a['tag']) ?></span>
							<p class="font-semibold text-ink-900"><?= html_escape($a['judul']) ?></p>
						</div>
						<p class="mt-0.5 text-sm text-ink-600"><?= html_escape($a['teks']) ?></p>
					</div>
					<?php if ($btn): ?><a href="<?= $btn[0] ?>" class="<?= UI_BTN ?> shrink-0 max-sm:ml-[5.5rem] print:hidden"><?= $btn[1] ?></a><?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</section>
