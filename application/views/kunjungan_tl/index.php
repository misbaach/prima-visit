<?php defined('BASEPATH') OR exit('No direct script access allowed');
/** Variabel: $active (kunjungan berjalan|NULL), $today_store (id toko hari ini TL, 0 = belum), $sections (bagian checklist tersimpan, Tl_checklist_model::sections_of), $stores (toko aktif di wilayah TL), $recent */
$missing = $active ? Tl_checklist_model::missing($sections) : array();
?>

<?= page_header('Kunjungan Toko', tanggal_indo($today).' · Check-in saat tiba di toko → isi checklist kunjungan → check-out') ?>

<div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
	<div class="space-y-6 lg:col-span-2">
		<?php if ($active): ?>
		<section class="<?= UI_CARD ?>" aria-labelledby="tlv-aktif">
			<div class="flex flex-wrap items-start justify-between gap-3 border-b border-line-200 px-5 py-4">
				<div class="min-w-0">
					<p class="text-xs font-semibold text-ink-600">Sedang berkunjung</p>
					<h2 id="tlv-aktif" class="mt-1 text-lg font-semibold text-ink-900"><?= html_escape($active['toko']) ?></h2>
					<p class="text-sm text-ink-600"><?= html_escape($active['retailer']) ?> · <?= html_escape($active['kota']) ?></p>
					<?php if ($active['alamat']): ?><p class="mt-1 flex items-start gap-1.5 text-sm text-ink-600"><?= icon('map-pin', 'mt-0.5 h-4 w-4 shrink-0') ?><?= html_escape($active['alamat']) ?></p><?php endif; ?>
				</div>
				<div class="text-right">
					<?= status_badge('Berjalan') ?>
					<p class="mt-1 text-sm text-ink-600 tabular">Check-in <?= $active['check_in'] ?><?= $active['tanggal'] !== $today ? ', '.tanggal_indo($active['tanggal'], 'short') : '' ?></p>
				</div>
			</div>
			<!-- Kemajuan checklist + check-out (aktif setelah semua bagian wajib tersimpan) -->
			<div class="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-center sm:justify-between" data-checklist-progress>
				<p class="text-sm text-ink-700" data-progress-text role="status" aria-live="polite"><?= $missing ? 'Belum lengkap: '.html_escape(implode(', ', $missing)).'.' : 'Semua bagian wajib sudah tersimpan — siap check-out.' ?></p>
				<form action="<?= site_url('kunjungan-tl/check_out') ?>" data-ajax-form data-checkout-form class="shrink-0">
					<button type="submit" class="<?= UI_BTN_PRIMARY ?> w-full sm:w-auto" <?= $missing ? 'disabled' : '' ?> data-checkout-btn><?= icon('stop', 'h-4 w-4') ?> Selesai &amp; Check-out</button>
				</form>
			</div>
		</section>

		<!-- Checklist kunjungan: tiap bagian disimpan sendiri -->
		<div class="space-y-3" data-checklist>
			<?php $no = 0; foreach (Tl_checklist_model::SECTIONS as $key => $def): $no++; ?>
				<?php $this->load->view('kunjungan_tl/_bagian', array('key' => $key, 'def' => $def, 'saved' => isset($sections[$key]) ? $sections[$key] : NULL, 'no' => $no, 'visit_id' => $active['id'])); ?>
			<?php endforeach; ?>
		</div>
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
						<?php foreach ($stores as $s): ?><option value="<?= $s['id'] ?>"<?= $s['id'] === $today_store ? ' selected' : '' ?>><?= html_escape($s['nama_toko'].' — '.$s['nama_retailer']) ?></option><?php endforeach; ?>
					</select>
					<?php if (isset($stores[$today_store])): ?><p class="<?= UI_HELP ?>" data-tlv-today>Terisi otomatis dari toko hari ini. Check-in di toko lain juga mengganti toko hari ini.</p><?php endif; ?>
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
							<a href="<?= site_url('kunjungan-tl/lihat/'.$v['id']) ?>" class="truncate font-medium text-ink-900 hover:text-accent-strong"><?= html_escape($v['toko']) ?></a>
							<?= $v['nilai'] ? status_badge($v['nilai']) : status_badge($v['status']) ?>
						</div>
						<p class="mt-0.5 text-xs text-ink-600 tabular"><?= tanggal_indo($v['tanggal'], 'day') ?>, <?= tanggal_indo($v['tanggal'], 'short') ?> · <?= $v['check_in'] ?>–<?= $v['status'] === 'Ditutup Otomatis' ? 'auto' : $v['check_out'] ?></p>
						<?php if ($v['skor'] !== NULL): ?><p class="mt-0.5 text-xs text-ink-600">Skor <span class="font-semibold tabular text-ink-900"><?= (int) $v['skor'] ?>%</span></p><?php endif; ?>
						<?php if ($v['catatan']): ?><p class="mt-1 line-clamp-2 text-ink-700"><?= html_escape($v['catatan']) ?></p><?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
			<?php endif; ?>
		</section>
	</aside>
</div>
<?= page_script('photo-input') ?>
<?= page_script('kunjungan-tl') ?>
