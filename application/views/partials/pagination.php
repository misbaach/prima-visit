<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Pagination sederhana yang mempertahankan query string filter.
 * Variabel: $page_no, $pages, $total, $per_page, $base (uri), $per_options (opsional: pilihan baris per halaman, parameter ?per=),
 * $pager_extra (opsional: HTML terpercaya di sisi kiri, mis. keterangan warna kanal)
 */
$q = $_GET;
$link = function ($p) use ($q, $base) { $q['page'] = $p; return site_url($base).'?'.http_build_query($q); };
$from = $total ? ($page_no - 1) * $per_page + 1 : 0;
$to   = min($total, $page_no * $per_page);
$num  = function ($p) use ($link, $page_no) {
	return '<a href="'.$link($p).'" class="grid h-11 min-w-[2.75rem] place-items-center rounded-lg px-2 tabular mouse:xl:h-8 mouse:xl:min-w-[2rem] '
		.($p === $page_no ? 'bg-accent font-medium text-white" aria-current="page' : 'text-ink-600 hover:bg-line-100').'">'.$p.'</a>';
};
$gap  = '<span class="px-1 text-ink-500" aria-hidden="true">…</span>';
$lo   = max(1, $page_no - 2);
$hi   = min($pages, $page_no + 2);
?>
<div class="flex flex-col items-center justify-between gap-3 border-t border-line-200 px-5 py-3 text-sm text-ink-600 sm:flex-row">
	<div class="flex flex-wrap items-center gap-x-4 gap-y-2">
		<p>Menampilkan <span class="font-medium text-ink-700 tabular"><?= $from ?>–<?= $to ?></span> dari <span class="font-medium text-ink-700 tabular"><?= angka($total) ?></span></p>
		<?php if ( ! empty($per_options)): ?>
			<form method="get" action="<?= site_url($base) ?>" class="flex items-center gap-2" data-per-page>
				<?php foreach (array_filter(explode('&', http_build_query(array_diff_key($q, array('per' => 1, 'page' => 1))))) as $pair):
					list($k, $v) = array_map('urldecode', explode('=', $pair, 2)) + array(1 => ''); ?>
					<input type="hidden" name="<?= html_escape($k) ?>" value="<?= html_escape($v) ?>"><?php endforeach; ?>
				<label for="per-page">Per halaman</label>
				<select id="per-page" name="per" data-autosubmit class="<?= UI_FILTER ?> !w-auto">
					<?php foreach ($per_options as $n): ?><option value="<?= $n ?>" <?= $n === $per_page ? 'selected' : '' ?>><?= $n ?></option><?php endforeach; ?>
				</select>
			</form>
		<?php endif; ?>
		<?= empty($pager_extra) ? '' : '<span class="flex flex-wrap gap-x-4 gap-y-1">'.$pager_extra.'</span>' ?>
	</div>
	<?php if ($pages > 1): ?>
	<nav class="flex items-center gap-1" aria-label="Halaman">
		<a href="<?= $page_no > 1 ? $link($page_no - 1) : '#' ?>" class="<?= UI_ICON_BTN ?> <?= $page_no > 1 ? '' : 'pointer-events-none opacity-40' ?>" aria-label="Sebelumnya"><?= icon('chevron-left', 'h-4 w-4') ?></a>
		<?php if ($lo > 1): ?><?= $num(1) ?><?= $lo > 2 ? $gap : '' ?><?php endif; ?>
		<?php for ($p = $lo; $p <= $hi; $p++) echo $num($p); ?>
		<?php if ($hi < $pages): ?><?= $hi < $pages - 1 ? $gap : '' ?><?= $num($pages) ?><?php endif; ?>
		<a href="<?= $page_no < $pages ? $link($page_no + 1) : '#' ?>" class="<?= UI_ICON_BTN ?> <?= $page_no < $pages ? '' : 'pointer-events-none opacity-40' ?>" aria-label="Berikutnya"><?= icon('chevron-right', 'h-4 w-4') ?></a>
	</nav>
	<?php endif; ?>
</div>
