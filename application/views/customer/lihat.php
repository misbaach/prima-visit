<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Detail customer. Variabel: $c (Customer_model::find), $favorit, $toko (Customer_model::stores_of), $riwayat (Logbook_model::for_customer), $analisis (jumlah), $can_analysis, $skin_base (analisis-kulit | pdc/analisis-kulit),
 *           $pdc (Jubelio_order_model::for_customer — belanja POS Primaderma Center), $can_logbook (tautan Riwayat LogBook),
 *           $edit (Admin — izin customer.edit: data modal "Ubah data", NULL bila tidak berhak). Semua peran lain hanya melihat (migrasi 071).
 *           $can_pdc (pdc.serve — tautan Profil PDC: catatan & status kontak, migrasi 074).
 */
$fact = function ($label, $value) {
	return '<div class="flex justify-between gap-4 py-2 text-sm"><dt class="shrink-0 text-ink-600">'.$label.'</dt><dd class="min-w-0 text-right font-medium text-ink-900">'.($value !== '' && $value !== NULL ? $value : '<span class="font-normal text-ink-500">—</span>').'</dd></div>';
};
$store_tags = function (array $t, $i) use ($c, $toko) {
	$tags = (int) $t['store_id'] === (int) $c['bergabung_store_id'] ? ' <span class="rounded bg-brand-mint-50 px-1.5 py-0.5 font-medium text-brand-mint-800">Tempat bergabung</span>' : '';
	return $tags.($i === 0 && count($toko) > 1 && $t['kunjungan'] > 0 ? ' <span class="rounded bg-brand-peach-50 px-1.5 py-0.5 font-medium text-brand-peach-800">Paling sering</span>' : '');
};
$needs = array_filter(array($c['kebutuhan_kulit'] ? str_replace(',', ', ', $c['kebutuhan_kulit']) : '', $c['kebutuhan_lain'] ? '"'.$c['kebutuhan_lain'].'"' : ''));
?>

<!-- Identitas -->
<section class="<?= UI_CARD ?> mb-6 flex flex-col gap-4 p-5 sm:flex-row sm:items-center" data-customer-head>
	<?= avatar($c['nama_customer'], 'h-14 w-14 text-lg bg-brand-pink-100 text-accent-strong') ?>
	<div class="min-w-0 flex-1">
		<h1 class="text-2xl font-semibold tracking-tight text-ink-900"><?= html_escape($c['nama_customer']) ?></h1>
		<p class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-ink-600">
			<span class="rounded bg-line-100 px-1.5 py-0.5 font-mono text-ink-800" data-customer-code><?= html_escape($c['kode']) ?></span>
			<span class="inline-flex items-center gap-1"><?= icon('phone', 'h-4 w-4') ?><?= format_hp($c['no_hp']) ?></span>
			<?php if ($c['gender']): ?><span><?= html_escape($c['gender']) ?><?= $c['umur'] !== NULL ? ' · '.$c['umur'].' tahun' : '' ?></span><?php endif; ?>
		</p>
	</div>
	<div class="flex shrink-0 flex-wrap items-center gap-2"><?= status_badge($c['status']) ?>
		<?php if ($edit): ?>
			<button type="button" class="<?= UI_BTN ?>" data-modal-open="#customer-edit-modal" data-customer-edit-open
				data-fill="<?= json_attr(array('nama_customer' => $c['nama_customer'], 'no_hp' => format_hp($c['no_hp']), 'gender' => (string) $c['gender'], 'tanggal_lahir' => (string) $c['tanggal_lahir'], 'alamat' => (string) $c['alamat'])) ?>"><?= icon('pencil', 'h-4 w-4') ?> Ubah data</button>
		<?php endif; ?>
		<?php if ($can_pdc): ?><a href="<?= site_url('pdc/pelanggan/lihat/'.$c['id']) ?>" class="<?= UI_BTN ?>" data-customer-pdc-profile><?= icon('users', 'h-4 w-4') ?> Profil PDC</a><?php endif; ?>
		<?= back_button() ?></div>
</section>

<div class="grid grid-cols-1 gap-6 lg:grid-cols-3 lg:items-start">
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

	<!-- Profil kulit & alamat -->
	<section class="<?= UI_CARD ?> p-5" data-customer-profile>
		<h2 class="text-base font-semibold text-ink-900">Profil</h2>
		<dl class="mt-2 divide-y divide-line-100">
			<?= $fact('Tipe kulit', html_escape((string) $c['tipe_kulit'])) ?>
			<?= $fact('Kebutuhan terakhir', html_escape(implode(', ', $needs))) ?>
			<?= $fact('Skincare sebelumnya', html_escape((string) $c['skincare_sebelumnya'])) ?>
			<?= $fact('Alamat', html_escape(implode(' — ', array_filter(array((string) $c['alamat'], $c['wilayah']))))) ?>
		</dl>
	</section>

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
	<section class="<?= UI_CARD ?> lg:col-span-2" data-customer-history>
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

	<!-- Produk favorit -->
	<section class="<?= UI_CARD ?> p-5" data-customer-favorites>
		<h2 class="text-base font-semibold text-ink-900">Sering dibeli</h2>
		<?php if ( ! $favorit): ?>
			<p class="mt-3 text-sm text-ink-600">Belum pernah membeli produk.</p>
		<?php else: ?>
		<ul class="mt-3 space-y-2.5">
			<?php foreach ($favorit as $p): ?>
				<li class="text-sm">
					<p class="truncate font-medium text-ink-900" title="<?= html_escape($p['nama']) ?>"><?= html_escape($p['nama']) ?></p>
					<p class="text-xs text-ink-600"><?= $p['kali'] ?>× dibeli · <?= $p['qty'] ?> <?= html_escape($p['satuan']) ?> · terakhir <?= $p['terakhir'] ?></p>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php endif; ?>
	</section>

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
</div>

<?php if ($edit): $this->load->view('customer/_ubah', array('c' => $c, 'edit' => $edit)); ?><?= page_script('customer-ubah') ?><?php endif; ?>
