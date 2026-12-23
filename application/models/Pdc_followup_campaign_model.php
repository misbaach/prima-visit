<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Wa_message.php';
require_once APPPATH.'models/Pdc_followup_auto_model.php';
require_once APPPATH.'models/Pdc_followup_model.php';

/**
 * Follow up WhatsApp dari hasil filter Analitik Primaderma Center (Analitik tahap C, migrasi 099, keputusan 23 Des 2026 —
 * docs/keputusan/2026-12-23-analitik-pdc.md). Pelanggan bernomor dari transaksi yang tersaring (Pdc_order_analytics_model::customers)
 * dibuatkan satu follow up "direncanakan" masing-masing (sumber 'analitik'), pesan dari satu template:
 * {nama}; {produk} = barang di transaksi cocok terbaru (atau barang yang disaring); {tanggal_belanja} = tanggalnya; {cara_pakai}
 * dari Pengaturan → Produk; {tanggal_cek} & {ringkasan_kulit} dari cek kulit terakhir; {nama_ba} diisi saat WhatsApp dibuka.
 * Dilewati: "jangan dihubungi", nomor WhatsApp tidak sah, dan (bawaan) pelanggan yang masih punya follow up terbuka.
 * Belum setuju WA tetap dibuat (aturan follow up PDC: hanya peringatan). Paling banyak MAX follow up sekali buat.
 * Migrasi 100: setiap pembuatan = satu kampanye (pdc_campaigns) — hasilnya di tab Kampanye (Pdc_campaign_report_model).
 *
 * @property Pdc_order_analytics_model  $pdc_order_analytics_model
 * @property Pdc_item_analytics_model   $pdc_item_analytics_model
 * @property Pdc_sales_model            $pdc_sales_model
 * @property Pdc_skin_suggestion_model  $pdc_skin_suggestion_model
 */
class Pdc_followup_campaign_model extends MY_Model {

	const MAX     = 300;
	const SAMPLES = 3;
	const SOURCE  = 'analitik';
	const NAME_MAX = 120;
	/** alasan dilewati => label */
	const SKIPS   = array('jangan' => 'Meminta tidak dihubungi', 'nomor' => 'Nomor WhatsApp tidak sah',
		'terbuka' => 'Masih punya follow up terbuka');

	public function __construct()
	{
		parent::__construct();
		$this->load->model(array('pdc_order_analytics_model', 'pdc_item_analytics_model', 'pdc_sales_model', 'pdc_skin_suggestion_model'));
	}

	/**
	 * @param bool $skip_open TRUE = pelanggan dengan follow up terbuka (direncanakan / terkirim / dibalas) dilewati
	 * @return array targets (baris customers()), total (pelanggan cocok), skipped (alasan => jumlah), belum_setuju
	 */
	public function plan($dari, $sampai, array $f, $skip_open)
	{
		$rows = $this->pdc_order_analytics_model->customers($dari, $sampai, $f, 0, NULL);
		$open = $skip_open ? $this->_open(array_column($rows, 'id')) : array();
		$out  = array('targets' => array(), 'total' => count($rows), 'skipped' => array_fill_keys(array_keys(self::SKIPS), 0),
			'belum_setuju' => 0);
		foreach ($rows as $r){
			$why = self::skip_reason($r, isset($open[$r['id']]));
			if ($why){
				$out['skipped'][$why]++;
				continue;
			}
			$out['belum_setuju'] += $r['wa_setuju_pada'] ? 0 : 1;
			$out['targets'][] = $r;
		}
		return $out;
	}

	/** @return string|NULL kunci SKIPS, NULL = dibuatkan follow up */
	public static function skip_reason(array $r, $has_open)
	{
		if ($r['jangan_hubungi_pada']) return 'jangan';
		if ( ! Wa_message::number($r['no_hp'])) return 'nomor';
		return $has_open ? 'terbuka' : NULL;
	}

	/**
	 * Pesan per pelanggan dari template ({nama_ba} dibiarkan — diisi saat WhatsApp dibuka).
	 * @param string $barang kunci barang yang disaring ('' = barang transaksi cocok terbaru)
	 * @return array[] customer_id, nama_customer, produk, pesan — urut sama dengan $targets
	 */
	public function messages(array $targets, array $tpl, $barang)
	{
		$items = $this->_items(array_column($targets, 'order_terakhir'));
		$fixed = $barang !== '' ? (string) $this->pdc_item_analytics_model->name_of($barang) : '';
		$codes = array($barang);
		foreach ($items as $list) foreach ($list as $i) $codes[] = $i['kode_barang'];
		$usage = $this->_usage($codes);
		$skin  = $this->pdc_skin_suggestion_model->for_customers(array_column($targets, 'id'));
		return array_map(function ($t) use ($items, $fixed, $usage, $skin, $tpl, $barang) {
			$mine = isset($items[$t['order_terakhir']]) ? $items[$t['order_terakhir']] : array();
			$vars = self::vars($t, $mine, array('fixed' => $fixed, 'usage' => $usage,
				'skin' => isset($skin[$t['id']]) ? $skin[$t['id']] : NULL,
				'codes' => $barang !== '' ? array($barang) : array_column($mine, 'kode_barang')));
			return array('customer_id' => (int) $t['id'], 'nama_customer' => $t['nama_customer'], 'produk' => $vars['produk'],
				'pesan' => mb_substr(Wa_message::render($tpl['isi'], $vars), 0, Wa_message::MAX_LENGTH));
		}, $targets);
	}

	/**
	 * @param array $items barang transaksi cocok terbaru (nama_barang, kode_barang)
	 * @param array $x fixed (nama barang yang disaring; '' = tidak), codes (kode barang untuk {cara_pakai}), usage (kode =>
	 *                 [nama_barang, cara_pakai]), skin (for_customers() satu pelanggan atau NULL)
	 * @return array variabel Wa_message (tanpa {nama_ba})
	 */
	public static function vars(array $t, array $items, array $x)
	{
		list($fixed, $skin) = array($x['fixed'], $x['skin']);
		$names = array_values(array_unique(array_filter(array_column($items, 'nama_barang'))));
		sort($names);
		$day   = function ($d) { return $d ? tanggal_indo(substr($d, 0, 10), 'short').' '.substr($d, 0, 4) : ''; };
		return array('nama' => Wa_message::panggilan($t['nama_customer']),
			'produk' => $fixed !== '' ? $fixed : Pdc_followup_auto_model::product_text($names), 'tanggal_belanja' => $day($t['terakhir']),
			'cara_pakai' => Pdc_followup_auto_model::usage_text(array_values(array_intersect_key($x['usage'], array_flip($x['codes'])))),
			'tanggal_cek' => $skin ? $day($skin['tanggal']) : '', 'ringkasan_kulit' => $skin ? (string) $skin['ringkasan'] : '');
	}

	/**
	 * Satu transaksi: kampanye (pdc_campaigns, migrasi 100) + semua follow up-nya, atau tidak sama sekali. Jejak "direncanakan" atas
	 * nama $user_id; pemilik (filter "Milik saya") = $o['pemilik'].
	 * @param array $messages messages(); $o template_id, tanggal (rencana, Y-m-d), pemilik (id akun), nama (kampanye), filter
	 *                  (label), tautan (query periode + filter), dari & sampai (periode Analitik)
	 * @return int id kampanye
	 */
	public function create(array $messages, array $o, $user_id)
	{
		return $this->_transaction(function () use ($messages, $o, $user_id) {
			$now = date('Y-m-d H:i:s');
			$this->db->insert('pdc_campaigns', array('nama' => mb_substr($o['nama'], 0, self::NAME_MAX),
				'filter' => mb_substr($o['filter'], 0, 500), 'tautan' => mb_substr($o['tautan'], 0, 1000), 'periode_dari' => $o['dari'],
				'periode_sampai' => $o['sampai'], 'template_id' => (int) $o['template_id'], 'tanggal_rencana' => $o['tanggal'],
				'pemilik' => (int) $o['pemilik'], 'jumlah' => count($messages), 'dibuat_oleh' => (int) $user_id, 'dibuat_pada' => $now));
			$campaign = (int) $this->db->insert_id();
			foreach ($messages as $m) $this->_insert($m, $o + array('kampanye_id' => $campaign), $user_id, $now);
			return $campaign;
		}, 'Gagal membuat follow up.');
	}

	/** Nama bawaan kampanye: label filter + rentang periode, mis. "Belanja ≥ Rp200.000 · 1–23 Des 2026" */
	public static function default_name(array $labels, $dari, $sampai)
	{
		$name = ($labels ? implode(', ', $labels) : 'Semua pembeli').' · '.rentang_tanggal($dari, $sampai);
		return mb_strlen($name) > self::NAME_MAX ? mb_substr($name, 0, self::NAME_MAX - 1).'…' : $name;
	}

	protected function _insert(array $m, array $o, $user_id, $now)
	{
		$this->db->insert('pdc_followups', array('customer_id' => $m['customer_id'], 'sumber' => self::SOURCE, 'kunci' => '',
			'kampanye_id' => $o['kampanye_id'], 'template_id' => (int) $o['template_id'],
			'produk' => mb_substr($m['produk'], 0, 150) ?: NULL, 'pesan' => $m['pesan'], 'tanggal_rencana' => $o['tanggal'],
			'status' => 'direncanakan', 'dibuat_oleh' => (int) $o['pemilik'], 'dibuat_pada' => $now, 'diubah_pada' => $now));
		$this->db->insert('pdc_followup_log', array('followup_id' => (int) $this->db->insert_id(), 'status' => 'direncanakan',
			'oleh' => (int) $user_id, 'pada' => $now));
	}

	/** @return array<int, true> customer_id yang masih punya follow up terbuka */
	protected function _open(array $ids)
	{
		if ( ! $ids) return array();
		$rows = $this->db->distinct()->select('customer_id')->where_in('customer_id', array_map('intval', $ids))
			->where_in('status', Pdc_followup_model::OPEN)->get('pdc_followups')->result_array();
		return array_fill_keys(array_map('intval', array_column($rows, 'customer_id')), TRUE);
	}

	/** @return array<int, array> barang per order (Pdc_sales_model::items_of, per 500 order) */
	protected function _items(array $ids)
	{
		$out = array();
		foreach (array_chunk(array_unique(array_filter($ids)), 500) as $chunk) $out += $this->pdc_sales_model->items_of($chunk);
		return $out;
	}

	/** @return array kode => [nama_barang, cara_pakai] barang yang cara pakainya diisi (Pengaturan → Produk) */
	protected function _usage(array $codes)
	{
		$codes = array_values(array_unique(array_filter($codes, 'strlen')));
		if ( ! $codes) return array();
		$rows = $this->db->select('kode_barang, nama_barang, cara_pakai')->where_in('kode_barang', $codes)
			->where("cara_pakai <> ''", NULL, FALSE)->order_by('nama_barang')->get('pdc_item_durations')->result_array();
		return array_map(function ($r) { return array('nama_barang' => $r['nama_barang'], 'cara_pakai' => $r['cara_pakai']); },
			array_column($rows, NULL, 'kode_barang'));
	}
}
