<?php defined('BASEPATH') OR exit('No direct script access allowed');
/** Variabel: $active (kunjungan berjalan|NULL), $stores (toko aktif di wilayah TL), $recent */
?>

<?= page_header('Kunjungan Toko', tanggal_indo($today).' · Check-in saat tiba di toko → check-out dengan catatan hasil kunjungan') ?>

<div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
	<div class="space-y-6 lg:col-span-2">
		<?php if ($active): ?>
		<section class="<?= UI_CARD ?>" aria-labelledby="tlv-aktif">
			<div class="flex flex-wrap items-start justify-between gap-3 border-b border-line-200 px-5 py-4">
				<div class="min-w-0">
					<p class="text-xs font-semibold uppercase tracking-wide text-ink-600">Sedang berkunjung</p>
					<h2 id="tlv-aktif" class="mt-1 text-lg font-semibold text-ink-900"><?= html_escape($active['toko']) ?></h2>
					<p class="text-sm text-ink-600"><?= html_escape($active['retailer']) ?> · <?= html_escape($active['kota']) ?></p>
					<?php if ($active['alamat']): ?><p class="mt-1 flex items-start gap-1.5 text-sm text-ink-600"><?= icon('map-pin', 'mt-0.5 h-4 w-4 shrink-0') ?><?= html_escape($active['alamat']) ?></p><?php endif; ?>
				</div>
				<div class="text-right">
					<?= status_badge('Berjalan') ?>
					<p class="mt-1 text-sm text-ink-600 tabular">Check-in <?= $active['check_in'] ?><?= $active['tanggal'] !== $today ? ', '.tanggal_indo($active['tanggal'], 'short') : '' ?></p>
				</div>
			</div>
			<form action="<?= site_url('kunjungan-tl/check_out') ?>" data-ajax-form class="space-y-4 px-5 py-4">
				<div data-field>
					<label for="catatan" class="<?= UI_LABEL ?>">Catatan kunjungan</label>
					<textarea id="catatan" name="catatan" rows="4" required minlength="5" maxlength="1000" class="<?= UI_INPUT ?>" aria-describedby="catatan-help"
						placeholder="Contoh: display rapi, stok tester habis, BA perlu pendampingan penjualan…"></textarea>
					<p id="catatan-help" class="<?= UI_HELP ?>">Wajib diisi: temuan di toko, kondisi BA/display/stok, dan tindak lanjut. Maks. 1.000 karakter.</p>
				</div>
				<button type="submit" class="<?= UI_BTN_PRIMARY ?> w-full sm:w-auto"><?= icon('stop', 'h-4 w-4') ?> Selesai &amp; Check-out</button>
			</form>
		</section>
		<?php else: ?>
		<section class="<?= UI_CARD ?>" aria-labelledby="tlv-mulai">
			<div class="border-b border-line-200 px-5 py-4">
				<h2 id="tlv-mulai" class="text-base font-semibold text-ink-900">Mulai kunjungan</h2>
				<p class="text-sm text-ink-600">Pilih toko yang Anda datangi, lalu check-in begitu tiba.</p>
			</div>
			<?php if ( ! $stores): ?>
				<?= empty_state('Belum ada toko di wilayah Anda', 'Minta Admin atau Manager Retail menambahkan toko di kota tugas Anda.', 'store') ?>
			<?php else: ?>
			<form action="<?= site_url('kunjungan-tl/check_in') ?>" data-ajax-form class="space-y-4 px-5 py-4">
				<div data-field>
					<label for="store_id" class="<?= UI_LABEL ?>">Toko</label>
					<select id="store_id" name="store_id" required class="<?= UI_INPUT ?>" data-combobox data-placeholder="Cari nama toko atau retailer…">
						<option value="">Pilih toko…</option>
						<?php foreach ($stores as $s): ?><option value="<?= $s['id'] ?>"><?= html_escape($s['nama_toko'].' — '.$s['nama_retailer']) ?></option><?php endforeach; ?>
					</select>
				</div>
				<button type="submit" class="<?= UI_BTN_PRIMARY ?> w-full sm:w-auto"><?= icon('play', 'h-4 w-4') ?> Check-in</button>
			</form>
			<?php endif; ?>
		</section>
		<?php endif; ?>
	</div>

	<aside class="space-y-6">
		<section class="<?= UI_CARD ?>">
			<div class="border-b border-line-200 px-5 py-4">
				<h2 class="text-base font-semibold text-ink-900">Kunjungan Sebelumnya</h2>
				<p class="text-sm text-ink-600">30 hari terakhir</p>
			</div>
			<?php if ( ! $recent): ?>
				<?= empty_state('Belum ada kunjungan', 'Kunjungan yang sudah check-out tampil di sini.', 'clock') ?>
			<?php else: ?>
			<ul class="divide-y divide-line-100">
				<?php foreach ($recent as $v): ?>
					<li class="px-5 py-3 text-sm">
						<div class="flex items-center justify-between gap-2">
							<p class="truncate font-medium text-ink-900"><?= html_escape($v['toko']) ?></p>
							<?= status_badge($v['status']) ?>
						</div>
						<p class="mt-0.5 text-xs text-ink-600 tabular"><?= tanggal_indo($v['tanggal'], 'day') ?>, <?= tanggal_indo($v['tanggal'], 'short') ?> · <?= $v['check_in'] ?>–<?= $v['status'] === 'Ditutup Otomatis' ? 'auto' : $v['check_out'] ?></p>
						<?php if ($v['catatan']): ?><p class="mt-1 line-clamp-2 text-ink-700"><?= html_escape($v['catatan']) ?></p><?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
			<?php endif; ?>
		</section>
	</aside>
</div>
