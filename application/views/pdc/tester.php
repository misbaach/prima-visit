<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Tester Primaderma Center (Pdc_tester::index, migrasi 081). Variabel: $f (status, perlu), $rows (Pdc_tester_model::search +
 * alasan), $due (jumlah perlu tindakan), $catalog (barang Jubelio), $page_no, $pages, $total, $per_page.
 */
$day   = function ($date) { return tanggal_indo($date, 'short').' '.date('Y', strtotime($date)); };
$link  = function (array $over) use ($f) {
	$q = array_filter($over + array('tab' => $f['status'] === 'dipajang' ? '' : $f['status'], 'perlu' => $f['perlu'] ? '1' : ''), 'strlen');
	return site_url('pdc/tester').($q ? '?'.http_build_query($q) : '');
};
$shown = $f['status'] === 'dipajang';
$add = '<button type="button" class="'.UI_BTN_PRIMARY.'" data-modal-open="#tester-add-modal" data-title="Pajang tester baru" data-fill="'
	.json_attr(Tester_condition_model::NEW_TESTER).'" data-tester-add>'.icon('plus', 'h-4 w-4').' Pajang tester</button>';
?>

<?= page_header('Tester', 'Tester yang dipajang di Primaderma Center: exp, kondisi, dan siapa yang terakhir mengecek.', $add) ?>

<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
	<nav class="<?= UI_TABS ?>" aria-label="Status tester" data-tester-tabs>
		<?php foreach (Pdc_tester_model::TABS as $kode => $label): $on = $f['status'] === $kode; ?>
			<a href="<?= $link(array('tab' => $kode === 'dipajang' ? '' : $kode, 'perlu' => '')) ?>" class="<?= $on ? UI_TAB_ACTIVE : UI_TAB ?>"
				<?= $on ? 'aria-current="true"' : '' ?> data-tester-tab="<?= $kode ?>"><?= $label ?></a>
		<?php endforeach; ?>
	</nav>
	<?php if ($shown): ?>
		<a href="<?= $link(array('perlu' => $f['perlu'] ? '' : '1')) ?>" role="button" aria-pressed="<?= $f['perlu'] ? 'true' : 'false' ?>"
			class="<?= UI_BTN ?> <?= $f['perlu'] ? 'border-accent bg-accent-soft text-accent-strong' : '' ?>" data-tester-due-filter
			title="Exp ≤ <?= Pdc_tester_model::EXP_DAYS ?> hari, kondisi bermasalah, atau belum dicek <?= Pdc_tester_model::CHECK_DAYS ?> hari">
			<?= icon('warning', 'h-4 w-4') ?> Perlu tindakan <span class="tabular">(<?= angka($due) ?>)</span></a>
	<?php endif; ?>
</div>

<section class="<?= UI_CARD ?>">
	<?php if ( ! $rows): ?>
		<?= empty_state($f['perlu'] ? 'Semua tester aman' : ($shown ? 'Belum ada tester dipajang' : 'Belum ada tester ditarik'),
			$shown && ! $f['perlu'] ? 'Tekan "Pajang tester" saat memajang tester baru, lalu cek kondisinya secara berkala.' : '', 'beaker') ?>
	<?php else: ?>
	<ul class="divide-y divide-line-100" data-tester-list>
		<?php foreach ($rows as $t): ?>
			<li class="flex flex-wrap items-start justify-between gap-3 px-5 py-4" data-tester="<?= (int) $t['id'] ?>">
				<div class="min-w-0">
					<a href="<?= site_url('pdc/tester/lihat/'.$t['id']) ?>" class="font-medium text-ink-900 hover:text-accent-strong"><?= html_escape($t['nama_barang']) ?></a>
					<p class="font-mono text-xs text-ink-600"><?= html_escape($t['kode_barang']) ?></p>
					<p class="mt-1 text-sm text-ink-700">Exp <span class="tabular"><?= $day($t['exp']) ?></span> · <?= html_escape($t['isi'].' · wadah '.strtolower($t['wadah']).' · kualitas '.strtolower($t['kualitas'])) ?></p>
					<?php if ($shown): ?>
						<p class="text-xs text-ink-600">Dicek <?= html_escape($t['dicek_nama'] ?: 'pengguna terhapus') ?> · <?= waktu_lalu($t['dicek_pada']) ?></p>
					<?php else: ?>
						<p class="text-xs text-ink-600" data-tester-pulled>Ditarik <?= html_escape($t['ditarik_nama'] ?: 'pengguna terhapus') ?> · <?= waktu_lalu($t['ditarik_pada']) ?> — <?= html_escape($t['alasan_tarik']) ?></p>
					<?php endif; ?>
					<?php if ($t['alasan']): ?>
						<ul class="mt-2 flex flex-wrap gap-1.5" data-tester-reasons>
							<?php foreach ($t['alasan'] as $a): ?><li class="rounded bg-brand-peach-100 px-2 py-0.5 text-xs font-medium text-brand-peach-800"><?= html_escape($a) ?></li><?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</div>
				<?php if ($shown): ?>
				<div class="flex shrink-0 flex-wrap gap-2">
					<button type="button" class="<?= UI_BTN ?>" data-modal-open="#tester-check-modal" data-title="<?= html_escape('Cek · '.$t['nama_barang']) ?>"
						data-fill="<?= json_attr(array('id' => (int) $t['id'], 'exp' => $t['exp'], 'isi' => $t['isi'], 'wadah' => $t['wadah'], 'kualitas' => $t['kualitas'], 'catatan' => '')) ?>"
						data-tester-check><?= icon('check', 'h-4 w-4') ?> Cek</button>
					<button type="button" class="<?= UI_BTN_TEXT ?> text-ink-600 hover:text-ink-900" data-modal-open="#tester-pull-modal"
						data-title="<?= html_escape('Tarik · '.$t['nama_barang']) ?>" data-fill="<?= json_attr(array('id' => (int) $t['id'], 'alasan' => '')) ?>" data-tester-pull>Tarik</button>
				</div>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ul>
	<?php $this->load->view('partials/pagination', array('page_no' => $page_no, 'pages' => $pages, 'total' => $total, 'per_page' => $per_page, 'base' => 'pdc/tester')); ?>
	<?php endif; ?>
</section>

<div id="tester-add-modal" class="fixed inset-0 z-50 hidden items-end justify-center bg-ink-900/40 p-0 sm:items-center sm:p-4" data-modal role="dialog" aria-modal="true" aria-labelledby="tester-add-title">
	<form class="flex max-h-full w-full max-w-lg flex-col rounded-t-lg bg-white shadow-xl sm:rounded-lg" action="<?= site_url('pdc/tester/simpan') ?>" data-ajax-form novalidate data-tester-add-form>
		<div class="flex items-center justify-between border-b border-line-200 px-5 py-4">
			<h3 id="tester-add-title" class="text-base font-semibold text-ink-900" data-modal-title>Pajang tester baru</h3>
			<button type="button" class="<?= UI_ICON_BTN ?>" data-modal-close aria-label="Tutup"><?= icon('x', 'h-5 w-5') ?></button>
		</div>
		<div class="scrollbar-thin space-y-5 overflow-y-auto px-5 py-4">
			<div data-field>
				<label for="ta-barang" class="<?= UI_LABEL ?>">Barang <span class="text-red-600">*</span></label>
				<select id="ta-barang" name="kode_barang" required class="<?= UI_INPUT ?>">
					<option value="">Pilih barang</option>
					<?php foreach ($catalog as $c): ?><option value="<?= html_escape($c['kode_barang']) ?>"><?= html_escape($c['nama_barang'].' · '.$c['kode_barang']) ?></option><?php endforeach; ?>
				</select>
				<p class="<?= UI_HELP ?>">Daftar barang dari transaksi Jubelio.</p>
			</div>
			<div data-field>
				<label for="ta-exp" class="<?= UI_LABEL ?>">Exp (tanggal kedaluwarsa) <span class="text-red-600">*</span></label>
				<input id="ta-exp" name="exp" type="date" min="<?= date('Y-m-d') ?>" required class="<?= UI_INPUT ?>">
			</div>
			<?php $this->load->view('pdc/_tester_kondisi', array('prefix' => 'ta')); ?>
		</div>
		<div class="flex justify-end gap-2 border-t border-line-200 px-5 py-4">
			<button type="button" class="<?= UI_BTN ?>" data-modal-close>Batal</button>
			<button type="submit" class="<?= UI_BTN_PRIMARY ?>"><?= icon('check', 'h-4 w-4') ?> Pajang</button>
		</div>
	</form>
</div>

<div id="tester-check-modal" class="fixed inset-0 z-50 hidden items-end justify-center bg-ink-900/40 p-0 sm:items-center sm:p-4" data-modal role="dialog" aria-modal="true" aria-labelledby="tester-check-title">
	<form class="flex max-h-full w-full max-w-lg flex-col rounded-t-lg bg-white shadow-xl sm:rounded-lg" action="<?= site_url('pdc/tester/cek') ?>" data-ajax-form novalidate data-tester-check-form>
		<div class="flex items-center justify-between gap-3 border-b border-line-200 px-5 py-4">
			<h3 id="tester-check-title" class="min-w-0 text-base font-semibold text-ink-900" data-modal-title>Cek tester</h3>
			<button type="button" class="<?= UI_ICON_BTN ?>" data-modal-close aria-label="Tutup"><?= icon('x', 'h-5 w-5') ?></button>
		</div>
		<div class="scrollbar-thin space-y-5 overflow-y-auto px-5 py-4">
			<input type="hidden" name="id">
			<div data-field>
				<label for="tc-exp" class="<?= UI_LABEL ?>">Exp (tanggal kedaluwarsa) <span class="text-red-600">*</span></label>
				<input id="tc-exp" name="exp" type="date" required class="<?= UI_INPUT ?>">
				<p class="<?= UI_HELP ?>">Ubah bila tanggal di kemasan berbeda dengan yang tercatat.</p>
			</div>
			<?php $this->load->view('pdc/_tester_kondisi', array('prefix' => 'tc')); ?>
		</div>
		<div class="flex justify-end gap-2 border-t border-line-200 px-5 py-4">
			<button type="button" class="<?= UI_BTN ?>" data-modal-close>Batal</button>
			<button type="submit" class="<?= UI_BTN_PRIMARY ?>"><?= icon('check', 'h-4 w-4') ?> Simpan kondisi</button>
		</div>
	</form>
</div>

<div id="tester-pull-modal" class="fixed inset-0 z-50 hidden items-end justify-center bg-ink-900/40 p-0 sm:items-center sm:p-4" data-modal role="dialog" aria-modal="true" aria-labelledby="tester-pull-title">
	<form class="flex max-h-full w-full max-w-md flex-col rounded-t-lg bg-white shadow-xl sm:rounded-lg" action="<?= site_url('pdc/tester/tarik') ?>" data-ajax-form novalidate data-tester-pull-form>
		<div class="flex items-center justify-between gap-3 border-b border-line-200 px-5 py-4">
			<h3 id="tester-pull-title" class="min-w-0 text-base font-semibold text-ink-900" data-modal-title>Tarik tester</h3>
			<button type="button" class="<?= UI_ICON_BTN ?>" data-modal-close aria-label="Tutup"><?= icon('x', 'h-5 w-5') ?></button>
		</div>
		<div class="px-5 py-4">
			<input type="hidden" name="id">
			<div data-field>
				<label for="tp-alasan" class="<?= UI_LABEL ?>">Alasan ditarik <span class="text-red-600">*</span></label>
				<textarea id="tp-alasan" name="alasan" rows="2" required minlength="3" maxlength="255" class="<?= UI_INPUT ?>" placeholder="Mis. sudah lewat exp, isi habis, diganti tester baru"></textarea>
				<p class="<?= UI_HELP ?>">Tester yang ditarik pindah ke tab Ditarik beserta riwayatnya.</p>
			</div>
		</div>
		<div class="flex justify-end gap-2 border-t border-line-200 px-5 py-4">
			<button type="button" class="<?= UI_BTN ?>" data-modal-close>Batal</button>
			<button type="submit" class="<?= UI_BTN_PRIMARY ?>">Tarik tester</button>
		</div>
	</form>
</div>
