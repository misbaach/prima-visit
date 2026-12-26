<?php defined('BASEPATH') OR exit('No direct script access allowed');

/** Status sinkron pesanan online di kepala Pembeli Online (pdc/_online_head.php): tab Laporan, Daftar pembeli, Pola produk */
trait Online_sync_state {

	/** @return array sync (Jubelio_sync_model::health), can_sync (tombol Sinkron sekarang), can_settings (tautan detail) */
	protected function _sync_state()
	{
		$this->load->model('jubelio_online_sync_model');
		return array('sync' => $this->jubelio_online_sync_model->health(), 'can_sync' => $this->can('pdc.sync'),
			'can_settings' => $this->can('pdc.settings'));
	}
}
