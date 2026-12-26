<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Penanda & grafik sebelum / sesudah, Laporan Pembeli Online (migrasi 115, seri v2 PR 5). Variabel: $markers (di periode), $marker
 * (?penanda= | NULL), $cmp (Online_marker_model::compare), $abaikan, $marker_items (kode => nama), $url (tautan Laporan + periode & kanal),
 * $query, $f.
 */
$kinds = Online_marker_model::KINDS;
$tone  = array('harga' => 'bg-amber-100 text-amber-900', 'promo' => 'bg-accent-soft text-accent-strong',
	'kampanye' => 'bg-brand-mint-100 text-brand-mint-800', 'lain' => 'bg-line-100 text-ink-700');
$when  = function ($m) {
	$d = function ($t) { return tanggal_indo($t, 'short').' '.date('Y', strtotime($t)); };
	return $d($m['mulai']).($m['sampai'] && $m['sampai'] !== $m['mulai'] ? ' – '.$d($m['sampai']) : '');
};
$item  = function ($k) use ($marker_items) { return $k === NULL ? 'semua barang' : html_escape(isset($marker_items[$k]) ? $marker_items[$k] : $k); };
$num   = function ($v) { return str_replace('.', ',', (string) round($v, 1)); };
$diff  = function ($p) {
	if ($p === NULL) return '<span class="text-ink-500">—</span>';
	return '<span class="font-semibold '.($p < 0 ? 'text-red-700' : 'text-brand-mint-800').'">'.($p > 0 ? '+' : '').$p.'%</span>';
};
?>
<section class="<?= UI_CARD ?> min-w-0" aria-labelledby="online-an-marks-title" data-online-marks>
	<div class="border-b border-line-200 px-5 py-4">
		<h2 id="online-an-marks-title" class="text-base font-semibold text-ink-900">Penanda</h2>
		<p class="text-sm text-ink-600">Kenaikan harga, promo, atau kampanye di periode ini. Pilih satu untuk melihat pesanan 14 hari
			sebelum &amp; sesudahnya.</p>
	</div>
	<?php if ( ! $markers): ?>
		<div class="px-5 pt-4 text-sm text-ink-600" data-online-marks-empty>
			<p>Belum ada penanda di periode ini.</p>
			<p class="mt-2 rounded-md bg-paper px-3 py-2 text-xs">Contoh: <span class="font-medium text-ink-900">Harga Acne Gel naik 10%</span> mulai
				tanggal berlaku — lalu lihat apakah pesanan 14 hari sesudahnya turun.</p>
		</div>
	<?php else: ?>
		<ul class="divide-y divide-line-100">
			<?php foreach ($markers as $m): $on = $marker && (int) $marker['id'] === (int) $m['id']; ?>
				<li class="flex flex-wrap items-center justify-between gap-3 px-5 py-3 <?= $on ? 'bg-paper' : '' ?>" data-online-mark="<?= $m['id'] ?>">
					<div class="min-w-0">
						<span class="rounded px-1.5 py-0.5 text-xs font-semibold <?= $tone[$m['jenis']] ?>"><?= $kinds[$m['jenis']] ?></span>
						<a href="<?= $url(array('penanda' => $m['id'])) ?>#online-an-compare" class="ml-1 font-medium text-ink-900 hover:text-accent-strong"
							<?= $on ? 'aria-current="true"' : '' ?>><?= html_escape($m['judul']) ?></a>
						<p class="text-xs text-ink-600"><?= $when($m) ?> · <?= $item($m['kode_barang']) ?> · <?= html_escape($m['pembuat'] ?: 'akun terhapus') ?></p>
					</div>
					<button type="button" class="<?= UI_BTN_TEXT ?> text-red-700 print:hidden" data-confirm="Hapus penanda ini?" data-confirm-title="Hapus penanda"
						data-confirm-ok="Hapus" data-confirm-url="pdc/online/laporan/hapus_penanda" data-confirm-data='<?= json_attr(array('id' => (int) $m['id'])) ?>'
						data-online-mark-drop><?= icon('trash', 'h-4 w-4') ?> Hapus</button>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
	<details class="print:hidden" data-online-mark-add>
		<summary class="mx-5 my-4 flex min-h-11 cursor-pointer list-none items-center justify-center gap-2 rounded-md border border-dashed border-line-500 px-3
			text-sm font-semibold text-accent-strong transition-colors hover:bg-paper [&::-webkit-details-marker]:hidden">
			<?= icon('plus', 'h-4 w-4') ?> Tambah penanda</summary>
		<form action="<?= site_url('pdc/online/laporan/penanda') ?>" data-ajax-form novalidate class="grid gap-4 px-5 pb-5 sm:grid-cols-2 xl:grid-cols-1">
			<div data-field>
				<label for="mark-jenis" class="<?= UI_LABEL ?>">Jenis</label>
				<select id="mark-jenis" name="jenis" class="<?= UI_INPUT ?>">
					<?php foreach ($kinds as $k => $text): ?><option value="<?= $k ?>"><?= $text ?></option><?php endforeach; ?>
				</select>
			</div>
			<div class="sm:col-span-2 xl:col-span-1" data-field>
				<label for="mark-judul" class="<?= UI_LABEL ?>">Judul</label>
				<input id="mark-judul" name="judul" type="text" maxlength="120" required class="<?= UI_INPUT ?>" placeholder="Mis. Harga Acne Gel naik 10%">
			</div>
			<div data-field>
				<label for="mark-mulai" class="<?= UI_LABEL ?>">Mulai</label>
				<input id="mark-mulai" name="mulai" type="date" required value="<?= date('Y-m-d') ?>" class="<?= UI_INPUT ?>">
			</div>
			<div data-field>
				<label for="mark-sampai" class="<?= UI_LABEL ?>">Selesai <span class="font-normal text-ink-600">(promo)</span></label>
				<input id="mark-sampai" name="sampai" type="date" class="<?= UI_INPUT ?>">
			</div>
			<div class="sm:col-span-2 xl:col-span-1" data-field>
				<label for="mark-barang" class="<?= UI_LABEL ?>">Barang</label>
				<select id="mark-barang" name="kode_barang" class="<?= UI_INPUT ?>">
					<option value="">Semua barang</option>
					<?php foreach ($marker_items as $k => $text): ?><option value="<?= html_escape($k) ?>"><?= html_escape($text) ?></option><?php endforeach; ?>
				</select>
			</div>
			<div class="flex items-end sm:col-span-2 xl:col-span-1">
				<button type="submit" class="<?= UI_BTN_PRIMARY ?>" data-online-mark-save>Simpan penanda</button>
			</div>
		</form>
	</details>
</section>

<?php if ($marker): $s = $cmp['sum']; $days = $cmp['days']; $top = max(1, max(array_column($days, 'pesanan')));
	$skipped = array_count_values(array_filter(array_column($days, 'abaikan'), 'strlen')); ?>
<section id="online-an-compare" class="<?= UI_CARD ?> min-w-0 xl:col-span-3" aria-labelledby="online-an-compare-title" data-online-compare="<?= $marker['id'] ?>">
	<div class="flex flex-wrap items-start justify-between gap-3 border-b border-line-200 px-5 py-4">
		<div class="min-w-0">
			<h2 id="online-an-compare-title" class="text-base font-semibold text-ink-900">Sebelum &amp; sesudah: <?= html_escape($marker['judul']) ?></h2>
			<p class="text-sm text-ink-600"><?= $kinds[$marker['jenis']] ?> · <?= $when($marker) ?> · <?= $item($marker['kode_barang']) ?>.
				Rata-rata per hari, 14 hari sebelum vs 14 hari mulai tanggal penanda.</p>
		</div>
		<form method="get" action="<?= site_url('pdc/online/laporan') ?>#online-an-compare" class="print:hidden">
			<?php foreach ($query + array_filter(array('kanal' => $f['kanal']), 'strlen') + array('penanda' => $marker['id']) as $k => $v): ?>
				<input type="hidden" name="<?= html_escape($k) ?>" value="<?= html_escape($v) ?>"><?php endforeach; ?>
			<label class="inline-flex min-h-11 cursor-pointer items-center gap-2 text-sm text-ink-700 mouse:lg:min-h-8">
				<input type="checkbox" name="abaikan" value="1" <?= $abaikan ? 'checked' : '' ?> data-autosubmit class="h-4 w-4 rounded border-line-500 text-accent focus:ring-accent">
				Abaikan hari promo lain</label>
		</form>
	</div>
	<dl class="grid grid-cols-1 gap-4 px-5 py-4 sm:grid-cols-3" data-online-compare-sum>
		<?php foreach (array('pesanan' => 'Pesanan per hari', 'omzet' => 'Omzet per hari') + ($marker['kode_barang'] ? array('qty' => 'Pcs barang per hari') : array()) as $k => $label): ?>
			<div data-online-compare-stat="<?= $k ?>">
				<dt class="text-sm text-ink-600"><?= $label ?></dt>
				<dd class="mt-1 text-lg font-semibold tabular text-ink-900">
					<?= $k === 'omzet' ? rupiah_singkat($s['sebelum'][$k]) : $num($s['sebelum'][$k]) ?> → <?= $k === 'omzet' ? rupiah_singkat($s['sesudah'][$k]) : $num($s['sesudah'][$k]) ?>
					<span class="text-sm"><?= $diff($s['ubah'][$k]) ?></span></dd>
			</div>
		<?php endforeach; ?>
	</dl>
	<div class="px-5" role="img" aria-label="Pesanan online per hari, 14 hari sebelum dan sesudah penanda" data-online-compare-bars>
		<div class="flex h-32 items-end gap-0.5 border-b border-line-300">
			<?php foreach ($days as $d => $r): ?>
				<span class="flex-1 rounded-t <?= $r['abaikan'] ? 'bg-line-200' : ($r['sesudah'] ? 'bg-accent' : 'bg-ink-500') ?>"
					style="height: <?= max(2, round($r['pesanan'] * 100 / $top)) ?>%" title="<?= tanggal_indo($d, 'short') ?>: <?= angka($r['pesanan']) ?> pesanan<?= $r['abaikan'] === 'promo' ? ' (promo, diabaikan)' : '' ?>"
					data-online-compare-day="<?= $d ?>" data-skip="<?= $r['abaikan'] ?>"></span>
			<?php endforeach; ?>
		</div>
		<div class="mt-1 flex justify-between text-xs text-ink-600">
			<span><?= tanggal_indo(array_keys($days)[0], 'short') ?></span><span class="font-semibold text-accent-strong">▲ <?= tanggal_indo($marker['mulai'], 'short') ?></span>
			<span><?= tanggal_indo(array_keys($days)[count($days) - 1], 'short') ?></span>
		</div>
	</div>
	<p class="px-5 py-4 text-xs text-ink-600" data-online-compare-note>
		<span class="mr-1 inline-block h-2.5 w-2.5 rounded-sm bg-ink-500 align-middle"></span>sebelum
		<span class="ml-2 mr-1 inline-block h-2.5 w-2.5 rounded-sm bg-accent align-middle"></span>sesudah
		<span class="ml-2 mr-1 inline-block h-2.5 w-2.5 rounded-sm bg-line-200 align-middle"></span>tidak dihitung.
		Dihitung <?= angka($s['sebelum']['hari']) ?> hari sebelum &amp; <?= angka($s['sesudah']['hari']) ?> hari sesudah<?=
		isset($skipped['promo']) ? ' · '.angka($skipped['promo']).' hari promo lain diabaikan' : '' ?><?=
		isset($skipped['nanti']) ? ' · '.angka($skipped['nanti']).' hari belum lewat' : '' ?>.
	</p>
</section>
<?php endif; ?>
