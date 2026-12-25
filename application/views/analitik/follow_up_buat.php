<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Buat follow up WhatsApp Retail dari pencarian Ajak kembali (Analitik_follow_up::index, migrasi 109). Variabel: $period, $f, $c,
 * $o (template_id, tanggal, terbuka), $plan (Retail_followup_campaign_model::plan), $samples (messages() customer pertama),
 * $owners (id BA => nama), $templates (template bersama aktif), $chips (Retail_customer_filter::chips), $back (URL pencarian).
 */
$hidden  = Sales_period::query($period) + Retail_area_filter::query($f) + Retail_customer_filter::query($c);
$n       = count($plan['targets']);
$too     = $n > Retail_followup_campaign_model::MAX;
$can     = $n && ! $too && $samples;
$fields  = function (array $values) {
	$h = '';
	foreach ($values as $k => $v) $h .= '<input type="hidden" name="'.html_escape($k).'" value="'.html_escape($v).'">';
	return $h;
};
$skipped = array_filter($plan['skipped']);
$per_ba  = array_count_values(array_map('intval', array_column($plan['targets'], 'ba_id')));
arsort($per_ba);
?>

<?= page_header('Buat follow up', rentang_tanggal($period['dari'], $period['sampai']).' · tiap customer yang cocok dibuatkan satu follow up WhatsApp, masuk ke BA yang terakhir melayaninya.') ?>

<div class="mb-5 flex flex-wrap items-center gap-2 text-sm" data-an-fu-chips>
	<span class="text-ink-600">Saringan:</span>
	<?php foreach ($chips as $ch): ?>
		<span class="rounded-full border border-accent/30 bg-accent-soft px-3 py-1 font-medium text-accent-strong"><?= html_escape($ch['label']) ?></span>
	<?php endforeach; ?>
	<?php if ( ! $chips): ?><span class="font-medium text-ink-900">tanpa saringan customer — semua customer yang datang di periode ini</span><?php endif; ?>
	<a href="<?= site_url($back) ?>" class="<?= UI_LINK ?> ml-1"><?= icon('filter', 'h-4 w-4') ?> Ubah saringan</a>
</div>

<div class="grid gap-6 lg:grid-cols-5">
	<div class="space-y-6 lg:col-span-2">
		<section class="<?= UI_CARD ?> p-5" aria-labelledby="an-fu-plan-title" data-an-fu-plan>
			<h2 id="an-fu-plan-title" class="text-base font-semibold text-ink-900">Siapa yang dibuatkan</h2>
			<p class="mt-3 text-3xl font-semibold tabular text-ink-900" data-an-fu-count><?= angka($n) ?>
				<span class="text-base font-normal text-ink-600">follow up dari <?= angka($plan['total']) ?> customer</span></p>
			<?php if ($skipped): ?>
				<ul class="mt-4 space-y-1.5 text-sm text-ink-700" data-an-fu-skipped>
					<?php foreach ($skipped as $k => $count): ?>
						<li class="flex justify-between gap-3" data-an-fu-skip="<?= $k ?>"><span><?= icon('minus-circle', 'mr-1 inline h-4 w-4 text-ink-500') ?>Dilewati — <?= Retail_followup_campaign_model::SKIPS[$k] ?></span>
							<span class="font-semibold tabular"><?= angka($count) ?></span></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<?php if ($per_ba): ?>
				<h3 class="mt-5 text-sm font-semibold text-ink-900">Masuk ke BA</h3>
				<ul class="mt-2 space-y-1.5 text-sm text-ink-700" data-an-fu-owners>
					<?php foreach (array_slice($per_ba, 0, 10, TRUE) as $id => $count): ?>
						<li class="flex justify-between gap-3" data-an-fu-owner="<?= $id ?>"><span class="min-w-0 truncate"><?= html_escape($owners[$id] ?? '—') ?></span>
							<span class="font-semibold tabular"><?= angka($count) ?></span></li>
					<?php endforeach; ?>
				</ul>
				<?php if (count($per_ba) > 10): ?><p class="mt-1 text-xs text-ink-600">dan <?= angka(count($per_ba) - 10) ?> BA lainnya.</p><?php endif; ?>
			<?php endif; ?>
			<?php if ($too): ?>
				<p class="mt-4 rounded-md bg-brand-pink-50 px-3 py-2 text-sm font-medium text-brand-pink-800" role="alert" data-an-fu-too-many>
					Paling banyak <?= Retail_followup_campaign_model::MAX ?> follow up sekali buat. Persempit saringan dulu.</p>
			<?php endif; ?>
		</section>

		<form method="get" action="<?= site_url('analitik/follow-up/buat') ?>" class="<?= UI_CARD ?> space-y-4 p-5" data-an-fu-settings>
			<h2 class="text-base font-semibold text-ink-900">Atur follow up</h2>
			<?= $fields($hidden) ?>
			<label class="block text-sm"><span class="<?= UI_LABEL ?>">Template pesan (bersama)</span>
				<select name="template_id" class="<?= UI_FILTER ?> mt-1.5">
					<?php foreach ($templates as $t): ?>
						<option value="<?= (int) $t['id'] ?>" <?= (int) $t['id'] === (int) $o['template_id'] ? 'selected' : '' ?>><?= html_escape($t['nama']) ?></option>
					<?php endforeach; ?>
				</select></label>
			<label class="block text-sm"><span class="<?= UI_LABEL ?>">Tanggal follow up</span>
				<input type="date" name="tanggal" value="<?= html_escape($o['tanggal']) ?>" min="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d', strtotime('+1 year')) ?>" class="<?= UI_FILTER ?> mt-1.5"></label>
			<label class="block text-sm"><span class="<?= UI_LABEL ?>">Customer yang masih punya follow up terbuka</span>
				<select name="terbuka" class="<?= UI_FILTER ?> mt-1.5">
					<?php foreach (Analitik_follow_up::OPEN_MODES as $k => $label): ?>
						<option value="<?= $k ?>" <?= $k === $o['terbuka'] ? 'selected' : '' ?>><?= $label ?></option>
					<?php endforeach; ?>
				</select></label>
			<button type="submit" class="<?= UI_BTN ?> w-full"><?= icon('refresh', 'h-4 w-4') ?> Perbarui pratinjau</button>
		</form>
	</div>

	<div class="space-y-6 lg:col-span-3">
		<section class="<?= UI_CARD ?>" aria-labelledby="an-fu-preview-title" data-an-fu-preview>
			<div class="border-b border-line-200 px-5 py-4">
				<h2 id="an-fu-preview-title" class="text-base font-semibold text-ink-900">Pratinjau pesan</h2>
				<p class="text-sm text-ink-600">Contoh untuk <?= count($samples) ?> customer pertama, ditandatangani BA pemiliknya. Pesan dirangkai saat BA membukanya, jadi perubahan template tetap ikut.</p>
			</div>
			<?php if ( ! $templates): ?>
				<?= empty_state('Belum ada template bersama yang aktif', 'Admin bisa membuat atau mengaktifkan template di Follow up → Template WA.', 'chat') ?>
			<?php elseif ( ! $samples): ?>
				<?= empty_state('Tidak ada customer', 'Tidak ada customer yang bisa dibuatkan follow up dengan saringan ini.', 'users') ?>
			<?php else: ?>
				<ul class="divide-y divide-line-100">
					<?php foreach ($samples as $s): $left = Wa_message::leftover($s['pesan']); ?>
						<li class="px-5 py-4" data-an-fu-sample="<?= $s['customer_id'] ?>">
							<p class="text-sm font-medium text-ink-900"><?= html_escape($s['nama_customer']) ?> <span class="font-normal text-ink-600">· BA <?= html_escape($s['ba']) ?></span></p>
							<p class="mt-2 whitespace-pre-line rounded-lg rounded-tl-none bg-brand-mint-50 px-3 py-2 text-sm text-ink-900" data-an-fu-message><?= html_escape($s['pesan']) ?></p>
							<?php if ($left): ?>
								<p class="mt-1 text-xs text-amber-800" data-an-fu-leftover>Belum terisi: {<?= html_escape(implode('}, {', $left)) ?>} — tampil apa adanya di pesan customer ini.</p>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</section>

		<?php if ($n): ?>
		<section class="<?= UI_CARD ?>" aria-labelledby="an-fu-list-title">
			<h2 id="an-fu-list-title" class="border-b border-line-200 px-5 py-4 text-base font-semibold text-ink-900">Customer (paling lama tidak datang dulu)</h2>
			<ul class="grid gap-x-6 px-5 py-3 text-sm sm:grid-cols-2" data-an-fu-targets>
				<?php foreach (array_slice($plan['targets'], 0, Analitik_follow_up::LIST_MAX) as $t): ?>
					<li class="flex justify-between gap-3 border-b border-line-100 py-2" data-an-fu-target="<?= (int) $t['id'] ?>">
						<span class="truncate font-medium text-ink-900"><?= html_escape($t['nama_customer']) ?></span>
						<span class="whitespace-nowrap text-ink-600"><?= tanggal_indo($t['terakhir'], 'short') ?> <?= substr($t['terakhir'], 0, 4) ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
			<?php if ($n > Analitik_follow_up::LIST_MAX): ?><p class="px-5 pb-4 text-sm text-ink-600">dan <?= angka($n - Analitik_follow_up::LIST_MAX) ?> customer lainnya.</p><?php endif; ?>
		</section>
		<?php endif; ?>

		<form action="<?= site_url('analitik/follow-up/simpan') ?>" data-ajax-form data-reset="false" novalidate class="<?= UI_CARD ?> flex flex-wrap items-center justify-between gap-3 p-5" data-an-fu-create>
			<?= $fields($hidden + array('template_id' => (string) $o['template_id'], 'tanggal' => $o['tanggal'], 'terbuka' => $o['terbuka'])) ?>
			<p class="text-sm text-ink-600">Follow up masuk ke menu <strong class="font-medium text-ink-900">Follow up</strong> milik BA masing-masing, berstatus <em>Direncanakan</em>,
				tanggal <?= tanggal_indo($o['tanggal']) ?>. Pesan dikirim satu per satu oleh BA.</p>
			<button type="submit" class="<?= UI_BTN_PRIMARY ?>" <?= $can ? '' : 'disabled' ?>><?= icon('send', 'h-4 w-4') ?> Buat <?= angka($n) ?> follow up</button>
		</form>
	</div>
</div>
