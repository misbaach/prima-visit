<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Analitik stok Retail (Analitik::stok, tahap G; revisi UI 28 Des 2026): kalimat ringkasan, 4 angka, daftar Hampir habis (saring
 * ?jenis=) di kiri; per toko, stok tidak bergerak & permohonan barang (tahap dibuat → diputuskan → diterima) di kanan. Variabel:
 * $period, $f, $query, $hari, $hampir_habis, $per_toko, $diam, $permohonan, $permohonan_toko, $terlambat —
 * Retail_stock_analytics_model::report; $jenis, $cities, $retailers, $stores, $can_requests (tautan surat), $can_export.
 */
$M     = 'Retail_stock_analytics_model';
$low   = $hampir_habis;
$rq    = $permohonan;
$b     = function ($s) { return '<b class="font-semibold text-ink-900">'.$s.'</b>'; };
$num   = function ($v) { return str_replace('.', ',', (string) $v); };
$days  = function ($v) use ($num) { return $v === NULL ? '–' : $num($v).' hari'; };
$head  = function ($id, $title, $desc, $side = '') {
	return '<div class="flex flex-wrap items-center justify-between gap-3 border-b border-line-200 px-5 py-4"><div class="min-w-0">'
		.'<h2 id="'.$id.'" class="text-base font-semibold text-ink-900">'.$title.'</h2><p class="text-sm text-ink-600">'.$desc.'</p></div>'.$side.'</div>';
};
$kind  = function ($j) { return $j === 'Jual' ? '' : ' <span class="ml-1 rounded bg-line-100 px-1.5 py-0.5 text-xs font-medium text-ink-600">'.mb_strtolower($j).'</span>'; };
$value = array_sum(array_column($per_toko, 'nilai'));
$most  = $low['per'] ? array_search(max($low['per']), $low['per'], TRUE) : NULL;
$open  = $rq['surat'] - $rq['diterima'] - $rq['ditolak'];
$url   = function (array $q) use ($query) { return site_url('analitik/stok').'?'.http_build_query($query + $q); };
$actions = $can_export ? '<a href="'.site_url('analitik/ekspor_stok').'?'.http_build_query($query).'" class="'.UI_BTN.'" data-an-export>'
	.icon('download', 'h-4 w-4').' Ekspor Excel</a>' : '';
?>

<?= page_header('Analitik', 'Stok sample & produk di toko Retail', $actions) ?>

<?php $this->load->view('analitik/_tabs', array('tab' => 'stok', 'query' => $query)); ?>

<?php $this->load->view('analitik/_saring', array('base' => 'analitik/stok', 'keep' => array('jenis' => $jenis))); ?>

<div class="mb-6 flex flex-col gap-2 rounded-lg border border-line-200 bg-white px-5 py-4 sm:flex-row sm:items-center sm:justify-between sm:gap-6" data-an-lead>
	<p class="text-lg leading-snug text-ink-700 text-balance"><?php if ($low['total']): ?><?= $b(angka($low['total']).' produk') ?> di
		<?= $b(angka($low['toko']).' toko') ?> akan habis dalam <?= $M::LOW_DAYS ?> hari<?= $low['habis'] ? ', '.$b(angka($low['habis']).' sudah habis') : '' ?>.
		<?php if ($low['per'][$most] * 2 > $low['total'] && count($low['per']) > 1): ?>Sebagian besar adalah <?= $b(mb_strtolower($M::KINDS[$most])) ?>
			(<?= angka($low['per'][$most]) ?> dari <?= angka($low['total']) ?>).<?php endif; ?>
		<?php else: ?>Tidak ada stok yang diperkirakan habis dalam <?= $M::LOW_DAYS ?> hari.<?php endif; ?>
		<?php if ($per_toko): ?>Nilai stok di <?= angka(count($per_toko)) ?> toko yang tercatat <?= $b(rupiah_singkat($value)) ?>.<?php endif; ?></p>
	<p class="shrink-0 text-xs text-ink-600 sm:text-right">stok per hari ini <span class="sm:block">kecepatan <?= angka($hari) ?> hari terakhir</span></p>
</div>

<section class="mb-6 grid grid-cols-2 gap-4 xl:grid-cols-4" aria-label="Ringkasan stok">
	<?= stat_tile('Hampir habis', angka($low['total']), array('attr' => 'data-an-kpi="hampir"',
		'sub' => array('sisa ≤ '.$M::LOW_DAYS.' hari · '.angka($low['habis']).' sudah habis'))) ?>
	<?= stat_tile('Stok tidak bergerak', angka($diam['total']), array('attr' => 'data-an-kpi="diam"',
		'sub' => array('tanpa barang keluar '.$M::IDLE_DAYS.' hari · '.rupiah_singkat($diam['nilai'])))) ?>
	<?= stat_tile('Permohonan barang', angka($rq['surat']).' surat', array('attr' => 'data-an-kpi="permohonan"',
		'sub' => array($rq['surat'] ? angka($rq['ditolak']).' ditolak · '.angka($open).' belum diterima' : 'belum ada surat di periode ini'))) ?>
	<?= stat_tile('Kiriman tertahan', angka($terlambat['total']), array('attr' => 'data-an-kpi="terlambat"',
		'sub' => array('disetujui > '.$M::LATE_DAYS.' hari, belum diterima toko'))) ?>
</section>

<div class="mb-6 grid grid-cols-1 items-start gap-6 min-[1440px]:grid-cols-2">
	<?php ob_start(); ?>
	<?php if (count($low['per']) > 1): ?>
		<nav class="<?= UI_TABS ?>" aria-label="Saring jenis produk" data-an-low-kind="<?= $jenis ?: 'semua' ?>">
			<?php foreach (array('' => 'Semua') + array_intersect_key($M::KINDS, $low['per']) as $k => $label): $on = $jenis === $k; ?>
				<a href="<?= $url($k === '' ? array() : array('jenis' => $k)) ?>" class="<?= $on ? UI_TAB_ACTIVE : UI_TAB ?>" <?= $on ? 'aria-current="true"' : '' ?>>
					<?= $label ?> <span class="tabular"><?= angka($k === '' ? $low['total'] : $low['per'][$k]) ?></span></a>
			<?php endforeach; ?>
		</nav>
	<?php endif; ?>
	<?php $kinds = ob_get_clean(); ?>
	<section class="<?= UI_CARD ?> min-w-0" aria-labelledby="an-low-title" data-an-low="<?= $low['total'] ?>">
		<?= $head('an-low-title', 'Hampir habis', 'stok sekarang ÷ rata-rata keluar per hari · tercepat di atas', $kinds) ?>
		<?php if ( ! $low['rows']): ?>
			<p class="px-5 py-4 text-sm text-ink-600">Tidak ada stok yang diperkirakan habis dalam <?= $M::LOW_DAYS ?> hari.</p>
		<?php else: ?>
			<div class="<?= UI_TABLE_WRAP ?>" tabindex="0" role="region" aria-label="Hampir habis">
				<table data-cards class="min-w-full divide-y divide-line-100 text-sm">
					<thead class="bg-paper">
						<tr>
							<th scope="col" data-card="title" class="<?= UI_TH ?>">Produk &amp; toko</th>
							<th scope="col" class="<?= UI_TH ?>">Sisa hari <span class="font-normal normal-case">(skala <?= $M::LOW_DAYS ?> hari)</span></th>
							<th scope="col" class="<?= UI_TH ?> text-right">Stok · keluar</th>
						</tr>
					</thead>
					<tbody class="divide-y divide-line-100">
						<?php foreach ($low['rows'] as $r): $out = $r['stok'] <= 0; $urgent = $out || $r['sisa'] <= 3;
							$tone = $r['sisa'] <= 3 ? 'bg-accent' : ($r['sisa'] <= 7 ? 'bg-brand-pink-400' : 'bg-brand-pink-200'); ?>
							<tr data-an-low-item="<?= (int) $r['store_id'].'-'.(int) $r['produk_id'] ?>">
								<td class="<?= UI_TD ?> min-w-56"><span class="block font-medium text-ink-900"><?= html_escape(nama_ringkas($r['nama'])) ?><?= $kind($r['jenis']) ?></span>
									<span class="block text-xs text-ink-600"><?= html_escape($r['toko']) ?> · <?= html_escape($r['kota']) ?></span></td>
								<td class="<?= UI_TD ?> whitespace-nowrap"><span class="flex items-center gap-3">
									<span class="hidden h-2 w-36 overflow-hidden rounded-full bg-line-100 xl:block" aria-hidden="true"><span class="block h-full rounded-full <?= $tone ?>"
										style="width: <?= $out ? 0 : round(min(1, max($r['sisa'], 0.5) / $M::LOW_DAYS) * 100, 1) ?>%"></span></span>
									<span class="w-16 text-right font-semibold tabular <?= $urgent ? 'text-brand-pink-800' : 'text-ink-900' ?>" data-an-cell="sisa"><?= $out ? 'Habis'
										: angka($r['sisa']).' hari' ?></span></span></td>
								<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular"><span class="block font-semibold text-ink-900"><?= angka(max(0, $r['stok'])) ?> pcs</span>
									<span class="block text-xs text-ink-600"><?= $num($r['per_hari']) ?>/hari</span></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>
		<p class="border-t border-line-200 px-5 py-3 text-xs text-ink-600"><?php if ($low['cocok'] > count($low['rows'])): ?><span class="font-medium text-ink-900">dan
			<?= angka($low['cocok'] - count($low['rows'])) ?> lainnya</span> · <?php endif; ?>Keluar = barang keluar lewat LogBook BA · kecepatan dihitung dari
			<?= angka($hari) ?> hari terakhir</p>
	</section>

	<div class="grid min-w-0 gap-6">
		<section class="<?= UI_CARD ?> min-w-0" aria-labelledby="an-stock-store-title" data-an-stock-stores="<?= count($per_toko) ?>">
			<?= $head('an-stock-store-title', 'Per toko', angka(count($per_toko)).' toko dengan data stok · urut dari barang keluar') ?>
			<?php if ( ! $per_toko): ?>
				<?= empty_state('Belum ada stok', 'Tidak ada stok atau barang keluar di toko dalam saringan ini.', 'cube') ?>
			<?php else: ?>
				<div class="<?= UI_TABLE_WRAP ?>" tabindex="0" role="region" aria-label="Stok per toko">
					<table data-cards class="min-w-full divide-y divide-line-100 text-sm">
						<thead class="bg-paper">
							<tr>
								<th scope="col" data-card="title" class="<?= UI_TH ?>">Toko</th>
								<th scope="col" class="<?= UI_TH ?> text-right">Keluar</th>
								<th scope="col" class="<?= UI_TH ?> text-right">Habis</th>
								<th scope="col" class="<?= UI_TH ?> text-right">Hampir</th>
								<th scope="col" class="<?= UI_TH ?> text-right">Nilai stok</th>
							</tr>
						</thead>
						<tbody class="divide-y divide-line-100">
							<?php foreach ($per_toko as $r): ?>
								<tr data-an-stock-store="<?= $r['store_id'] ?>">
									<td class="<?= UI_TD ?> min-w-40"><span class="block font-medium text-ink-900"><?= html_escape($r['toko']) ?></span>
										<span class="block text-xs text-ink-600"><?= html_escape($r['kota']) ?> · <span data-an-cell="produk"><?= angka($r['produk']) ?></span> produk</span></td>
									<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700" data-an-cell="keluar"><?= angka($r['keluar']) ?> pcs</td>
									<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular <?= $r['habis'] ? 'font-semibold text-brand-pink-800' : 'text-ink-500' ?>" data-an-cell="habis"><?= angka($r['habis']) ?></td>
									<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular <?= $r['hampir'] ? 'font-semibold text-ink-900' : 'text-ink-500' ?>" data-an-cell="hampir"><?= angka($r['hampir']) ?></td>
									<td class="<?= UI_TD ?> whitespace-nowrap text-right font-semibold tabular text-ink-900" data-an-cell="nilai"><?= rupiah_singkat($r['nilai']) ?></td>
								</tr>
							<?php endforeach; ?>
							<tr class="bg-paper font-semibold text-ink-900" data-an-stock-total>   <!-- di tbody: tablet & HP jadi kartu -->
								<td class="<?= UI_TD ?>">Total</td>
								<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular"><?= angka(array_sum(array_column($per_toko, 'keluar'))) ?> pcs</td>
								<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular"><?= angka(array_sum(array_column($per_toko, 'habis'))) ?></td>
								<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular"><?= angka(array_sum(array_column($per_toko, 'hampir'))) ?></td>
								<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular" data-an-cell="nilai"><?= rupiah_singkat($value) ?></td>
							</tr>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		</section>

		<section class="<?= UI_CARD ?> min-w-0" aria-labelledby="an-idle-title" data-an-idle="<?= $diam['total'] ?>">
			<?= $head('an-idle-title', 'Stok tidak bergerak', 'stok (bukan tester) tanpa barang keluar '.$M::IDLE_DAYS.' hari terakhir',
				'<span class="text-2xl font-semibold tabular text-ink-900">'.angka($diam['total']).'</span>') ?>
			<?php if ( ! $diam['rows']): ?>
				<p class="px-5 py-4 text-sm text-ink-600">Semua stok di <?= angka(count($per_toko)) ?> toko bergerak dalam <?= $M::IDLE_DAYS ?> hari terakhir.</p>
			<?php endif; ?>
			<ul class="divide-y divide-line-100">
				<?php foreach ($diam['rows'] as $r): ?>
					<li class="flex items-center justify-between gap-3 px-5 py-3 text-sm" data-an-idle-item>
						<span class="min-w-0"><span class="block font-medium text-ink-900"><?= html_escape(nama_ringkas($r['nama'])) ?><?= $kind($r['jenis']) ?></span>
							<span class="block text-xs text-ink-600"><?= html_escape($r['toko']) ?> · <?= html_escape($r['kota']) ?></span></span>
						<span class="shrink-0 text-right text-xs tabular"><span class="block text-sm font-semibold text-ink-900"><?= angka($r['stok']) ?> pcs</span>
							<span class="text-ink-600"><?= (float) $r['nilai'] > 0 ? rupiah_singkat($r['nilai']).' · ' : '' ?><?= $r['terakhir'] ? 'keluar terakhir '.tanggal_indo($r['terakhir'], 'short').' '.substr($r['terakhir'], 0, 4) : 'belum pernah keluar' ?></span></span>
					</li>
				<?php endforeach; ?>
			</ul>
			<?php if ($diam['total'] > count($diam['rows'])): ?><p class="border-t border-line-200 px-5 py-3 text-sm text-ink-600">dan <?= angka($diam['total'] - count($diam['rows'])) ?> lainnya.</p><?php endif; ?>
		</section>

		<?php $this->load->view('analitik/_stok_permohonan', array('open' => $open)); ?>
	</div>
</div>
