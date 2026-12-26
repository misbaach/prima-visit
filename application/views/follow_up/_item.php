<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Satu follow up di tab "Daftar" pemantau (revisi UI 25 Des 2026; label "Otomatis · …" untuk pemicu otomatis, 096): baca saja.
 * Kanan: status dari sisi BA ("Belum dikirim BA" — merah muda bila terlambat, kuning bila hari ini) + "Lihat pesan".
 * Variabel: $fu (Retail_followup_model::search). {nama_ba} di pesan = nama panggilan BA pemilik (pesan dikirim dari HP-nya).
 * Follow up yang dipindahkan Admin dari BA nonaktif (098) menampilkan "Dipindahkan dari …".
 */
$open   = in_array($fu['status'], Retail_followup_model::OPEN, TRUE);
$plan   = $fu['status'] === 'direncanakan';
$late   = retail_followup_late($fu);
$pesan  = Retail_followup_model::message($fu, Wa_message::sender(array('nama_lengkap' => $fu['ba_nama'], 'username' => $fu['ba_username'])));
$dnc    = (bool) $fu['jangan_hubungi_pada'];
$recent = $plan && ! $dnc ? retail_followup_recent($fu['pdc_terakhir'], $fu['retail_terakhir']) : '';
$vars   = Retail_followup_model::vars($fu);
$last   = end($fu['log']) ?: NULL;
$first  = reset($fu['log']) ?: NULL;
$due    = $plan && $fu['tanggal_rencana'] <= date('Y-m-d');
$state  = $plan ? ($due ? 'Belum dikirim BA' : 'Terjadwal') : Retail_followup_model::LABELS[$fu['status']];
$tone   = $plan ? ($late ? 'text-brand-pink-800' : ($due ? 'text-amber-800' : 'text-ink-600')) : 'text-ink-700';
$line   = array('Rencana '.tanggal_indo($fu['tanggal_rencana'], 'short'), '<span data-fu-ba>'.html_escape($fu['ba_nama']).'</span>'
	.( ! (int) $fu['ba_aktif'] && $open ? ' <span class="rounded bg-brand-peach-50 px-1.5 py-0.5 text-xs font-semibold text-brand-peach-800 ring-1 ring-inset ring-brand-peach-300" data-fu-ba-off>BA nonaktif</span>' : ''));
if ($fu['toko']) $line[] = html_escape($fu['toko']);
if ($vars['tanggal_kunjungan']) $line[] = (in_array($fu['sumber'], array('logbook', 'sample', 'pembelian'), TRUE) ? 'dari LogBook ' : 'kunjungan terakhir ').$vars['tanggal_kunjungan'];
?>
<li class="relative px-4 py-4 sm:px-5" data-fu-item="<?= $fu['id'] ?>" data-fu-state="<?= $fu['status'] ?>">
	<div class="flex gap-3 sm:gap-4">
		<span class="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-brand-pink-50 text-sm font-semibold text-accent-strong" aria-hidden="true"><?= html_escape(initials($fu['nama_customer'])) ?></span>
		<div class="min-w-0 flex-1 sm:pr-40">
			<div class="flex flex-wrap items-center gap-x-2 gap-y-1">
				<a href="<?= site_url('customer/lihat/'.$fu['customer_id']) ?>" class="font-semibold text-ink-900 hover:text-accent-strong"><?= html_escape($fu['nama_customer']) ?></a>
				<span class="text-sm tabular text-ink-600"><?= format_hp($fu['no_hp']) ?></span>
				<?= retail_followup_pill($fu) ?>
			</div>
			<p class="mt-0.5 text-sm text-ink-700"><?= retail_followup_source($fu) ?></p>
			<p class="text-sm text-ink-600" data-fu-context><?= implode(' · ', $line) ?></p>
			<?php if ($fu['dipindah_nama']): ?>
				<p class="text-sm text-ink-600" data-fu-moved>Dipindahkan dari <?= html_escape($fu['dipindah_nama']) ?> · <?= tanggal_indo(substr($fu['dipindah_pada'], 0, 10), 'short') ?></p>
			<?php endif; ?>
			<?php if ($fu['catatan']): ?>
				<p class="text-sm text-ink-700" data-fu-note><span class="font-medium">Catatan:</span> <?= html_escape($fu['catatan']) ?></p>
			<?php endif; ?>
			<?php if ($open && $dnc): ?>
				<p class="mt-1 text-sm font-medium text-brand-pink-800" data-fu-blocked><?= icon('x-circle', 'inline h-4 w-4') ?> Customer meminta tidak dihubungi.</p>
			<?php elseif ($recent): ?>
				<p class="mt-1 flex items-start gap-1.5 text-sm font-medium text-brand-peach-800" data-fu-recent><?= icon('warning', 'mt-0.5 h-4 w-4 shrink-0') ?> <?= html_escape($recent) ?></p>
			<?php endif; ?>
			<p class="mt-1 text-sm font-medium sm:absolute sm:right-5 sm:top-4 sm:mt-0 sm:text-right <?= $tone ?>" data-fu-ba-state><?= $state ?></p>
			<?php if ($pesan !== NULL): ?>
				<details class="group mt-1" data-fu-message-toggle>
					<summary class="inline-flex min-h-11 cursor-pointer list-none items-center gap-1 rounded-md text-sm font-medium text-accent-strong hover:underline mouse:lg:min-h-8 sm:absolute sm:right-5 sm:top-11 [&::-webkit-details-marker]:hidden">
						<span class="group-open:hidden">Lihat pesan</span><span class="hidden group-open:inline">Sembunyikan pesan</span>
					</summary>
					<p class="mt-2 whitespace-pre-line break-words rounded-md bg-paper px-3 py-2 text-sm text-ink-800" data-fu-message><?= html_escape($pesan) ?></p>
				</details>
			<?php elseif ($open): ?>
				<p class="mt-1 text-sm text-ink-600" data-fu-no-message>Belum ada pesan WhatsApp — BA perlu menyiapkannya.</p>
			<?php endif; ?>
			<p class="mt-1 text-xs text-ink-600">
				<span data-fu-made><?= $first ? 'Dibuat '.html_escape($first['oleh']).' · '.waktu_lalu($first['pada']) : '' ?></span>
				<?= $last && $last !== $first ? ' · '.Retail_followup_model::LABELS[$last['status']].' oleh '.html_escape($last['oleh']).' · '.waktu_lalu($last['pada']) : '' ?>
			</p>
		</div>
	</div>
</li>
