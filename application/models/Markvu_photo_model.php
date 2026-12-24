<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Foto hasil Mark-Vu (migrasi 103, Tahap 2A). Alamat foto diantrekan saat hasil disimpan; server mengunduh (Markvu_photo) saat
 * halaman hasil dibuka (POST analisis-kulit/unduh_foto) dan lewat cron harian (`php index.php cron markvu_foto`).
 * Tiap foto paling banyak MAX_TRIES kali dicoba; satu foto "diklaim" dulu (UPDATE bersyarat) agar halaman & cron yang berjalan
 * bersamaan tidak mengunduh foto yang sama dua kali. Alamat sumber tidak pernah ditampilkan atau ditulis ke log.
 *
 * @property Markvu_photo $markvu_photo
 */
class Markvu_photo_model extends MY_Model {

	const MAX_TRIES = 5;
	const CLAIM_SECONDS = 120;   // foto yang sedang diunduh proses lain dilewati selama ini
	const CRON_BATCH = 60;
	const PAGE_BATCH = 12;   // per permintaan halaman hasil — markvu.js meminta lagi selama masih ada yang terunduh

	/**
	 * Antrekan foto di belakang foto yang sudah ada; alamat yang sudah diantrekan dilewati (Lengkapi laporan, Tahap 3A).
	 * @param array $foto Markvu_report::photos (url, label) / Markvu_full_report (+ sisi, jenis, kode, ukuran)
	 */
	public function queue($check_id, array $foto)
	{
		$have = $this->db->select('sumber, urutan')->where('check_id', (int) $check_id)->get('markvu_photos')->result_array();
		$seen = array_flip(array_column($have, 'sumber'));
		$next = $have ? max(array_column($have, 'urutan')) + 1 : 1;
		foreach ($foto as $p){
			if (isset($seen[$p['url']])) continue;
			$seen[$p['url']] = TRUE;
			$extra = array_intersect_key($p, array_flip(array('ukuran', 'sisi', 'jenis', 'kode')));
			$this->db->insert('markvu_photos', array('check_id' => (int) $check_id, 'urutan' => $next++,
				'label' => mb_substr($p['label'], 0, 100), 'sumber' => $p['url']) + $extra);
		}
	}

	/** @return array foto satu hasil (tanpa alamat sumber): id, label, sisi, jenis, kode, foto (NULL = belum), gagal (percobaan habis) */
	public function for_check($check_id)
	{
		$rows = $this->db->select('id, label, sisi, jenis, kode, foto, percobaan')->where('check_id', (int) $check_id)->order_by('urutan')
			->get('markvu_photos')->result_array();
		return array_map(function ($r) {
			return $r + array('gagal' => $r['foto'] === NULL && (int) $r['percobaan'] >= self::MAX_TRIES);
		}, $rows);
	}

	/** @return bool masih ada foto yang bisa dicoba diunduh */
	public function has_pending($check_id)
	{
		return (bool) $this->_pending()->where('check_id', (int) $check_id)->count_all_results('markvu_photos');
	}

	/**
	 * Unduh foto yang belum ada. @param int|NULL $check_id NULL = semua hasil (cron), dibatasi $limit
	 * @return array ok, gagal (jumlah foto)
	 */
	public function download($check_id = NULL, $limit = self::CRON_BATCH)
	{
		$this->load->library('markvu_photo');
		if ($check_id !== NULL) $this->db->where('check_id', (int) $check_id);
		$rows = $this->_pending()->select('id, sumber, ukuran')->order_by('id')->limit((int) $limit)->get('markvu_photos')->result_array();
		$done = array('ok' => 0, 'gagal' => 0);
		foreach ($rows as $r) if ($this->_claim($r['id'])) $done[$this->_fetch($r) ? 'ok' : 'gagal']++;
		return $done;
	}

	/** @return string[] path salinan foto satu hasil (untuk dihapus bersama hasilnya) */
	public function paths($check_id)
	{
		$rows = $this->db->select('foto')->where('check_id', (int) $check_id)->where('foto IS NOT NULL', NULL, FALSE)->get('markvu_photos');
		return array_column($rows->result_array(), 'foto');
	}

	protected function _pending()
	{
		return $this->db->where('foto IS NULL', NULL, FALSE)->where('percobaan <', self::MAX_TRIES);
	}

	/** @return bool foto ini milik proses ini (percobaan +1); FALSE bila sedang diunduh proses lain / sudah ada */
	protected function _claim($id)
	{
		$this->db->query('UPDATE markvu_photos SET percobaan = percobaan + 1, dicoba_pada = NOW() WHERE id = ? AND foto IS NULL
			AND percobaan < ? AND (dicoba_pada IS NULL OR dicoba_pada < NOW() - INTERVAL ? SECOND)', array((int) $id, self::MAX_TRIES,
			self::CLAIM_SECONDS));
		return $this->db->affected_rows() === 1;
	}

	protected function _fetch(array $row)
	{
		try{
			$path = $this->markvu_photo->fetch($row['sumber'], (int) $row['ukuran']);
		}
		catch (Throwable $e){
			log_message('error', '[markvu foto #'.$row['id'].'] '.$e->getMessage());   // pesan tanpa alamat foto
			return FALSE;
		}
		$this->db->where('id', (int) $row['id'])->update('markvu_photos', array('foto' => $path));
		return TRUE;
	}
}
