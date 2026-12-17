<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Deret angka profil customer (Ringkasan & Riwayat belanja, tata letak 17 Des 2026): sel bergaris pemisah, 2 kolom di HP.
 * Variabel: $stats — array of array(label, nilai HTML, atribut data nilai | '', keterangan kecil | ''), $attr (atribut data kartu)
 */
$cols = count($stats) === 4 ? 'lg:grid-cols-4' : 'sm:grid-cols-3';
?>
<section class="mb-6 grid grid-cols-2 gap-px overflow-hidden rounded-lg border border-line-200 bg-line-200 <?= $cols ?>" <?= $attr ?>>
	<?php foreach ($stats as $i => $s): ?>
		<div class="bg-white px-5 py-4<?= count($stats) === 3 && $i === 2 ? ' col-span-2 sm:col-span-1' : '' ?>">
			<p class="text-sm text-ink-600"><?= $s[0] ?></p>
			<p class="mt-1 text-xl font-semibold tabular tracking-tight text-ink-900 sm:text-2xl"<?= $s[2] ? ' '.$s[2] : '' ?>><?= $s[1] ?></p>
			<?php if ($s[3] !== ''): ?><p class="mt-0.5 text-xs text-ink-600"><?= $s[3] ?></p><?php endif; ?>
		</div>
	<?php endforeach; ?>
</section>
