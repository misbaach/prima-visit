<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Checklist kunjungan Team Leader (migrasi 039). Tiap bagian disimpan sendiri (tl_visit_sections) selama kunjungan berjalan;
 * check-out butuh semua bagian wajib. Skor = % butir "Sesuai" dari butir yang berlaku di bagian bertipe rating.
 * Butir diubah di SECTIONS (kunci butir tersimpan di jawaban — jangan diganti untuk butir yang sudah dipakai).
 */
class Tl_checklist_model extends MY_Model {

	const RATING = array('Sesuai', 'Perlu perbaikan', 'Tidak berlaku');
	const YESNO  = array('Ya', 'Tidak');
	const NILAI  = array('Baik', 'Cukup', 'Kurang');
	const SECTIONS = array(
		'display' => array('judul' => 'Display & planogram', 'tipe' => 'rating', 'wajib' => TRUE, 'foto_wajib' => TRUE, 'butir' => array(
			'planogram' => 'Produk tertata sesuai planogram', 'harga' => 'Label harga lengkap & benar',
			'posm' => 'POSM (poster, standee, wobbler) terpasang', 'unggulan' => 'Produk unggulan di posisi depan')),
		'stok' => array('judul' => 'Stok & tester', 'tipe' => 'rating', 'wajib' => TRUE, 'foto_wajib' => FALSE, 'butir' => array(
			'laris' => 'Produk jual laris tersedia di rak', 'tester' => 'Tester lengkap & layak pakai',
			'sample' => 'Sample tersedia untuk dibagikan', 'kedaluwarsa' => 'Tidak ada produk rusak / mendekati kedaluwarsa di rak',
			'wadah' => 'Wadah tester bekas sudah dikumpulkan (tukar dengan tester baru)')),
		'ba' => array('judul' => 'BA: kehadiran & penampilan', 'tipe' => 'rating', 'wajib' => TRUE, 'foto_wajib' => FALSE, 'butir' => array(
			'hadir' => 'BA hadir sesuai jam kerja', 'grooming' => 'Seragam & grooming sesuai standar',
			'pengetahuan' => 'Menguasai pengetahuan produk', 'logbook' => 'LogBook diisi rutin')),
		'pelayanan' => array('judul' => 'Pelayanan & penjualan', 'tipe' => 'rating', 'wajib' => TRUE, 'foto_wajib' => FALSE, 'butir' => array(
			'menyapa' => 'BA aktif menyapa & mengedukasi customer', 'tester' => 'Tester dicobakan ke customer',
			'analisis' => 'Analisis kulit ditawarkan', 'target' => 'Target penjualan dibahas bersama BA')),
		'kebersihan' => array('judul' => 'Kebersihan counter', 'tipe' => 'rating', 'wajib' => TRUE, 'foto_wajib' => FALSE, 'butir' => array(
			'counter' => 'Counter & rak bersih', 'cermin' => 'Cermin & alat tester bersih', 'penyimpanan' => 'Area penyimpanan rapi')),
		'kompetitor' => array('judul' => 'Kompetitor', 'tipe' => 'kompetitor', 'wajib' => FALSE, 'foto_wajib' => FALSE, 'butir' => array(
			'promo' => 'Ada promo kompetitor?', 'produk_baru' => 'Ada produk baru kompetitor?')),
		'kesimpulan' => array('judul' => 'Kesimpulan', 'tipe' => 'kesimpulan', 'wajib' => TRUE, 'foto_wajib' => FALSE, 'butir' => array()),
	);

	/** @return array bagian => jawaban (array), catatan, foto, disimpan_pada — urut seperti SECTIONS */
	public function sections_of($visit_id)
	{
		$rows = array_column($this->db->get_where('tl_visit_sections', array('visit_id' => (int) $visit_id))->result_array(), NULL, 'bagian');
		$out  = array();
		foreach (array_keys(self::SECTIONS) as $key) if (isset($rows[$key])) $out[$key] = array('jawaban' => json_decode($rows[$key]['jawaban'], TRUE)) + $rows[$key];
		return $out;
	}

	/** @return string|NULL path foto satu bagian (dibaca Kunjungan_tl::foto setelah hak lihat kunjungan dicek) */
	public function photo_of($visit_id, $bagian)
	{
		$where = array('visit_id' => (int) $visit_id, 'bagian' => (string) $bagian);
		return $this->db->select('foto')->get_where('tl_visit_sections', $where)->row('foto');
	}

	/**
	 * Simpan / ganti satu bagian. Kunjungan harus milik TL & masih berjalan (dicek Tl_visit_model::save_section).
	 * @param array $input jawaban (array), catatan, foto (path baru | NULL = pertahankan foto lama)
	 * @return string|NULL path foto lama yang diganti (dihapus pemanggil setelah berhasil)
	 */
	public function save_section($visit_id, $bagian, array $input)
	{
		$def     = self::SECTIONS[$bagian];
		$answers = $this->_answers($def, (array) $input['jawaban']);
		$old     = $this->db->get_where('tl_visit_sections', array('visit_id' => (int) $visit_id, 'bagian' => $bagian))->row_array();
		$foto    = $input['foto'] ?: ($old ? $old['foto'] : NULL);
		if ($def['foto_wajib'] && ! $foto) throw new Domain_exception('Foto '.strtolower($def['judul']).' wajib dilampirkan.', array('foto' => 'Foto '.strtolower($def['judul']).' wajib dilampirkan.'));
		$note = trim((string) $input['catatan']);
		$this->db->replace('tl_visit_sections', array('visit_id' => (int) $visit_id, 'bagian' => $bagian, 'jawaban' => json_encode($answers, JSON_UNESCAPED_UNICODE),
			'catatan' => $note !== '' ? mb_substr($note, 0, 500) : NULL, 'foto' => $foto, 'disimpan_pada' => date('Y-m-d H:i:s')));
		return $input['foto'] && $old ? $old['foto'] : NULL;
	}

	protected function _answers(array $def, array $input)
	{
		$method = array('rating' => '_rating_answers', 'kompetitor' => '_competitor_answers', 'kesimpulan' => '_conclusion_answers')[$def['tipe']];
		list($answers, $errors) = $this->$method($def, $input);
		if ($errors) throw new Domain_exception(reset($errors), $errors);
		return $answers;
	}

	/** @return array array(jawaban, galat per field) */
	protected function _rating_answers(array $def, array $input)
	{
		$answers = $errors = array();
		foreach ($def['butir'] as $key => $label){
			$v = isset($input[$key]) ? (string) $input[$key] : '';
			if (in_array($v, self::RATING, TRUE)) $answers[$key] = $v;
			else $errors['jawaban['.$key.']'] = 'Beri penilaian: '.$label;
		}
		return array($answers, $errors);
	}

	protected function _competitor_answers(array $def, array $input)
	{
		$answers = $errors = array();
		foreach ($def['butir'] as $key => $label){
			$v   = isset($input[$key]) ? (string) $input[$key] : '';
			$ket = isset($input[$key.'_ket']) ? mb_substr(trim((string) $input[$key.'_ket']), 0, 255) : '';
			if ( ! in_array($v, self::YESNO, TRUE)) $errors['jawaban['.$key.']'] = 'Pilih Ya / Tidak: '.$label;
			elseif ($v === 'Ya' && mb_strlen($ket) < 3) $errors['jawaban['.$key.'_ket]'] = 'Tulis keterangannya (minimal 3 karakter).';
			$answers += array($key => $v, $key.'_ket' => $v === 'Ya' ? $ket : '');
		}
		return array($answers + array('harga' => isset($input['harga']) ? mb_substr(trim((string) $input['harga']), 0, 255) : ''), $errors);
	}

	protected function _conclusion_answers(array $def, array $input)
	{
		$get = function ($k, $max) use ($input) { return isset($input[$k]) ? mb_substr(trim((string) $input[$k]), 0, $max) : ''; };
		$a   = array('nilai' => $get('nilai', 10), 'catatan_ba' => $get('catatan_ba', 500), 'tindak_lanjut' => $get('tindak_lanjut', 255), 'tenggat' => $get('tenggat', 10));
		$errors = array();
		if ( ! in_array($a['nilai'], self::NILAI, TRUE)) $errors['jawaban[nilai]'] = 'Pilih nilai keseluruhan kunjungan.';
		if (mb_strlen($a['catatan_ba']) < 5) $errors['jawaban[catatan_ba]'] = 'Tulis catatan untuk BA (minimal 5 karakter).';
		if ($a['tenggat'] !== '' && ! $this->_valid_deadline($a['tenggat'])) $errors['jawaban[tenggat]'] = 'Tenggat harus tanggal hari ini atau sesudahnya.';
		return array($a, $errors);
	}

	protected function _valid_deadline($date)
	{
		$d = DateTime::createFromFormat('!Y-m-d', $date);
		return $d && $d->format('Y-m-d') === $date && $date >= date('Y-m-d');
	}

	/** Skor 0–100: butir "Sesuai" dibanding butir yang berlaku (Tidak berlaku tidak dihitung); NULL bila tidak ada */
	public static function score(array $sections)
	{
		$yes = $all = 0;
		foreach ($sections as $key => $s){
			if (self::SECTIONS[$key]['tipe'] !== 'rating') continue;
			foreach ($s['jawaban'] as $v){ $yes += $v === 'Sesuai'; $all += $v !== 'Tidak berlaku'; }
		}
		return $all ? (int) round($yes / $all * 100) : NULL;
	}

	/** Judul bagian wajib yang belum disimpan */
	public static function missing(array $sections)
	{
		$need = array_filter(self::SECTIONS, function ($s) { return $s['wajib']; });
		return array_values(array_column(array_diff_key($need, $sections), 'judul'));
	}
}
