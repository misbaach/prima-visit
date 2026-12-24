<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Form Hubungkan ke customer (Mark-Vu Tahap 1B) untuk hasil Belum terhubung. Nomor HP lama → hasil masuk ke customer itu
 * (identitasnya tidak diubah); nomor baru → customer baru dari data di form. Variabel: $m (Markvu_model::find), $gender.
 * Isian awal dari profil di laporan alat; nomor HP dicek langsung (markvu.js, data-markvu-cari).
 */
$p = isset($m['data']['profil']) ? $m['data']['profil'] : array();
$choice = 'flex min-h-11 cursor-pointer items-center gap-2 rounded-md border border-line-300 px-3 text-sm text-ink-900 hover:border-line-500'
	.' has-[:checked]:border-accent has-[:checked]:bg-brand-pink-50 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-accent';
?>
<form id="hubungkan" action="<?= site_url('analisis-kulit/hubungkan/'.(int) $m['id']) ?>" class="<?= UI_CARD ?> mb-6 scroll-mt-4 p-5"
	data-ajax-form data-reset="false" data-markvu-customer-form data-markvu-link-form>
	<h2 class="text-base font-semibold text-ink-900">Hubungkan ke customer</h2>
	<p class="mt-0.5 text-sm text-ink-600">Isi nomor HP customer. Bila nomornya sudah ada di Data Customer, hasil ini masuk ke profilnya; bila belum, customer baru dibuat.</p>
	<div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
		<div class="sm:col-span-2" data-field>
			<label for="no_hp" class="<?= UI_LABEL ?>">Nomor HP <span class="text-red-600">*</span></label>
			<input id="no_hp" name="no_hp" type="tel" inputmode="numeric" required maxlength="25" autocomplete="off" placeholder="08xx-xxxx-xxxx"
				class="<?= UI_INPUT ?>" data-markvu-phone data-markvu-cari="<?= site_url('analisis-kulit/cari_customer') ?>">
			<p class="mt-2 hidden rounded-lg border border-brand-mint-200 bg-brand-mint-50 p-3 text-sm text-brand-mint-900" role="status" data-markvu-found></p>
			<p class="mt-2 hidden rounded-lg bg-paper p-3 text-sm text-ink-600" role="status" data-markvu-new>Customer baru — dibuat dari data di bawah.</p>
		</div>
		<div data-field>
			<label for="nama" class="<?= UI_LABEL ?>">Nama customer <span class="text-red-600">*</span></label>
			<input id="nama" name="nama" type="text" required maxlength="150" value="<?= html_escape($m['nama']) ?>" class="<?= UI_INPUT ?> uppercase"
				autocapitalize="characters" data-markvu-name>
		</div>
		<div data-field>
			<label for="tanggal_lahir" class="<?= UI_LABEL ?>">Tanggal lahir <span class="text-xs font-normal text-ink-600">(opsional)</span></label>
			<input id="tanggal_lahir" name="tanggal_lahir" type="date" min="1900-01-01" max="<?= date('Y-m-d') ?>"
				value="<?= html_escape(isset($p['tanggal_lahir']) ? (string) $p['tanggal_lahir'] : '') ?>" class="<?= UI_INPUT ?>" data-markvu-birth>
		</div>
		<fieldset class="sm:col-span-2" data-field>
			<legend class="<?= UI_LABEL ?>">Gender <span class="text-red-600">*</span></legend>
			<div class="mt-1.5 grid grid-cols-2 gap-2 sm:max-w-md">
				<?php foreach ($gender as $g): ?>
					<label class="<?= $choice ?>"><input type="radio" name="gender" value="<?= $g ?>" required class="h-4 w-4 shrink-0" data-markvu-gender
						<?= isset($p['gender']) && $p['gender'] === $g ? 'checked' : '' ?>> <?= $g ?></label>
				<?php endforeach; ?>
			</div>
		</fieldset>
	</div>
	<div class="mt-5 flex justify-end">
		<button type="submit" class="<?= UI_BTN_PRIMARY ?> w-full sm:w-auto"><?= icon('link', 'h-4 w-4') ?> Hubungkan</button>
	</div>
</form>
<?= page_script('markvu') ?>
