<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Penjual Jubelio Primaderma Center (Pdc_penjual::index, migrasi 078). Variabel: $rows (Pdc_salesman_model::salesmen),
 * $accounts (akun aktif peran PDC), $unread (order yang penjualnya belum disusul sinkron)
 */
$active = array_map('intval', array_column($accounts, 'id'));
$day = function ($date) { return $date ? tanggal_indo($date, 'short').' '.date('Y', strtotime($date)) : '—'; };
?>

<?= page_header('Penjual Jubelio', 'Tautkan penjual/kasir di Jubelio ke akun Primaderma Center agar penjualannya tergabung dengan follow up akun itu.') ?>

<?php if ($unread): ?>
	<p class="mb-4 flex items-start gap-2 rounded-lg border border-line-200 bg-white px-4 py-3 text-sm text-ink-700" data-salesman-unread>
		<?= icon('clock', 'mt-0.5 h-4 w-4 shrink-0 text-ink-500') ?>
		<span><strong class="font-semibold tabular text-ink-900"><?= angka($unread) ?></strong> transaksi lama belum dibaca penjualnya.
			Sinkron Jubelio menyusulnya bertahap (±100 per sinkron), jadi daftar & angka di bawah masih bisa bertambah.</span>
	</p>
<?php endif; ?>

<section class="<?= UI_CARD ?>">
	<?php if ( ! $rows): ?>
		<?= empty_state('Belum ada penjual', 'Penjual muncul sendiri saat sinkron Jubelio membaca transaksi yang memilih penjual.', 'users') ?>
	<?php else: ?>
	<div class="<?= UI_TABLE_WRAP ?>">
		<table data-cards class="min-w-full divide-y divide-line-100 text-sm" data-salesman-table>
			<thead class="bg-paper">
				<tr>
					<th scope="col" data-card="title" class="<?= UI_TH ?>">Penjual di Jubelio</th>
					<th scope="col" class="<?= UI_TH ?> text-right">Transaksi</th>
					<th scope="col" class="<?= UI_TH ?>">Terakhir menjual</th>
					<th scope="col" data-card="actions" class="<?= UI_TH ?>">Akun Primaderma Center</th>
				</tr>
			</thead>
			<tbody class="divide-y divide-line-100">
				<?php foreach ($rows as $r): $sid = (int) $r['salesmen_id']; ?>
					<tr class="align-top" data-salesman-row="<?= $sid ?>">
						<td class="<?= UI_TD ?>">
							<span class="font-medium text-ink-900"><?= html_escape($r['nama']) ?></span>
							<p class="text-xs text-ink-600">ID Jubelio <?= $sid ?></p>
						</td>
						<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-900"><?= angka($r['transaksi']) ?></td>
						<td class="<?= UI_TD ?> whitespace-nowrap"><?= $day($r['terakhir']) ?></td>
						<td class="<?= UI_TD ?>"><div class="w-full">
							<form action="<?= site_url('pdc/penjual/simpan') ?>" method="post" class="flex flex-wrap items-start gap-2" data-ajax-form data-salesman-form>
								<input type="hidden" name="salesmen_id" value="<?= $sid ?>">
								<div class="min-w-0 flex-1 basis-48" data-field>
									<label for="salesman-<?= $sid ?>" class="sr-only">Akun untuk <?= html_escape($r['nama']) ?></label>
									<select id="salesman-<?= $sid ?>" name="user_id" class="<?= UI_FILTER ?>">
										<option value="">— Belum ditautkan —</option>
										<?php foreach ($accounts as $a): ?>
											<option value="<?= (int) $a['id'] ?>" <?= (int) $r['user_id'] === (int) $a['id'] ? 'selected' : '' ?>><?= html_escape($a['nama_lengkap'].' · '.$a['peran']) ?></option>
										<?php endforeach; ?>
									</select>
								</div>
								<button type="submit" class="<?= UI_BTN ?>">Simpan</button>
							</form>
							<?php if ($r['user_id'] && ! in_array((int) $r['user_id'], $active, TRUE)): ?>
								<p class="mt-1 text-xs font-medium text-brand-pink-800" data-salesman-inactive>Masih tertaut ke <?= html_escape($r['akun']) ?> (akun nonaktif) — pilih akun lain atau simpan kosong.</p>
							<?php endif; ?>
							<?php if ($r['ditautkan_pada']): ?>
								<p class="mt-1 text-xs text-ink-600" data-salesman-linked-by>Diatur <?= html_escape($r['ditautkan_oleh'] ?: 'pengguna terhapus') ?> · <?= waktu_lalu($r['ditautkan_pada']) ?></p>
							<?php endif; ?>
						</div></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php endif; ?>
	<p class="border-t border-line-200 px-5 py-3 text-xs text-ink-600">
		Satu akun boleh memegang beberapa penjual Jubelio; angkanya digabung di <a href="<?= site_url('pdc/penjualan') ?>#kinerja" class="font-medium text-ink-900 underline underline-offset-2">Kinerja per penjual</a>.
		Hanya akun aktif peran Primaderma Center yang bisa dipilih.
	</p>
</section>
