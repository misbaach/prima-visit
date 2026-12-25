<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Tab Role: role per bagian (Retail · Primaderma Center · Semua bagian) — tugas, jumlah pengguna (tautan ke tab Pengguna tersaring
 * role itu), jumlah permission (tautan ke halaman Permission). Tabel di ≥ md, kartu di HP.
 * Variabel: $roles, $role_order, $role_count, $role_perms.
 */
$by_unit = array_fill_keys(array_keys(User_directory::UNITS), array());
foreach ($role_order as $k) $by_unit[User_directory::unit($k)][] = $k;
$grid  = 'md:grid md:grid-cols-[11rem_minmax(0,1fr)_8rem_9.5rem] md:items-center md:gap-4';
$users_link = function ($k) use ($role_count) {
	$n = isset($role_count[$k]) ? $role_count[$k] : 0;
	return $n ? '<a href="'.site_url('pengguna').'?role='.$k.'" class="'.UI_LINK.' -my-2 inline-flex min-h-11 items-center tabular mouse:lg:min-h-0" data-role-users="'.$k.'">'
		.$n.' pengguna</a>' : '<span class="text-ink-600">Belum ada</span>';
};
$perm_link = function ($k) use ($role_perms) {
	return '<a href="'.site_url('permission').'?role='.$k.'" class="'.UI_LINK.' -my-2 inline-flex min-h-11 items-center gap-1 tabular mouse:lg:min-h-0">'
		.count($role_perms[$k]).' permission '.icon('arrow-right', 'h-4 w-4').'</a>';
};
?>
<p class="mb-4 max-w-3xl text-sm text-ink-700">Role menentukan menu dan data yang bisa dibuka. Klik jumlah pengguna untuk melihat orangnya.
	Isi permission diubah di halaman <a href="<?= site_url('permission') ?>" class="font-medium text-accent-strong underline-offset-2 hover:underline">Permission</a>.</p>

<div class="space-y-4 md:space-y-0 md:overflow-hidden md:rounded-lg md:border md:border-line-300 md:bg-white" data-role-list>
	<div class="hidden border-b border-line-300 bg-paper px-5 py-2.5 text-xs font-medium text-ink-600 <?= $grid ?>" aria-hidden="true">
		<span>Role</span><span>Tugas</span><span>Pengguna</span><span>Permission</span>
	</div>
	<?php foreach ($by_unit as $unit => $keys): if ( ! $keys) continue; ?>
		<section class="overflow-hidden rounded-lg border border-line-300 bg-white md:rounded-none md:border-0 md:border-b md:border-line-200 md:last:border-b-0"
			aria-labelledby="rl-<?= $unit ?>" data-role-unit="<?= $unit ?>">
			<h2 id="rl-<?= $unit ?>" class="border-b border-line-200 px-4 py-3 text-base font-semibold text-ink-900 md:bg-paper md:px-5 md:py-2 md:text-xs md:uppercase md:tracking-wider md:text-ink-600">
				<?= User_directory::UNITS[$unit] ?></h2>
			<ul class="divide-y divide-line-100">
				<?php foreach ($keys as $k): ?>
					<li class="px-4 py-3 md:px-5 <?= $grid ?>" data-role-row="<?= $k ?>">
						<div><?= role_badge($k, $roles[$k]['nama_role']) ?></div>
						<p class="mt-1.5 text-sm text-ink-700 md:mt-0"><?= html_escape((string) $roles[$k]['deskripsi']) ?></p>
						<div class="mt-1 flex flex-wrap items-center gap-x-4 text-sm md:contents">
							<span><?= $users_link($k) ?></span>
							<span><?= $perm_link($k) ?></span>
						</div>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
	<?php endforeach; ?>
</div>
