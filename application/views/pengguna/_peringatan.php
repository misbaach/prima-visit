<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Peringatan di atas daftar Pengguna: akun ganda (Pilih akun yang dipakai → dialog #twin-<n>) & akun Team Leader / Beauty Advisor
 * tanpa wilayah (Atur wilayah → panel akun pertama). Variabel: $twins, $no_area, $roles.
 */
if ( ! $twins && ! $no_area) return;
$first = function ($name) { return html_escape(explode(' ', trim($name))[0]); };
$row   = 'flex flex-col gap-3 px-4 py-3.5 sm:flex-row sm:items-center sm:justify-between sm:px-5';
$btn   = 'inline-flex min-h-11 shrink-0 items-center justify-center gap-1 self-start rounded-md border border-accent bg-white px-3.5 text-sm '
	.'font-semibold text-accent-strong transition-colors hover:bg-brand-pink-50 sm:self-auto mouse:lg:min-h-10';
$i = 0;
?>
<section class="mb-5 divide-y divide-brand-peach-200 overflow-hidden rounded-lg border border-brand-peach-300 bg-brand-peach-25" aria-label="Perlu dirapikan" data-user-warnings>
	<?php foreach ($twins as $name => $list): $i++; ?>
		<div class="<?= $row ?>" data-user-warning="ganda">
			<p class="flex min-w-0 gap-3 text-sm text-ink-700">
				<?= icon('warning', 'mt-0.5 h-5 w-5 shrink-0 text-brand-peach-700') ?>
				<span><b class="font-semibold text-ink-900">Akun ganda:</b> <?= html_escape($name) ?> aktif di <?= count($list) ?> email.</span>
			</p>
			<button type="button" class="<?= $btn ?>" data-modal-open="#twin-<?= $i ?>" data-user-twin-open>Pilih akun yang dipakai</button>
		</div>
	<?php endforeach; ?>
	<?php foreach ($no_area as $role => $list): $label = $roles[$role]['nama_role']; ?>
		<div class="<?= $row ?>" data-user-warning="wilayah" data-role="<?= $role ?>">
			<p class="flex min-w-0 gap-3 text-sm text-ink-700">
				<?= icon('warning', 'mt-0.5 h-5 w-5 shrink-0 text-brand-peach-700') ?>
				<span><b class="font-semibold text-ink-900"><?= count($list) ?> <?= html_escape($label) ?> tanpa wilayah:</b>
					<?= implode(', ', array_map($first, array_column($list, 'nama_lengkap'))) ?>. Tidak jelas toko mana yang boleh dilihat.</span>
			</p>
			<button type="button" class="<?= $btn ?>" data-user-fix-area="<?= $list[0]['id'] ?>">Atur wilayah</button>
		</div>
	<?php endforeach; ?>
</section>
