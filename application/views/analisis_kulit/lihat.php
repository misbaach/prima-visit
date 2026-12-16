<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Satu halaman per customer: selalu hasil cek TERAKHIR. Dropdown "Bandingkan dengan" memilih pemeriksaan lama (?banding=<id>)
 * → setiap kartu menampilkan Lama vs Baru (foto, kondisi, rata-rata) di tempat yang sama.
 * Variabel: $a (pemeriksaan terakhir + customer + results + produk), $others (pemeriksaan lain, terbaru dulu), $b (pemeriksaan lama | NULL),
 * $diff (Skin_analysis_model::compare($b, $a) | NULL), $can_delete, $skin_base (awal URL halaman),
 * $pdc_items (Pdc_customer_model::top_items s.d. tanggal cek — barang Primaderma Center yang dibeli; kosong bila tanpa izin pdc.linevu)
 */
$umur  = Customer_model::age($a['tanggal_lahir']);
$date  = function ($r) { return tanggal_indo($r['tanggal_pemeriksaan'], 'short'); };
$named = function (array $labels, $v) { return $v !== NULL && isset($labels[$v]) ? html_escape($labels[$v]) : '—'; };
$photo = function ($r, $key, $caption) {
	$img = ! empty($r['results'][$key]['foto']) ? '<img src="'.html_escape(skin_photo_src($r['results'][$key]['foto'])).'" alt="Foto '.html_escape(Skin_analysis_model::METRICS[$key]['label'].' '.$caption).'" loading="lazy" decoding="async" class="h-full w-full object-contain">' : '';
	return '<figure class="overflow-hidden rounded-lg bg-ink-900"><div class="aspect-[3/4]">'.$img.'</div>'
		.($caption !== '' ? '<figcaption class="px-2 py-1.5 text-center text-xs font-medium text-white">'.html_escape($caption).'</figcaption>' : '').'</figure>';
};
// Satu nilai: tanpa pembanding = nilai baru saja; dengan pembanding = Lama vs Baru
$versus = function ($old, $new) use ($b) {
	if ( ! $b) return '<span class="text-lg font-semibold tabular text-ink-900">'.$new.'</span>';
	return '<span class="flex flex-wrap items-baseline gap-x-1.5 tabular"><span class="text-ink-600">'.$old.'</span><span class="text-xs text-ink-500">vs</span>'
		.'<span class="text-lg font-semibold text-ink-900">'.$new.'</span></span>';
};
// Produk yang dipakai pada satu pemeriksaan (migrasi 035) + lama pemakaian sampai tanggal cek
$products = function (array $r) {
	if ( ! $r['produk']) return '<p class="text-sm text-ink-500">Tidak ada produk yang dicatat.</p>';
	$html = '<ul class="divide-y divide-line-100">';
	foreach ($r['produk'] as $p){
		$days = (int) date_diff(date_create($p['tanggal_beli']), date_create($r['tanggal_pemeriksaan']))->format('%r%a');
		$html .= '<li class="py-2" data-used-product="'.(int) $p['produk_id'].'"><p class="text-sm font-medium text-ink-900">'.html_escape(nama_ringkas($p['nama_produk'])).'</p>'
			.'<p class="text-xs text-ink-600">Dibeli '.tanggal_indo($p['tanggal_beli'], 'short').($days > 0 ? ' · dipakai ±'.$days.' hari sebelum cek' : ($days === 0 ? ' · dibeli di hari cek' : '')).'</p></li>';
	}
	return $html.'</ul>';
};
$lama = $b ? 'Lama · '.$date($b) : '';
$baru = $b ? 'Baru · '.$date($a) : '';
$summary = array('usia_kulit' => array('Usia kulit', ' th'), 'kelembapan_total' => array('Kelembapan total', '%'), 'kelembapan_t' => array('Kelembapan zona T', '%'),
	'kelembapan_u' => array('Kelembapan zona U', '%'), 'kemerahan' => array('Kemerahan', ' / 5'), 'jerawat' => array('Jerawat', ' / 5'));
$actions = ($can_delete ? '<button type="button" class="'.UI_BTN_DANGER_OUTLINE.'" data-confirm-title="Hapus hasil analisis?" data-confirm-ok="Hapus permanen"'
		.' data-confirm="'.html_escape('Pemeriksaan terakhir '.$a['nama_customer'].' tanggal '.tanggal_indo($a['tanggal_pemeriksaan']).' beserta 11 fotonya akan dihapus permanen dan tidak bisa dikembalikan. Data customer tidak ikut terhapus.').'"'
		.' data-confirm-url="'.$skin_base.'/hapus/'.(int) $a['id'].'">'.icon('trash', 'h-4 w-4').' Hapus</button>' : '');
?>

<?= page_header('Analisis Kulit '.$a['nama_customer'], 'Hasil cek kulit terakhir · '.tanggal_indo($a['tanggal_pemeriksaan']).' · '.(count($others) + 1).'× cek', $actions) ?>

<!-- Data diri customer -->
<section class="<?= UI_CARD ?> mb-6 p-5" aria-labelledby="h-customer">
	<h2 id="h-customer" class="text-base font-semibold text-ink-900">Data customer</h2>
	<dl class="mt-3 grid grid-cols-2 gap-x-6 gap-y-3 text-sm sm:grid-cols-3 lg:grid-cols-4">
		<div><dt class="text-ink-600">Nama</dt><dd class="font-medium text-ink-900"><?= html_escape($a['nama_customer']) ?></dd></div>
		<div><dt class="text-ink-600">Nomor HP</dt><dd class="tabular text-ink-900"><?= html_escape(format_hp($a['no_hp'])) ?></dd></div>
		<div><dt class="text-ink-600">Gender</dt><dd class="text-ink-900"><?= html_escape($a['gender'] ?: '—') ?></dd></div>
		<div><dt class="text-ink-600">Tanggal lahir</dt><dd class="text-ink-900"><?= $a['tanggal_lahir'] ? tanggal_indo($a['tanggal_lahir'], 'short').' ('.$umur.' th)' : '—' ?></dd></div>
		<div><dt class="text-ink-600">Tipe kulit (mesin)</dt><dd class="text-ink-900"><?= html_escape($a['tipe_kulit'] ?: '—') ?></dd></div>
		<div><dt class="text-ink-600">Toko</dt><dd class="text-ink-900"><?= html_escape($a['nama_toko'] ?: '—') ?></dd></div>
		<div><dt class="text-ink-600">Diinput oleh</dt><dd class="text-ink-900"><?= html_escape($a['pembuat']) ?></dd></div>
		<div><dt class="text-ink-600">Persetujuan</dt><dd class="text-ink-900"><?= tanggal_indo(substr($a['persetujuan_pada'], 0, 10), 'short').', '.substr($a['persetujuan_pada'], 11, 5) ?></dd></div>
	</dl>
</section>

<?php if ($others): ?>
<!-- Bandingkan dengan pemeriksaan lama (langsung diperbarui saat dipilih) -->
<form method="get" action="<?= site_url($skin_base.'/lihat/'.$a['id']) ?>" class="<?= UI_CARD ?> mb-6 p-4 sm:p-5">
	<label for="banding" class="<?= UI_LABEL ?>">Bandingkan dengan pemeriksaan lama</label>
	<div class="flex flex-col gap-2 sm:flex-row sm:items-end">
		<select id="banding" name="banding" class="<?= UI_INPUT ?> sm:max-w-md" data-autosubmit>
			<option value="">— Pilih tanggal pemeriksaan —</option>
			<?php foreach ($others as $o): ?>
				<option value="<?= (int) $o['id'] ?>" <?= $b && (int) $b['id'] === (int) $o['id'] ? 'selected' : '' ?>><?= $date($o) ?> · usia kulit <?= skin_value($o['usia_kulit']) ?></option>
			<?php endforeach; ?>
		</select>
		<?php if ($b): ?><a href="<?= site_url($skin_base.'/lihat/'.$a['id']) ?>" class="<?= UI_BTN ?>"><?= icon('x', 'h-4 w-4') ?> Tutup perbandingan</a><?php endif; ?>
		<?php if ($b && $can_delete): ?>
			<button type="button" class="<?= UI_BTN_DANGER_OUTLINE ?>" data-confirm-title="Hapus pemeriksaan lama?" data-confirm-ok="Hapus permanen"
				data-confirm="<?= html_escape('Pemeriksaan '.$a['nama_customer'].' tanggal '.tanggal_indo($b['tanggal_pemeriksaan']).' beserta 11 fotonya akan dihapus permanen. Pemeriksaan terakhir & data customer tidak ikut terhapus.') ?>"
				data-confirm-url="<?= $skin_base ?>/hapus/<?= (int) $b['id'] ?>"><?= icon('trash', 'h-4 w-4') ?> Hapus pemeriksaan lama ini</button>
		<?php endif; ?>
	</div>
	<?php if ($b): ?>
		<p class="mt-3 flex flex-wrap items-center gap-2 text-sm text-ink-700" role="status">
			<?= $date($b) ?> → <?= $date($a) ?>:
			<?php foreach (array('membaik', 'memburuk', 'tetap', 'berubah') as $v): if ($v === 'berubah' && ! $diff['jumlah'][$v]) continue; ?>
				<span class="inline-flex items-center gap-1"><b class="tabular"><?= $diff['jumlah'][$v] ?></b><?= skin_verdict_chip($v) ?></span>
			<?php endforeach; ?>
		</p>
	<?php endif; ?>
	<noscript><button type="submit" class="<?= UI_BTN_PRIMARY ?> mt-3">Bandingkan</button></noscript>
</form>
<?php endif; ?>

<?php if ($a['produk'] || ($b && $b['produk'])): ?>
<!-- Produk Primaderma yang dipakai customer -->
<section class="<?= UI_CARD ?> mb-6 p-5" aria-labelledby="h-produk" data-analysis-products>
	<h2 id="h-produk" class="text-base font-semibold text-ink-900">Produk yang dipakai<?= $b ? ' <span class="text-sm font-normal text-ink-600">(lama vs baru)</span>' : '' ?></h2>
	<?php if ($b): ?>
		<div class="mt-3 grid grid-cols-1 gap-x-6 gap-y-4 sm:grid-cols-2">
			<div data-products-of="lama"><p class="text-xs font-medium uppercase tracking-wide text-ink-600"><?= html_escape($lama) ?></p><?= $products($b) ?></div>
			<div data-products-of="baru"><p class="text-xs font-medium uppercase tracking-wide text-ink-600"><?= html_escape($baru) ?></p><?= $products($a) ?></div>
		</div>
	<?php else: ?>
		<div class="mt-2" data-products-of="baru"><?= $products($a) ?></div>
	<?php endif; ?>
</section>
<?php endif; ?>

<?php if ($pdc_items): ?>
<!-- Barang Primaderma Center yang dibeli customer s.d. pemeriksaan ini (kasir POS Jubelio, migrasi 082) -->
<section class="<?= UI_CARD ?> mb-6 p-5" aria-labelledby="h-pdc-items" data-analysis-pdc-items>
	<h2 id="h-pdc-items" class="text-base font-semibold text-ink-900">Dibeli di Primaderma Center</h2>
	<p class="mt-1 text-sm text-ink-600">Barang yang paling sering dibeli sampai hari cek (<?= tanggal_indo($a['tanggal_pemeriksaan'], 'short') ?>), dari transaksi kasir.</p>
	<ol class="mt-2 divide-y divide-line-100">
		<?php foreach ($pdc_items as $it): ?>
			<li class="flex items-baseline justify-between gap-3 py-2 text-sm" data-pdc-item="<?= html_escape($it['kode']) ?>">
				<span class="min-w-0 text-ink-900" title="<?= html_escape($it['kode']) ?>"><?= html_escape($it['nama'] ?: $it['kode']) ?></span>
				<span class="shrink-0 text-xs tabular text-ink-600"><?= angka($it['kali']) ?>× · terakhir <?= tanggal_indo($it['terakhir'], 'short') ?></span>
			</li>
		<?php endforeach; ?>
	</ol>
</section>
<?php endif; ?>

<!-- Ringkasan -->
<section class="<?= UI_CARD ?> mb-6 p-5" aria-labelledby="h-ringkasan">
	<h2 id="h-ringkasan" class="text-base font-semibold text-ink-900">Ringkasan<?= $b ? ' <span class="text-sm font-normal text-ink-600">(lama vs baru)</span>' : '' ?></h2>
	<dl class="mt-3 grid grid-cols-2 gap-4 sm:grid-cols-3">
		<?php foreach ($summary as $col => $s): ?>
			<div class="rounded-lg bg-paper p-3">
				<dt class="text-xs text-ink-600"><?= $s[0] ?><?= $col === 'usia_kulit' && $umur !== NULL ? ' (usia '.$umur.')' : '' ?></dt>
				<dd class="mt-1"><?= $versus($b ? skin_value($b[$col], $s[1]) : '', skin_value($a[$col], $s[1])) ?></dd>
			</div>
		<?php endforeach; ?>
	</dl>
</section>

<!-- Hasil per analisis: tiap kartu Lama vs Baru bila dibandingkan -->
<section aria-labelledby="h-detail">
	<h2 id="h-detail" class="mb-3 text-base font-semibold text-ink-900">Hasil per analisis</h2>
	<div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
		<?php foreach (Skin_analysis_model::METRICS as $key => $m): if (empty($a['results'][$key])) continue;
			$r = $a['results'][$key]; $o = $b && isset($b['results'][$key]) ? $b['results'][$key] : NULL; ?>
			<article class="overflow-hidden rounded-lg border border-line-200 bg-white" data-metric="<?= $key ?>">
				<div class="flex flex-wrap items-center justify-between gap-2 px-4 pt-4">
					<h3 class="font-semibold text-ink-900"><?= html_escape($m['label']) ?></h3>
					<?= $o ? skin_verdict_chip($diff['metrik'][$key]) : skin_status_badge($r['status']) ?>
				</div>
				<?php if ($o): ?>
					<div class="grid grid-cols-2 gap-x-3 gap-y-3 p-4">
						<?= $photo($b, $key, $lama) ?><?= $photo($a, $key, $baru) ?>
						<div><p class="text-xs text-ink-600">Kondisi</p><p class="mt-1"><?= skin_status_badge($o['status']) ?></p></div>
						<div><p class="text-xs text-ink-600">Kondisi</p><p class="mt-1"><?= skin_status_badge($r['status']) ?></p></div>
						<div><p class="text-xs text-ink-600">Rata-rata</p><p class="text-lg tabular text-ink-700"><?= skin_value($o['rata_rata']) ?></p></div>
						<div><p class="text-xs text-ink-600">Rata-rata</p><p class="text-lg font-semibold tabular text-ink-900"><?= skin_value($r['rata_rata']) ?></p></div>
						<?php if ($key === 'skin_tone'): ?>
							<div><p class="text-xs text-ink-600">Skin tone</p><p class="text-sm text-ink-700"><?= $named(Skin_analysis_model::FITZPATRICK, $b['fitzpatrick']) ?></p></div>
							<div><p class="text-xs text-ink-600">Skin tone</p><p class="text-sm font-medium text-ink-900"><?= $named(Skin_analysis_model::FITZPATRICK, $a['fitzpatrick']) ?></p></div>
							<div><p class="text-xs text-ink-600">Dark circle</p><p class="text-sm text-ink-700"><?= $named(Skin_analysis_model::DARK_CIRCLE, $b['lingkar_hitam']) ?></p></div>
							<div><p class="text-xs text-ink-600">Dark circle</p><p class="text-sm font-medium text-ink-900"><?= $named(Skin_analysis_model::DARK_CIRCLE, $a['lingkar_hitam']) ?></p></div>
						<?php endif; ?>
					</div>
				<?php else: ?>
					<div class="space-y-3 p-4">
						<?= $photo($a, $key, '') ?>
						<p class="text-sm text-ink-600">Rata-rata <b class="text-lg font-semibold tabular text-ink-900"><?= skin_value($r['rata_rata']) ?></b></p>
						<?php if ($key === 'skin_tone'): ?>
							<dl class="grid grid-cols-2 gap-2 text-sm">
								<div class="rounded-md bg-paper p-2"><dt class="text-xs text-ink-600">Skin tone (Fitzpatrick)</dt><dd class="font-medium text-ink-900"><?= $named(Skin_analysis_model::FITZPATRICK, $a['fitzpatrick']) ?></dd></div>
								<div class="rounded-md bg-paper p-2"><dt class="text-xs text-ink-600">Dark circle</dt><dd class="font-medium text-ink-900"><?= $named(Skin_analysis_model::DARK_CIRCLE, $a['lingkar_hitam']) ?></dd></div>
							</dl>
						<?php endif; ?>
					</div>
				<?php endif; ?>
			</article>
		<?php endforeach; ?>
	</div>
</section>
