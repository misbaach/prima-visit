<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Kepala Pembeli Online (revisi UI 26 Des 2026): judul + tab sebaris; status sinkron, Kembali & tombol halaman di kanan.
 * Variabel: $current ('laporan' | 'daftar' | 'pola'), $actions (HTML, opsional), variabel _online_sinkron.php.
 */
$tabs = array('laporan' => array('pdc/online/laporan', 'Laporan'), 'daftar' => array('pdc/online', 'Daftar pembeli'), 'pola' => array('pdc/online/pola', 'Pola produk'));
?>
<div class="mb-5 flex flex-col gap-x-6 gap-y-3 xl:flex-row xl:items-end xl:justify-between xl:border-b xl:border-line-200 print:hidden" data-online-head>
	<div class="flex min-w-0 shrink-0 flex-col gap-x-10 gap-y-2 md:flex-row md:items-end">
		<h1 class="whitespace-nowrap text-2xl text-ink-900 sm:leading-tight md:pb-3">Pembeli Online</h1>
		<nav class="flex gap-6 overflow-x-auto border-b border-line-200 xl:border-b-0" aria-label="Halaman Pembeli Online" data-online-tabs>
			<?php foreach ($tabs as $key => $t): $on = $key === $current; ?>
				<a href="<?= site_url($t[0]) ?>" class="-mb-px inline-flex min-h-11 items-center whitespace-nowrap border-b-2 pb-2 text-base <?= $on
					? 'border-accent font-semibold text-ink-900' : 'border-transparent font-medium text-ink-600 hover:text-ink-900' ?>"
					<?= $on ? 'aria-current="page"' : '' ?> data-online-tab="<?= $key ?>"><?= $t[1] ?></a>
			<?php endforeach; ?>
		</nav>
	</div>
	<div class="flex flex-wrap items-center gap-2 xl:justify-end xl:pb-3">
		<?php $this->load->view('pdc/_online_sinkron'); ?>
		<?= back_button() ?><?= isset($actions) ? $actions : '' ?>
	</div>
</div>
