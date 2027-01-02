<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Selisih stok opname (Stok::selisih, migrasi 067): barang yang dicatat BA kurang dari stok sistem, menunggu cek fisik TL.
 * Variabel: $rows (Stock_discrepancy_model::search), $f (status, toko), $total, $pending (jumlah menunggu di wilayah), $page_no, $pages, $per_page,
 * $tl_gaps (kiriman TL dengan selisih menunggu keputusan Admin, migrasi 125; 0 bila tanpa izin stok_tl.manage)
 */
$tabs = array(Stock_discrepancy_model::PENDING => 'Menunggu', Stock_discrepancy_model::OK => 'Sesuai',
	Stock_discrepancy_model::NOT_OK => 'Tidak sesuai', 'semua' => 'Semua');
$on   = $f['status'] === '' ? 'semua' : $f['status'];
?>

<?= page_header('Selisih Stok Opname', 'Barang yang dicatat BA kurang dari stok sistem. Cek fisiknya di toko, lalu tandai Sesuai atau Tidak sesuai.',
	'<a href="'.site_url('stok/rekap-selisih').'" class="'.UI_BTN.'" data-rekap-selisih-link>'.icon('chart', 'h-4 w-4').' Rekap per bulan</a>') ?>

<?php if ($tl_gaps): ?>
	<a href="<?= site_url('stok-tl/kiriman?status=selisih') ?>" class="mb-4 flex items-center justify-between gap-3 rounded-lg border border-brand-peach-300 bg-brand-peach-50 px-4 py-3 text-sm text-brand-peach-800 hover:bg-brand-peach-100" data-selisih-tl>
		<span><?= icon('truck', 'mr-1.5 inline h-4 w-4 align-[-3px]') ?><b class="font-semibold"><?= $tl_gaps ?> kiriman ke TL</b> punya produk kurang / rusak yang menunggu keputusan.</span>
		<?= icon('chevron-right', 'h-4 w-4 shrink-0') ?>
	</a>
<?php endif; ?>

<nav class="<?= UI_TABS ?> mb-4 w-full sm:w-fit" aria-label="Status verifikasi" data-selisih-tabs>
	<?php foreach ($tabs as $key => $label): $active = $key === $on; ?>
		<a href="<?= site_url('stok/selisih').($key === Stock_discrepancy_model::PENDING ? '' : '?status='.rawurlencode($key)) ?>" class="<?= $active ? UI_TAB_ACTIVE : UI_TAB ?> flex-1 justify-center sm:flex-none"
			<?= $active ? 'aria-current="page"' : '' ?>><?= $label ?><?= $key === Stock_discrepancy_model::PENDING && $pending ? ' <span class="tabular text-xs font-semibold text-accent-strong" data-selisih-pending>'.(int) $pending.'</span>' : '' ?></a>
	<?php endforeach; ?>
</nav>

<section class="<?= UI_CARD ?>">
	<?php if ( ! $rows): ?>
		<?= empty_state($on === Stock_discrepancy_model::PENDING ? 'Tidak ada selisih yang menunggu' : 'Belum ada selisih', 'Selisih muncul di sini saat BA mencatat stok opname dengan jumlah fisik kurang dari sistem.', 'check-circle') ?>
	<?php else: ?>
	<div class="<?= UI_TABLE_WRAP ?>">
		<table data-cards class="min-w-full text-sm">
			<thead class="bg-paper">
				<tr class="border-b border-line-200">
					<th scope="col" data-card="title" class="<?= UI_TH ?>">Produk</th>
					<th scope="col" class="<?= UI_TH ?>">Toko</th>
					<th scope="col" data-card="more" class="<?= UI_TH ?>">Dicatat</th>
					<th scope="col" class="<?= UI_TH ?>">Kurang</th>
					<th scope="col" data-card="more" class="<?= UI_TH ?>">Alasan</th>
					<th scope="col" class="<?= UI_TH ?>">Status</th>
					<th scope="col" data-card="actions" class="<?= UI_TH ?>"><span class="sr-only">Aksi</span></th>
				</tr>
			</thead>
			<tbody class="divide-y divide-line-100">
				<?php foreach ($rows as $d): $wait = $d['status'] === Stock_discrepancy_model::PENDING; ?>
					<tr data-selisih-row="<?= (int) $d['id'] ?>" data-status="<?= html_escape($d['status']) ?>" class="align-top">
						<td class="<?= UI_TD ?> min-w-[14rem]">
							<p class="font-medium text-ink-900"><span class="mr-1 font-mono text-xs font-normal text-ink-600"><?= html_escape($d['kode_barang']) ?></span><?= html_escape(nama_ringkas($d['nama_produk'])) ?></p>
							<?php if ($d['catatan']): ?><p class="mt-0.5 text-xs text-ink-600">“<?= html_escape($d['catatan']) ?>”</p><?php endif; ?>
						</td>
						<td class="<?= UI_TD ?>"><?= html_escape($d['nama_toko']) ?><span class="block text-xs text-ink-600"><?= html_escape($d['nama_kota']) ?></span></td>
						<td class="<?= UI_TD ?> whitespace-nowrap"><?= html_escape($d['ba']) ?><span class="block text-xs text-ink-600 tabular"><?= waktu_singkat($d['dibuat_pada']) ?></span></td>
						<td class="<?= UI_TD ?> whitespace-nowrap">
							<b class="font-semibold tabular text-ink-900"><?= (int) $d['jumlah'] ?> <?= html_escape($d['satuan']) ?></b>
							<span class="block text-xs text-ink-600 tabular">sistem <?= (int) $d['stok_sistem'] ?> → fisik <?= (int) $d['stok_fisik'] ?><?= $d['harga'] ? ' · '.rupiah((int) $d['harga'] * (int) $d['jumlah']) : '' ?></span>
						</td>
						<td class="<?= UI_TD ?>">
							<?= html_escape(Stock_discrepancy_model::ALASAN[$d['alasan']]) ?>
							<?php if ($d['foto']): ?><a href="<?= site_url('stok/foto_selisih/'.(int) $d['id']) ?>" target="_blank" rel="noopener" class="<?= UI_LINK ?> block" data-selisih-foto><?= icon('camera', 'h-4 w-4') ?> Lihat foto</a><?php endif; ?>
						</td>
						<td class="<?= UI_TD ?>">
							<?= status_badge($d['status']) ?>
							<?php if ( ! $wait): ?>
								<span class="mt-1 block text-xs text-ink-600"><?= html_escape($d['verifikator'] ?: '—') ?> · <?= waktu_singkat($d['diverifikasi_pada']) ?></span>
								<?php if ($d['catatan_verifikasi']): ?><span class="block text-xs text-ink-700">“<?= html_escape($d['catatan_verifikasi']) ?>”</span><?php endif; ?>
							<?php endif; ?>
						</td>
						<td class="<?= UI_TD ?> whitespace-nowrap text-right">
							<?php if ($wait): ?>
								<button type="button" class="<?= UI_BTN ?>" data-modal-open="#verifikasi-modal" data-title="Cek fisik: <?= html_escape(nama_ringkas($d['nama_produk'])) ?>"
									data-fill="<?= json_attr(array('id' => (int) $d['id'])) ?>"><?= icon('check-circle', 'h-4 w-4') ?> Verifikasi</button>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php $this->load->view('partials/pagination', array('page_no' => $page_no, 'pages' => $pages, 'total' => $total, 'per_page' => $per_page, 'base' => 'stok/selisih')); ?>
	<?php endif; ?>
</section>

<div id="verifikasi-modal" class="fixed inset-0 z-50 hidden items-end justify-center bg-ink-900/40 p-4 sm:items-center" data-modal role="dialog" aria-modal="true" aria-labelledby="verifikasi-title">
	<form class="flex max-h-[90vh] w-full max-w-md flex-col rounded-lg bg-white shadow-xl" action="<?= site_url('stok/verifikasi_selisih') ?>" data-ajax-form>
		<input type="hidden" name="id">
		<div class="flex items-center justify-between border-b border-line-200 px-5 py-4">
			<h3 id="verifikasi-title" class="text-base font-semibold text-ink-900" data-modal-title>Cek fisik</h3>
			<button type="button" class="<?= UI_ICON_BTN ?>" data-modal-close aria-label="Tutup"><?= icon('x', 'h-5 w-5') ?></button>
		</div>
		<div class="space-y-4 overflow-y-auto px-5 py-4">
			<fieldset data-field>
				<legend class="<?= UI_LABEL ?>">Hasil cek di toko <span class="text-red-600">*</span></legend>
				<div class="mt-2 grid gap-2">
					<label class="flex min-h-11 cursor-pointer items-start gap-3 rounded-lg border border-line-300 p-3 has-[:checked]:border-accent has-[:checked]:bg-brand-pink-50">
						<input type="radio" name="hasil" value="sesuai" class="mt-1 h-4 w-4 accent-accent">
						<span class="text-sm"><b class="font-medium text-ink-900">Sesuai</b><span class="block text-ink-600">Barang memang kurang dengan alasan yang dicatat BA.</span></span>
					</label>
					<label class="flex min-h-11 cursor-pointer items-start gap-3 rounded-lg border border-line-300 p-3 has-[:checked]:border-accent has-[:checked]:bg-brand-pink-50">
						<input type="radio" name="hasil" value="tidak_sesuai" class="mt-1 h-4 w-4 accent-accent">
						<span class="text-sm"><b class="font-medium text-ink-900">Tidak sesuai</b><span class="block text-ink-600">Temuan berbeda (mis. barang ada, atau bukan rusak). Tulis temuannya.</span></span>
					</label>
				</div>
			</fieldset>
			<div data-field>
				<label for="verifikasi-catatan" class="<?= UI_LABEL ?>">Catatan</label>
				<textarea id="verifikasi-catatan" name="catatan" rows="3" maxlength="200" class="<?= UI_INPUT ?>" placeholder="Wajib bila tidak sesuai — mis. barang ditemukan di gudang"></textarea>
			</div>
		</div>
		<div class="flex justify-end gap-2 border-t border-line-200 px-5 py-4">
			<button type="button" class="<?= UI_BTN ?>" data-modal-close>Batal</button>
			<button type="submit" class="<?= UI_BTN_PRIMARY ?>" data-modal-submit><?= icon('check', 'h-4 w-4') ?> Simpan hasil</button>
		</div>
	</form>
</div>
