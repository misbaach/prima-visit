<?php

defined('BASEPATH') OR exit('No direct script access allowed');

class Migration_Tanda_tangan_url extends CI_Migration {

	const REFERENCES = array(
		'users'                   => array('tanda_tangan_url'),
		'stock_requests'          => array('ttd_pemohon_file', 'ttd_toko_file', 'ttd_file'),
		'stock_request_approvals' => array('ttd_file'),
	);

	public function up()
	{
		$this->db->query("ALTER TABLE users ADD COLUMN tanda_tangan_url VARCHAR(100) NULL
			COMMENT 'Path relatif file tanda tangan di folder unggahan, mis. signatures/<uuid>.png' AFTER ttd_file");
		$this->db->query('UPDATE users SET tanda_tangan_url = ttd_file');
		foreach ($this->_referenced() as $old){
			$this->_rename($old, 'signatures/'.$this->_uuid().'.png', PF_STORAGE_DIR.'uploads/ttd/', PF_UPLOAD_DIR);
		}
		$this->db->query('ALTER TABLE users DROP COLUMN ttd_file');
	}

	public function down()
	{
		$this->db->query("ALTER TABLE users ADD COLUMN ttd_file VARCHAR(100) NULL AFTER tanda_tangan_url");
		foreach ($this->_referenced() as $path){
			$this->_rename($path, '0_'.substr(sha1($path), 0, 16).'.png', PF_UPLOAD_DIR, PF_STORAGE_DIR.'uploads/ttd/');
		}
		$this->db->query('UPDATE users SET ttd_file = tanda_tangan_url');
		$this->db->query('ALTER TABLE users DROP COLUMN tanda_tangan_url');
	}

	protected function _referenced()
	{
		$values = array();
		foreach (self::REFERENCES as $table => $columns){
			foreach ($columns as $column){
				$rows = $this->db->distinct()->select($column)->where($column.' IS NOT NULL', NULL, FALSE)->get($table)->result_array();
				$values = array_merge($values, array_column($rows, $column));
			}
		}
		return array_values(array_unique($values));
	}

	protected function _rename($from, $to, $from_dir, $to_dir)
	{
		$source = $from_dir.$from;
		if (is_file($source)){
			if ( ! is_dir(dirname($to_dir.$to))) mkdir(dirname($to_dir.$to), 0775, TRUE);
			if ( ! @rename($source, $to_dir.$to) && copy($source, $to_dir.$to)) @unlink($source);
		}
		foreach (self::REFERENCES as $table => $columns){
			foreach ($columns as $column) $this->db->where($column, $from)->update($table, array($column => $to));
		}
	}

	protected function _uuid()
	{
		$bytes    = random_bytes(16);
		$bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
		$bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
		return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
	}
}
