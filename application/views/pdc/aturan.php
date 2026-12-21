<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Pengaturan → Aturan (Pdc_template::daftar_aturan — izin pdc.settings; di dalam views/pdc/pengaturan.php). Variabel: $rules
 * (aturan "N hari setelah belanja", migrasi 076 — Pdc_task_model::rules), $templates (template aktif), $items (Pdc_item_model::summary:
 * diatur, cara, barang). Aturan tidak dihapus, hanya dinonaktifkan. Restock = lama pakai per barang (tab Produk).
 */
?>

<div class="mb-4 flex flex-wrap items-start justify-between gap-3">
	<div class="min-w-0">
		<h2 class="text-lg font-semibold text-ink-900">Saran follow up otomatis</h2>
		<p class="max-w-3xl text-sm text-ink-600">Setiap belanja langsung membuat follow up WhatsApp N hari kemudian dengan template
			aturan, tanpa perlu ditekan di Tugas Hari Ini. Belanja lagi sebelum terkirim → follow up lama dibatalkan, diganti yang baru.
			Aturan baru berlaku untuk belanja sejak aturan itu dibuat; mengubah jumlah hari ikut menjadwalkan ulang follow up yang belum dikirim.</p>
	</div>
	<button type="button" class="<?= UI_BTN_PRIMARY ?>" data-modal-open="#rule-modal" data-title="Tambah aturan"
		data-fill="<?= json_attr(array('aktif' => 1, 'hari' => 7)) ?>" data-rule-add><?= icon('plus', 'h-4 w-4') ?> Tambah aturan</button>
</div>

<section class="<?= UI_CARD ?>" data-rules>
	<?php if ( ! $rules): ?>
		<?= empty_state('Belum ada aturan', 'Contoh: 14 hari setelah belanja → tanya hasil pemakaian.', 'clock') ?>
	<?php else: ?>
	<ul class="divide-y divide-line-100">
		<?php foreach ($rules as $r): $tpl_off = ! $r['template'] || ! $r['template_aktif']; ?>
			<li class="flex flex-wrap items-center justify-between gap-3 px-5 py-4" data-rule="<?= $r['id'] ?>">
				<div class="min-w-0">
					<p class="flex flex-wrap items-center gap-2">
						<span class="font-medium text-ink-900"><?= html_escape($r['nama']) ?></span>
						<?= $r['aktif'] ? '' : status_badge('Nonaktif') ?>
					</p>
					<p class="text-sm text-ink-600"><span class="font-medium tabular text-ink-800"><?= angka($r['hari']) ?> hari</span> setelah belanja ·
						<?= $r['template'] ? html_escape($r['template']) : 'tanpa template' ?></p>
					<?php if ($r['aktif'] && $tpl_off): ?><p class="text-xs font-medium text-brand-peach-800" data-rule-warning>Template nonaktif — pilih template lain.</p><?php endif; ?>
				</div>
				<button type="button" class="<?= UI_BTN ?>" data-modal-open="#rule-modal" data-title="Ubah aturan" data-rule-edit
					data-fill="<?= json_attr(array('id' => $r['id'], 'nama' => $r['nama'], 'hari' => (int) $r['hari'], 'template_id' => $tpl_off ? '' : $r['template_id'],
						'aktif' => (int) $r['aktif'])) ?>"><?= icon('pencil', 'h-4 w-4') ?> Ubah</button>
			</li>
		<?php endforeach; ?>
	</ul>
	<?php endif; ?>
</section>

<section class="<?= UI_CARD ?> mt-4 flex flex-wrap items-center justify-between gap-3 px-5 py-4" data-item-summary>
	<div class="min-w-0">
		<h3 class="text-base font-semibold text-ink-900">Pengingat restock (hampir habis)</h3>
		<p class="max-w-3xl text-sm text-ink-600">Diatur per barang lewat lama pakainya, mis. 45 hari. Follow up otomatis direncanakan
			<?= Pdc_followup_auto_model::DUE_DAYS ?> hari sebelum perkiraan barangnya habis; dibeli lagi → diganti yang baru.
			<span class="font-medium tabular text-ink-800" data-item-count><?= angka($items['diatur']) ?> dari <?= angka($items['barang']) ?> barang</span> sudah diatur.</p>
	</div>
	<a href="<?= site_url('pdc/pengaturan/produk') ?>" class="<?= UI_BTN ?>" data-item-open><?= icon('cube', 'h-4 w-4') ?> Atur di Produk</a>
</section>

<div id="rule-modal" class="fixed inset-0 z-50 hidden items-end justify-center bg-ink-900/40 p-0 sm:items-center sm:p-4" data-modal role="dialog" aria-modal="true" aria-labelledby="rule-title">
	<form class="flex max-h-full w-full max-w-lg flex-col rounded-t-lg bg-white shadow-xl sm:rounded-lg" action="<?= site_url('pdc/template/aturan') ?>" data-ajax-form novalidate data-rule-form>
		<div class="flex items-center justify-between border-b border-line-200 px-5 py-4">
			<h3 id="rule-title" class="text-base font-semibold text-ink-900" data-modal-title>Aturan</h3>
			<button type="button" class="<?= UI_ICON_BTN ?>" data-modal-close aria-label="Tutup"><?= icon('x', 'h-5 w-5') ?></button>
		</div>
		<div class="scrollbar-thin grid grid-cols-1 gap-4 overflow-y-auto px-5 py-4 sm:grid-cols-3">
			<input type="hidden" name="id">
			<div class="sm:col-span-2" data-field>
				<label for="rl-nama" class="<?= UI_LABEL ?>">Nama aturan <span class="text-red-600">*</span></label>
				<input id="rl-nama" name="nama" type="text" maxlength="80" required class="<?= UI_INPUT ?>" placeholder="Mis. Tanya hasil pemakaian">
			</div>
			<div data-field>
				<label for="rl-hari" class="<?= UI_LABEL ?>">Hari setelah belanja <span class="text-red-600">*</span></label>
				<input id="rl-hari" name="hari" type="number" min="1" max="<?= Pdc_template::MAX_DAYS ?>" inputmode="numeric" required class="<?= UI_INPUT ?>">
			</div>
			<div class="sm:col-span-3" data-field>
				<label for="rl-template" class="<?= UI_LABEL ?>">Template <span class="text-red-600">*</span></label>
				<select id="rl-template" name="template_id" required class="<?= UI_INPUT ?>">
					<option value="">Pilih template</option>
					<?php foreach ($templates as $t): ?><option value="<?= $t['id'] ?>"><?= html_escape($t['nama']) ?></option><?php endforeach; ?>
				</select>
				<p class="<?= UI_HELP ?>">Isi pesan follow up yang dibuat aturan ini; BA masih bisa mengubahnya sebelum mengirim.</p>
			</div>
			<label class="flex min-h-11 items-center gap-2 text-sm text-ink-900 sm:col-span-3">
				<input type="checkbox" name="aktif" value="1" class="h-5 w-5 rounded border-line-500 text-accent focus:ring-accent"> Aktif (membuat follow up dari belanja baru)
			</label>
		</div>
		<div class="flex justify-end gap-2 border-t border-line-200 px-5 py-4">
			<button type="button" class="<?= UI_BTN ?>" data-modal-close>Batal</button>
			<button type="submit" class="<?= UI_BTN_PRIMARY ?>"><?= icon('check', 'h-4 w-4') ?> Simpan</button>
		</div>
	</form>
</div>
