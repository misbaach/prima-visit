<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Bandingkan dua pelanggan (Pdc_gabung::banding, migrasi 079). Variabel: $pair (2× Customer_merge_model::profile, bergabung
 * terlama dulu), $retail (salah satu punya riwayat retail), $can_merge (retail → hanya Admin)
 */
$day = function ($date) { return $date ? tanggal_indo($date, 'short').' '.date('Y', strtotime($date)) : ''; };
$fact = function ($label, $value) {
	return '<div class="flex justify-between gap-4 py-2 text-sm"><dt class="shrink-0 text-ink-600">'.$label.'</dt><dd class="min-w-0 text-right font-medium text-ink-900">'
		.($value !== '' && $value !== NULL ? $value : '<span class="font-normal text-ink-500">—</span>').'</dd></div>';
};
?>

<?= page_header('Bandingkan pelanggan', 'Pilih data yang dipertahankan. Data lainnya digabung ke sana dan nomornya menjadi nomor lain.') ?>

<?php if ($retail): ?>
	<p class="mb-4 flex items-start gap-2 rounded-lg border border-line-200 bg-white px-4 py-3 text-sm text-ink-700" data-merge-retail>
		<?= icon('info', 'mt-0.5 h-4 w-4 shrink-0 text-ink-500') ?>
		<span>Salah satu pelanggan punya riwayat retail (LogBook / analisis kulit).<?= $can_merge ? '' : ' <strong class="font-semibold text-ink-900">Hanya Admin yang bisa menggabungkan.</strong>' ?></span>
	</p>
<?php endif; ?>

<div class="grid grid-cols-1 gap-4 md:grid-cols-2">
	<?php foreach ($pair as $i => $c): $other = $pair[1 - $i]; ?>
		<section class="<?= UI_CARD ?> flex flex-col p-5" data-merge-side="<?= (int) $c['id'] ?>">
			<p class="text-xs font-medium uppercase tracking-wide text-ink-600"><?= $i === 0 ? 'Bergabung lebih dulu' : 'Bergabung kemudian' ?></p>
			<h2 class="mt-1 text-lg font-semibold text-ink-900"><a href="<?= site_url('pdc/pelanggan/lihat/'.$c['id']) ?>" class="hover:text-accent-strong"><?= html_escape($c['nama_customer']) ?></a></h2>
			<p class="font-mono text-sm text-ink-700"><?= html_escape((string) $c['kode']) ?></p>
			<dl class="mt-3 flex-1 divide-y divide-line-100">
				<?= $fact('Nomor HP', format_hp($c['no_hp'])) ?>
				<?= $fact('Nomor lain', implode(', ', array_map('format_hp', $c['nomor_lain']))) ?>
				<?= $fact('Gender', html_escape((string) $c['gender'])) ?>
				<?= $fact('Tanggal lahir', $day($c['tanggal_lahir'])) ?>
				<?= $fact('Bergabung', $day($c['bergabung_pada'])) ?>
				<?= $fact('Belanja PDC', angka($c['transaksi']).' transaksi · '.rupiah_singkat($c['belanja'])) ?>
				<?= $fact('Terakhir belanja PDC', $day($c['terakhir'])) ?>
				<?= $fact('Riwayat retail', $c['retail'] ? angka($c['logbook']).' LogBook · '.angka($c['analisis']).' analisis kulit' : 'Tidak ada') ?>
				<?= $fact('Catatan · follow up', angka($c['catatan']).' · '.angka($c['followup'])) ?>
			</dl>
			<?php if ($can_merge): ?>
				<button type="button" class="<?= $i === 0 ? UI_BTN_PRIMARY : UI_BTN ?> mt-4 w-full" data-confirm-tone="primary"
					data-confirm-title="Pertahankan <?= html_escape((string) $c['kode']) ?>?"
					data-confirm="<?= html_escape($other['nama_customer'].' ('.$other['kode'].') digabung ke data ini: belanja, catatan, follow up, dan nomornya pindah ke sini. Admin / Admin PDC bisa membatalkan selama belum ada belanja baru.') ?>"
					data-confirm-ok="Gabungkan" data-confirm-url="pdc/gabung/simpan"
					data-confirm-data="<?= json_attr(array('utama' => (int) $c['id'], 'ganda' => (int) $other['id'])) ?>" data-merge-keep="<?= (int) $c['id'] ?>">
					<?= icon('check', 'h-4 w-4') ?> Pertahankan yang ini</button>
			<?php endif; ?>
		</section>
	<?php endforeach; ?>
</div>
<p class="mt-4 text-xs text-ink-600">Kode customer yang dipertahankan tetap. Data kosong (gender, tanggal lahir, alamat, dst.) diisi dari data yang digabungkan; tanggal bergabung memakai yang paling awal.</p>
