<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'models/Skin_analysis_model.php';

/**
 * Saran produk dari hasil cek kulit Primaderma Center (migrasi 092, Pengaturan → Aturan): "hasil metrik LineVu berstatus X →
 * sarankan produk Master". Dicocokkan dengan cek kulit LineVu TERAKHIR pelanggan di toko PDC; tampil di profil & modal follow up,
 * dan mengisi {ringkasan_kulit}. Produk Master yang dinonaktifkan tidak disarankan (aturannya tetap tersimpan).
 */
class Pdc_skin_suggestion_model extends MY_Model {

	const TABLE = 'pdc_skin_suggestions';
	/** Cek kulit terakhir (tanggal, lalu id) per pelanggan di toko PDC; %s = daftar id pelanggan */
	const LAST_SQL = "SELECT a.id, a.customer_id, a.tanggal_pemeriksaan FROM skin_analyses a
		JOIN stores st ON st.id = a.store_id AND st.unit = 'pdc' WHERE a.customer_id IN (%s)
		AND NOT EXISTS (SELECT 1 FROM skin_analyses b JOIN stores sb ON sb.id = b.store_id AND sb.unit = 'pdc'
			WHERE b.customer_id = a.customer_id AND (b.tanggal_pemeriksaan > a.tanggal_pemeriksaan
			OR (b.tanggal_pemeriksaan = a.tanggal_pemeriksaan AND b.id > a.id)))";

	/** @return array metrik => status => array[] id, produk_id, nama_produk, status_aktif (urut nama produk) */
	public function grouped()
	{
		$rows = $this->db->select('s.id, s.metrik, s.status, s.produk_id, p.nama_produk, p.status_aktif')->from(self::TABLE.' s')
			->join('products p', 'p.id = s.produk_id')->order_by('p.nama_produk')->get()->result_array();
		$out = array();
		foreach ($rows as $r) $out[$r['metrik']][$r['status']][] = $r;
		return $out;
	}

	/** @param array $s metrik, status, produk_id (sudah divalidasi pemanggil) */
	public function add(array $s, $user_id)
	{
		$row = $s + array('dibuat_oleh' => (int) $user_id ?: NULL, 'dibuat_pada' => date('Y-m-d H:i:s'));
		$this->_insert_ignore(self::TABLE, $row);
		if ($this->db->affected_rows() > 0) return;
		throw new Domain_exception('Produk ini sudah disarankan untuk hasil tersebut.', array(), array(), 409);
	}

	public function delete($id)
	{
		$this->db->delete(self::TABLE, array('id' => (int) $id));
		return $this->db->affected_rows() > 0;
	}

	/**
	 * Cek kulit LineVu terakhir di toko PDC tiap pelanggan + saran produk yang cocok dengan hasilnya (dua query untuk satu halaman).
	 * @return array customer_id => tanggal + summarize(); pelanggan tanpa cek kulit di PDC tidak ada di hasil
	 */
	public function for_customers(array $ids)
	{
		$ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
		if ( ! $ids) return array();
		$last    = $this->db->query(sprintf(self::LAST_SQL, implode(',', $ids)))->result_array();
		$matches = $this->_matches(array_column($last, 'id'));
		$out = array();
		foreach ($last as $a) {
			$rows = isset($matches[$a['id']]) ? $matches[$a['id']] : array();
			$out[(int) $a['customer_id']] = array('tanggal' => $a['tanggal_pemeriksaan']) + self::summarize($rows);
		}
		return $out;
	}

	/** @return array|NULL satu pelanggan (lihat for_customers) */
	public function for_customer($id)
	{
		$all = $this->for_customers(array($id));
		return isset($all[(int) $id]) ? $all[(int) $id] : NULL;
	}

	/** @return array analysis_id => array[] metrik, status, nama_produk — hasil yang punya saran produk aktif */
	protected function _matches(array $analysis_ids)
	{
		if ( ! $analysis_ids) return array();
		$this->db->select('r.analysis_id, r.metrik, r.status, p.nama_produk')->from('skin_analysis_results r')
			->join(self::TABLE.' s', 's.metrik = r.metrik AND s.status = r.status')
			->join('products p', 'p.id = s.produk_id AND p.status_aktif = 1');
		$out = array();
		foreach ($this->_where_ids('r.analysis_id', $analysis_ids)->order_by('p.nama_produk')->get()->result_array() as $r) {
			$out[$r['analysis_id']][] = $r;
		}
		return $out;
	}

	/**
	 * @param array[] $rows metrik, status, nama_produk — hasil satu cek kulit yang punya saran
	 * @return array hasil (urut METRICS: metrik, label, status, produk[]), produk (unik, nama ringkas), ringkasan ("pori-pori dan
	 *               sebum berminyak"; '' = tidak ada saran → {ringkasan_kulit} dibiarkan agar BA melihatnya)
	 */
	public static function summarize(array $rows)
	{
		$by = array();
		foreach ($rows as $r) $by[$r['metrik']][] = $r;
		$hasil = array();
		foreach (array_intersect_key(Skin_analysis_model::METRICS, $by) as $key => $def) {
			$hasil[] = array('metrik' => $key, 'label' => $def['label'], 'status' => $by[$key][0]['status'],
				'produk' => array_values(array_unique(array_map('nama_ringkas', array_column($by[$key], 'nama_produk')))));
		}
		$produk = $hasil ? array_values(array_unique(array_merge(...array_column($hasil, 'produk')))) : array();
		return array('hasil' => $hasil, 'produk' => $produk, 'ringkasan' => self::phrase($hasil));
	}

	/** "pori-pori, kilau kulit dan sebum berminyak" — label tanpa keterangan dalam kurung; sebum memakai statusnya */
	public static function phrase(array $hasil)
	{
		$parts = array_map(function ($h) {
			if (Skin_analysis_model::METRICS[$h['metrik']]['skala'] === 'sebum') return 'sebum '.mb_strtolower($h['status']);
			return mb_strtolower(preg_replace('/\s*\(.*\)$/', '', $h['label']));
		}, $hasil);
		$last = array_pop($parts);
		return $parts ? implode(', ', $parts).' dan '.$last : (string) $last;
	}
}
