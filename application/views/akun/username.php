<?php defined('BASEPATH') OR exit('No direct script access allowed');
/** Username sendiri (Akun::username, migrasi 112). Variabel: $username (string, '' = belum diisi), $panggilan (pengganti bila kosong) */
?>

<?= page_header('Username', 'Dipakai di pesan WhatsApp follow up dan bisa untuk masuk selain email.') ?>

<form class="<?= UI_CARD ?> max-w-2xl" action="<?= site_url('akun/simpan_username') ?>" data-ajax-form novalidate>
	<div class="space-y-5 p-5">
		<div data-field>
			<label for="akun-username" class="<?= UI_LABEL ?>">Username</label>
			<input id="akun-username" name="username" type="text" maxlength="20" pattern="[a-zA-Z]{3,20}" autocomplete="username"
				autocapitalize="none" spellcheck="false" value="<?= html_escape($username) ?>" class="<?= UI_INPUT ?> sm:max-w-sm">
			<p class="<?= UI_HELP ?>">3–20 huruf tanpa spasi, mis. <b class="font-medium">natasya</b>. Kosongkan untuk memakai
				"<?= html_escape($panggilan) ?>".</p>
		</div>
		<p class="rounded-lg bg-paper p-3 text-sm text-ink-700">Di pesan WhatsApp: "… saya
			<b class="font-medium"><?= html_escape($username !== '' ? ucfirst($username) : $panggilan) ?></b> dari Primaderma …"</p>
	</div>
	<div class="flex justify-end border-t border-line-200 px-5 py-4">
		<button type="submit" class="<?= UI_BTN_PRIMARY ?>"><?= icon('check', 'h-4 w-4') ?> Simpan username</button>
	</div>
</form>
