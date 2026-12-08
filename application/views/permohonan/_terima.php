<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Modal catat penerimaan kiriman + review per produk (Permohonan::terima, migrasi 046). Skrip: assets/js/permohonan-terima.js.
 * Variabel: $r (Stock_request_model::find, status Disetujui, belum diterima)
 */
$jenis_label = array('Tester' => 'Tester', 'Sample' => 'Sample', 'Jual' => 'Produk Jual');
$choices = array(Request_receipt_model::OK => array('Sesuai', 'check-circle'), Request_receipt_model::SHORT => array('Kurang', 'minus-circle'),
	Request_receipt_model::DAMAGED => array('Rusak / ditolak', 'x-circle'));
?>
<div id="receive-modal" class="fixed inset-0 z-50 hidden items-end justify-center bg-ink-900/40 p-0 sm:items-center sm:p-4" data-modal role="dialog" aria-modal="true" aria-labelledby="receive-title">
	<form class="flex max-h-full w-full max-w-xl flex-col rounded-t-lg bg-white shadow-xl sm:rounded-lg" action="<?= site_url('permohonan/terima/'.$r['id']) ?>" data-ajax-form novalidate data-receive-form>
		<div class="flex items-center justify-between border-b border-line-200 px-5 py-4">
			<div class="min-w-0">
				<h3 id="receive-title" class="text-base font-semibold text-ink-900">Catat penerimaan</h3>
				<p class="truncate text-xs text-ink-600">Surat <?= html_escape($r['nomor']) ?> · <?= html_escape($r['nama_toko']) ?></p>
			</div>
			<button type="button" class="<?= UI_ICON_BTN ?>" data-modal-close aria-label="Tutup"><?= icon('x', 'h-5 w-5') ?></button>
		</div>

		<div class="scrollbar-thin space-y-4 overflow-y-auto px-5 py-4">
			<div class="flex flex-wrap items-center justify-between gap-2">
				<p class="text-sm text-ink-700">Periksa tiap produk yang datang, lalu pilih kondisinya.</p>
				<button type="button" class="<?= UI_BTN ?> !min-h-9 px-3 text-xs" data-receive-all><?= icon('check', 'h-4 w-4') ?> Semua sesuai</button>
			</div>

			<ul class="space-y-3">
				<?php foreach ($r['items'] as $it): $n = 'items['.$it['id'].']'; $id = 'rc-'.$it['id']; $max = (int) $it['jumlah'] - 1; ?>
					<li class="rounded-lg border border-line-200 p-3" data-receive-item>
						<fieldset>
							<legend class="w-full">
								<span class="block text-sm font-medium text-ink-900"><?= html_escape(nama_ringkas($it['nama_produk'])) ?></span>
								<span class="block text-xs text-ink-600"><?= $jenis_label[$it['jenis']] ?> · di surat <b class="font-semibold text-ink-900 tabular"><?= number_format((int) $it['jumlah'], 0, ',', '.') ?></b> <?= html_escape($it['satuan']) ?></span>
							</legend>
							<div class="mt-2 grid grid-cols-3 gap-1.5" data-field>
								<?php foreach ($choices as $value => $c): if ($value === Request_receipt_model::SHORT && $max < 0) continue; ?>
									<label class="block cursor-pointer">
										<input type="radio" name="<?= $n ?>[kondisi]" value="<?= $value ?>" class="peer sr-only" data-kondisi>
										<span class="flex min-h-11 items-center justify-center gap-1 rounded-md border border-line-300 px-2 text-center text-xs font-medium text-ink-700 transition-colors hover:bg-paper peer-checked:border-transparent peer-focus-visible:ring-2 peer-focus-visible:ring-accent sm:text-sm
											<?= $value === Request_receipt_model::OK ? 'peer-checked:bg-brand-mint-100 peer-checked:text-brand-mint-800' : ($value === Request_receipt_model::SHORT ? 'peer-checked:bg-brand-peach-100 peer-checked:text-brand-peach-800' : 'peer-checked:bg-brand-pink-100 peer-checked:text-brand-pink-800') ?>"><?= icon($c[1], 'h-4 w-4 shrink-0') ?> <?= $c[0] ?></span>
									</label>
								<?php endforeach; ?>
							</div>
						</fieldset>
						<div class="mt-3 hidden" data-when="Kurang" data-field>
							<label for="<?= $id ?>-qty" class="<?= UI_LABEL ?>">Jumlah yang diterima <span class="text-red-600">*</span></label>
							<div class="flex items-center gap-2">
								<input id="<?= $id ?>-qty" name="<?= $n ?>[jumlah]" type="number" inputmode="numeric" min="0" max="<?= max(0, $max) ?>" step="1" class="<?= UI_INPUT ?> !mt-0 w-28 text-right tabular">
								<span class="text-sm text-ink-600">dari <?= (int) $it['jumlah'] ?> <?= html_escape($it['satuan']) ?></span>
							</div>
						</div>
						<div class="mt-3 hidden" data-when="Kurang Rusak" data-field>
							<label for="<?= $id ?>-why" class="<?= UI_LABEL ?>"><span data-why-label>Keterangan</span> <span class="text-red-600 hidden" data-why-req>*</span></label>
							<input id="<?= $id ?>-why" name="<?= $n ?>[alasan]" type="text" maxlength="255" class="<?= UI_INPUT ?>" placeholder="Mis. kemasan penyok, 2 pcs tidak ada di kardus">
						</div>
					</li>
				<?php endforeach; ?>
			</ul>

			<p class="hidden rounded-lg bg-brand-peach-50 p-3 text-sm text-brand-peach-800" data-receive-followup>
				<?= icon('refresh', 'mr-1 inline h-4 w-4 align-[-3px]') ?> Produk yang kurang / rusak otomatis diajukan ulang lewat <b class="font-semibold">surat susulan</b> — mengikuti persetujuan Team Leader &amp; Manager Retail seperti surat biasa.
			</p>
			<div data-field>
				<label for="rc-catatan" class="<?= UI_LABEL ?>">Catatan <span class="text-xs font-normal text-ink-600">(opsional)</span></label>
				<textarea id="rc-catatan" name="catatan" rows="2" maxlength="500" class="<?= UI_INPUT ?>" placeholder="Mis. diterima dari kurir, kardus basah di satu sisi"></textarea>
			</div>
			<?php $this->load->view('partials/photo_input', array('name' => 'foto_terima', 'label' => 'Foto kiriman', 'optional' => TRUE, 'id' => 'rc-foto',
				'hint' => 'Wajib bila ada produk yang kurang atau rusak: foto barang & kardusnya. Bila semua sesuai, boleh dilewati.', 'attrs' => 'data-receive-photo')); ?>
		</div>

		<div class="flex items-center justify-between gap-2 border-t border-line-200 px-5 py-4 pb-[calc(1rem+env(safe-area-inset-bottom,0px))] sm:pb-4">
			<p class="min-w-0 text-xs text-ink-600" data-receive-summary role="status" aria-live="polite"><?= count($r['items']) ?> produk belum dipilih kondisinya</p>
			<div class="flex shrink-0 gap-2">
				<button type="button" class="<?= UI_BTN ?>" data-modal-close>Batal</button>
				<button type="submit" class="<?= UI_BTN_PRIMARY ?>" data-modal-submit><?= icon('check', 'h-4 w-4') ?> Simpan</button>
			</div>
		</div>
	</form>
</div>
