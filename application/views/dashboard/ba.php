<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Dashboard Beauty Advisor (mobile-first).
 * Variabel: $user, $stores, $store (toko aktif BA | NULL), $logbooks, $stok (Stock_model::attention | NULL), $followups, $stats,
 *           $target (Target_model::ba_progress | NULL), $metrics (Target_model::METRICS), $tl_visit (Tl_visit_model::latest_for_store | NULL)
 */
?>

<div>
	<h1 class="text-2xl text-ink-900">Hari ini</h1>
	<p class="mt-1 text-sm text-ink-600"><?= tanggal_indo($today) ?></p>
</div>

<div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-3">
	<div class="space-y-6 lg:col-span-2">

		<!-- Aksi utama: toko hari ini lalu catat customer -->
		<?php if ($store): ?>
			<?php $this->load->view('partials/store_picker', array('url' => 'dashboard', 'note' => 'dipakai di LogBook, Stok, Permohonan & Analisis',
				'class' => '', 'action' => '<a href="'.site_url('logbook/tambah').'" class="'.UI_BTN_PRIMARY.' w-full sm:w-auto">'.icon('plus', 'h-4 w-4').' Input LogBook</a>')); ?>
		<?php else: ?>
			<section class="<?= UI_CARD ?> p-5" data-ba-start>
				<p class="font-medium text-ink-900">Belum ada toko aktif di kotamu</p>
				<p class="text-sm text-ink-600">Minta Admin menambahkan toko agar kamu bisa mencatat LogBook.</p>
			</section>
		<?php endif; ?>

		<!-- Statistik singkat -->
		<section class="grid grid-cols-3 gap-3" aria-label="Ringkasan hari ini">
			<div class="<?= UI_CARD ?> p-4">
				<p class="truncate text-sm text-ink-600">Customer</p>
				<p class="mt-1 text-2xl font-semibold text-ink-900 tabular"><?= $stats['customer'] ?></p>
			</div>
			<div class="<?= UI_CARD ?> p-4">
				<p class="truncate text-sm text-ink-600" title="Produk terjual">Terjual</p>
				<p class="mt-1 text-2xl font-semibold text-ink-900 tabular"><?= $stats['terjual'] ?> <span class="text-sm font-normal text-ink-600">unit</span></p>
			</div>
			<div class="<?= UI_CARD ?> p-4">
				<p class="truncate text-sm text-ink-600" title="Sample terpakai">Sample</p>
				<p class="mt-1 text-2xl font-semibold text-ink-900 tabular"><?= $stats['sample'] ?> <span class="text-sm font-normal text-ink-600">sachet</span></p>
			</div>
		</section>

		<?php if ($target !== NULL):
			$tg = $target['target'];
			$time_pct = round($target['elapsed'] / $target['days_in'] * 100); ?>
		<!-- Target bulan ini -->
		<section class="<?= UI_CARD ?> p-5">
			<div class="flex flex-wrap items-start justify-between gap-2">
				<div>
					<h2 class="text-base font-semibold text-ink-900">Target <?= tanggal_indo($target['periode'], 'bulan') ?></h2>
					<p class="text-sm text-ink-600">Hari ke-<?= $target['elapsed'] ?> dari <?= $target['days_in'] ?> (<?= $time_pct ?>% waktu berjalan)</p>
				</div>
			</div>
			<?php if ( ! $tg): ?>
				<p class="mt-4 rounded-lg bg-paper p-3 text-sm text-ink-600">Belum ada target untukmu bulan ini.</p>
			<?php else: ?>
				<ul class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
					<?php foreach ($metrics as $m => $def):
						if ($tg[$m] === NULL) continue;
						$rv  = $target['real'][$m];
						$pct = $tg[$m] ? min(999, round($rv / $tg[$m] * 100)) : 0; ?>
						<li>
							<div class="flex items-baseline justify-between gap-2 text-sm">
								<span class="text-ink-600"><?= $def['label'] ?></span>
								<span class="tabular text-ink-900"><span class="font-semibold"><?= format_kpi($m, $rv) ?></span><span class="text-ink-500"> / <?= format_kpi($m, $tg[$m]) ?></span></span>
							</div>
							<div class="relative mt-1.5 h-2 rounded-full bg-line-100" role="img" aria-label="Pencapaian <?= $pct ?>%">
								<div class="h-2 rounded-full <?= $pct >= 100 ? 'bg-brand-mint-600' : 'bg-viz-series' ?>" style="width: <?= min(100, $pct) ?>%"></div>
								<?php if ($def['unit'] !== '%' && $time_pct < 100): ?><span class="absolute -top-0.5 h-3 w-px bg-ink-600" style="left: <?= $time_pct ?>%" title="Posisi waktu berjalan"></span><?php endif; ?>
							</div>
							<p class="mt-1 text-xs <?= $pct >= 100 ? 'font-medium text-brand-mint-800' : 'text-ink-600' ?>"><?= $pct >= 100 ? 'Tercapai · ' : '' ?><?= $pct ?>%</p>
							<?php if ($m === 'konsumen'): ?>
								<p class="mt-0.5 text-xs text-ink-600"><b class="font-semibold text-ink-800 tabular"><?= (int) $target['real']['konsumen_baru'] ?></b> baru · <b class="font-semibold text-ink-800 tabular"><?= (int) $target['real']['konsumen_loyal'] ?></b> loyal — customer lama dihitung bila membeli produk</p>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</section>
		<?php endif; ?>

		<!-- LogBook hari ini -->
		<section class="<?= UI_CARD ?>">
			<div class="flex items-center justify-between gap-3 border-b border-line-200 px-5 py-4">
				<div>
					<h2 class="text-base font-semibold text-ink-900">LogBook Hari Ini</h2>
					<p class="text-sm text-ink-600"><?= count($logbooks) ?> customer tercatat</p>
				</div>
				<a href="<?= site_url('logbook/tambah') ?>" class="inline-flex min-h-11 items-center gap-1 rounded-lg bg-brand-pink-50 px-3 py-2 text-sm font-medium text-accent-strong lg:min-h-9 hover:bg-brand-pink-100">
					<?= icon('plus', 'h-4 w-4') ?> Tambah
				</a>
			</div>
			<?php if ( ! $logbooks): ?>
				<?= empty_state('Belum ada LogBook hari ini', 'Catat setiap customer yang kamu layani lewat Input LogBook.', 'book') ?>
			<?php else: ?>
			<ul class="divide-y divide-line-100">
				<?php foreach ($logbooks as $lb): ?>
					<li class="px-5 py-4">
						<div class="flex items-start justify-between gap-3">
							<div class="min-w-0">
								<p class="font-medium text-ink-900"><?= html_escape($lb['nama_customer']) ?></p>
								<p class="mt-0.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-ink-600">
									<span class="inline-flex items-center gap-1"><?= icon('phone', 'h-3.5 w-3.5') ?><?= html_escape($lb['no_hp']) ?></span>
									<span class="inline-flex items-center gap-1 tabular"><?= icon('clock', 'h-3.5 w-3.5') ?><?= $lb['jam_kunjungan'] ?></span>
									<?php if ($lb['kecamatan']): ?><span class="inline-flex items-center gap-1"><?= icon('map-pin', 'h-3.5 w-3.5') ?><?= html_escape($lb['kecamatan']) ?></span><?php endif; ?>
								</p>
							</div>
						</div>
						<p class="mt-2 text-sm text-ink-600"><?= html_escape($lb['topik_edukasi']) ?></p>
						<div class="mt-2 flex flex-wrap gap-1.5">
							<?php foreach ($lb['items_view'] as $it): ?>
								<span class="inline-flex items-center gap-1.5 rounded bg-line-100 px-1.5 py-0.5 text-sm text-ink-700" title="<?= html_escape($it['produk']) ?>"><?= type_badge($it['jenis']) ?> <?= $it['jumlah'] === NULL ? '' : $it['jumlah'].'× ' ?><?= html_escape(nama_ringkas($it['produk'])) ?></span>
							<?php endforeach; ?>
						</div>
					</li>
				<?php endforeach; ?>
			</ul>
			<?php endif; ?>
			<div class="flex flex-wrap items-center justify-between gap-x-3 border-t border-line-200 px-5 py-3">
				<a href="<?= site_url('logbook') ?>" class="<?= UI_LINK ?>">Lihat riwayat LogBook <?= icon('chevron-right', 'h-4 w-4') ?></a>
				<span class="text-xs text-ink-600 tabular" data-month-logbook><?= $stats['month_logbook'] ?> LogBook bulan ini</span>
			</div>
		</section>
	</div>

	<div class="space-y-6">
		<?php if ($tl_visit): ?>
		<!-- Hasil kunjungan Team Leader terakhir di toko aktif: nilai, catatan untuk BA, tindak lanjut (penilaian per butir hanya untuk TL / MR / Admin) -->
		<section class="<?= UI_CARD ?> p-5" aria-labelledby="ba-tlv-title" data-ba-tl-visit>
			<div class="flex items-start justify-between gap-3">
				<div class="min-w-0">
					<h2 id="ba-tlv-title" class="text-base font-semibold text-ink-900">Kunjungan TL terakhir</h2>
					<p class="text-xs text-ink-600"><?= html_escape($tl_visit['tl']) ?> · <?= tanggal_indo($tl_visit['tanggal'], 'short') ?> · <?= html_escape($tl_visit['toko']) ?></p>
				</div>
				<?= status_badge($tl_visit['nilai']) ?>
			</div>
			<p class="mt-3 whitespace-pre-line text-sm text-ink-800"><?= html_escape($tl_visit['catatan_ba']) ?></p>
			<?php if ($tl_visit['tindak_lanjut']): ?>
				<p class="mt-3 rounded-lg bg-brand-peach-50 p-3 text-sm text-brand-peach-900"><b class="font-medium">Tindak lanjut:</b> <?= html_escape($tl_visit['tindak_lanjut']) ?><?= $tl_visit['tenggat'] ? ' · sebelum '.tanggal_indo($tl_visit['tenggat'], 'short') : '' ?></p>
			<?php endif; ?>
		</section>
		<?php endif; ?>

		<!-- Stok toko aktif BA: (1) kondisi tester = tugas BA, (2) stok produk jual = informasi (diurus Admin Wilayah) -->
		<section class="<?= UI_CARD ?>" data-stok-perhatian>
			<div class="border-b border-line-200 px-5 py-4">
				<h2 class="text-base font-semibold text-ink-900">Stok Toko</h2>
				<p class="text-sm text-ink-600"><?= $store ? html_escape($store['nama_toko']) : 'Belum ada toko' ?></p>
			</div>
			<?php if ( ! $stok || ! $stok['ada_produk']): ?>
				<p class="px-5 py-6 text-center text-sm text-ink-600">Belum ada data stok untuk toko ini.</p>
			<?php else:
				$tc = $stok['counts']['Tester'];
				$jc = $stok['counts']['Jual'];
				$t_total  = array_sum($tc);
				$t_dicek  = $t_total - $tc['Belum dicek'];
				$tg = $stok['groups']['Tester'];
				$jg = $stok['groups']['Jual'];
				$pill = 'inline-flex items-center gap-1 rounded-md px-2 py-0.5 text-xs font-medium tabular';
			?>
			<div class="divide-y divide-line-200">
				<!-- 1. Kondisi tester (tugas BA) -->
				<div class="px-5 py-4" data-stok-group="Tester">
					<div class="flex items-center justify-between gap-3">
						<h3 class="flex items-center gap-2 text-sm font-semibold text-ink-900"><?= type_badge('Tester') ?> Kondisi tester</h3>
						<span class="text-sm tabular text-ink-700" data-tester-progress>Sudah dicek <b class="font-semibold text-ink-900"><?= $t_dicek ?></b> dari <?= $t_total ?></span>
					</div>
					<div class="mt-2 h-1.5 rounded-full bg-line-100" role="img" aria-label="<?= $t_dicek ?> dari <?= $t_total ?> tester sudah dicek">
						<div class="h-1.5 rounded-full bg-brand-mint-600" style="width: <?= $t_total ? round($t_dicek / $t_total * 100) : 0 ?>%"></div>
					</div>
					<p class="mt-2 flex flex-wrap gap-1.5" data-tester-counts>
						<span class="<?= $pill ?> bg-brand-mint-50 text-brand-mint-800"><?= icon('check-circle', 'h-3.5 w-3.5') ?> Baik <?= $tc['Baik'] ?></span>
						<span class="<?= $pill ?> <?= $tc['Kurang baik'] ? 'bg-brand-peach-100 text-brand-peach-800' : 'bg-line-100 text-ink-600' ?>"><?= icon('warning', 'h-3.5 w-3.5') ?> Kurang baik <?= $tc['Kurang baik'] ?></span>
						<span class="<?= $pill ?> <?= $tc['Belum dicek'] ? 'bg-brand-cream-100 text-brand-cream-800' : 'bg-line-100 text-ink-600' ?>"><?= icon('clock', 'h-3.5 w-3.5') ?> Belum dicek <?= $tc['Belum dicek'] ?></span>
					</p>
					<?php if ($tc['Belum dicek']): ?>
						<a href="<?= site_url('stok').'?jenis=Tester&status='.rawurlencode('Belum dicek') ?>" class="<?= UI_BTN_PRIMARY ?> mt-3 w-full" data-cek-tester>
							<?= icon('pencil', 'h-4 w-4') ?> Cek <?= $tc['Belum dicek'] ?> tester yang belum dicek
						</a>
					<?php elseif ( ! $tg['total']): ?>
						<p class="mt-3 flex items-center gap-1.5 text-sm text-ink-700"><?= icon('check-circle', 'h-4 w-4 shrink-0 text-brand-mint-700') ?> Semua tester sudah dicek dan dalam kondisi baik.</p>
					<?php endif; ?>
					<?php if ($tg['total']): ?>
						<p class="mt-4 text-xs font-semibold text-ink-600">Perlu diganti / dilaporkan</p>
						<ul class="mt-1.5 space-y-2.5">
							<?php foreach ($tg['items'] as $s): ?>
								<li data-stok-item>
									<p class="truncate text-sm font-medium text-ink-900" title="<?= html_escape($s['nama_produk']) ?>"><?= html_escape(nama_ringkas($s['nama_produk'])) ?></p>
									<p class="mt-1 flex flex-wrap gap-1">
										<?php foreach ($s['masalah'] as $m): ?><span class="rounded bg-brand-peach-100 px-1.5 py-0.5 text-xs font-medium text-brand-peach-800"><?= html_escape($m) ?></span><?php endforeach; ?>
									</p>
								</li>
							<?php endforeach; ?>
						</ul>
						<a href="<?= site_url('stok').'?jenis=Tester&status=perhatian' ?>" class="mt-2 inline-flex min-h-11 lg:min-h-10 items-center gap-1 text-sm font-medium text-accent-strong hover:text-brand-pink-800">
							Lihat semua tester kurang baik<?= $tg['total'] > count($tg['items']) ? ' ('.$tg['total'].')' : '' ?> <?= icon('chevron-right', 'h-4 w-4') ?>
						</a>
					<?php endif; ?>
				</div>

				<!-- 2. Stok produk jual (informasi; stok diurus Admin Wilayah) -->
				<div class="px-5 py-4" data-stok-group="Jual">
					<div class="flex items-center justify-between gap-3">
						<h3 class="flex items-center gap-2 text-sm font-semibold text-ink-900"><?= type_badge('Jual') ?> Stok produk jual</h3>
						<span class="text-xs text-ink-600">info</span>
					</div>
					<p class="mt-2 flex flex-wrap gap-1.5" data-jual-counts>
						<span class="<?= $pill ?> bg-brand-mint-50 text-brand-mint-800">Aman <?= $jc['Aman'] ?></span>
						<span class="<?= $pill ?> <?= $jc['Menipis'] ? 'bg-brand-peach-100 text-brand-peach-800' : 'bg-line-100 text-ink-600' ?>">Menipis <?= $jc['Menipis'] ?></span>
						<span class="<?= $pill ?> <?= $jc['Habis'] ? 'bg-red-50 text-red-700' : 'bg-line-100 text-ink-600' ?>">Habis <?= $jc['Habis'] ?></span>
						<?php if ($jc['Belum diisi']): ?><span class="<?= $pill ?> bg-line-100 text-ink-600">Belum diisi <?= $jc['Belum diisi'] ?></span><?php endif; ?>
					</p>
					<?php if ( ! $jg['total']): ?>
						<p class="mt-3 flex items-center gap-1.5 text-sm text-ink-700"><?= icon('check-circle', 'h-4 w-4 shrink-0 text-brand-mint-700') ?> Tidak ada produk jual yang menipis atau habis.</p>
					<?php else: ?>
						<ul class="mt-3 space-y-2">
							<?php foreach ($jg['items'] as $s): ?>
								<li class="flex items-center justify-between gap-3" data-stok-item>
									<p class="min-w-0 truncate text-sm text-ink-900" title="<?= html_escape($s['nama_produk']) ?>"><?= html_escape(nama_ringkas($s['nama_produk'])) ?></p>
									<span class="flex shrink-0 items-center gap-2"><?= status_badge($s['status']) ?><span class="w-8 text-right text-sm font-semibold tabular text-ink-900"><?= max(0, $s['stok']) ?></span></span>
								</li>
							<?php endforeach; ?>
						</ul>
						<?php if ($jg['total'] > count($jg['items'])): ?>
							<a href="<?= site_url('stok').'?jenis=Jual&status=perhatian' ?>" class="mt-1 inline-flex min-h-11 lg:min-h-10 items-center gap-1 text-sm font-medium text-accent-strong hover:text-brand-pink-800">Lihat semua (<?= $jg['total'] ?>) <?= icon('chevron-right', 'h-4 w-4') ?></a>
						<?php endif; ?>
					<?php endif; ?>
					<p class="mt-3 rounded-md bg-paper px-3 py-2 text-xs text-ink-600">Stok diisi Admin Wilayah. Produk yang habis tidak bisa dicatat sebagai pembelian di LogBook<?= $jg['total'] ? ' — butuh tambahan? <a href="'.site_url('permohonan/buat').'" class="font-medium text-accent-strong underline-offset-2 hover:underline">Ajukan permohonan</a>' : '' ?>.</p>
				</div>
			</div>
			<?php endif; ?>
			<div class="border-t border-line-200 px-5 py-3">
				<a href="<?= site_url('stok') ?>" class="<?= UI_LINK ?>">Semua stok toko <?= icon('chevron-right', 'h-4 w-4') ?></a>
			</div>
		</section>

		<!-- Follow-up -->
		<section class="<?= UI_CARD ?>">
			<div class="border-b border-line-200 px-5 py-4">
				<h2 class="text-base font-semibold text-ink-900">Follow-up Mendatang</h2>
			</div>
			<?php if ( ! $followups): ?>
				<p class="px-5 py-6 text-center text-sm text-ink-600">Tidak ada follow-up terjadwal.</p>
			<?php else: ?>
			<ul class="divide-y divide-line-100">
				<?php foreach ($followups as $f): ?>
					<li class="flex gap-3 px-5 py-3">
						<div class="w-12 shrink-0 rounded-lg bg-brand-pink-50 py-1.5 text-center">
							<p class="text-xs font-medium text-accent"><?= tanggal_indo($f['tanggal'], 'day') ?></p>
							<p class="text-base font-semibold leading-tight text-brand-pink-800"><?= date('j', strtotime($f['tanggal'])) ?></p>
						</div>
						<div class="min-w-0">
							<p class="text-sm font-medium text-ink-900"><?= html_escape($f['customer']) ?></p>
							<p class="text-xs text-ink-600"><?= format_hp($f['hp']) ?></p>
							<p class="mt-0.5 text-sm text-ink-600"><?= html_escape($f['catatan']) ?></p>
						</div>
					</li>
				<?php endforeach; ?>
			</ul>
			<?php endif; ?>
		</section>

	</div>
</div>
