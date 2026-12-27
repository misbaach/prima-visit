<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Bilah kanal Laporan Analitik (Sales_channel::options): Semua | Offline | Online, lalu sub-kanal grup yang dibuka. Tanpa JS — tautan.
 * Variabel: $options, $kanal, $url (pilihan → URL), $dot (kanal/grup → kotak warna)
 */
$pick = $kanal['pick'];
$chip = function ($on) {
	return 'inline-flex min-h-11 items-center gap-1.5 whitespace-nowrap rounded-full px-3 text-sm font-medium mouse:lg:min-h-8 '
		.($on ? 'bg-ink-900 text-white' : 'border border-line-300 bg-white text-ink-700 hover:text-ink-900');
};
?>
<div class="flex flex-wrap items-center gap-2" data-al-kanal="<?= html_escape($pick) ?>">
	<?php if ($options['tabs']): ?>
		<nav class="<?= UI_TABS ?> max-w-full" aria-label="Kanal">
			<?php foreach ($options['tabs'] as $k => $label): $on = $pick === $k || Sales_channel::group_of($pick) === $k; ?>
				<a href="<?= $url($k) ?>" class="<?= $on ? UI_TAB_ACTIVE : UI_TAB ?>" <?= $on ? 'aria-current="true"' : '' ?>
					data-al-kanal-tab="<?= $k ?>"><?= $k === Sales_channel::ALL ? '' : $dot($k) ?><?= html_escape($label) ?></a>
			<?php endforeach; ?>
		</nav>
	<?php endif; ?>
	<?php if ($options['subs']): $group = $options['group']; ?>
		<nav class="flex flex-wrap gap-2" aria-label="Kanal <?= Sales_channel::GROUPS[$group] ?>">
			<?php $all = $pick === $group || ($pick === Sales_channel::ALL && ! $options['tabs']); ?>
			<a href="<?= $url($options['tabs'] ? $group : Sales_channel::ALL) ?>" class="<?= $chip($all) ?>" <?= $all ? 'aria-current="true"' : '' ?>
				data-al-sub="<?= $group ?>">Semua <?= strtolower(Sales_channel::GROUPS[$group]) ?></a>
			<?php foreach ($options['subs'] as $c): $on = $pick === $c; ?>
				<a href="<?= $url($c) ?>" class="<?= $chip($on) ?>" <?= $on ? 'aria-current="true"' : '' ?> data-al-sub="<?= $c ?>"><?= $dot($c) ?>
					<?= html_escape(Sales_channel::label($c)) ?></a>
			<?php endforeach; ?>
		</nav>
	<?php endif; ?>
</div>
