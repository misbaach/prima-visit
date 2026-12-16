<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Profil pelanggan Primaderma Center (Pdc_pelanggan::lihat, migrasi 074). Variabel: $c (Customer_model::find), $tab, $sum
 * (Pdc_customer_model::summary), $contact, $items, $fu_templates & $fu_ba (modal follow up, migrasi 075). Tab ringkasan: $notes,
 * $fills (migrasi 077), $user_id, $moderator. Tab riwayat: $orders, $page_no, $pages, $per_page. Tab followup: $followups. Tab analisis: $analyses, $can_linevu (impor & buka hasil LineVu, migrasi 082).
 * $c['nomor_lain'] & $c['can_merge']: gabung pelanggan ganda (migrasi 079).
 * Identitas: yang masih kosong boleh diisi peran PDC (tanggal lahir, gender); mengubah yang terisi oleh Admin di Data Customer.
 */
$fact = function ($label, $value) {
	return '<div class="flex justify-between gap-4 py-2 text-sm"><dt class="shrink-0 text-ink-600">'.$label.'</dt><dd class="min-w-0 text-right font-medium text-ink-900">'
		.($value !== '' && $value !== NULL ? $value : '<span class="font-normal text-ink-500">—</span>').'</dd></div>';
};
$day  = function ($date) { return $date ? tanggal_indo($date, 'short').' '.date('Y', strtotime($date)) : ''; };
$ago  = function ($d) { return $d === NULL ? '' : ($d === 0 ? 'hari ini' : ($d === 1 ? 'kemarin' : angka($d).' hari lalu')); };
$base = site_url('pdc/pelanggan/lihat/'.$c['id']);
?>

<!-- Identitas -->
<section class="<?= UI_CARD ?> mb-4 flex flex-col gap-4 p-5 sm:flex-row sm:items-center" data-pdc-profile-head>
	<?= avatar($c['nama_customer'], 'h-14 w-14 text-lg bg-brand-pink-100 text-accent-strong') ?>
	<div class="min-w-0 flex-1">
		<h1 class="text-2xl font-semibold tracking-tight text-ink-900"><?= html_escape($c['nama_customer']) ?></h1>
		<p class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-ink-600">
			<span class="rounded bg-line-100 px-1.5 py-0.5 font-mono text-ink-800"><?= html_escape($c['kode']) ?></span>
			<span class="inline-flex items-center gap-1"><?= icon('phone', 'h-4 w-4') ?><?= format_hp($c['no_hp']) ?></span>
			<?php if ($c['gender']): ?><span><?= html_escape($c['gender']) ?><?= $c['umur'] !== NULL ? ' · '.$c['umur'].' tahun' : '' ?></span><?php endif; ?>
		</p>
	</div>
	<div class="flex shrink-0 flex-wrap items-center gap-2" data-pdc-profile-segment="<?= (string) $sum['segmen'] ?>">
		<?= $sum['segmen'] ? status_badge(Rfm_segment::label($sum['segmen'])) : status_badge('Belum pernah') ?>
		<?php if ($contact['jangan_hubungi_pada']): ?>
			<span class="inline-flex items-center gap-1 text-sm font-semibold text-brand-pink-800" data-pdc-profile-dnc><?= icon('x-circle', 'h-4 w-4') ?> Jangan dihubungi</span>
		<?php else: ?>
			<?= followup_button($c + array('wa_setuju_pada' => $contact['wa_setuju_pada']), array('produk' => $items ? (string) $items[0]['nama'] : '',
				'terakhir' => $sum['terakhir'], 'class' => UI_BTN_PRIMARY)) ?>
		<?php endif; ?>
		<a href="<?= site_url('customer/lihat/'.$c['id']) ?>" class="<?= UI_BTN ?>" title="Buku customer bersama: riwayat retail & PDC"><?= icon('user', 'h-4 w-4') ?> Data Customer</a>
		<?php if ($c['can_merge']): ?>
			<a href="<?= site_url('pdc/gabung/cari/'.$c['id']) ?>" class="<?= UI_BTN ?>" data-pdc-merge-link><?= icon('users', 'h-4 w-4') ?> Gabungkan</a>
		<?php endif; ?>
		<?= back_button() ?>
	</div>
</section>

<nav class="<?= UI_TABS ?> mb-6" aria-label="Bagian profil" data-pdc-profile-tabs>
	<?php foreach (Pdc_pelanggan::TABS as $kode => $label): $on = $tab === $kode; ?>
		<a href="<?= $base.($kode === 'ringkasan' ? '' : '?tab='.$kode) ?>" class="<?= $on ? UI_TAB_ACTIVE : UI_TAB ?>" <?= $on ? 'aria-current="page"' : '' ?>
			data-pdc-profile-tab="<?= $kode ?>"><?= $label ?><?php if ($kode === 'riwayat' && $sum['transaksi']): ?> <span class="text-xs tabular text-ink-600"><?= angka($sum['transaksi']) ?></span><?php endif; ?></a>
	<?php endforeach; ?>
</nav>

<?php if ($tab === 'ringkasan'): ?>
<div class="grid grid-cols-1 gap-6 lg:grid-cols-3 lg:items-start">
	<!-- Belanja POS -->
	<section class="<?= UI_CARD ?> p-5" data-pdc-profile-spend>
		<h2 class="text-base font-semibold text-ink-900">Belanja di Primaderma Center</h2>
		<dl class="mt-2 divide-y divide-line-100">
			<?= $fact('Total belanja', $sum['transaksi'] ? rupiah($sum['belanja']) : '') ?>
			<?= $fact('Transaksi', $sum['transaksi'] ? angka($sum['transaksi']).'× · '.angka($sum['hari']).' hari belanja' : '') ?>
			<?= $fact('Rata-rata per transaksi', $sum['transaksi'] ? rupiah($sum['rata']) : '') ?>
			<?= $fact('Pertama belanja', $day($sum['pertama'])) ?>
			<?= $fact('Terakhir belanja', $sum['terakhir'] ? $day($sum['terakhir']).' <span class="font-normal text-ink-600">· '.$ago($sum['sejak']).'</span>' : '') ?>
		</dl>
		<?php if ($sum['segmen']): ?><p class="<?= UI_HELP ?>" data-pdc-profile-segment-hint><?= html_escape(Rfm_segment::SEGMENTS[$sum['segmen']][1]) ?>.</p><?php endif; ?>
	</section>

	<!-- Status kontak -->
	<section class="<?= UI_CARD ?> p-5" data-pdc-profile-contact>
		<h2 class="text-base font-semibold text-ink-900">Status kontak</h2>
		<?php $this->load->view('pdc/_pelanggan_kontak', array('c' => $c, 'contact' => $contact, 'day' => $day)); ?>
	</section>

	<!-- Profil (+ lengkapi data yang masih kosong, migrasi 077) -->
	<section id="lengkapi" class="<?= UI_CARD ?> p-5" data-pdc-profile-identity>
		<?php $this->load->view('pdc/_pelanggan_profil', array('c' => $c, 'contact' => $contact, 'fills' => $fills, 'fact' => $fact, 'day' => $day)); ?>
	</section>

	<!-- Catatan -->
	<section class="<?= UI_CARD ?> lg:col-span-2" data-pdc-profile-notes>
		<?php $this->load->view('pdc/_pelanggan_catatan', array('c' => $c, 'notes' => $notes, 'user_id' => $user_id, 'moderator' => $moderator)); ?>
	</section>

	<!-- Sering dibeli -->
	<section class="<?= UI_CARD ?> p-5" data-pdc-profile-items>
		<h2 class="text-base font-semibold text-ink-900">Sering dibeli</h2>
		<?php if ( ! $items): ?>
			<p class="mt-2 text-sm text-ink-600">Belum ada transaksi kasir.</p>
		<?php else: ?>
			<ol class="mt-2 divide-y divide-line-100">
				<?php foreach ($items as $it): ?>
					<li class="flex items-baseline justify-between gap-3 py-2 text-sm" data-pdc-profile-item>
						<span class="min-w-0 text-ink-900" title="<?= html_escape($it['kode']) ?>"><?= html_escape($it['nama'] ?: $it['kode']) ?></span>
						<span class="shrink-0 text-xs tabular text-ink-600"><?= angka($it['kali']) ?>× · terakhir <?= tanggal_indo($it['terakhir'], 'short') ?></span>
					</li>
				<?php endforeach; ?>
			</ol>
		<?php endif; ?>
	</section>
</div>

<?php elseif ($tab === 'riwayat'): ?>
<section class="<?= UI_CARD ?>" data-pdc-profile-history>
	<div class="border-b border-line-200 px-5 py-4">
		<h2 class="text-base font-semibold text-ink-900">Riwayat belanja kasir</h2>
		<p class="text-sm text-ink-600">Transaksi POS dari Jubelio, terbaru di atas. Barang = kode & nama Jubelio.</p>
	</div>
	<?php if ( ! $orders): ?>
		<?= empty_state('Belum ada transaksi', 'Pelanggan ini belum pernah belanja di kasir Primaderma Center.', 'bag') ?>
	<?php else: ?>
		<ul class="divide-y divide-line-100">
			<?php foreach ($orders as $o): ?>
				<li class="px-5 py-3" data-pdc-profile-order="<?= html_escape($o['salesorder_no']) ?>">
					<p class="flex flex-wrap items-baseline justify-between gap-x-3 text-sm">
						<span><span class="font-semibold text-ink-900"><?= $day($o['tanggal']) ?></span>
							<span class="text-ink-600">· <?= date('H.i', strtotime($o['tanggal'])) ?> · <?= html_escape($o['salesorder_no']) ?></span></span>
						<span class="font-medium tabular text-ink-900"><?= rupiah($o['grand_total']) ?></span>
					</p>
					<?php if ($o['items']): ?>
						<div class="mt-1.5 flex flex-wrap gap-1.5">
							<?php foreach ($o['items'] as $it): ?>
								<span class="rounded bg-line-100 px-1.5 py-0.5 text-sm text-ink-700" title="<?= html_escape($it['kode_barang']) ?>"><?= (float) $it['qty'] ? angka((float) $it['qty']).'× ' : '' ?><?= html_escape($it['nama_barang'] ?: $it['kode_barang']) ?></span>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php $this->load->view('partials/pagination', array('page_no' => $page_no, 'pages' => $pages, 'total' => $sum['transaksi'], 'per_page' => $per_page, 'base' => 'pdc/pelanggan/lihat/'.$c['id'])); ?>
	<?php endif; ?>
</section>

<?php elseif ($tab === 'followup'): ?>
<section class="<?= UI_CARD ?>" data-pdc-profile-followups>
	<div class="border-b border-line-200 px-5 py-4">
		<h2 class="text-base font-semibold text-ink-900">Follow up WhatsApp</h2>
		<p class="text-sm text-ink-600">Semua follow up pelanggan ini, terbaru di atas.</p>
	</div>
	<?php if ( ! $followups): ?>
		<?= empty_state('Belum ada follow up', $contact['jangan_hubungi_pada'] ? 'Pelanggan meminta tidak dihubungi.' : 'Tekan "Follow up" di atas untuk menyiapkan pesan WhatsApp.', 'send') ?>
	<?php else: ?>
		<ul class="divide-y divide-line-100">
			<?php foreach ($followups as $fu) $this->load->view('pdc/_follow_up_item', array('fu' => $fu, 'show_customer' => FALSE)); ?>
		</ul>
	<?php endif; ?>
</section>

<?php else: ?>
<section class="<?= UI_CARD ?>" data-pdc-profile-analyses>
	<div class="flex flex-col gap-3 border-b border-line-200 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
		<div>
			<h2 class="text-base font-semibold text-ink-900">Analisis Kulit</h2>
			<p class="text-sm text-ink-600">Hasil cek kulit yang tersimpan untuk customer ini (maks. <?= Pdc_customer_model::ANALYSES ?> terbaru).</p>
		</div>
		<?php if ($can_linevu): ?>
			<a href="<?= site_url('pdc/analisis-kulit/tambah?hp='.rawurlencode($c['no_hp'])) ?>" class="<?= UI_BTN_PRIMARY ?> shrink-0" data-pdc-linevu-import>
				<?= icon('upload', 'h-4 w-4') ?> Impor LineVu</a>
		<?php endif; ?>
	</div>
	<?php if ( ! $analyses): ?>
		<?= empty_state('Belum ada hasil Analisis Kulit', $can_linevu ? 'Impor laporan PDF mesin LineVu lewat tombol di atas.' : 'Hasil cek kulit LineVu akan tampil di sini.', 'sparkles') ?>
	<?php else: ?>
		<div class="<?= UI_TABLE_WRAP ?>">
			<table data-cards class="min-w-full divide-y divide-line-100 text-sm">
				<thead class="bg-paper"><tr>
					<th scope="col" data-card="title" class="<?= UI_TH ?>">Tanggal</th>
					<th scope="col" class="<?= UI_TH ?>">Toko</th>
					<th scope="col" class="<?= UI_TH ?>">Tipe kulit</th>
					<th scope="col" class="<?= UI_TH ?> text-right">Usia kulit</th>
					<th scope="col" class="<?= UI_TH ?> text-right">Kelembapan</th>
				</tr></thead>
				<tbody class="divide-y divide-line-100">
					<?php foreach ($analyses as $a): ?>
						<tr data-pdc-profile-analysis>
							<td class="<?= UI_TD ?> whitespace-nowrap font-medium text-ink-900"><?php if ($can_linevu): ?>
								<a href="<?= site_url('pdc/analisis-kulit/lihat/'.(int) $a['id']) ?>" class="<?= UI_LINK ?>"><?= $day($a['tanggal_pemeriksaan']) ?></a>
							<?php else: ?><?= $day($a['tanggal_pemeriksaan']) ?><?php endif; ?></td>
							<td class="<?= UI_TD ?>"><?= html_escape((string) $a['toko']) ?: '—' ?></td>
							<td class="<?= UI_TD ?>"><?= html_escape((string) $a['tipe_kulit']) ?: '—' ?></td>
							<td class="<?= UI_TD ?> text-right tabular"><?= $a['usia_kulit'] !== NULL ? $a['usia_kulit'].' th' : '—' ?></td>
							<td class="<?= UI_TD ?> text-right tabular"><?= $a['kelembapan_total'] !== NULL ? $a['kelembapan_total'].'%' : '—' ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php endif; ?>
</section>
<?php endif; ?>

<?php if ( ! $contact['jangan_hubungi_pada']) $this->load->view('pdc/_follow_up_modal'); ?>
<?= page_script('pdc-follow-up') ?>
