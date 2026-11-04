<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * PIN TTD (4–6 angka) untuk menyetujui surat tanpa login lewat link WhatsApp (migrasi 038). Disimpan sebagai hash (password_hash) —
 * Admin pun tidak bisa melihatnya; Admin hanya bisa mereset (pengguna lalu membuat PIN baru).
 *
 * @property User_model     $user_model
 * @property Password_model $password_model
 */
class Pin_model extends MY_Model {

	const RULES = 'required|regex_match[/^\d{4,6}$/]';

	public function __construct()
	{
		parent::__construct();
		$this->load->model('user_model');
	}

	/** @param array $input pin, password (kata sandi akun, konfirmasi pemilik) */
	public function set_own($user_id, array $input)
	{
		$this->load->model('password_model');
		$user = $this->user_model->find($user_id);
		if ( ! $this->password_model->verify($user, $input['password'])) throw new Domain_exception('Kata sandi salah.', array('password' => 'Kata sandi akun salah.'));
		if (self::weak($input['pin'])) throw new Domain_exception('PIN terlalu mudah ditebak.', array('pin' => 'Jangan pakai angka sama semua atau berurutan (mis. 1111, 1234, 9876).'));
		$this->db->where('id', (int) $user_id)->update('users', array('pin_ttd' => password_hash((string) $input['pin'], PASSWORD_DEFAULT), 'pin_ttd_diatur' => date('Y-m-d H:i:s')));
	}

	public function clear($user_id)
	{
		$this->db->where('id', (int) $user_id)->update('users', array('pin_ttd' => NULL, 'pin_ttd_diatur' => NULL));
	}

	public function verify($user_id, $pin)
	{
		$hash = $this->db->select('pin_ttd')->where(array('id' => (int) $user_id, 'status_aktif' => 1))->get('users')->row('pin_ttd');
		return $hash && preg_match('/^\d{4,6}$/', (string) $pin) && password_verify((string) $pin, $hash);
	}

	/** Angka sama semua, atau naik / turun berurutan */
	public static function weak($pin)
	{
		$digits = str_split((string) $pin);
		$steps  = array_unique(array_map(function ($a, $b) { return (int) $b - (int) $a; }, array_slice($digits, 0, -1), array_slice($digits, 1)));
		return count($steps) === 1 && in_array(reset($steps), array(0, 1, -1), TRUE);
	}
}
