<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Penanda Laporan Analitik (migrasi 115; dulu juga Laporan Pembeli Online; berlaku untuk semua kanal / Offline / Online, migrasi 118) + grafik
 * sebelum / sesudah (_online_banding.php). Variabel: $markers (di periode), $marker (terpilih | NULL; NULL juga tanpa analitik.dampak),
 * $marker_items (kode => nama), $url (tautan Laporan + periode & kanal), $can_mark (tambah & hapus), $can_impact (Lihat dampak),
 * $scope_default (pilihan awal Berlaku untuk), $groups (grup kanal yang boleh dilihat — pilihan Berlaku untuk selain Semua);
 * lihat juga _online_banding.
 */
$kinds = Online_marker_model::KINDS;
$tone  = array('harga' => 'bg-accent-soft text-accent-strong', 'promo' => 'bg-amber-100 text-amber-900',
	'kampanye' => 'bg-brand-mint-100 text-brand-mint-800', 'lain' => 'bg-line-100 text-ink-700');
$when  = function ($m) {
	$d = function ($t) { return tanggal_indo($t, 'short').' '.date('Y', strtotime($t)); };
	return $d($m['mulai']).($m['sampai'] && $m['sampai'] !== $m['mulai'] ? ' – '.$d($m['sampai']) : '');
};
$item  = function ($k) use ($marker_items) { return $k === NULL ? 'semua barang' : html_escape(isset($marker_items[$k]) ? $marker_items[$k] : $k); };
$scope = array(Sales_channel::ALL => 'Semua kanal') + Sales_channel::GROUPS;
$link  = function ($m, $on) use ($url, $can_impact) {
	$name = html_escape($m['judul']);
	return $can_impact ? '<a href="'.$url(array('penanda' => $m['id'])).'#online-an-compare" class="font-medium text-ink-900 hover:text-accent-strong" '
		.($on ? 'aria-current="true"' : '').'>'.$name.'</a>' : '<span class="font-medium text-ink-900">'.$name.'</span>';
};
?>
<section class="<?= UI_CARD ?> min-w-0" aria-labelledby="online-an-marks-title" data-online-marks>
	<div class="flex flex-wrap items-baseline gap-x-3 border-b border-line-200 px-5 py-4">
		<h2 id="online-an-marks-title" class="text-base font-semibold text-ink-900">Penanda</h2>
		<p class="text-sm text-ink-600" data-online-marks-count><?= $markers ? angka(count($markers)).' di periode ini' : 'harga, promo, kampanye' ?></p>
	</div>
	<?php if ( ! $markers): ?>
		<div class="px-5 pt-4 text-sm text-ink-600" data-online-marks-empty>
			<p>Belum ada penanda di periode ini.</p>
			<p class="mt-2 rounded-md bg-paper px-3 py-2 text-xs">Contoh: <span class="font-medium text-ink-900">Harga Acne Gel naik 10%</span> mulai
				tanggal berlaku — lalu lihat apakah pesanan sesudahnya turun.</p>
		</div>
	<?php else: ?>
		<ul class="divide-y divide-line-100">
			<?php foreach ($markers as $m): $on = $marker && (int) $marker['id'] === (int) $m['id']; ?>
				<li class="flex items-start justify-between gap-2 border-l-4 py-3 pl-4 pr-3 <?= $on ? 'border-accent bg-paper' : 'border-transparent' ?>"
					data-online-mark="<?= $m['id'] ?>">
					<div class="min-w-0">
						<p class="flex flex-wrap items-center gap-x-2 gap-y-1"><span class="rounded px-1.5 py-0.5 text-xs font-semibold <?= $tone[$m['jenis']] ?>"><?=
							$kinds[$m['jenis']] ?></span><?= $link($m, $on) ?></p>
						<p class="mt-1 text-xs text-ink-600"><?= $when($m) ?> · <?= $item($m['kode_barang']) ?> · <span data-online-mark-scope="<?= $m['berlaku'] ?>"><?=
							$scope[$m['berlaku']] ?></span> · <?= html_escape($m['pembuat'] ?: 'akun terhapus') ?></p>
					</div>
					<?php if ($can_impact || $can_mark): ?>
					<details class="relative shrink-0 print:hidden" data-pop="penanda-<?= $m['id'] ?>" data-online-mark-menu>
						<summary class="grid h-11 w-11 cursor-pointer list-none place-items-center rounded-md text-ink-600 hover:bg-line-100 hover:text-ink-900
							mouse:lg:h-8 mouse:lg:w-8 [&::-webkit-details-marker]:hidden" aria-label="Pilihan untuk <?= html_escape($m['judul']) ?>"><?= icon('dots') ?></summary>
						<div class="absolute right-0 z-10 mt-1 w-44 rounded-md border border-line-300 bg-white py-1 shadow-lg">
							<?php if ($can_impact): ?><a href="<?= $url(array('penanda' => $m['id'])) ?>#online-an-compare" class="flex min-h-11 items-center gap-2 px-3
								text-sm text-ink-900 hover:bg-paper mouse:lg:min-h-9"><?= icon('chart', 'h-4 w-4') ?> Lihat dampak</a><?php endif; ?>
							<?php if ($can_mark): ?><button type="button" class="flex min-h-11 w-full items-center gap-2 px-3 text-sm text-red-700 hover:bg-red-50 mouse:lg:min-h-9"
								data-confirm="Hapus penanda ini?" data-confirm-title="Hapus penanda" data-confirm-ok="Hapus"
								data-confirm-url="analitik/laporan/hapus_penanda" data-confirm-data='<?= json_attr(array('id' => (int) $m['id'])) ?>'
								data-online-mark-drop><?= icon('trash', 'h-4 w-4') ?> Hapus</button><?php endif; ?>
						</div>
					</details>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
	<?php if ($can_mark): ?>
	<details class="print:hidden" data-online-mark-add>
		<summary class="mx-5 my-4 flex min-h-11 cursor-pointer list-none items-center justify-center gap-2 rounded-md border border-dashed border-line-500 px-3
			text-sm font-semibold text-accent-strong transition-colors hover:bg-paper [&::-webkit-details-marker]:hidden">
			<?= icon('plus', 'h-4 w-4') ?> Tambah penanda</summary>
		<form action="<?= site_url('analitik/laporan/penanda') ?>" data-ajax-form novalidate class="grid gap-4 px-5 pb-5 sm:grid-cols-2 xl:grid-cols-1">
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
			<div data-field>
				<label for="mark-berlaku" class="<?= UI_LABEL ?>">Berlaku untuk</label>
				<select id="mark-berlaku" name="berlaku" class="<?= UI_INPUT ?>">
					<?php foreach (array_intersect_key($scope, array_flip(array_merge(array(Sales_channel::ALL), $groups))) as $k => $text): ?><option value="<?= $k ?>" <?= $k === $scope_default ? 'selected' : '' ?>><?= $text ?></option><?php endforeach; ?>
				</select>
			</div>
			<div data-field>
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
	<?php endif; ?>
</section>

<?php if ($marker) $this->load->view('pdc/_online_banding', compact('url')); ?>
