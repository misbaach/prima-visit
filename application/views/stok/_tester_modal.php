<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Modal kondisi tester di Stok Toko (dipisah dari stok/index.php, revisi UI 25 Des 2026). BA: cek; Admin: penyesuaian (alasan wajib).
 * Variabel: $store, $tester_adjust, $tester_options
 */
?>
<div id="tester-modal" class="fixed inset-0 z-50 hidden items-end justify-center bg-ink-900/40 p-4 sm:items-center" data-modal role="dialog" aria-modal="true" aria-labelledby="tester-title">
	<form class="flex max-h-full w-full max-w-lg flex-col rounded-lg bg-white shadow-xl" action="<?= site_url('stok/kondisi_tester') ?>" data-ajax-form data-reload="false">
		<input type="hidden" name="view_store" value="<?= $store['id'] ?>" data-keep>
		<div class="flex items-center justify-between border-b border-line-200 px-5 py-4">
			<h3 id="tester-title" class="text-base font-semibold text-ink-900" data-modal-title>Kondisi Tester</h3>
			<button type="button" class="<?= UI_ICON_BTN ?>" data-modal-close aria-label="Tutup"><?= icon('x', 'h-5 w-5') ?></button>
		</div>
		<div class="scrollbar-thin space-y-5 overflow-y-auto px-5 py-4">
			<input type="hidden" name="store_id">
			<input type="hidden" name="produk_id">
			<div class="flex items-center gap-3 rounded-lg bg-paper px-3 py-2.5">
				<?= icon('beaker', 'h-5 w-5 shrink-0 text-ink-500') ?>
				<div class="min-w-0 text-sm">
					<p class="truncate font-medium text-ink-900" data-tester-name></p>
					<p class="text-xs text-ink-600"><?= html_escape($store['nama_toko']) ?> · catatan baru menggantikan catatan sebelumnya</p>
				</div>
			</div>
			<?php
			$groups = array(
				'isi'      => array('Isi tester', 'Perkiraan sisa isi tester yang dipajang.'),
				'wadah'    => array('Wadah / kemasan', 'Botol, tube, tutup, pump, dan label.'),
				'kualitas' => array('Kualitas isi', 'Warna, aroma, tekstur, dan tanggal kedaluwarsa.'),
			);
			foreach ($groups as $name => $g): ?>
				<fieldset data-field>
					<legend class="<?= UI_LABEL ?>"><?= $g[0] ?> <span class="text-red-600">*</span></legend>
					<p class="-mt-0.5 mb-2 text-xs text-ink-600"><?= $g[1] ?></p>
					<div class="grid grid-cols-2 gap-2">
						<?php foreach ($tester_options[$name] as $opt => $bobot): ?>
							<label class="flex min-h-11 mouse:lg:min-h-10 cursor-pointer items-center gap-2 rounded-md border border-line-300 px-3 py-2 text-sm text-ink-900 hover:border-line-500 has-[:checked]:border-accent has-[:checked]:bg-brand-pink-50 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-accent">
								<input type="radio" name="<?= $name ?>" value="<?= html_escape($opt) ?>" required class="h-4 w-4 shrink-0">
								<span><?= html_escape($opt) ?></span>
							</label>
						<?php endforeach; ?>
					</div>
				</fieldset>
			<?php endforeach; ?>
			<div data-field>
				<?php if ($tester_adjust): // Admin: kondisi tester yang diubah = penyesuaian, tercatat "Penyesuaian Admin" (migrasi 048) ?>
					<label class="<?= UI_LABEL ?>" for="tc-catatan">Alasan penyesuaian <span class="text-red-600">*</span></label>
					<textarea id="tc-catatan" name="catatan" rows="2" required minlength="5" maxlength="255" class="<?= UI_INPUT ?>" placeholder="Mis. laporan TL: tester sudah diganti saat kunjungan 12 Nov"></textarea>
					<p class="mt-1 text-xs text-ink-600">Tercatat sebagai <b class="font-medium text-ink-900">Penyesuaian Admin</b> di riwayat kondisi tester.</p>
				<?php else: ?>
					<label class="<?= UI_LABEL ?>" for="tc-catatan">Catatan</label>
					<textarea id="tc-catatan" name="catatan" rows="2" maxlength="255" class="<?= UI_INPUT ?>" placeholder="Mis. pump macet, label pudar, sudah minta ganti ke TL"></textarea>
				<?php endif; ?>
			</div>
		</div>
		<div class="flex justify-end gap-2 border-t border-line-200 px-5 py-4">
			<button type="button" class="<?= UI_BTN ?>" data-modal-close>Batal</button>
			<button type="submit" class="<?= UI_BTN_PRIMARY ?>">Simpan kondisi</button>
		</div>
	</form>
</div>
