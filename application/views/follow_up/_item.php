<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Satu follow up WhatsApp Retail (migrasi 094; label "Otomatis · …" untuk pemicu otomatis, 096) — dipakai halaman Follow up. Tombol status ditangani assets/js/pdc-follow-up.js
 * ([data-fu-status]); Batal & "minta tidak dihubungi" memakai dialog konfirmasi; Ubah / Siapkan pesan membuka modal follow up.
 * Variabel: $fu (Retail_followup_model::search), $manage (BA pemilik: tombol aksi), $all (pemantau: nama BA & tanda "BA nonaktif").
 * Follow up yang dipindahkan Admin dari BA nonaktif (098) menampilkan "Dipindahkan dari …".
 * {nama_ba} di pesan = nama panggilan BA pemilik (pesan dikirim dari HP-nya). Pesan tersembunyi, dibuka lewat "Lihat pesan".
 */
$open   = in_array($fu['status'], Retail_followup_model::OPEN, TRUE);
$plan   = $fu['status'] === 'direncanakan';
$act    = $manage && $open;
$late   = $plan ? (int) ((strtotime(date('Y-m-d')) - strtotime($fu['tanggal_rencana'])) / 86400) : 0;
$pesan  = Retail_followup_model::message($fu, Wa_message::panggilan($fu['ba_nama']));
$dnc    = (bool) $fu['jangan_hubungi_pada'];
$wa     = $act && ! $dnc && $pesan !== NULL ? Wa_message::link($fu['no_hp'], $pesan) : NULL;
$recent = $plan && ! $dnc ? retail_followup_recent($fu['pdc_terakhir'], $fu['retail_terakhir']) : '';
$last   = end($fu['log']) ?: NULL;
$first  = reset($fu['log']) ?: NULL;
$labels = array('terkirim' => 'Tandai terkirim', 'dibalas' => 'Dibalas', 'membeli' => 'Membeli');
$vars   = Retail_followup_model::vars($fu);
$edit   = array('fill' => array('id' => (int) $fu['id'], 'template_id' => (string) $fu['template_id'], 'produk' => (string) $fu['produk'],
	'catatan' => (string) $fu['catatan'], 'tanggal_rencana' => max(date('Y-m-d'), $fu['tanggal_rencana'])),
	'vars' => $vars + array('jenis' => 'umum', 'template' => (string) $fu['template_id']) + ($fu['pesan'] !== NULL ? array('pesan' => $fu['pesan']) : array()),
	'recent' => $recent, 'title' => 'Ubah follow up');
$c      = array('id' => $fu['customer_id'], 'nama_customer' => $fu['nama_customer'], 'no_hp' => $fu['no_hp']);
?>
<li class="px-5 py-4" data-fu-item="<?= $fu['id'] ?>" data-fu-state="<?= $fu['status'] ?>">
	<div class="flex flex-wrap items-start justify-between gap-x-3 gap-y-1">
		<div class="min-w-0">
			<a href="<?= site_url('customer/lihat/'.$fu['customer_id']) ?>" class="font-medium text-ink-900 hover:text-accent-strong"><?= html_escape($fu['nama_customer']) ?></a>
			<span class="text-xs text-ink-600"><?= format_hp($fu['no_hp']) ?></span>
			<?php if (isset(Retail_followup_model::AUTO[$fu['sumber']])): ?>
				<span class="ml-1 inline-flex rounded-full bg-brand-pink-50 px-2 py-0.5 text-xs font-medium text-accent-strong" data-fu-source="<?= $fu['sumber'] ?>">Otomatis · <?= Retail_followup_model::AUTO[$fu['sumber']] ?></span>
			<?php endif; ?>
			<p class="text-sm text-ink-600">
				<span class="font-medium text-ink-800">Rencana <?= tanggal_indo($fu['tanggal_rencana'], 'short') ?> <?= date('Y', strtotime($fu['tanggal_rencana'])) ?></span>
				<?php if ($late > 0): ?><span class="font-semibold text-brand-pink-800" data-fu-late> · terlambat <?= angka($late) ?> hari</span><?php endif; ?>
				<?php if ($fu['produk']): ?> · <?= html_escape($fu['produk']) ?><?php endif; ?>
			</p>
			<?php if ($fu['toko']): ?>
				<p class="text-xs text-ink-600" data-fu-context><?= in_array($fu['sumber'], array('logbook', 'sample', 'pembelian'), TRUE) ? 'Dari LogBook' : 'Kunjungan terakhir' ?>
					<?= html_escape($vars['toko']) ?><?= $vars['tanggal_kunjungan'] ? ' · '.$vars['tanggal_kunjungan'] : '' ?></p>
			<?php endif; ?>
			<?php if ($fu['dipindah_nama']): ?>
				<p class="text-xs text-ink-600" data-fu-moved>Dipindahkan dari <?= html_escape($fu['dipindah_nama']) ?> · <?= tanggal_indo(substr($fu['dipindah_pada'], 0, 10), 'short') ?></p>
			<?php endif; ?>
			<?php if ($all): ?>
				<p class="mt-0.5 flex flex-wrap items-center gap-1.5 text-xs text-ink-600" data-fu-ba>BA: <?= html_escape($fu['ba_nama']) ?>
					<?php if ( ! (int) $fu['ba_aktif'] && $open): ?><span class="rounded bg-brand-peach-50 px-1.5 py-0.5 font-semibold text-brand-peach-800 ring-1 ring-inset ring-brand-peach-300" data-fu-ba-off>BA nonaktif</span><?php endif; ?>
				</p>
			<?php endif; ?>
		</div>
		<?= $plan ? '' : status_badge(Retail_followup_model::LABELS[$fu['status']]) ?>
	</div>
	<?php if ($fu['catatan']): ?>
		<p class="mt-1 text-sm text-ink-700" data-fu-note><span class="font-medium">Catatan:</span> <?= html_escape($fu['catatan']) ?></p>
	<?php endif; ?>
	<?php if ($pesan !== NULL): ?>
	<details class="group mt-1" data-fu-message-toggle>
		<summary class="inline-flex min-h-11 cursor-pointer list-none items-center gap-1 rounded-md text-sm font-medium text-accent-strong hover:underline mouse:lg:min-h-8 [&::-webkit-details-marker]:hidden">
			<span class="transition-transform group-open:rotate-90"><?= icon('chevron-right', 'h-4 w-4') ?></span>
			<span class="group-open:hidden">Lihat pesan</span><span class="hidden group-open:inline">Sembunyikan pesan</span>
		</summary>
		<p class="mt-1 whitespace-pre-line break-words rounded-md bg-paper px-3 py-2 text-sm text-ink-800" data-fu-message><?= html_escape($pesan) ?></p>
	</details>
	<?php elseif ($open): ?>
		<p class="mt-2 text-sm text-ink-600" data-fu-no-message>Belum ada pesan WhatsApp — pilih template atau tulis pesannya.</p>
	<?php endif; ?>
	<?php if ($open && $dnc): ?>
		<p class="mt-2 text-sm font-medium text-brand-pink-800" data-fu-blocked><?= icon('x-circle', 'inline h-4 w-4') ?> Customer meminta tidak dihubungi — batalkan follow up ini.</p>
	<?php elseif ($recent): ?>
		<p class="mt-2 flex items-start gap-1.5 text-sm font-medium text-brand-peach-800" data-fu-recent><?= icon('warning', 'mt-0.5 h-4 w-4 shrink-0') ?> <?= html_escape($recent) ?></p>
	<?php endif; ?>
	<p class="mt-2 text-xs text-ink-600">
		<span data-fu-made><?= $first ? 'Dibuat '.html_escape($first['oleh']).' · '.waktu_lalu($first['pada']) : '' ?></span>
		<?= $last && $last !== $first ? ' · '.Retail_followup_model::LABELS[$last['status']].' oleh '.html_escape($last['oleh']).' · '.waktu_lalu($last['pada']) : '' ?>
	</p>
	<?php if ($act): ?>
	<div class="mt-3 flex flex-wrap gap-2">
		<?php if ($wa): ?>
			<a href="<?= html_escape($wa) ?>" target="_blank" rel="noopener" class="<?= UI_BTN_PRIMARY ?>" data-fu-wa><?= icon('chat', 'h-4 w-4') ?> Buka WhatsApp</a>
		<?php elseif ($plan && $pesan === NULL && ! $dnc): ?>
			<?= retail_followup_button($c, array('label' => 'Siapkan pesan', 'class' => UI_BTN_PRIMARY, 'icon' => 'pencil') + $edit) ?>
		<?php endif; ?>
		<?php foreach (Retail_followup_model::NEXT[$fu['status']] as $to): if ($to === 'batal' || ($to === 'terkirim' && ($dnc || $pesan === NULL))) continue; ?>
			<button type="button" class="<?= UI_BTN ?>" data-fu-status="<?= $to ?>" data-fu-url="follow-up/status/<?= $fu['id'] ?>"><?= $labels[$to] ?></button>
		<?php endforeach; ?>
		<?php if ($plan && $pesan !== NULL && ! $dnc): ?>
			<?= retail_followup_button($c, array('label' => 'Ubah', 'class' => UI_BTN_TEXT, 'icon' => 'pencil') + $edit) ?>
		<?php endif; ?>
		<button type="button" class="<?= UI_BTN_TEXT ?> text-ink-600 hover:text-red-700" data-confirm="Follow up ini dibatalkan dan tidak perlu dikirim lagi."
			data-confirm-title="Batalkan follow up?" data-confirm-ok="Batalkan" data-confirm-url="follow-up/status/<?= $fu['id'] ?>"
			data-confirm-data="<?= json_attr(array('status' => 'batal')) ?>" data-fu-cancel>Batal</button>
		<?php if ( ! $dnc): ?>
			<button type="button" class="<?= UI_BTN_TEXT ?> text-ink-600 hover:text-red-700" data-fu-dnc
				data-confirm="Customer tidak akan dihubungi lagi lewat WhatsApp — oleh BA Retail maupun tim Primaderma Center. Follow up terbuka Anda untuk customer ini ikut dibatalkan."
				data-confirm-title="Customer minta tidak dihubungi?" data-confirm-ok="Ya, catat" data-confirm-url="follow-up/jangan_hubungi/<?= $fu['id'] ?>">Minta tidak dihubungi</button>
		<?php endif; ?>
	</div>
	<?php endif; ?>
</li>
