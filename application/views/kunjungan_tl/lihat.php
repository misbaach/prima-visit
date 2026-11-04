<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Detail satu kunjungan TL (Kunjungan_tl::lihat). Variabel: $v (Tl_visit_model::find_visible), $sections (Tl_checklist_model::sections_of)
 * Kunjungan sebelum checklist (migrasi 039) hanya punya catatan.
 */
$back  = $user['role'] === 'tl' ? 'kunjungan-tl' : 'kunjungan-tl/pantau';
$label = function ($v) { return $v !== '' && $v !== NULL ? status_badge($v) : '<span class="text-ink-500">—</span>'; };
$k     = isset($sections['kesimpulan']) ? $sections['kesimpulan']['jawaban'] : NULL;
?>

<?= page_header('Kunjungan '.$v['toko'], tanggal_indo($v['tanggal']).' · '.$v['tl'].' · '.$v['check_in'].'–'.($v['status'] === 'Ditutup Otomatis' ? 'ditutup otomatis' : ($v['check_out'] ?: '…')),
	'<a href="'.site_url($back).'" class="'.UI_BTN.'">'.icon('arrow-left', 'h-4 w-4').' Kembali</a>') ?>

<section class="<?= UI_CARD ?> mb-6 grid grid-cols-2 gap-4 p-5 sm:grid-cols-4" data-visit-summary>
	<div><p class="text-xs text-ink-600">Status</p><p class="mt-1"><?= status_badge($v['status']) ?></p></div>
	<div><p class="text-xs text-ink-600">Nilai</p><p class="mt-1"><?= $label($v['nilai']) ?></p></div>
	<div><p class="text-xs text-ink-600">Skor checklist</p><p class="mt-1 text-xl font-semibold tabular text-ink-900" data-visit-score><?= $v['skor'] !== NULL ? (int) $v['skor'].'%' : '—' ?></p></div>
	<div><p class="text-xs text-ink-600">Toko</p><p class="mt-1 text-sm font-medium text-ink-900"><?= html_escape($v['toko']) ?></p><p class="text-xs text-ink-600"><?= html_escape($v['retailer'].' · '.$v['kota']) ?></p></div>
</section>

<?php if ($k || $v['catatan']): ?>
<section class="<?= UI_CARD ?> mb-6 p-5" data-visit-conclusion>
	<h2 class="text-base font-semibold text-ink-900"><?= $k ? 'Kesimpulan' : 'Catatan kunjungan' ?></h2>
	<p class="mt-2 whitespace-pre-line text-sm text-ink-800"><?= html_escape($k ? $k['catatan_ba'] : $v['catatan']) ?></p>
	<?php if ($k && $k['tindak_lanjut'] !== ''): ?>
		<p class="mt-3 rounded-lg bg-paper p-3 text-sm text-ink-700"><b class="font-medium text-ink-900">Tindak lanjut:</b> <?= html_escape($k['tindak_lanjut']) ?><?= $k['tenggat'] !== '' ? ' · tenggat '.tanggal_indo($k['tenggat'], 'short') : '' ?></p>
	<?php endif; ?>
</section>
<?php endif; ?>

<?php if ($sections): ?>
<div class="grid grid-cols-1 items-start gap-4 lg:grid-cols-2" data-visit-sections>
	<?php foreach (Tl_checklist_model::SECTIONS as $key => $def): if ($key === 'kesimpulan') continue; $s = isset($sections[$key]) ? $sections[$key] : NULL; ?>
		<section class="<?= UI_CARD ?> p-5" data-visit-section="<?= $key ?>">
			<h2 class="text-base font-semibold text-ink-900"><?= html_escape($def['judul']) ?></h2>
			<?php if ( ! $s): ?>
				<p class="mt-2 text-sm text-ink-500">Tidak diisi.</p>
			<?php else: ?>
				<dl class="mt-2 divide-y divide-line-100 text-sm">
					<?php foreach ($def['butir'] as $b => $text): ?>
						<div class="flex items-start justify-between gap-3 py-2">
							<dt class="text-ink-700"><?= html_escape($text) ?><?php if ($def['tipe'] === 'kompetitor' && $s['jawaban'][$b.'_ket'] !== ''): ?><span class="block text-xs text-ink-600"><?= html_escape($s['jawaban'][$b.'_ket']) ?></span><?php endif; ?></dt>
							<dd class="shrink-0"><?= $def['tipe'] === 'kompetitor' ? html_escape($s['jawaban'][$b]) : $label($s['jawaban'][$b]) ?></dd>
						</div>
					<?php endforeach; ?>
					<?php if ($def['tipe'] === 'kompetitor' && $s['jawaban']['harga'] !== ''): ?>
						<div class="py-2"><dt class="text-xs text-ink-600">Harga kompetitor</dt><dd class="text-ink-800"><?= html_escape($s['jawaban']['harga']) ?></dd></div>
					<?php endif; ?>
				</dl>
				<?php if ($s['catatan']): ?><p class="mt-2 rounded-lg bg-paper p-3 text-sm text-ink-700"><?= html_escape($s['catatan']) ?></p><?php endif; ?>
				<?php if ($s['foto']): $src = site_url('kunjungan-tl/foto/'.$v['id'].'/'.$key); ?>
					<a href="<?= $src ?>" target="_blank" rel="noopener" class="mt-3 block overflow-hidden rounded-lg border border-line-200 bg-line-100" data-visit-photo>
						<img src="<?= $src ?>" alt="Foto <?= html_escape(strtolower($def['judul']).' '.$v['toko']) ?>" loading="lazy" class="max-h-72 w-full object-contain">
					</a>
				<?php endif; ?>
			<?php endif; ?>
		</section>
	<?php endforeach; ?>
</div>
<?php elseif ( ! $v['catatan']): ?>
	<section class="<?= UI_CARD ?>"><?= empty_state('Belum ada isian', 'Kunjungan ini belum diisi checklist-nya.', 'document') ?></section>
<?php endif; ?>
