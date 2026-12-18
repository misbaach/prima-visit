<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Semua transaksi kasir PDC satu periode (Pdc_penjualan::transaksi, revisi UI 17 Des 2026). Variabel: $period, $query,
 * $total, $orders (satu halaman), $page_no, $pages
 */
?>

<?= page_header('Transaksi', rentang_tanggal($period['dari'], $period['sampai']).' · '.angka($total).' transaksi kasir dari Jubelio, terbaru di atas.') ?>

<section class="<?= UI_CARD ?>" aria-label="Daftar transaksi" data-pdc-sales-list="<?= html_escape($period['kode']) ?>">
	<?php if ( ! $orders): ?>
		<?= empty_state('Belum ada transaksi', 'Tidak ada transaksi kasir Primaderma Center di periode ini.', 'chart') ?>
	<?php else: ?>
		<?php $this->load->view('pdc/_penjualan_orders', array('orders' => $orders)); ?>
		<?php $this->load->view('partials/pagination', array('page_no' => $page_no, 'pages' => $pages, 'total' => $total,
			'per_page' => Pdc_sales_model::PER_PAGE, 'base' => 'pdc/penjualan/transaksi')); ?>
	<?php endif; ?>
</section>
