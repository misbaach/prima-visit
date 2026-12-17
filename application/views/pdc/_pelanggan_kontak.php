<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Status kontak pelanggan PDC (migrasi 074; dua tombol sejak keputusan 17 Des 2026): Setuju = boleh di-WA, Tidak = jangan dihubungi
 * (follow up diblokir). Waktu & akun dicatat. Variabel: $c, $contact (Pdc_customer_model::contact), $day (format tanggal).
 */
$now  = Pdc_customer_model::contact_status($contact);
$when = $now === 'setuju' ? array($contact['wa_setuju_pada'], $contact['wa_oleh']) : array($contact['jangan_hubungi_pada'], $contact['jangan_oleh']);
$ask  = array(
	'setuju' => array('Pelanggan setuju di-WhatsApp?', 'Pelanggan bersedia menerima pesan WhatsApp dari Primaderma Center. Waktu & nama Anda dicatat.', 'primary'),
	'tidak'  => array('Pelanggan tidak mau dihubungi?', 'Pelanggan ini tidak akan dihubungi lewat WhatsApp maupun telepon. Waktu & nama Anda dicatat.', 'danger'),
);
?>
<div class="mt-3 grid grid-cols-2 gap-2" role="group" aria-label="Status kontak WhatsApp" data-pdc-contact="<?= (string) $now ?>">
	<?php foreach (Pdc_customer_model::CONTACT as $key => $label): $on = $now === $key; ?>
		<button type="button" aria-pressed="<?= $on ? 'true' : 'false' ?>" data-pdc-contact-set="<?= $key ?>"
			class="inline-flex min-h-11 items-center justify-center gap-2 rounded-md border px-3 text-sm font-semibold transition mouse:lg:min-h-10 <?= $on
				? 'border-ink-900 bg-ink-900 text-white' : 'border-line-500 bg-white text-ink-800 hover:bg-paper' ?>"
			<?php if ( ! $on): ?>data-confirm-title="<?= html_escape($ask[$key][0]) ?>" data-confirm="<?= html_escape($ask[$key][1]) ?>" data-confirm-ok="<?= $label ?>"
				data-confirm-tone="<?= $ask[$key][2] ?>" data-confirm-url="pdc/pelanggan/kontak/<?= (int) $c['id'] ?>" data-confirm-data="<?= json_attr(array('status' => $key)) ?>"<?php endif; ?>>
			<?= $on ? icon('check', 'h-4 w-4') : '' ?> <?= $label ?></button>
	<?php endforeach; ?>
</div>
<?php if ($now): ?>
	<p class="mt-2 text-xs text-ink-600" data-pdc-contact-log>Diubah <?= $day($when[0]) ?>, <?= date('H.i', strtotime($when[0])) ?><?= $when[1] ? ' oleh '.html_escape($when[1]) : '' ?></p>
<?php endif; ?>
