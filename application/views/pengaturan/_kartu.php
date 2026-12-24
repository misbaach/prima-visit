<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Kisi kartu Pengaturan (Settings_hub): tiap kartu = tautan ke satu halaman pengaturan + ringkasan status.
 * Variabel: $cards (Settings_hub::general / pdc), $plain (TRUE = ikon netral, untuk bagian Umum).
 */
$tones = array('' => 'text-ink-600', 'ok' => 'font-medium text-brand-mint-800', 'warn' => 'text-ink-700');
?>
<div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
	<?php foreach ($cards as $c): $warn = $c['nada'] === 'warn'; ?>
		<a href="<?= site_url($c['url']) ?>" data-settings-card="<?= $c['kunci'] ?>"
			class="group flex flex-col rounded-xl border bg-white p-5 transition-colors hover:shadow-sm <?= $warn ? 'border-amber-300 hover:border-amber-400' : 'border-line-300 hover:border-line-500' ?>">
			<span class="flex items-start justify-between gap-3">
				<span class="grid h-11 w-11 shrink-0 place-items-center rounded-lg <?= $plain ? 'bg-line-100 text-ink-700' : 'bg-brand-pink-50 text-accent' ?>">
					<?= icon($c['ikon'], 'h-5 w-5') ?></span>
				<?php if ($warn): ?><span class="rounded-full bg-amber-100 px-2.5 py-1 text-xs font-semibold text-amber-900" data-settings-flag>Perlu dicek</span><?php endif; ?>
			</span>
			<span class="mt-4 text-base font-semibold text-ink-900 group-hover:text-accent-strong"><?= html_escape($c['judul']) ?></span>
			<span class="mt-1 text-sm <?= $tones[$c['nada']] ?>" data-settings-status><?= html_escape($c['teks']) ?></span>
		</a>
	<?php endforeach; ?>
</div>
