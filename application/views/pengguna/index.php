<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Pengguna & Role (revisi UI 26 Des 2026). Variabel: $users, $groups (role => akun), $roles, $role_order, $role_count, $cities,
 * $role_perms, $twins (akun ganda), $no_area (role => akun tanpa wilayah), $followups (ba_id => follow up terbuka), $tab.
 * Tab Pengguna: peringatan, saringan (cari, bagian, status), daftar per role → panel ubah (_panel). Tab Role: _role.
 */
$tab_cls = function ($on) {
	return '-mb-px flex min-h-12 flex-1 items-center justify-center gap-2 whitespace-nowrap border-b-2 px-3 text-sm transition-colors sm:flex-none '
		.($on ? 'border-accent font-semibold text-ink-900' : 'border-transparent text-ink-600 hover:border-line-300 hover:text-ink-900');
};
$count_cls = function ($on) { return 'rounded-full px-2 py-0.5 text-xs font-semibold tabular '.($on ? 'bg-accent-soft text-accent-strong' : 'bg-line-100 text-ink-700'); };
$add = '<button type="button" class="'.UI_BTN_PRIMARY.'" data-user-add>'.icon('plus', 'h-4 w-4')
	.'<span class="sm:hidden">Tambah</span><span class="hidden sm:inline">Tambah pengguna</span></button>';
$tabs = array('pengguna' => array('Pengguna', count($users)), 'role' => array('Role', count($roles)));
?>

<?= page_header('Pengguna & Role', NULL, $add) ?>

<div class="-mt-2 mb-5 flex border-b border-line-200" role="tablist" aria-label="Pengguna & Role">
	<?php foreach ($tabs as $k => $t): $on = $tab === $k; ?>
		<button type="button" role="tab" id="pg-tab-<?= $k ?>" aria-controls="pg-panel-<?= $k ?>" aria-selected="<?= $on ? 'true' : 'false' ?>"
			<?= $on ? '' : 'tabindex="-1"' ?> class="<?= $tab_cls($on) ?>" data-user-tab="<?= $k ?>"
			data-on="<?= $tab_cls(TRUE) ?>" data-off="<?= $tab_cls(FALSE) ?>">
			<?= $t[0] ?> <span class="<?= $count_cls($on) ?>" data-on="<?= $count_cls(TRUE) ?>" data-off="<?= $count_cls(FALSE) ?>"><?= $t[1] ?></span>
		</button>
	<?php endforeach; ?>
</div>

<div id="pg-panel-pengguna" role="tabpanel" aria-labelledby="pg-tab-pengguna" <?= $tab === 'pengguna' ? '' : 'hidden' ?> data-user-tabpanel="pengguna">
	<div class="group/pg xl:grid xl:items-start xl:gap-6 xl:data-[split]:grid-cols-[minmax(0,1fr)_26rem]" data-user-layout>
		<div class="min-w-0">
			<?php $this->load->view('pengguna/_peringatan'); ?>
			<?php $this->load->view('pengguna/_daftar'); ?>
		</div>
		<?php $this->load->view('pengguna/_panel'); ?>
	</div>
</div>

<div id="pg-panel-role" role="tabpanel" aria-labelledby="pg-tab-role" <?= $tab === 'role' ? '' : 'hidden' ?> data-user-tabpanel="role">
	<?php $this->load->view('pengguna/_role'); ?>
</div>

<?php $this->load->view('pengguna/_dialog'); ?>

<?= page_script('pengguna') ?>
