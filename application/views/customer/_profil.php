<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Kartu Profil Data Customer (satu kartu untuk semua peran, keputusan 16 Des 2026): identitas, profil kulit & alamat. Pemegang
 * pdc.serve ($can_pdc) juga melihat tanda "Data belum lengkap" & form lengkapi data (migrasi 077, docs/keputusan/
 * 2026-12-16-lengkapi-data-pdc.md): tanggal lahir & gender yang MASIH KOSONG boleh diisi peran PDC (dicatat siapa & kapan);
 * mengubah yang terisi tetap Admin (Ubah data). Variabel: $c, $can_pdc, PDC: $contact, $fills; $fact & $day (pembantu lihat.php)
 */
$needs = array_filter(array($c['kebutuhan_kulit'] ? str_replace(',', ', ', $c['kebutuhan_kulit']) : '', $c['kebutuhan_lain'] ? '"'.$c['kebutuhan_lain'].'"' : ''));
$miss  = $can_pdc ? Pdc_customer_model::missing($c, $contact) : array();
$empty = $can_pdc ? array_keys(array_filter(Pdc_customer_model::FILLABLE, function ($k) use ($c) { return empty($c[$k]); }, ARRAY_FILTER_USE_KEY)) : array();
$label = $can_pdc ? array_combine(array_keys(Pdc_customer_model::FILLABLE), array('Tanggal lahir', 'Gender')) : array();
?>
<section id="lengkapi" class="<?= UI_CARD ?> p-5" data-customer-profile data-pdc-profile-identity>
<div class="flex items-center justify-between gap-2">
	<h2 class="text-base font-semibold text-ink-900">Profil</h2>
	<?php if ($miss): ?>
		<span class="whitespace-nowrap rounded-md border border-brand-peach-300 bg-brand-peach-100 px-1.5 py-0.5 text-xs font-semibold text-brand-peach-800"
			data-pdc-incomplete>Data belum lengkap</span>
	<?php endif; ?>
</div>
<dl class="mt-2 divide-y divide-line-100">
	<?= $fact('Tanggal lahir', $c['tanggal_lahir'] ? $day($c['tanggal_lahir']).($c['umur'] !== NULL ? ' · '.$c['umur'].' th' : '') : '') ?>
	<?= $fact('Gender', html_escape((string) $c['gender'])) ?>
	<?php if ( ! empty($c['nomor_lain'])): ?><?= $fact('Nomor lain', '<span data-pdc-alias>'.implode(', ', array_map('format_hp', $c['nomor_lain'])).'</span>') ?><?php endif; ?>
	<?= $fact('Tipe kulit', html_escape((string) $c['tipe_kulit'])) ?>
	<?= $fact('Kebutuhan terakhir', html_escape(implode(', ', $needs))) ?>
	<?= $fact('Skincare sebelumnya', html_escape((string) $c['skincare_sebelumnya'])) ?>
	<?= $fact('Alamat', html_escape(implode(' — ', array_filter(array((string) $c['alamat'], $c['wilayah']))))) ?>
</dl>

<?php if ($empty): ?>
<form action="<?= site_url('pdc/pelanggan/lengkapi/'.$c['id']) ?>" method="post" class="mt-3 rounded-md bg-paper p-4 ring-1 ring-line-200" data-ajax-form
	data-pdc-fill-form>
	<p class="text-sm font-medium text-ink-900">Lengkapi data</p>
	<p class="<?= UI_HELP ?>">Tanyakan langsung ke pelanggan. Setelah tersimpan hanya Admin yang bisa mengubahnya.</p>
	<?php if (in_array('tanggal_lahir', $empty, TRUE)): ?>
		<div class="mt-3" data-field>
			<label for="pdc-fill-birth" class="<?= UI_LABEL ?>">Tanggal lahir</label>
			<input type="date" id="pdc-fill-birth" name="tanggal_lahir" class="<?= UI_INPUT ?>"
				min="<?= date('Y-m-d', strtotime('-100 years')) ?>" max="<?= date('Y-m-d', strtotime('-10 years')) ?>">
		</div>
	<?php endif; ?>
	<?php if (in_array('gender', $empty, TRUE)): ?>
		<fieldset class="mt-3" data-field>
			<legend class="<?= UI_LABEL ?>">Gender</legend>
			<div class="mt-1.5 flex flex-wrap gap-2">
				<?php foreach (Pdc_customer_model::GENDERS as $i => $g): ?>
					<label class="flex min-h-11 cursor-pointer items-center gap-2 rounded-md border border-line-300 bg-white px-3 text-sm text-ink-900 has-[:checked]:border-accent has-[:checked]:bg-accent-soft mouse:lg:min-h-9">
						<input type="radio" name="gender" value="<?= $g ?>" class="h-4 w-4 accent-accent" data-pdc-fill-gender="<?= $i ?>"> <?= $g ?>
					</label>
				<?php endforeach; ?>
			</div>
		</fieldset>
	<?php endif; ?>
	<div class="mt-3 flex justify-end"><button type="submit" class="<?= UI_BTN_PRIMARY ?>"><?= icon('check', 'h-4 w-4') ?> Simpan</button></div>
</form>
<?php endif; ?>

<?php if (in_array('persetujuan WhatsApp', $miss, TRUE)): ?>
	<p class="<?= UI_HELP ?> mt-3" data-pdc-fill-consent>Persetujuan WhatsApp belum dicatat — tanyakan, lalu catat di kartu Status kontak.</p>
<?php endif; ?>

<?php if ($fills): ?>
	<ul class="mt-3 space-y-1 border-t border-line-100 pt-3 text-xs text-ink-600" data-pdc-fill-log>
		<?php foreach ($fills as $f): ?>
			<li><?= $label[$f['kolom']] ?> diisi <?= html_escape((string) $f['oleh'] ?: 'pengguna terhapus') ?> · <?= waktu_lalu($f['pada']) ?></li>
		<?php endforeach; ?>
	</ul>
<?php endif; ?>
<?php if ($can_pdc): ?><p class="<?= UI_HELP ?> mt-3">Data salah? Tulis di catatan — perbaikan identitas dilakukan Admin (Ubah data).</p><?php endif; ?>
</section>
