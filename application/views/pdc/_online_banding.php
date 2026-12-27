<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Dampak penanda "Apa yang terjadi setelah …?" — pesanan harian sebelum & sesudah satu penanda (Laporan Pembeli Online & Laporan
 * Analitik, butuh helper chart); revisi UI PR H: pemilih penanda, angka di batang, arsir masa harga berlaku, panel kesimpulan
 * (Online_marker_model::verdict); Analitik PR 2A: batang bertumpuk Offline (mint) / Online (mawar), omzet disembunyikan bila Retail ikut.
 * Variabel: $marker, $cmp (Online_marker_model::compare), $hari (DAYS), $abaikan, $mark_base & $mark_keep (alamat & query form
 * Bandingkan), dari _online_penanda: $url, $when, $item, $tone. Warna batang tidak berdiri sendiri: garis penanda, arsir, keterangan, dan angka per hari (fokus / sentuh) ikut menjelaskan.
 */
$M      = 'Online_marker_model';
$s      = $cmp['sum'];
$days   = $cmp['days'];
$keys   = array_keys($days);
$story  = $M::story($s['ubah']);
$v      = $M::verdict($marker, $cmp);
$ticks  = chart_ticks(max(4, max(array_column($days, 'pesanan'))), 4);
$top    = end($ticks);
$at     = array_flip($keys);
$pos    = function ($d) use ($at, $keys) { return $at[$d] / count($keys) * 100; };
$marks  = array_values(array_filter($cmp['marks'], function ($m) use ($at) { return isset($at[$m['mulai']]); }));
// masa berlaku perubahan harga yang punya tanggal selesai, dipotong ke rentang grafik
$bands  = array_filter(array_map(function ($m) use ($keys) {
	$a = max($m['mulai'], reset($keys));
	$b = min($m['sampai'], end($keys));
	return $m['jenis'] === 'harga' && $m['sampai'] && $a <= $b ? array($a, $b) : NULL;
}, $cmp['marks']));
$promos = array_filter($cmp['marks'], function ($m) use ($marker) { return $m['jenis'] === 'promo' && $m['id'] != $marker['id']; });
$skip   = array_count_values(array_filter(array_column($days, 'abaikan'), 'strlen'));
$side   = function ($after) use ($days) {
	return array_keys(array_filter($days, function ($r) use ($after) { return $r['sesudah'] === $after && $r['abaikan'] === ''; }));
};
$line   = array('harga' => 'border-accent-strong text-accent-strong', 'promo' => 'border-amber-600 text-amber-800',
	'kampanye' => 'border-brand-mint-700 text-brand-mint-800', 'lain' => 'border-ink-500 text-ink-700');
$hatch  = 'bg-[repeating-linear-gradient(135deg,theme(colors.amber.500)_0_2px,theme(colors.amber.100)_2px_6px)]';
$fresh  = 'bg-[repeating-linear-gradient(135deg,theme(colors.line.500)_0_2px,theme(colors.line.100)_2px_6px)]';
$bars   = array('' => 'bg-brand-pink-300 ring-1 ring-inset ring-brand-pink-500', 'promo' => $hatch, 'harga' => 'bg-line-300',
	'sepi' => $fresh, 'belum' => $fresh, 'nanti' => '');
$groups = Sales_channel::groups($cmp['channels']);
$stack  = count($groups) > 1;
$retail = in_array('retail', $cmp['channels'], TRUE);   // nilai LogBook bukan omzet langsung — omzet & rata-rata per pesanan tidak tampil
$hue    = array('offline' => array('bg-brand-mint-300', 'bg-brand-mint-700'), 'online' => array($bars[''], 'bg-accent'));
$word   = function ($p) { return $p === NULL ? 'belum ada pembanding' : ($p ? ($p < 0 ? 'turun ' : 'naik ').abs($p).'%' : 'hampir sama'); };
$split  = $stack ? implode(', ', array_map(function ($g) use ($s, $word) { return Sales_channel::GROUPS[$g].' '.$word($s['ubah'][$g]); },
	$groups)).'.' : '';
$src    = array_filter(array(in_array('retail', $cmp['channels'], TRUE) ? 'LogBook BA (Retail)' : '',
	in_array('pdc', $cmp['channels'], TRUE) ? 'transaksi kasir Primaderma Center' : '', Sales_channel::scope('online', $cmp['channels'])
	? 'pesanan online Jubelio yang Selesai dan yang masih diproses atau dikirim (pesanan batal tidak dihitung)' : ''));
$state  = array('harga' => 'tidak dibandingkan, harga lain berlaku', 'promo' => 'promo, diabaikan', 'sepi' => 'data belum lengkap',
	'belum' => 'hari ini, belum selesai', 'nanti' => 'belum lewat');
$num    = function ($x) { return str_replace('.', ',', (string) round($x, 1)); };
$move   = function ($p, $what) {
	if ($p === NULL) return '<span class="font-semibold text-ink-600">—</span> '.$what;
	$tone = $p < 0 ? 'text-red-700' : ($p > 0 ? 'text-brand-mint-800' : 'text-ink-700');
	return '<span class="font-semibold tabular '.$tone.'">'.($p < 0 ? '▼ ' : ($p > 0 ? '▲ ' : '')).abs($p).'%</span> '.$what;
};
$long   = date('j', strtotime($marker['mulai'])).' '.tanggal_indo($marker['mulai'], 'bulan');
$pcs    = $marker['kode_barang'] !== NULL;
$avg    = function ($k) use ($s) { return $s[$k]['pesanan'] > 0 ? rupiah_singkat($s[$k]['omzet'] / $s[$k]['pesanan']) : '—'; };
$pick   = function ($id) use ($url, $hari, $abaikan) {
	return $url(array('penanda' => $id, 'hari' => $hari === Online_marker_model::DAY ? '' : $hari, 'abaikan' => $abaikan ? '1' : ''));
};
$cards  = array('sebelum' => array('Sebelum', 'border-line-300 bg-white'), 'sesudah' => array('Sesudah', 'border-brand-pink-200 bg-accent-soft'));
$today  = date('Y-m-d');
?>
<section id="online-an-compare" class="<?= UI_CARD ?> min-w-0 xl:col-span-3" aria-labelledby="online-an-compare-title"
	data-online-compare="<?= $marker['id'] ?>">
	<div class="flex flex-wrap items-start justify-between gap-x-6 gap-y-3 border-b border-line-200 px-5 py-4">
		<div class="min-w-0">
			<p class="text-xs font-semibold uppercase tracking-wide text-accent-strong">Dampak penanda</p>
			<h2 id="online-an-compare-title" class="mt-0.5 text-lg font-semibold text-ink-900 text-balance">Apa yang terjadi setelah
				“<?= html_escape($marker['judul']) ?>”?</h2>
			<p class="mt-1 text-xs text-ink-600"><span class="rounded px-1.5 py-0.5 font-semibold <?= $tone[$marker['jenis']] ?>"><?=
				$M::KINDS[$marker['jenis']] ?></span> <?= $when($marker) ?> · <?= $item($marker['kode_barang']) ?></p>
		</div>
		<div class="flex min-w-0 flex-wrap items-center gap-x-4 gap-y-2 print:hidden">
			<?php if (count($cmp['marks']) > 1): ?>
				<nav class="<?= UI_TABS ?> max-w-full" aria-label="Pilih penanda" data-online-compare-marks>
					<?php foreach ($cmp['marks'] as $m): $on = $m['id'] == $marker['id']; ?>
						<a href="<?= $pick($m['id']) ?>#online-an-compare" class="<?= $on ? UI_TAB_ACTIVE : UI_TAB ?>" <?= $on ? 'aria-current="true"' : '' ?>
							data-online-compare-mark="<?= $m['id'] ?>"><?= html_escape($m['judul']) ?> · <?= tanggal_indo($m['mulai'], 'short') ?></a>
					<?php endforeach; ?>
				</nav>
			<?php endif; ?>
			<form method="get" action="<?= site_url($mark_base) ?>#online-an-compare" class="flex flex-wrap items-center gap-x-4 gap-y-2"
				data-online-compare-form>
				<?php foreach ($mark_keep + array('penanda' => $marker['id']) as $k => $x): ?>
					<input type="hidden" name="<?= html_escape($k) ?>" value="<?= html_escape($x) ?>"><?php endforeach; ?>
				<label for="online-compare-days" class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-ink-700">Bandingkan
					<select id="online-compare-days" name="hari" class="<?= UI_INPUT ?> w-auto max-w-full pr-9" data-autosubmit>
						<?php foreach ($M::DAYS as $n): ?>
							<option value="<?= $n ?>" <?= $n === $hari ? 'selected' : '' ?>><?= $n ?> hari sebelum &amp; sesudah</option>
						<?php endforeach; ?>
					</select></label>
				<?php if ($promos): ?>
					<label class="inline-flex min-h-11 cursor-pointer items-center gap-2 text-sm text-ink-700 mouse:lg:min-h-10">
						<input type="checkbox" name="abaikan" value="1" <?= $abaikan ? 'checked' : '' ?> data-autosubmit
							class="h-4 w-4 rounded border-line-500 text-accent focus:ring-accent">
						Abaikan <?= implode(', ', array_map(function ($m) { return tanggal_indo($m['mulai'], 'short').' ('.html_escape($m['judul']).')'; },
							$promos)) ?></label>
				<?php endif; ?>
			</form>
		</div>
	</div>

	<div class="grid lg:grid-cols-3">
		<div class="min-w-0 px-5 py-5 lg:col-span-2" data-online-compare-chart>
			<div class="ml-10 space-y-1" aria-hidden="true">
				<?php foreach ($marks as $m): $left = $pos($m['mulai']); ?>
					<div class="relative h-5"><span class="absolute top-0 whitespace-nowrap rounded border bg-white px-1.5 text-xs font-semibold <?=
						$line[$m['jenis']] ?> <?= $left >= 45 ? '-translate-x-full' : '' ?>" style="left: <?= $left ?>%" data-online-compare-flag="<?= $m['id'] ?>">
						<?= html_escape($m['judul']) ?></span></div>
				<?php endforeach; ?>
			</div>
			<div class="mt-1 flex gap-2">
				<div class="relative h-56 w-8 shrink-0 text-right text-xs text-viz-muted tabular" aria-hidden="true">
					<?php foreach ($ticks as $t): ?><span class="absolute right-0 translate-y-1/2" style="bottom: <?= $t / $top * 100 ?>%"><?=
						angka($t) ?></span><?php endforeach; ?>
				</div>
				<div class="min-w-0 flex-1">
					<div class="relative h-56">
						<?php foreach ($bands as $b): ?><div class="absolute inset-y-0 bg-brand-pink-50" style="left: <?= $pos($b[0]) ?>%; width: <?=
							($at[$b[1]] - $at[$b[0]] + 1) / count($keys) * 100 ?>%" aria-hidden="true" data-online-compare-band></div><?php endforeach; ?>
						<?php foreach ($ticks as $t): ?><div class="absolute inset-x-0 border-t <?= $t == 0 ? 'border-viz-axis' : 'border-viz-grid' ?>"
							style="bottom: <?= $t / $top * 100 ?>%"></div><?php endforeach; ?>
						<div class="absolute inset-0 flex items-end gap-px sm:gap-0.5">
							<?php foreach ($days as $d => $r): $i = $at[$d]; $why = isset($state[$r['abaikan']]) ? ' · '.$state[$r['abaikan']] : '';
								$tip = tanggal_indo($d, 'short').' · '.angka($r['pesanan']).' pesanan'.($stack ? ' (Offline '.angka($r['offline']).', Online '
									.angka($r['online']).')' : '').($retail ? '' : ' · '.rupiah_singkat($r['omzet'])).$why;
								$edge = $i < 3 ? 'left-0' : ($i > count($days) - 4 ? 'right-0' : 'left-1/2 -translate-x-1/2'); ?>
								<div class="group relative flex h-full flex-1 flex-col items-center justify-end rounded-sm hover:bg-line-100/70
									focus:bg-line-100/70 focus:outline-none" tabindex="0" role="img" aria-label="<?= $tip ?>" data-online-compare-day="<?= $d ?>"
									data-skip="<?= $r['abaikan'] ?>">
									<?php if ($r['abaikan'] !== 'nanti'): ?><span class="mb-0.5 text-[10px] font-medium leading-none text-ink-700 tabular max-md:hidden"
										aria-hidden="true" data-online-compare-value><?= angka($r['pesanan']) ?></span><?php endif; ?>
									<div class="flex w-full max-w-[28px] flex-col-reverse overflow-hidden rounded-t <?= $r['abaikan'] === '' ? '' : $bars[$r['abaikan']] ?>"
										style="height: <?= $r['pesanan'] / $top * 100 ?>%"><?php if ($r['abaikan'] === '') foreach ($groups as $g): ?><span
										class="<?= $hue[$g][(int) $r['sesudah']] ?>" style="flex: <?= $r[$g] ?> 1 0"></span><?php endforeach; ?></div>
									<div class="pointer-events-none absolute bottom-full <?= $edge ?> z-10 mb-1 hidden whitespace-nowrap rounded-md border
										border-line-200 bg-white px-2 py-1 text-xs font-medium text-ink-900 shadow-lg group-hover:block group-focus:block"
										aria-hidden="true"><?= $tip ?></div>
								</div>
							<?php endforeach; ?>
						</div>
						<?php foreach ($marks as $k => $m): ?>
							<div class="pointer-events-none absolute bottom-0 border-l-2 border-dashed <?= $line[$m['jenis']] ?>" aria-hidden="true"
								style="left: <?= $pos($m['mulai']) ?>%; top: -<?= (count($marks) - $k) * 24 ?>px"></div>
						<?php endforeach; ?>
					</div>
					<div class="mt-2 flex gap-px overflow-hidden text-xs text-viz-muted tabular sm:gap-0.5" aria-hidden="true">
						<?php foreach ($keys as $i => $d): $mark = $d === $marker['mulai']; ?>
							<div class="min-w-0 flex-1 whitespace-nowrap text-center <?= $mark ? 'font-semibold text-ink-900' : '' ?>
								<?= $i % 2 && ! $mark ? 'max-sm:invisible' : '' ?>"><?= $d === $today && $d === end($keys) ? '<span class="max-lg:hidden">hari ini</span><span class="lg:hidden">'
								.date('j', strtotime($d)).'</span>' : date('j', strtotime($d)) ?></div>
						<?php endforeach; ?>
					</div>
				</div>
			</div>
			<p class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-xs text-ink-700" data-online-compare-legend>
				<?php foreach ($groups as $g): ?><span data-online-compare-group="<?= $g ?>"><?php foreach ($hue[$g] as $c): ?><span class="mr-1 inline-block h-2.5 w-2.5
					rounded-sm align-middle <?= $c ?>"></span><?php endforeach; ?><?= $stack ? Sales_channel::GROUPS[$g].': ' : '' ?>pudar = sebelum,
					penuh = sesudah</span><?php endforeach; ?>
				<?php if (isset($skip['sepi']) || isset($skip['belum'])): ?><span><span class="mr-1 inline-block h-2.5 w-2.5 rounded-sm align-middle <?=
					$fresh ?>"></span><?= isset($skip['sepi']) ? 'Data belum lengkap' : 'Hari ini (belum selesai)' ?></span><?php endif; ?>
				<?php if (isset($skip['harga'])): ?><span><span class="mr-1 inline-block h-2.5 w-2.5 rounded-sm bg-line-300 align-middle"></span>Tidak
					dibandingkan (harga lain berlaku)</span><?php endif; ?>
				<?php if (isset($skip['promo'])): ?><span><span class="mr-1 inline-block h-2.5 w-2.5 rounded-sm align-middle <?= $hatch ?>"></span>Hari
					promo, diabaikan</span><?php endif; ?>
				<?php if ($bands): ?><span><span class="mr-1 inline-block h-2.5 w-2.5 rounded-sm border border-brand-pink-200 bg-brand-pink-50
					align-middle"></span>Perubahan harga berlaku</span><?php endif; ?>
			</p>
		</div>

		<div class="border-t border-line-200 px-5 py-5 lg:border-l lg:border-t-0" data-online-compare-verdict="<?= $v['ok'] ? 'ya' : 'belum' ?>">
			<span class="inline-block rounded px-2 py-0.5 text-xs font-semibold <?= $v['ok'] ? 'bg-brand-mint-100 text-brand-mint-800'
				: 'bg-amber-100 text-amber-900' ?>"><?= $v['ok'] ? 'Sudah bisa disimpulkan' : 'Belum bisa disimpulkan' ?></span>
			<p class="mt-2 text-xl font-semibold text-ink-900 text-balance" data-online-compare-headline><?= $v['ok']
				? 'Setelah '.$long.', pesanan per hari '.$story['pesanan'].'.' : $v['title'] ?></p>
			<p class="mt-1 text-sm text-ink-700" data-online-compare-story><?= $v['ok'] ? trim($split.' '.$story['omzet']) : $v['text'] ?></p>

			<div class="mt-4 grid grid-cols-2 gap-3" data-online-compare-sum>
				<?php foreach ($cards as $k => $c): $list = $side($k === 'sesudah'); ?>
					<div class="min-w-0 rounded-lg border p-3 <?= $c[1] ?>" data-online-compare-side="<?= $k ?>">
						<p class="text-xs text-ink-700"><?= $c[0] ?> · <?= $list ? rentang_tanggal(reset($list), end($list)) : 'belum ada hari' ?></p>
						<p class="mt-1 text-2xl font-semibold text-ink-900 tabular"><?= $list ? $num($s[$k]['pesanan']) : '—' ?></p>
						<p class="text-xs text-ink-600">pesanan/hari<?= $list && ! $retail ? ' · <span class="whitespace-nowrap">'.rupiah_singkat($s[$k]['omzet']).'</span>/hari' : '' ?><?=
							$pcs && $list ? ' · '.$num($s[$k]['qty']).' pcs' : '' ?> · <?= angka(count($list)) ?> hari lengkap</p>
						<?php if ($stack && $list): ?><p class="mt-1 text-xs text-ink-700" data-online-compare-split><?= implode(' · ', array_map(function ($g) use ($s, $k, $num) {
							return Sales_channel::GROUPS[$g].' '.$num($s[$k][$g]); }, $groups)) ?></p><?php endif; ?>
					</div>
				<?php endforeach; ?>
			</div>
			<?php if ($v['ok']): ?>
				<div class="mt-3 rounded-lg border border-line-300 p-3" data-online-compare-side="ubah">
					<p class="text-xs text-ink-700">Perubahan</p>
					<p class="mt-1" data-online-compare-stat="pesanan"><?= $move($s['ubah']['pesanan'], 'pesanan') ?></p>
					<?php if ($stack) foreach ($groups as $g): ?><p data-online-compare-stat="<?= $g ?>"><?= $move($s['ubah'][$g], 'pesanan '
						.strtolower(Sales_channel::GROUPS[$g])) ?></p><?php endforeach; ?>
					<?php if ( ! $retail): ?><p data-online-compare-stat="omzet"><?= $move($s['ubah']['omzet'], 'omzet') ?></p><?php endif; ?>
					<?php if ($pcs): ?><p data-online-compare-stat="qty"><?= $move($s['ubah']['qty'], 'pcs barang') ?></p><?php endif; ?>
					<?php if ( ! $retail): ?><p class="mt-1 text-xs text-ink-600">Rata-rata per pesanan <?= $avg('sebelum') ?> → <?= $avg('sesudah') ?></p><?php endif; ?>
				</div>
			<?php endif; ?>

			<ul class="mt-4 space-y-2 text-sm" data-online-compare-checks>
				<?php foreach ($v['checks'] as $c): ?>
					<li class="flex items-start gap-2 <?= $c[0] ? 'text-ink-700' : 'text-ink-900' ?>" data-online-compare-check="<?= $c[0] ? 'ya' : 'tidak' ?>">
						<?= icon($c[0] ? 'check' : 'x', 'mt-0.5 h-4 w-4 shrink-0 '.($c[0] ? 'text-brand-mint-700' : 'text-red-700')) ?>
						<span><span class="sr-only"><?= $c[0] ? 'Terpenuhi: ' : 'Belum: ' ?></span><?= html_escape($c[1]) ?></span></li>
				<?php endforeach; ?>
			</ul>
			<?php if ( ! $v['ok']): ?>
				<p class="mt-3 text-xs text-ink-600">Kesimpulan baru ditampilkan kalau minimal <?= $M::MIN_DAYS ?> hari sebelum &amp; sesudah sudah
					lengkap dan tidak ada kejadian lain yang tumpang tindih.</p>
			<?php endif; ?>
		</div>
	</div>

	<p class="border-t border-line-200 px-5 py-3 text-xs text-ink-600" data-online-compare-note>
		Dihitung <?= angka($s['sebelum']['hari']) ?> hari sebelum &amp; <?= angka($s['sesudah']['hari']) ?> hari sesudah<?=
		isset($skip['harga']) ? ' · '.angka($skip['harga']).' hari tidak dibandingkan karena ada perubahan harga lain' : '' ?><?=
		isset($skip['promo']) ? ' · '.angka($skip['promo']).' hari promo diabaikan' : '' ?><?=
		isset($skip['sepi']) ? ' · '.angka($skip['sepi']).' hari data belum lengkap' : '' ?><?=
		isset($skip['belum']) ? ' · hari ini belum dihitung' : '' ?><?=
		isset($skip['nanti']) ? ' · '.angka($skip['nanti']).' hari belum lewat' : '' ?>.
		Dari <?= implode(', ', $src) ?>. Penanda dibuat Admin, Manager Retail, Manager PE &amp; PE dan tampil di laporan semua yang melihat kanalnya.
	</p>
</section>
