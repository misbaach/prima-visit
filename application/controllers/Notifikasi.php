<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Lonceng notifikasi (Notification_model): buka satu notifikasi (tandai dibaca lalu menuju halamannya)
 * atau tandai semua dibaca.
 *
 * @property Notification_model $notification_model
 */
class Notifikasi extends MY_Controller {

	protected $watch_writes = array('baca');

	/** GET notifikasi/buka?k=KUNCI — tujuan diambil dari item milik pemakai (bukan dari URL), jadi tidak bisa dipakai untuk mengalihkan ke situs lain */
	public function buka()
	{
		$this->load->model('notification_model');
		$item = $this->notification_model->find($this->user, $this->perms, input_str($this->input->get('k')));
		if ( ! $item){
			$this->session->set_flashdata('toast', 'Notifikasi itu sudah tidak berlaku — mungkin sudah ditindaklanjuti.');
			redirect('dashboard');
		}
		$this->notification_model->mark_read($this->user['id'], array($item['key']));
		redirect($item['url']);
	}

	/** POST — tandai semua notifikasi yang sedang tampil sebagai sudah dibaca */
	public function baca()
	{
		$this->require_post();
		$this->load->model('notification_model');
		$keys = array_column($this->notification_model->items($this->user, $this->perms), 'key');
		$this->notification_model->mark_read($this->user['id'], $keys);
		$this->json(array('ok' => TRUE, 'unread' => 0, 'marked' => count($keys)));
	}
}
