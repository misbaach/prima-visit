<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Pengaturan → Kode pabrik (Pengaturan::kode, Admin, migrasi 123). Variabel: $toko & $karyawan = array(rows: Ufi_kode_model::codes,
 * options: id => label). Satu form per kode; pilihan bawaan = tautan sekarang, atau saran bila belum tertaut.
 */
$day   = function ($date) { return $date ? tanggal_indo($date, 'short').' '.date('Y', strtotime($date)) : '—'; };
$parts = array(
	'toko'     => array('Kode toko', 'store', 'Absensi & jadwal pabrik memakai kode toko STR-…, berbeda dari kode toko di data toko. Tautkan toko dulu: saran kode karyawan ikut lebih tepat.'),
	'karyawan' => array('Kode karyawan', 'users', 'Daftar karyawan pabrik belum mengirim kode karyawan, jadi kode di absensi perlu dicocokkan ke akun. Saran: absen di sedikit toko → BA yang ditugaskan di toko itu; berkeliling → TL yang memegang kotanya.'),
);
?>

<?= page_header('Kode pabrik', 'Cocokkan kode dari absensi & jadwal pabrik dengan toko dan akun di Prima Field. Saran hanya bantuan — tidak ada yang tertaut sebelum disimpan.') ?>

<div class="space-y-6">
<?php foreach ($parts as $jenis => $p): $rows = ${$jenis}['rows']; $opts = ${$jenis}['options'];
	$open = count(array_filter($rows, function ($r) { return $r['target'] === NULL; })); ?>
<section class="<?= UI_CARD ?>" aria-labelledby="kode-<?= $jenis ?>" data-kode-part="<?= $jenis ?>">
	<div class="border-b border-line-200 px-5 py-4">
		<h2 id="kode-<?= $jenis ?>" class="flex items-center gap-2 text-base font-semibold text-ink-900"><?= icon($p[1], 'h-5 w-5 text-ink-500') ?> <?= $p[0] ?>
			<span class="text-sm font-normal text-ink-600" data-kode-open><?= $open ? angka($open).' dari '.angka(count($rows)).' belum ditautkan' : 'semua sudah ditautkan' ?></span></h2>
		<p class="mt-1 max-w-3xl text-sm text-ink-600"><?= $p[2] ?></p>
	</div>
	<?php if ( ! $rows): ?>
		<?= empty_state('Belum ada kode', 'Kode muncul sendiri setelah sinkron absensi / jadwal pabrik.', $p[1]) ?>
	<?php else: ?>
	<div class="<?= UI_TABLE_WRAP ?>">
		<table data-cards class="min-w-full divide-y divide-line-100 text-sm">
			<thead class="bg-paper">
				<tr>
					<th scope="col" data-card="title" class="<?= UI_TH ?>">Kode dari pabrik</th>
					<th scope="col" class="<?= UI_TH ?> text-right">Catatan</th>
					<th scope="col" class="<?= UI_TH ?>">Terakhir</th>
					<th scope="col" data-card="actions" class="<?= UI_TH ?>">Ditautkan ke</th>
				</tr>
			</thead>
			<tbody class="divide-y divide-line-100">
				<?php foreach ($rows as $r): $kode = (string) $r['kode']; $id = $jenis.'-'.$kode;
					$pick = $r['target'] !== NULL ? (int) $r['target'] : (int) $r['saran']; $hint = $r['target'] === NULL && $r['saran']; ?>
					<tr class="align-top" id="<?= html_escape($id) ?>" data-kode-row="<?= html_escape($id) ?>">
						<td class="<?= UI_TD ?>">
							<span class="font-medium tabular text-ink-900"><?= html_escape($kode) ?></span>
							<?php if ($r['target'] === NULL): ?><p class="text-xs font-medium text-brand-peach-800">Belum ditautkan</p><?php endif; ?>
							<?php if ($r['ringkas']): ?><p class="mt-1 max-w-xs text-xs text-ink-600" data-kode-ringkas><?= html_escape($r['ringkas']) ?></p><?php endif; ?>
						</td>
						<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-900"><?= angka($r['catatan']) ?></td>
						<td class="<?= UI_TD ?> whitespace-nowrap"><?= $day($r['terakhir']) ?></td>
						<td class="<?= UI_TD ?>"><div class="w-full">
							<form action="<?= site_url('pengaturan/simpan_kode') ?>" method="post" class="flex flex-wrap items-start gap-2" data-ajax-form data-reset="false" data-kode-form>
								<input type="hidden" name="jenis" value="<?= $jenis ?>">
								<input type="hidden" name="kode" value="<?= html_escape($kode) ?>">
								<div class="min-w-0 flex-1 basis-56" data-field>
									<label for="pilih-<?= html_escape($id) ?>" class="sr-only"><?= $p[0].' '.html_escape($kode) ?></label>
									<select id="pilih-<?= html_escape($id) ?>" name="target" class="<?= UI_FILTER ?>">
										<option value="">— Belum ditautkan —</option>
										<?php foreach ($opts as $oid => $label): ?>
											<option value="<?= (int) $oid ?>" <?= $pick === (int) $oid ? 'selected' : '' ?>><?= html_escape($label) ?></option>
										<?php endforeach; ?>
									</select>
								</div>
								<button type="submit" class="<?= $hint ? UI_BTN_PRIMARY : UI_BTN ?>"><?= $hint ? 'Benar, simpan' : 'Simpan' ?></button>
							</form>
							<?php if ($hint): ?>
								<p class="mt-1 text-xs text-ink-600" data-kode-saran><span class="font-medium text-ink-900">Saran</span> · <?= html_escape($r['saran_teks']) ?> — periksa dulu sebelum disimpan.</p>
							<?php elseif ($r['target'] !== NULL && ! $r['manual']): ?>
								<p class="mt-1 text-xs text-ink-600">Tertaut otomatis lewat kode pabrik di data <?= $jenis === 'toko' ? 'toko' : 'akun' ?>.</p>
							<?php elseif ($r['pada']): ?>
								<p class="mt-1 text-xs text-ink-600" data-kode-by>Diatur <?= html_escape($r['oleh'] ?: 'pengguna terhapus') ?> · <?= waktu_lalu($r['pada']) ?></p>
							<?php endif; ?>
						</div></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php endif; ?>
</section>
<?php endforeach; ?>
</div>
