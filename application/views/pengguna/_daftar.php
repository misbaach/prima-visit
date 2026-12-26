<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Daftar pengguna per role: satu kartu bertabel di ≥ md (kolom Pengguna · Role · Wilayah · Status), kartu per role di HP.
 * Baris = tombol [data-user-open] berisi data akun untuk panel ubah (assets/js/pengguna.js). Saringan di sisi peramban.
 * Variabel: $users, $groups, $roles, $twins, $followups, $user (akun yang masuk).
 */
$twin_ids = array();
foreach ($twins as $list) foreach ($list as $t) $twin_ids[$t['id']] = TRUE;
$active   = count(array_filter(array_column($users, 'status_aktif')));
$grid     = 'md:grid md:grid-cols-[minmax(0,2.3fr)_minmax(0,1fr)_minmax(0,1.3fr)_6.5rem_1.25rem] md:items-center md:gap-4';
$seg      = 'flex min-h-11 flex-1 cursor-pointer items-center justify-center whitespace-nowrap rounded px-2.5 text-sm sm:px-3 text-ink-600 transition-colors '
	.'hover:text-ink-900 has-[:checked]:bg-white has-[:checked]:font-semibold has-[:checked]:text-ink-900 has-[:checked]:shadow-sm '
	.'has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-accent mouse:lg:min-h-9 sm:flex-none';
$units    = array('' => array('Semua', 'Semua'), 'retail' => array('Retail', 'Retail'), 'pdc' => array('PDC', 'Primaderma Center'));
$statuses = array('' => 'Semua', 'aktif' => 'Aktif', 'nonaktif' => 'Nonaktif');
$badge    = function ($text, $warn = FALSE) {
	return '<span class="inline-flex items-center gap-1 whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-semibold '
		.($warn ? 'text-brand-peach-800' : 'bg-brand-peach-100 text-brand-peach-800').'">'.($warn ? icon('warning', 'h-3.5 w-3.5') : '').$text.'</span>';
};
?>
<div class="mb-4 flex flex-col gap-3 lg:flex-row lg:items-center group-data-[split]/pg:flex-col group-data-[split]/pg:items-stretch" data-user-filters>
	<label class="relative block lg:w-80 lg:shrink-0 group-data-[split]/pg:w-full">
		<span class="sr-only">Cari pengguna</span>
		<span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-ink-500"><?= icon('search', 'h-4 w-4') ?></span>
		<input type="search" placeholder="Cari nama atau email" class="<?= UI_FILTER ?> pl-9" data-user-search autocomplete="off">
	</label>
	<div class="flex gap-2 sm:gap-3">
		<fieldset class="flex min-w-0 flex-1 gap-1 rounded-md bg-line-100 p-1 sm:flex-none">
			<legend class="sr-only">Bagian</legend>
			<?php foreach ($units as $k => $u): ?>
				<label class="<?= $seg ?>"><input type="radio" name="pg_unit" value="<?= $k ?>" class="sr-only" <?= $k === '' ? 'checked' : '' ?> data-user-unit>
					<span class="lg:hidden"><?= $u[0] ?></span><span class="hidden lg:inline"><?= $u[1] ?></span></label>
			<?php endforeach; ?>
		</fieldset>
		<fieldset class="hidden gap-1 rounded-md bg-line-100 p-1 sm:flex">
			<legend class="sr-only">Status</legend>
			<?php foreach ($statuses as $k => $text): ?>
				<label class="<?= $seg ?>"><input type="radio" name="pg_status" value="<?= $k ?>" class="sr-only" <?= $k === '' ? 'checked' : '' ?> data-user-status><?= $text ?></label>
			<?php endforeach; ?>
		</fieldset>
		<label class="w-[9.5rem] shrink-0 sm:hidden"><span class="sr-only">Status</span>
			<select class="<?= UI_FILTER ?>" data-user-status-select>
				<option value="">Semua status</option><option value="aktif">Aktif</option><option value="nonaktif">Nonaktif</option>
			</select></label>
	</div>
</div>
<p class="mb-3 hidden items-center gap-2 text-sm text-ink-700" data-user-role-chip>Role:
	<span class="inline-flex items-center gap-1 rounded-full bg-line-100 py-0.5 pl-3 pr-1 font-medium text-ink-900"><span data-user-role-name></span>
		<button type="button" class="grid h-7 w-7 place-items-center rounded-full hover:bg-line-200" aria-label="Hapus saringan role" data-user-role-clear><?= icon('x', 'h-3.5 w-3.5') ?></button></span></p>

<div class="space-y-4 md:space-y-0 md:overflow-hidden md:rounded-lg md:border md:border-line-300 md:bg-white" data-user-list>
	<div class="hidden border-b border-line-300 bg-paper px-5 py-2.5 text-xs font-medium text-ink-600 <?= $grid ?>" aria-hidden="true">
		<span>Pengguna</span><span>Role</span><span>Wilayah</span><span>Status</span><span></span>
	</div>
	<?php foreach ($groups as $role => $list): $r = $roles[$role]; $unit = User_directory::unit($role); ?>
		<section class="overflow-hidden rounded-lg border border-line-300 bg-white md:rounded-none md:border-0 md:border-b md:border-line-200"
			aria-labelledby="pg-g-<?= $role ?>" data-user-group="<?= $role ?>">
			<h2 id="pg-g-<?= $role ?>" class="flex items-center justify-between gap-3 border-b border-line-200 px-4 py-3 md:bg-paper md:px-5 md:py-2">
				<span class="text-base font-semibold text-ink-900 md:text-xs md:uppercase md:tracking-wider md:text-ink-600"><?= html_escape($r['nama_role']) ?>
					<span class="ml-1 font-normal text-ink-600 tabular" data-user-group-count><?= count($list) ?></span></span>
				<span class="text-sm font-normal text-ink-600 md:text-xs"><?= User_directory::UNITS[$unit] ?></span>
			</h2>
			<ul class="divide-y divide-line-100">
				<?php foreach ($list as $u): $twin = isset($twin_ids[$u['id']]); $area = User_directory::area_label($u); $me = $u['id'] === $user['id'];
					$data = array('id' => $u['id'], 'nama_lengkap' => $u['nama_lengkap'], 'email' => $u['email'], 'username' => (string) $u['username'], 'role' => $u['role'],
						'kota_id' => $u['kota_id'], 'kota_ids' => $u['kota_ids'], 'status_aktif' => $u['status_aktif'] ? 1 : 0,
						'dibuat' => tanggal_indo($u['dibuat_pada'], 'short').' '.date('Y', strtotime($u['dibuat_pada'])), 'override' => $u['override'],
						'pin' => (bool) $u['pin_ttd_diatur'], 'me' => $me, 'inisial' => initials($u['nama_lengkap']),
						'followup' => isset($followups[$u['id']]) ? $followups[$u['id']] : 0); ?>
					<li data-user-row="<?= $u['id'] ?>" data-role="<?= $u['role'] ?>" data-unit="<?= $unit ?>" data-status="<?= $u['status_aktif'] ? 'aktif' : 'nonaktif' ?>"
						data-q="<?= html_escape(mb_strtolower($u['nama_lengkap'].' '.$u['email'].' '.$u['username'])) ?>">
						<button type="button" class="flex w-full items-center gap-3 px-4 py-3 text-left transition-colors hover:bg-paper focus-visible:bg-paper aria-[current]:bg-accent-soft/60 md:px-5 <?= $grid ?>"
							data-user-open="<?= json_attr($data) ?>" aria-label="Buka <?= html_escape($u['nama_lengkap']) ?>">
							<span class="flex min-w-0 flex-1 items-center gap-3">
								<?= avatar($u['nama_lengkap'], 'h-10 w-10 text-sm') ?>
								<span class="min-w-0">
									<span class="flex flex-wrap items-center gap-x-2 font-semibold text-ink-900 <?= $u['status_aktif'] ? '' : 'opacity-60' ?>">
										<span class="break-words"><?= html_escape($u['nama_lengkap']) ?></span>
										<?php if ($me): ?><span class="text-xs font-normal text-ink-600">(Anda)</span><?php endif; ?>
										<?php if ($twin): ?><span class="hidden md:inline"><?= $badge('Akun ganda') ?></span><?php endif; ?></span>
									<span class="block break-all text-sm text-ink-600"><?= html_escape($u['email']) ?></span>
									<span class="mt-0.5 flex flex-wrap items-center gap-2 text-sm text-ink-700 md:hidden">
										<?= $area === '' ? $badge('Belum diatur', TRUE) : '<span>'.html_escape($area).'</span>' ?>
										<?php if ($twin): ?><?= $badge('Akun ganda') ?><?php endif; ?>
										<?php if ( ! $u['status_aktif']): ?><span class="text-xs font-semibold text-ink-600">Nonaktif</span><?php endif; ?></span>
								</span>
							</span>
							<span class="hidden md:block"><?= role_badge($u['role'], $u['role_label']) ?></span>
							<span class="hidden text-sm text-ink-700 md:block" data-user-area><?= $area === '' ? $badge('Belum diatur', TRUE) : html_escape($area) ?></span>
							<span class="hidden items-center gap-1.5 text-sm font-medium md:flex <?= $u['status_aktif'] ? 'text-brand-mint-800' : 'text-ink-600' ?>">
								<span class="h-2 w-2 rounded-full <?= $u['status_aktif'] ? 'bg-brand-mint-600' : 'bg-line-500' ?>" aria-hidden="true"></span><?= $u['status_aktif'] ? 'Aktif' : 'Nonaktif' ?></span>
							<?= icon('chevron-right', 'h-5 w-5 shrink-0 text-ink-500') ?>
						</button>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
	<?php endforeach; ?>
	<div class="hidden rounded-lg border border-line-300 bg-white md:rounded-none md:border-0" data-user-empty>
		<?= empty_state('Tidak ada pengguna', 'Coba kata kunci atau saringan lain.') ?></div>
	<p class="hidden border-t border-line-200 px-5 py-3 text-sm text-ink-600 md:block tabular" data-user-total>
		<?= count($users) ?> pengguna · <?= $active ?> aktif · <?= count($users) - $active ?> nonaktif</p>
</div>
<p class="mt-3 text-center text-sm text-ink-600 md:hidden tabular"><?= count($users) ?> pengguna · <?= $active ?> aktif · <?= count($users) - $active ?> nonaktif</p>
