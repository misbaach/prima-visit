<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * "Apa yang terjadi setelah …?" — pesanan online harian sebelum & sesudah satu penanda (Laporan Pembeli Online, butuh helper chart).
 * Variabel: $marker, $cmp (Online_marker_model::compare), $hari (DAYS), $abaikan, $query, $f, dari _online_penanda: $url, $when, $item,
 * $tone. Warna batang tidak berdiri sendiri: garis penanda, arsir, keterangan, dan angka per hari (fokus / sentuh) ikut menjelaskan.
 */
$M      = 'Online_marker_model';
$s      = $cmp['sum'];
$days   = $cmp['days'];
$keys   = array_keys($days);
$story  = $M::story($s['ubah']);
$ticks  = chart_ticks(max(4, max(array_column($days, 'pesanan'))), 4);
$top    = end($ticks);
$at     = array_flip($keys);
$marks  = array_values(array_filter($cmp['marks'], function ($m) use ($at) { return isset($at[$m['mulai']]); }));
$promos = array_filter($cmp['marks'], function ($m) use ($marker) { return $m['jenis'] === 'promo' && $m['id'] != $marker['id']; });
$skip   = array_count_values(array_filter(array_column($days, 'abaikan'), 'strlen'));
$side   = function ($after) use ($days) {
	return array_keys(array_filter($days, function ($r) use ($after) { return $r['sesudah'] === $after && $r['abaikan'] === ''; }));
};
$range  = function (array $d) { return $d ? rentang_tanggal(reset($d), end($d)) : 'belum ada hari'; };
$line   = array('harga' => 'border-accent-strong text-accent-strong', 'promo' => 'border-amber-600 text-amber-800',
	'kampanye' => 'border-brand-mint-700 text-brand-mint-800', 'lain' => 'border-ink-500 text-ink-700');
$hatch  = 'bg-[repeating-linear-gradient(135deg,theme(colors.amber.500)_0_2px,theme(colors.amber.100)_2px_6px)]';
$fresh  = 'bg-[repeating-linear-gradient(135deg,theme(colors.line.500)_0_2px,theme(colors.line.100)_2px_6px)]';
$bars   = array('' => 'bg-brand-pink-300 ring-1 ring-inset ring-brand-pink-500', 'promo' => $hatch, 'harga' => 'bg-line-300',
	'belum' => $fresh, 'nanti' => '');
$state  = array('harga' => 'tidak dibandingkan, harga lain berlaku', 'promo' => 'promo, diabaikan',
	'belum' => 'belum lengkap, pesanan masih berjalan', 'nanti' => 'belum lewat');
$num    = function ($v) { return str_replace('.', ',', (string) round($v, 1)); };
$move   = function ($p, $what) {
	if ($p === NULL) return '<span class="font-semibold text-ink-600">—</span> '.$what;
	$tone = $p < 0 ? 'text-red-700' : ($p > 0 ? 'text-brand-mint-800' : 'text-ink-700');
	return '<span class="font-semibold tabular '.$tone.'">'.($p < 0 ? '▼ ' : ($p > 0 ? '▲ ' : '')).abs($p).'%</span> '.$what;
};
$long   = date('j', strtotime($marker['mulai'])).' '.tanggal_indo($marker['mulai'], 'bulan');
$thin   = $story ? min($s['sebelum']['hari'], $s['sesudah']['hari']) : 7;
$pcs    = $marker['kode_barang'] !== NULL;
$avg    = function ($k) use ($s) { return $s[$k]['pesanan'] > 0 ? rupiah_singkat($s[$k]['omzet'] / $s[$k]['pesanan']) : '—'; };
$pick   = function ($id) use ($url, $hari, $abaikan) {
	return $url(array('penanda' => $id, 'hari' => $hari === Online_marker_model::DAY ? '' : $hari, 'abaikan' => $abaikan ? '1' : ''));
};
$cards  = array('sebelum' => array('Sebelum', 'border-line-300 bg-white', 'bg-brand-pink-300 ring-1 ring-inset ring-brand-pink-500'),
	'sesudah' => array('Sesudah', 'border-brand-pink-200 bg-accent-soft', 'bg-accent'));
?>
<section id="online-an-compare" class="<?= UI_CARD ?> min-w-0 xl:col-span-3" aria-labelledby="online-an-compare-title"
	data-online-compare="<?= $marker['id'] ?>">
	<div class="border-b border-line-200 px-5 py-4">
		<h2 id="online-an-compare-title" class="text-sm font-semibold text-accent-strong">Apa yang terjadi setelah
			“<?= html_escape($marker['judul']) ?>”?</h2>
		<p class="mt-1 text-xl font-semibold text-ink-900 text-balance" data-online-compare-headline>
			<?= $story ? 'Setelah '.$long.', pesanan per hari '.$story['pesanan'].'.' : 'Belum bisa dibandingkan.' ?></p>
		<p class="mt-1 text-sm text-ink-700" data-online-compare-story><?= $story ? $story['omzet']
			: 'Butuh pesanan di hari sebelum penanda dan minimal satu hari sesudahnya yang sudah lewat.' ?></p>
		<?php if ($thin < 7): ?>
			<p class="mt-2 inline-flex items-center gap-1.5 rounded-md bg-amber-50 px-2.5 py-1 text-xs font-medium text-amber-900"
				data-online-compare-thin><?= icon('warning', 'h-4 w-4') ?> Baru <?= angka($thin) ?> hari <?= $s['sesudah']['hari'] === $thin
				? 'sesudah' : 'sebelum' ?> yang bisa dihitung — angka masih bisa berubah.</p>
		<?php endif; ?>
		<p class="mt-2 text-xs text-ink-600"><span class="rounded px-1.5 py-0.5 font-semibold <?= $tone[$marker['jenis']] ?>"><?=
			$M::KINDS[$marker['jenis']] ?></span> <?= $when($marker) ?> · <?= $item($marker['kode_barang']) ?></p>
	</div>

	<form method="get" action="<?= site_url('pdc/online/laporan') ?>#online-an-compare"
		class="flex flex-wrap items-end gap-x-6 gap-y-2 px-5 pt-4 print:hidden" data-online-compare-form>
		<?php foreach ($query + array_filter(array('kanal' => $f['kanal']), 'strlen') + array('penanda' => $marker['id']) as $k => $v): ?>
			<input type="hidden" name="<?= html_escape($k) ?>" value="<?= html_escape($v) ?>"><?php endforeach; ?>
		<div>
			<label for="online-compare-days" class="<?= UI_LABEL ?>">Bandingkan</label>
			<select id="online-compare-days" name="hari" class="<?= UI_INPUT ?> w-auto pr-9" data-autosubmit>
				<?php foreach ($M::DAYS as $n): ?>
					<option value="<?= $n ?>" <?= $n === $hari ? 'selected' : '' ?>><?= $n ?> hari sebelum &amp; sesudah</option>
				<?php endforeach; ?>
			</select>
		</div>
		<?php if ($promos): ?>
			<label class="inline-flex min-h-11 cursor-pointer items-center gap-2 text-sm text-ink-700 mouse:lg:min-h-10">
				<input type="checkbox" name="abaikan" value="1" <?= $abaikan ? 'checked' : '' ?> data-autosubmit
					class="h-4 w-4 rounded border-line-500 text-accent focus:ring-accent">
				Abaikan <?= implode(', ', array_map(function ($m) { return tanggal_indo($m['mulai'], 'short').' ('.html_escape($m['judul']).')'; },
					$promos)) ?></label>
		<?php endif; ?>
	</form>

	<div class="px-5 pt-5" data-online-compare-chart>
		<div class="ml-10 space-y-1" aria-hidden="true">
			<?php foreach ($marks as $m): $left = $at[$m['mulai']] / count($days) * 100; ?>
				<div class="relative h-5"><span class="absolute top-0 whitespace-nowrap text-xs font-semibold <?= $line[$m['jenis']] ?>
					<?= $left >= 45 ? '-translate-x-full pr-1.5' : 'pl-1.5' ?>" style="left: <?= $left ?>%" data-online-compare-flag="<?= $m['id'] ?>">
					<?= tanggal_indo($m['mulai'], 'short') ?> · <?= html_escape($m['judul']) ?></span></div>
			<?php endforeach; ?>
		</div>
		<div class="mt-1 flex gap-2">
			<div class="relative h-56 w-8 shrink-0 text-right text-xs text-viz-muted tabular" aria-hidden="true">
				<?php foreach ($ticks as $t): ?><span class="absolute right-0 translate-y-1/2" style="bottom: <?= $t / $top * 100 ?>%"><?=
					angka($t) ?></span><?php endforeach; ?>
			</div>
			<div class="min-w-0 flex-1">
				<div class="relative h-56">
					<?php foreach ($ticks as $t): ?><div class="absolute inset-x-0 border-t <?= $t == 0 ? 'border-viz-axis' : 'border-viz-grid' ?>"
						style="bottom: <?= $t / $top * 100 ?>%"></div><?php endforeach; ?>
					<div class="absolute inset-0 flex items-end gap-px sm:gap-0.5">
						<?php foreach ($days as $d => $r): $i = $at[$d]; $why = isset($state[$r['abaikan']]) ? ' · '.$state[$r['abaikan']] : '';
							$tip = tanggal_indo($d, 'short').' · '.angka($r['pesanan']).' pesanan · '.rupiah_singkat($r['omzet']).$why;
							$edge = $i < 3 ? 'left-0' : ($i > count($days) - 4 ? 'right-0' : 'left-1/2 -translate-x-1/2'); ?>
							<div class="group relative flex h-full flex-1 items-end justify-center rounded-sm hover:bg-line-100/70 focus:bg-line-100/70
								focus:outline-none" tabindex="0" role="img" aria-label="<?= $tip ?>" data-online-compare-day="<?= $d ?>"
								data-skip="<?= $r['abaikan'] ?>">
								<div class="w-full max-w-[28px] rounded-t <?= $r['abaikan'] === '' && $r['sesudah'] ? 'bg-accent' : $bars[$r['abaikan']] ?>"
									style="height: <?= $r['pesanan'] / $top * 100 ?>%"></div>
								<div class="pointer-events-none absolute bottom-full <?= $edge ?> z-10 mb-1 hidden whitespace-nowrap rounded-md border
									border-line-200 bg-white px-2 py-1 text-xs font-medium text-ink-900 shadow-lg group-hover:block group-focus:block"
									aria-hidden="true"><?= $tip ?></div>
							</div>
						<?php endforeach; ?>
					</div>
					<?php foreach ($marks as $k => $m): ?>
						<div class="pointer-events-none absolute bottom-0 border-l-2 border-dashed <?= $line[$m['jenis']] ?>" aria-hidden="true"
							style="left: <?= $at[$m['mulai']] / count($days) * 100 ?>%; top: -<?= (count($marks) - $k) * 24 ?>px"></div>
					<?php endforeach; ?>
				</div>
				<div class="mt-2 flex gap-px overflow-hidden text-xs text-viz-muted tabular sm:gap-0.5" aria-hidden="true">
					<?php foreach ($keys as $i => $d): ?>
						<div class="min-w-0 flex-1 text-center <?= $i % 2 ? 'max-sm:invisible' : '' ?>"><?= date('j', strtotime($d)) ?></div>
					<?php endforeach; ?>
				</div>
			</div>
		</div>
		<p class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-xs text-ink-700" data-online-compare-legend>
			<span><span class="mr-1 inline-block h-2.5 w-2.5 rounded-sm align-middle <?= $bars[''] ?>"></span>Sebelum</span>
			<span><span class="mr-1 inline-block h-2.5 w-2.5 rounded-sm bg-accent align-middle"></span>Sesudah</span>
			<?php if (isset($skip['harga'])): ?><span><span class="mr-1 inline-block h-2.5 w-2.5 rounded-sm bg-line-300 align-middle"></span>Tidak
				dibandingkan (harga lain berlaku)</span><?php endif; ?>
			<?php if (isset($skip['promo'])): ?><span><span class="mr-1 inline-block h-2.5 w-2.5 rounded-sm align-middle <?= $hatch ?>"></span>Hari
				promo, diabaikan</span><?php endif; ?>
			<?php if (isset($skip['belum'])): ?><span><span class="mr-1 inline-block h-2.5 w-2.5 rounded-sm align-middle <?= $fresh ?>"></span>Belum
				lengkap (pesanan belum semua selesai)</span><?php endif; ?>
		</p>
	</div>

	<div class="grid gap-3 px-5 py-4 sm:grid-cols-2 lg:grid-cols-3" data-online-compare-sum>
		<?php foreach ($cards as $k => $c): $list = $side($k === 'sesudah'); ?>
			<div class="rounded-lg border p-4 <?= $c[1] ?>" data-online-compare-side="<?= $k ?>">
				<p class="flex items-center gap-2 text-sm text-ink-700"><span class="h-2.5 w-2.5 shrink-0 rounded-sm <?= $c[2] ?>"></span>
					<?= $c[0] ?> · <?= $range($list) ?></p>
				<p class="mt-2 text-2xl font-semibold text-ink-900 tabular"><?= $num($s[$k]['pesanan']) ?>
					<span class="text-sm font-normal text-ink-600">pesanan/hari</span></p>
				<p class="mt-1 text-sm text-ink-700">omzet sekitar <span class="whitespace-nowrap font-semibold tabular"><?= rupiah_singkat($s[$k]['omzet']) ?></span>
					per hari<?= $pcs ? ' · '.$num($s[$k]['qty']).' pcs barang' : '' ?></p>
				<p class="mt-1 text-xs text-ink-600"><?= angka(count($list)) ?> hari dihitung</p>
			</div>
		<?php endforeach; ?>
		<div class="rounded-lg border border-line-300 bg-white p-4 sm:col-span-2 lg:col-span-1" data-online-compare-side="ubah">
			<p class="text-sm text-ink-700">Perubahan</p>
			<p class="mt-2 text-lg" data-online-compare-stat="pesanan"><?= $move($s['ubah']['pesanan'], 'pesanan') ?></p>
			<p class="text-lg" data-online-compare-stat="omzet"><?= $move($s['ubah']['omzet'], 'omzet') ?></p>
			<?php if ($pcs): ?><p class="text-lg" data-online-compare-stat="qty"><?= $move($s['ubah']['qty'], 'pcs barang') ?></p><?php endif; ?>
			<p class="mt-1 text-xs text-ink-600">Rata-rata per pesanan <?= $avg('sebelum') ?> → <?= $avg('sesudah') ?></p>
		</div>
	</div>

	<div class="border-t border-line-200 px-5 py-4" data-online-compare-marks>
		<h3 class="text-sm font-semibold text-ink-900">Penanda di grafik ini</h3>
		<ul class="mt-1 divide-y divide-line-100">
			<?php foreach ($cmp['marks'] as $m): $on = $m['id'] == $marker['id']; ?>
				<li class="flex items-start gap-3 py-2" data-online-compare-mark="<?= $m['id'] ?>">
					<span class="w-14 shrink-0 pt-0.5 text-sm text-ink-600 tabular"><?= tanggal_indo($m['mulai'], 'short') ?></span>
					<div class="min-w-0">
						<?php if ($on): ?><p class="font-medium text-ink-900" aria-current="true"><?= html_escape($m['judul']) ?>
							<span class="ml-1 whitespace-nowrap rounded bg-line-100 px-1.5 py-0.5 text-xs font-medium text-ink-700">sedang dilihat</span></p>
						<?php else: ?><a href="<?= $pick($m['id']) ?>#online-an-compare" class="font-medium text-ink-900 underline decoration-line-500
							underline-offset-2 hover:text-accent-strong"><?= html_escape($m['judul']) ?></a><?php endif; ?>
						<p class="text-xs text-ink-600"><?= Online_marker_model::KINDS[$m['jenis']] ?> · <?= html_escape($m['pembuat'] ?: 'akun terhapus') ?></p>
					</div>
				</li>
			<?php endforeach; ?>
		</ul>
	</div>

	<p class="border-t border-line-200 px-5 py-3 text-xs text-ink-600" data-online-compare-note>
		Dihitung <?= angka($s['sebelum']['hari']) ?> hari sebelum &amp; <?= angka($s['sesudah']['hari']) ?> hari sesudah<?=
		isset($skip['harga']) ? ' · '.angka($skip['harga']).' hari tidak dibandingkan karena ada perubahan harga lain' : '' ?><?=
		isset($skip['promo']) ? ' · '.angka($skip['promo']).' hari promo diabaikan' : '' ?><?=
		isset($skip['belum']) ? ' · '.angka($skip['belum']).' hari terakhir belum lengkap' : '' ?><?=
		isset($skip['nanti']) ? ' · '.angka($skip['nanti']).' hari belum lewat' : '' ?>.
		Dari pesanan online Jubelio berstatus Selesai; pesanan <?= Online_marker_model::FRESH ?> hari terakhir sebagian besar masih dalam
		pengiriman, jadi belum dihitung. Penanda dibuat Admin &amp; Supervisor PDC dan tampil di laporan semua orang.
	</p>
</section>
