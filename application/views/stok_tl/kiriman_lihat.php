<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Rincian kiriman PE → TL (Kiriman_tl::lihat, migrasi 125): isi per produk, penerimaan TL (modal permohonan/_terima), selisih kurang /
 * rusak yang diputuskan Admin. Variabel: $k (Tl_shipment_model::find), $can_receive (TL tujuan, masih Dikirim), $can_cancel, $can_decide.
 */
$sent    = $k['status'] === Tl_shipment_model::SENT;
$when    = function ($at) { return tanggal_indo($at, 'short').', '.jam($at); };
$actions = ($can_cancel ? '<button type="button" class="'.UI_BTN_DANGER_OUTLINE.'" data-confirm-title="Batalkan kiriman?" data-confirm-ok="Batalkan kiriman"'
		.' data-confirm="Kiriman '.$k['nomor'].' dihapus dari On Delivery TL. Stok tidak berubah." data-confirm-url="stok-tl/kiriman/batal/'.$k['id'].'"'
		.' data-kiriman-batal>'.icon('x-circle', 'h-4 w-4').' Batalkan</button>' : '')
	.($can_receive ? '<button type="button" class="'.UI_BTN_PRIMARY.'" data-modal-open="#receive-modal" data-kiriman-terima>'.icon('check', 'h-4 w-4')
		.' Konfirmasi penerimaan</button>' : '');
$dt = 'text-xs text-ink-600';
$dd = 'mt-0.5 text-sm text-ink-900';
?>

<?= page_header('Kiriman '.$k['nomor'], 'Sample & tester untuk '.$k['nama_tl'].'.', $actions) ?>

<?php if ($can_receive): ?>
	<p class="mb-6 rounded-lg border border-brand-cream-300 bg-brand-cream-50 px-4 py-3 text-sm text-brand-cream-800" data-kiriman-tunggu>
		Barang sudah sampai? Periksa tiap produk lalu tekan <b class="font-semibold">Konfirmasi penerimaan</b> — stok Anda bertambah sesuai yang diterima.
	</p>
<?php endif; ?>

<section class="<?= UI_CARD ?> mb-6 p-5" aria-label="Informasi kiriman">
	<dl class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
		<div><dt class="<?= $dt ?>">Status</dt><dd class="mt-1" data-kiriman-status><?= status_badge($k['status']) ?></dd></div>
		<div><dt class="<?= $dt ?>">Team Leader</dt><dd class="<?= $dd ?>"><?= html_escape($k['nama_tl']) ?></dd></div>
		<div><dt class="<?= $dt ?>">Dikirim</dt><dd class="<?= $dd ?>"><?= html_escape($k['nama_pengirim'] ?: '—') ?> · <?= $when($k['dikirim_pada']) ?></dd></div>
		<?php if ($k['diterima_pada']): ?>
			<div><dt class="<?= $dt ?>">Diterima</dt><dd class="<?= $dd ?>"><?= html_escape($k['nama_penerima'] ?: '—') ?> · <?= $when($k['diterima_pada']) ?></dd></div>
		<?php elseif ($k['dibatalkan_pada']): ?>
			<div><dt class="<?= $dt ?>">Dibatalkan</dt><dd class="<?= $dd ?>"><?= $when($k['dibatalkan_pada']) ?></dd></div>
		<?php endif; ?>
		<?php if ($k['catatan']): ?>
			<div class="sm:col-span-2"><dt class="<?= $dt ?>">Catatan pengirim</dt><dd class="<?= $dd ?>"><?= html_escape($k['catatan']) ?></dd></div>
		<?php endif; ?>
		<?php if ($k['catatan_terima']): ?>
			<div class="sm:col-span-2"><dt class="<?= $dt ?>">Catatan penerimaan</dt><dd class="<?= $dd ?>"><?= html_escape($k['catatan_terima']) ?></dd></div>
		<?php endif; ?>
		<?php if ($k['foto_terima']): ?>
			<div><dt class="<?= $dt ?>">Foto kiriman</dt><dd class="<?= $dd ?>"><a href="<?= site_url('stok-tl/kiriman/foto/'.$k['id']) ?>" target="_blank" rel="noopener"
				class="font-medium text-accent-strong hover:underline">Lihat foto</a></dd></div>
		<?php endif; ?>
	</dl>
</section>

<section class="<?= UI_CARD ?>" aria-labelledby="kiriman-isi">
	<h2 id="kiriman-isi" class="border-b border-line-200 px-5 py-3 text-base font-semibold text-ink-900">Isi kiriman · <?= count($k['items']) ?> produk ·
		<?= angka(array_sum(array_column($k['items'], 'jumlah'))) ?> pcs</h2>
	<div class="<?= UI_TABLE_WRAP ?>" tabindex="0" role="region" aria-label="Isi kiriman">
		<table data-cards class="min-w-full text-sm" data-kiriman-items>
			<thead class="bg-paper">
				<tr class="border-b border-line-200">
					<th scope="col" data-card="title" class="<?= UI_TH ?>">Produk</th>
					<th scope="col" class="<?= UI_TH ?> text-right">Dikirim</th>
					<th scope="col" class="<?= UI_TH ?> text-right">Diterima</th>
					<th scope="col" class="<?= UI_TH ?>">Kondisi</th>
					<th scope="col" class="<?= UI_TH ?>">Selisih</th>
				</tr>
			</thead>
			<tbody class="divide-y divide-line-100">
				<?php foreach ($k['items'] as $it): $wait = $it['selisih'] === Tl_shipment_model::PENDING; ?>
					<tr data-kiriman-item="<?= $it['produk_id'] ?>">
						<td class="<?= UI_TD ?>">
							<span class="block font-medium text-ink-900"><?= html_escape(nama_ringkas($it['nama_produk'])) ?></span>
							<span class="block text-xs text-ink-600"><?= $it['jenis'] ?> · <span class="font-mono"><?= html_escape($it['kode_barang']) ?></span></span>
						</td>
						<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-800"><?= angka($it['jumlah']) ?> <?= html_escape($it['satuan']) ?></td>
						<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular font-semibold text-ink-900"><?= $it['jumlah_diterima'] !== NULL ? angka($it['jumlah_diterima']) : '—' ?></td>
						<td class="<?= UI_TD ?>">
							<?= $it['kondisi_terima'] ? status_badge($it['kondisi_terima'] === Request_receipt_model::DAMAGED ? 'Rusak / ditolak' : $it['kondisi_terima']) : '<span class="text-xs text-ink-600">'.($sent ? 'Belum diterima' : '—').'</span>' ?>
							<?php if ($it['alasan_terima']): ?><span class="mt-1 block text-xs text-ink-700"><?= html_escape($it['alasan_terima']) ?></span><?php endif; ?>
						</td>
						<td class="<?= UI_TD ?>">
							<?php if ($it['selisih']): ?>
								<?= status_badge($it['selisih']) ?>
								<?php if ($wait && $can_decide): ?>
									<button type="button" class="<?= UI_BTN ?> mt-2 !min-h-9 px-3 text-xs" data-modal-open="#putuskan-modal" data-title="Selisih: <?= html_escape(nama_ringkas($it['nama_produk'])) ?>"
										data-fill="<?= json_attr(array('id' => (int) $it['id'])) ?>" data-kiriman-putuskan><?= icon('check-circle', 'h-4 w-4') ?> Putuskan</button>
								<?php elseif ($wait): ?>
									<span class="mt-1 block text-xs text-ink-600">Menunggu keputusan Admin</span>
								<?php else: ?>
									<span class="mt-1 block text-xs text-ink-600"><?= html_escape($it['nama_pemeriksa'] ?: '—') ?> · <?= $when($it['diperiksa_pada']) ?></span>
									<?php if ($it['catatan_periksa']): ?><span class="block text-xs text-ink-700"><?= html_escape($it['catatan_periksa']) ?></span><?php endif; ?>
								<?php endif; ?>
							<?php else: ?>
								<span class="text-xs text-ink-600">—</span>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<p class="border-t border-line-200 px-5 py-3 text-xs text-ink-600">Produk kurang / rusak tetap masuk stok TL sejumlah yang diterima. Admin memutuskan selisihnya;
		bila jumlah fisik berbeda, Admin mengoreksi lewat Stok TL.</p>
</section>

<?php if ($can_receive): ?>
	<?php $this->load->view('permohonan/_terima', array('r' => $k, 'action' => 'stok-tl/kiriman/terima/'.$k['id'], 'subtitle' => $k['nomor'].' · dari '.($k['nama_pengirim'] ?: 'PE'),
		'qty_label' => 'dikirim', 'followup' => icon('info', 'mr-1 inline h-4 w-4 align-[-3px]')
		.' Produk yang kurang / rusak tetap masuk stok sejumlah yang diterima, lalu diteruskan ke <b class="font-semibold">Admin</b> untuk diputuskan.')); ?>
	<?= page_script('photo-input') ?><?= page_script('permohonan-terima') ?>
<?php endif; ?>

<?php if ($can_decide): ?>
<div id="putuskan-modal" class="fixed inset-0 z-50 hidden items-end justify-center bg-ink-900/40 p-4 sm:items-center" data-modal role="dialog" aria-modal="true" aria-labelledby="putuskan-title">
	<form class="flex max-h-[90vh] w-full max-w-md flex-col rounded-lg bg-white shadow-xl" action="<?= site_url('stok-tl/kiriman/putuskan') ?>" data-ajax-form>
		<input type="hidden" name="id">
		<div class="flex items-center justify-between border-b border-line-200 px-5 py-4">
			<h3 id="putuskan-title" class="text-base font-semibold text-ink-900" data-modal-title>Selisih</h3>
			<button type="button" class="<?= UI_ICON_BTN ?>" data-modal-close aria-label="Tutup"><?= icon('x', 'h-5 w-5') ?></button>
		</div>
		<div class="space-y-4 overflow-y-auto px-5 py-4">
			<fieldset data-field>
				<legend class="<?= UI_LABEL ?>">Keputusan <span class="text-red-600">*</span></legend>
				<div class="mt-2 grid gap-2">
					<label class="flex min-h-11 cursor-pointer items-start gap-3 rounded-lg border border-line-300 p-3 has-[:checked]:border-accent has-[:checked]:bg-brand-pink-50">
						<input type="radio" name="hasil" value="Sesuai" class="mt-1 h-4 w-4 accent-accent">
						<span class="text-sm"><b class="font-medium text-ink-900">Sesuai</b><span class="block text-ink-600">Barang memang kurang / rusak seperti yang dicatat TL.</span></span>
					</label>
					<label class="flex min-h-11 cursor-pointer items-start gap-3 rounded-lg border border-line-300 p-3 has-[:checked]:border-accent has-[:checked]:bg-brand-pink-50">
						<input type="radio" name="hasil" value="Tidak sesuai" class="mt-1 h-4 w-4 accent-accent">
						<span class="text-sm"><b class="font-medium text-ink-900">Tidak sesuai</b><span class="block text-ink-600">Temuan berbeda — tulis temuannya; koreksi stok lewat Stok TL bila perlu.</span></span>
					</label>
				</div>
			</fieldset>
			<div data-field>
				<label for="putuskan-catatan" class="<?= UI_LABEL ?>">Catatan</label>
				<textarea id="putuskan-catatan" name="catatan" rows="3" maxlength="200" class="<?= UI_INPUT ?>" placeholder="Wajib bila tidak sesuai — mis. PE memang mengirim 90"></textarea>
			</div>
		</div>
		<div class="flex justify-end gap-2 border-t border-line-200 px-5 py-4">
			<button type="button" class="<?= UI_BTN ?>" data-modal-close>Batal</button>
			<button type="submit" class="<?= UI_BTN_PRIMARY ?>" data-modal-submit><?= icon('check', 'h-4 w-4') ?> Simpan keputusan</button>
		</div>
	</form>
</div>
<?php endif; ?>
