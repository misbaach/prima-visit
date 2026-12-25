<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Pil status follow up (Retail_followup_model::TABS) dengan jumlah — daftar BA & tab Daftar pemantau (revisi UI 25 Des 2026).
 * Variabel: $f (tab aktif), $counts, $link (closure: array ubahan query → URL), $labels (label pengganti per tab, opsional).
 */
$labels = isset($labels) ? $labels : array();
?>
<nav class="scrollbar-thin -mx-1 flex gap-2 overflow-x-auto px-1 pb-1 md:flex-wrap md:overflow-visible" aria-label="Status follow up" data-fu-tabs>
	<?php foreach (Retail_followup_model::TABS as $kode => $t): $on = $f['tab'] === $kode; ?>
		<a href="<?= $link(array('tab' => $kode)) ?>" title="<?= html_escape($t[1]) ?>" <?= $on ? 'aria-current="page"' : '' ?> data-fu-tab="<?= $kode ?>"
			class="flex min-h-11 shrink-0 items-center gap-2 whitespace-nowrap rounded-full border px-4 text-sm font-medium transition-colors mouse:lg:min-h-10 <?= $on ? 'border-accent bg-accent text-white' : 'border-line-300 bg-white text-ink-700 hover:bg-paper' ?>">
			<?= isset($labels[$kode]) ? $labels[$kode] : $t[0] ?>
			<span class="min-w-[1.25rem] rounded-full px-1.5 text-center text-xs font-semibold tabular <?= $on ? 'bg-white/20 text-white' : 'bg-line-100 text-ink-700' ?>" data-fu-tab-count><?= angka($counts[$kode]) ?></span>
		</a>
	<?php endforeach; ?>
</nav>
