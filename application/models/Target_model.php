<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Target KPI bulanan per toko atau per BA, dan realisasinya dari kunjungan + LogBook.
 * Metrik kosong (NULL) = tidak bertarget.
 */
class Target_model extends MY_Model {

	const METRICS = array(
		'kunjungan' => array('label' => 'Kunjungan',         'unit' => 'kunjungan', 'decimal' => FALSE, 'max' => 100000),
		'logbook'   => array('label' => 'Customer dilayani', 'unit' => 'customer',  'decimal' => FALSE, 'max' => 1000000),
		'terjual'   => array('label' => 'Unit terjual',      'unit' => 'unit',      'decimal' => FALSE, 'max' => 1000000),
		'penjualan' => array('label' => 'Nilai penjualan',   'unit' => 'Rp',        'decimal' => FALSE, 'max' => 100000000000, 'currency' => TRUE),
		'konversi'  => array('label' => 'Konversi beli',     'unit' => '%',         'decimal' => TRUE,  'max' => 100),
	);

	/**
	 * Sasaran target: kolom di kpi_targets, kolom kunjungan untuk realisasi, filter wilayah (MY_Model),
	 * sumber daftar entitas, dan label untuk pesan.
	 */
	const SUBJECTS = array(
		'toko' => array('column' => 'store_id', 'visit_column' => 'v.store_id', 'scope' => 'where_store', 'entities' => '_store_entities', 'label' => 'toko'),
		'ba'   => array('column' => 'ba_id',    'visit_column' => 'v.ba_id',    'scope' => 'where_ba',    'entities' => '_ba_entities',    'label' => 'BA'),
	);

	/* ------------------------------------------------------------------
	 * Periode
	 * ------------------------------------------------------------------ */

	/** "2026-10" → "2026-10-01"; NULL bila tidak valid */
	public static function periode_date($ym)
	{
		return preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', (string) $ym) ? $ym.'-01' : NULL;
	}

	/** Kemajuan waktu dalam periode: hari berjalan, jumlah hari, persen, apakah bulan ini */
	public static function progress($periode)
	{
		$days       = (int) date('t', strtotime($periode));
		$this_month = date('Y-m-01');
		$elapsed    = $periode < $this_month ? $days : ($periode > $this_month ? 0 : (int) date('j'));
		return array('elapsed' => $elapsed, 'days' => $days, 'pct' => $days ? round($elapsed / $days * 100) : 0, 'current' => $periode === $this_month);
	}

	/** Satu periode bulanan lengkap: periode (Y-m-01), dari, sampai (akhir bulan), progress */
	public static function period($periode)
	{
		return array('periode' => $periode, 'dari' => $periode, 'sampai' => date('Y-m-t', strtotime($periode)), 'progress' => self::progress($periode));
	}

	public static function previous_month($periode)
	{
		return date('Y-m-01', strtotime($periode.' -1 month'));
	}

	/* ------------------------------------------------------------------
	 * Entitas & ringkasan
	 * ------------------------------------------------------------------ */

	/** @return array id => array(id, nama, sub, kota_id) — toko aktif atau BA aktif di wilayah pengguna */
	public function entities($type, $kota = 0)
	{
		return $this->{$this->_subject($type)['entities']}($kota ?: NULL);
	}

	protected function _store_entities($kota)
	{
		$this->load->model('master_model');
		return array_map(function ($s) {
			return array('id' => $s['id'], 'nama' => $s['nama_toko'], 'sub' => $s['nama_retailer'].' · '.$s['nama_kota'], 'kota_id' => $s['kota_id']);
		}, $this->master_model->stores(TRUE, $kota));
	}

	protected function _ba_entities($kota)
	{
		$this->load->model('user_model');
		return array_map(function ($u) {
			return array('id' => $u['id'], 'nama' => $u['nama_lengkap'], 'sub' => $u['kota'] ?: '-', 'kota_id' => $u['kota_id']);
		}, $this->user_model->bas(TRUE, $kota));
	}

	/** Berapa entitas punya target, dan per metrik: berapa bertarget & berapa tercapai */
	public function summary(array $entities, array $targets, array $real)
	{
		$with_target = array_intersect_key($targets, $entities);
		$metrics     = array();
		foreach (array_keys(self::METRICS) as $metric)
		{
			$metrics[$metric] = $this->_metric_summary($metric, $with_target, $real);
		}
		return array('punya' => count($with_target), 'total' => count($entities), 'metrics' => $metrics);
	}

	protected function _metric_summary($metric, array $targets, array $real)
	{
		$summary = array('target' => 0, 'tercapai' => 0);
		foreach ($targets as $id => $target)
		{
			if ($target[$metric] === NULL) continue;
			$summary['target']++;
			if ((isset($real[$id]) ? $real[$id][$metric] : 0) >= $target[$metric]) $summary['tercapai']++;
		}
		return $summary;
	}

	/** Target & realisasi bulan ini untuk dashboard BA */
	public function ba_progress($ba_id)
	{
		$periode = date('Y-m-01');
		$real    = $this->realization($periode, 'ba', array($ba_id));
		return array(
			'periode' => $periode,
			'target'  => $this->for_ba($ba_id, $periode),
			'real'    => isset($real[$ba_id]) ? $real[$ba_id] : array_fill_keys(array_keys(self::METRICS), 0),
			'elapsed' => (int) date('j'),
			'days_in' => (int) date('t'),
		);
	}

	/* ------------------------------------------------------------------
	 * Target & realisasi
	 * ------------------------------------------------------------------ */

	/** @return array entity_id => baris target (metrik bertipe angka, NULL = tanpa target) */
	public function for_period($periode, $type)
	{
		$subject = $this->_subject($type);
		$this->db->select('t.*, u.nama_lengkap AS diperbarui_nama')->from('kpi_targets t')->join('users u', 'u.id = t.diperbarui_oleh')
			->where('t.periode', $periode)->where('t.'.$subject['column'].' IS NOT NULL', NULL, FALSE);
		$this->{$subject['scope']}('t.'.$subject['column']);
		$targets = array();
		foreach ($this->db->get()->result_array() as $row)
		{
			$targets[(int) $row[$subject['column']]] = $this->_cast_target($row);
		}
		return $targets;
	}

	protected function _cast_target(array $row)
	{
		foreach (array_keys(self::METRICS) as $metric)
		{
			$row[$metric] = $row[$metric] === NULL ? NULL : ($metric === 'konversi' ? (float) $row[$metric] : (int) $row[$metric]);
		}
		return $row;
	}

	public function for_ba($ba_id, $periode)
	{
		$targets = $this->for_period($periode, 'ba');
		return isset($targets[(int) $ba_id]) ? $targets[(int) $ba_id] : NULL;
	}

	/** @return array entity_id => array(kunjungan, logbook, terjual, penjualan, konversi) */
	public function realization($periode, $type, $ids = NULL)
	{
		$subject = $this->_subject($type);
		$column  = $subject['visit_column'];
		$this->_realization_query($column, $periode);
		$this->{$subject['scope']}($column);
		if ($ids) $this->db->where_in($column, array_map('intval', (array) $ids));
		$real = array();
		foreach ($this->db->get()->result_array() as $row) $real[(int) $row['k']] = $this->_realization_row($row);
		return $real;
	}

	/** Kunjungan + LogBook + item sebulan, dikelompokkan per $column (BA / toko / kota) */
	protected function _realization_query($column, $periode)
	{
		$this->db->select($column.' AS k, COUNT(DISTINCT v.id) AS kunjungan, COUNT(DISTINCT l.id) AS logbook, '.self::SQL_SOLD_UNITS.' AS terjual, '
				.self::SQL_SALES_VALUE.' AS penjualan, '.self::SQL_BUYING_LOGBOOKS.' AS beli', FALSE)
			->from('visits v')->join('logbooks l', 'l.visit_id = v.id', 'left')->join('logbook_items li', 'li.logbook_id = l.id', 'left')->join('products p', 'p.id = li.produk_id', 'left')
			->where('v.tanggal >=', $periode)->where('v.tanggal <=', date('Y-m-t', strtotime($periode)))->group_by($column);
	}

	protected function _realization_row(array $row)
	{
		return array('kunjungan' => (int) $row['kunjungan'], 'logbook' => (int) $row['logbook'], 'terjual' => (int) $row['terjual'], 'penjualan' => (float) $row['penjualan'],
			'konversi' => $row['logbook'] ? round($row['beli'] / $row['logbook'] * 100, 1) : 0.0);
	}

	/** Jumlah entitas yang punya target pada periode (wilayah pengguna) */
	public function count_in($periode, $type)
	{
		$subject = $this->_subject($type);
		$this->{$subject['scope']}($subject['column']);
		return $this->db->where('periode', $periode)->where($subject['column'].' IS NOT NULL', NULL, FALSE)->count_all_results('kpi_targets');
	}

	/* ------------------------------------------------------------------
	 * Simpan
	 * ------------------------------------------------------------------ */

	/**
	 * Simpan isian tabel target sekaligus. Baris yang semua metriknya kosong menghapus target entitas itu.
	 *
	 * @param array $batch periode (Y-m-01 atau NULL bila tidak valid), type (toko|ba), rows (entity_id => array(metrik => isian))
	 * @return array array(saved, deleted)
	 */
	public function save_bulk(array $batch, $user_id)
	{
		$this->_ensure_batch($batch);
		$clean  = $this->_clean_rows($batch['rows'], $batch['type']);
		$column = $this->_subject($batch['type'])['column'];
		return $this->_transaction(function () use ($batch, $clean, $column, $user_id) {
			$result = array('saved' => 0, 'deleted' => 0);
			foreach ($clean as $id => $values)
			{
				$outcome = $this->_store_target(array('periode' => $batch['periode'], $column => $id), $values, $user_id);
				if ($outcome) $result[$outcome]++;
			}
			return $result;
		}, 'Gagal menyimpan target.');
	}

	/** Hanya entitas di wilayah pengguna; isian per metrik diperiksa format & batasnya */
	protected function _ensure_batch(array $batch)
	{
		if ( ! $batch['periode']) throw new Domain_exception('Periode tidak valid.');
		if ( ! is_array($batch['rows']) || ! $batch['rows']) throw new Domain_exception('Tidak ada perubahan untuk disimpan.');
	}

	protected function _clean_rows(array $rows, $type)
	{
		$valid = array_flip(array_keys($this->entities($type)));
		$clean = array();
		foreach ($rows as $id => $values)
		{
			if ( ! isset($valid[(int) $id]) || ! is_array($values))
			{
				throw new Domain_exception('Data '.$this->_subject($type)['label'].' tidak valid. Muat ulang halaman lalu coba lagi.');
			}
			$clean[(int) $id] = $this->_clean_values($values);
		}
		return $clean;
	}

	protected function _clean_values(array $values)
	{
		$clean = array();
		foreach (self::METRICS as $metric => $def)
		{
			$clean[$metric] = $this->_clean_value($def, isset($values[$metric]) ? $values[$metric] : '');
		}
		return $clean;
	}

	/** Isian kosong = NULL (tanpa target). Rupiah boleh bertitik/berawalan "Rp", desimal boleh berkoma. */
	protected function _clean_value(array $def, $raw)
	{
		$value = trim((string) $raw);
		$value = ! empty($def['currency']) ? preg_replace('/^Rp|[\s.]/i', '', $value) : str_replace(',', '.', $value);
		if ($value === '') return NULL;
		$format_ok = $def['decimal'] ? (bool) preg_match('/^\d+(\.\d{1,2})?$/', $value) : ctype_digit($value);
		if ( ! $format_ok || (float) $value > $def['max'])
		{
			throw new Domain_exception($def['label'].' harus angka 0–'.number_format($def['max'], 0, ',', '.').($def['decimal'] ? '' : ' (bilangan bulat)').'.');
		}
		return $def['decimal'] ? round((float) $value, 2) : ( ! empty($def['currency']) ? (float) $value : (int) $value);
	}

	/**
	 * @param array $key periode + kolom entitas
	 * @return string|NULL saved | deleted | NULL (tidak berubah)
	 */
	protected function _store_target(array $key, array $values, $user_id)
	{
		$existing = $this->db->select(implode(',', array_keys(self::METRICS)))->where($key)->get('kpi_targets')->row_array();
		if ( ! array_filter($values, function ($v) { return $v !== NULL; })) return $existing ? $this->_delete_target($key) : NULL;
		if ($existing && ! $this->_has_changed($existing, $values)) return NULL;
		$data = $values + array('diperbarui_oleh' => (int) $user_id, 'diperbarui_pada' => date('Y-m-d H:i:s'));
		if ($existing) $this->db->where($key)->update('kpi_targets', $data);
		else $this->db->insert('kpi_targets', $data + $key);
		return 'saved';
	}

	protected function _delete_target(array $key)
	{
		$this->db->where($key)->delete('kpi_targets');
		return 'deleted';
	}

	protected function _has_changed(array $old, array $values)
	{
		foreach ($values as $metric => $value)
		{
			if (($old[$metric] === NULL) !== ($value === NULL) || ($value !== NULL && (float) $old[$metric] != (float) $value)) return TRUE;
		}
		return FALSE;
	}

	/**
	 * Salin target bulan lalu ke $periode untuk entitas yang belum punya target (wilayah pengguna).
	 *
	 * @return int jumlah target yang disalin
	 */
	public function copy_previous($periode, $type, $user_id)
	{
		$rows = $this->_copyable_rows(self::previous_month($periode), $periode, $type);
		if ( ! $rows) return 0;
		$stamp = array('periode' => $periode, 'diperbarui_oleh' => (int) $user_id, 'diperbarui_pada' => date('Y-m-d H:i:s'));
		$this->db->insert_batch('kpi_targets', array_map(function ($row) use ($stamp) { return $row + $stamp; }, $rows));
		return count($rows);
	}

	/** Target bulan $from yang entitasnya belum punya target di bulan $to */
	protected function _copyable_rows($from, $to, $type)
	{
		$subject = $this->_subject($type);
		$column  = 's.'.$subject['column'];
		$this->db->select($column.', s.kunjungan, s.logbook, s.terjual, s.penjualan, s.konversi')->from('kpi_targets s')
			->where('s.periode', $from)->where($column.' IS NOT NULL', NULL, FALSE)
			->where('NOT EXISTS (SELECT 1 FROM kpi_targets t WHERE t.periode = '.$this->db->escape($to).' AND t.'.$subject['column'].' = '.$column.')', NULL, FALSE);
		$this->{$subject['scope']}($column);
		return $this->db->get()->result_array();
	}

	/** Selain "toko" dianggap "ba" */
	protected function _subject($type)
	{
		return self::SUBJECTS[$type === 'toko' ? 'toko' : 'ba'];
	}
}
