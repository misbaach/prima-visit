<?php defined('BASEPATH') OR exit('No direct script access allowed');
/** Variabel: $users, $roles, $role_count, $cities, $role_perms */
$actions = '<button type="button" class="'.UI_BTN_PRIMARY.'" data-modal-open="#user-modal" data-title="Tambah Pengguna" data-submit-label="Buat Akun">'.icon('plus', 'h-4 w-4').' Tambah Pengguna</button>';
?>

<?= page_header('Pengguna & Role', 'Kelola akun yang boleh masuk dan role masing-masing. Hak akses detail diatur di halaman Permission.', $actions) ?>

<!-- Ringkasan role -->
<section class="mb-6 grid grid-cols-1 gap-4 md:grid-cols-3">
	<?php foreach ($roles as $key => $r): ?>
		<div class="<?= UI_CARD ?> p-5">
			<div class="flex items-center justify-between">
				<?= role_badge($key, $r['nama_role']) ?>
				<span class="text-2xl font-semibold text-ink-900"><?= isset($role_count[$key]) ? $role_count[$key] : 0 ?></span>
			</div>
			<p class="mt-3 text-sm text-ink-600"><?= html_escape($r['deskripsi']) ?></p>
			<a href="<?= site_url('permission').'?role='.$key ?>" class="<?= UI_LINK ?> mt-1"><?= count($role_perms[$key]) ?> permission <?= icon('chevron-right', 'h-4 w-4') ?></a>
		</div>
	<?php endforeach; ?>
</section>

<section class="<?= UI_CARD ?>">
	<div class="flex flex-col gap-2 border-b border-line-200 p-4 md:flex-row">
		<div class="relative flex-1">
			<span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-ink-500"><?= icon('search', 'h-4 w-4') ?></span>
			<input type="search" placeholder="Cari nama atau email…" class="<?= UI_FILTER ?> pl-9" data-table-search="#user-table" aria-label="Cari pengguna">
		</div>
		<select class="<?= UI_FILTER ?> md:w-48" data-table-filter="#user-table" data-filter-key="role" aria-label="Role">
			<option value="">Semua role</option>
			<?php foreach ($roles as $key => $r): ?><option value="<?= $key ?>"><?= html_escape($r['nama_role']) ?></option><?php endforeach; ?>
		</select>
		<select class="<?= UI_FILTER ?> md:w-40" data-table-filter="#user-table" data-filter-key="status" aria-label="Status">
			<option value="">Semua status</option><option>Aktif</option><option>Nonaktif</option>
		</select>
	</div>
	<div class="<?= UI_TABLE_WRAP ?>">
		<table data-cards class="min-w-full divide-y divide-line-100 text-sm" id="user-table">
			<thead class="bg-paper">
				<tr>
					<th scope="col" data-card="title" class="<?= UI_TH ?>">Pengguna</th>
					<th scope="col" class="<?= UI_TH ?>">Role</th>
					<th scope="col" class="<?= UI_TH ?>">Wilayah</th>
					<th scope="col" class="<?= UI_TH ?>">Pengecualian</th>
					<th scope="col" class="<?= UI_TH ?>">Dibuat</th>
					<th scope="col" class="<?= UI_TH ?>">Aktif</th>
					<th scope="col" data-card="actions" class="<?= UI_TH ?>"><span class="sr-only">Aksi</span></th>
				</tr>
			</thead>
			<tbody class="divide-y divide-line-100">
				<?php foreach ($users as $u): $status = $u['status_aktif'] ? 'Aktif' : 'Nonaktif'; $me = $u['id'] === $user['id']; ?>
					<tr class="hover:bg-paper" data-row data-f-role="<?= $u['role'] ?>" data-f-status="<?= $status ?>">
						<td class="<?= UI_TD ?> whitespace-nowrap">
							<div class="flex items-center gap-3">
								<?= avatar($u['nama_lengkap']) ?>
								<div>
									<p class="font-medium text-ink-900"><?= html_escape($u['nama_lengkap']) ?><?= $me ? ' <span class="text-xs font-normal text-ink-500">(Anda)</span>' : '' ?></p>
									<p class="text-xs text-ink-600"><?= html_escape($u['email']) ?></p>
								</div>
							</div>
						</td>
						<td class="<?= UI_TD ?> whitespace-nowrap"><?= role_badge($u['role'], $u['role_label']) ?></td>
						<td class="<?= UI_TD ?> whitespace-nowrap text-ink-700"><?= $u['role'] === 'admin_wilayah' ? ($u['provinsi'] ? 'Prov. '.html_escape($u['provinsi']) : '<span class="text-ink-500">Belum diatur</span>') : html_escape($u['kota']) ?></td>
						<td class="<?= UI_TD ?> whitespace-nowrap">
							<?php if ($u['override']): ?>
								<a href="<?= site_url('permission').'?tab=akun&user='.$u['id'] ?>" class="group -my-3 inline-flex py-3 lg:my-0 lg:py-0"><span class="inline-flex items-center gap-1 rounded-full bg-brand-peach-50 px-2 py-0.5 text-xs font-medium text-brand-peach-800 ring-1 ring-inset ring-brand-peach-700/20 group-hover:bg-brand-peach-100"><?= icon('key', 'h-3.5 w-3.5') ?><?= $u['override'] ?> khusus</span></a>
							<?php else: ?><span class="text-xs text-ink-500">Ikuti role</span><?php endif; ?>
						</td>
						<td class="<?= UI_TD ?> whitespace-nowrap text-ink-600"><?= tanggal_indo($u['dibuat_pada'], 'short') ?> <?= date('Y', strtotime($u['dibuat_pada'])) ?></td>
						<td class="<?= UI_TD ?>">
							<label class="inline-flex min-h-11 min-w-11 items-center <?= $me ? 'cursor-not-allowed opacity-50' : 'cursor-pointer' ?>" title="<?= $me ? 'Tidak bisa menonaktifkan akun sendiri' : 'Aktif / nonaktif' ?>">
								<input type="checkbox" class="peer sr-only" <?= $u['status_aktif'] ? 'checked' : '' ?> <?= $me ? 'disabled' : '' ?> data-toggle-active="<?= $u['id'] ?>" data-name="<?= html_escape($u['nama_lengkap']) ?>">
								<!-- Area sentuh 44px (label); sakelar 36×20 di dalamnya -->
								<span class="relative h-5 w-9 rounded-full bg-line-500 transition peer-checked:bg-brand-mint-700 peer-focus-visible:ring-2 peer-focus-visible:ring-accent peer-focus-visible:ring-offset-2 peer-checked:[&>span]:translate-x-4"><span class="absolute left-0.5 top-0.5 h-4 w-4 rounded-full bg-white shadow transition"></span></span>
								<span class="sr-only">Status aktif <?= html_escape($u['nama_lengkap']) ?></span>
							</label>
						</td>
						<td class="<?= UI_TD ?> whitespace-nowrap text-right">
							<button type="button" class="<?= UI_ICON_BTN ?>" title="Ubah" aria-label="Ubah <?= html_escape($u['nama_lengkap']) ?>"
								data-modal-open="#user-modal" data-title="Ubah Pengguna" data-submit-label="Simpan Perubahan"
								data-fill="<?= json_attr(array('nama_lengkap' => $u['nama_lengkap'], 'email' => $u['email'], 'role' => $u['role'], 'kota_id' => $u['kota_id'], 'kota_ids[]' => $u['kota_ids'], 'provinsi_kode' => (string) $u['provinsi_kode'], 'status_aktif' => $u['status_aktif'], 'id' => $u['id'])) ?>"><?= icon('pencil', 'h-4 w-4') ?></button>
							<button type="button" class="<?= UI_ICON_BTN ?>" title="Reset kata sandi" aria-label="Reset kata sandi <?= html_escape($u['nama_lengkap']) ?>"
								data-confirm="Kata sandi acak baru akan dibuat untuk <?= html_escape($u['nama_lengkap']) ?> dan langsung ditampilkan. Kata sandi lama tidak berlaku lagi." data-confirm-title="Reset kata sandi?" data-confirm-ok="Reset" data-confirm-url="pengguna/reset_password/<?= $u['id'] ?>"><?= icon('key', 'h-4 w-4') ?></button>
							<?php if ($u['pin_ttd_diatur']): ?>
							<button type="button" class="<?= UI_ICON_BTN ?>" title="Reset PIN TTD" aria-label="Reset PIN TTD <?= html_escape($u['nama_lengkap']) ?>" data-reset-pin="<?= $u['id'] ?>"
								data-confirm="PIN TTD <?= html_escape($u['nama_lengkap']) ?> akan dihapus. Ia perlu membuat PIN baru di menu Akun → PIN TTD sebelum memakai link persetujuan WhatsApp lagi." data-confirm-title="Reset PIN TTD?" data-confirm-ok="Reset PIN" data-confirm-url="pengguna/reset_pin/<?= $u['id'] ?>"><?= icon('lock', 'h-4 w-4') ?></button>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				<tr class="hidden" data-empty-row><td colspan="7"><?= empty_state('Tidak ada pengguna', 'Coba kata kunci atau filter lain.') ?></td></tr>
			</tbody>
		</table>
	</div>
	<p class="border-t border-line-200 px-5 py-3 text-sm text-ink-600"><span class="font-medium text-ink-700 tabular" data-table-count="#user-table"><?= count($users) ?></span> pengguna</p>
</section>

<!-- Modal pengguna -->
<div id="user-modal" class="fixed inset-0 z-50 hidden items-end justify-center bg-ink-900/40 p-4 sm:items-center" data-modal role="dialog" aria-modal="true" aria-labelledby="user-title">
	<form class="w-full max-w-lg rounded-lg bg-white shadow-xl" action="<?= site_url('pengguna/simpan') ?>" data-ajax-form data-user-form>
		<input type="hidden" name="id">
		<div class="flex items-center justify-between border-b border-line-200 px-5 py-4">
			<h3 id="user-title" class="text-base font-semibold text-ink-900" data-modal-title>Tambah Pengguna</h3>
			<button type="button" class="<?= UI_ICON_BTN ?>" data-modal-close aria-label="Tutup"><?= icon('x', 'h-5 w-5') ?></button>
		</div>
		<div class="grid grid-cols-1 gap-4 px-5 py-4 sm:grid-cols-2">
			<div class="sm:col-span-2">
				<label for="u-nama" class="<?= UI_LABEL ?>">Nama lengkap <span class="text-red-600">*</span></label>
				<input id="u-nama" name="nama_lengkap" type="text" required class="<?= UI_INPUT ?>">
			</div>
			<div class="sm:col-span-2">
				<label for="u-email" class="<?= UI_LABEL ?>">Email <span class="text-red-600">*</span></label>
				<input id="u-email" name="email" type="email" required class="<?= UI_INPUT ?>" placeholder="nama@primaderma.id">
			</div>
			<div>
				<label for="u-role" class="<?= UI_LABEL ?>">Role <span class="text-red-600">*</span></label>
				<select id="u-role" name="role" required class="<?= UI_INPUT ?>">
					<option value="">Pilih role</option>
					<?php foreach ($roles as $key => $r): ?><option value="<?= $key ?>"><?= html_escape($r['nama_role']) ?></option><?php endforeach; ?>
				</select>
			</div>
			<div data-kota-field>
				<label for="u-kota" class="<?= UI_LABEL ?>">Kota <span class="hidden text-red-600" data-kota-req>*</span></label>
				<select id="u-kota" name="kota_id" class="<?= UI_INPUT ?>">
					<option value="">Pilih kota</option>
					<?php foreach ($cities as $c): ?><option value="<?= $c['id'] ?>"><?= html_escape($c['nama_kota']) ?></option><?php endforeach; ?>
				</select>
				<p class="mt-1 text-xs text-ink-600">Wajib untuk Beauty Advisor. Manager Retail: kosongkan untuk nasional, atau isi untuk membatasi ke satu kota.</p>
			</div>
			<!-- Team Leader: boleh memegang beberapa kota (user_cities, migrasi 042) -->
			<fieldset class="hidden sm:col-span-2" data-kota-multi data-field>
				<legend class="<?= UI_LABEL ?>">Kota yang dipegang <span class="text-red-600">*</span></legend>
				<input type="search" class="<?= UI_INPUT ?> mb-2" placeholder="Cari kota…" aria-label="Cari kota" data-kota-search>
				<div class="grid max-h-56 grid-cols-1 gap-1 overflow-y-auto rounded-md border border-line-300 p-2 sm:grid-cols-2">
					<?php foreach ($cities as $c): ?>
						<label class="flex min-h-11 items-center gap-2 rounded px-2 text-sm hover:bg-paper lg:min-h-9" data-kota-option="<?= html_escape(strtolower($c['nama_kota'])) ?>">
							<input type="checkbox" name="kota_ids[]" value="<?= $c['id'] ?>" class="h-4 w-4 rounded border-line-500 text-accent focus:ring-accent"> <?= html_escape($c['nama_kota']) ?>
						</label>
					<?php endforeach; ?>
				</div>
				<p class="mt-1 text-xs text-ink-600">Boleh lebih dari satu. Surat permohonan dari kota-kota ini divalidasi Team Leader ini; datanya tampil di semua halamannya.</p>
			</fieldset>
			<div class="hidden" data-provinsi-field>
				<label for="u-provinsi" class="<?= UI_LABEL ?>">Provinsi <span class="text-red-600">*</span></label>
				<select id="u-provinsi" name="provinsi_kode" class="<?= UI_INPUT ?>">
					<option value="">Pilih provinsi</option>
					<?php foreach ($provinsi as $kode => $nama): ?><option value="<?= $kode ?>"><?= html_escape($nama) ?></option><?php endforeach; ?>
				</select>
				<p class="mt-1 text-xs text-ink-600">Admin Wilayah mengelola semua kota di provinsi ini (provinsi tiap kota diatur di Data Master → Kota).</p>
			</div>
			<div class="sm:col-span-2" data-password-field>
				<label for="u-pass" class="<?= UI_LABEL ?>">Kata sandi awal <span class="text-red-600">*</span></label>
				<div class="flex gap-2">
					<input id="u-pass" name="password" type="text" minlength="8" class="<?= UI_INPUT ?> font-mono" autocomplete="new-password">
					<button type="button" class="<?= UI_BTN ?> mt-1.5 shrink-0" data-generate>Buat acak</button>
				</div>
				<p class="mt-1 text-xs text-ink-600">Minimal 8 karakter. Disimpan terenkripsi; pengguna dapat menggantinya sendiri.</p>
			</div>
			<label class="flex items-center justify-between gap-4 rounded-lg border border-line-200 px-3 py-2.5 sm:col-span-2">
				<span class="text-sm font-medium text-ink-700">Akun aktif</span>
				<span class="relative inline-flex items-center">
					<input type="checkbox" name="status_aktif" value="1" checked class="peer sr-only">
					<span class="h-6 w-11 rounded-full bg-line-500 transition peer-checked:bg-accent"></span>
					<span class="absolute left-0.5 top-0.5 h-5 w-5 rounded-full bg-white shadow transition peer-checked:translate-x-5"></span>
				</span>
			</label>
		</div>
		<div class="flex justify-end gap-2 border-t border-line-200 px-5 py-4">
			<button type="button" class="<?= UI_BTN ?>" data-modal-close>Batal</button>
			<button type="submit" class="<?= UI_BTN_PRIMARY ?>" data-modal-submit>Buat Akun</button>
		</div>
	</form>
</div>

<?= page_script('pengguna') ?>
