<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Tab Tanpa tester: barang terjual 90 hari terakhir yang belum punya tester layak (Pdc_tester_model::missing) + daftar
 * "tidak perlu tester" (?lihat=tidak_perlu). Variabel: $f, $missing, $skips, $link (closure tautan halaman).
 */
$kinds = array(
	'belum'   => array('bg-line-100 text-ink-700', 'Belum pernah dipajang'),
	'ditarik' => array('bg-brand-cream-100 text-brand-cream-800', 'Ditarik'),
	'habis'   => array('bg-brand-pink-100 text-brand-pink-800', 'Tester habis'),
);
$skip_url = site_url('pdc/tester?'.http_build_query(array('tab' => 'tanpa', 'lihat' => 'tidak_perlu')));
?>
<?php if ($f['lihat'] === 'tidak_perlu'): ?>
<section class="<?= UI_CARD ?> overflow-hidden" data-tester-skips>
	<div class="flex flex-wrap items-center justify-between gap-3 border-b border-line-200 px-5 py-4">
		<div>
			<h2 class="text-base font-semibold text-ink-900">Ditandai tidak perlu tester</h2>
			<p class="text-sm text-ink-600">Produk ini tidak dihitung di cakupan tester dan tidak tampil di daftar Tanpa tester.</p>
		</div>
		<a href="<?= site_url('pdc/tester?tab=tanpa') ?>" class="<?= UI_BTN ?>"><?= icon('arrow-left', 'h-4 w-4') ?> Kembali</a>
	</div>
	<?php if ( ! $skips): ?>
		<?= empty_state('Belum ada produk yang ditandai', 'Tandai "Tidak perlu tester" untuk produk yang memang tidak dipajang testernya.', 'beaker') ?>
	<?php else: ?>
	<ul class="divide-y divide-line-200">
		<?php foreach ($skips as $s): ?>
			<li class="flex flex-col gap-3 px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-5" data-tester-skip-row="<?= html_escape($s['kode_barang']) ?>">
				<div class="min-w-0">
					<p class="font-semibold text-ink-900"><?= html_escape($s['nama_barang']) ?></p>
					<p class="font-mono text-xs text-ink-600"><?= html_escape($s['kode_barang']) ?></p>
					<p class="mt-1 text-sm text-ink-600">Ditandai <?= html_escape($s['oleh_nama'] ?: 'pengguna terhapus') ?>, <?= waktu_lalu($s['pada']) ?></p>
				</div>
				<button type="button" class="<?= UI_BTN ?> shrink-0 self-start sm:self-auto" data-confirm="<?= html_escape($s['nama_barang']) ?> akan kembali dihitung di cakupan tester."
					data-confirm-title="Perlu tester lagi?" data-confirm-ok="Ya, perlu tester" data-confirm-tone="primary" data-confirm-url="pdc/tester/perlu_lagi"
					data-confirm-data="<?= json_attr(array('kode_barang' => $s['kode_barang'])) ?>" data-tester-unskip>Perlu tester lagi</button>
			</li>
		<?php endforeach; ?>
	</ul>
	<?php endif; ?>
</section>
<?php else: ?>
<section class="<?= UI_CARD ?> overflow-hidden">
	<?php if ( ! $missing): ?>
		<?= empty_state($f['q'] !== '' || $f['chip'] !== '' ? 'Tidak ada produk yang cocok' : 'Semua produk sudah punya tester',
			$f['q'] === '' && $f['chip'] === '' ? 'Produk yang terjual '.Pdc_tester_model::SOLD_DAYS.' hari terakhir sudah punya tester yang dipajang.' : '', 'check-circle') ?>
	<?php else: ?>
	<ul class="divide-y divide-line-200" data-tester-missing-list>
		<?php foreach ($missing as $r): $k = $kinds[$r['jenis']]; ?>
			<li class="flex flex-col gap-3 px-4 py-4 sm:flex-row sm:items-center sm:gap-4 sm:px-5 sm:py-5" data-tester-missing="<?= html_escape($r['kode_barang']) ?>" data-jenis="<?= $r['jenis'] ?>">
				<div class="min-w-0 flex-1">
					<p class="font-semibold text-ink-900"><?= html_escape($r['nama_barang']) ?></p>
					<p class="font-mono text-xs text-ink-600"><?= html_escape($r['kode_barang']) ?></p>
					<p class="mt-2 flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-ink-600">
						<span class="rounded-full px-2.5 py-0.5 text-xs font-medium <?= $k[0] ?>">
							<?= $r['jenis'] === 'ditarik' ? 'Ditarik '.tanggal_indo($r['ditarik_pada'], 'short') : $k[1] ?></span>
						<?php if ($r['jenis'] === 'ditarik' && $r['alasan_tarik']): ?><span>karena <?= html_escape(lcfirst($r['alasan_tarik'])) ?></span><?php endif; ?>
						<?php if ($r['jenis'] === 'habis'): ?><span>belum diganti</span><?php endif; ?>
					</p>
				</div>
				<div class="flex shrink-0 items-center justify-end gap-2">
					<button type="button" class="<?= UI_BTN_TEXT ?> text-ink-600 hover:text-ink-900" data-confirm="<?= html_escape($r['nama_barang']) ?> tidak dihitung di cakupan tester. Bisa dibatalkan lewat daftar &quot;tidak perlu tester&quot;."
						data-confirm-title="Tidak perlu tester?" data-confirm-ok="Ya, tidak perlu" data-confirm-tone="primary" data-confirm-url="pdc/tester/tidak_perlu"
						data-confirm-data="<?= json_attr(array('kode_barang' => $r['kode_barang'])) ?>" data-tester-skip>Tidak perlu tester</button>
					<button type="button" class="<?= UI_BTN_PRIMARY ?>" data-modal-open="#tester-add-modal" data-tester-kode="<?= html_escape($r['kode_barang']) ?>"
						data-tester-add-one><?= icon('plus', 'h-4 w-4') ?> Pajang tester</button>
				</div>
			</li>
		<?php endforeach; ?>
	</ul>
	<?php endif; ?>
</section>
<?php if ($skips): ?>
	<p class="mt-4 text-sm text-ink-600" data-tester-skip-note><?= angka(count($skips)) ?> produk ditandai tidak perlu tester.
		<a href="<?= $skip_url ?>" class="font-medium text-accent-strong underline-offset-2 hover:underline">Lihat</a></p>
<?php endif; ?>
<?php endif; ?>
