<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Detail progres kulit satu produk (Analitik_laporan::kulit ?b=<kunci>, PR 8B). Variabel: $query, $board (semua pasangan — pembanding),
 * $key, $name, $mine (pasangan yang membeli barang ini, terbaru dulu), $detail (Pdc_skin_progress_model::stats($mine)).
 */
$P     = 'Pdc_skin_progress_model';
$M     = Skin_analysis_model::METRICS;
$all   = $board['total'];
$dec   = function ($v) { return str_replace('.', ',', (string) $v); };
$day   = function ($d) { return tanggal_indo($d, 'short').' '.substr($d, 0, 4); };
$tone  = array('membaik' => 'bg-brand-mint-600', 'tetap' => 'bg-line-300', 'memburuk' => 'bg-brand-pink-500', 'berubah' => 'bg-brand-peach-300');
$thin  = $detail['pasangan'] < $P::MIN_PAIRS;
?>

<?= page_header($name, angka($detail['pasangan']).' pasangan cek dari '.angka($detail['pelanggan']).' pelanggan yang membeli barang ini di antara dua cek kulit LineVu.') ?>

<?php if ($thin): ?>
	<p class="mb-5 rounded-md bg-brand-peach-50 px-4 py-3 text-sm text-brand-peach-800" data-pdc-sk-thin>Baru <?= angka($detail['pasangan']) ?> pasangan —
		belum cukup untuk menarik kesimpulan (minimal <?= $P::MIN_PAIRS ?>). Lihat per pelanggan di bawah.</p>
<?php endif; ?>

<section class="mb-6 grid grid-cols-2 gap-4 xl:grid-cols-3" aria-label="Ringkasan produk">
	<?= stat_tile('Membaik per pasangan', $dec($detail['membaik']), array('attr' => 'data-pdc-sk-kpi="membaik"', 'unit' => 'metrik',
		'sub' => array('semua pasangan: '.$dec($all['membaik']).' metrik'))) ?>
	<?= stat_tile('Memburuk per pasangan', $dec($detail['memburuk']), array('attr' => 'data-pdc-sk-kpi="memburuk"', 'unit' => 'metrik',
		'sub' => array('semua pasangan: '.$dec($all['memburuk']).' metrik'))) ?>
	<?= stat_tile('Lebih banyak membaik', $detail['bersih'].'%', array('attr' => 'data-pdc-sk-kpi="bersih"', 'class' => 'col-span-2 xl:col-span-1',
		'sub' => array('dari pasangan cek', 'semua pasangan: '.$all['bersih'].'%'))) ?>
</section>

<div class="grid gap-6 lg:grid-cols-5">
	<section class="<?= UI_CARD ?> p-5 lg:col-span-2 lg:self-start" aria-labelledby="pdc-sk-metric-title" data-pdc-sk-metrics>
		<h2 id="pdc-sk-metric-title" class="text-base font-semibold text-ink-900">Per metrik</h2>
		<p class="text-sm text-ink-600">Berapa pasangan yang kondisinya membaik, tetap, atau memburuk.</p>
		<ul class="mt-4 space-y-3">
			<?php foreach ($detail['metrik'] as $k => $c): $n = array_sum($c); if ( ! $n) continue; ?>
				<li data-pdc-sk-metric="<?= $k ?>">
					<div class="flex items-baseline justify-between gap-3 text-sm">
						<span class="font-medium text-ink-900"><?= html_escape($M[$k]['label']) ?></span>
						<span class="whitespace-nowrap text-xs tabular text-ink-600">
							<?php if ($M[$k]['skala'] === 'status'): ?><span class="font-semibold text-brand-mint-800"><?= $c['membaik'] ?> membaik</span> · <?= $c['tetap'] ?> tetap · <?= $c['memburuk'] ?> memburuk
							<?php else: ?><?= $c['berubah'] ?> berubah · <?= $c['tetap'] ?> tetap<?php endif; ?></span>
					</div>
					<div class="mt-1.5 flex h-2 overflow-hidden rounded-full bg-line-100" aria-hidden="true">
						<?php foreach ($tone as $v => $bg): if ( ! $c[$v]) continue; ?><div class="<?= $bg ?>" style="width: <?= round($c[$v] / $n * 100, 1) ?>%"></div><?php endforeach; ?>
					</div>
				</li>
			<?php endforeach; ?>
		</ul>
	</section>

	<section class="<?= UI_CARD ?> lg:col-span-3" aria-labelledby="pdc-sk-pairs-title" data-pdc-sk-pairs>
		<h2 id="pdc-sk-pairs-title" class="border-b border-line-200 px-5 py-4 text-base font-semibold text-ink-900">Pelanggan</h2>
		<ul class="divide-y divide-line-100">
			<?php foreach ($mine as $p): $j = $p['hasil']['jumlah']; ?>
				<li class="flex flex-wrap items-center justify-between gap-3 px-5 py-3 text-sm" data-pdc-sk-pair="<?= (int) $p['customer_id'] ?>">
					<span class="min-w-0">
						<span class="block truncate font-medium text-ink-900"><?= html_escape($p['nama_customer']) ?></span>
						<span class="text-xs text-ink-600"><?= $day($p['sebelum']['tanggal_pemeriksaan']) ?> → <?= $day($p['sesudah']['tanggal_pemeriksaan']) ?>
							· <?= angka((strtotime($p['sesudah']['tanggal_pemeriksaan']) - strtotime($p['sebelum']['tanggal_pemeriksaan'])) / 86400) ?> hari</span>
					</span>
					<span class="flex shrink-0 items-center gap-3">
						<span class="text-right text-xs tabular"><span class="font-semibold text-brand-mint-800" data-pdc-sk-pair-better><?= $j['membaik'] ?> membaik</span>
							<span class="block text-ink-600"><?= $j['memburuk'] ?> memburuk · <?= $j['tetap'] ?> tetap</span></span>
						<a href="<?= site_url('customer/lihat/'.$p['customer_id']).'?'.http_build_query(array('tab' => 'analisis', 'sebelum' => $p['sebelum']['id'],
							'sesudah' => $p['sesudah']['id'])) ?>#skin-compare-card" class="<?= UI_BTN ?>" data-pdc-sk-compare><?= icon('eye', 'h-4 w-4') ?> Bandingkan</a>
					</span>
				</li>
			<?php endforeach; ?>
		</ul>
	</section>
</div>
