<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * View CRUD generik untuk data master.
 * $cfg: title, subtitle, entity, columns[], fields[], rows[], filters[], stats[], wide, note, photo (produk: thumbnail = tombol foto untuk Admin)
 * columns[]: key, label, type, more (TRUE = kolom sekunder — di kartu HP/tablet terlipat di balik "Info lainnya")
 */
$entity  = $cfg['entity'];
$actions = '<a href="'.site_url('master/export/'.$cfg['key']).'" class="'.UI_BTN.'">'.icon('download', 'h-4 w-4').' Ekspor Excel</a>'
          .'<button type="button" class="'.UI_BTN_PRIMARY.'" data-modal-open="#crud-modal" data-title="Tambah '.html_escape($entity).'" data-submit-label="Simpan">'.icon('plus', 'h-4 w-4').' Tambah '.html_escape($entity).'</button>';

$render_cell = function ($col, $row) use ($cfg) {
	$v = $row['cells'][$col['key']];
	switch ($col['type'])
	{
		case 'product':
			// array(nama, URL foto | NULL) — thumbnail foto produk (migrasi 056); Admin: thumbnail membuka modal foto (lencana kamera)
			$thumb = product_thumb($v[1], 'h-11 w-11');
			if ($cfg['photo']) $thumb = '<button type="button" class="relative shrink-0 rounded-md transition-opacity hover:opacity-80 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent focus-visible:ring-offset-2" title="Atur foto produk" aria-label="Foto '.html_escape($row['name']).'"'
				.' data-modal-open="#photo-modal" data-title="Foto produk" data-product-photo="'.json_attr($row['photo'] + array('name' => $row['name'])).'">'.$thumb
				.'<span class="absolute -bottom-1 -right-1 grid h-5 w-5 place-items-center rounded-full bg-white text-ink-700 shadow-sm ring-1 ring-line-300">'.icon('camera', 'h-3 w-3').'</span></button>';
			return '<div class="flex items-center gap-3">'.$thumb.'<p class="font-medium text-ink-900">'.html_escape($v[0]).'</p></div>';
		case 'title':
			return '<p class="font-medium text-ink-900">'.html_escape($v).'</p>'
				.( ! empty($col['sub']) ? '<p class="mt-0.5 line-clamp-1 text-xs text-ink-600">'.html_escape($row['cells'][$col['sub']]).'</p>' : '');
		case 'person':
			return '<div class="flex items-center gap-3">'.avatar($v).'<div class="min-w-0"><p class="font-medium text-ink-900">'.html_escape($v).'</p>'
				.( ! empty($col['sub']) ? '<p class="truncate text-xs text-ink-600">'.html_escape($row['cells'][$col['sub']]).'</p>' : '').'</div></div>';
		case 'code':
			return '<span class="rounded bg-line-100 px-1.5 py-0.5 font-mono text-xs text-ink-700">'.html_escape($v).'</span>';
		case 'number':
			return '<span class="tabular text-ink-700">'.html_escape($v).'</span>';
		case 'status':
			return status_badge($v);
		case 'jenis':
			return type_badge($v);
		case 'stock':
			list($qty, $unit, $st) = $v;
			return '<div class="flex items-center gap-2 whitespace-nowrap"><span class="font-medium tabular text-ink-900">'.$qty.'</span><span class="text-xs text-ink-500">'.html_escape($unit).'</span>'
				.($st !== 'Aman' ? status_badge($st) : '').'</div>';
		case 'price':
			// array(harga, jenis) — produk Jual tanpa harga ditandai karena nilai penjualannya tidak terhitung
			list($harga, $jenis) = $v;
			if ($harga !== NULL) return '<span class="tabular text-ink-700">'.rupiah($harga).'</span>';
			return $jenis === 'Jual'
				? '<span class="inline-flex items-center gap-1 rounded-full bg-brand-peach-50 px-2 py-0.5 text-xs font-medium text-brand-peach-800 ring-1 ring-inset ring-brand-peach-700/20">'.icon('warning', 'h-3.5 w-3.5').'Belum diisi</span>'
				: '<span class="text-xs text-ink-500">—</span>';
		case 'stock_total':
			// array(total stok, satuan, jumlah toko menipis[, belum ada di wilayah TL[, label bila produk tanpa stok]])
			list($qty, $unit, $low) = $v;
			if ( ! empty($v[4]))
			{
				return '<span class="whitespace-nowrap text-xs text-ink-600">'.html_escape($v[4]).'</span>';
			}
			if ( ! empty($v[3]))
			{
				return '<span class="whitespace-nowrap text-xs text-ink-500">Belum ada di wilayah</span>';
			}
			return '<div class="flex items-center gap-2 whitespace-nowrap"><span class="font-medium tabular text-ink-900">'.number_format($qty, 0, ',', '.').'</span><span class="text-xs text-ink-500">'.html_escape($unit).'</span>'
				.($low ? '<a href="'.site_url('stok').'" class="inline-flex min-h-11 items-center mouse:lg:min-h-0"><span class="inline-flex items-center gap-1 rounded-full bg-brand-peach-50 px-2 py-0.5 text-xs font-medium text-brand-peach-800 ring-1 ring-inset ring-brand-peach-700/20 hover:bg-brand-peach-100">'.icon('warning', 'h-3.5 w-3.5').$low.' toko menipis</span></a>' : '').'</div>';
		default:
			return '<span class="text-ink-700">'.html_escape($v).'</span>';
	}
};
?>

<?= page_header($cfg['title'], $cfg['subtitle'], $actions) ?>

<?php if ($cfg['stats']): ?>
<div class="mb-6 grid gap-4 <?= count($cfg['stats']) === 4 ? 'grid-cols-2 sm:grid-cols-4' : 'grid-cols-3' ?>">
	<?php foreach ($cfg['stats'] as $s): ?>
		<div class="<?= UI_CARD ?> p-4"><p class="text-sm text-ink-600"><?= html_escape($s['label']) ?></p><p class="mt-1 text-2xl font-semibold text-ink-900"><?= $s['value'] ?></p></div>
	<?php endforeach; ?>
</div>
<?php endif; ?>

<section class="<?= UI_CARD ?>">
	<!-- Cari selebar penuh di HP/tablet, filter berbagi baris; satu baris di desktop -->
	<div class="grid grid-cols-1 gap-2 border-b border-line-200 p-4 sm:grid-cols-2 md:grid-cols-3 xl:flex xl:items-center">
		<div class="relative sm:col-span-2 md:col-span-3 xl:flex-1">
			<span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-ink-500"><?= icon('search', 'h-4 w-4') ?></span>
			<input type="search" placeholder="Cari <?= strtolower(html_escape($entity)) ?>…" class="<?= UI_FILTER ?> pl-9" data-table-search="#crud-table" aria-label="Cari">
		</div>
		<?php foreach ($cfg['filters'] as $flt): ?>
			<select class="<?= UI_FILTER ?> xl:w-44" data-table-filter="#crud-table" data-filter-key="<?= $flt['key'] ?>" aria-label="<?= html_escape($flt['label']) ?>">
				<option value=""><?= html_escape($flt['label']) ?></option>
				<?php foreach ($flt['options'] as $o): ?><option><?= html_escape($o) ?></option><?php endforeach; ?>
			</select>
		<?php endforeach; ?>
	</div>

	<div class="<?= UI_TABLE_WRAP ?>">
		<table data-cards class="min-w-full divide-y divide-line-100 text-sm" id="crud-table">
			<thead class="bg-paper">
				<tr>
					<?php foreach ($cfg['columns'] as $col): ?>
						<th scope="col" <?= in_array($col['type'], array('title', 'product'), TRUE) ? 'data-card="title"' : ( ! empty($col['more']) ? 'data-card="more"' : '') ?> class="<?= UI_TH ?> <?= $col['type'] === 'number' ? 'text-right' : '' ?>"><?= html_escape($col['label']) ?></th>
					<?php endforeach; ?>
					<th scope="col" data-card="actions" class="<?= UI_TH ?>"><span class="sr-only">Aksi</span></th>
				</tr>
			</thead>
			<tbody class="divide-y divide-line-100">
				<?php foreach ($cfg['rows'] as $row): ?>
					<tr class="hover:bg-paper" data-row <?php foreach ($row['filters'] as $k => $v): ?>data-f-<?= $k ?>="<?= html_escape($v) ?>" <?php endforeach; ?>>
						<?php foreach ($cfg['columns'] as $i => $col): ?>
							<td class="<?= UI_TD ?> <?= $col['type'] === 'number' ? 'text-right' : '' ?> <?= ($i === 0 && $cfg['wide']) || $col['type'] === 'product' ? 'min-w-[16rem]' : 'whitespace-nowrap' ?>"><?= $render_cell($col, $row) ?></td>
						<?php endforeach; ?>
						<td class="<?= UI_TD ?> whitespace-nowrap text-right">
							<button type="button" class="<?= UI_ICON_BTN ?>" title="Ubah" aria-label="Ubah <?= html_escape($row['name']) ?>"
								data-modal-open="#crud-modal" data-title="Ubah <?= html_escape($entity) ?>" data-submit-label="Simpan Perubahan" data-fill="<?= json_attr($row['fill']) ?>"><?= icon('pencil', 'h-4 w-4') ?></button>
							<?php if ( ! empty($row['lock'])): ?>
								<button type="button" class="<?= UI_ICON_BTN ?> cursor-not-allowed opacity-40" title="<?= html_escape($row['lock']) ?>" aria-label="Tidak bisa dihapus: <?= html_escape($row['lock']) ?>" data-toast-title><?= icon('trash', 'h-4 w-4') ?></button>
							<?php else: ?>
								<button type="button" class="<?= UI_ICON_BTN ?> hover:text-red-600" title="Hapus" aria-label="Hapus <?= html_escape($row['name']) ?>"
									data-confirm="<?= html_escape($row['name']) ?> akan dihapus permanen. Data yang sudah dipakai transaksi tidak bisa dihapus — nonaktifkan saja." data-confirm-title="Hapus <?= strtolower(html_escape($entity)) ?>?" data-confirm-ok="Hapus" data-confirm-url="master/hapus/<?= $cfg['key'] ?>/<?= (int) $row['id'] ?>" data-confirm-remove="tr"><?= icon('trash', 'h-4 w-4') ?></button>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				<tr class="hidden" data-empty-row><td colspan="<?= count($cfg['columns']) + 1 ?>"><?= empty_state('Tidak ada data', 'Tidak ada '.strtolower($entity).' yang cocok dengan pencarian.') ?></td></tr>
			</tbody>
		</table>
	</div>
	<p class="border-t border-line-200 px-5 py-3 text-sm text-ink-600"><span class="font-medium text-ink-700 tabular" data-table-count="#crud-table"><?= count($cfg['rows']) ?></span> <?= strtolower(html_escape($entity)) ?></p>
</section>

<!-- Modal tambah / ubah -->
<div id="crud-modal" class="fixed inset-0 z-50 hidden items-end justify-center bg-ink-900/40 p-4 sm:items-center" data-modal role="dialog" aria-modal="true" aria-labelledby="crud-title">
	<form class="flex max-h-[90vh] w-full max-w-lg flex-col rounded-lg bg-white shadow-xl" action="<?= site_url('master/simpan/'.$cfg['key']) ?>" data-ajax-form data-crud-form>
		<input type="hidden" name="id">
		<div class="flex items-center justify-between border-b border-line-200 px-5 py-4">
			<h3 id="crud-title" class="text-base font-semibold text-ink-900" data-modal-title>Tambah <?= html_escape($entity) ?></h3>
			<button type="button" class="<?= UI_ICON_BTN ?>" data-modal-close aria-label="Tutup"><?= icon('x', 'h-5 w-5') ?></button>
		</div>
		<div class="scrollbar-thin grid grid-cols-1 gap-4 overflow-y-auto px-5 py-4 sm:grid-cols-2">
			<?php foreach ($cfg['fields'] as $fd):
				$id   = 'f-'.$fd['name'];
				$req  = ! empty($fd['required']);
				$full = (isset($fd['col']) && $fd['col'] === 'full') || in_array($fd['type'], array('textarea', 'switch'), TRUE); ?>
				<div class="<?= $full ? 'sm:col-span-2' : '' ?>" data-field <?= ! empty($fd['create_only']) ? 'data-create-only' : '' ?>>
					<?php if ($fd['type'] === 'switch'): ?>
						<label class="flex items-center justify-between gap-4 rounded-lg border border-line-200 px-3 py-2.5">
							<span>
								<span class="block text-sm font-medium text-ink-700"><?= html_escape($fd['label']) ?></span>
								<?php if ( ! empty($fd['help'])): ?><span class="block text-xs text-ink-600"><?= html_escape($fd['help']) ?></span><?php endif; ?>
							</span>
							<span class="relative inline-flex shrink-0 items-center">
								<input type="checkbox" name="<?= $fd['name'] ?>" value="1" checked class="peer sr-only">
								<span class="h-6 w-11 rounded-full bg-line-500 transition peer-checked:bg-accent peer-focus-visible:ring-2 peer-focus-visible:ring-accent peer-focus-visible:ring-offset-2"></span>
								<span class="absolute left-0.5 top-0.5 h-5 w-5 rounded-full bg-white shadow transition peer-checked:translate-x-5"></span>
							</span>
						</label>
					<?php elseif ($fd['type'] === 'checkboxes'): ?>
						<fieldset>
							<legend class="<?= UI_LABEL ?>"><?= html_escape($fd['label']) ?><?= $req ? ' <span class="text-red-600">*</span>' : '' ?></legend>
							<div class="scrollbar-thin grid max-h-56 grid-cols-1 gap-1 overflow-y-auto rounded-md border border-line-300 p-2 sm:grid-cols-2">
								<?php foreach ($fd['options'] as $val => $label): ?>
									<label class="flex min-h-11 items-center gap-2 rounded px-2 text-sm hover:bg-paper mouse:lg:min-h-9">
										<input type="checkbox" name="<?= $fd['name'] ?>[]" value="<?= html_escape($val) ?>" class="h-4 w-4 rounded border-line-500 text-accent focus:ring-accent">
										<?= html_escape($label) ?>
									</label>
								<?php endforeach; ?>
							</div>
							<?php if ( ! empty($fd['help'])): ?><p class="mt-1 text-xs text-ink-600"><?= html_escape($fd['help']) ?></p><?php endif; ?>
						</fieldset>
					<?php else: ?>
						<label for="<?= $id ?>" class="<?= UI_LABEL ?>"><?= html_escape($fd['label']) ?><?= $req ? ' <span class="text-red-600">*</span>' : '' ?></label>
						<?php if ($fd['type'] === 'select'): ?>
							<select id="<?= $id ?>" name="<?= $fd['name'] ?>" class="<?= UI_INPUT ?>" <?= $req ? 'required' : '' ?>>
								<option value="">Pilih…</option>
								<?php foreach ($fd['options'] as $val => $label): ?><option value="<?= html_escape($val) ?>"><?= html_escape($label) ?></option><?php endforeach; ?>
							</select>
						<?php elseif ($fd['type'] === 'textarea'): ?>
							<textarea id="<?= $id ?>" name="<?= $fd['name'] ?>" rows="2" class="<?= UI_INPUT ?>" <?= $req ? 'required' : '' ?>></textarea>
						<?php else: ?>
							<?php if ( ! empty($fd['generate'])): ?><div class="flex gap-2"><?php endif; ?>
							<input id="<?= $id ?>" name="<?= $fd['name'] ?>" type="<?= $fd['type'] ?>" class="<?= UI_INPUT ?><?= ! empty($fd['generate']) ? ' font-mono' : '' ?><?= ! empty($fd['upper']) ? ' uppercase" autocapitalize="characters' : '' ?>"
								<?= ! empty($fd['generate']) ? 'autocomplete="new-password"' : '' ?>
								<?= $req ? 'required' : '' ?>
								<?= isset($fd['min']) ? 'min="'.$fd['min'].'"' : '' ?>
								<?= isset($fd['value']) ? 'value="'.html_escape($fd['value']).'"' : '' ?>
								<?= isset($fd['pattern']) ? 'pattern="'.html_escape($fd['pattern']).'"' : '' ?>
								<?= isset($fd['placeholder']) ? 'placeholder="'.html_escape($fd['placeholder']).'"' : '' ?>
								<?= isset($fd['inputmode']) ? 'inputmode="'.$fd['inputmode'].'"' : '' ?>>
							<?php if ( ! empty($fd['generate'])): ?>
								<button type="button" class="<?= UI_BTN ?> mt-1.5 shrink-0" data-generate="#<?= $id ?>">Buat acak</button>
							</div>
							<?php endif; ?>
						<?php endif; ?>
						<?php if ( ! empty($fd['help'])): ?><p class="mt-1 text-xs text-ink-600"><?= html_escape($fd['help']) ?></p><?php endif; ?>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
			<?php if ($cfg['note']): ?>
				<p class="flex gap-2 rounded-lg bg-paper p-3 text-xs text-ink-600 sm:col-span-2"><?= icon('info', 'h-4 w-4 shrink-0 text-ink-500') ?><?= html_escape($cfg['note']) ?></p>
			<?php endif; ?>
		</div>
		<div class="flex justify-end gap-2 border-t border-line-200 px-5 py-4">
			<button type="button" class="<?= UI_BTN ?>" data-modal-close>Batal</button>
			<button type="submit" class="<?= UI_BTN_PRIMARY ?>" data-modal-submit>Simpan</button>
		</div>
	</form>
</div>

<?php if ($cfg['photo']) $this->load->view('master/_foto_produk'); ?>

<?= page_script('master') ?>
