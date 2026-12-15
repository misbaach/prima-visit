<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Status kontak pelanggan PDC (migrasi 074): persetujuan WhatsApp & "jangan dihubungi" — dicatat waktu & akunnya.
 * Variabel: $c, $contact (Pdc_customer_model::contact), $day (format tanggal). Tombol memakai dialog konfirmasi (data-confirm).
 */
$url  = 'pdc/pelanggan/kontak/'.$c['id'];
$rows = array(
	'wa' => array('Persetujuan WhatsApp', $contact['wa_setuju_pada'], $contact['wa_oleh'], 'Setuju', 'Belum',
		array('Catat persetujuan', 'Catat persetujuan WhatsApp', 'Pelanggan sudah menyetujui menerima pesan WhatsApp dari Primaderma Center? Waktu & nama Anda dicatat.', 'primary'),
		array('Batalkan', 'Batalkan persetujuan', 'Pelanggan menarik persetujuannya? Pesan WhatsApp tidak akan disarankan lagi.', 'danger')),
	'jangan' => array('Jangan dihubungi', $contact['jangan_hubungi_pada'], $contact['jangan_oleh'], 'Ya', 'Tidak',
		array('Tandai', 'Tandai jangan dihubungi', 'Pelanggan meminta tidak dihubungi? Pelanggan ini tidak akan dihubungi lewat WhatsApp maupun telepon.', 'danger'),
		array('Hapus tanda', 'Hapus tanda jangan dihubungi', 'Pelanggan sudah boleh dihubungi lagi?', 'primary')),
);
?>
<dl class="mt-2 divide-y divide-line-100">
	<?php foreach ($rows as $key => $r): $on = (bool) $r[1]; $act = $on ? $r[6] : $r[5]; ?>
		<div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 py-2 text-sm" data-pdc-contact="<?= $key ?>" data-pdc-contact-on="<?= $on ? '1' : '0' ?>">
			<dt class="text-ink-600"><?= $r[0] ?></dt>
			<dd class="flex flex-wrap items-center justify-end gap-2">
				<span class="font-medium <?= $on ? ($key === 'jangan' ? 'text-brand-pink-800' : 'text-brand-mint-800') : 'text-ink-700' ?>"><?= $on ? $r[3] : $r[4] ?></span>
				<button type="button" class="<?= UI_BTN_TEXT ?> text-accent-strong hover:text-brand-pink-800" data-confirm="<?= html_escape($act[2]) ?>"
					data-confirm-title="<?= html_escape($act[1]) ?>" data-confirm-ok="<?= html_escape($act[0]) ?>" data-confirm-tone="<?= $act[3] ?>"
					data-confirm-url="<?= $url ?>" data-confirm-data="<?= json_attr(array('jenis' => $key, 'nilai' => $on ? '0' : '1')) ?>" data-pdc-contact-toggle="<?= $key ?>"><?= $act[0] ?></button>
				<?php if ($on): ?><span class="w-full text-right text-xs text-ink-600">Sejak <?= $day($r[1]) ?> <?= date('H.i', strtotime($r[1])) ?><?= $r[2] ? ' · dicatat '.html_escape($r[2]) : '' ?></span><?php endif; ?>
			</dd>
		</div>
	<?php endforeach; ?>
</dl>
<p class="<?= UI_HELP ?>">"Jangan dihubungi" selalu didahulukan, walaupun pelanggan pernah setuju WhatsApp.</p>
