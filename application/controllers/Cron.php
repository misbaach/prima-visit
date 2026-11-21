<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * @property Tl_visit_model $tl_visit_model
 * @property Stock_model    $stock_model
 */
class Cron extends CI_Controller {

	public function __construct()
	{
		parent::__construct();
		if ( ! is_cli()){
			show_404();
		}
		$this->load->model(array('tl_visit_model', 'stock_model'));
	}

	public function harian()
	{
		$this->tutup_kunjungan();
		$this->cek_stok();
	}

	public function tutup_kunjungan()
	{
		$n = $this->tl_visit_model->auto_close_stale();
		$this->_out($n.' kunjungan Team Leader ditutup otomatis.');
	}

	public function cek_stok()
	{
		$low = $this->stock_model->low_stock();
		if ( ! $low){
			return $this->_out('Stok produk jual & sample di semua toko aman.');
		}
		foreach ($low as $s){
			$msg = 'Stok menipis ('.($s['jenis'] === 'Sample' ? 'sample' : 'produk jual').'): '.$s['produk'].' di '.$s['toko'].' tersisa '.$s['stok'].' '.$s['satuan'].' (batas '.$s['min'].').';
			log_message('error', '[cek_stok] '.$msg);
			$this->_out($msg);
		}
	}

	protected function _out($msg)
	{
		echo '['.date('Y-m-d H:i:s').'] '.$msg.PHP_EOL;
	}
}
