<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Laporan Kiriman (Kiriman::index). Variabel: $f (bulan, jalur, kota), $months, $cities, $rows (per surat + ke_tl / ke_mr / kirim jam, pengirim),
 * $summary (dibuat, menunggu, disetujui, ditolak, diterima, rata[tahap] = jam & n | NULL), $senders, $outstanding
 */
$q       = array_filter(array('bulan' => $f['bulan'], 'jalur' => $f['jalur'], 'kota' => $f['kota'] ?: NULL));
$link    = function (array $set) use ($q) { return site_url('laporan/kiriman').'?'.http_build_query(array_filter(array_merge($q, $set))); };
$late    = count(array_filter($outstanding, function ($o) { return $o['hari'] >= Shipment_report_model::LATE_DAYS; }));
$actions = '<a href="'.site_url('laporan/kiriman/export').'?'.http_build_query($q).'" class="'.UI_BTN.'" data-export>'.icon('download', 'h-4 w-4').' Ekspor Excel</a>';
$period  = tanggal_indo($f['bulan'].'-01', 'bulan');
?>

<?= page_header('Laporan Kiriman', 'Seberapa cepat surat permohonan diproses & dikirim, dan seberapa baik kirimannya diterima di toko.', $actions) ?>

<!-- Filter: bulan surat dibuat, jalur, kota -->
<form method="get" action="<?= site_url('laporan/kiriman') ?>" class="mb-6 flex flex-wrap items-center gap-2" data-kiriman-filter>
	<?php if ($f['jalur']): ?><input type="hidden" name="jalur" value="<?= $f['jalur'] ?>"><?php endif; ?>
	<label for="kr-bulan" class="sr-only">Bulan surat dibuat</label>
	<select id="kr-bulan" name="bulan" class="<?= UI_FILTER ?> !w-auto" data-autosubmit>
		<?php foreach ($months as $m): ?><option value="<?= $m ?>" <?= $m === $f['bulan'] ? 'selected' : '' ?>>Surat <?= tanggal_indo($m.'-01', 'bulan') ?></option><?php endforeach; ?>
	</select>
	<nav class="<?= UI_TABS ?>" aria-label="Jalur surat">
		<?php foreach (Kiriman::JALUR as $j => $label): $on = $f['jalur'] === $j; ?>
			<a href="<?= $link(array('jalur' => $j ?: NULL)) ?>" class="<?= $on ? UI_TAB_ACTIVE : UI_TAB ?>" <?= $on ? 'aria-current="true"' : '' ?>><?= $label ?></a>
		<?php endforeach; ?>
	</nav>
	<?php if ( ! $wilayah || count($wilayah['kota_ids']) > 1): ?>
	<select name="kota" class="<?= UI_FILTER ?> !w-auto" data-autosubmit aria-label="Kota">
		<option value="">Semua kota</option>
		<?php foreach ($cities as $c): ?><option value="<?= $c['id'] ?>" <?= $f['kota'] === (int) $c['id'] ? 'selected' : '' ?>><?= html_escape($c['nama_kota']) ?></option><?php endforeach; ?>
	</select>
	<?php endif; ?>
</form>

<!-- Ringkasan surat periode ini -->
<section class="mb-6 grid grid-cols-2 gap-4 lg:grid-cols-5" aria-label="Ringkasan surat <?= $period ?>" data-kiriman-summary>
	<div class="<?= UI_CARD ?> p-4"><p class="text-sm text-ink-600">Surat dibuat</p><p class="mt-1 text-2xl font-semibold text-ink-900 tabular" data-sum="dibuat"><?= $summary['dibuat'] ?></p><p class="text-xs text-ink-600"><?= $summary['menunggu'] ?> masih menunggu persetujuan</p></div>
	<div class="<?= UI_CARD ?> p-4"><p class="text-sm text-ink-600">Disetujui</p><p class="mt-1 text-2xl font-semibold text-ink-900 tabular" data-sum="disetujui"><?= $summary['disetujui'] ?></p><p class="text-xs text-ink-600"><?= $summary['ditolak'] ?> ditolak</p></div>
	<div class="<?= UI_CARD ?> p-4"><p class="text-sm text-ink-600">Sudah diterima</p><p class="mt-1 text-2xl font-semibold text-ink-900 tabular" data-sum="diterima"><?= $summary['diterima'] ?> <span class="text-sm font-normal text-ink-500">/ <?= $summary['disetujui'] ?></span></p><p class="text-xs text-ink-600">dari surat yang disetujui</p></div>
	<div class="<?= UI_CARD ?> p-4"><p class="text-sm text-ink-600">Rata-rata sampai diterima</p><p class="mt-1 text-2xl font-semibold text-ink-900 tabular"><?= $summary['rata']['kirim'] ? lama_proses($summary['rata']['kirim']['jam']) : '—' ?></p><p class="text-xs text-ink-600">sejak disetujui</p></div>
	<a href="#belum-diterima" class="<?= UI_CARD ?> col-span-2 block p-4 transition-colors hover:bg-paper lg:col-span-1 <?= $late ? 'border-red-200 bg-red-50/40' : '' ?>">
		<p class="text-sm text-ink-600">Terlambat ≥ <?= Shipment_report_model::LATE_DAYS ?> hari</p>
		<p class="mt-1 text-2xl font-semibold tabular <?= $late ? 'text-red-700' : 'text-ink-900' ?>" data-sum="terlambat"><?= $late ?></p>
		<p class="text-xs text-ink-600"><?= count($outstanding) ?> kiriman belum diterima (semua bulan)</p>
	</a>
</section>

<!-- Lama proses rata-rata per tahap -->
<section class="<?= UI_CARD ?> mb-6 p-5" aria-labelledby="kr-tahap" data-kiriman-stages>
	<h2 id="kr-tahap" class="text-base font-semibold text-ink-900">Lama proses rata-rata · <?= $period ?></h2>
	<p class="text-sm text-ink-600">Dari surat diajukan BA sampai kirimannya dicatat diterima di toko. Kota tanpa Team Leader langsung ke Manager Retail.</p>
	<ol class="mt-4 grid grid-cols-1 gap-3 md:grid-cols-3">
		<?php $i = 0; foreach (Shipment_report_model::STAGES as $key => $label): $s = $summary['rata'][$key]; $i++; ?>
			<li class="relative rounded-lg border border-line-200 bg-paper p-4" data-stage="<?= $key ?>">
				<p class="flex items-center gap-2 text-sm font-medium text-ink-700"><span class="grid h-6 w-6 shrink-0 place-items-center rounded-full bg-white text-xs font-semibold text-ink-700 ring-1 ring-line-300"><?= $i ?></span> <?= $label ?></p>
				<p class="mt-2 text-2xl font-semibold text-ink-900 tabular" data-stage-value><?= $s ? lama_proses($s['jam']) : '—' ?></p>
				<p class="text-xs text-ink-600"><?= $s ? 'rata-rata dari '.$s['n'].' surat' : 'belum ada surat yang melewati tahap ini' ?></p>
			</li>
		<?php endforeach; ?>
	</ol>
</section>

<div class="mb-6 space-y-6">
	<!-- Kiriman belum diterima (semua bulan) -->
	<section class="<?= UI_CARD ?>" id="belum-diterima" aria-labelledby="kr-belum" data-outstanding>
		<div class="border-b border-line-200 px-5 py-4">
			<h2 id="kr-belum" class="text-base font-semibold text-ink-900">Kiriman belum diterima</h2>
			<p class="text-sm text-ink-600">Surat disetujui yang kirimannya belum dicatat diterima BA — terlama di atas.</p>
		</div>
		<?php if ( ! $outstanding): ?>
			<p class="flex items-center justify-center gap-2 px-5 py-8 text-sm text-ink-700"><?= icon('check-circle', 'h-5 w-5 text-brand-mint-700') ?> Semua kiriman sudah diterima.</p>
		<?php else: ?>
			<ul class="scrollbar-thin grid max-h-[28rem] grid-cols-1 divide-y divide-line-100 overflow-y-auto lg:grid-cols-2 lg:divide-y-0 lg:[&>li]:border-b lg:[&>li]:border-line-100">
				<?php foreach ($outstanding as $o): $bad = $o['hari'] >= Shipment_report_model::LATE_DAYS; ?>
					<li>
						<a href="<?= site_url('permohonan/lihat/'.$o['id']) ?>" class="flex items-center gap-3 px-5 py-3 transition-colors hover:bg-paper" data-outstanding-row="<?= $o['id'] ?>">
							<span class="min-w-0 flex-1">
								<span class="block truncate font-mono text-sm font-medium text-ink-900"><?= html_escape($o['nomor']) ?></span>
								<span class="block truncate text-xs text-ink-600"><?= html_escape($o['nama_toko']) ?> · <?= html_escape($o['pengirim']) ?><?= $o['no_resi'] ? ' · resi '.html_escape($o['no_resi']) : '' ?></span>
							</span>
							<span class="shrink-0 rounded-full px-2 py-0.5 text-xs font-semibold tabular <?= $bad ? 'bg-red-50 text-red-700 ring-1 ring-inset ring-red-200' : 'bg-line-100 text-ink-700' ?>"><?= $o['hari'] ?> hari</span>
						</a>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</section>

	<!-- Kualitas penerimaan per pengirim -->
	<section class="<?= UI_CARD ?>" aria-labelledby="kr-pengirim" data-senders>
		<div class="border-b border-line-200 px-5 py-4">
			<h2 id="kr-pengirim" class="text-base font-semibold text-ink-900">Kualitas penerimaan per pengirim</h2>
			<p class="text-sm text-ink-600">Surat <?= $period ?> yang sudah diterima: berapa produk sesuai, kurang, atau rusak — paling bermasalah di atas.</p>
		</div>
		<?php if ( ! $senders): ?>
			<p class="px-5 py-8 text-center text-sm text-ink-600">Belum ada kiriman surat <?= $period ?> yang diterima.</p>
		<?php else: ?>
			<div class="<?= UI_TABLE_WRAP ?>">
				<table class="min-w-full text-sm" data-cards>
					<thead><tr>
						<th scope="col" class="<?= UI_TH ?>" data-card="title">Pengirim</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Surat</th>
						<th scope="col" data-card="more" class="<?= UI_TH ?> text-right">Sesuai</th>
						<th scope="col" data-card="more" class="<?= UI_TH ?> text-right">Kurang</th>
						<th scope="col" data-card="more" class="<?= UI_TH ?> text-right">Rusak</th>
						<th scope="col" class="<?= UI_TH ?>">Bermasalah</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Lama kirim</th>
					</tr></thead>
					<tbody class="divide-y divide-line-100">
						<?php foreach ($senders as $s): ?>
							<tr data-sender="<?= html_escape($s['pengirim']) ?>">
								<td class="<?= UI_TD ?> font-medium text-ink-900"><?= html_escape($s['pengirim']) ?></td>
								<td class="<?= UI_TD ?> text-right tabular"><?= $s['surat'] ?></td>
								<td class="<?= UI_TD ?> text-right tabular"><?= $s['sesuai'] ?></td>
								<td class="<?= UI_TD ?> text-right tabular <?= $s['kurang'] ? 'font-semibold text-brand-peach-800' : '' ?>"><?= $s['kurang'] ?></td>
								<td class="<?= UI_TD ?> text-right tabular <?= $s['rusak'] ? 'font-semibold text-red-700' : '' ?>"><?= $s['rusak'] ?></td>
								<td class="<?= UI_TD ?>">
									<span class="flex items-center gap-2">
										<span class="h-1.5 w-16 rounded-full bg-line-100" role="img" aria-label="<?= $s['bermasalah'] ?>% produk bermasalah"><span class="block h-1.5 rounded-full <?= $s['bermasalah'] ? 'bg-red-500' : 'bg-brand-mint-600' ?>" style="width: <?= max($s['bermasalah'], $s['bermasalah'] ? 4 : 0) ?>%"></span></span>
										<span class="tabular text-ink-700" data-bermasalah><?= $s['bermasalah'] ?>%</span>
									</span>
								</td>
								<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular"><?= $s['kirim'] ? lama_proses($s['kirim']['jam']) : '—' ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>
	</section>
</div>

<!-- Rincian per surat -->
<section class="<?= UI_CARD ?>" aria-labelledby="kr-rincian" data-letters>
	<div class="border-b border-line-200 px-5 py-4">
		<h2 id="kr-rincian" class="text-base font-semibold text-ink-900">Rincian surat · <?= $period ?></h2>
		<p class="text-sm text-ink-600"><?= count($rows) ?> surat · lama tiap tahap & hasil penerimaan. Ekspor Excel berisi kolom lengkap (tanggal, jam, resi, unit).</p>
	</div>
	<?php if ( ! $rows): ?>
		<?= empty_state('Belum ada surat', 'Tidak ada surat permohonan yang dibuat pada '.$period.' dengan filter ini.', 'document') ?>
	<?php else: ?>
	<!-- HP: daftar ringkas (satu baris lama tahap); tablet/desktop: tabel -->
	<ul class="divide-y divide-line-100 md:hidden" data-letters-compact>
		<?php foreach ($rows as $r): ?>
			<li>
				<a href="<?= site_url('permohonan/lihat/'.$r['id']) ?>" class="block px-4 py-3 transition-colors hover:bg-paper">
					<span class="flex items-start justify-between gap-3">
						<span class="min-w-0">
							<span class="block truncate font-mono text-sm font-medium text-ink-900"><?= html_escape($r['nomor']) ?></span>
							<span class="block truncate text-xs text-ink-600"><?= html_escape($r['nama_toko']) ?> · <?= Kiriman::JALUR[$r['jalur']] ?></span>
						</span>
						<span class="shrink-0"><?= status_badge($r['status']) ?></span>
					</span>
					<span class="mt-1.5 block text-xs text-ink-700 tabular">TL <?= lama_proses($r['ke_tl']) ?> · MR <?= lama_proses($r['ke_mr']) ?> · Kirim <?= lama_proses($r['kirim']) ?><?php if ($r['diterima_pada']): ?> · <?= (int) $r['sesuai'] ?> sesuai<?= $r['kurang'] ? ', <b class="font-semibold text-brand-peach-800">'.(int) $r['kurang'].' kurang</b>' : '' ?><?= $r['rusak'] ? ', <b class="font-semibold text-red-700">'.(int) $r['rusak'].' rusak</b>' : '' ?><?php endif; ?></span>
				</a>
			</li>
		<?php endforeach; ?>
	</ul>
	<div class="<?= UI_TABLE_WRAP ?> hidden md:block">
		<table class="min-w-full text-sm">
			<thead><tr>
				<th scope="col" class="<?= UI_TH ?>">Surat</th>
				<th scope="col" class="<?= UI_TH ?>">Status</th>
				<th scope="col" class="<?= UI_TH ?> text-right">Ke TL</th>
				<th scope="col" class="<?= UI_TH ?> text-right">Di MR</th>
				<th scope="col" class="<?= UI_TH ?> text-right">Kirim</th>
				<th scope="col" class="<?= UI_TH ?>">Penerimaan</th>
			</tr></thead>
			<tbody class="divide-y divide-line-100">
				<?php foreach ($rows as $r): ?>
					<tr class="hover:bg-paper" data-letter="<?= $r['id'] ?>">
						<td class="<?= UI_TD ?>">
							<a href="<?= site_url('permohonan/lihat/'.$r['id']) ?>" class="font-mono font-medium text-ink-900 underline-offset-2 hover:underline"><?= html_escape($r['nomor']) ?></a>
							<p class="text-xs text-ink-600"><?= html_escape($r['nama_toko']) ?> · <?= html_escape($r['ba']) ?> · <?= Kiriman::JALUR[$r['jalur']] ?></p>
						</td>
						<td class="<?= UI_TD ?> whitespace-nowrap"><?= status_badge($r['status']) ?></td>
						<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular"><?= lama_proses($r['ke_tl']) ?></td>
						<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular"><?= lama_proses($r['ke_mr']) ?></td>
						<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular"><?= lama_proses($r['kirim']) ?></td>
						<td class="<?= UI_TD ?>">
							<?php if ($r['diterima_pada']): ?>
								<span class="text-xs text-ink-700 tabular"><?= (int) $r['sesuai'] ?> sesuai<?= $r['kurang'] ? ' · <b class="font-semibold text-brand-peach-800">'.(int) $r['kurang'].' kurang</b>' : '' ?><?= $r['rusak'] ? ' · <b class="font-semibold text-red-700">'.(int) $r['rusak'].' rusak</b>' : '' ?></span>
								<?php if ($r['susulan']): ?><span class="block text-xs text-ink-600">Susulan <?= html_escape($r['susulan']) ?></span><?php endif; ?>
							<?php elseif ($r['status'] === Stock_request_model::APPROVED): ?>
								<span class="text-xs text-ink-600">Belum diterima</span>
							<?php else: ?>
								<span class="text-xs text-ink-500">—</span>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php endif; ?>
</section>
