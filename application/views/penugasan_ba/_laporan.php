<?php defined('BASEPATH') OR exit('No direct script access allowed');
/** Isi notice hasil impor (Penugasan_ba::impor). Variabel: $r (Store_ba_model::import) */
?>
<div class="space-y-3 text-sm text-ink-700" data-impor-laporan>
	<ul class="grid grid-cols-2 gap-2">
		<li class="rounded-lg bg-paper p-3"><span class="block text-xs text-ink-600">Toko diproses</span><b class="text-lg font-semibold tabular text-ink-900" data-r="toko"><?= (int) $r['toko'] ?></b></li>
		<li class="rounded-lg bg-paper p-3"><span class="block text-xs text-ink-600">Toko aktif sekarang</span><b class="text-lg font-semibold tabular text-ink-900" data-r="aktif"><?= (int) $r['aktif'] ?></b></li>
		<li class="rounded-lg bg-paper p-3"><span class="block text-xs text-ink-600">Penugasan baru</span><b class="text-lg font-semibold tabular text-ink-900" data-r="ditugaskan"><?= (int) $r['ditugaskan'] ?></b></li>
		<li class="rounded-lg bg-paper p-3"><span class="block text-xs text-ink-600">Penugasan dilepas</span><b class="text-lg font-semibold tabular text-ink-900" data-r="dilepas"><?= (int) $r['dilepas'] ?></b></li>
	</ul>
	<?php if ($r['kota']): ?>
		<div data-r="kota"><p class="font-medium text-ink-900">Kota tugas BA ditambahkan</p>
			<ul class="mt-1 list-disc pl-5 text-ink-600"><?php foreach ($r['kota'] as $k): ?><li><?= html_escape($k) ?></li><?php endforeach; ?></ul></div>
	<?php endif; ?>
	<?php if ($r['lewat']): ?>
		<div data-r="lewat"><p class="font-medium text-red-700"><?= count($r['lewat']) ?> baris / penugasan dilewati</p>
			<ul class="mt-1 list-disc pl-5 text-ink-600"><?php foreach ($r['lewat'] as $l): ?><li><?= html_escape($l) ?></li><?php endforeach; ?></ul></div>
	<?php else: ?>
		<p class="text-brand-mint-800" data-r="lewat-nol">Semua baris berhasil diproses.</p>
	<?php endif; ?>
</div>
