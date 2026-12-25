<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Follow up otomatis Retail (migrasi 096) di halaman Template WhatsApp. Variabel: $auto (Retail_followup_auto_model::settings —
 * kode => hari | NULL), $can_shared (Admin: bisa mengubah). BA hanya melihat ringkasannya.
 */
$rules = Retail_followup_auto_model::RULES;
$hint  = array(
	'sample'    => 'hari setelah kunjungan yang membagikan sample (tanpa pembelian)',
	'pembelian' => 'hari setelah kunjungan dengan pembelian',
	'lama'      => 'hari sejak kunjungan terakhir customer',
	'ultah'     => 'Tepat di hari ulang tahun customer (tanggal lahir terisi)',
);
$text = function ($code, $days) use ($rules) {
	if ($days === NULL) return $rules[$code][0].': nonaktif';
	return $rules[$code][0].': '.($code === 'ultah' ? 'hari H' : $days.' hari');
};
?>
<section class="<?= UI_CARD ?>" aria-labelledby="fu-auto-title" data-fu-auto>
	<div class="border-b border-line-200 px-5 py-4">
		<h2 id="fu-auto-title" class="text-base font-semibold text-ink-900">Follow up otomatis</h2>
		<p class="text-sm text-ink-600">Dibuat sendiri setiap hari untuk BA yang terakhir melayani customer, memakai template dengan jenis yang sama
			(template pribadi BA lebih dulu). Tidak dibuat untuk customer yang minta tidak dihubungi.</p>
	</div>
	<?php if ( ! $can_shared): ?>
		<ul class="flex flex-wrap gap-2 px-5 py-4" data-fu-auto-summary>
			<?php foreach ($auto as $code => $days): ?>
				<li class="rounded-full px-3 py-1 text-sm <?= $days === NULL ? 'bg-line-100 text-ink-600' : 'bg-brand-pink-50 text-accent-strong' ?>"><?= $text($code, $days) ?></li>
			<?php endforeach; ?>
		</ul>
	<?php else: ?>
		<form action="<?= site_url('follow-up/template/otomatis') ?>" data-ajax-form novalidate data-fu-auto-form>
			<ul class="divide-y divide-line-100">
				<?php foreach ($rules as $code => $rule): $on = $auto[$code] !== NULL; ?>
					<li class="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-center sm:justify-between" data-fu-auto-row="<?= $code ?>">
						<label class="flex min-h-11 cursor-pointer items-center gap-3 text-sm font-medium text-ink-900">
							<input type="checkbox" name="aktif[<?= $code ?>]" value="1" <?= $on ? 'checked' : '' ?> class="h-5 w-5 rounded border-line-500 text-accent focus:ring-accent">
							<?= $rule[0] ?>
						</label>
						<?php if ($code === 'ultah'): ?>
							<p class="text-sm text-ink-600 sm:text-right"><?= $hint[$code] ?></p>
						<?php else: ?>
							<div class="flex items-center gap-3 text-sm text-ink-600 sm:w-[28rem]" data-field>
								<label for="fu-auto-<?= $code ?>" class="sr-only">Jumlah hari — <?= $rule[0] ?></label>
								<input id="fu-auto-<?= $code ?>" name="hari[<?= $code ?>]" type="number" inputmode="numeric" min="1" max="<?= Retail_followup_auto_model::MAX_DAYS ?>"
									value="<?= $on ? (int) $auto[$code] : $rule[1] ?>" class="<?= UI_INPUT ?> mt-0 !w-24 shrink-0 tabular">
								<span class="min-w-0"><?= $hint[$code] ?></span>
							</div>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
			<div class="flex flex-wrap items-center justify-between gap-3 border-t border-line-200 px-5 py-4">
				<p class="text-sm text-ink-600">Perubahan langsung berlaku: follow up yang jatuh dalam 7 hari terakhir ikut dibuat saat disimpan.</p>
				<button type="submit" class="<?= UI_BTN_PRIMARY ?>"><?= icon('check', 'h-4 w-4') ?> Simpan pengaturan</button>
			</div>
		</form>
	<?php endif; ?>
</section>
