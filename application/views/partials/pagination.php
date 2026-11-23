<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Pagination sederhana yang mempertahankan query string filter.
 * Variabel: $page_no, $pages, $total, $per_page, $base (uri)
 */
$q = $_GET;
$link = function ($p) use ($q, $base) { $q['page'] = $p; return site_url($base).'?'.http_build_query($q); };
$from = $total ? ($page_no - 1) * $per_page + 1 : 0;
$to   = min($total, $page_no * $per_page);
?>
<div class="flex flex-col items-center justify-between gap-3 border-t border-line-200 px-5 py-3 text-sm text-ink-600 sm:flex-row">
	<p>Menampilkan <span class="font-medium text-ink-700 tabular"><?= $from ?>–<?= $to ?></span> dari <span class="font-medium text-ink-700 tabular"><?= $total ?></span></p>
	<?php if ($pages > 1): ?>
	<nav class="flex items-center gap-1" aria-label="Halaman">
		<a href="<?= $page_no > 1 ? $link($page_no - 1) : '#' ?>" class="<?= UI_ICON_BTN ?> <?= $page_no > 1 ? '' : 'pointer-events-none opacity-40' ?>" aria-label="Sebelumnya"><?= icon('chevron-left', 'h-4 w-4') ?></a>
		<?php for ($p = max(1, $page_no - 2); $p <= min($pages, $page_no + 2); $p++): ?>
			<a href="<?= $link($p) ?>" class="grid h-11 min-w-[2.75rem] place-items-center rounded-lg px-2 tabular mouse:xl:h-8 mouse:xl:min-w-[2rem] <?= $p === $page_no ? 'bg-accent font-medium text-white' : 'text-ink-600 hover:bg-line-100' ?>" <?= $p === $page_no ? 'aria-current="page"' : '' ?>><?= $p ?></a>
		<?php endfor; ?>
		<a href="<?= $page_no < $pages ? $link($page_no + 1) : '#' ?>" class="<?= UI_ICON_BTN ?> <?= $page_no < $pages ? '' : 'pointer-events-none opacity-40' ?>" aria-label="Berikutnya"><?= icon('chevron-right', 'h-4 w-4') ?></a>
	</nav>
	<?php endif; ?>
</div>
