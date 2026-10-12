<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * @property Notification_model $notification_model
 */
class Notifikasi extends MY_Controller {

	public function baca()
	{
		$this->require_post();
		$this->load->model('notification_model');
		$keys = array_column($this->notification_model->items($this->user, $this->perms), 'key');
		$this->notification_model->mark_read($this->user['id'], $keys);
		$this->json(array('ok' => TRUE, 'unread' => 0, 'marked' => count($keys)));
	}
}
