<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/** Jejak ekspor Excel (migrasi 044): dicatat MY_Controller::xlsx / stream_xlsx, dibaca Admin di Pengguna::log_ekspor */
class Export_log_model extends MY_Model {

	const PER_PAGE = 50;

	/** @param array $entry user_id, jenis, judul, filter (array GET), baris, ditolak, ip (dari Exporter — model tidak membaca request) */
	public function record(array $entry)
	{
		$filter = json_encode(array_filter((array) $entry['filter'], function ($v) { return $v !== '' && $v !== NULL; }), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		$this->db->insert('export_logs', array(
			'user_id' => $entry['user_id'] ? (int) $entry['user_id'] : NULL, 'jenis' => mb_substr($entry['jenis'], 0, 60), 'judul' => mb_substr($entry['judul'], 0, 80),
			'filter'  => mb_substr($filter === '[]' ? '' : (string) $filter, 0, 500), 'baris' => max(0, (int) $entry['baris']), 'ditolak' => empty($entry['ditolak']) ? 0 : 1,
			'ip'      => mb_substr((string) $entry['ip'], 0, 45), 'dibuat_pada' => date('Y-m-d H:i:s'),
		));
	}

	/** @return array terbaru dulu, dengan nama & role pengguna */
	public function recent($offset = 0)
	{
		return $this->db->select('e.*, u.nama_lengkap, r.nama_role')->from('export_logs e')->join('users u', 'u.id = e.user_id', 'left')->join('roles r', 'r.id = u.role_id', 'left')
			->order_by('e.dibuat_pada DESC, e.id DESC')->limit(self::PER_PAGE, (int) $offset)->get()->result_array();
	}

	public function total()
	{
		return $this->db->count_all('export_logs');
	}
}
