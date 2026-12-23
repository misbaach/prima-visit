<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Follow up WhatsApp dari hasil filter Analitik (Pdc_analitik_follow_up::index, migrasi 099). Variabel: $period, $f (filter),
 * $o (template_id, tanggal, pemilik, terbuka), $plan (Pdc_followup_campaign_model::plan), $samples (messages() pelanggan pertama),
 * $templates (aktif), $owners (id => nama), $back (URL daftar pelanggan Analitik), $chips, $sender (nama panggilan akun ini),
 * $campaign_name (nama kampanye bawaan — migrasi 100).
 */
$hidden = Sales_period::query($period) + Pdc_order_filter::query($f);
$n      = count($plan['targets']);
$too    = $n > Pdc_followup_campaign_model::MAX;
$can    = $n && ! $too && $samples;
$fields = function (array $values) {
	$h = '';
	foreach ($values as $k => $v) $h .= '<input type="hidden" name="'.html_escape($k).'" value="'.html_escape($v).'">';
	return $h;
};
$skipped = array_filter($plan['skipped']);
?>

<?= page_header('Follow up dari analitik', rentang_tanggal($period['dari'], $period['sampai']).' · pelanggan dari transaksi yang cocok dengan filter dibuatkan follow up WhatsApp masing-masing, dengan satu template pesan.') ?>

<div class="mb-5 flex flex-wrap items-center gap-2 text-sm" data-pdc-fu-chips>
	<span class="text-ink-600">Filter:</span>
	<?php foreach ($chips as $c): ?>
		<span class="rounded-full border border-accent/30 bg-accent-soft px-3 py-1 font-medium text-accent-strong"><?= html_escape($c['label']) ?></span>
	<?php endforeach; ?>
	<?php if ( ! $chips): ?><span class="font-medium text-ink-900">tanpa filter — semua pembeli bernomor di periode ini</span><?php endif; ?>
	<a href="<?= site_url($back) ?>" class="<?= UI_LINK ?> ml-1"><?= icon('filter', 'h-4 w-4') ?> Ubah filter</a>
</div>

<div class="grid gap-6 lg:grid-cols-5">
	<div class="space-y-6 lg:col-span-2">
		<section class="<?= UI_CARD ?> p-5" aria-labelledby="pdc-fu-plan-title" data-pdc-fu-plan>
			<h2 id="pdc-fu-plan-title" class="text-base font-semibold text-ink-900">Siapa yang dibuatkan</h2>
			<p class="mt-3 text-3xl font-semibold tabular text-ink-900" data-pdc-fu-count><?= angka($n) ?>
				<span class="text-base font-normal text-ink-600">follow up dari <?= angka($plan['total']) ?> pelanggan</span></p>
			<?php if ($skipped): ?>
				<ul class="mt-4 space-y-1.5 text-sm text-ink-700" data-pdc-fu-skipped>
					<?php foreach ($skipped as $k => $count): ?>
						<li class="flex justify-between gap-3" data-pdc-fu-skip="<?= $k ?>"><span><?= icon('minus-circle', 'mr-1 inline h-4 w-4 text-ink-500') ?>Dilewati — <?= Pdc_followup_campaign_model::SKIPS[$k] ?></span>
							<span class="font-semibold tabular"><?= angka($count) ?></span></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<?php if ($plan['belum_setuju']): ?>
				<p class="mt-4 rounded-md bg-brand-peach-50 px-3 py-2 text-sm text-brand-peach-800" data-pdc-fu-consent>
					<?= angka($plan['belum_setuju']) ?> pelanggan belum tercatat setuju dihubungi lewat WhatsApp — follow up tetap dibuat; pastikan pesannya sopan dan relevan.</p>
			<?php endif; ?>
			<?php if ($too): ?>
				<p class="mt-4 rounded-md bg-brand-pink-50 px-3 py-2 text-sm font-medium text-brand-pink-800" role="alert" data-pdc-fu-too-many>
					Paling banyak <?= Pdc_followup_campaign_model::MAX ?> follow up sekali buat. Persempit filter dulu.</p>
			<?php endif; ?>
		</section>

		<form method="get" action="<?= site_url('pdc/analitik/follow-up') ?>" class="<?= UI_CARD ?> space-y-4 p-5" data-pdc-fu-settings>
			<h2 class="text-base font-semibold text-ink-900">Atur follow up</h2>
			<?= $fields($hidden) ?>
			<label class="block text-sm"><span class="<?= UI_LABEL ?>">Template pesan</span>
				<select name="template_id" class="<?= UI_FILTER ?> mt-1.5">
					<?php foreach ($templates as $t): ?>
						<option value="<?= (int) $t['id'] ?>" <?= (int) $t['id'] === (int) $o['template_id'] ? 'selected' : '' ?>><?= html_escape($t['nama']) ?></option>
					<?php endforeach; ?>
				</select></label>
			<label class="block text-sm"><span class="<?= UI_LABEL ?>">Tanggal follow up</span>
				<input type="date" name="tanggal" value="<?= html_escape($o['tanggal']) ?>" min="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d', strtotime('+1 year')) ?>" class="<?= UI_FILTER ?> mt-1.5"></label>
			<label class="block text-sm"><span class="<?= UI_LABEL ?>">Pemilik follow up</span>
				<select name="pemilik" class="<?= UI_FILTER ?> mt-1.5">
					<?php foreach ($owners as $id => $nama): ?>
						<option value="<?= (int) $id ?>" <?= (int) $id === (int) $o['pemilik'] ? 'selected' : '' ?>><?= html_escape($nama) ?></option>
					<?php endforeach; ?>
				</select>
				<span class="<?= UI_HELP ?> block">Muncul di "Milik saya" akun ini. Siapa pun di tim PDC tetap bisa mengirimnya.</span></label>
			<label class="block text-sm"><span class="<?= UI_LABEL ?>">Pelanggan yang masih punya follow up terbuka</span>
				<select name="terbuka" class="<?= UI_FILTER ?> mt-1.5">
					<?php foreach (Pdc_analitik_follow_up::OPEN_MODES as $k => $label): ?>
						<option value="<?= $k ?>" <?= $k === $o['terbuka'] ? 'selected' : '' ?>><?= $label ?></option>
					<?php endforeach; ?>
				</select></label>
			<button type="submit" class="<?= UI_BTN ?> w-full"><?= icon('refresh', 'h-4 w-4') ?> Perbarui pratinjau</button>
		</form>
	</div>

	<div class="space-y-6 lg:col-span-3">
		<section class="<?= UI_CARD ?>" aria-labelledby="pdc-fu-preview-title" data-pdc-fu-preview>
			<div class="border-b border-line-200 px-5 py-4">
				<h2 id="pdc-fu-preview-title" class="text-base font-semibold text-ink-900">Pratinjau pesan</h2>
				<p class="text-sm text-ink-600">Contoh untuk <?= count($samples) ?> pelanggan pertama. {nama_ba} diisi nama BA yang membuka WhatsApp — di sini contoh dengan nama Anda.</p>
			</div>
			<?php if ( ! $templates): ?>
				<?= empty_state('Belum ada template aktif', 'Aktifkan atau buat template di Pengaturan → Template WA.', 'chat') ?>
			<?php elseif ( ! $samples): ?>
				<?= empty_state('Tidak ada pelanggan', 'Tidak ada pelanggan yang bisa dibuatkan follow up dengan filter ini.', 'users') ?>
			<?php else: ?>
				<ul class="divide-y divide-line-100">
					<?php foreach ($samples as $s): $left = Wa_message::leftover($s['pesan']); ?>
						<li class="px-5 py-4" data-pdc-fu-sample="<?= $s['customer_id'] ?>">
							<p class="text-sm font-medium text-ink-900"><?= html_escape($s['nama_customer']) ?></p>
							<p class="mt-2 whitespace-pre-line rounded-lg rounded-tl-none bg-brand-mint-50 px-3 py-2 text-sm text-ink-900" data-pdc-fu-message><?= html_escape(Wa_message::sign($s['pesan'], $sender)) ?></p>
							<?php if ($left): ?>
								<p class="mt-1 text-xs text-amber-800" data-pdc-fu-leftover>Belum terisi: {<?= html_escape(implode('}, {', $left)) ?>} — tampil apa adanya di pesan pelanggan ini.</p>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</section>

		<?php if ($n): ?>
		<section class="<?= UI_CARD ?>" aria-labelledby="pdc-fu-list-title">
			<h2 id="pdc-fu-list-title" class="border-b border-line-200 px-5 py-4 text-base font-semibold text-ink-900">Pelanggan (belanja terbesar dulu)</h2>
			<ul class="grid gap-x-6 px-5 py-3 text-sm sm:grid-cols-2" data-pdc-fu-targets>
				<?php foreach (array_slice($plan['targets'], 0, Pdc_analitik_follow_up::LIST_MAX) as $t): ?>
					<li class="flex justify-between gap-3 border-b border-line-100 py-2" data-pdc-fu-target="<?= (int) $t['id'] ?>">
						<a href="<?= site_url('customer/lihat/'.$t['id']) ?>" class="truncate font-medium text-ink-900 hover:text-accent-strong"><?= html_escape($t['nama_customer']) ?></a>
						<span class="whitespace-nowrap tabular text-ink-600"><?= rupiah_singkat($t['belanja']) ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
			<?php if ($n > Pdc_analitik_follow_up::LIST_MAX): ?><p class="px-5 pb-4 text-sm text-ink-600">dan <?= angka($n - Pdc_analitik_follow_up::LIST_MAX) ?> pelanggan lainnya.</p><?php endif; ?>
		</section>
		<?php endif; ?>

		<form action="<?= site_url('pdc/analitik/follow-up/simpan') ?>" data-ajax-form data-reset="false" novalidate class="<?= UI_CARD ?> space-y-4 p-5" data-pdc-fu-create>
			<?= $fields($hidden + array('template_id' => (string) $o['template_id'], 'tanggal' => $o['tanggal'], 'pemilik' => (string) $o['pemilik'], 'terbuka' => $o['terbuka'])) ?>
			<label class="block text-sm"><span class="<?= UI_LABEL ?>">Nama kampanye</span>
				<input type="text" name="nama" value="<?= html_escape($campaign_name) ?>" maxlength="<?= Pdc_followup_campaign_model::NAME_MAX ?>" class="<?= UI_FILTER ?> mt-1.5" data-pdc-fu-name>
				<span class="<?= UI_HELP ?> block">Hasilnya — berapa yang dibalas & membeli — bisa dipantau di Analitik › Kampanye.</span></label>
			<div class="flex flex-wrap items-center justify-between gap-3">
				<p class="text-sm text-ink-600">Follow up masuk ke menu <strong class="font-medium text-ink-900">Follow up</strong> berstatus <em>Direncanakan</em>,
					tanggal <?= tanggal_indo($o['tanggal']) ?>. Pesan dikirim satu per satu oleh BA dari sana.</p>
				<button type="submit" class="<?= UI_BTN_PRIMARY ?>" <?= $can ? '' : 'disabled' ?>><?= icon('send', 'h-4 w-4') ?> Buat <?= angka($n) ?> follow up</button>
			</div>
		</form>
	</div>
</div>
