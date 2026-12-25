<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Profil customer — satu halaman untuk retail & Primaderma Center (keputusan 16 Des 2026, docs/keputusan/2026-12-16-satu-data-customer.md).
 * Variabel: $c (Customer_model::find; + nomor_lain bagi pdc.serve), $tab, $tabs (tab yang boleh dibuka), $can_pdc (pdc.serve: kartu &
 *           tab PDC, tombol Follow up), $can_merge (pdc.merge), $skin_base (halaman hasil LineVu: analisis-kulit/arsip | pdc/analisis-kulit | NULL),
 *           $can_linevu, $can_logbook, $edit (Admin — izin customer.edit: data modal "Ubah data", NULL bila tidak berhak).
 *           $sum (Pdc_customer_model::summary — semua peran, untuk tab Riwayat belanja). PDC: $contact, $items, $fu_templates (modal follow up), $fu_ba (pengisi {nama_ba}), $kulit
 *           (Pdc_skin_suggestion_model::for_customer — cek kulit terakhir di PDC + saran produk, migrasi 092; NULL = belum pernah).
 *           Isi tab: customer/_ringkasan, _tab_riwayat, _tab_followup, _tab_analisis.
 * Tim lapangan (tanpa pdc.serve) tidak melihat catatan, status kontak, maupun follow up PDC (ATURAN-AKSES §3); Riwayat belanja terbuka.
 * BA Retail (followup.manage, migrasi 094): $retail_fu (dnc, vars, recent, templates) — tombol Follow up WA + modal follow up Retail;
 * NULL bagi peran lain.
 */
$fact = function ($label, $value) {
	return '<div class="flex justify-between gap-4 py-3 text-sm"><dt class="shrink-0 text-ink-600">'.$label.'</dt><dd class="min-w-0 text-right text-ink-900">'
		.($value !== '' && $value !== NULL ? $value : '<span class="text-ink-500">Belum diisi</span>').'</dd></div>';
};
$day  = function ($date) { return $date ? tanggal_indo($date, 'short').' '.date('Y', strtotime($date)) : ''; };
$ago  = function ($d) { return $d === NULL ? '' : ($d === 0 ? 'hari ini' : ($d === 1 ? 'kemarin' : angka($d).' hari lalu')); };
$base = site_url('customer/lihat/'.$c['id']);
$dnc  = $can_pdc && $contact['jangan_hubungi_pada'];
?>

<!-- Identitas (tata letak 17 Des 2026, docs/keputusan/2026-12-17-revisi-ui-data-customer.md): nama + lencana, kode · HP · gender & umur;
     aksi: Kembali, Follow up (utama), Ubah data, menu ⋯ (Gabungkan, Riwayat LogBook) -->
<?php
$more = array();
if ($can_merge) $more[] = array(site_url('pdc/gabung/cari/'.$c['id']), 'users', 'Gabungkan dengan nomor lain', 'data-pdc-merge-link');
if ($can_logbook) $more[] = array(site_url('logbook').'?'.http_build_query(array('q' => $c['no_hp'], 'dari' => $c['bergabung_pada'])), 'book', 'Riwayat LogBook', 'data-customer-logbook-link');
$who  = implode(', ', array_filter(array((string) $c['gender'], $c['umur'] !== NULL ? $c['umur'].' tahun' : '')));
?>
<section class="<?= UI_CARD ?> mb-2 flex flex-col gap-4 p-5 lg:flex-row lg:items-center" data-customer-head data-pdc-profile-head>
	<div class="flex min-w-0 flex-1 items-center gap-4">
		<?= avatar($c['nama_customer'], 'h-14 w-14 text-lg !bg-brand-pink-100 !text-accent-strong !ring-0') ?>
		<div class="min-w-0">
			<div class="flex flex-wrap items-center gap-x-3 gap-y-1">
				<h1 class="text-2xl font-semibold tracking-tight text-ink-900"><?= html_escape($c['nama_customer']) ?></h1>
				<span class="flex flex-wrap items-center gap-1.5" data-customer-badges>
					<?= status_badge($c['status']) ?>
					<?php if ($can_pdc): ?>
						<span class="contents" data-pdc-profile-segment="<?= (string) $sum['segmen'] ?>" title="Segmen belanja di Primaderma Center">
							<?= $sum['segmen'] ? status_badge(Rfm_segment::label($sum['segmen'])) : '' ?></span>
					<?php endif; ?>
				</span>
			</div>
			<p class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-ink-600">
				<span class="tabular" data-customer-code><?= html_escape($c['kode']) ?></span>
				<span class="tabular"><?= format_hp($c['no_hp']) ?></span>
				<?php if ($who !== ''): ?><span><?= html_escape($who) ?></span><?php endif; ?>
			</p>
		</div>
	</div>
	<div class="flex shrink-0 flex-wrap items-center gap-2">
		<?= back_button() ?>
		<?php if ($can_pdc): ?>
			<?php if ($dnc): ?>
				<span class="inline-flex min-h-11 items-center gap-1 px-1 text-sm font-semibold text-brand-pink-800 mouse:lg:min-h-10" data-pdc-profile-dnc><?= icon('x-circle', 'h-4 w-4') ?> Jangan dihubungi</span>
			<?php else: ?>
				<?= followup_button($c + array('wa_setuju_pada' => $contact['wa_setuju_pada']), array('produk' => $items ? (string) $items[0]['nama'] : '',
					'terakhir' => $sum['terakhir'], 'kulit' => $kulit, 'class' => UI_BTN_PRIMARY)) ?>
			<?php endif; ?>
		<?php endif; ?>
		<?php if ($retail_fu && $retail_fu['dnc']): ?>
			<span class="inline-flex min-h-11 items-center gap-1 px-1 text-sm font-semibold text-brand-pink-800 mouse:lg:min-h-10" data-retail-dnc><?= icon('x-circle', 'h-4 w-4') ?> Jangan dihubungi</span>
		<?php elseif ($retail_fu): ?>
			<?= retail_followup_button($c, array('vars' => $retail_fu['vars'], 'recent' => $retail_fu['recent'], 'class' => UI_BTN_PRIMARY, 'label' => 'Follow up WA')) ?>
		<?php endif; ?>
		<?php if ($edit): ?>
			<button type="button" class="<?= UI_BTN ?>" data-modal-open="#customer-edit-modal" data-customer-edit-open
				data-fill="<?= json_attr(array('nama_customer' => $c['nama_customer'], 'no_hp' => format_hp($c['no_hp']), 'gender' => (string) $c['gender'], 'tanggal_lahir' => (string) $c['tanggal_lahir'], 'alamat' => (string) $c['alamat'])) ?>"><?= icon('pencil', 'h-4 w-4') ?> Ubah data</button>
		<?php endif; ?>
		<?php if ($more): ?>
			<div class="relative">
				<button type="button" class="<?= UI_BTN ?> !px-3" aria-label="Aksi lain" aria-haspopup="true" data-dropdown-toggle="#customer-more" data-customer-more><?= icon('dots', 'h-5 w-5') ?></button>
				<div id="customer-more" class="absolute right-0 top-12 z-30 hidden w-64 rounded-lg border border-line-300 bg-white py-1 shadow-lg" data-dropdown>
					<?php foreach ($more as $m): ?>
						<a href="<?= $m[0] ?>" class="flex min-h-11 items-center gap-2 px-3 text-sm text-ink-800 transition-colors hover:bg-paper mouse:lg:min-h-9" <?= $m[3] ?>><?= icon($m[1], 'h-4 w-4 text-ink-500') ?> <?= $m[2] ?></a>
					<?php endforeach; ?>
				</div>
			</div>
		<?php endif; ?>
	</div>
</section>

<?php if (count($tabs) > 1): ?>
<nav class="mb-6 flex gap-6 overflow-x-auto border-b border-line-200 px-1 text-sm font-medium" aria-label="Bagian profil" data-customer-tabs data-pdc-profile-tabs>
	<?php foreach ($tabs as $kode => $label): $on = $tab === $kode; ?>
		<a href="<?= $base.($kode === 'ringkasan' ? '' : '?tab='.$kode) ?>" <?= $on ? 'aria-current="page"' : '' ?> data-pdc-profile-tab="<?= $kode ?>"
			class="-mb-px flex min-h-11 items-center whitespace-nowrap border-b-2 transition-colors <?= $on ? 'border-accent font-semibold text-accent-strong' : 'border-transparent text-ink-600 hover:border-line-300 hover:text-ink-900' ?>"><?= $label ?><?php if ($kode === 'riwayat' && ! empty($sum['transaksi'])): ?>&nbsp;<span class="tabular">(<?= angka($sum['transaksi']) ?>)</span><?php endif; ?></a>
	<?php endforeach; ?>
</nav>
<?php else: ?>
<div class="mb-4"></div>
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
<?php if ($retail_fu && ! $retail_fu['dnc']): ?>
	<?php $this->load->view('follow_up/_modal', array('fu_templates' => $retail_fu['templates'])); ?>
	<?= page_script('pdc-follow-up') ?>
<?php endif; ?>
<?php if ($edit): $this->load->view('customer/_ubah', array('c' => $c, 'edit' => $edit)); ?><?= page_script('customer-ubah') ?><?php endif; ?>
