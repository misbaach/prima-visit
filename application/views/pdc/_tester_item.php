<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Satu tester di tab Dipajang / Ditarik (revisi 23 Des 2026). Variabel: $t (Pdc_tester_model::search + alasan).
 * Dipajang: kotak pilih (pilih banyak), Edit (exp & kondisi), menu ⋯ (Tandai sudah dicek, Ganti tester, Lihat riwayat, Tarik tester).
 * Label: exp = kuning, kondisi bermasalah = merah muda, belum dicek = abu-abu (bukan hanya warna: teksnya menyebut alasannya).
 */
$shown = $t['status'] === 'dipajang';
$id    = (int) $t['id'];
$day   = tanggal_indo($t['exp'], 'short').' '.date('Y', strtotime($t['exp']));
$facts = 'Exp '.$day.' · Isi '.strtolower($t['isi']).' · Wadah '.strtolower($t['wadah']).' · Kualitas '.strtolower($t['kualitas']);
$tone  = function ($a) {
	if (preg_match('/^(Exp|Lewat exp)/', $a)) return 'bg-brand-cream-100 text-brand-cream-800';
	return strpos($a, 'Belum dicek') === 0 ? 'bg-line-100 text-ink-700' : 'bg-brand-pink-100 text-brand-pink-800';
};
$item  = 'flex w-full min-h-11 items-center px-4 text-left text-sm transition-colors hover:bg-paper mouse:lg:min-h-10';
$name  = html_escape($t['nama_barang']);
?>
<li class="flex flex-col gap-3 px-4 py-4 transition-colors sm:flex-row sm:items-center sm:gap-4 sm:px-5 sm:py-5 <?= $shown ? 'has-[[data-tester-pick]:checked]:bg-brand-pink-50/60' : '' ?>" data-tester="<?= $id ?>">
	<div class="flex min-w-0 flex-1 items-start gap-3 sm:items-center sm:gap-4">
		<?php if ($shown): ?>
			<label class="-m-2 grid h-11 w-11 shrink-0 cursor-pointer place-items-center">
				<input type="checkbox" value="<?= $id ?>" class="h-5 w-5 rounded border-line-500 text-accent focus:ring-accent" data-tester-pick aria-label="Pilih <?= $name ?>">
			</label>
		<?php endif; ?>
		<div class="min-w-0">
			<a href="<?= site_url('pdc/tester/lihat/'.$id) ?>" class="font-semibold text-ink-900 hover:text-accent-strong"><?= $name ?></a>
			<p class="font-mono text-xs text-ink-600"><?= html_escape($t['kode_barang']) ?></p>
			<p class="mt-2 text-sm text-ink-800" data-tester-facts><?= html_escape($facts) ?></p>
			<?php if ($shown): ?>
				<p class="text-sm text-ink-600">Dicek <?= html_escape($t['dicek_nama'] ?: 'pengguna terhapus') ?>, <?= waktu_lalu($t['dicek_pada']) ?></p>
			<?php else: ?>
				<p class="text-sm text-ink-600" data-tester-pulled>Ditarik <?= html_escape($t['ditarik_nama'] ?: 'pengguna terhapus') ?>, <?= waktu_lalu($t['ditarik_pada']) ?> — <?= html_escape($t['alasan_tarik']) ?></p>
			<?php endif; ?>
			<?php if ($t['alasan']): ?>
				<ul class="mt-2 flex flex-wrap gap-1.5" data-tester-reasons>
					<?php foreach ($t['alasan'] as $a): ?><li class="rounded-full px-2.5 py-0.5 text-xs font-medium <?= $tone($a) ?>"><?= html_escape($a) ?></li><?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>
	</div>
	<?php if ($shown): ?>
	<div class="flex shrink-0 items-center gap-2 pl-11 sm:pl-0">
		<button type="button" class="<?= UI_BTN ?>" data-modal-open="#tester-check-modal" data-title="<?= html_escape('Edit · '.$t['nama_barang']) ?>"
			data-fill="<?= json_attr(array('id' => $id, 'exp' => $t['exp'], 'isi' => $t['isi'], 'wadah' => $t['wadah'], 'kualitas' => $t['kualitas'], 'catatan' => '')) ?>"
			data-tester-check><?= icon('pencil', 'h-4 w-4') ?> Edit</button>
		<div class="relative">
			<button type="button" class="<?= UI_BTN ?> !px-3" aria-label="Aksi lain untuk <?= $name ?>" aria-haspopup="true" data-dropdown-toggle="#tester-menu-<?= $id ?>" data-tester-more><?= icon('dots', 'h-5 w-5') ?></button>
			<div id="tester-menu-<?= $id ?>" class="absolute right-0 top-12 z-30 hidden w-56 rounded-lg border border-line-300 bg-white py-1 shadow-lg" data-dropdown>
				<button type="button" class="<?= $item ?> text-ink-800" data-tester-mark="<?= $id ?>">Tandai sudah dicek</button>
				<button type="button" class="<?= $item ?> text-ink-800" data-modal-open="#tester-replace-modal" data-title="<?= html_escape('Ganti · '.$t['nama_barang']) ?>"
					data-fill="<?= json_attr(array('id' => $id, 'exp' => '', 'catatan' => '') + Tester_condition_model::NEW_TESTER) ?>" data-tester-replace>Ganti tester</button>
				<a href="<?= site_url('pdc/tester/lihat/'.$id) ?>" class="<?= $item ?> text-ink-800">Lihat riwayat</a>
				<div class="my-1 border-t border-line-200"></div>
				<button type="button" class="<?= $item ?> text-red-700" data-modal-open="#tester-pull-modal" data-title="<?= html_escape('Tarik · '.$t['nama_barang']) ?>"
					data-tester-ids="<?= $id ?>" data-tester-pull>Tarik tester</button>
			</div>
		</div>
	</div>
	<?php endif; ?>
</li>
