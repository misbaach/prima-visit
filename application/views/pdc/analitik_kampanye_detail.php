<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Detail satu kampanye follow up (Pdc_analitik_kampanye::lihat, migrasi 100). Variabel: $c (kampanye + angka — campaign()),
 * $senders (per pengirim), $status ('' = semua), $rows (follow up satu halaman), $page_no, $pages, $per_page, $total_rows.
 */
$rate  = function ($v) { return $v === NULL ? '—' : $v.'%'; };
$width = function ($n) use ($c) { return $c['total'] ? max($n ? 2 : 0, (int) round($n / $c['total'] * 100)) : 0; };
$steps = array(
	array('Follow up dibuat', $c['total'], '', 'bg-line-300'),
	array('Terkirim', $c['terkirim'], $c['belum'] ? angka($c['belum']).' belum dikirim' : 'semua sudah dikirim', 'bg-brand-pink-200'),
	array('Dibalas', $c['dibalas'], $rate($c['balas']).' dari terkirim', 'bg-brand-pink-400'),
	array('Membeli', $c['membeli'], $rate($c['beli']).' dari terkirim · '.rupiah($c['omzet']), 'bg-accent'),
);
$tabs  = array('' => 'Semua') + Pdc_followup_model::LABELS;
$url   = function ($s) use ($c) { return site_url('pdc/analitik/kampanye/'.$c['id']).($s === '' ? '' : '?'.http_build_query(array('status' => $s))); };
$sub   = 'Dibuat '.tanggal_indo($c['dibuat_pada'], 'short').' '.date('Y H.i', strtotime($c['dibuat_pada'])).' · template '
	.($c['template'] ?: 'terhapus').' · rencana kirim '.tanggal_indo($c['tanggal_rencana'], 'short').($c['pemilik_nama'] ? ' · milik '.$c['pemilik_nama'] : '');
$origin = $c['tautan'] !== '' ? '<a href="'.site_url($c['tautan']).'" class="'.UI_BTN.'" data-pdc-kp-origin>'.icon('filter', 'h-4 w-4').' Buka filter asal</a>' : '';
?>

<?= page_header($c['nama'], $sub, $origin) ?>

<div class="mb-5 flex flex-wrap items-center gap-2 text-sm" data-pdc-kp-filter>
	<span class="text-ink-600">Filter:</span>
	<span class="rounded-full border border-accent/30 bg-accent-soft px-3 py-1 font-medium text-accent-strong"><?= html_escape($c['filter'] ?: 'Semua pembeli') ?></span>
	<?php if ($c['periode_dari']): ?>
		<span class="text-ink-600">· transaksi <?= rentang_tanggal($c['periode_dari'], $c['periode_sampai']) ?></span>
	<?php endif; ?>
</div>

<div class="mb-6 grid gap-6 lg:grid-cols-5">
	<section class="<?= UI_CARD ?> p-5 lg:col-span-3" aria-labelledby="pdc-kp-funnel-title" data-pdc-kp-funnel>
		<h2 id="pdc-kp-funnel-title" class="text-base font-semibold text-ink-900">Dari kirim sampai membeli</h2>
		<ol class="mt-4 space-y-4">
			<?php foreach ($steps as $i => $s): ?>
				<li data-pdc-kp-step="<?= $i ?>">
					<div class="flex items-baseline justify-between gap-3 text-sm">
						<span class="font-medium text-ink-900"><?= $s[0] ?></span>
						<span class="text-right"><span class="text-lg font-semibold tabular text-ink-900" data-pdc-kp-step-n><?= angka($s[1]) ?></span>
							<?php if ($s[2] !== ''): ?><span class="ml-1 text-xs text-ink-600"><?= html_escape($s[2]) ?></span><?php endif; ?></span>
					</div>
					<div class="mt-1.5 h-2.5 rounded-full bg-line-100" aria-hidden="true">
						<div class="h-2.5 rounded-full <?= $s[3] ?>" style="width: <?= $width($s[1]) ?>%"></div>
					</div>
				</li>
			<?php endforeach; ?>
		</ol>
		<?php if ($c['batal']): ?><p class="mt-4 text-xs text-ink-600"><?= angka($c['batal']) ?> follow up dibatalkan.</p><?php endif; ?>
	</section>

	<section class="<?= UI_CARD ?> lg:col-span-2 lg:self-start" aria-labelledby="pdc-kp-sender-title" data-pdc-kp-senders>
		<h2 id="pdc-kp-sender-title" class="border-b border-line-200 px-5 py-4 text-base font-semibold text-ink-900">Per pengirim</h2>
		<?php if ( ! $senders): ?>
			<?= empty_state('Belum ada yang dikirim', 'Follow up dikirim BA dari menu Follow up.', 'send') ?>
		<?php else: ?>
			<ul class="divide-y divide-line-100">
				<?php foreach ($senders as $s): ?>
					<li class="flex items-center justify-between gap-3 px-5 py-3 text-sm" data-pdc-kp-sender>
						<span class="min-w-0"><span class="block truncate font-medium text-ink-900"><?= html_escape($s['nama']) ?></span>
							<span class="text-xs text-ink-600"><?= angka($s['terkirim']) ?> terkirim · <?= angka($s['dibalas']) ?> dibalas</span></span>
						<span class="shrink-0 text-right"><span class="block font-semibold tabular text-ink-900"><?= angka($s['membeli']) ?> membeli</span>
							<span class="text-xs tabular text-ink-600"><?= $rate($s['beli']) ?> · <?= rupiah_singkat($s['omzet']) ?></span></span>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</section>
</div>

<section class="<?= UI_CARD ?>" aria-labelledby="pdc-kp-people-title" data-pdc-kp-people="<?= html_escape($status) ?>">
	<div class="flex flex-wrap items-center justify-between gap-3 border-b border-line-200 px-5 py-4">
		<h2 id="pdc-kp-people-title" class="text-base font-semibold text-ink-900">Pelanggan</h2>
		<nav class="<?= UI_TABS ?> max-w-full overflow-x-auto" aria-label="Saring status">
			<?php foreach ($tabs as $k => $label): $on = $status === $k; ?>
				<a href="<?= $url($k) ?>" class="<?= $on ? UI_TAB_ACTIVE : UI_TAB ?>" <?= $on ? 'aria-current="true"' : '' ?> data-pdc-kp-status="<?= $k ?>"><?= $label ?></a>
			<?php endforeach; ?>
		</nav>
	</div>
	<?php if ( ! $rows): ?>
		<?= empty_state('Tidak ada follow up', 'Tidak ada follow up dengan status ini di kampanye ini.', 'users') ?>
	<?php else: ?>
		<div class="<?= UI_TABLE_WRAP ?>">
			<table data-cards class="min-w-full divide-y divide-line-100 text-sm">
				<thead class="bg-paper">
					<tr>
						<th scope="col" data-card="title" class="<?= UI_TH ?>">Pelanggan</th>
						<th scope="col" class="<?= UI_TH ?>">Status</th>
						<th scope="col" class="<?= UI_TH ?>">Dikirim</th>
						<th scope="col" class="<?= UI_TH ?>">Belanja tertaut</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Nilai</th>
					</tr>
				</thead>
				<tbody class="divide-y divide-line-100">
					<?php foreach ($rows as $r): ?>
						<tr class="hover:bg-paper" data-pdc-kp-person="<?= (int) $r['customer_id'] ?>">
							<td class="<?= UI_TD ?> whitespace-nowrap"><a href="<?= site_url('customer/lihat/'.$r['customer_id']) ?>" class="font-medium text-ink-900 hover:text-accent-strong"><?= html_escape($r['nama_customer']) ?></a></td>
							<td class="<?= UI_TD ?>"><?= status_badge(Pdc_followup_model::LABELS[$r['status']]) ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-ink-700"><?php if ($r['terkirim_pada']): ?><?= tanggal_indo($r['terkirim_pada'], 'short') ?>
								<span class="text-xs text-ink-600">· <?= html_escape($r['pengirim'] ?: 'Akun terhapus') ?></span><?php else: ?><span class="text-ink-500">—</span><?php endif; ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-ink-700"><?php if ($r['salesorder_no']): ?><span class="font-mono text-xs"><?= html_escape($r['salesorder_no']) ?></span>
								<span class="text-xs text-ink-600">· <?= tanggal_indo($r['belanja_pada'], 'short') ?></span><?php else: ?><span class="text-ink-500">—</span><?php endif; ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right font-semibold tabular text-ink-900" data-pdc-kp-person-value><?= $r['belanja_nilai'] !== NULL ? rupiah($r['belanja_nilai']) : '<span class="font-normal text-ink-500">—</span>' ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php $this->load->view('partials/pagination', array('page_no' => $page_no, 'pages' => $pages, 'per_page' => $per_page,
			'total' => $total_rows, 'base' => 'pdc/analitik/kampanye/'.$c['id'])); ?>
	<?php endif; ?>
</section>
