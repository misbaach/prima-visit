<?php defined('BASEPATH') OR exit('No direct script access allowed');
/** Riwayat satu tester Primaderma Center (Pdc_tester::lihat, migrasi 081; revisi 095). Variabel: $t (Pdc_tester_model::find: + alasan, log). */
$day  = function ($date) { return tanggal_indo($date, 'short').' '.date('Y', strtotime($date)); };
$aksi = array('pajang' => 'Dipajang', 'cek' => 'Dicek', 'tarik' => 'Ditarik');
$who  = function ($name) { return html_escape($name ?: 'Pengguna terhapus'); };
$facts = array(
	'Kode barang' => '<span class="font-mono">'.html_escape($t['kode_barang']).'</span>',
	'Status'      => $t['status'] === 'dipajang' ? 'Dipajang' : 'Ditarik',
	'Exp'         => '<span class="tabular">'.$day($t['exp']).'</span>',
	'Kondisi'     => html_escape($t['isi'].' · wadah '.strtolower($t['wadah']).' · kualitas '.strtolower($t['kualitas'])),
	'Dipajang'    => $who($t['dipajang_nama']).' · '.$day($t['dipajang_pada']),
	'Terakhir dicek' => $who($t['dicek_nama']).' · '.waktu_lalu($t['dicek_pada']),
);
$tone = function ($a) {   // sama dengan _tester_item: exp = kuning, belum dicek = abu-abu, kondisi = merah muda
	if (preg_match('/^(Exp|Lewat exp)/', $a)) return 'bg-brand-cream-100 text-brand-cream-800';
	return strpos($a, 'Belum dicek') === 0 ? 'bg-line-100 text-ink-700' : 'bg-brand-pink-100 text-brand-pink-800';
};
if ($t['status'] === 'ditarik') $facts['Ditarik'] = $who($t['ditarik_nama']).' · '.$day($t['ditarik_pada']).' — '.html_escape($t['alasan_tarik']);
?>

<?= page_header($t['nama_barang'], 'Riwayat pajang, cek kondisi, dan penarikan tester ini.') ?>

<div class="grid grid-cols-1 gap-6 lg:grid-cols-5 lg:items-start">
	<section class="<?= UI_CARD ?> lg:col-span-2" data-tester-facts>
		<dl class="divide-y divide-line-100 px-5">
			<?php foreach ($facts as $label => $value): ?>
				<div class="flex flex-wrap justify-between gap-x-4 gap-y-1 py-3 text-sm">
					<dt class="text-ink-600"><?= $label ?></dt><dd class="text-right text-ink-900"><?= $value ?></dd>
				</div>
			<?php endforeach; ?>
		</dl>
		<?php if ($t['alasan']): ?>
			<ul class="flex flex-wrap gap-1.5 border-t border-line-200 px-5 py-3" data-tester-reasons>
				<?php foreach ($t['alasan'] as $a): ?><li class="rounded-full px-2.5 py-0.5 text-xs font-medium <?= $tone($a) ?>"><?= html_escape($a) ?></li><?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</section>

	<section class="<?= UI_CARD ?> lg:col-span-3">
		<h2 class="border-b border-line-200 px-5 py-4 text-base font-semibold text-ink-900">Riwayat</h2>
		<ol class="divide-y divide-line-100" data-tester-log>
			<?php foreach ($t['log'] as $l): ?>
				<li class="px-5 py-3 text-sm" data-tester-log-row="<?= $l['aksi'] ?>">
					<p class="flex flex-wrap justify-between gap-2">
						<span class="font-medium text-ink-900"><?= $aksi[$l['aksi']] ?></span>
						<span class="text-xs text-ink-600"><?= $who($l['oleh_nama']) ?> · <?= tanggal_indo($l['pada'], 'short') ?> <?= date('H:i', strtotime($l['pada'])) ?></span>
					</p>
					<p class="text-ink-700">Exp <span class="tabular"><?= $day($l['exp']) ?></span> · <?= html_escape($l['isi'].' · wadah '.strtolower($l['wadah']).' · kualitas '.strtolower($l['kualitas'])) ?></p>
					<?php if ($l['catatan']): ?><p class="text-ink-600"><?= html_escape($l['catatan']) ?></p><?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ol>
	</section>
</div>
