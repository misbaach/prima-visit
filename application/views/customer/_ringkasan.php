<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Tab Ringkasan profil Data Customer (keputusan 16 Des 2026, docs/keputusan/2026-12-16-satu-data-customer.md). Pemegang pdc.serve
 * ($can_pdc) melihat kartu Primaderma Center lebih dulu (belanja, status kontak, profil + lengkapi data, catatan, sering dibeli di
 * PDC); tim lapangan hanya bagian bersama (asal bergabung, aktivitas, profil, toko, LogBook, belanja terakhir PDC).
 * Variabel: $c, $favorit, $toko, $riwayat, $analisis, $pdc (Customer_model::overview), $can_pdc, $can_analysis, $skin_base,
 * $can_logbook; PDC: $sum, $contact, $items, $notes, $fills, $user_id, $moderator. $fact, $day, $ago: pembantu dari lihat.php.
 */
$store_tags = function (array $t, $i) use ($c, $toko) {
	$tags = (int) $t['store_id'] === (int) $c['bergabung_store_id'] ? ' <span class="rounded bg-brand-mint-50 px-1.5 py-0.5 font-medium text-brand-mint-800">Tempat bergabung</span>' : '';
	return $tags.($i === 0 && count($toko) > 1 && $t['kunjungan'] > 0 ? ' <span class="rounded bg-brand-peach-50 px-1.5 py-0.5 font-medium text-brand-peach-800">Paling sering</span>' : '');
};
?>
<div class="grid grid-cols-1 gap-6 lg:grid-cols-3 lg:items-start">
<?php if ($can_pdc): ?>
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
		<?php if ($sum['segmen']): ?><p class="<?= UI_HELP ?>" data-pdc-profile-segment-hint><?= html_escape(Rfm_segment::SEGMENTS[$sum['segmen']][1]) ?>.</p>
		<?php else: ?><p class="<?= UI_HELP ?>" data-pdc-profile-never>Belum pernah belanja di Primaderma Center.</p><?php endif; ?>
	</section>

	<!-- Status kontak -->
	<section class="<?= UI_CARD ?> p-5" data-pdc-profile-contact>
		<h2 class="text-base font-semibold text-ink-900">Status kontak</h2>
		<?php $this->load->view('pdc/_pelanggan_kontak', array('c' => $c, 'contact' => $contact, 'day' => $day)); ?>
	</section>

	<!-- Profil (+ lengkapi data yang masih kosong, migrasi 077) -->
	<?php $this->load->view('customer/_profil', array('c' => $c, 'can_pdc' => $can_pdc, 'contact' => $can_pdc ? $contact : NULL,
		'fills' => $can_pdc ? $fills : array(), 'fact' => $fact, 'day' => $day)); ?>

	<!-- Catatan -->
	<section class="<?= UI_CARD ?> lg:col-span-2" data-pdc-profile-notes>
		<?php $this->load->view('pdc/_pelanggan_catatan', array('c' => $c, 'notes' => $notes, 'user_id' => $user_id, 'moderator' => $moderator)); ?>
	</section>

	<!-- Sering dibeli -->
	<section class="<?= UI_CARD ?> p-5" data-pdc-profile-items>
		<h2 class="text-base font-semibold text-ink-900">Sering dibeli di Primaderma Center</h2>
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
<?php endif; ?>

	<!-- Asal bergabung -->
	<section class="<?= UI_CARD ?> p-5" data-customer-join>
		<h2 class="text-base font-semibold text-ink-900">Asal bergabung</h2>
		<dl class="mt-2 divide-y divide-line-100">
			<?= $fact('Tanggal', tanggal_indo($c['bergabung_pada'])) ?>
			<?= $fact('Toko', html_escape((string) $c['toko_bergabung'])) ?>
			<?= $fact('Kota', html_escape((string) $c['kota_bergabung'])) ?>
			<?= $fact('Dicatat oleh', html_escape((string) $c['ba_bergabung'])) ?>
			<?= $fact('Lewat', html_escape((string) $c['bergabung_via'])) ?>
		</dl>
	</section>

	<!-- Aktivitas -->
	<section class="<?= UI_CARD ?> p-5" data-customer-activity>
		<h2 class="text-base font-semibold text-ink-900">Aktivitas</h2>
		<dl class="mt-2 divide-y divide-line-100">
			<?= $fact('Kunjungan retail (LogBook)', angka($c['kunjungan']).'×') ?>
			<?= $fact('Belanja retail', rupiah($c['total_belanja'])) ?>
			<?php if ($c['pdc_kunjungan'] > 0): ?>
				<?= $fact('Belanja di Primaderma Center', '<span data-customer-pdc>'.angka($c['pdc_kunjungan']).'× · '.rupiah($c['pdc_belanja']).'</span>') ?>
			<?php endif; ?>
			<?= $fact('Terakhir datang', ($c['terakhir_datang'] ? tanggal_indo($c['terakhir_datang'], 'short') : '—').($c['toko_terakhir'] ? ' · '.html_escape($c['toko_terakhir']) : '')) ?>
			<?= $fact('Toko yang didatangi', $toko ? count($toko).' toko'.(count(array_unique(array_column($toko, 'kota_id'))) > 1 ? ' · '.count(array_unique(array_column($toko, 'kota_id'))).' kota' : '') : '') ?>
			<?php if ($can_analysis): ?>
				<?= $fact('Analisis kulit', $analisis ? '<a href="'.site_url($skin_base.'/customer/'.$c['id']).'" class="text-accent-strong hover:text-brand-pink-800">'.$analisis.'× — lihat perkembangan</a>' : '') ?>
			<?php endif; ?>
		</dl>
	</section>

	<?php if ($can_pdc): ?>
		<?php $this->load->view('customer/_favorit', array('favorit' => $favorit)); ?>
	<?php else: ?>
	<!-- Profil kulit & alamat -->
	<?php $this->load->view('customer/_profil', array('c' => $c, 'can_pdc' => $can_pdc, 'contact' => $can_pdc ? $contact : NULL,
		'fills' => $can_pdc ? $fills : array(), 'fact' => $fact, 'day' => $day)); ?>
	<?php endif; ?>

	<!-- Semua toko yang pernah didatangi (customer bisa belanja di beberapa toko, lintas kota) -->
	<section class="<?= UI_CARD ?> lg:col-span-3" aria-labelledby="toko-title" data-customer-stores>
		<div class="border-b border-line-200 px-5 py-4">
			<h2 id="toko-title" class="text-base font-semibold text-ink-900">Toko yang pernah didatangi</h2>
			<p class="text-sm text-ink-600">Dari LogBook, analisis kulit & transaksi kasir Primaderma Center; kunjungan terbanyak di atas.</p>
		</div>
		<?php if ( ! $toko): ?>
			<p class="px-5 py-6 text-sm text-ink-600">Belum ada kunjungan ke toko.</p>
		<?php else: ?>
		<!-- HP: daftar ringkas (2 baris per toko) -->
		<ul class="divide-y divide-line-100 md:hidden">
			<?php foreach ($toko as $i => $t): ?>
				<li class="px-5 py-3" data-store-item="<?= $t['store_id'] ?>">
					<div class="flex items-start justify-between gap-3">
						<div class="min-w-0">
							<p class="font-medium text-ink-900"><?= html_escape($t['nama_toko']) ?></p>
							<p class="flex flex-wrap items-center gap-1.5 text-xs text-ink-600"><?= html_escape($t['nama_kota']) ?><?= $store_tags($t, $i) ?></p>
						</div>
						<div class="shrink-0 text-right text-sm">
							<p class="font-medium tabular text-ink-900"><?= angka($t['kunjungan']) ?>× kunjungan</p>
							<p class="text-xs tabular text-ink-600"><?= rupiah($t['total_belanja']) ?></p>
						</div>
					</div>
					<p class="mt-1 text-xs text-ink-600"><?= tanggal_indo($t['pertama_datang'], 'short') ?> – <?= tanggal_indo($t['terakhir_datang'], 'short') ?></p>
				</li>
			<?php endforeach; ?>
		</ul>
		<div class="<?= UI_TABLE_WRAP ?> hidden md:block">
			<table class="min-w-full divide-y divide-line-100 text-sm">
				<thead class="bg-paper">
					<tr>
						<th scope="col" class="<?= UI_TH ?>">Toko</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Kunjungan</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Total belanja</th>
						<th scope="col" class="<?= UI_TH ?>">Pertama datang</th>
						<th scope="col" class="<?= UI_TH ?>">Terakhir datang</th>
					</tr>
				</thead>
				<tbody class="divide-y divide-line-100">
					<?php foreach ($toko as $i => $t): ?>
						<tr data-store-row="<?= $t['store_id'] ?>">
							<td class="<?= UI_TD ?>">
								<p class="font-medium text-ink-900"><?= html_escape($t['nama_toko']) ?></p>
								<p class="flex flex-wrap items-center gap-1.5 text-xs text-ink-600"><?= html_escape($t['nama_kota']) ?><?= $store_tags($t, $i) ?></p>
							</td>
							<td class="<?= UI_TD ?> text-right tabular text-ink-900"><?= angka($t['kunjungan']) ?>×</td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-900"><?= rupiah($t['total_belanja']) ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-ink-700"><?= tanggal_indo($t['pertama_datang'], 'short') ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-ink-700"><?= tanggal_indo($t['terakhir_datang'], 'short') ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php endif; ?>
	</section>

	<!-- Riwayat LogBook -->
	<section class="<?= UI_CARD ?> <?= $can_pdc ? 'lg:col-span-3' : 'lg:col-span-2' ?>" data-customer-history>
		<div class="flex flex-wrap items-center justify-between gap-3 border-b border-line-200 px-5 py-4">
			<h2 class="text-base font-semibold text-ink-900">Kunjungan terakhir di toko retail</h2>
			<?php if ($can_logbook): ?>
				<a href="<?= site_url('logbook').'?'.http_build_query(array('q' => $c['no_hp'], 'dari' => $c['bergabung_pada'])) ?>" class="<?= UI_LINK ?>">Semua di Riwayat LogBook</a>
			<?php endif; ?>
		</div>
		<?php if ( ! $riwayat): ?>
			<p class="px-5 py-6 text-sm text-ink-600">Belum ada LogBook untuk customer ini.</p>
		<?php else: ?>
		<ul class="divide-y divide-line-100">
			<?php foreach ($riwayat as $lb): ?>
				<li class="flex gap-3 px-5 py-3">
					<?php if ($lb['foto_url']): ?>
						<a href="<?= $lb['foto_url'] ?>" target="_blank" rel="noopener" class="shrink-0" data-history-photo>
							<img src="<?= $lb['foto_url'] ?>" alt="Foto bersama <?= html_escape($c['nama_customer']).' '.tanggal_indo($lb['tanggal'], 'short') ?>" loading="lazy" class="h-16 w-16 rounded-md border border-line-200 bg-line-100 object-cover">
						</a>
					<?php endif; ?>
					<div class="min-w-0 flex-1">
					<p class="text-sm"><span class="font-semibold text-ink-900"><?= tanggal_indo($lb['tanggal'], 'short') ?></span> <span class="text-ink-600">· <?= html_escape($lb['toko_nama']) ?> · <?= html_escape($lb['ba_nama']) ?></span></p>
					<p class="mt-0.5 text-sm text-ink-600"><?= html_escape($lb['topik_edukasi']) ?></p>
					<div class="mt-1.5 flex flex-wrap gap-1.5">
						<?php foreach ($lb['items_view'] as $it): ?>
							<span class="inline-flex items-center gap-1.5 rounded bg-line-100 px-1.5 py-0.5 text-sm text-ink-700" title="<?= html_escape($it['produk']) ?>"><?= type_badge($it['jenis']) ?> <?= $it['jumlah'] === NULL ? '' : $it['jumlah'].'× ' ?><?= html_escape(nama_ringkas($it['produk'])) ?></span>
						<?php endforeach; ?>
					</div>
					</div>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php endif; ?>
	</section>

	<?php if ( ! $can_pdc): ?>
		<?php $this->load->view('customer/_favorit', array('favorit' => $favorit)); ?>
	<?php endif; ?>

	<?php if ( ! $can_pdc): // akun PDC: riwayat lengkap di tab Riwayat belanja ?>
	<?php if ($pdc): ?>
	<!-- Belanja POS Primaderma Center (sinkron Jubelio; barang = kode & nama Jubelio, katalog PDC) — hanya lihat -->
	<section class="<?= UI_CARD ?> lg:col-span-3" data-customer-pdc-history>
		<div class="border-b border-line-200 px-5 py-4">
			<h2 class="text-base font-semibold text-ink-900">Belanja terakhir di Primaderma Center</h2>
			<p class="text-sm text-ink-600">Transaksi kasir dari Jubelio, terbaru di atas (maks. 10).</p>
		</div>
		<ul class="divide-y divide-line-100">
			<?php foreach ($pdc as $o): ?>
				<li class="px-5 py-3" data-pdc-order="<?= html_escape($o['salesorder_no']) ?>">
					<p class="flex flex-wrap items-baseline justify-between gap-x-3 text-sm">
						<span><span class="font-semibold text-ink-900"><?= tanggal_indo($o['tanggal'], 'short') ?> <?= date('Y', strtotime($o['tanggal'])) ?></span>
							<span class="text-ink-600">· <?= html_escape($o['salesorder_no']) ?></span></span>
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
	</section>
	<?php endif; ?>
	<?php endif; ?>
</div>
