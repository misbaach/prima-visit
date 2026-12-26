<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Panel ubah / tambah pengguna. Layar ≥ xl: menempel di kanan daftar (kolom kedua [data-user-layout]); di bawah xl: laci layar penuh.
 * Diisi assets/js/pengguna.js dari [data-user-open] (ubah) atau [data-user-add] (tambah). Akun baru tanpa kolom kata sandi:
 * server membuat kata sandi sementara dan menampilkannya sekali (dialog #pass-modal).
 * Variabel: $roles, $role_order, $role_perms, $cities.
 */
$h3    = 'text-xs font-semibold uppercase tracking-wider text-ink-600';
$chip  = 'inline-flex min-h-11 cursor-pointer items-center gap-1.5 rounded-full border border-line-300 bg-white px-3.5 text-sm text-ink-700 '
	.'transition-colors hover:border-line-500 has-[:checked]:border-accent has-[:checked]:bg-accent-soft has-[:checked]:font-semibold '
	.'has-[:checked]:text-accent-strong has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-accent mouse:lg:min-h-9';
$tick  = icon('check', 'hidden h-4 w-4 group-has-[:checked]/c:block');
$meta  = array();
foreach ($role_order as $k){
	$meta[$k] = array('nama' => $roles[$k]['nama_role'], 'deskripsi' => (string) $roles[$k]['deskripsi'],
		'perm' => count($role_perms[$k]), 'multi' => in_array($k, Role::MULTI_CITY, TRUE));
}
$row   = 'flex w-full items-center gap-3 px-4 py-3 text-left transition-colors hover:bg-paper';
$sec   = function ($ic, $title, $text, $attr, $danger = FALSE) use ($row) {
	return '<li><button type="button" class="'.$row.'" '.$attr.'>'.icon($ic, 'h-5 w-5 shrink-0 '.($danger ? 'text-red-700' : 'text-ink-600'))
		.'<span class="min-w-0 flex-1"><span class="block font-medium '.($danger ? 'text-red-700' : 'text-ink-900').'">'.$title.'</span>'
		.'<span class="block text-sm text-ink-600">'.$text.'</span></span>'.icon('chevron-right', 'h-4 w-4 shrink-0 text-ink-500').'</button></li>';
};
?>
<aside id="user-panel" data-modal role="dialog" aria-modal="true" aria-labelledby="up-title" data-user-panel data-roles="<?= json_attr($meta) ?>"
	data-perm-url="<?= site_url('permission') ?>"
	class="fixed inset-0 z-50 hidden justify-end bg-ink-900/40 xl:sticky xl:inset-auto xl:top-20 xl:z-auto xl:bg-transparent">
	<form action="<?= site_url('pengguna/simpan') ?>" method="post" data-ajax-form data-reload="false" data-reset="false" data-user-form novalidate
		class="flex h-full w-full translate-x-full flex-col bg-white shadow-xl transition-transform duration-200 sm:max-w-lg xl:h-auto xl:max-h-[calc(100vh-6rem)] xl:max-w-none xl:translate-x-0 xl:rounded-lg xl:border xl:border-line-200 xl:shadow-none"
		data-drawer-panel>
		<input type="hidden" name="id" data-keep>
		<input type="hidden" name="status_aktif" value="1" data-keep>

		<div class="flex items-center gap-3 border-b border-line-200 px-4 py-3 sm:px-5 sm:py-4">
			<button type="button" class="<?= UI_ICON_BTN ?> -ml-2 sm:hidden" data-modal-close aria-label="Kembali ke daftar"><?= icon('arrow-left', 'h-5 w-5') ?></button>
			<span class="grid h-12 w-12 shrink-0 place-items-center rounded-full bg-line-100 text-base font-semibold text-ink-700 ring-1 ring-inset ring-line-200"
				aria-hidden="true" data-up="inisial"></span>
			<div class="min-w-0 flex-1">
				<h2 id="up-title" class="break-words text-lg font-semibold leading-snug text-ink-900" data-up="judul">Tambah pengguna</h2>
				<p class="mt-0.5 flex items-center gap-1.5 text-sm text-ink-600" data-up="status"></p>
			</div>
			<button type="button" class="<?= UI_ICON_BTN ?> hidden sm:inline-flex" data-modal-close aria-label="Tutup panel"><?= icon('x', 'h-5 w-5') ?></button>
		</div>

		<div class="scrollbar-thin flex-1 space-y-5 overflow-y-auto px-4 py-5 sm:px-5">
			<div data-field>
				<label for="u-nama" class="<?= UI_LABEL ?>" data-up="label_nama">Nama</label>
				<input id="u-nama" name="nama_lengkap" type="text" maxlength="100" required autocomplete="off" placeholder="SESUAI KTP"
					class="<?= UI_INPUT ?> uppercase placeholder:normal-case">
			</div>
			<div data-field>
				<label for="u-email" class="<?= UI_LABEL ?>">Email <span class="font-normal text-ink-600">(untuk login)</span></label>
				<input id="u-email" name="email" type="email" maxlength="150" required autocomplete="off" placeholder="nama@primaderma.id"
					aria-describedby="u-email-help" class="<?= UI_INPUT ?>">
				<p id="u-email-help" class="mt-1 text-xs text-ink-600" data-up-add>Satu email untuk satu orang.</p>
			</div>
			<div data-field>
				<label for="u-username" class="<?= UI_LABEL ?>">Username <span class="font-normal text-ink-600">(opsional)</span></label>
				<input id="u-username" name="username" type="text" maxlength="20" pattern="[a-zA-Z]{3,20}" autocomplete="off" autocapitalize="none"
					spellcheck="false" aria-describedby="u-username-help" class="<?= UI_INPUT ?>">
				<p id="u-username-help" class="mt-1 text-xs text-ink-600">3–20 huruf. Untuk masuk & nama di pesan WhatsApp; kosong = nama depan.</p>
			</div>
			<div data-field>
				<label for="u-role" class="<?= UI_LABEL ?>">Role</label>
				<select id="u-role" name="role" required aria-describedby="u-role-help" class="<?= UI_INPUT ?>">
					<option value="">Pilih role</option>
					<?php foreach ($role_order as $k): ?><option value="<?= $k ?>"><?= html_escape($roles[$k]['nama_role']) ?></option><?php endforeach; ?>
				</select>
				<p id="u-role-help" class="mt-1 text-xs text-ink-600" data-up="role_help">Role menentukan menu dan data yang bisa dibuka.</p>
			</div>

			<fieldset class="hidden" data-field data-up-area>
				<legend class="<?= UI_LABEL ?>">Wilayah</legend>
				<p class="mt-0.5 text-xs text-ink-600" data-up="area_help"></p>
				<div class="mt-2 flex flex-wrap gap-2" data-up-chips="multi">
					<?php foreach ($cities as $c): ?>
						<label class="group/c <?= $chip ?>"><input type="checkbox" name="kota_ids[]" value="<?= $c['id'] ?>" class="sr-only"><?= $tick ?>
							<?= html_escape($c['nama_kota']) ?></label>
					<?php endforeach; ?>
				</div>
				<div class="mt-2 flex flex-wrap gap-2" data-up-chips="single">
					<label class="group/c <?= $chip ?>"><input type="radio" name="kota_id" value="" class="sr-only"><?= $tick ?> Semua wilayah</label>
					<?php foreach ($cities as $c): ?>
						<label class="group/c <?= $chip ?>"><input type="radio" name="kota_id" value="<?= $c['id'] ?>" class="sr-only"><?= $tick ?>
							<?= html_escape($c['nama_kota']) ?></label>
					<?php endforeach; ?>
				</div>
				<p class="mt-3 flex gap-2 rounded-lg border border-brand-peach-300 bg-brand-peach-25 px-3 py-2.5 text-sm text-brand-peach-900" data-up-area-warn>
					<?= icon('warning', 'mt-0.5 h-4 w-4 shrink-0 text-brand-peach-800') ?>
					<span>Belum ada wilayah. Pilih minimal satu kota supaya jelas toko mana yang boleh dilihat.</span></p>
			</fieldset>

			<section data-up-edit>
				<h3 class="<?= UI_LABEL ?>">Pengecualian permission</h3>
				<p class="mt-1 text-sm text-ink-700" data-up="override"></p>
				<a href="#" class="<?= UI_LINK ?> mt-1 inline-flex min-h-11 items-center gap-1 text-sm mouse:lg:min-h-0" data-up-override-link></a>
			</section>

			<p class="flex gap-2 rounded-lg bg-paper px-3 py-2.5 text-sm text-ink-700" data-up-add>
				<?= icon('info', 'mt-0.5 h-4 w-4 shrink-0 text-ink-600') ?>
				<span>Setelah akun dibuat, kata sandi sementara muncul sekali. Pengguna wajib menggantinya saat pertama masuk.</span></p>

			<section data-up-edit>
				<h3 class="<?= $h3 ?>">Keamanan akun</h3>
				<ul class="mt-2 divide-y divide-line-200 overflow-hidden rounded-lg border border-line-200">
					<?= $sec('key', 'Reset kata sandi…', 'Buat kata sandi acak sementara', 'data-up-reset') ?>
					<?= $sec('lock', 'Reset PIN TTD…', 'Pengguna membuat PIN baru di menu Akun', 'data-up-reset-pin') ?>
					<?= $sec('x-circle', 'Nonaktifkan akun…', 'Tidak bisa login, data tetap tersimpan', 'data-up-deactivate', TRUE) ?>
					<?= $sec('check-circle', 'Aktifkan kembali', 'Bisa login lagi dengan kata sandi yang sama', 'data-up-activate') ?>
				</ul>
				<p class="mt-2 text-xs text-ink-600" data-up-self>Akun yang sedang Anda pakai tidak bisa dinonaktifkan.</p>
			</section>
		</div>

		<div class="flex flex-wrap items-center justify-end gap-x-3 gap-y-2 border-t border-line-200 px-4 py-3 sm:px-5">
			<p class="mr-auto text-sm font-medium text-red-700" data-up-missing></p>
			<button type="button" class="<?= UI_BTN ?>" data-modal-close>Tutup</button>
			<button type="submit" class="<?= UI_BTN_PRIMARY ?>" data-modal-submit disabled>Tidak ada perubahan</button>
		</div>
	</form>
</aside>
