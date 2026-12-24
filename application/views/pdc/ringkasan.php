<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Ringkasan mingguan Primaderma Center (Pdc_ringkasan, Analitik tahap H). Variabel: Pdc_weekly_summary_model::build — $week (dari,
 * sampai, prev_dari, prev_sampai), $sales & $prev (Pdc_sales_model::totals), $movers (naik, turun), $followup, $drift (total, rows),
 * $skin; $current (Senin minggu berjalan), $serve (pdc.serve: tautan Tugas Hari Ini & Follow up).
 */
$W      = 'Pdc_weekly_summary_model';
$url    = function ($monday) { return site_url('pdc/ringkasan').'?minggu='.$monday; };
$range  = rentang_tanggal($week['dari'], $week['sampai']);
$prev_r = rentang_tanggal($week['prev_dari'], $week['prev_sampai']);
$live   = $week['dari'] === $current;
$next   = $W::add_days($week['dari'], 7);
$back   = $W::add_days($week['dari'], -7);
$vs     = function ($now, $before) { return trend_persen($now, $before, 'panah').' <span class="text-ink-500">vs minggu sebelumnya</span>'; };
$avg    = function ($t) { return $t['transaksi'] ? $t['omzet'] / $t['transaksi'] : 0; };
$period = array('periode' => 'pilih', 'dari' => $week['dari'], 'sampai' => $week['sampai']);
$h2     = 'text-base font-semibold text-ink-900';
$nav    = 'inline-flex min-h-11 min-w-11 items-center justify-center rounded-md border border-line-300 bg-white text-ink-700 transition-colors hover:border-accent hover:text-accent-strong mouse:lg:min-h-10 mouse:lg:min-w-10';
?>

<?= page_header('Ringkasan mingguan', 'Kabar Primaderma Center dalam satu minggu (Senin–Minggu), dibanding minggu sebelumnya.') ?>

<form method="get" action="<?= site_url('pdc/ringkasan') ?>" class="<?= UI_CARD ?> mb-6 flex flex-wrap items-end justify-between gap-4 p-4 sm:p-5" data-pdc-week-form>
	<div class="flex items-center gap-2">
		<a href="<?= $url($back) ?>" class="<?= $nav ?>" aria-label="Minggu sebelumnya" data-pdc-week-prev><?= icon('chevron-left', 'h-5 w-5') ?></a>
		<div class="min-w-[11rem] px-1 text-center">
			<p class="text-lg font-semibold tabular text-ink-900" data-pdc-week-range><?= $range ?></p>
			<p class="text-xs text-ink-600"><?= $live ? 'Minggu berjalan' : 'vs '.$prev_r ?></p>
		</div>
		<?php if ($live): ?>
			<span class="<?= $nav ?> cursor-not-allowed opacity-40" aria-hidden="true"><?= icon('chevron-right', 'h-5 w-5') ?></span>
		<?php else: ?>
			<a href="<?= $url($next) ?>" class="<?= $nav ?>" aria-label="Minggu berikutnya" data-pdc-week-next><?= icon('chevron-right', 'h-5 w-5') ?></a>
		<?php endif; ?>
	</div>
	<div class="flex flex-wrap items-end gap-2">
		<div>
			<label for="pdc-week" class="<?= UI_LABEL ?>">Pilih tanggal</label>
			<input type="date" id="pdc-week" name="minggu" value="<?= $week['dari'] ?>" max="<?= date('Y-m-d') ?>" class="<?= UI_INPUT ?> w-44">
		</div>
		<button type="submit" class="<?= UI_BTN ?>">Tampilkan</button>
	</div>
</form>

<?php if ($live): ?>
	<p class="mb-6 rounded-md bg-brand-peach-50 px-4 py-3 text-sm text-brand-peach-800" role="status" data-pdc-week-live>
		<strong class="font-semibold">Minggu ini belum selesai.</strong> Angka dihitung sampai hari ini, sedangkan pembandingnya satu minggu penuh.</p>
<?php endif; ?>

<section class="mb-6 grid grid-cols-2 gap-4 xl:grid-cols-4" aria-label="Angka utama minggu tersebut">
	<?= stat_tile('Omzet', rupiah($sales['omzet']), array('attr' => 'data-pdc-week-kpi="omzet"',
		'sub' => array($vs($sales['omzet'], $prev['omzet']), 'rata-rata '.rupiah((int) round($avg($sales))).' / transaksi'))) ?>
	<?= stat_tile('Transaksi', angka($sales['transaksi']), array('attr' => 'data-pdc-week-kpi="transaksi"',
		'sub' => array($vs($sales['transaksi'], $prev['transaksi']), angka($sales['umum']).' pembeli umum (tanpa nomor)'))) ?>
	<?= stat_tile('Pelanggan berbelanja', angka($sales['customer']), array('attr' => 'data-pdc-week-kpi="pelanggan"',
		'sub' => array('<span data-pdc-week-new>'.angka($sales['baru']).' baru</span> · <span data-pdc-week-back>'
			.angka($sales['customer'] - $sales['baru']).' kembali</span>', 'minggu sebelumnya '.angka($prev['customer'])))) ?>
	<?= stat_tile('Cek kulit LineVu', angka($skin['pemeriksaan']), array('attr' => 'data-pdc-week-kpi="kulit"',
		'sub' => array(angka($skin['pelanggan']).' pelanggan'))) ?>
</section>

<div class="mb-6 grid grid-cols-1 gap-6 lg:grid-cols-2">
	<?php foreach (array('naik' => array('Barang yang naik', 'trend-up', 'text-brand-mint-800'), 'turun' => array('Barang yang turun', 'trend-down', 'text-brand-pink-800')) as $dir => $m): ?>
	<section class="<?= UI_CARD ?>" aria-labelledby="pdc-week-<?= $dir ?>" data-pdc-week-movers="<?= $dir ?>">
		<div class="border-b border-line-200 px-5 py-4">
			<h2 id="pdc-week-<?= $dir ?>" class="<?= $h2 ?>"><?= $m[0] ?></h2>
			<p class="text-sm text-ink-600">Nominal terjual dibanding minggu sebelumnya.</p>
		</div>
		<?php if ( ! $movers[$dir]): ?>
			<p class="px-5 py-6 text-sm text-ink-600" data-pdc-week-movers-empty>Tidak ada barang yang <?= $dir ?>.</p>
		<?php else: ?>
		<ul class="divide-y divide-line-100">
			<?php foreach ($movers[$dir] as $r): ?>
				<li class="flex items-center justify-between gap-4 px-5 py-3 text-sm" data-pdc-week-item="<?= html_escape($r['k']) ?>">
					<div class="min-w-0">
						<a href="<?= site_url('pdc/analitik/barang').'?'.http_build_query($period + array('b' => $r['k'])) ?>"
							class="font-medium text-ink-900 hover:text-accent-strong"><?= html_escape(nama_ringkas($r['nama'])) ?></a>
						<p class="text-ink-600"><?= rupiah_singkat($r['nilai_lalu']) ?> → <?= rupiah_singkat($r['nilai']) ?>
							· <?= angka($r['qty']) ?> pcs</p>
					</div>
					<span class="inline-flex shrink-0 items-center gap-1 font-semibold tabular <?= $m[2] ?>" data-pdc-week-delta>
						<?= icon($m[1], 'h-4 w-4') ?><?= ($r['selisih'] > 0 ? '+' : '−').rupiah_singkat(abs($r['selisih'])) ?></span>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php endif; ?>
	</section>
	<?php endforeach; ?>
</div>

<div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
	<section class="<?= UI_CARD ?> p-5" aria-labelledby="pdc-week-fu" data-pdc-week-followup>
		<div class="flex flex-wrap items-start justify-between gap-2">
			<div>
				<h2 id="pdc-week-fu" class="<?= $h2 ?>">Follow up WhatsApp</h2>
				<p class="text-sm text-ink-600">Pesan yang ditandai terkirim pada minggu tersebut.</p>
			</div>
			<?php if ($serve): ?><a href="<?= site_url('pdc/follow-up') ?>" class="<?= UI_LINK ?>">Buka Follow up</a><?php endif; ?>
		</div>
		<dl class="mt-4 grid grid-cols-2 gap-px overflow-hidden rounded-lg border border-line-200 bg-line-200">
			<?php foreach (array(
				'terkirim' => array('Terkirim', angka($followup['terkirim']), ''),
				'dibalas'  => array('Dibalas', angka($followup['dibalas']), $followup['balas'] !== NULL ? $followup['balas'].'%' : ''),
				'membeli'  => array('Membeli', angka($followup['membeli']), $followup['beli'] !== NULL ? $followup['beli'].'%' : ''),
				'omzet'    => array('Omzet tertaut', rupiah_singkat($followup['omzet']), ''),
			) as $k => $f): ?>
				<div class="bg-white px-4 py-3" data-pdc-week-fu="<?= $k ?>">
					<dt class="text-xs text-ink-600"><?= $f[0] ?></dt>
					<dd class="mt-0.5 text-lg font-semibold tabular text-ink-900"><?= $f[1] ?><?php if ($f[2] !== ''): ?>
						<span class="text-xs font-normal text-ink-600"><?= $f[2] ?></span><?php endif; ?></dd>
				</div>
			<?php endforeach; ?>
		</dl>
		<p class="mt-3 text-xs text-ink-600">Persen dari pesan terkirim. Membeli & omzet = belanja tercatat setelah pesan dikirim.</p>
	</section>

	<section class="<?= UI_CARD ?>" aria-labelledby="pdc-week-drift" data-pdc-week-drift>
		<div class="flex flex-wrap items-start justify-between gap-2 border-b border-line-200 px-5 py-4">
			<div>
				<h2 id="pdc-week-drift" class="<?= $h2 ?>">Mulai menjauh <span class="font-normal tabular text-ink-600" data-pdc-week-drift-total>(<?= angka($drift['total']) ?>)</span></h2>
				<p class="text-sm text-ink-600">Genap <?= Rfm_segment::ACTIVE_DAYS + 1 ?> hari tanpa belanja pada minggu tersebut dan belum kembali.</p>
			</div>
			<?php if ($serve && $drift['total']): ?><a href="<?= site_url('pdc/tugas?bagian=perhatian') ?>" class="<?= UI_LINK ?>">Ajak kembali</a><?php endif; ?>
		</div>
		<?php if ( ! $drift['rows']): ?>
			<p class="px-5 py-6 text-sm text-ink-600">Tidak ada pelanggan yang mulai menjauh pada minggu tersebut.</p>
		<?php else: ?>
		<ul class="divide-y divide-line-100">
			<?php foreach ($drift['rows'] as $r): ?>
				<li class="flex items-center justify-between gap-4 px-5 py-3 text-sm" data-pdc-week-drift-row="<?= (int) $r['id'] ?>">
					<div class="min-w-0">
						<a href="<?= site_url('customer/lihat/'.$r['id']) ?>" class="font-medium text-ink-900 hover:text-accent-strong"><?= html_escape($r['nama_customer']) ?></a>
						<p class="text-ink-600">Terakhir belanja <?= tanggal_indo($r['terakhir'], 'short').' '.substr($r['terakhir'], 0, 4) ?></p>
					</div>
					<span class="shrink-0 text-right tabular text-ink-700"><?= rupiah_singkat($r['belanja']) ?>
						<span class="block text-xs text-ink-500">seumur hidup</span></span>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php if ($drift['total'] > count($drift['rows'])): ?>
			<p class="border-t border-line-200 px-5 py-3 text-xs text-ink-600">+ <?= angka($drift['total'] - count($drift['rows'])) ?> pelanggan lain (urut belanja terbesar).</p>
		<?php endif; ?>
		<?php endif; ?>
	</section>
</div>
