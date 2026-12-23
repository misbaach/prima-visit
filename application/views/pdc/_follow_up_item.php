<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Satu follow up (migrasi 075) — dipakai Follow up, Tugas Hari Ini & tab Follow up di profil. Tombol status ditangani
 * assets/js/pdc-follow-up.js ([data-fu-status]); Batal memakai dialog konfirmasi.
 * Variabel: $fu (Pdc_followup_model::search / for_customer / due), $show_customer (tampilkan nama pelanggan).
 * Migrasi 076: sumber aturan menampilkan nama aturannya; belanja yang tertaut (atribusi ≤ 14 hari) tampil di bawah pesan.
 * Migrasi 088: follow up otomatis dari penjualan menampilkan "Dibuat otomatis dari penjualan <nomor order>".
 * Migrasi 093: {nama_ba} di pesan diisi nama panggilan akun yang sedang login ($fu_ba) — di teks & tautan WhatsApp.
 * Revisi 22 Des 2026: tanpa label "Direncanakan" (status lain tetap berlabel); pesan WhatsApp tersembunyi, dibuka lewat
 * "Lihat pesan" (<details>, tanpa JS) — Buka WhatsApp tetap mengirim pesan lengkap.
 * Migrasi 100: follow up dari analitik menampilkan nama kampanyenya ("Kampanye: …").
 */
$open   = in_array($fu['status'], Pdc_followup_model::OPEN, TRUE);
$late   = $fu['status'] === 'direncanakan' ? (int) ((strtotime(date('Y-m-d')) - strtotime($fu['tanggal_rencana'])) / 86400) : 0;
$pesan  = Wa_message::sign($fu['pesan'], isset($fu_ba) ? (string) $fu_ba : '');
$wa     = $open && ! $fu['jangan_hubungi_pada'] ? Wa_message::link($fu['no_hp'], $pesan) : NULL;
$last   = end($fu['log']) ?: NULL;
$first  = reset($fu['log']) ?: NULL;
$labels = array('terkirim' => 'Tandai terkirim', 'dibalas' => 'Dibalas', 'membeli' => 'Membeli');
$source = $fu['sumber'] === 'aturan' && $fu['aturan'] ? 'Aturan: '.$fu['aturan'] : Pdc_followup_model::SOURCES[$fu['sumber']];
if ( ! empty($fu['kampanye'])) $source = 'Kampanye: '.$fu['kampanye'];   // migrasi 100
$who    = function (array $l) { return $l['oleh'] === 'otomatis' ? ' otomatis' : ' oleh '.html_escape($l['oleh']); };
$made   = $fu['otomatis_kunci'] ? 'Dibuat otomatis dari penjualan'.($fu['asal_no'] ? ' '.html_escape($fu['asal_no']) : '')
	: ($first ? 'Dibuat '.html_escape($first['oleh']) : '');
?>
<li class="px-5 py-4" data-fu-item="<?= $fu['id'] ?>" data-fu-state="<?= $fu['status'] ?>">
	<div class="flex flex-wrap items-start justify-between gap-x-3 gap-y-1">
		<div class="min-w-0">
			<?php if ($show_customer): ?>
				<a href="<?= site_url('customer/lihat/'.$fu['customer_id'].'?tab=followup') ?>" class="font-medium text-ink-900 hover:text-accent-strong"><?= html_escape($fu['nama_customer']) ?></a>
				<span class="text-xs text-ink-600"><?= format_hp($fu['no_hp']) ?></span>
			<?php endif; ?>
			<p class="text-sm text-ink-600">
				<span class="font-medium text-ink-800">Rencana <?= tanggal_indo($fu['tanggal_rencana'], 'short') ?> <?= date('Y', strtotime($fu['tanggal_rencana'])) ?></span>
				<?php if ($late > 0): ?><span class="font-semibold text-brand-pink-800" data-fu-late> · terlambat <?= angka($late) ?> hari</span><?php endif; ?>
				<?php if ($fu['produk']): ?> · <?= html_escape($fu['produk']) ?><?php endif; ?>
				<?php if ($fu['sumber'] !== 'manual'): ?> · <?= html_escape($source) ?><?php endif; ?>
			</p>
		</div>
		<?= $fu['status'] === 'direncanakan' ? '' : status_badge(Pdc_followup_model::LABELS[$fu['status']]) ?>
	</div>
	<details class="group mt-1" data-fu-message-toggle>
		<summary class="inline-flex min-h-11 cursor-pointer list-none items-center gap-1 rounded-md text-sm font-medium text-accent-strong hover:underline mouse:lg:min-h-8 [&::-webkit-details-marker]:hidden">
			<span class="transition-transform group-open:rotate-90"><?= icon('chevron-right', 'h-4 w-4') ?></span>
			<span class="group-open:hidden">Lihat pesan</span><span class="hidden group-open:inline">Sembunyikan pesan</span>
		</summary>
		<p class="mt-1 whitespace-pre-line break-words rounded-md bg-paper px-3 py-2 text-sm text-ink-800" data-fu-message><?= html_escape($pesan) ?></p>
	</details>
	<?php if ($fu['salesorder_id'] && $fu['belanja_pada']): ?>
		<p class="mt-2 flex items-center gap-1.5 text-sm font-medium text-brand-mint-800" data-fu-order>
			<?= icon('check-circle', 'h-4 w-4 shrink-0') ?> Belanja <?= rupiah($fu['belanja_nilai']) ?> · <?= tanggal_indo($fu['belanja_pada'], 'short') ?>
			<?= $fu['salesorder_no'] !== '' ? ' · '.html_escape($fu['salesorder_no']) : '' ?></p>
	<?php endif; ?>
	<?php if ($open && $fu['jangan_hubungi_pada']): ?>
		<p class="mt-2 text-sm font-medium text-brand-pink-800" data-fu-blocked><?= icon('x-circle', 'inline h-4 w-4') ?> Pelanggan meminta tidak dihubungi — batalkan follow up ini.</p>
	<?php elseif ($open && ! $fu['wa_setuju_pada']): ?>
		<p class="mt-2 text-xs font-medium text-brand-peach-800" data-fu-no-consent>Belum tercatat setuju WhatsApp.</p>
	<?php endif; ?>
	<p class="mt-2 text-xs text-ink-600">
		<span data-fu-made><?= $made.($first ? ' · '.waktu_lalu($first['pada']) : '') ?></span>
		<?= $last && $last !== $first ? ' · '.Pdc_followup_model::LABELS[$last['status']].$who($last).' · '.waktu_lalu($last['pada']) : '' ?>
	</p>
	<?php if ($open): ?>
	<div class="mt-3 flex flex-wrap gap-2">
		<?php if ($wa): ?>
			<a href="<?= html_escape($wa) ?>" target="_blank" rel="noopener" class="<?= UI_BTN_PRIMARY ?>" data-fu-wa><?= icon('chat', 'h-4 w-4') ?> Buka WhatsApp</a>
		<?php endif; ?>
		<?php foreach (Pdc_followup_model::NEXT[$fu['status']] as $to): if ($to === 'batal' || ($to === 'terkirim' && $fu['jangan_hubungi_pada'])) continue; ?>
			<button type="button" class="<?= UI_BTN ?>" data-fu-status="<?= $to ?>" data-fu-url="pdc/follow-up/status/<?= $fu['id'] ?>"><?= $labels[$to] ?></button>
		<?php endforeach; ?>
		<button type="button" class="<?= UI_BTN_TEXT ?> text-ink-600 hover:text-red-700" data-confirm="Follow up ini dibatalkan dan tidak perlu dikirim lagi."
			data-confirm-title="Batalkan follow up?" data-confirm-ok="Batalkan" data-confirm-url="pdc/follow-up/status/<?= $fu['id'] ?>"
			data-confirm-data="<?= json_attr(array('status' => 'batal')) ?>" data-fu-cancel>Batal</button>
	</div>
	<?php endif; ?>
</li>
