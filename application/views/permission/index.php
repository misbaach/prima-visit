<?php defined('BASEPATH') OR exit('No direct script access allowed');
/** Variabel: $modules, $roles, $role_perms, $user_perms, $users, $selected, $locked, $tab, $focus_role */
$sel_user = $users[$selected];
?>

<?= page_header('Permission', 'Menu dan tombol mengikuti daftar permission ini — bukan sekadar nama role — sehingga pengecualian per akun tetap bisa dibuat.') ?>

<div class="mb-4 inline-flex gap-1 rounded-lg bg-line-100 p-1 text-sm font-medium" data-tabs role="tablist">
	<button type="button" role="tab" data-tab="tab-role" aria-selected="<?= $tab === 'role' ? 'true' : 'false' ?>" class="rounded-md px-3 py-1.5 text-ink-600 hover:text-ink-700 aria-selected:bg-white aria-selected:text-ink-900 aria-selected:shadow-sm">Per role</button>
	<button type="button" role="tab" data-tab="tab-akun" aria-selected="<?= $tab === 'akun' ? 'true' : 'false' ?>" class="rounded-md px-3 py-1.5 text-ink-600 hover:text-ink-700 aria-selected:bg-white aria-selected:text-ink-900 aria-selected:shadow-sm">Pengecualian per akun</button>
</div>

<!-- ================= Per role ================= -->
<section class="<?= UI_CARD ?> <?= $tab === 'role' ? '' : 'hidden' ?>" data-tab-panel="tab-role">
	<form data-matrix action="<?= site_url('permission/simpan_role') ?>">
		<div class="<?= UI_TABLE_WRAP ?>">
			<table data-matrix class="min-w-full text-sm">
				<thead class="bg-paper">
					<tr class="border-b border-line-200">
						<th scope="col" class="<?= UI_TH ?> w-1/2">Fitur</th>
						<?php foreach ($roles as $key => $r): ?>
							<th scope="col" class="px-4 py-3 text-center <?= $focus_role === $key ? 'bg-brand-pink-50' : '' ?>">
								<?= role_badge($key, $r['nama_role']) ?>
								<span class="mt-1 block text-xs font-normal text-ink-600"><span data-col-count="<?= $key ?>"><?= count($role_perms[$key]) ?></span> aktif</span>
							</th>
						<?php endforeach; ?>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($modules as $modul => $perms): ?>
						<tr class="bg-paper/60">
							<th colspan="<?= count($roles) + 1 ?>" scope="colgroup" class="px-4 py-2 text-left text-xs font-semibold uppercase tracking-wide text-ink-600"><?= html_escape($modul) ?></th>
						</tr>
						<?php foreach ($perms as $p): ?>
							<tr class="border-b border-line-100 hover:bg-paper">
								<td class="px-4 py-2.5">
									<p class="text-ink-900"><?= html_escape($p['nama_fitur']) ?></p>
									<p class="font-mono text-xs text-ink-500"><?= $p['kode_fitur'] ?></p>
								</td>
								<?php foreach ($roles as $key => $r):
									$on   = in_array($p['kode_fitur'], $role_perms[$key], TRUE);
									$lock = isset($locked[$key]) && in_array($p['kode_fitur'], $locked[$key], TRUE); ?>
									<td class="px-4 py-2.5 text-center <?= $focus_role === $key ? 'bg-brand-pink-50/50' : '' ?>">
										<input type="checkbox" class="h-4 w-4 rounded border-line-300 text-accent focus:ring-brand-pink-600 disabled:opacity-50"
											aria-label="<?= html_escape($r['nama_role'].': '.$p['nama_fitur']) ?>"
											name="matrix[<?= $key ?>][]" value="<?= $p['kode_fitur'] ?>" data-role="<?= $key ?>" data-initial="<?= $on ? '1' : '0' ?>" <?= $on ? 'checked' : '' ?> <?= $lock ? 'disabled title="Dikunci agar Admin tidak kehilangan akses"' : '' ?>>
									</td>
								<?php endforeach; ?>
							</tr>
						<?php endforeach; ?>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<div class="sticky bottom-0 flex flex-col gap-3 border-t border-line-200 bg-white/95 px-5 py-3 backdrop-blur sm:flex-row sm:items-center sm:justify-between">
			<p class="text-sm text-ink-600" data-dirty-text>Belum ada perubahan.</p>
			<div class="flex gap-2">
				<button type="button" class="<?= UI_BTN ?>" data-matrix-reset disabled>Batalkan</button>
				<button type="submit" class="<?= UI_BTN_PRIMARY ?>" data-matrix-save disabled>Simpan Perubahan</button>
			</div>
		</div>
	</form>
</section>

<!-- ================= Per akun ================= -->
<section class="<?= $tab === 'akun' ? '' : 'hidden' ?>" data-tab-panel="tab-akun">
	<div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
		<aside class="<?= UI_CARD ?> self-start">
			<div class="border-b border-line-200 p-4">
				<label for="perm-user" class="<?= UI_LABEL ?>">Pilih akun</label>
				<select id="perm-user" class="<?= UI_INPUT ?>" data-navigate="<?= site_url('permission') ?>?tab=akun&amp;user=">
					<?php foreach ($users as $u): ?><option value="<?= $u['id'] ?>" <?= $u['id'] === $selected ? 'selected' : '' ?>><?= html_escape($u['nama_lengkap']) ?> — <?= $roles[$u['role']]['nama_role'] ?></option><?php endforeach; ?>
				</select>
			</div>
			<div class="p-4">
				<div class="flex items-center gap-3">
					<?= avatar($sel_user['nama_lengkap'], 'h-11 w-11 text-sm') ?>
					<div>
						<p class="font-medium text-ink-900"><?= html_escape($sel_user['nama_lengkap']) ?></p>
						<p class="text-xs text-ink-600"><?= html_escape($sel_user['email']) ?></p>
					</div>
				</div>
				<div class="mt-3"><?= role_badge($sel_user['role'], $roles[$sel_user['role']]['nama_role']) ?></div>
				<p class="mt-4 text-sm text-ink-600">Pengecualian berlaku hanya untuk akun ini dan menimpa permission role-nya.</p>
				<dl class="mt-4 grid grid-cols-2 gap-3 text-sm">
					<div class="rounded-lg bg-brand-mint-50 p-3"><dt class="text-xs text-brand-mint-800">Diberi</dt><dd class="text-lg font-semibold text-brand-mint-800" data-count-grant>0</dd></div>
					<div class="rounded-lg bg-red-50 p-3"><dt class="text-xs text-red-700">Dicabut</dt><dd class="text-lg font-semibold text-red-800" data-count-revoke>0</dd></div>
				</dl>
			</div>
		</aside>

		<form class="<?= UI_CARD ?> lg:col-span-2" data-override-form action="<?= site_url('permission/simpan_akun') ?>">
			<input type="hidden" name="user_id" value="<?= $selected ?>" data-keep>
			<div class="<?= UI_TABLE_WRAP ?>">
				<table data-matrix class="min-w-full text-sm">
					<thead class="bg-paper">
						<tr class="border-b border-line-200">
							<th scope="col" class="<?= UI_TH ?>">Fitur</th>
							<th scope="col" class="<?= UI_TH ?> text-center">Dari role</th>
							<th scope="col" class="<?= UI_TH ?>">Pengecualian</th>
							<th scope="col" class="<?= UI_TH ?> text-center">Hasil</th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ($modules as $modul => $perms): ?>
							<tr class="bg-paper/60"><th colspan="4" scope="colgroup" class="px-4 py-2 text-left text-xs font-semibold uppercase tracking-wide text-ink-600"><?= html_escape($modul) ?></th></tr>
							<?php foreach ($perms as $p):
								$from_role = in_array($p['kode_fitur'], $role_perms[$sel_user['role']], TRUE);
								$ov = isset($user_perms[$selected][$p['kode_fitur']]) ? ($user_perms[$selected][$p['kode_fitur']] ? 'grant' : 'revoke') : ''; ?>
								<tr class="border-b border-line-100" data-ov-row data-role-default="<?= $from_role ? '1' : '0' ?>">
									<td class="px-4 py-2.5">
										<p class="text-ink-900"><?= html_escape($p['nama_fitur']) ?></p>
										<p class="font-mono text-xs text-ink-500"><?= $p['kode_fitur'] ?></p>
									</td>
									<td class="px-4 py-2.5 text-center"><?= $from_role ? icon('check', 'mx-auto h-4 w-4 text-ink-600') : '<span class="text-ink-500">—</span>' ?></td>
									<td class="px-4 py-2.5">
										<select class="rounded-lg border border-line-200 bg-white py-1.5 pl-2.5 pr-8 text-sm focus:border-brand-pink-600 focus:outline-none focus:ring-2 focus:ring-brand-pink-100" name="override[<?= (int) $p['id'] ?>]" data-ov aria-label="Pengecualian <?= html_escape($p['nama_fitur']) ?>">
											<option value="" <?= $ov === '' ? 'selected' : '' ?>>Ikuti role</option>
											<option value="grant" <?= $ov === 'grant' ? 'selected' : '' ?>>Izinkan</option>
											<option value="revoke" <?= $ov === 'revoke' ? 'selected' : '' ?>>Cabut</option>
										</select>
									</td>
									<td class="px-4 py-2.5 text-center" data-ov-result></td>
								</tr>
							<?php endforeach; ?>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
			<div class="flex justify-end gap-2 border-t border-line-200 px-5 py-3">
				<button type="submit" class="<?= UI_BTN_PRIMARY ?>">Simpan Pengecualian</button>
			</div>
		</form>
	</div>
</section>

<?= page_data('permission-badges', array(
	'yes' => '<span class="inline-flex items-center gap-1 text-xs font-medium text-brand-mint-800">'.icon('check-circle', 'h-4 w-4').'Boleh</span>',
	'no'  => '<span class="inline-flex items-center gap-1 text-xs font-medium text-ink-500">'.icon('minus-circle', 'h-4 w-4').'Tidak</span>',
)) ?>
<?= page_script('permission') ?>
