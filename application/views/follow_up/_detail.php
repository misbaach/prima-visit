<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Panel follow up BA (revisi UI 25 Des 2026): satu bagian per follow up, ditampilkan assets/js/follow-up.js. Direncanakan: kotak pesan
 * (pilih template / ubah teks → tautan WhatsApp ikut berubah; "Tandai terkirim" mengirim isi kotak itu dan menguncinya). Terkirim /
 * dibalas: pesan terkunci + tombol hasil. {nama_ba} sudah terisi nama panggilan BA ($sender).
 * Variabel: $fu, $vars, $c, $edit, $dnc, $context, $pesan, $recent, $sender, $fu_templates.
 */
$plan   = $fu['status'] === 'direncanakan';
$open   = in_array($fu['status'], Retail_followup_model::OPEN, TRUE);
$id     = (int) $fu['id'];
$phone  = Wa_message::number($fu['no_hp']);
$wa     = $pesan !== NULL && $phone ? Wa_message::link($fu['no_hp'], $pesan) : NULL;
$first  = reset($fu['log']) ?: NULL;
$last   = end($fu['log']) ?: NULL;
$result = array_diff(Retail_followup_model::NEXT[$fu['status']], array('batal', 'terkirim'));
$note   = 'mt-3 flex items-start gap-1.5 text-sm';
?>
<section hidden class="space-y-4" data-fu-detail data-fu-item="<?= $id ?>" data-fu-state="<?= $fu['status'] ?>" aria-labelledby="fu-d-<?= $id ?>"
	data-fu-vars="<?= json_attr($vars + array('nama_ba' => $sender)) ?>">
	<div class="flex items-start justify-between gap-3">
		<div class="min-w-0">
			<div class="flex flex-wrap items-center gap-x-3 gap-y-1">
				<h2 id="fu-d-<?= $id ?>" class="text-xl font-semibold text-ink-900 sm:text-2xl"><?= html_escape($fu['nama_customer']) ?></h2>
				<?= retail_followup_pill($fu) ?>
			</div>
			<p class="mt-1 text-base tabular text-ink-700"><?= format_hp($fu['no_hp']) ?></p>
			<p class="mt-1 text-sm text-ink-600"><?= retail_followup_source($fu) ?><?php if ($context): ?> · <span data-fu-context><?= html_escape($context) ?></span><?php endif; ?></p>
			<?php if ($fu['dipindah_nama']): ?>
				<p class="text-sm text-ink-600" data-fu-moved>Dipindahkan dari <?= html_escape($fu['dipindah_nama']) ?> · <?= tanggal_indo(substr($fu['dipindah_pada'], 0, 10), 'short') ?></p>
			<?php endif; ?>
		</div>
		<div class="flex shrink-0 gap-1">
			<?php $this->load->view('follow_up/_aksi', array('menu_id' => 'fu-more-'.$id, 'hooks' => TRUE)); ?>
			<button type="button" class="<?= UI_ICON_BTN ?> xl:hidden" data-modal-close aria-label="Tutup"><?= icon('x', 'h-5 w-5') ?></button>
		</div>
	</div>
	<?php if ($fu['catatan']): ?>
		<p class="rounded-md bg-brand-cream-50 px-3 py-2 text-sm text-ink-800" data-fu-note><span class="font-medium">Catatan:</span> <?= html_escape($fu['catatan']) ?></p>
	<?php endif; ?>
	<?php if ($open && $dnc): ?>
		<div class="flex flex-wrap items-center justify-between gap-3 rounded-md border border-brand-pink-300 bg-brand-pink-50 px-3 py-2" data-fu-blocked>
			<p class="text-sm font-medium text-brand-pink-800"><?= icon('x-circle', 'mr-1 inline h-4 w-4') ?> Customer meminta tidak dihubungi — batalkan follow up ini.</p>
			<button type="button" class="<?= UI_BTN_DANGER_OUTLINE ?>" data-confirm="Follow up ini dibatalkan dan tidak perlu dikirim lagi." data-confirm-title="Batalkan follow up?"
				data-confirm-ok="Batalkan" data-confirm-url="follow-up/status/<?= $id ?>" data-confirm-data="<?= json_attr(array('status' => 'batal')) ?>">Batalkan</button>
		</div>
	<?php elseif ($recent): ?>
		<p class="<?= $note ?> rounded-md border border-brand-peach-300 bg-brand-peach-50 px-3 py-2 font-medium text-brand-peach-800" data-fu-recent><?= icon('warning', 'mt-0.5 h-4 w-4 shrink-0') ?> <?= html_escape($recent) ?></p>
	<?php endif; ?>

	<?php if ($plan && ! $dnc): ?>
		<div class="rounded-lg border border-line-200 bg-white p-4 sm:p-5" data-fu-send="<?= $id ?>" data-fu-phone-wa="<?= html_escape((string) $phone) ?>">
			<div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
				<label for="fu-text-<?= $id ?>" class="text-base font-semibold text-ink-900">Pesan</label>
				<div class="w-full sm:w-64">
					<label for="fu-tpl-<?= $id ?>" class="sr-only">Template pesan</label>
					<select id="fu-tpl-<?= $id ?>" class="<?= UI_FILTER ?>" data-fu-send-template>
						<option value="" data-isi="">Tanpa template</option>
						<?php foreach ($fu_templates as $t): ?>
							<option value="<?= $t['id'] ?>" data-isi="<?= html_escape($t['isi']) ?>" <?= (int) $t['id'] === (int) $fu['template_id'] ? 'selected' : '' ?>>
								<?= html_escape($t['nama']).($t['pemilik_id'] ? ' (milik saya)' : '') ?></option>
						<?php endforeach; ?>
					</select>
				</div>
			</div>
			<textarea id="fu-text-<?= $id ?>" rows="6" maxlength="<?= Wa_message::MAX_LENGTH ?>" class="<?= UI_INPUT ?> mt-3 leading-relaxed"
				placeholder="Pilih template atau tulis pesan untuk customer." data-fu-message data-fu-send-text><?= html_escape((string) $pesan) ?></textarea>
			<?php if ($pesan === NULL): ?>
				<p class="mt-2 text-sm text-ink-600" data-fu-no-message>Belum ada pesan WhatsApp — pilih template atau tulis pesannya.</p>
			<?php endif; ?>
			<?php if ( ! $phone): ?>
				<p class="mt-2 text-sm font-medium text-brand-pink-800">Nomor HP ini tidak bisa dibuka di WhatsApp — perbaiki di profil customer.</p>
			<?php endif; ?>
			<p class="mt-2 hidden text-sm font-medium text-red-700" role="alert" data-fu-send-error></p>
			<div class="mt-4 flex flex-wrap items-center gap-x-3 gap-y-2">
				<a <?= $wa ? 'href="'.html_escape($wa).'"' : 'aria-disabled="true"' ?> target="_blank" rel="noopener" data-fu-wa
					class="<?= UI_BTN_PRIMARY ?> aria-disabled:pointer-events-none aria-disabled:opacity-50 max-sm:flex-1 max-sm:px-2"><?= icon('chat', 'h-4 w-4') ?> Buka WhatsApp</a>
				<button type="button" class="<?= UI_BTN ?> max-sm:flex-1 max-sm:px-2" data-fu-status="terkirim" data-fu-url="follow-up/status/<?= $id ?>" data-fu-from="[data-fu-send='<?= $id ?>']"
					<?= $pesan === NULL ? 'disabled' : '' ?>><?= icon('check', 'h-4 w-4') ?> Tandai terkirim</button>
				<p class="basis-full text-sm text-ink-600 2xl:basis-auto 2xl:flex-1">Terbuka di WhatsApp Web atau HP. Setelah terkirim, kembali ke sini lalu tandai terkirim.</p>
			</div>
		</div>
	<?php elseif ($pesan !== NULL && ! $plan): ?>
		<div class="rounded-lg border border-line-200 bg-white p-4 sm:p-5">
			<h3 class="text-base font-semibold text-ink-900"><?= $fu['terkirim_pada'] ? 'Pesan terkirim' : 'Pesan' ?></h3>
			<p class="mt-3 whitespace-pre-line break-words rounded-md bg-paper px-3 py-2 text-sm leading-relaxed text-ink-800" data-fu-message><?= html_escape($pesan) ?></p>
			<?php if ($result): ?>
				<div class="mt-4 flex flex-wrap items-center gap-2">
					<p class="mr-1 text-sm text-ink-600">Bagaimana hasilnya?</p>
					<?php foreach ($result as $to): ?>
						<button type="button" class="<?= UI_BTN ?>" data-fu-status="<?= $to ?>" data-fu-url="follow-up/status/<?= $id ?>"><?= Retail_followup_model::LABELS[$to] ?></button>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</div>
	<?php endif; ?>
	<p class="text-xs text-ink-600">
		<span data-fu-made><?= $first ? 'Dibuat '.html_escape($first['oleh']).' · '.waktu_lalu($first['pada']) : '' ?></span>
		<?= $last && $last !== $first ? ' · '.Retail_followup_model::LABELS[$last['status']].' oleh '.html_escape($last['oleh']).' · '.waktu_lalu($last['pada']) : '' ?>
	</p>
</section>
