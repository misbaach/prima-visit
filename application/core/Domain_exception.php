<?php

defined('BASEPATH') OR exit('No direct script access allowed');

class Domain_exception extends RuntimeException {

	/** @var array */
	public $errors;

	/** @var array */
	public $data;

	/** @var int */
	public $status;

	public function __construct($message, array $errors = array(), array $data = array(), $status = 422)
	{
		parent::__construct($message);
		$this->errors = $errors;
		$this->data   = $data;
		$this->status = $status;
	}
}
