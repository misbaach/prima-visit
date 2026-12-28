<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Topik edukasi → pembelian di tab Toko & tim (dulu bagian Produktivitas BA, tahap E; revisi UI 28 Des 2026). Per topik: kunjungan
 * (batang), titik persen yang membeli terhadap garis rata-rata semua kunjungan (hijau di atas, merah di bawah, abu-abu bila data
 * sedikit), selisih poin, nilai per kunjungan. Urut Kunjungan | Yang membeli (?topik=beli); topik 1 kunjungan dilipat (data-show-rows).
 * Variabel: $topik (Retail_ba_analytics_model::topic_rows), $topic_sort, $topic_q (periode + saringan + urut toko untuk tautan urut).
 */
$few  = Retail_ba_analytics_model::FEW;
$all  = $topik['semua'];
$rows = $topik['rows'];
if ($topic_sort === 'beli') usort($rows, function ($a, $b) { return $b['konversi'] <=> $a['konversi'] ?: $b['n'] <=> $a['n']; });
$most  = max(1, max(array_merge(array(0), array_column($rows, 'n'))));
$fold  = count(array_filter($rows, function ($r) { return $r['n'] > 1; })) ? count(array_filter($rows, function ($r) { return $r['n'] === 1; })) : 0;
$avg   = (int) $all['konversi'];
$sorts = array('' => 'Kunjungan', 'beli' => 'Yang membeli');
?>
<section class="<?= UI_CARD ?> mb-6" aria-labelledby="an-topic-title" data-an-topics="<?= $topik['jumlah'] ?>">
	<div class="flex flex-wrap items-center justify-between gap-3 border-b border-line-200 px-5 py-4">
		<div class="min-w-0">
			<h2 id="an-topic-title" class="text-base font-semibold text-ink-900">Topik edukasi → pembelian</h2>
			<p class="text-sm text-ink-600">Topik yang dibahas BA dan berapa yang akhirnya membeli<?= $all['konversi'] === NULL ? '' : ' · rata-rata semua kunjungan <b class="font-semibold text-ink-900">'
				.$all['konversi'].'% membeli</b>, <b class="font-semibold text-ink-900">'.rupiah_singkat($all['per_kunjungan']).'</b> per kunjungan' ?></p>
		</div>
		<?php if (count($rows) > 1): ?>
			<div class="flex items-center gap-2 text-sm text-ink-600">Urutkan
				<nav class="<?= UI_TABS ?>" aria-label="Urutkan topik" data-an-topic-sort="<?= $topic_sort ?: 'n' ?>">
					<?php foreach ($sorts as $k => $label): $on = $topic_sort === $k; ?>
						<a href="<?= site_url($base).'?'.http_build_query($topic_q + ($k === '' ? array() : array('topik' => $k))) ?>"
							class="<?= $on ? UI_TAB_ACTIVE : UI_TAB ?>" <?= $on ? 'aria-current="true"' : '' ?>><?= $label ?></a>
					<?php endforeach; ?>
				</nav>
			</div>
		<?php endif; ?>
	</div>
	<?php if ( ! $rows): ?>
		<?= empty_state('Belum ada topik edukasi', 'Tidak ada LogBook bertopik edukasi di periode & saringan ini.', 'book') ?>
	<?php else: ?>
		<div class="<?= UI_TABLE_WRAP ?>" tabindex="0" role="region" aria-label="Topik edukasi">
			<table data-cards class="min-w-full divide-y divide-line-100 text-sm">
				<thead class="bg-paper">
					<tr>
						<th scope="col" data-card="title" class="<?= UI_TH ?>">Topik</th>
						<th scope="col" class="<?= UI_TH ?>">Kunjungan</th>
						<th scope="col" class="<?= UI_TH ?> hidden xl:table-cell">Yang membeli <span class="font-normal normal-case">(garis = rata-rata <?= $avg ?>%)</span></th>
						<th scope="col" class="<?= UI_TH ?> text-right">Membeli</th>
						<th scope="col" class="<?= UI_TH ?> text-right">vs rata-rata</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Nilai / kunjungan</th>
					</tr>
				</thead>
				<tbody class="divide-y divide-line-100">
					<?php foreach ($rows as $r): $small = $r['n'] < $few; $hide = $fold && $r['n'] === 1; $d = (int) $r['selisih'];
						$dot = $small ? 'bg-line-500' : ($d > 0 ? 'bg-brand-mint-700' : ($d < 0 ? 'bg-accent' : 'bg-ink-500')); ?>
						<tr class="<?= $hide ? 'hidden' : '' ?>" <?= $hide ? 'data-row-extra' : '' ?> data-an-topic="<?= html_escape(mb_strtolower($r['label'])) ?>">
							<td class="<?= UI_TD ?> min-w-56 font-medium text-ink-900"><?= html_escape($r['label']) ?>
								<?php if ($small): ?><span class="ml-1 rounded bg-line-100 px-1.5 py-0.5 text-xs font-medium text-ink-600" data-an-few>data sedikit</span><?php endif; ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap tabular"><span class="flex items-center gap-2"><span class="w-8 text-right font-semibold text-ink-900"
								data-an-cell="n"><?= angka($r['n']) ?></span><span class="hidden h-2 w-28 overflow-hidden rounded-full bg-line-100 xl:block" aria-hidden="true">
								<span class="block h-full rounded-full bg-ink-500" style="width: <?= round($r['n'] * 100 / $most, 1) ?>%"></span></span></span></td>
							<td class="<?= UI_TD ?> hidden min-w-48 xl:table-cell" aria-hidden="true"><span class="relative block h-4">
								<span class="absolute inset-x-0 top-1/2 h-px bg-line-200"></span>
								<span class="absolute top-0 h-4 w-0.5 bg-ink-700" style="left: <?= $avg ?>%"></span>
								<span class="absolute top-1/2 h-3 w-3 -translate-x-1/2 -translate-y-1/2 rounded-full <?= $dot ?>" style="left: <?= (int) $r['konversi'] ?>%"></span></span></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right font-semibold tabular text-ink-900" data-an-cell="konversi"><?= $r['konversi'] === NULL ? '—' : $r['konversi'].'%' ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right text-xs font-semibold tabular <?= $small ? 'text-ink-500' : ($d > 0 ? 'text-brand-mint-800' : ($d < 0 ? 'text-brand-pink-800' : 'text-ink-600')) ?>"
								data-an-cell="selisih"><?= $r['selisih'] === NULL ? '—' : ($d === 0 ? 'sama' : '<span aria-hidden="true">'.($d > 0 ? '▲' : '▼').'</span> '
								.($d > 0 ? '+' : '−').abs($d).' poin') ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700" data-an-cell="per_kunjungan"><?= rupiah_singkat($r['per_kunjungan']) ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 border-t border-line-200 px-5 py-3 text-xs text-ink-600">
			<?php if ($fold): ?><button type="button" class="<?= UI_LINK ?> text-sm" data-show-rows data-an-topic-show>Tampilkan <?= angka($fold) ?> topik
				dengan 1 kunjungan</button><?php endif; ?>
			<p class="ml-auto"><?= angka($topik['jumlah']) ?> topik<?= $topik['jumlah'] > count($rows) ? ' (ditampilkan '.count($rows).' teratas)' : '' ?>
				<?= $topik['tanpa'] ? '· '.angka($topik['tanpa']).' kunjungan tanpa topik' : '' ?> · satu kunjungan bisa membahas beberapa topik</p>
		</div>
	<?php endif; ?>
</section>
