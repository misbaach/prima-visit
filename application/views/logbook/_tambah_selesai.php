<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Langkah 4 Input LogBook: jadwal follow up WA (opsional; pilihan 3/7/14/30 hari mengisi tanggal_follow_up), foto bersama
 * customer (opsional) dan "Cek sebelum simpan" (diisi assets/js/logbook-tambah.js; Ubah = kembali ke langkahnya).
 */
$followups = array();
foreach (array(3, 7, 14, 30) as $d) $followups[$d] = date('Y-m-d', strtotime('+'.$d.' days'));
$review = array('customer' => array('Customer', 1), 'edukasi' => array('Edukasi', 2), 'Purchase' => array('Dibeli', 3),
	'Tester' => array('Tester', 3), 'Sample' => array('Sample', 3));
?>
<section class="hidden space-y-4" data-step="4">
	<div class="<?= UI_CARD ?> rounded-xl p-5 sm:p-6">
		<label class="flex cursor-pointer items-start gap-3">
			<input type="checkbox" class="mt-1 h-6 w-6 shrink-0 rounded border-line-500 text-accent focus:ring-accent" data-followup-toggle>
			<span class="min-w-0">
				<span class="block text-lg font-semibold text-ink-900">Jadwalkan follow up WA</span>
				<span class="block text-sm text-ink-600">Muncul di menu Follow up WA pada hari itu.</span>
			</span>
		</label>
		<div class="mt-4 hidden" data-followup>
			<fieldset>
				<legend class="sr-only">Follow up dalam</legend>
				<div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
					<?php foreach ($followups as $d => $date): ?>
						<label class="relative flex min-h-14 cursor-pointer flex-col items-center justify-center rounded-xl border-2 border-line-200 bg-white px-2 py-2 text-center hover:border-line-300 has-[:checked]:border-accent has-[:checked]:bg-brand-pink-50 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-accent">
							<input type="radio" name="follow_up_dalam" value="<?= $date ?>" class="absolute inset-0 h-full w-full cursor-pointer appearance-none rounded-xl opacity-0" data-followup-days="<?= $d ?>" <?= $d === 7 ? 'checked' : '' ?>>
							<span class="text-base font-semibold text-ink-900"><?= $d ?> hari</span>
							<span class="text-sm text-ink-600"><?= tanggal_indo($date, 'short') ?></span>
						</label>
					<?php endforeach; ?>
				</div>
			</fieldset>
			<input type="hidden" id="tanggal_follow_up" name="tanggal_follow_up" value="" data-followup-date>
			<button type="button" class="mt-3 inline-flex min-h-11 items-center text-base font-semibold text-accent-strong underline underline-offset-2" aria-expanded="false" aria-controls="lb-followup-note" data-reveal="#lb-followup-note">+ Catatan untuk follow up</button>
			<div id="lb-followup-note" class="hidden">
				<label for="catatan_follow_up" class="<?= UI_LABEL ?>">Catatan</label>
				<input id="catatan_follow_up" name="catatan_follow_up" type="text" maxlength="255" class="<?= UI_INPUT ?> mt-1.5 min-h-12" placeholder="Mis. tanyakan hasil pemakaian serum">
			</div>
			<p class="mt-2 hidden text-sm text-red-700" data-error="tanggal_follow_up"></p>
		</div>
	</div>

	<div class="<?= UI_CARD ?> rounded-xl p-5 sm:p-6" data-logbook-photo>
		<?php $this->load->view('partials/photo_input', array('name' => 'foto', 'label' => 'Foto bersama customer (opsional)', 'optional' => TRUE,
			'hint' => 'Dokumentasi internal, tidak dipublikasikan.', 'attrs' => 'data-max-side="1600"')); ?>
		<p class="mt-1 hidden text-sm text-red-700" data-error="foto" role="alert"></p>
	</div>

	<div class="rounded-xl border-2 border-ink-900 bg-white p-5 sm:p-6" data-review>
		<h2 class="text-lg font-semibold text-ink-900">Cek sebelum simpan</h2>
		<dl class="mt-2 divide-y divide-line-100">
			<?php foreach ($review as $key => $r): ?>
				<div class="flex items-start gap-3 py-3" data-review-row="<?= $key ?>">
					<dt class="w-20 shrink-0 pt-0.5 text-sm text-ink-600"><?= $r[0] ?></dt>
					<dd class="flex min-w-0 flex-1 items-start justify-between gap-3">
						<span class="min-w-0 text-base text-ink-900" data-review-value></span>
						<button type="button" class="-my-1 min-h-11 shrink-0 rounded-md px-2 text-sm font-semibold text-accent-strong underline underline-offset-2 hover:bg-brand-pink-50 mouse:lg:min-h-9" data-goto-step="<?= $r[1] ?>">Ubah<span class="sr-only"> <?= strtolower($r[0]) ?></span></button>
					</dd>
				</div>
			<?php endforeach; ?>
		</dl>
	</div>
</section>
