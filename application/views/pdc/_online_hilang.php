<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Kartu "Mulai menghilang" (pembeli online yang belum belanja lagi lebih dari 2× jarak biasanya, keadaan hari ini), dipakai Laporan
 * Pembeli Online & tab Pelanggan Analitik (PR 7A). Variabel: $gone (jumlah), $gone_rows (belanja terbesar dulu; kosong = nama tidak
 * boleh dilihat — tanpa izin pdc.online), $gone_all (URL daftar lengkap di Pembeli Online, '' = tanpa tombol), $wide (kelas
 * tambahan, opsional)
 */
$day  = function ($t) { return tanggal_indo($t, 'short').' '.date('Y', strtotime($t)); };
$ago  = function ($t) { return (int) round((strtotime(date('Y-m-d')) - strtotime(substr($t, 0, 10))) / 86400); };
$span = $gone_rows ? max(array_map(function ($b) use ($ago) { return $ago($b['pesanan_terakhir']); }, $gone_rows)) * 1.1 : 1;
?>
<section class="<?= UI_CARD ?> flex min-w-0 flex-col <?= isset($wide) ? $wide : '' ?>" aria-labelledby="online-an-gone-title" data-online-an-gone>
	<div class="flex flex-wrap items-start justify-between gap-3 border-b border-line-200 px-5 py-4">
		<div class="min-w-0">
			<h2 id="online-an-gone-title" class="flex items-center gap-2 text-base font-semibold text-ink-900">Mulai menghilang
				<span class="rounded-full bg-amber-100 px-2 py-0.5 text-sm tabular text-amber-900" data-online-an-gone-count><?= angka($gone) ?></span></h2>
			<p class="text-sm text-ink-600">lewat 2× jarak biasanya · belanja terbesar dulu</p>
		</div>
		<?php if ($gone && $gone_all): ?>
			<a href="<?= $gone_all ?>" class="<?= UI_BTN ?> print:hidden" data-online-an-gone-all>Lihat semua <?= angka($gone) ?></a>
		<?php endif; ?>
	</div>
	<?php if ( ! $gone): ?>
		<?= empty_state('Tidak ada yang mulai menghilang', 'Pembeli dengan minimal 3 hari belanja masih belanja sesuai jaraknya.', 'users') ?>
	<?php elseif ( ! $gone_rows): ?>
		<p class="px-5 py-4 text-sm text-ink-700" data-online-an-gone-private>Daftar nama pembeli hanya untuk tim Pembeli Online.</p>
	<?php else: ?>
		<ul class="flex-1 divide-y divide-line-100">
			<?php foreach ($gone_rows as $b): $n = $ago($b['pesanan_terakhir']); ?>
				<li class="px-5 py-3" data-online-an-gone-row="<?= $b['id'] ?>">
					<div class="flex flex-wrap items-baseline justify-between gap-x-3">
						<p class="min-w-0"><a href="<?= site_url('pdc/online/'.$b['id']) ?>" class="font-medium text-ink-900 hover:text-accent-strong"><?=
							html_escape(Online_profile_model::name($b)) ?></a><?php if ((int) $b['hari'] === 3): ?>
							<span class="ml-1 rounded bg-line-100 px-1.5 py-0.5 text-xs font-medium text-ink-700" title="Baru 3 hari belanja: jarak biasanya belum pasti"
								data-online-an-gone-thin>data tipis</span><?php endif; ?></p>
						<span class="text-sm font-semibold tabular text-ink-900"><?= rupiah_singkat($b['total_belanja']) ?>
							<span class="font-normal text-ink-600">· <?= angka($b['jumlah_pesanan']) ?>× belanja</span></span>
					</div>
					<div class="mt-2 flex items-center gap-3">
						<span class="relative h-2 flex-1 rounded-full bg-line-100" aria-hidden="true">
							<span class="absolute inset-y-0 left-0 rounded-full bg-amber-500" style="width: <?= min(100, round($n * 100 / $span, 1)) ?>%"></span>
							<span class="absolute -inset-y-1 w-0.5 rounded bg-ink-900" style="left: <?= min(100, round($b['jarak'] * 100 / $span, 1)) ?>%"></span>
						</span>
						<span class="whitespace-nowrap text-xs font-medium tabular text-ink-700">tiap <?= angka($b['jarak']) ?> hr · sudah <?= angka($n) ?> hr</span>
					</div>
					<p class="mt-1 text-xs text-ink-600"><?= Online_buyer_filter::PLATFORMS[$b['platform']] ?> · terakhir <?= $day($b['pesanan_terakhir']) ?></p>
				</li>
			<?php endforeach; ?>
		</ul>
		<p class="border-t border-line-200 px-5 py-3 text-xs text-ink-600">Garis hitam = jarak biasanya · batang = sudah berapa hari tidak belanja.</p>
	<?php endif; ?>
</section>
