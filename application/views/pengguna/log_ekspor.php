<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Log Ekspor (Pengguna::log_ekspor, migrasi 044). Variabel: $rows (Export_log_model::recent), $total, $page_no, $pages
 */
$fmt = function ($dt) { return tanggal_indo(substr($dt, 0, 10), 'short').' '.substr($dt, 0, 4).' · '.substr($dt, 11, 5); };
$filter_text = function ($json) {
	$f = $json !== '' ? json_decode($json, TRUE) : array();
	return $f ? implode(' · ', array_map(function ($k, $v) { return $k.': '.(is_array($v) ? implode(',', $v) : $v); }, array_keys($f), $f)) : 'tanpa filter';
};
?>

<?= page_header('Log Ekspor', 'Setiap unduhan Excel tercatat: siapa, data apa, filternya, dan jumlah baris.') ?>

<section class="<?= UI_CARD ?>">
	<?php if ( ! $rows): ?>
		<?= empty_state('Belum ada ekspor', 'Unduhan Excel dari menu mana pun akan tercatat di sini.', 'download') ?>
	<?php else: ?>
	<div class="<?= UI_TABLE_WRAP ?>">
		<table data-cards class="min-w-full text-sm">
			<thead class="bg-paper">
				<tr class="border-b border-line-200">
					<th scope="col" class="<?= UI_TH ?>">Waktu</th>
					<th scope="col" data-card="title" class="<?= UI_TH ?>">Pengguna</th>
					<th scope="col" class="<?= UI_TH ?>">Data</th>
					<th scope="col" data-card="more" class="<?= UI_TH ?>">Filter</th>
					<th scope="col" class="<?= UI_TH ?> text-right">Baris</th>
					<th scope="col" data-card="more" class="<?= UI_TH ?>">IP</th>
				</tr>
			</thead>
			<tbody class="divide-y divide-line-100">
				<?php foreach ($rows as $e): ?>
					<tr data-export-log>
						<td class="<?= UI_TD ?> whitespace-nowrap tabular text-ink-700"><?= $fmt($e['dibuat_pada']) ?></td>
						<td class="<?= UI_TD ?>"><span class="font-medium text-ink-900"><?= html_escape($e['nama_lengkap'] ?: 'Akun terhapus') ?></span>
							<?php if ($e['nama_role']): ?><span class="block text-xs text-ink-600"><?= html_escape($e['nama_role']) ?></span><?php endif; ?></td>
						<td class="<?= UI_TD ?>"><?= html_escape($e['judul']) ?>
							<?php if ($e['ditolak']): ?><span class="ml-1 rounded bg-brand-peach-50 px-1.5 py-px text-xs font-medium text-brand-peach-800">ditolak · terlalu besar</span><?php endif; ?></td>
						<td class="<?= UI_TD ?> max-w-xs text-xs text-ink-600"><span class="line-clamp-2 break-all" title="<?= html_escape($e['filter']) ?>"><?= html_escape($filter_text($e['filter'])) ?></span></td>
						<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-900"><?= number_format((int) $e['baris'], 0, ',', '.') ?></td>
						<td class="<?= UI_TD ?> whitespace-nowrap font-mono text-xs text-ink-600"><?= html_escape($e['ip']) ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php $this->load->view('partials/pagination', array('page_no' => $page_no, 'pages' => $pages, 'total' => $total, 'per_page' => Export_log_model::PER_PAGE, 'base' => 'pengguna/log_ekspor')); ?>
	<?php endif; ?>
</section>
