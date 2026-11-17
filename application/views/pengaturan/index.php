<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Variabel: $nilai (Setting_model::all), $perubahan (Setting_model::changes — waktu & pengubah per kunci)
 */
$fields = array(
	Setting_model::DISTRIBUTOR_EMAIL => array('label' => 'Email distributor bawaan', 'placeholder' => 'order@distributor.com',
		'help' => 'Menerima surat Produk Jual yang sudah disetujui Manager Retail — dikirim otomatis. Kota yang punya email distributor sendiri (Data Master → Kota) memakai email kotanya.'),
	Setting_model::WAREHOUSE_EMAIL   => array('label' => 'Email pabrik / gudang', 'placeholder' => 'gudang@primaderma.com',
		'help' => 'Menerima surat Tester & Sample yang sudah disetujui Manager Retail.'),
);
?>

<?= page_header('Pengaturan', 'Alamat email tujuan surat permohonan yang sudah selesai disetujui.') ?>

<form class="<?= UI_CARD ?> max-w-2xl" action="<?= site_url('pengaturan/simpan') ?>" data-ajax-form novalidate data-settings-form>
	<div class="space-y-5 p-5">
		<?php foreach ($fields as $key => $f): $id = 'set-'.str_replace('_', '-', $key); $c = isset($perubahan[$key]) ? $perubahan[$key] : NULL; ?>
			<div data-field>
				<label for="<?= $id ?>" class="<?= UI_LABEL ?>"><?= $f['label'] ?></label>
				<input id="<?= $id ?>" name="<?= $key ?>" type="text" inputmode="email" autocomplete="off" maxlength="500" class="<?= UI_INPUT ?>"
					value="<?= html_escape($nilai[$key]) ?>" placeholder="<?= $f['placeholder'] ?>" aria-describedby="<?= $id ?>-help">
				<p id="<?= $id ?>-help" class="mt-1 text-xs text-ink-600"><?= $f['help'] ?> Lebih dari satu: pisahkan dengan koma.</p>
				<?php if ($c && $c['diperbarui_pada']): ?>
					<p class="mt-1 text-xs text-ink-500">Diubah <?= html_escape($c['nama_lengkap'] ?: 'Admin') ?> · <?= tanggal_indo(substr($c['diperbarui_pada'], 0, 10), 'short') ?> <?= substr($c['diperbarui_pada'], 11, 5) ?></p>
				<?php endif; ?>
				<?php if ($nilai[$key] === ''): ?>
					<p class="mt-2 flex items-start gap-1.5 rounded-md bg-brand-peach-50 px-3 py-2 text-xs text-brand-peach-800" data-empty-warning><?= icon('warning', 'mt-px h-4 w-4 shrink-0') ?> Belum diisi — surat yang selesai tidak terkirim ke mana pun sampai alamat ini diisi.</p>
				<?php endif; ?>
			</div>
		<?php endforeach; ?>
	</div>
	<div class="flex justify-end border-t border-line-200 px-5 py-4">
		<button type="submit" class="<?= UI_BTN_PRIMARY ?>"><?= icon('check', 'h-4 w-4') ?> Simpan</button>
	</div>
</form>
