<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Template WA milik BA (Follow_up_template::index, migrasi 094; revisi UI 25 Des 2026): Template saya (ubah / hapus) + template bersama
 * dari Admin ("Salin & ubah"), formulir di panel kanan pada layar ≥ xl — laci di HP/tablet (#template-mine, assets/js/follow-up.js).
 * Variabel: $stores (toko BA), $mine, $shared (aktif saja), $auto (ringkasan follow up otomatis), $sample (contoh isi).
 */
$names = array_column($stores, 'nama_toko');
$where = count($names) > 2 ? $names[0].' +'.(count($names) - 1).' toko' : implode(', ', $names);
$fill  = function (array $t, $copy) {
	$name = $copy ? mb_substr($t['nama'].' (gaya saya)', 0, 80) : $t['nama'];
	return json_attr(array('id' => $copy ? '' : (int) $t['id'], 'nama' => $name, 'jenis' => $t['jenis'], 'isi' => $t['isi']));
};
$add = '<button type="button" class="'.UI_BTN_PRIMARY.'" data-tpl-open data-title="Template saya baru" data-fill="'
	.json_attr(array('id' => '', 'nama' => '', 'jenis' => 'umum', 'isi' => '')).'" data-tpl-add>'.icon('plus', 'h-4 w-4').' Buat template</button>';
?>

<?= page_header('Template WA', $user['nama_lengkap'].($where !== '' ? ' · '.$where : ''), $add) ?>

<div class="xl:grid xl:grid-cols-[minmax(0,1fr)_26rem] xl:items-start xl:gap-6 2xl:grid-cols-[minmax(0,1fr)_30rem]">
	<div class="group/tpl min-w-0 space-y-6" data-tpl-page>
		<label class="flex min-h-11 w-fit cursor-pointer items-center gap-2 text-sm text-ink-900">
			<input type="checkbox" class="h-5 w-5 rounded border-line-500 text-accent focus:ring-accent" data-fu-sample-toggle> Tampilkan contoh isi</label>

		<section aria-labelledby="tpl-mine-title" data-tpl-mine>
			<h2 id="tpl-mine-title" class="text-lg font-semibold text-ink-900">Template saya <span class="font-normal text-ink-600">· <?= angka(count($mine)) ?></span></h2>
			<p class="text-sm text-ink-600">Dipakai lebih dulu untuk customer kamu, menggantikan template bersama dengan jenis yang sama.</p>
			<?php if ( ! $mine): ?>
				<p class="mt-3 rounded-lg border border-dashed border-line-300 bg-white px-5 py-6 text-sm text-ink-600" data-tpl-mine-empty>Belum ada template pribadi.
					Tekan <span class="font-semibold text-ink-900">Salin &amp; ubah</span> pada template bersama di bawah untuk menyesuaikannya dengan gaya bicaramu.</p>
			<?php else: ?>
				<div class="mt-3 grid gap-3">
					<?php foreach ($mine as $t): ?>
						<?php $this->load->view('follow_up/_template_card', array('t' => $t, 'tools' => '', 'actions' =>
							'<button type="button" class="'.UI_BTN.'" data-tpl-open data-title="Ubah template saya" data-fill="'.$fill($t, FALSE).'" data-tpl-edit>'.icon('pencil', 'h-4 w-4').' Ubah</button>'
							.'<button type="button" class="'.UI_BTN_TEXT.' text-ink-600 hover:text-red-700" data-confirm="Template &quot;'.html_escape($t['nama']).'&quot; dihapus. Follow up yang memakainya perlu disiapkan ulang pesannya."'
							.' data-confirm-title="Hapus template?" data-confirm-ok="Hapus" data-confirm-url="follow-up/template/hapus/'.$t['id'].'" data-tpl-delete>Hapus</button>')); ?>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</section>

		<section aria-labelledby="tpl-shared-title" data-tpl-shared>
			<h2 id="tpl-shared-title" class="text-lg font-semibold text-ink-900">Template bersama <span class="font-normal text-ink-600">· dari admin</span></h2>
			<p class="text-sm text-ink-600">Dipakai semua BA Retail. Hanya admin yang bisa mengubahnya.</p>
			<?php if ( ! $shared): ?>
				<div class="<?= UI_CARD ?> mt-3"><?= empty_state('Belum ada template bersama', 'Admin belum menyiapkan template.', 'document') ?></div>
			<?php else: ?>
				<div class="mt-3 grid gap-3">
					<?php foreach ($shared as $t): ?>
						<?php $this->load->view('follow_up/_template_card', array('t' => $t, 'tools' => '', 'actions' =>
							'<button type="button" class="'.UI_BTN.'" data-tpl-open data-title="Template saya baru" data-fill="'.$fill($t, TRUE).'" data-tpl-copy>Salin &amp; ubah</button>')); ?>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</section>

		<?php $this->load->view('follow_up/_otomatis', array('auto' => $auto, 'can_shared' => FALSE)); ?>
	</div>

	<aside id="template-mine" data-modal role="dialog" aria-modal="true" aria-labelledby="template-mine-title"
		class="fixed inset-0 z-50 hidden items-end justify-center bg-ink-900/40 sm:items-center sm:p-4 xl:sticky xl:inset-auto xl:top-20 xl:z-auto xl:flex xl:items-start xl:bg-transparent xl:p-0">
		<form class="flex max-h-full w-full max-w-xl flex-col rounded-t-lg bg-white shadow-xl sm:rounded-lg xl:max-h-[calc(100vh-6rem)] xl:max-w-none xl:border xl:border-line-200 xl:shadow-none"
			action="<?= site_url('follow-up/template/simpan') ?>" data-ajax-form novalidate data-tpl-form data-fu-sample-vars="<?= json_attr($sample) ?>">
			<div class="flex items-center justify-between border-b border-line-200 px-5 py-4">
				<h2 id="template-mine-title" class="text-base font-semibold text-ink-900" data-modal-title>Template saya baru</h2>
				<button type="button" class="<?= UI_ICON_BTN ?> xl:hidden" data-modal-close aria-label="Tutup"><?= icon('x', 'h-5 w-5') ?></button>
			</div>
			<div class="scrollbar-thin grid grid-cols-1 gap-4 overflow-y-auto px-5 py-4">
				<?php $this->load->view('follow_up/_template_form', array('fid' => 'template-mine', 'shared' => FALSE)); ?>
			</div>
			<div class="flex justify-end gap-2 border-t border-line-200 px-5 py-4">
				<button type="button" class="<?= UI_BTN ?>" data-tpl-cancel>Batal</button>
				<button type="submit" class="<?= UI_BTN_PRIMARY ?>"><?= icon('check', 'h-4 w-4') ?> Simpan template</button>
			</div>
		</form>
	</aside>
</div>
<?= page_script('follow-up') ?>
