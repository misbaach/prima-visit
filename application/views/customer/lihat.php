<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Profil customer — satu halaman untuk retail & Primaderma Center (keputusan 16 Des 2026, docs/keputusan/2026-12-16-satu-data-customer.md).
 * Variabel: $c (Customer_model::find; + nomor_lain bagi pdc.serve), $tab, $tabs (tab yang boleh dibuka), $can_pdc (pdc.serve: kartu &
 *           tab PDC, tombol Follow up), $can_merge (pdc.merge), $can_analysis & $skin_base (analisis-kulit | pdc/analisis-kulit),
 *           $can_linevu, $can_logbook, $edit (Admin — izin customer.edit: data modal "Ubah data", NULL bila tidak berhak).
 *           PDC: $sum (Pdc_customer_model::summary), $contact, $items, $fu_templates & $fu_ba (modal follow up).
 *           Isi tab: customer/_ringkasan, _tab_riwayat, _tab_followup, _tab_analisis.
 * Tim lapangan (tanpa pdc.serve) tidak melihat catatan, status kontak, maupun follow up PDC (ATURAN-AKSES §3).
 */
$fact = function ($label, $value) {
	return '<div class="flex justify-between gap-4 py-2 text-sm"><dt class="shrink-0 text-ink-600">'.$label.'</dt><dd class="min-w-0 text-right font-medium text-ink-900">'
		.($value !== '' && $value !== NULL ? $value : '<span class="font-normal text-ink-500">—</span>').'</dd></div>';
};
$day  = function ($date) { return $date ? tanggal_indo($date, 'short').' '.date('Y', strtotime($date)) : ''; };
$ago  = function ($d) { return $d === NULL ? '' : ($d === 0 ? 'hari ini' : ($d === 1 ? 'kemarin' : angka($d).' hari lalu')); };
$base = site_url('customer/lihat/'.$c['id']);
$dnc  = $can_pdc && $contact['jangan_hubungi_pada'];
?>

<!-- Identitas -->
<section class="<?= UI_CARD ?> <?= count($tabs) > 1 ? 'mb-4' : 'mb-6' ?> flex flex-col gap-4 p-5 sm:flex-row sm:items-center" data-customer-head data-pdc-profile-head>
	<?= avatar($c['nama_customer'], 'h-14 w-14 text-lg bg-brand-pink-100 text-accent-strong') ?>
	<div class="min-w-0 flex-1">
		<h1 class="text-2xl font-semibold tracking-tight text-ink-900"><?= html_escape($c['nama_customer']) ?></h1>
		<p class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-ink-600">
			<span class="rounded bg-line-100 px-1.5 py-0.5 font-mono text-ink-800" data-customer-code><?= html_escape($c['kode']) ?></span>
			<span class="inline-flex items-center gap-1"><?= icon('phone', 'h-4 w-4') ?><?= format_hp($c['no_hp']) ?></span>
			<?php if ($c['gender']): ?><span><?= html_escape($c['gender']) ?><?= $c['umur'] !== NULL ? ' · '.$c['umur'].' tahun' : '' ?></span><?php endif; ?>
		</p>
	</div>
	<!-- Status bertumpuk (keputusan 17 Des 2026): status customer di atas, segmen belanja PDC di bawah -->
	<div class="flex shrink-0 flex-col items-start gap-1" data-customer-badges>
		<?= status_badge($c['status']) ?>
		<?php if ($can_pdc): ?>
			<span class="contents" data-pdc-profile-segment="<?= (string) $sum['segmen'] ?>" title="Segmen belanja di Primaderma Center">
				<?= $sum['segmen'] ? status_badge(Rfm_segment::label($sum['segmen'])) : '' ?></span>
		<?php endif; ?>
	</div>
	<div class="flex shrink-0 flex-wrap items-center gap-2">
		<?php if ($can_pdc): ?>
			<?php if ($dnc): ?>
				<span class="inline-flex items-center gap-1 text-sm font-semibold text-brand-pink-800" data-pdc-profile-dnc><?= icon('x-circle', 'h-4 w-4') ?> Jangan dihubungi</span>
			<?php else: ?>
				<?= followup_button($c + array('wa_setuju_pada' => $contact['wa_setuju_pada']), array('produk' => $items ? (string) $items[0]['nama'] : '',
					'terakhir' => $sum['terakhir'], 'class' => UI_BTN_PRIMARY)) ?>
			<?php endif; ?>
		<?php endif; ?>
		<?php if ($edit): ?>
			<button type="button" class="<?= UI_BTN ?>" data-modal-open="#customer-edit-modal" data-customer-edit-open
				data-fill="<?= json_attr(array('nama_customer' => $c['nama_customer'], 'no_hp' => format_hp($c['no_hp']), 'gender' => (string) $c['gender'], 'tanggal_lahir' => (string) $c['tanggal_lahir'], 'alamat' => (string) $c['alamat'])) ?>"><?= icon('pencil', 'h-4 w-4') ?> Ubah data</button>
		<?php endif; ?>
		<?php if ($can_merge): ?>
			<a href="<?= site_url('pdc/gabung/cari/'.$c['id']) ?>" class="<?= UI_BTN ?>" data-pdc-merge-link><?= icon('users', 'h-4 w-4') ?> Gabungkan</a>
		<?php endif; ?>
		<?= back_button() ?>
	</div>
</section>

<?php if (count($tabs) > 1): ?>
<nav class="<?= UI_TABS ?> mb-6" aria-label="Bagian profil" data-customer-tabs data-pdc-profile-tabs>
	<?php foreach ($tabs as $kode => $label): $on = $tab === $kode; ?>
		<a href="<?= $base.($kode === 'ringkasan' ? '' : '?tab='.$kode) ?>" class="<?= $on ? UI_TAB_ACTIVE : UI_TAB ?>" <?= $on ? 'aria-current="page"' : '' ?>
			data-pdc-profile-tab="<?= $kode ?>"><?= $label ?><?php if ($kode === 'riwayat' && ! empty($sum['transaksi'])): ?> <span class="text-xs tabular text-ink-600"><?= angka($sum['transaksi']) ?></span><?php endif; ?></a>
	<?php endforeach; ?>
</nav>
<?php endif; ?>

<?php
$helpers = array('fact' => $fact, 'day' => $day, 'ago' => $ago);
if ($tab === 'riwayat') $this->load->view('customer/_tab_riwayat', $helpers);
elseif ($tab === 'followup') $this->load->view('customer/_tab_followup', $helpers);
elseif ($tab === 'analisis') $this->load->view('customer/_tab_analisis', $helpers);
else $this->load->view('customer/_ringkasan', $helpers);
?>

<?php if ($can_pdc): ?>
	<?php if ( ! $dnc) $this->load->view('pdc/_follow_up_modal'); ?>
	<?= page_script('pdc-follow-up') ?>
<?php endif; ?>
<?php if ($edit): $this->load->view('customer/_ubah', array('c' => $c, 'edit' => $edit)); ?><?= page_script('customer-ubah') ?><?php endif; ?>
