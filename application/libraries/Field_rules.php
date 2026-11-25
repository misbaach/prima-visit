<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Aturan form_validation bersama (dipindah dari MY_Controller): dipakai sebagai "named callable",
 * mis. array('trim', 'required', $this->field_rules->rule('valid_phone')). Pesan galat memakai nama aturannya.
 */
class Field_rules {

	/** @return array aturan callable bernama untuk form_validation */
	public function rule($name)
	{
		return array($name, array($this, $name));
	}

	public function valid_phone($hp)
	{
		$digits = normalize_hp($hp);
		if (strlen($digits) >= 10 && strlen($digits) <= 15 && $digits[0] === '0') return TRUE;
		get_instance()->form_validation->set_message('valid_phone', 'Nomor HP harus 10–15 digit dan diawali 0 atau +62.');
		return FALSE;
	}

	public function valid_birth_date($date)
	{
		if ($date === NULL || $date === '') return TRUE;
		$parsed = DateTime::createFromFormat('!Y-m-d', $date);
		if ($parsed && $parsed->format('Y-m-d') === $date && $date >= '1900-01-01' && $date <= date('Y-m-d')) return TRUE;
		get_instance()->form_validation->set_message('valid_birth_date', 'Tanggal lahir tidak valid (tidak boleh setelah hari ini).');
		return FALSE;
	}
}
