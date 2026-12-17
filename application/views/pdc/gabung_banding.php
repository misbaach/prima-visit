<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Bandingkan dua pelanggan (Pdc_gabung::banding, migrasi 079; revisi UI 17 Des 2026). Variabel: $pair (2× Customer_merge_model::profile,
 * bergabung terlama dulu), $retail (salah satu punya riwayat retail), $can_merge (retail → hanya Admin), $hint (Pdc_gabung::phone_hint).
 * Tabel: satu kolom per pelanggan, isi berbeda diberi latar kuning (amber — palet brand tidak punya kuning; brand-cream terbaca hijau limau), baris kosong di keduanya diringkas di kaki tabel.
 * "Pertahankan" (radio data-merge-keep) memilih panel hasil data-merge-result yang tampil — assets/js/pdc-gabung.js.
 */
$day = function ($date) { return $date ? tanggal_indo($date, 'short').' '.date('Y', strtotime($date)) : ''; };
$hps = function (array $list) { return implode(', ', array_map('format_hp', $list)); };
$fields = array(
	'Nomor HP'            => function ($c) { return format_hp($c['no_hp']); },
	'Nomor lain'          => function ($c) use ($hps) { return $hps($c['nomor_lain']); },
	'Gender'              => function ($c) { return html_escape((string) $c['gender']); },
	'Tanggal lahir'       => function ($c) use ($day) { return $day($c['tanggal_lahir']); },
	'Bergabung'           => function ($c) use ($day) { return $day($c['bergabung_pada']); },
	'Belanja PDC'         => function ($c) { return $c['transaksi'] ? angka($c['transaksi']).' transaksi, '.rupiah_singkat($c['belanja']) : 'Belum ada'; },
	'Terakhir belanja'    => function ($c) use ($day) { return $day($c['terakhir']); },
	'Riwayat retail'      => function ($c) { return $c['retail'] ? angka($c['logbook']).' LogBook, '.angka($c['analisis']).' analisis kulit' : 'Tidak ada'; },
	'Catatan / follow up' => function ($c) { return angka($c['catatan']).' / '.angka($c['followup']); },
);
$rows = array();
$blank = array();
foreach ($fields as $label => $get){
	$v = array($get($pair[0]), $get($pair[1]));
	if ($v[0] === '' && $v[1] === '') $blank[] = mb_strtolower($label);
	else $rows[$label] = $v;
}
$result = function ($k, $o) use ($day, $hps) {
	$other  = array_values(array_unique(array_filter(array_merge(array($o['no_hp']), $k['nomor_lain'], $o['nomor_lain']))));
	$joined = array_filter(array($k['bergabung_pada'], $o['bergabung_pada']));
	return array('Kode' => html_escape((string) $k['kode']), 'Nomor utama' => format_hp($k['no_hp']), 'Nomor lain' => $hps($other),
		'Total belanja' => angka($k['transaksi'] + $o['transaksi']).' transaksi, '.rupiah_singkat($k['belanja'] + $o['belanja']),
		'Bergabung' => $joined ? $day(min($joined)) : '');
};
$dash = '<span class="text-ink-500">—</span>';
?>

<?= page_header('Bandingkan pelanggan', 'Pilih data yang dipertahankan. Baris kuning menandakan isi yang berbeda.') ?>

<?php if ($hint): ?>
	<p class="mb-4 flex items-start gap-2.5 rounded-lg border border-brand-pink-300 bg-brand-pink-50 px-4 py-3 text-sm text-brand-pink-900" data-merge-hint>
		<?= icon('warning', 'mt-0.5 h-4 w-4 shrink-0 text-accent') ?><span><?= html_escape($hint) ?></span>
	</p>
<?php endif; ?>
<?php if ($retail): ?>
	<p class="mb-4 flex items-start gap-2.5 rounded-lg border border-line-200 bg-white px-4 py-3 text-sm text-ink-700" data-merge-retail>
		<?= icon('info', 'mt-0.5 h-4 w-4 shrink-0 text-ink-500') ?>
		<span>Salah satu pelanggan punya riwayat retail (LogBook / analisis kulit).<?= $can_merge ? '' : ' <strong class="font-semibold text-ink-900">Hanya Admin yang bisa menggabungkan.</strong>' ?></span>
	</p>
<?php endif; ?>

<section class="<?= UI_CARD ?> overflow-hidden" data-merge-table>
	<div class="overflow-x-auto">
		<table class="w-full min-w-[20rem] table-fixed text-sm">
			<colgroup><col class="w-24 sm:w-48"><col><col></colgroup>
			<thead class="border-b border-line-200 bg-paper">
				<tr>
					<th scope="col" class="px-3 py-3 text-left align-top text-xs font-medium text-ink-600 sm:px-4">Data</th>
					<?php foreach ($pair as $i => $c): ?>
						<th scope="col" class="px-3 py-3 text-left align-top font-normal sm:px-4" data-merge-side="<?= (int) $c['id'] ?>">
							<a href="<?= site_url('customer/lihat/'.$c['id']) ?>" class="break-words font-semibold text-ink-900 hover:text-accent-strong"><?= html_escape($c['nama_customer']) ?></a>
							<?php if ($can_merge): ?>
								<label class="mt-1 flex min-h-11 cursor-pointer items-center gap-1.5 text-xs text-ink-700 sm:gap-2 sm:text-sm mouse:lg:min-h-8">
									<input type="radio" name="merge-keep" value="<?= (int) $c['id'] ?>" class="h-4 w-4 shrink-0 accent-accent" data-merge-keep="<?= (int) $c['id'] ?>" <?= $i === 0 ? 'checked' : '' ?>>
									<span>Pertahankan <span class="tabular font-medium text-ink-900"><?= html_escape((string) $c['kode']) ?></span></span>
								</label>
							<?php else: ?>
								<p class="mt-1 tabular text-ink-700"><?= html_escape((string) $c['kode']) ?></p>
							<?php endif; ?>
						</th>
					<?php endforeach; ?>
				</tr>
			</thead>
			<tbody class="divide-y divide-line-100">
				<?php foreach ($rows as $label => $v): $diff = $v[0] !== $v[1]; ?>
					<tr <?= $diff ? 'data-merge-diff' : '' ?>>
						<th scope="row" class="px-3 py-2.5 text-left align-top font-normal text-ink-600 sm:px-4"><?= $label ?><?= $diff ? '<span class="sr-only"> (berbeda)</span>' : '' ?></th>
						<?php foreach ($v as $value): ?>
							<td class="break-words px-3 py-2.5 align-top text-ink-900 sm:px-4 <?= $diff ? 'bg-amber-100/70' : '' ?>"><?= $value !== '' ? $value : $dash ?></td>
						<?php endforeach; ?>
					</tr>
				<?php endforeach; ?>
			</tbody>
			<?php if ($blank): ?>
				<tfoot class="border-t border-line-200">
					<tr><td colspan="3" class="px-3 py-3 text-xs sm:px-4 text-ink-600" data-merge-blank>Kosong di keduanya: <?= implode(', ', $blank) ?>.</td></tr>
				</tfoot>
			<?php endif; ?>
		</table>
	</div>
</section>

<section class="<?= UI_CARD ?> mt-4 p-5" data-merge-result-card>
	<h2 class="text-base font-semibold text-ink-900">Hasil setelah digabung</h2>
	<?php foreach ($pair as $i => $c): ?>
		<div class="<?= $i === 0 ? '' : 'hidden' ?>" data-merge-result="<?= (int) $c['id'] ?>">
			<dl class="mt-3 grid grid-cols-2 gap-x-6 gap-y-3 text-sm sm:flex sm:flex-wrap sm:gap-x-12">
				<?php foreach ($result($c, $pair[1 - $i]) as $label => $value): ?>
					<div class="min-w-0"><dt class="text-xs text-ink-600"><?= $label ?></dt><dd class="mt-0.5 break-words font-medium text-ink-900 tabular"><?= $value !== '' ? $value : $dash ?></dd></div>
				<?php endforeach; ?>
			</dl>
			<?php if ($can_merge): $other = $pair[1 - $i]; ?>
				<div class="mt-5 flex flex-wrap justify-end gap-3 border-t border-line-200 pt-4">
					<a href="<?= site_url('pdc/gabung') ?>" class="<?= UI_BTN ?>">Batal</a>
					<button type="button" class="<?= UI_BTN_PRIMARY ?>" data-confirm-tone="primary" data-confirm-title="Pertahankan <?= html_escape((string) $c['kode']) ?>?"
						data-confirm="<?= html_escape($other['nama_customer'].' ('.$other['kode'].') digabung ke data ini: belanja, catatan, follow up, dan nomornya pindah ke sini. Admin / Admin PDC bisa membatalkan selama belum ada belanja baru.') ?>"
						data-confirm-ok="Gabungkan" data-confirm-url="pdc/gabung/simpan"
						data-confirm-data="<?= json_attr(array('utama' => (int) $c['id'], 'ganda' => (int) $other['id'])) ?>" data-merge-submit="<?= (int) $c['id'] ?>">Gabungkan data</button>
				</div>
			<?php endif; ?>
		</div>
	<?php endforeach; ?>
	<p class="mt-4 text-xs text-ink-600">Kode yang dipertahankan tetap. Data kosong (gender, tanggal lahir, alamat, dst.) diisi dari data yang digabungkan; tanggal bergabung memakai yang paling awal.</p>
</section>
<?= page_script('pdc-gabung') ?>
