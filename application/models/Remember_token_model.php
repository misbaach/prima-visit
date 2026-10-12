<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Token "Ingat saya": cookie berisi selector:validator, database hanya menyimpan hash validator.
 * Token sekali pakai — dihapus saat dipakai (library Remember menerbitkan yang baru).
 */
class Remember_token_model extends MY_Model {

	const COOKIE_PATTERN = '/^([a-f0-9]{24}):([a-f0-9]{64})$/';

	/** @return string nilai cookie "selector:validator" */
	public function create($user_id, $days)
	{
		$this->db->where('expires_at <', date('Y-m-d H:i:s'))->delete('user_remember_tokens'); // bersihkan token kedaluwarsa
		$selector  = bin2hex(random_bytes(12));
		$validator = bin2hex(random_bytes(32));
		$this->db->insert('user_remember_tokens', array('user_id' => (int) $user_id, 'selector' => $selector, 'token_hash' => hash('sha256', $validator),
			'expires_at' => date('Y-m-d H:i:s', strtotime('+'.(int) $days.' days')), 'dibuat_pada' => date('Y-m-d H:i:s')));
		return $selector.':'.$validator;
	}

	/** @return int|NULL id pengguna bila cookie sah & belum kedaluwarsa (token langsung dihapus) */
	public function consume($cookie)
	{
		if ( ! is_string($cookie) || ! preg_match(self::COOKIE_PATTERN, $cookie, $m)) return NULL;
		$row = $this->db->get_where('user_remember_tokens', array('selector' => $m[1]))->row_array();
		if ( ! $row) return NULL;
		$this->db->where('id', $row['id'])->delete('user_remember_tokens');
		$valid = $row['expires_at'] >= date('Y-m-d H:i:s') && hash_equals($row['token_hash'], hash('sha256', $m[2]));
		return $valid ? (int) $row['user_id'] : NULL;
	}

	public function delete($cookie)
	{
		if (is_string($cookie) && preg_match('/^([a-f0-9]{24}):/', $cookie, $m))
		{
			$this->db->where('selector', $m[1])->delete('user_remember_tokens');
		}
	}

	/** Cabut semua sesi "Ingat saya" milik pengguna (ganti/reset kata sandi, akun dinonaktifkan) */
	public function delete_all($user_id)
	{
		$this->db->where('user_id', (int) $user_id)->delete('user_remember_tokens');
	}
}
