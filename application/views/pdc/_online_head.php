<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Kepala daftar Pembeli Online (revisi UI 26 Des 2026): judul; status sinkron, Kembali & tombol halaman di kanan. Laporan & Pola
 * produk pindah ke Analitik (PR 7B). Variabel: $actions (HTML, opsional), variabel _online_sinkron.php.
 */
?>
<div class="mb-5 flex flex-col gap-x-6 gap-y-3 xl:flex-row xl:items-end xl:justify-between xl:border-b xl:border-line-200 print:hidden" data-online-head>
	<h1 class="whitespace-nowrap text-2xl text-ink-900 sm:leading-tight xl:pb-3">Pembeli Online</h1>
	<div class="flex flex-wrap items-center gap-2 xl:justify-end xl:pb-3">
		<?php $this->load->view('pdc/_online_sinkron'); ?>
		<?= back_button() ?><?= isset($actions) ? $actions : '' ?>
	</div>
</div>
