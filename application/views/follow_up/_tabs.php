<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Kepala halaman Follow up pemantau (revisi UI 25 Des 2026): judul + tab garis bawah Ringkasan · Daftar (lencana jatuh tempo) ·
 * Template WA · Aturan otomatis — dua terakhir hanya untuk followup.template (Admin). Tiap tab = halaman sendiri (URL lama tetap).
 * Variabel: $active ('ringkasan' | 'daftar' | 'template' | 'aturan'), $due, $can_template, $actions (HTML tombol, opsional).
 */
$tabs = array('ringkasan' => array('Ringkasan', 'follow-up/pantau'), 'daftar' => array('Daftar', 'follow-up'));
if ($can_template) $tabs += array('template' => array('Template WA', 'follow-up/template'), 'aturan' => array('Aturan otomatis', 'follow-up/aturan'));
$actions = isset($actions) ? $actions : '';
?>
<div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
	<div class="min-w-0">
		<h1 class="text-2xl text-ink-900 sm:leading-tight">Follow up</h1>
		<p class="mt-1 max-w-2xl text-sm text-ink-600">BA yang mengirim pesan dan menandai hasilnya. Di sini kamu memantau<?= $can_template ? ' dan mengatur' : ' hasilnya' ?>.</p>
	</div>
	<?php if ($actions): ?><div class="flex shrink-0 flex-wrap gap-2"><?= $actions ?></div><?php endif; ?>
</div>
<nav class="scrollbar-thin mb-6 flex gap-6 overflow-x-auto border-b border-line-200 px-1 text-sm font-medium sm:gap-8" aria-label="Bagian follow up"
	data-fu-page-tabs="<?= $active ?>">
	<?php foreach ($tabs as $k => $t): $on = $active === $k; ?>
		<a href="<?= site_url($t[1]) ?>" <?= $on ? 'aria-current="page"' : '' ?> data-fu-page-tab="<?= $k ?>"
			class="-mb-px flex min-h-12 shrink-0 items-center gap-2 whitespace-nowrap border-b-2 px-1 transition-colors <?= $on ? 'border-accent font-semibold text-accent-strong' : 'border-transparent text-ink-600 hover:border-line-300 hover:text-ink-900' ?>">
			<?= $t[0] ?>
			<?php if ($k === 'daftar' && $due): ?>
				<span class="grid h-5 min-w-[1.25rem] place-items-center rounded-full bg-accent px-1.5 text-xs font-semibold text-white tabular" data-fu-due><span class="sr-only">jatuh tempo: </span><?= angka($due) ?></span>
			<?php endif; ?>
		</a>
	<?php endforeach; ?>
</nav>
