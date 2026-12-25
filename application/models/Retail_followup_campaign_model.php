<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Wa_message.php';
require_once APPPATH.'models/Retail_followup_model.php';

/**
 * Follow up WhatsApp Retail dari hasil filter Analitik (/analitik/follow-up/buat, tahap F — migrasi 109, keputusan 25 Des 2026 §6.4,
 * docs/keputusan/2026-12-25-analitik-retail-lanjutan.md). Customer hasil pencarian "Ajak kembali" (Retail_customer_analytics_model::
 * finder) dibuatkan satu follow up "direncanakan" masing-masing (sumber 'analitik'):
 * - milik BA yang mencatat LogBook Retail TERAKHIR customer itu; BA nonaktif → penggantinya di toko itu
 *   (Retail_followup_handover_model::successor, aturan follow up 2B); tanpa BA aktif → dilewati;
 * - logbook_id = LogBook terakhir itu (konteks {toko} & {tanggal_kunjungan}); produk = produk yang disaring, atau produk LogBook itu;
 * - template = template bersama yang aktif; pesan NULL = dirangkai saat dibuka BA ({nama_ba} = BA itu).
 * Dilewati: meminta tidak dihubungi, nomor WhatsApp tidak sah, tanpa BA aktif, (bawaan) masih punya follow up Retail terbuka.
 * Paling banyak MAX sekali buat, semua dalam satu transaksi.
 *
 * @property Retail_followup_handover_model $retail_followup_handover_model
 */
class Retail_followup_campaign_model extends MY_Model {

	const MAX     = 300;
	const SAMPLES = 3;
	const SOURCE  = 'analitik';
	const SKIPS   = array('jangan' => 'Meminta tidak dihubungi', 'nomor' => 'Nomor WhatsApp tidak sah',
		'tanpa_ba' => 'Tanpa BA aktif yang melayani', 'terbuka' => 'Masih punya follow up terbuka');

	public function __construct()
	{
		parent::__construct();
		$this->load->model('retail_followup_handover_model');
	}

	/**
	 * @param array $rows finder(); $skip_open TRUE = customer dengan follow up Retail terbuka dilewati
	 * @return array targets (baris + ba_id pemilik, store_id, logbook_id, toko, tanggal_kunjungan), total, skipped (alasan => jumlah)
	 */
	public function plan(array $rows, $skip_open)
	{
		$ids  = array_map('intval', array_column($rows, 'id'));
		$last = $this->last_visits($ids);
		$open = $skip_open ? $this->_open($ids) : array();
		$out  = array('targets' => array(), 'total' => count($rows), 'skipped' => array_fill_keys(array_keys(self::SKIPS), 0));
		foreach ($rows as $r) {
			$v     = $last[(int) $r['id']] ?? NULL;
			$owner = $v ? $this->retail_followup_handover_model->successor($v['ba_id'], $v['store_id']) : NULL;
			$why   = self::skip_reason($r, $owner, isset($open[(int) $r['id']]));
			if ($why) $out['skipped'][$why]++;
			else $out['targets'][] = $r + array('ba_id' => $owner, 'store_id' => (int) $v['store_id'], 'logbook_id' => (int) $v['id'],
				'toko' => $v['toko'], 'tanggal_kunjungan' => $v['tanggal']);
		}
		return $out;
	}

	/** @param int|NULL $owner BA pemilik (successor) @return string|NULL kunci SKIPS, NULL = dibuatkan follow up */
	public static function skip_reason(array $r, $owner, $has_open)
	{
		if ($r['jangan_hubungi_pada']) return 'jangan';
		if ( ! Wa_message::number($r['no_hp'])) return 'nomor';
		if ( ! $owner) return 'tanpa_ba';
		return $has_open ? 'terbuka' : NULL;
	}

	/** @return array<int, array> customer_id => LogBook Retail terakhir: id, ba_id, store_id, toko, tanggal */
	public function last_visits(array $ids)
	{
		$out = array();
		foreach (array_chunk(array_unique($ids), 500) as $chunk) {
			$rows = $this->db->select('l.id, l.customer_id, v.ba_id, v.store_id, s.nama_toko toko, v.tanggal')->from('logbooks l')
				->join('visits v', 'v.id = l.visit_id')->join('stores s', 's.id = v.store_id')->where('s.unit', self::UNIT_FIELD)
				->where_in('l.customer_id', $chunk)->order_by('l.customer_id, v.tanggal DESC, l.id DESC')->get()->result_array();
			foreach ($rows as $r) if ( ! isset($out[(int) $r['customer_id']])) $out[(int) $r['customer_id']] = $r;
		}
		return $out;
	}

	/** @return array<int, string> logbook_id => produk dibeli (atau sample bila tidak membeli), dipisah koma */
	public function products_of(array $logbook_ids)
	{
		$rows = array();
		foreach (array_chunk(array_unique(array_filter($logbook_ids)), 500) as $chunk) {
			$rows = array_merge($rows, $this->db->select('i.logbook_id, i.jenis_item, p.nama_produk')->from('logbook_items i')
				->join('products p', 'p.id = i.produk_id')->where_in('i.logbook_id', $chunk)
				->where_in('i.jenis_item', array('Purchase', 'Sample'))->order_by('i.id')->get()->result_array());
		}
		return self::product_texts($rows);
	}

	/** @param array $rows logbook_id, jenis_item, nama_produk @return array<int, string> logbook_id => nama produk (Purchase dulu) */
	public static function product_texts(array $rows)
	{
		$by = array();
		foreach ($rows as $r) $by[(int) $r['logbook_id']][$r['jenis_item']][] = $r['nama_produk'];
		return array_map(function ($kinds) {
			$names = array_unique($kinds['Purchase'] ?? $kinds['Sample']);
			return mb_substr(implode(', ', $names), 0, 150);
		}, $by);
	}

	/**
	 * Pratinjau pesan (template dirangkai seperti di kartu follow up; {nama_ba} = BA pemilik).
	 * @param string $product produk yang disaring ('' = produk LogBook terakhir)
	 * @return array[] customer_id, nama_customer, ba, pesan
	 */
	public function messages(array $targets, array $tpl, $product)
	{
		$items = $product === '' ? $this->products_of(array_column($targets, 'logbook_id')) : array();
		$names = $this->owner_names($targets);
		return array_map(function ($t) use ($tpl, $product, $items, $names) {
			$fu = $t + array('produk' => $product !== '' ? $product : ($items[$t['logbook_id']] ?? ''));
			$ba = $names[$t['ba_id']] ?? '';
			return array('customer_id' => (int) $t['id'], 'nama_customer' => $t['nama_customer'], 'ba' => $ba,
				'pesan' => Wa_message::sign(Wa_message::render($tpl['isi'], Retail_followup_model::vars($fu)), $ba));
		}, $targets);
	}

	/** @return array<int, string> id BA pemilik => nama */
	public function owner_names(array $targets)
	{
		$ids = array_values(array_unique(array_map('intval', array_column($targets, 'ba_id'))));
		if ( ! $ids) return array();
		$rows = $this->db->select('id, nama_lengkap')->where_in('id', $ids)->get('users')->result_array();
		return array_column($rows, 'nama_lengkap', 'id');
	}

	/**
	 * Semua follow up dalam satu transaksi. @param array $o template_id, tanggal (rencana), produk (yang disaring, '' = LogBook)
	 * @return int jumlah follow up dibuat
	 */
	public function create(array $targets, array $o, $user_id)
	{
		$items = $o['produk'] === '' ? $this->products_of(array_column($targets, 'logbook_id')) : array();
		return $this->_transaction(function () use ($targets, $o, $user_id, $items) {
			$now = date('Y-m-d H:i:s');
			foreach ($targets as $t) {
				$this->_insert($t, $o, $o['produk'] !== '' ? $o['produk'] : ($items[$t['logbook_id']] ?? ''), $user_id, $now);
			}
			return count($targets);
		}, 'Gagal membuat follow up.');
	}

	protected function _insert(array $t, array $o, $product, $user_id, $now)
	{
		$this->db->insert('retail_followups', array('customer_id' => (int) $t['id'], 'ba_id' => (int) $t['ba_id'], 'sumber' => self::SOURCE,
			'store_id' => (int) $t['store_id'] ?: NULL, 'logbook_id' => (int) $t['logbook_id'] ?: NULL,
			'template_id' => (int) $o['template_id'],
			'produk' => mb_substr($product, 0, 150) ?: NULL, 'tanggal_rencana' => $o['tanggal'], 'status' => 'direncanakan',
			'dibuat_oleh' => (int) $user_id, 'dibuat_pada' => $now, 'diubah_pada' => $now));
		$this->db->insert('retail_followup_log', array('followup_id' => (int) $this->db->insert_id(), 'status' => 'direncanakan',
			'oleh' => (int) $user_id, 'pada' => $now));
	}

	/** @return array<int, true> customer_id yang masih punya follow up Retail terbuka */
	protected function _open(array $ids)
	{
		if ( ! $ids) return array();
		$rows = $this->db->distinct()->select('customer_id')->where_in('customer_id', $ids)->where_in('status', Retail_followup_model::OPEN)
			->get('retail_followups')->result_array();
		return array_fill_keys(array_map('intval', array_column($rows, 'customer_id')), TRUE);
	}
}
