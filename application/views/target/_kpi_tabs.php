<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Tab KPI berbentuk pil di HP & tablet (di bawah lg): satu KPI tampil sekaligus ([data-kpi-panel], assets/js/target.js).
 * Variabel: $tab_kpis (kode KPI).
 */
if (count($tab_kpis) < 2) return;
$pill = 'inline-flex min-h-11 shrink-0 items-center whitespace-nowrap rounded-full border px-4 text-sm font-semibold transition-colors '
	.'aria-selected:border-accent aria-selected:bg-accent aria-selected:text-white';
?>
<div class="-mx-4 mb-4 flex gap-2 overflow-x-auto px-4 pb-1 lg:hidden" role="tablist" aria-label="KPI" data-kpi-tabs>
	<?php foreach ($tab_kpis as $i => $m): ?>
		<button type="button" role="tab" aria-selected="<?= $i ? 'false' : 'true' ?>" <?= $i ? 'tabindex="-1"' : '' ?>
			class="<?= $pill ?> border-line-300 bg-white text-ink-900" data-kpi-tab="<?= $m ?>"><?= Target_presenter::LABEL[$m] ?></button>
	<?php endforeach; ?>
</div>
