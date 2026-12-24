<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Follow up → Aturan (Pdc_template::daftar_aturan — izin pdc.settings; di dalam views/pdc/pengaturan_isi.php). Variabel: $rules
 * (aturan "N hari setelah belanja", migrasi 076 — Pdc_task_model::rules), $templates (template aktif), $items (Pdc_item_model::summary:
 * diatur, cara, barang), $skin_days (ajakan cek kulit, 0 = mati — migrasi 091), $skin_rules (saran produk dari hasil cek kulit —
 * Pdc_skin_suggestion_model::grouped, migrasi 092) & $products (produk jual Master). Aturan tidak dihapus, hanya dinonaktifkan.
 * Restock = lama pakai per barang (tab Produk). "Otomatis" = langsung menjadi follow up; "Saran" = tugas di Tugas Hari Ini.
 */
$kind = function ($auto) {
	return '<span class="rounded-full px-2 py-0.5 text-xs font-medium '.($auto ? 'bg-brand-mint-50 text-brand-mint-900 ring-1 ring-inset ring-brand-mint-200'
		: 'bg-amber-100 text-amber-900').'">'.($auto ? 'Otomatis' : 'Saran').'</span>';
};
$skin_tpl = array_values(array_filter($templates, function ($t) { return $t['jenis'] === 'cek_kulit'; }));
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
						<?= $kind(TRUE) ?><?= $r['aktif'] ? '' : status_badge('Nonaktif') ?>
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
		<h3 class="flex flex-wrap items-center gap-2 text-base font-semibold text-ink-900">Pengingat restock (hampir habis) <?= $kind(TRUE) ?></h3>
		<p class="max-w-3xl text-sm text-ink-600">Diatur per barang lewat lama pakainya, mis. 45 hari. Follow up otomatis direncanakan
			<?= Pdc_followup_auto_model::DUE_DAYS ?> hari sebelum perkiraan barangnya habis; dibeli lagi → diganti yang baru.
			<span class="font-medium tabular text-ink-800" data-item-count><?= angka($items['diatur']) ?> dari <?= angka($items['barang']) ?> barang</span> sudah diatur.</p>
	</div>
	<a href="<?= site_url('pdc/pengaturan/produk') ?>" class="<?= UI_BTN ?>" data-item-open><?= icon('cube', 'h-4 w-4') ?> Atur di Produk</a>
</section>

<section class="<?= UI_CARD ?> mt-4 flex flex-wrap items-center justify-between gap-3 px-5 py-4" data-skin-rule>
	<div class="min-w-0">
		<h3 class="flex flex-wrap items-center gap-2 text-base font-semibold text-ink-900">Ajakan cek kulit ulang <?= $kind(FALSE) ?>
			<?= $skin_days ? '' : status_badge('Nonaktif') ?></h3>
		<p class="max-w-3xl text-sm text-ink-600" data-skin-days>
			<?php if ($skin_days): ?><span class="font-medium tabular text-ink-800"><?= angka($skin_days) ?> hari</span> setelah cek kulit LineVu
				terakhir di Primaderma Center<?php else: ?>Mati<?php endif; ?> — muncul di Tugas Hari Ini selama
			<?= Pdc_task_model::SKIN_VALID_DAYS ?> hari dengan tombol Follow up / Lewati. Template:
			<?= $skin_tpl ? html_escape($skin_tpl[0]['nama']) : 'tidak ada template aktif "Ajakan cek kulit ulang" — BA memilih sendiri' ?>.</p>
	</div>
	<button type="button" class="<?= UI_BTN ?>" data-modal-open="#skin-modal" data-title="Ajakan cek kulit ulang"
		data-fill="<?= json_attr(array('hari' => $skin_days ?: '')) ?>" data-skin-edit><?= icon('pencil', 'h-4 w-4') ?> Ubah</button>
</section>

<div class="mb-4 mt-8 flex flex-wrap items-start justify-between gap-3">
	<div class="min-w-0">
		<h2 class="text-lg font-semibold text-ink-900">Saran produk dari hasil cek kulit</h2>
		<p class="max-w-3xl text-sm text-ink-600">Dicocokkan dengan status tiap metrik pada cek kulit LineVu terakhir pelanggan di
			Primaderma Center. Sarannya tampil di profil pelanggan dan formulir follow up (ketuk untuk mengisi {produk}), juga mengisi
			{ringkasan_kulit}, mis. "pori-pori dan sebum berminyak".</p>
	</div>
	<button type="button" class="<?= UI_BTN_PRIMARY ?>" data-modal-open="#skin-product-modal" data-title="Tambah saran produk"
		data-fill="<?= json_attr(array('hasil' => '', 'produk_id' => '')) ?>" data-skin-product-add><?= icon('plus', 'h-4 w-4') ?> Tambah saran</button>
</div>

<section class="<?= UI_CARD ?>" data-skin-products>
	<?php if ( ! $skin_rules): ?>
		<?= empty_state('Belum ada saran produk', 'Contoh: Pori-pori Buruk → serum untuk pori-pori.', 'sparkles') ?>
	<?php else: ?>
	<ul class="divide-y divide-line-100">
		<?php foreach (Skin_analysis_model::METRICS as $key => $def): foreach (Skin_analysis_model::SCALES[$def['skala']] as $st):
			if (empty($skin_rules[$key][$st])) continue; ?>
			<li class="flex flex-col gap-2 px-5 py-4 sm:flex-row sm:items-center sm:justify-between" data-skin-product-rule="<?= html_escape($key.'|'.$st) ?>">
				<p class="min-w-0 shrink-0 font-medium text-ink-900"><?= html_escape($def['label']) ?> <span class="font-normal text-ink-600">· <?= html_escape($st) ?></span></p>
				<ul class="flex flex-wrap gap-2 sm:justify-end">
					<?php foreach ($skin_rules[$key][$st] as $p): $name = nama_ringkas($p['nama_produk']); ?>
						<li class="inline-flex items-center rounded-full bg-paper pl-3 text-sm text-ink-800 ring-1 ring-inset ring-line-200" data-skin-product="<?= $p['id'] ?>">
							<?= html_escape($name) ?><?= $p['status_aktif'] ? '' : ' <span class="ml-1 text-xs text-ink-500">(nonaktif)</span>' ?>
							<button type="button" class="inline-flex h-11 w-11 items-center justify-center rounded-full text-ink-500 transition-colors hover:text-red-700 mouse:lg:h-8 mouse:lg:w-8"
								aria-label="Hapus saran <?= html_escape($name) ?>" data-confirm-title="Hapus saran produk" data-confirm-ok="Hapus"
								data-confirm="<?= html_escape($name.' tidak lagi disarankan untuk '.$def['label'].' '.$st.'.') ?>"
								data-confirm-url="pdc/template/hapus_saran_kulit/<?= $p['id'] ?>" data-skin-product-delete><?= icon('x', 'h-4 w-4') ?></button>
						</li>
					<?php endforeach; ?>
				</ul>
			</li>
		<?php endforeach; endforeach; ?>
	</ul>
	<?php endif; ?>
</section>

<div id="skin-product-modal" class="fixed inset-0 z-50 hidden items-end justify-center bg-ink-900/40 p-0 sm:items-center sm:p-4" data-modal role="dialog" aria-modal="true" aria-labelledby="skin-product-title">
	<form class="flex max-h-full w-full max-w-md flex-col rounded-t-lg bg-white shadow-xl sm:rounded-lg" action="<?= site_url('pdc/template/saran_kulit') ?>" data-ajax-form novalidate data-skin-product-form>
		<div class="flex items-center justify-between border-b border-line-200 px-5 py-4">
			<h3 id="skin-product-title" class="text-base font-semibold text-ink-900" data-modal-title>Tambah saran produk</h3>
			<button type="button" class="<?= UI_ICON_BTN ?>" data-modal-close aria-label="Tutup"><?= icon('x', 'h-5 w-5') ?></button>
		</div>
		<div class="grid grid-cols-1 gap-4 px-5 py-4">
			<div data-field>
				<label for="sp-hasil" class="<?= UI_LABEL ?>">Bila hasil cek kulit <span class="text-red-600">*</span></label>
				<select id="sp-hasil" name="hasil" required class="<?= UI_INPUT ?>">
					<option value="">Pilih metrik & status</option>
					<?php foreach (Skin_analysis_model::METRICS as $key => $def): ?>
						<optgroup label="<?= html_escape($def['label']) ?>">
							<?php foreach (Skin_analysis_model::SCALES[$def['skala']] as $st): ?>
								<option value="<?= html_escape($key.'|'.$st) ?>"><?= html_escape($def['label'].' · '.$st) ?></option>
							<?php endforeach; ?>
						</optgroup>
					<?php endforeach; ?>
				</select>
				<p class="<?= UI_HELP ?>">Status dari laporan LineVu (Baik, Normal, Buruk; sebum Kering sampai Berminyak).</p>
			</div>
			<div data-field>
				<label for="sp-produk" class="<?= UI_LABEL ?>">Sarankan produk <span class="text-red-600">*</span></label>
				<select id="sp-produk" name="produk_id" required class="<?= UI_INPUT ?>">
					<option value="">Pilih produk</option>
					<?php foreach ($products as $id => $nama): ?><option value="<?= $id ?>"><?= html_escape(nama_ringkas($nama)) ?></option><?php endforeach; ?>
				</select>
				<p class="<?= UI_HELP ?>">Produk jual di Master Produk. Beberapa produk untuk satu hasil: tambahkan satu per satu.</p>
			</div>
		</div>
		<div class="flex justify-end gap-2 border-t border-line-200 px-5 py-4">
			<button type="button" class="<?= UI_BTN ?>" data-modal-close>Batal</button>
			<button type="submit" class="<?= UI_BTN_PRIMARY ?>"><?= icon('check', 'h-4 w-4') ?> Simpan</button>
		</div>
	</form>
</div>

<div id="skin-modal" class="fixed inset-0 z-50 hidden items-end justify-center bg-ink-900/40 p-0 sm:items-center sm:p-4" data-modal role="dialog" aria-modal="true" aria-labelledby="skin-title">
	<form class="flex max-h-full w-full max-w-md flex-col rounded-t-lg bg-white shadow-xl sm:rounded-lg" action="<?= site_url('pdc/template/cek_kulit') ?>" data-ajax-form novalidate data-skin-form>
		<div class="flex items-center justify-between border-b border-line-200 px-5 py-4">
			<h3 id="skin-title" class="text-base font-semibold text-ink-900" data-modal-title>Ajakan cek kulit ulang</h3>
			<button type="button" class="<?= UI_ICON_BTN ?>" data-modal-close aria-label="Tutup"><?= icon('x', 'h-5 w-5') ?></button>
		</div>
		<div class="px-5 py-4" data-field>
			<label for="sk-hari" class="<?= UI_LABEL ?>">Hari setelah cek kulit terakhir</label>
			<input id="sk-hari" name="hari" type="number" min="<?= Pdc_task_model::SKIN_MIN_DAYS ?>" max="<?= Pdc_template::MAX_DAYS ?>" inputmode="numeric" class="<?= UI_INPUT ?>">
			<p class="<?= UI_HELP ?>"><?= Pdc_task_model::SKIN_MIN_DAYS ?>–<?= Pdc_template::MAX_DAYS ?> hari, mis. 60. Kosongkan untuk mematikan ajakan cek kulit.</p>
		</div>
		<div class="flex justify-end gap-2 border-t border-line-200 px-5 py-4">
			<button type="button" class="<?= UI_BTN ?>" data-modal-close>Batal</button>
			<button type="submit" class="<?= UI_BTN_PRIMARY ?>"><?= icon('check', 'h-4 w-4') ?> Simpan</button>
		</div>
	</form>
</div>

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
