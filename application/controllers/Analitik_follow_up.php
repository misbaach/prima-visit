<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Sales_period.php';
require_once APPPATH.'libraries/Retail_area_filter.php';
require_once APPPATH.'libraries/Wa_message.php';

/**
 * Buat follow up WhatsApp Retail dari hasil pencarian "Ajak kembali" (/analitik/follow-up/buat, tahap F — migrasi 109, keputusan
 * 25 Des 2026 §6.4, docs/keputusan/2026-12-25-analitik-retail-lanjutan.md). Izin performa.view (Analitik) + followup.analitik.
 * Halaman = rencana (siapa dibuatkan & milik BA siapa, siapa dilewati & kenapa), pengaturan (template bersama, tanggal, customer
 * dengan follow up terbuka) & pratinjau; POST simpan menghitung ulang dari saringan yang sama lalu membuat semuanya sekaligus.
 *
 * @property Retail_customer_analytics_model $retail_customer_analytics_model
 * @property Retail_followup_campaign_model  $retail_followup_campaign_model
 * @property Retail_wa_template_model        $retail_wa_template_model
 * @property Master_model                    $master_model
 */
class Analitik_follow_up extends MY_Controller {

	const OPEN_MODES = array('' => 'Lewati (disarankan)', 'buat' => 'Tetap buatkan follow up baru');
	const LIST_MAX   = 50;

	public function __construct()
	{
		parent::__construct();
		$this->require_perm('performa.view');
		$this->require_perm('followup.analitik');
		$this->load->model(array('retail_customer_analytics_model', 'retail_followup_campaign_model', 'retail_wa_template_model',
			'master_model'));
	}

	public function index()
	{
		list($p, $f, $c, $o) = $this->_read($this->input->get() ?: array());
		$m    = $this->retail_followup_campaign_model;
		$plan = $this->_plan($p, $f, $c, $o);
		$tpl  = $this->_template($o['template_id']);
		$back = 'analitik/pelanggan?'.http_build_query(Sales_period::query($p) + Retail_area_filter::query($f)
			+ Retail_customer_filter::query($c)).'#an-cari';
		$this->render('analitik/follow_up_buat', array('period' => $p, 'f' => $f, 'c' => $c, 'o' => $o, 'plan' => $plan, 'back' => $back,
			'samples' => $tpl ? $m->messages(array_slice($plan['targets'], 0, Retail_followup_campaign_model::SAMPLES), $tpl,
				$this->_product($c)) : array(), 'owners' => $m->owner_names($plan['targets']), 'templates' => $this->_templates(),
			'chips' => Retail_customer_filter::chips($c, $this->_product($c))), array('title' => 'Buat follow up', 'active' => 'analitik',
				'breadcrumbs' => array('Analitik' => $back, 'Buat follow up' => NULL)));
	}

	/** POST periode & saringan (sama dengan halaman) + template_id, tanggal, terbuka */
	public function simpan()
	{
		$this->require_post();
		list($p, $f, $c, $o) = $this->_read($this->input->post() ?: array());
		$error = $this->_invalid($o);
		if ($error) return $this->json_error($error);
		$plan = $this->_plan($p, $f, $c, $o);
		$n    = count($plan['targets']);
		if ( ! $n) return $this->json_error('Tidak ada customer yang bisa dibuatkan follow up dengan saringan ini.');
		if ($n > Retail_followup_campaign_model::MAX) {
			return $this->json_error('Terlalu banyak: '.angka($n).' customer. Persempit saringan sampai paling banyak '
				.Retail_followup_campaign_model::MAX.' customer.');
		}
		$this->retail_followup_campaign_model->create($plan['targets'], $o + array('produk' => $this->_product($c)), $this->user['id']);
		$this->json_ok(angka($n).' follow up direncanakan — muncul di daftar Follow up BA masing-masing.',
			array('redirect' => site_url($this->can('followup.view_all') ? 'follow-up/pantau' : 'analitik/laporan/follow-up')));
	}

	/** @return array periode, saringan wilayah, saringan customer, pengaturan (template_id, tanggal, terbuka) */
	protected function _read(array $in)
	{
		$get  = function ($k) use ($in) { return isset($in[$k]) && is_scalar($in[$k]) ? trim((string) $in[$k]) : ''; };
		$tpls = $this->_templates();
		$o    = array('template_id' => $get('template_id') !== '' ? (int) $get('template_id') : self::default_template($tpls),
			'tanggal' => $get('tanggal') !== '' ? $get('tanggal') : date('Y-m-d'), 'terbuka' => $get('terbuka') === 'buat' ? 'buat' : '');
		return array(Sales_period::resolve($get('periode'), $get('dari'), $get('sampai'), date('Y-m-d')),
			Retail_area_filter::parse($in, array_values($this->master_model->stores())), Retail_customer_filter::parse($in), $o);
	}

	/**
	 * @param array $tpls template bersama aktif
	 * @return int template "Lama tidak datang" pertama, selain itu template pertama (0 = tidak ada)
	 */
	public static function default_template(array $tpls)
	{
		foreach ($tpls as $t) if ($t['jenis'] === 'lama') return (int) $t['id'];
		return $tpls ? (int) $tpls[0]['id'] : 0;
	}

	protected function _plan(array $p, array $f, array $c, array $o)
	{
		$rows = $this->retail_customer_analytics_model->finder($p['dari'], $p['sampai'], $f, $c, date('Y-m-d'));
		return $this->retail_followup_campaign_model->plan($rows, $o['terbuka'] === '');
	}

	/** @return string|NULL pesan galat pengaturan */
	protected function _invalid(array $o)
	{
		if ( ! $this->_template($o['template_id'])) return 'Pilih template pesan bersama yang aktif.';
		$d  = $o['tanggal'];
		$ok = preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && checkdate((int) substr($d, 5, 2), (int) substr($d, 8, 2), (int) substr($d, 0, 4));
		return $ok && $d >= date('Y-m-d') && $d <= date('Y-m-d', strtotime('+1 year')) ? NULL
			: 'Pilih tanggal dari hari ini sampai setahun ke depan.';
	}

	/** @return array template bersama yang aktif */
	protected function _templates()
	{
		return array_values(array_filter($this->retail_wa_template_model->shared(), function ($t) { return (int) $t['aktif'] === 1; }));
	}

	/** @return array|NULL template bersama aktif */
	protected function _template($id)
	{
		foreach ($this->_templates() as $t) if ((int) $t['id'] === (int) $id) return $t;
		return NULL;
	}

	/** @return string nama produk yang disaring ('' = tidak menyaring produk) */
	protected function _product(array $c)
	{
		$names = $c['produk'] ? $this->retail_customer_analytics_model->product_options() : array();
		return isset($names[$c['produk']]) ? nama_ringkas($names[$c['produk']]) : '';
	}
}
