<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Kartu "Mulai menghilang" (pembeli online yang belum belanja lagi lebih dari 2× jarak biasanya & GONE_DAYS hari, keadaan hari ini) di tab Pelanggan
 * Analitik (PR 7A; revisi UI 28 Des 2026: > 90 hari tanpa belanja = batang abu-abu + lencana). Variabel: $gone (jumlah), $gone_rows (belanja terbesar dulu; kosong = nama tidak
 * boleh dilihat — tanpa izin pdc.online), $gone_all (URL daftar lengkap di Pembeli Online, '' = tanpa tombol)
 */
$day  = function ($t) { return tanggal_indo($t, 'short').' '.date('Y', strtotime($t)); };
$ago  = function ($t) { return (int) round((strtotime(date('Y-m-d')) - strtotime(substr($t, 0, 10))) / 86400); };
$span = $gone_rows ? max(array_map(function ($b) use ($ago) { return $ago($b['pesanan_terakhir']); }, $gone_rows)) * 1.1 : 1;
?>
<section class="<?= UI_CARD ?> flex min-w-0 flex-col" aria-labelledby="online-an-gone-title" data-online-an-gone>
	<div class="flex items-start justify-between gap-3 border-b border-line-200 px-5 py-4">
		<div class="min-w-0">
			<h2 id="online-an-gone-title" class="text-base font-semibold text-ink-900">Mulai menghilang
				<span class="tabular text-accent-strong" data-online-an-gone-count><?= angka($gone) ?></span></h2>
			<p class="text-sm text-ink-600">pembeli online · lewat 2× jarak biasanya &amp; <?= Online_buyer_model::GONE_DAYS ?> hari · belanja terbesar dulu</p>
		</div>
		<?php if ($gone && $gone_all): ?>
			<a href="<?= $gone_all ?>" class="<?= UI_BTN ?> shrink-0 print:hidden" data-online-an-gone-all>Lihat semua</a>
		<?php endif; ?>
	</div>
	<?php if ( ! $gone): ?>
		<?= empty_state('Tidak ada yang mulai menghilang', 'Pembeli dengan minimal 3 hari belanja masih belanja sesuai jaraknya.', 'users') ?>
	<?php elseif ( ! $gone_rows): ?>
		<p class="px-5 py-4 text-sm text-ink-700" data-online-an-gone-private>Daftar nama pembeli hanya untuk tim Pembeli Online.</p>
	<?php else: ?>
		<ul class="flex-1 divide-y divide-line-100">
			<?php foreach ($gone_rows as $b): $n = $ago($b['pesanan_terakhir']); $old = $n > 90;   // lencana "> 90 hari" dari rancangan 28 Des 2026 ?>
				<li class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-4 px-5 py-3" data-online-an-gone-row="<?= $b['id'] ?>">
					<div class="min-w-0">
						<p><a href="<?= site_url('pdc/online/'.$b['id']) ?>" class="font-medium text-ink-900 hover:text-accent-strong"><?=
							html_escape(Online_profile_model::name($b)) ?></a><?php if ($old): ?>
							<span class="ml-1 whitespace-nowrap rounded-full bg-line-100 px-2 py-0.5 text-xs font-medium text-ink-700" data-online-an-gone-old>&gt; 90 hari</span><?php
							endif; if ((int) $b['hari'] === 3): ?>
							<span class="ml-1 rounded bg-line-100 px-1.5 py-0.5 text-xs font-medium text-ink-700" title="Baru 3 hari belanja: jarak biasanya belum pasti"
								data-online-an-gone-thin>data tipis</span><?php endif; ?></p>
						<div class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1">
							<span class="relative h-2 min-w-[6rem] flex-1 rounded-full bg-line-100" aria-hidden="true">
								<span class="absolute inset-y-0 left-0 rounded-full <?= $old ? 'bg-line-500/60' : 'bg-accent' ?>"
									style="width: <?= min(100, round($n * 100 / $span, 1)) ?>%"></span>
								<span class="absolute -inset-y-1 w-0.5 rounded bg-ink-900" style="left: <?= min(100, round($b['jarak'] * 100 / $span, 1)) ?>%"></span>
							</span>
							<span class="whitespace-nowrap text-xs font-medium tabular text-ink-700">tiap <?= angka($b['jarak']) ?> hr · sudah <?= angka($n) ?> hr</span>
						</div>
						<p class="mt-1 text-xs text-ink-600"><?= Online_buyer_filter::PLATFORMS[$b['platform']] ?> · terakhir <?= $day($b['pesanan_terakhir']) ?></p>
					</div>
					<p class="text-right"><span class="block font-semibold tabular text-ink-900"><?= rupiah_singkat($b['total_belanja']) ?></span>
						<span class="text-xs text-ink-600"><?= angka($b['jumlah_pesanan']) ?>× belanja</span></p>
				</li>
			<?php endforeach; ?>
		</ul>
		<p class="border-t border-line-200 px-5 py-3 text-xs text-ink-600">Garis hitam = jarak biasanya · batang = sudah berapa hari tidak belanja.</p>
	<?php endif; ?>
</section>
