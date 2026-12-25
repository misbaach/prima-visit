<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Kartu template WhatsApp (revisi UI 25 Des 2026): judul, jenis, isi dengan {variabel} disorot — atau contoh isi bila "Tampilkan contoh
 * isi" dicentang (wadah group/tpl[data-sample]). Variabel: $t (template), $sample (Retail_wa_template_model::sample_vars),
 * $actions (HTML tombol di bawah isi), $tools (HTML tombol ikon di samping jenis, opsional).
 */
$tools = isset($tools) ? $tools : '';
?>
<article class="flex flex-col rounded-lg border border-line-200 bg-white p-4 sm:p-5" data-tpl-item="<?= $t['id'] ?>">
	<div class="flex items-start justify-between gap-3">
		<h3 class="min-w-0 pt-1 text-base font-semibold text-ink-900"><?= html_escape($t['nama']) ?></h3>
		<div class="flex shrink-0 items-center gap-2">
			<?= (int) $t['aktif'] ? '' : status_badge('Nonaktif') ?>
			<span class="whitespace-nowrap rounded-full bg-line-100 px-2.5 py-1 text-xs font-medium text-ink-700"><?= Retail_wa_template_model::KINDS[$t['jenis']] ?></span>
			<?= $tools ?>
		</div>
	</div>
	<p class="mt-3 whitespace-pre-line break-words text-sm leading-relaxed text-ink-800 group-data-[sample]/tpl:hidden" data-tpl-raw><?= wa_template_html($t['isi']) ?></p>
	<p class="mt-3 hidden whitespace-pre-line break-words rounded-md bg-brand-mint-50 px-3 py-2 text-sm leading-relaxed text-ink-800 group-data-[sample]/tpl:block" data-tpl-sample><?= html_escape(Wa_message::render($t['isi'], $sample)) ?></p>
	<?php if ($actions): ?><div class="mt-4 flex flex-wrap gap-2"><?= $actions ?></div><?php endif; ?>
</article>
