<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Satu hasil Analisis Kulit Mark-Vu (migrasi 102). Variabel: $m (Markvu_model::find — data = ringkasan laporan), $can_delete,
 * $can_customer, $can_link (hasil Belum terhubung & markvu.scan → form Hubungkan ke customer, Tahap 1B), $gender, $photos &
 * $photo_pending (foto, Tahap 2A — markvu/_foto), $pending & $can_retry (Menunggu data → tombol Ambil ulang, Tahap 2B),
 * $can_complete (hasil tanpa laporan 3 sisi → Lengkapi laporan, Tahap 3A). Tautan asli: siapa pun pemegangnya bisa membuka laporan
 * (wajah & nomor HP) → hanya tombol, tanpa teks tautan, rel noreferrer.
 */
$nama = $m['customer_id'] ? $m['nama_customer'] : $m['nama'];
$when = $pending ? 'yang menunggu data (tautan disimpan '.tanggal_indo($m['dibuat_pada'], 'short').')' : 'tanggal '.tanggal_indo($m['tanggal_pemeriksaan']);
$open = '<a href="'.html_escape($m['tautan']).'" target="_blank" rel="noopener noreferrer" class="'.UI_BTN.'" data-markvu-original>'
	.icon('external', 'h-4 w-4').' Buka laporan asli</a>';
$delete = $can_delete ? '<button type="button" class="'.UI_BTN_DANGER_OUTLINE.'" data-confirm-title="Hapus hasil cek kulit?" data-confirm-ok="Hapus permanen"'
	.' data-confirm="'.html_escape('Hasil cek kulit '.$nama.' '.$when.' akan dihapus permanen. Data customer tidak ikut terhapus.').'"'
	.' data-confirm-url="analisis-kulit/hapus/'.(int) $m['id'].'" data-markvu-delete>'.icon('trash', 'h-4 w-4').' Hapus</button>' : '';
$meta = array(
	'Toko'          => html_escape($m['nama_toko'].' · '.$m['nama_kota']),
	'Disimpan oleh' => html_escape($m['pembuat']).' <span class="text-ink-500">· '.tanggal_indo($m['dibuat_pada'], 'short').'</span>',
	'Nomor cek'     => '<span class="tabular">'.html_escape($m['nomor_cek'] ?: '—').'</span>',
);
$sides = isset($m['data']['lengkap']['sisi']) ? array_keys($m['data']['lengkap']['sisi']) : array();
if ( ! $pending) $meta['Isi laporan'] = $sides ? 'Lengkap · '.count($sides).' sisi wajah ('.implode(', ', array_intersect_key(
	Markvu_full_report::SIDE_LABELS, array_flip($sides))).')' : 'Ringkasan sisi wajah dari QR';
$subtitle = $pending ? 'Menunggu data dari Mark-Vu — tautan disimpan '.tanggal_indo($m['dibuat_pada'], 'short').'.'
	: 'Hasil cek kulit Mark-Vu '.tanggal_indo($m['tanggal_pemeriksaan']).'.';
?>

<?= page_header('Analisis Kulit '.$nama, $subtitle, $open.$delete) ?>

<?php if ($pending): ?>
<section class="mb-6 flex flex-col gap-4 rounded-lg border border-amber-200 bg-amber-50 p-5 sm:flex-row sm:items-center sm:justify-between" data-markvu-pending>
	<div class="min-w-0">
		<p class="flex flex-wrap items-center gap-2 font-semibold text-ink-900"><?= html_escape($m['nama']) ?> <?= markvu_status_badge(NULL, TRUE) ?></p>
		<p class="mt-1 text-sm text-amber-900">Laporan belum bisa diambil saat cek kulit, jadi baru tautannya yang tersimpan. Hasil, foto &amp; data customer
			dilengkapi lewat <b class="font-semibold">Ambil ulang</b> dari perangkat yang bisa membuka Mark-Vu.</p>
	</div>
	<?php if ($can_retry): ?>
		<a href="<?= site_url('analisis-kulit/pindai?ulang='.(int) $m['id']) ?>" class="<?= UI_BTN_PRIMARY ?> shrink-0" data-markvu-retry><?= icon('refresh', 'h-4 w-4') ?> Ambil ulang</a>
	<?php endif; ?>
</section>
<?php else: ?>

<section class="<?= UI_CARD ?> mb-6 flex flex-col gap-4 p-5 sm:flex-row sm:items-center sm:justify-between" data-markvu-customer>
	<div class="min-w-0">
		<p class="text-xs font-medium text-ink-600">Customer</p>
		<?php if ($m['customer_id']): ?>
			<p class="mt-0.5 font-semibold text-ink-900"><?= html_escape($m['nama_customer']) ?>
				<span class="font-normal tabular text-ink-600">· <?= html_escape($m['kode'] ?: format_hp($m['no_hp'])) ?></span></p>
		<?php else: ?>
			<p class="mt-0.5 flex flex-wrap items-center gap-2 font-semibold text-ink-900"><?= html_escape($m['nama']) ?> <?= markvu_status_badge(NULL) ?></p>
			<p class="mt-1 text-sm text-ink-600">Customer tidak memberi nomor HP, jadi hasil ini belum masuk Data Customer.</p>
		<?php endif; ?>
	</div>
	<?php if ($can_link): ?>
		<a href="#hubungkan" class="<?= UI_BTN_PRIMARY ?> shrink-0" data-markvu-link-open><?= icon('link', 'h-4 w-4') ?> Hubungkan ke customer</a>
	<?php endif; ?>
	<?php if ($m['customer_id'] && $can_customer): ?>
		<a href="<?= site_url('customer/lihat/'.(int) $m['customer_id']) ?>" class="<?= UI_BTN ?> shrink-0" data-markvu-profile><?= icon('user', 'h-4 w-4') ?> Profil customer</a>
	<?php endif; ?>
</section>

<?php if ($can_link) $this->load->view('markvu/_hubungkan', array('m' => $m, 'gender' => $gender)); ?>

<?php if ($can_complete): ?>
<section class="mb-6 flex flex-col gap-3 rounded-lg border border-sky-200 bg-sky-50 p-4 text-sm text-sky-900 sm:flex-row sm:items-center sm:justify-between" data-markvu-complete>
	<p>Hasil ini baru memuat ringkasan sisi wajah dari QR. <b class="font-semibold">Lengkapi laporan</b> untuk menyimpan data 3 sisi wajah,
		semua indikator &amp; foto cahaya — customer tidak perlu dicek ulang.</p>
	<a href="<?= site_url('analisis-kulit/pindai?lengkapi='.(int) $m['id']) ?>" class="<?= UI_BTN ?> shrink-0" data-markvu-complete-link><?= icon('refresh', 'h-4 w-4') ?> Lengkapi laporan</a>
</section>
<?php endif; ?>

<?php $this->load->view('markvu/_hasil', array('d' => $m['data'], 'photos' => $photos)); ?>

<?php $this->load->view('markvu/_foto'); ?>
<?php endif; ?>

<dl class="mt-6 grid grid-cols-1 gap-x-6 gap-y-2 text-sm sm:grid-cols-2 lg:grid-cols-4" data-markvu-meta>
	<?php foreach ($meta as $label => $value): ?>
		<div><dt class="text-xs font-medium text-ink-600"><?= $label ?></dt><dd class="mt-0.5 text-ink-800"><?= $value ?></dd></div>
	<?php endforeach; ?>
</dl>
<?= page_script('markvu') ?>
