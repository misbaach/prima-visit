<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Pengaturan live selling PDC (Pdc_live_pengaturan::index, izin pdc.live_settings — migrasi 084). Variabel: $accounts
 * (Pdc_live_setting_model::accounts — + BA hari ini), $bas (BA PDC aktif + target hari ini).
 */
$platform = Pdc_live_setting_model::PLATFORMS;
$owners   = Pdc_live_setting_model::OWNERS;
$today    = date('Y-m-d');
$day      = function ($date) { return tanggal_indo($date, 'short').' '.date('Y', strtotime($date)); };
$modal    = function ($id, $title, $action, $body, $submit) {
	return '<div id="'.$id.'" class="fixed inset-0 z-50 hidden items-end justify-center bg-ink-900/40 p-0 sm:items-center sm:p-4" data-modal role="dialog"'
		.' aria-modal="true" aria-labelledby="'.$id.'-title"><form class="flex max-h-full w-full max-w-lg flex-col rounded-t-lg bg-white shadow-xl sm:rounded-lg"'
		.' action="'.site_url($action).'" data-ajax-form novalidate data-'.$id.'-form><div class="flex items-center justify-between gap-3 border-b border-line-200 px-5 py-4">'
		.'<h3 id="'.$id.'-title" class="min-w-0 text-base font-semibold text-ink-900" data-modal-title>'.$title.'</h3>'
		.'<button type="button" class="'.UI_ICON_BTN.'" data-modal-close aria-label="Tutup">'.icon('x', 'h-5 w-5').'</button></div>'
		.'<div class="scrollbar-thin space-y-5 overflow-y-auto px-5 py-4">'.$body.'</div>'
		.'<div class="flex justify-end gap-2 border-t border-line-200 px-5 py-4"><button type="button" class="'.UI_BTN.'" data-modal-close>Batal</button>'
		.'<button type="submit" class="'.UI_BTN_PRIMARY.'">'.icon('check', 'h-4 w-4').' '.$submit.'</button></div></form></div>';
};
$since = function ($prefix) use ($today) {
	return '<div data-field><label for="'.$prefix.'-sejak" class="'.UI_LABEL.'">Berlaku sejak <span class="text-red-600">*</span></label>'
		.'<input id="'.$prefix.'-sejak" name="berlaku_sejak" type="date" required max="'.$today.'" class="'.UI_INPUT.'">'
		.'<p class="'.UI_HELP.'">Hari ini atau tanggal sebelumnya. Hari sebelum tanggal ini tetap memakai pengaturan lama.</p></div>';
};
$add = '<button type="button" class="'.UI_BTN_PRIMARY.'" data-modal-open="#live-account" data-title="Tambah akun live" data-fill="'
	.json_attr(array('platform' => 'shopee', 'pemilik' => 'primaderma', 'aktif' => TRUE)).'" data-live-account-add>'.icon('plus', 'h-4 w-4').' Tambah akun</button>';
?>

<?= page_header('Pengaturan live selling', 'Akun live di Shopee dan TikTok, BA yang memegangnya, dan target durasi live harian setiap BA.', $add) ?>

<section class="<?= UI_CARD ?> mb-6" aria-labelledby="live-accounts-title">
	<div class="border-b border-line-200 px-5 py-4">
		<h2 id="live-accounts-title" class="text-base font-semibold text-ink-900">Akun live</h2>
		<p class="text-sm text-ink-600">Satu akun dipegang satu BA. BA hanya bisa melapor untuk akun yang sedang dipegangnya.</p>
	</div>
	<?php if ( ! $accounts): ?>
		<?= empty_state('Belum ada akun live', 'Tekan "Tambah akun" untuk mendaftarkan toko Shopee atau TikTok.', 'play') ?>
	<?php else: ?>
	<div class="<?= UI_TABLE_WRAP ?>" tabindex="0" role="region" aria-label="Daftar akun live">
		<table data-cards class="min-w-full divide-y divide-line-100 text-sm" data-live-accounts>
			<thead class="bg-paper">
				<tr>
					<th scope="col" data-card="title" class="<?= UI_TH ?>">Akun</th>
					<th scope="col" class="<?= UI_TH ?>">Pemilik</th>
					<th scope="col" class="<?= UI_TH ?>">BA penanggung jawab</th>
					<th scope="col" class="<?= UI_TH ?>">Status</th>
					<th scope="col" data-card="actions" class="<?= UI_TH ?>"><span class="sr-only">Aksi</span></th>
				</tr>
			</thead>
			<tbody class="divide-y divide-line-100">
				<?php foreach ($accounts as $a): ?>
					<tr data-live-account="<?= (int) $a['id'] ?>">
						<td class="<?= UI_TD ?>">
							<span class="font-medium text-ink-900"><?= html_escape($a['nama_toko']) ?></span>
							<span class="ml-1 rounded bg-line-100 px-1.5 py-0.5 text-xs text-ink-700"><?= $platform[$a['platform']] ?></span>
							<?php if ($a['shopee_user_id']): ?><p class="text-xs tabular text-ink-600">User Id <?= html_escape($a['shopee_user_id']) ?></p><?php endif; ?>
						</td>
						<td class="<?= UI_TD ?> text-ink-700"><?= $a['pemilik'] === 'mitra' ? 'Mitra · '.html_escape($a['nama_mitra']) : $owners['primaderma'] ?></td>
						<td class="<?= UI_TD ?>" data-live-account-ba>
							<?php if ($a['ba_id']): ?>
								<span class="text-ink-900"><?= html_escape($a['ba_nama']) ?></span><p class="text-xs text-ink-600">sejak <?= $day($a['ba_sejak']) ?></p>
							<?php else: ?><span class="text-amber-800">Belum ada BA</span><?php endif; ?>
						</td>
						<td class="<?= UI_TD ?>"><?= $a['aktif'] ? '<span class="rounded bg-brand-mint-50 px-2 py-0.5 text-xs font-medium text-brand-mint-800">Aktif</span>'
							: '<span class="rounded bg-line-100 px-2 py-0.5 text-xs font-medium text-ink-700">Nonaktif</span>' ?></td>
						<td class="<?= UI_TD ?> whitespace-nowrap text-right">
							<div class="flex flex-wrap justify-end gap-2">
								<button type="button" class="<?= UI_BTN ?>" data-modal-open="#live-host" data-title="<?= html_escape('BA · '.$a['nama_toko']) ?>"
									data-fill="<?= json_attr(array('akun_id' => (int) $a['id'], 'user_id' => $a['ba_id'], 'berlaku_sejak' => $today)) ?>" data-live-host-open><?= icon('user', 'h-4 w-4') ?> Atur BA</button>
								<button type="button" class="<?= UI_BTN ?>" data-modal-open="#live-account" data-title="Ubah akun live"
									data-fill="<?= json_attr(array_intersect_key($a, array_flip(array('id', 'platform', 'nama_toko', 'pemilik', 'nama_mitra', 'shopee_user_id')))
										+ array('aktif' => (bool) $a['aktif'])) ?>" data-live-account-edit><?= icon('pencil', 'h-4 w-4') ?> Ubah</button>
							</div>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php endif; ?>
</section>

<section class="<?= UI_CARD ?>" aria-labelledby="live-targets-title">
	<div class="border-b border-line-200 px-5 py-4">
		<h2 id="live-targets-title" class="text-base font-semibold text-ink-900">Target durasi harian</h2>
		<p class="text-sm text-ink-600">Total durasi semua sesi BA dalam sehari. Bila kurang, hari itu ditandai peringatan.</p>
	</div>
	<?php if ( ! $bas): ?>
		<?= empty_state('Belum ada BA PDC', 'Buat akun dengan peran BA PDC di menu Pengguna.', 'users') ?>
	<?php else: ?>
	<div class="<?= UI_TABLE_WRAP ?>" tabindex="0" role="region" aria-label="Target durasi per BA">
		<table data-cards class="min-w-full divide-y divide-line-100 text-sm" data-live-targets>
			<thead class="bg-paper">
				<tr>
					<th scope="col" data-card="title" class="<?= UI_TH ?>">BA</th>
					<th scope="col" class="<?= UI_TH ?> text-right">Target hari ini</th>
					<th scope="col" class="<?= UI_TH ?>">Berlaku sejak</th>
					<th scope="col" data-card="actions" class="<?= UI_TH ?>"><span class="sr-only">Aksi</span></th>
				</tr>
			</thead>
			<tbody class="divide-y divide-line-100">
				<?php foreach ($bas as $b): $m = $b['menit'] === NULL ? NULL : (int) $b['menit']; ?>
					<tr data-live-target="<?= (int) $b['id'] ?>">
						<td class="<?= UI_TD ?> font-medium text-ink-900"><?= html_escape($b['nama_lengkap']) ?></td>
						<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular" data-live-target-value><?= $m === NULL ? '<span class="text-amber-800">Belum diatur</span>'
							: ($m ? '<span class="font-medium text-ink-900">'.jam_menit($m * 60).'</span>' : '<span class="text-ink-600">Tanpa target</span>') ?></td>
						<td class="<?= UI_TD ?> whitespace-nowrap text-ink-700"><?= $b['sejak'] ? $day($b['sejak']) : '—' ?></td>
						<td class="<?= UI_TD ?> whitespace-nowrap text-right">
							<button type="button" class="<?= UI_BTN ?>" data-modal-open="#live-target" data-title="<?= html_escape('Target · '.$b['nama_lengkap']) ?>"
								data-fill="<?= json_attr(array('user_id' => (int) $b['id'], 'jam' => $m === NULL ? '' : intdiv($m, 60), 'menit' => $m === NULL ? '' : $m % 60, 'berlaku_sejak' => $today)) ?>"
								data-live-target-open><?= icon('clock', 'h-4 w-4') ?> Ubah target</button>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php endif; ?>
</section>

<?php
$opts = function (array $list) { $h = ''; foreach ($list as $k => $v) $h .= '<option value="'.$k.'">'.html_escape($v).'</option>'; return $h; };
$ba_opts = '<option value="">Tanpa BA</option>';
foreach ($bas as $b) $ba_opts .= '<option value="'.(int) $b['id'].'">'.html_escape($b['nama_lengkap']).'</option>';

echo $modal('live-account', 'Tambah akun live', 'pdc/live/pengaturan/simpan_akun', '<input type="hidden" name="id">'
	.'<div data-field><label for="la-platform" class="'.UI_LABEL.'">Platform <span class="text-red-600">*</span></label>'
	.'<select id="la-platform" name="platform" required class="'.UI_INPUT.'">'.$opts($platform).'</select></div>'
	.'<div data-field><label for="la-toko" class="'.UI_LABEL.'">Nama toko <span class="text-red-600">*</span></label>'
	.'<input id="la-toko" name="nama_toko" type="text" required minlength="3" maxlength="120" class="'.UI_INPUT.'" placeholder="Nama toko seperti di Shopee / TikTok"></div>'
	.'<div data-field><label for="la-pemilik" class="'.UI_LABEL.'">Pemilik <span class="text-red-600">*</span></label>'
	.'<select id="la-pemilik" name="pemilik" required class="'.UI_INPUT.'">'.$opts($owners).'</select></div>'
	.'<div data-field><label for="la-mitra" class="'.UI_LABEL.'">Nama mitra</label>'
	.'<input id="la-mitra" name="nama_mitra" type="text" maxlength="120" class="'.UI_INPUT.'"><p class="'.UI_HELP.'">Wajib bila pemiliknya mitra.</p></div>'
	.'<div data-field><label for="la-userid" class="'.UI_LABEL.'">User Id Shopee</label>'
	.'<input id="la-userid" name="shopee_user_id" type="text" inputmode="numeric" maxlength="30" class="'.UI_INPUT.' tabular">'
	.'<p class="'.UI_HELP.'">Khusus Shopee, opsional. Tercantum di file ekspor; nanti dipakai untuk mencocokkan ekspor bulanan.</p></div>'
	.'<label class="flex min-h-11 items-center gap-2 text-sm text-ink-900"><input type="checkbox" name="aktif" value="1" class="h-4 w-4 rounded border-line-300"> Aktif</label>',
	'Simpan akun');

echo $modal('live-host', 'Atur BA', 'pdc/live/pengaturan/simpan_ba', '<input type="hidden" name="akun_id">'
	.'<div data-field><label for="lh-ba" class="'.UI_LABEL.'">BA penanggung jawab</label>'
	.'<select id="lh-ba" name="user_id" class="'.UI_INPUT.'">'.$ba_opts.'</select>'
	.'<p class="'.UI_HELP.'">Laporan yang sudah masuk tetap milik BA yang melaporkannya.</p></div>'.$since('lh'), 'Simpan');

echo $modal('live-target', 'Ubah target', 'pdc/live/pengaturan/simpan_target', '<input type="hidden" name="user_id">'
	.'<fieldset data-field><legend class="'.UI_LABEL.'">Target per hari</legend><p class="'.UI_HELP.'" id="lt-help">Isi 0 jam 0 menit bila BA ini tanpa target.</p>'
	.'<div class="mt-1.5 grid grid-cols-2 gap-2"><label class="block text-xs text-ink-600">Jam<input name="jam" type="number" inputmode="numeric" min="0" max="24"'
	.' aria-describedby="lt-help" class="'.UI_INPUT.' tabular"></label><label class="block text-xs text-ink-600">Menit<input name="menit" type="number"'
	.' inputmode="numeric" min="0" max="59" aria-describedby="lt-help" class="'.UI_INPUT.' tabular"></label></div></fieldset>'.$since('lt'), 'Simpan target');
?>
