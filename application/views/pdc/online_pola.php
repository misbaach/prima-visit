<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Tab Siklus & paket Analitik PDC = Pola produk Pembeli Online (Pdc_online_pola::index, seri v2 PR 3; tampilan revisi UI PR C & PR J;
 * pindah ke Analitik di PR 7B, isi tetap: seumur data online, tanpa periode & bilah kanal). Variabel: $cycles
 * (Online_pattern_model::cycles), $urut (kunci SORTS), $cek (hanya keyakinan rendah), $semua (tabel siklus tanpa batas 15), $openers,
 * $pairs, $bundles, $items (kode => nama ringkas), $reseller (pesanan reseller diikutkan), $mulai (belanja pertama paling awal), $can_settings,
 * variabel _online_sinkron.php.
 */
$name    = function ($k) use ($items) { return html_escape(isset($items[$k]) ? $items[$k] : $k); };
$rq      = $reseller ? '&reseller=1' : '';
$url     = function (array $q) use ($reseller, $urut, $cek) {
	return site_url(Pdc_online_pola::BASE).'?'.http_build_query(array_filter($q + array('urut' => $urut === 'ingatkan' ? '' : $urut,
		'cek' => $cek ? '1' : '', 'reseller' => $reseller ? '1' : ''), 'strlen'));
};
$known   = Online_pattern_model::rank($cycles, $urut);
$weak    = function ($c) { return Online_pattern_model::confidence($c) === 'rendah'; };
$list    = $cek ? array_filter($known, $weak) : $known;
$shown   = $semua ? $list : array_slice($list, 0, 15, TRUE);
$due     = array_sum(array_map(function ($c) { return count($c['ingatkan']); }, $known));
$most_due = $known ? max(1, max(array_map(function ($c) { return count($c['ingatkan']); }, $known))) : 1;
$sure    = array('tinggi' => array('Tinggi', 3, 'bg-brand-mint-700', 'text-brand-mint-800'),
	'sedang' => array('Sedang', 2, 'bg-amber-500', 'text-amber-800'), 'rendah' => array('Rendah', 1, 'bg-accent', 'text-accent-strong'));
$dots    = function ($n, $tone) {
	$out = '';
	for ($i = 0; $i < 3; $i++) $out .= '<span class="h-2 w-2 rounded-full '.($i < $n ? $tone : 'bg-line-300').'"></span>';
	return '<span class="inline-flex gap-0.5" aria-hidden="true">'.$out.'</span>';
};
$most    = $openers ? max(array_column($openers, 'pembeli')) : 1;
$ripe    = array_sum(array_column($openers, 'matang')) > 0;   // ada pembeli yang belanja pertamanya ≥ 90 hari lalu
$pct     = function ($a, $b) { return $b > 0 ? round($a * 100 / $b).'%' : '<span class="text-xs font-normal text-ink-600">Belum bisa dinilai</span>'; };
$bundled = array();
foreach ($bundles as $p) $bundled[$p['kode_a'].'|'.$p['kode_b']] = TRUE;
$bar     = function ($w, $tone = 'bg-viz-series') {
	return '<span class="block h-1.5 overflow-hidden rounded-full bg-line-100" aria-hidden="true"><span class="block h-full rounded-full '.$tone
		.'" style="width: '.max(2, min(100, round($w))).'%"></span></span>';
};
$switch  = '<form method="get" action="'.site_url(Pdc_online_pola::BASE).'" data-online-pola-reseller>'
	.($urut !== 'ingatkan' ? '<input type="hidden" name="urut" value="'.$urut.'">' : '').($cek ? '<input type="hidden" name="cek" value="1">' : '')
	.'<label class="inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-md border border-line-300 bg-white px-3 text-sm font-medium'
	.' text-ink-700 hover:bg-paper mouse:lg:min-h-9"><input type="checkbox" role="switch" name="reseller" value="1" '.($reseller ? 'checked' : '')
	.' data-autosubmit class="peer sr-only"><span class="relative h-5 w-9 shrink-0 rounded-full bg-line-300 transition-colors after:absolute'
	.' after:left-0.5 after:top-0.5 after:h-4 after:w-4 after:rounded-full after:bg-white after:shadow after:transition-transform'
	.' peer-checked:bg-accent peer-checked:after:translate-x-4 peer-focus-visible:ring-2 peer-focus-visible:ring-accent'
	.' peer-focus-visible:ring-offset-2" aria-hidden="true"></span>Ikutkan pesanan reseller</label></form>';
?>

<?= page_header('Analitik', 'Pembeli Online Shopee & Tokopedia · seluruh data, tanpa periode', $this->load->view('pdc/_online_sinkron', array(), TRUE)
	.$switch) ?>
<?php $this->load->view('pdc/_analitik_tabs', array('tab' => 'siklus', 'query' => array())); ?>

<section class="mb-6 grid grid-cols-2 gap-4 xl:grid-cols-4" aria-label="Ringkasan pola produk">
	<?= stat_tile('Barang punya siklus', angka(count($known)), array('attr' => 'data-online-pola-kpi="siklus"',
		'sub' => array(angka(count($cycles) - count($known)).' barang lain belum cukup data'))) ?>
	<?= stat_tile('Perlu diingatkan sekarang', angka($due), array('attr' => 'data-online-pola-kpi="ingatkan"', 'unit' => 'pembeli',
		'tone' => $due ? 'text-accent-strong' : 'text-ink-900', 'sub' => array('dari semua barang bersiklus'))) ?>
	<?= stat_tile('Pasangan terkuat', $pairs ? $name($pairs[0]['kode_a']).' + '.$name($pairs[0]['kode_b']) : '—', array('size' => 'text-base leading-snug',
		'attr' => 'data-online-pola-kpi="pasangan"', 'sub' => $pairs ? array(angka($pairs[0]['n']).' pesanan bersama') : array('belum ada pasangan'))) ?>
	<?= stat_tile('Pembelian pertama terbanyak', $openers ? $name($openers[0]['kode_barang']) : '—', array('size' => 'text-base leading-snug',
		'attr' => 'data-online-pola-kpi="pembuka"', 'sub' => $openers ? array(angka($openers[0]['pembeli']).' pembeli baru') : array('belum ada data'))) ?>
</section>

<section class="<?= UI_CARD ?> mb-6" aria-labelledby="pola-siklus-title" data-online-cycles>
	<div class="flex flex-wrap items-start justify-between gap-3 border-b border-line-200 px-5 py-4">
		<div class="min-w-0">
			<h2 id="pola-siklus-title" class="text-base font-semibold text-ink-900">Siklus beli ulang</h2>
			<p class="text-sm text-ink-600">hari sampai barang yang sama dibeli lagi, per 1 pcs · menentukan “Waktunya belanja lagi”</p>
			<p class="mt-1 text-sm text-ink-600" data-online-due-total><?= angka(count($known)) ?> barang punya siklus · <?= angka($due) ?> pembeli perlu diingatkan sekarang</p>
		</div>
		<?php if ($known): ?>
			<div class="flex max-w-full flex-wrap gap-2">
				<nav class="<?= UI_TABS ?> max-w-full" aria-label="Saring siklus">
					<?php foreach (array('semua' => 'Semua', 'cek' => 'Perlu dicek') as $k => $text): $on = $cek === ($k === 'cek'); ?>
						<a href="<?= $url(array('cek' => $k === 'cek' ? '1' : '')) ?>" class="<?= $on ? UI_TAB_ACTIVE : UI_TAB ?>" <?= $on ? 'aria-current="true"' : '' ?>
							data-online-cycle-filter="<?= $k ?>"><?= $text ?></a>
					<?php endforeach; ?>
				</nav>
				<nav class="<?= UI_TABS ?> max-w-full" aria-label="Urutkan siklus">
					<?php foreach (Online_pattern_model::SORTS as $k => $text): $on = $urut === $k; ?>
						<a href="<?= $url(array('urut' => $k === 'ingatkan' ? '' : $k)) ?>" class="<?= $on ? UI_TAB_ACTIVE : UI_TAB ?>" <?= $on ? 'aria-current="true"' : '' ?>
							data-online-cycle-sort="<?= $k ?>"><?= $text ?></a>
					<?php endforeach; ?>
				</nav>
			</div>
		<?php endif; ?>
	</div>
	<?php if ( ! $known): ?>
		<?= empty_state('Belum ada siklus', 'Siklus muncul setelah barang dibeli ulang minimal 3 kali (jarak ≥ 7 hari) oleh pembeli yang sama.', 'refresh') ?>
	<?php elseif ( ! $list): ?>
		<?= empty_state('Tidak ada yang perlu dicek', 'Semua barang bersiklus sudah punya minimal 6 jarak beli ulang.', 'check') ?>
	<?php else: ?>
		<?php // tanpa batas tinggi UI_TABLE_WRAP: tabel sudah dibatasi 15 baris, sisanya lewat Tampilkan ?>
		<div class="scrollbar-thin overflow-x-auto">
			<table data-cards class="min-w-full divide-y divide-line-100 text-sm">
				<thead class="bg-paper">
					<tr>
						<th scope="col" data-card="title" class="<?= UI_TH ?>">Barang</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Pembeli</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Siklus</th>
						<th scope="col" class="<?= UI_TH ?>">Sumber angka</th>
						<th scope="col" class="<?= UI_TH ?>">Ingatkan di</th>
						<th scope="col" class="<?= UI_TH ?>">Perlu diingatkan</th>
						<th scope="col" data-card="actions" class="<?= UI_TH ?>"><span class="sr-only">Tautan</span></th>
					</tr>
				</thead>
				<tbody class="divide-y divide-line-100">
					<?php foreach ($shown as $k => $c): $go = site_url(Pdc_online_pola::BASE.'/produk').'?kode='.rawurlencode($k).$rq;
						$level = Online_pattern_model::confidence($c); list($label, $n, $dot, $tone) = $sure[$level]; $late = count($c['ingatkan']); ?>
						<tr class="hover:bg-paper" data-online-cycle="<?= html_escape($k) ?>">
							<td class="<?= UI_TD ?> min-w-[12rem]"><a href="<?= $go ?>" class="font-medium text-ink-900 hover:text-accent-strong"><?= $name($k) ?></a>
								<?php if ($level === 'rendah'): ?><span class="ml-1 inline-grid h-5 w-5 place-items-center rounded-full bg-amber-100 align-middle text-xs
									font-bold text-amber-900" title="Data masih sedikit (kurang dari 6 jarak) — cek angka siklusnya" data-online-cycle-check><span
									aria-hidden="true">!</span><span class="sr-only">perlu dicek</span></span><?php endif; ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700"><?= angka($c['pembeli']) ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right font-semibold tabular text-ink-900" data-online-cycle-days><?= angka($c['siklus']) ?> hari</td>
							<td class="<?= UI_TD ?> whitespace-nowrap" data-online-cycle-sure="<?= $level ?>">
								<?php if ($c['hari']): ?><span class="mr-2 rounded bg-brand-mint-100 px-1.5 py-0.5 text-xs font-medium text-brand-mint-800"
									title="Lama pakai diisi di Pengaturan → Produk" data-online-cycle-own>Angka sendiri</span><?php endif; ?>
								<?= $dots($n, $dot) ?> <span class="ml-1 font-medium <?= $tone ?>"><?= $label ?></span>
								<span class="text-xs text-ink-600">· <?= angka($c['sampel']) ?> jarak</span></td>
							<td class="<?= UI_TD ?> whitespace-nowrap tabular text-ink-700" data-online-cycle-remind>hari ke-<?= angka(Online_pattern_model::remind_day($c['siklus'])) ?></td>
							<td class="<?= UI_TD ?> min-w-[10rem]">
								<span class="flex items-center gap-3"><span class="flex-1"><?= $bar($late * 100 / $most_due, $level === 'rendah' ? 'bg-brand-pink-300' : 'bg-accent') ?></span>
									<span class="w-8 text-right font-semibold tabular <?= $late ? 'text-accent-strong' : 'text-ink-500' ?>" data-online-cycle-due><?= angka($late) ?></span></span></td>
							<td class="<?= UI_TD ?> text-right"><a href="<?= $go ?>" class="<?= UI_LINK ?> whitespace-nowrap">Lihat <?= icon('chevron-right', 'h-4 w-4') ?></a></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php endif; ?>
	<div class="flex flex-wrap items-center gap-x-4 border-t border-line-200 px-5 py-2">
		<?php if (count($list) > count($shown)): ?>
			<a href="<?= $url(array('semua' => '1')) ?>" class="inline-flex min-h-11 items-center text-sm font-semibold text-accent-strong hover:underline"
				data-online-cycle-more>Tampilkan <?= angka(count($list) - count($shown)) ?> barang lainnya</a>
		<?php endif; ?>
		<p class="min-w-0 flex-1 py-1 text-xs text-ink-600">
			Siklus = median jarak hari antar-pembelian barang yang sama oleh pembeli yang sama, dibagi jumlah pcs sebelumnya; butuh ≥ 3 jarak,
			jarak &lt; 7 hari diabaikan. Keyakinan dari jumlah jarak: tinggi 10+ · sedang 6–9 · rendah di bawah 6 (perlu dicek). “Angka sendiri”
			diisi di Pengaturan → Produk dan menggantikan angka data; keyakinan datanya tetap ditampilkan. Ingatkan di = 85% siklus × pcs terakhir;
			perlu diingatkan sampai 2× siklus. Pesanan reseller tidak dihitung kecuali diikutkan.
			<?= angka(count($cycles) - count($known)) ?> barang lain belum cukup data.</p>
	</div>
</section>

<div class="grid gap-6 2xl:grid-cols-2">
	<section class="<?= UI_CARD ?> min-w-0" aria-labelledby="pola-pembuka-title" data-online-openers>
		<div class="border-b border-line-200 px-5 py-4">
			<h2 id="pola-pembuka-title" class="text-base font-semibold text-ink-900">Produk pembuka</h2>
			<p class="text-sm text-ink-600">barang di belanja pertama pembeli baru</p>
		</div>
		<?php if ( ! $openers): ?>
			<?= empty_state('Belum ada data', '', 'bag') ?>
		<?php else: ?>
			<div class="flex flex-col sm:flex-row">
				<div class="<?= UI_TABLE_WRAP ?> min-w-0 flex-1">
					<table data-cards class="min-w-full divide-y divide-line-100 text-sm">
						<thead class="bg-paper">
							<tr>
								<th scope="col" data-card="title" class="<?= UI_TH ?>">Barang</th>
								<th scope="col" class="<?= UI_TH ?> text-right">Baru</th>
								<?php if ($ripe): ?>
									<th scope="col" class="<?= UI_TH ?> text-right">Kembali ≤ 90 hari</th>
									<th scope="col" class="<?= UI_TH ?> text-right">Jadi pelanggan tetap</th>
								<?php endif; ?>
							</tr>
						</thead>
						<tbody class="divide-y divide-line-100">
							<?php foreach ($openers as $o): ?>
								<tr data-online-opener="<?= html_escape($o['kode_barang']) ?>">
									<td class="<?= UI_TD ?> min-w-[12rem]"><span class="flex items-center gap-3"><span class="min-w-0 flex-1 truncate font-medium text-ink-900"
										title="<?= $name($o['kode_barang']) ?>"><?= $name($o['kode_barang']) ?></span><span class="w-20 shrink-0"><?=
										$bar($o['pembeli'] * 100 / $most, 'bg-brand-pink-300') ?></span></span></td>
									<td class="<?= UI_TD ?> whitespace-nowrap text-right font-semibold tabular text-ink-900"><?= angka($o['pembeli']) ?></td>
									<?php if ($ripe): ?>
										<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-900" data-online-opener-return><?= $pct($o['kembali'], $o['matang']) ?></td>
										<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-900" data-online-opener-regular><?= $pct($o['tetap'], $o['matang']) ?></td>
									<?php endif; ?>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
				<?php if ( ! $ripe): $from = date('Y-m-d', strtotime(($mulai ?: date('Y-m-d')).' +'.Online_pattern_model::RETURN_DAYS.' days')); ?>
					<div class="m-4 flex flex-col items-center justify-center gap-1 rounded-md border border-dashed border-line-300 px-4 py-6 text-center
						text-xs text-ink-600 [background:repeating-linear-gradient(135deg,transparent_0_6px,theme(colors.line.100)_6px_8px)] sm:w-44"
						data-online-openers-wait>
						<span class="font-medium text-ink-700">Kembali ≤ 90 hari</span>
						<?= icon('clock', 'h-5 w-5 text-ink-500') ?>
						<span class="text-sm font-semibold text-ink-900">Mulai terisi <?= tanggal_indo($from, 'short').' '.substr($from, 0, 4) ?></span>
						<span>Butuh pembeli yang belanja pertamanya ≥ 90 hari lalu.<?php if ($mulai): ?> Data mulai <?= tanggal_indo($mulai, 'short').' '
							.substr($mulai, 0, 4) ?>.<?php endif; ?></span>
					</div>
				<?php endif; ?>
			</div>
		<?php endif; ?>
		<p class="border-t border-line-200 px-5 py-3 text-xs text-ink-600"><?php if ($openers && ! $ripe): ?>Setelah terisi, kolom ini menunjukkan berapa
			dari 100 pembeli baru yang kembali belanja dalam 90 hari.<?php else: ?>Persen dari pembeli yang belanja pertamanya ≥ 90 hari lalu; yang lebih baru
			belum sempat kembali (<em>Belum bisa dinilai</em> bila belum ada). Pelanggan tetap = sudah belanja 5× atau lebih.<?php endif; ?></p>
	</section>

	<section class="<?= UI_CARD ?> min-w-0" aria-labelledby="pola-bersama-title" data-online-pairs>
		<div class="flex flex-wrap items-start justify-between gap-3 border-b border-line-200 px-5 py-4">
			<div class="min-w-0">
				<h2 id="pola-bersama-title" class="text-base font-semibold text-ink-900">Sering dibeli bersama</h2>
				<p class="text-sm text-ink-600">pasangan barang dalam satu pesanan · calon paket</p>
			</div>
			<span class="whitespace-nowrap rounded-full bg-line-100 px-2.5 py-0.5 text-sm text-ink-700" data-online-bundle-count>Usulan paket:
				<strong class="tabular text-ink-900"><?= angka(count($bundles)) ?></strong></span>
		</div>
		<?php if ( ! $pairs): ?>
			<?= empty_state('Belum ada pasangan', 'Pasangan muncul bila dua barang ada di satu pesanan minimal 2 kali.', 'bag') ?>
		<?php else: ?>
			<ul class="divide-y divide-line-100">
				<?php foreach ($pairs as $p): $done = isset($bundled[$p['kode_a'].'|'.$p['kode_b']]); ?>
					<li class="grid gap-3 px-5 py-4 sm:grid-cols-[minmax(0,1fr)_9rem_auto] sm:items-center" data-online-pair="<?= html_escape($p['kode_a'].'|'.$p['kode_b']) ?>">
						<div class="min-w-0">
							<p class="font-medium text-ink-900"><?= $name($p['kode_a']) ?> <span class="text-accent">+</span> <?= $name($p['kode_b']) ?></p>
							<p class="text-xs text-ink-600"><?= angka($p['n']) ?> pesanan bersama · <?= $p['pa'] ?> dari 100 pesanan <?= $name($p['kode_a']) ?> juga berisi
								<?= $name($p['kode_b']) ?></p>
						</div>
						<dl class="space-y-1.5 text-xs">
							<?php foreach (array('pa' => array($p['kode_a'], 'bg-accent'), 'pb' => array($p['kode_b'], 'bg-brand-pink-300')) as $k => $v): ?>
								<div class="flex items-center gap-2" title="<?= $p[$k] ?>% pesanan <?= $name($v[0]) ?> juga berisi pasangannya">
									<dt class="sr-only">dari pesanan <?= $name($v[0]) ?></dt><dd class="flex-1"><?= $bar($p[$k], $v[1]) ?></dd>
									<dd class="w-9 text-right font-semibold tabular text-ink-900"><?= $p[$k] ?>%</dd>
								</div>
							<?php endforeach; ?>
						</dl>
						<?php if ($done): ?>
							<span class="w-fit rounded bg-brand-mint-100 px-1.5 py-0.5 text-xs font-semibold text-brand-mint-800" data-online-pair-done>Sudah diusulkan</span>
						<?php else: ?>
							<form action="<?= site_url(Pdc_online_pola::BASE.'/paket') ?>" data-ajax-form data-reset="false" novalidate>
								<input type="hidden" name="kode_a" value="<?= html_escape($p['kode_a']) ?>"><input type="hidden" name="kode_b" value="<?= html_escape($p['kode_b']) ?>">
								<button type="submit" class="<?= UI_BTN ?> text-accent-strong" data-online-pair-add><?= icon('plus', 'h-4 w-4') ?> Usulkan</button>
							</form>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
		<?php if ($bundles): ?>
			<div class="border-t border-line-200 px-5 py-4" data-online-bundles>
				<h3 class="text-sm font-semibold text-ink-900">Usulan paket</h3>
				<ul class="mt-2 space-y-2 text-sm">
					<?php foreach ($bundles as $p): ?>
						<li class="flex flex-wrap items-center justify-between gap-2" data-online-bundle="<?= $p['id'] ?>">
							<span class="min-w-0"><span class="font-medium text-ink-900"><?= $name($p['kode_a']) ?> + <?= $name($p['kode_b']) ?></span>
								<span class="block text-xs text-ink-600"><?= html_escape($p['pengusul'] ?: 'akun terhapus') ?>, <?= tanggal_indo($p['diusulkan_pada'], 'short') ?></span></span>
							<button type="button" class="<?= UI_BTN_TEXT ?> text-red-700" data-confirm="Hapus usulan paket ini?" data-confirm-title="Hapus usulan paket"
								data-confirm-ok="Hapus" data-confirm-url="<?= Pdc_online_pola::BASE ?>/hapus_paket" data-confirm-data='<?= json_attr(array('id' => (int) $p['id'])) ?>'
								data-online-bundle-drop><?= icon('trash', 'h-4 w-4') ?> Hapus</button>
						</li>
					<?php endforeach; ?>
				</ul>
				<p class="<?= UI_HELP ?>">Catatan untuk tim; paket di Shopee & Tokopedia tetap dibuat di marketplace.</p>
			</div>
		<?php endif; ?>
	</section>
</div>
