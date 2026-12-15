<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Daftar surat permohonan.
 * Variabel: $rows, $counts (status + 'aksi'), $f, $total, $page_no, $pages, $per_page, $own (BA), $aksi (tahap yang bisa ditindak), $can_create, $can_export, $wilayah
 */
$actions = ($can_export ? '<a href="'.site_url('permohonan/export').'?'.http_build_query(array_filter(array('status' => $f['status'], 'q' => $f['q']), 'strlen')).'" class="'.UI_BTN.'" data-export>'.icon('download', 'h-4 w-4').' Ekspor Excel</a>' : '')
	.($can_create ? '<a href="'.site_url('permohonan/buat').'" class="'.UI_BTN_PRIMARY.'">'.icon('plus', 'h-4 w-4').' Buat Surat Permohonan</a>' : '');
$subtitle = $own
	? 'Surat tester, sample & produk jual Anda. Produk jual yang disetujui langsung dikirim ke email distributor.'
	: 'Surat dari Beauty Advisor'.($wilayah && $wilayah['nama'] ? ' wilayah '.$wilayah['nama'] : '').'. Alur tiap surat tampil di linimasa halamannya.';
$tabs = array();
if ($aksi) $tabs['aksi'] = 'Perlu tindakan';
$tabs += array('' => 'Semua', Stock_request_model::PENDING => 'Diproses', Stock_request_model::APPROVED => 'Disetujui', Stock_request_model::REJECTED => 'Ditolak');
?>

<?= page_header('Permohonan Produk', $subtitle, $actions) ?>

<div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
	<div class="<?= UI_TABS ?> flex-wrap sm:inline-flex sm:flex-nowrap">
		<?php foreach ($tabs as $key => $label):
			$active = $f['status'] === $key;
			$n = $key === 'aksi' ? $counts['aksi'] : ($key ? $counts[$key] : array_sum(array_intersect_key($counts, array_flip(Stock_request_model::STATUSES)))); ?>
			<a href="<?= site_url('permohonan').'?'.http_build_query(array_filter(array('status' => $key, 'q' => $f['q']))) ?>" class="<?= $active ? UI_TAB_ACTIVE : UI_TAB ?>" <?= $active ? 'aria-current="page"' : '' ?> data-tab-status="<?= $key ?>">
				<?= $label ?> <span class="rounded-full px-1.5 text-xs tabular <?= $active || ($key === 'aksi' && $n) ? 'bg-brand-pink-50 text-accent-strong' : 'bg-line-200/70' ?>"><?= $n ?></span>
			</a>
		<?php endforeach; ?>
	</div>
	<form method="get" class="relative sm:w-72">
		<?php if ($f['status']): ?><input type="hidden" name="status" value="<?= html_escape($f['status']) ?>"><?php endif; ?>
		<span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-ink-500"><?= icon('search', 'h-4 w-4') ?></span>
		<input type="search" name="q" value="<?= html_escape($f['q']) ?>" placeholder="Cari nomor, toko<?= $own ? '' : ', atau BA' ?>…" class="<?= UI_FILTER ?> pl-9" aria-label="Cari surat">
	</form>
</div>

<section class="<?= UI_CARD ?>">
	<?php if ( ! $rows): ?>
		<?= $f['status'] === 'aksi'
			? empty_state('Tidak ada yang perlu ditindak', 'Semua surat di tahap Anda sudah diputuskan.', 'check-circle')
			: empty_state($f['status'] || $f['q'] ? 'Tidak ada surat yang cocok' : 'Belum ada surat permohonan', $can_create && ! $f['q'] ? 'Ajukan kebutuhan tester, sample, atau produk jual untuk toko Anda.' : 'Coba ubah filter atau kata kunci.', 'document') ?>
	<?php else: ?>
		<div class="<?= UI_TABLE_WRAP ?>">
			<table data-cards class="min-w-full divide-y divide-line-100 text-sm" data-request-table>
				<thead class="bg-paper">
					<tr>
						<th scope="col" data-card="title" class="<?= UI_TH ?>">Nomor</th>
						<th scope="col" data-card="more" class="<?= UI_TH ?>">Diajukan</th>
						<?php if ( ! $own): ?><th scope="col" class="<?= UI_TH ?>">Beauty Advisor</th><?php endif; ?>
						<th scope="col" class="<?= UI_TH ?>">Toko</th>
						<th scope="col" data-card="more" class="<?= UI_TH ?> text-right">Produk</th>
						<th scope="col" class="<?= UI_TH ?>">Status</th>
						<th scope="col" data-card="actions" class="<?= UI_TH ?>"><span class="sr-only">Aksi</span></th>
					</tr>
				</thead>
				<tbody class="divide-y divide-line-100">
					<?php foreach ($rows as $r): $terima = $own && $r['status'] === Stock_request_model::APPROVED && ! $r['diterima_pada']; // BA: kiriman belum dicatat diterima ?>
						<tr class="hover:bg-paper <?= $r['perlu_aksi'] || $terima ? 'bg-brand-peach-25' : '' ?>" data-row data-aksi="<?= $r['perlu_aksi'] ? '1' : '0' ?>"<?= $terima ? ' data-terima' : '' ?>>
							<td class="<?= UI_TD ?> whitespace-nowrap">
								<a href="<?= site_url('permohonan/lihat/'.$r['id']) ?>" class="font-medium text-ink-900 hover:text-accent-strong"><?= html_escape($r['nomor']) ?></a>
								<p class="text-xs text-ink-600"><?= $r['jalur'] === 'jual' ? 'Produk jual' : 'Tester & sample' ?><?php if ($r['nomor_asal']): ?> · <span class="font-medium text-brand-peach-800" data-susulan-dari="<?= html_escape($r['nomor_asal']) ?>">Susulan</span><?php endif; ?></p>
							</td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-ink-600"><?= tanggal_indo(substr($r['dibuat_pada'], 0, 10), 'short') ?> <span class="text-xs text-ink-500"><?= substr($r['dibuat_pada'], 11, 5) ?></span></td>
							<?php if ( ! $own): ?><td class="<?= UI_TD ?> whitespace-nowrap"><div class="flex items-center gap-2"><?= avatar($r['ba_nama'], 'h-7 w-7 text-xs') ?><span class="text-ink-700"><?= html_escape($r['ba_nama']) ?></span></div></td><?php endif; ?>
							<td class="<?= UI_TD ?>"><p class="text-ink-700"><?= html_escape($r['nama_toko']) ?></p><p class="text-xs text-ink-600"><?= html_escape($r['nama_kota']) ?></p></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700"><?= (int) $r['n_item'] ?> produk <span class="text-xs text-ink-500">· <?= number_format((int) $r['total_qty'], 0, ',', '.') ?> unit</span></td>
							<td class="<?= UI_TD ?>">
								<?= status_badge($r['label']) ?>
								<?php if ($r['status'] === Stock_request_model::REJECTED && $r['pemutus']): ?><p class="mt-1 text-xs text-ink-600">oleh <?= html_escape($r['pemutus']) ?></p><?php endif; ?>
								<?php if ($terima): ?><p class="mt-1 text-xs font-medium text-brand-peach-800">Kiriman belum dicatat diterima</p><?php endif; ?>
							</td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right">
								<div class="flex items-center justify-end gap-1">
									<?php $lampiran = Stock_request_model::attachments($r); if ($lampiran): ?>
										<button type="button" class="<?= UI_ICON_BTN ?>" title="Lihat lampiran" aria-label="Lihat lampiran surat <?= html_escape($r['nomor']) ?>"
											data-lampiran="<?= html_escape(json_encode(array('nomor' => $r['nomor'], 'items' => $lampiran))) ?>"><?= icon('eye', 'h-5 w-5') ?></button>
									<?php endif; ?>
									<a href="<?= site_url('permohonan/lihat/'.$r['id']) ?>" class="<?= $r['perlu_aksi'] || $terima ? UI_BTN_PRIMARY : UI_BTN ?> w-full sm:w-auto"><?= $r['perlu_aksi'] ? 'Tinjau' : ($terima ? 'Catat penerimaan' : 'Lihat') ?></a>
								</div>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php $this->load->view('partials/pagination', array('page_no' => $page_no, 'pages' => $pages, 'total' => $total, 'per_page' => $per_page, 'base' => 'permohonan')); ?>
	<?php endif; ?>
</section>

<!-- Lampiran surat (foto surat manual / kondisi tester), diisi permohonan-index.js dari tombol mata -->
<div id="lampiran-modal" class="fixed inset-0 z-50 hidden items-end justify-center bg-ink-900/40 p-4 sm:items-center" data-modal role="dialog" aria-modal="true" aria-labelledby="lampiran-modal-title">
	<div class="flex max-h-full w-full max-w-3xl flex-col rounded-lg bg-white shadow-xl">
		<div class="flex items-center justify-between border-b border-line-200 px-5 py-4">
			<h3 id="lampiran-modal-title" class="text-base font-semibold text-ink-900">Lampiran <span data-lampiran-nomor></span></h3>
			<button type="button" class="<?= UI_ICON_BTN ?>" data-modal-close aria-label="Tutup"><?= icon('x', 'h-5 w-5') ?></button>
		</div>
		<div class="scrollbar-thin grid grid-cols-1 gap-5 overflow-y-auto px-5 py-4 sm:grid-cols-2" data-lampiran-list></div>
	</div>
</div>
<?= page_script('permohonan-index') ?>
