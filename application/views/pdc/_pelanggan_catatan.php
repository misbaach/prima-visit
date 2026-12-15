<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Catatan internal pelanggan PDC (migrasi 074): hanya terlihat di modul PDC & Admin. Dihapus penulisnya, atau Admin / Admin PDC.
 * Variabel: $c, $notes (Pdc_customer_model::notes), $user_id, $moderator
 */
?>
<div class="border-b border-line-200 px-5 py-4">
	<h2 class="text-base font-semibold text-ink-900">Catatan <?php if ($notes): ?><span class="text-sm font-normal tabular text-ink-600">(<?= count($notes) ?>)</span><?php endif; ?></h2>
	<p class="text-sm text-ink-600">Untuk tim Primaderma Center, mis. alergi, keluhan, atau waktu yang nyaman dihubungi. Tidak terlihat oleh tim retail.</p>
</div>
<form action="<?= site_url('pdc/pelanggan/catatan/'.$c['id']) ?>" method="post" class="border-b border-line-200 px-5 py-4" data-ajax-form data-pdc-note-form>
	<div data-field>
		<label for="pdc-note" class="sr-only">Catatan baru</label>
		<textarea id="pdc-note" name="isi" rows="2" maxlength="<?= Pdc_customer_model::NOTE_MAX ?>" required class="<?= UI_INPUT ?> !mt-0"
			placeholder="Tulis catatan…"></textarea>
	</div>
	<div class="mt-2 flex justify-end"><button type="submit" class="<?= UI_BTN_PRIMARY ?>"><?= icon('plus', 'h-4 w-4') ?> Simpan catatan</button></div>
</form>
<?php if ( ! $notes): ?>
	<p class="px-5 py-4 text-sm text-ink-600" data-pdc-notes-empty>Belum ada catatan.</p>
<?php else: ?>
	<ul class="divide-y divide-line-100">
		<?php foreach ($notes as $n): $mine = (int) $n['dibuat_oleh'] === $user_id; ?>
			<li class="flex items-start gap-3 px-5 py-3" data-pdc-note="<?= $n['id'] ?>">
				<div class="min-w-0 flex-1">
					<p class="whitespace-pre-line break-words text-sm text-ink-900"><?= html_escape($n['isi']) ?></p>
					<p class="mt-1 text-xs text-ink-600"><?= html_escape($n['penulis']) ?><?= $mine ? ' (Anda)' : '' ?> · <?= waktu_lalu($n['dibuat_pada']) ?></p>
				</div>
				<?php if ($mine || $moderator): ?>
					<button type="button" class="<?= UI_ICON_BTN ?> hover:text-red-700" aria-label="Hapus catatan" data-confirm="Catatan ini dihapus permanen."
						data-confirm-title="Hapus catatan?" data-confirm-ok="Hapus" data-confirm-url="pdc/pelanggan/hapus_catatan/<?= $n['id'] ?>" data-pdc-note-delete><?= icon('trash', 'h-4 w-4') ?></button>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ul>
<?php endif; ?>
