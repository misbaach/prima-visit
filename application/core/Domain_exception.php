<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Pelanggaran aturan bisnis yang pesannya aman ditampilkan ke pengguna (stok tidak cukup, tahap bukan milik Anda, …).
 * Dilempar model; ditangkap MY_Controller::_remap() lalu dikirim sebagai JSON:
 * { ok: false, message, errors, ...data } dengan status HTTP $status.
 */
class Domain_exception extends RuntimeException {

	/** @var array pesan per field form (field => pesan) */
	public $errors;

	/** @var array data tambahan untuk respons, mis. array('stock' => [...]) */
	public $data;

	/** @var int status HTTP */
	public $status;

	public function __construct($message, array $errors = array(), array $data = array(), $status = 422)
	{
		parent::__construct($message);
		$this->errors = $errors;
		$this->data   = $data;
		$this->status = $status;
	}
}
