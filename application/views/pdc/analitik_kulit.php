<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Tab Analitik › Profil kulit — progres kulit sebelum–sesudah per produk (Analitik_laporan::kulit, PR 8B; tanpa migrasi). Variabel:
 * $base (alamat tab ini), $query (periode tab lain), $board (Pdc_skin_progress_model::board: total, dengan, tanpa, products, tipis).
 */
$P     = 'Pdc_skin_progress_model';
$M     = Skin_analysis_model::METRICS;
$t     = $board['total'];
$dec   = function ($v) { return str_replace('.', ',', (string) $v); };
$label = function ($k) use ($M) { return $k ? preg_replace('/\s*\(.*\)$/', '', $M[$k]['label']) : '—'; };
?>

<?= page_header('Analitik', 'Perubahan kulit pelanggan di antara dua cek LineVu, dikaitkan dengan barang yang dibeli di kasir Primaderma Center di antaranya.') ?>

<?php $this->load->view('analitik/_tabs', array('tab' => 'kulit', 'query' => $query)); ?>

<p class="mb-5 rounded-md bg-brand-peach-50 px-4 py-3 text-sm text-brand-peach-800" data-pdc-sk-note>
	<strong class="font-semibold">Pengamatan, bukan uji klinis.</strong> Kondisi kulit dipengaruhi banyak hal (cuaca, kebiasaan, produk lain).
	Pakai sebagai bahan obrolan dengan pelanggan, bukan klaim. Membaik/memburuk menurut kondisi Baik/Normal/Buruk dari LineVu.</p>

<section class="mb-6 grid grid-cols-2 gap-4 xl:grid-cols-4" aria-label="Ringkasan progres kulit">
	<?= stat_tile('Pasangan cek', angka($t['pasangan']), array('attr' => 'data-pdc-sk-kpi="pasangan"',
		'sub' => array('dari '.angka($t['pelanggan']).' pelanggan', 'dua cek berjarak ≥ '.$P::MIN_GAP.' hari'))) ?>
	<?= stat_tile('Membaik per pasangan', $dec($t['membaik']), array('attr' => 'data-pdc-sk-kpi="membaik"', 'unit' => 'metrik',
		'sub' => array('memburuk '.$dec($t['memburuk']).' metrik', 'dari '.count($M).' metrik LineVu'))) ?>
	<?= stat_tile('Belanja di antara cek', $board['dengan']['pasangan'] ? $board['dengan']['bersih'].'%' : '—', array('attr' => 'data-pdc-sk-kpi="dengan"',
		'sub' => array('pasangan lebih banyak membaik', 'tanpa belanja: <span data-pdc-sk-without>'.($board['tanpa']['pasangan'] ? $board['tanpa']['bersih'].'%' : '—')
			.'</span> dari '.angka($board['tanpa']['pasangan'])))) ?>
	<?= stat_tile('Produk dengan data cukup', angka(count($board['products'])), array('attr' => 'data-pdc-sk-kpi="produk"',
		'sub' => array('≥ '.$P::MIN_PAIRS.' pasangan', $board['tipis'] ? '+ '.angka($board['tipis']).' produk belum cukup data' : ''))) ?>
</section>

<section class="<?= UI_CARD ?>" aria-labelledby="pdc-sk-list-title" data-pdc-sk-products>
	<div class="border-b border-line-200 px-5 py-4">
		<h2 id="pdc-sk-list-title" class="text-base font-semibold text-ink-900">Per produk yang dibeli di antara dua cek</h2>
		<p class="text-sm text-ink-600">Satu pasangan bisa masuk ke beberapa produk bila pelanggan membeli lebih dari satu barang.</p>
	</div>
	<?php if ( ! $t['pasangan']): ?>
		<?= empty_state('Belum ada pasangan cek kulit', 'Butuh pelanggan dengan dua cek LineVu di Primaderma Center yang berjarak ≥ '.$P::MIN_GAP.' hari.', 'sparkles') ?>
	<?php elseif ( ! $board['products']): ?>
		<?= empty_state('Belum ada produk dengan data cukup', 'Produk baru dihitung bila dibeli di antara dua cek oleh ≥ '.$P::MIN_PAIRS.' pasangan cek.', 'cube') ?>
	<?php else: ?>
		<div class="<?= UI_TABLE_WRAP ?>">
			<table data-cards class="min-w-full divide-y divide-line-100 text-sm">
				<thead class="bg-paper">
					<tr>
						<th scope="col" data-card="title" class="<?= UI_TH ?>">Produk</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Pasangan</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Membaik</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Memburuk</th>
						<th scope="col" class="<?= UI_TH ?>">Lebih banyak membaik</th>
						<th scope="col" class="<?= UI_TH ?>">Paling sering membaik</th>
					</tr>
				</thead>
				<tbody class="divide-y divide-line-100">
					<?php foreach ($board['products'] as $p): ?>
						<tr class="hover:bg-paper" data-pdc-sk-product="<?= html_escape($p['kunci']) ?>">
							<td class="<?= UI_TD ?> min-w-[14rem]"><a href="<?= site_url($base).'?'.http_build_query($query + array('b' => $p['kunci'])) ?>"
								class="font-medium text-ink-900 hover:text-accent-strong"><?= html_escape(nama_ringkas($p['nama'])) ?></a></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700"><?= angka($p['pasangan']) ?>
								<span class="block text-xs text-ink-500"><?= angka($p['pelanggan']) ?> pelanggan</span></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right font-semibold tabular text-brand-mint-800" data-pdc-sk-better><?= $dec($p['membaik']) ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700" data-pdc-sk-worse><?= $dec($p['memburuk']) ?></td>
							<td class="<?= UI_TD ?> min-w-[10rem]">
								<div class="flex items-center gap-2">
									<div class="h-2 flex-1 rounded-full bg-line-100" aria-hidden="true"><div class="h-2 rounded-full bg-brand-mint-600" style="width: <?= $p['bersih'] ?>%"></div></div>
									<span class="w-10 text-right tabular text-ink-900" data-pdc-sk-net><?= $p['bersih'] ?>%</span>
								</div>
							</td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-ink-700"><?= html_escape($label($p['teratas'])) ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php endif; ?>
	<p class="border-t border-line-200 px-5 py-3 text-xs text-ink-600">
		<em>Pasangan</em> = dua cek LineVu berurutan satu pelanggan di Primaderma Center, berjarak ≥ <?= $P::MIN_GAP ?> hari (cek yang lebih dekat dilewati).
		<em>Membaik / memburuk</em> = rata-rata jumlah metrik per pasangan yang kondisinya naik / turun (Sebum tidak dinilai baik-buruk).
		<em>Lebih banyak membaik</em> = persen pasangan yang metrik membaiknya lebih banyak dari yang memburuk. Barang = dibeli setelah cek pertama sampai hari cek kedua.
	</p>
</section>
