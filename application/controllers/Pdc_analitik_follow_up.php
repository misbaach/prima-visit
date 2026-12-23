<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Sales_period.php';
require_once APPPATH.'libraries/Pdc_order_filter.php';
require_once APPPATH.'libraries/Wa_message.php';

/**
 * Follow up WhatsApp dari hasil filter Analitik PDC (/pdc/analitik/follow-up, Analitik tahap C, migrasi 099, keputusan 23 Des 2026 —
 * docs/keputusan/2026-12-23-analitik-pdc.md). Izin pdc.sales (Analitik) + pdc.serve (follow up). Halaman = rencana (siapa dibuatkan,
 * siapa dilewati & kenapa), pengaturan (template, tanggal, pemilik, pelanggan dengan follow up terbuka) & pratinjau pesan; POST
 * simpan menghitung ulang dari filter yang sama lalu membuat semua follow up sekaligus.
 *
 * @property Pdc_followup_campaign_model $pdc_followup_campaign_model
 * @property Pdc_followup_model          $pdc_followup_model
 * @property Pdc_salesman_model          $pdc_salesman_model
 */
class Pdc_analitik_follow_up extends MY_Controller {

	const OPEN_MODES = array('' => 'Lewati (disarankan)', 'buat' => 'Tetap buatkan follow up baru');
	const LIST_MAX   = 50;   // nama pelanggan yang ditampilkan di halaman

	public function __construct()
	{
		parent::__construct();
		$this->require_perm('pdc.sales');
		$this->require_perm('pdc.serve');
		$this->load->model(array('pdc_followup_campaign_model', 'pdc_followup_model', 'pdc_salesman_model'));
	}

	public function index()
	{
		list($p, $f, $o) = $this->_read($this->input->get() ?: array());
		$m       = $this->pdc_followup_campaign_model;
		$plan    = $m->plan($p['dari'], $p['sampai'], $f, $o['terbuka'] === '');
		$tpl     = $this->_template($o['template_id']);
		$first   = array_slice($plan['targets'], 0, Pdc_followup_campaign_model::SAMPLES);
		$samples = $tpl ? $m->messages($first, $tpl, $f['barang']) : array();
		$back    = 'pdc/analitik/transaksi?'.http_build_query(Sales_period::query($p) + Pdc_order_filter::query($f)
			+ array('lihat' => 'pelanggan'));
		$this->render('pdc/analitik_follow_up', array('period' => $p, 'f' => $f, 'o' => $o, 'plan' => $plan, 'samples' => $samples,
			'templates' => $this->pdc_followup_model->templates(TRUE), 'owners' => $this->_owners(), 'back' => $back,
			'chips' => Pdc_order_filter::chips($f), 'sender' => Wa_message::panggilan($this->user['nama_lengkap'])),
			array('title' => 'Follow up dari analitik', 'active' => 'pdc_analitik',
				'breadcrumbs' => array('Analitik' => $back, 'Follow up dari analitik' => NULL)));
	}

	/** POST periode & filter (sama dengan halaman) + template_id, tanggal, pemilik, terbuka */
	public function simpan()
	{
		$this->require_post();
		list($p, $f, $o) = $this->_read($this->input->post() ?: array());
		$error = $this->_invalid($o);
		if ($error) return $this->json_error($error);
		$m    = $this->pdc_followup_campaign_model;
		$plan = $m->plan($p['dari'], $p['sampai'], $f, $o['terbuka'] === '');
		$n    = count($plan['targets']);
		if ( ! $n) return $this->json_error('Tidak ada pelanggan yang bisa dibuatkan follow up dengan filter ini.');
		if ($n > Pdc_followup_campaign_model::MAX) {
			return $this->json_error('Terlalu banyak: '.angka($n).' pelanggan. Persempit filter sampai paling banyak '
				.Pdc_followup_campaign_model::MAX.' pelanggan.');
		}
		$m->create($m->messages($plan['targets'], $this->_template($o['template_id']), $f['barang']), $o, $this->user['id']);
		$list = array('tab' => $o['tanggal'] > date('Y-m-d') ? 'terjadwal' : 'jatuh_tempo')
			+ ((int) $o['pemilik'] === (int) $this->user['id'] ? array('saya' => '1') : array());
		$this->json_ok(angka($n).' follow up direncanakan.', array('redirect' => site_url('pdc/follow-up?'.http_build_query($list))));
	}

	/** @return array periode (Sales_period), filter (Pdc_order_filter), pengaturan: template_id, tanggal, pemilik, terbuka */
	protected function _read(array $in)
	{
		$get = function ($k) use ($in) { return isset($in[$k]) && is_scalar($in[$k]) ? trim((string) $in[$k]) : ''; };
		$tpl = $this->pdc_followup_model->templates(TRUE);
		$o   = array('template_id' => $get('template_id') !== '' ? (int) $get('template_id') : (int) (reset($tpl) ? $tpl[0]['id'] : 0),
			'tanggal' => $get('tanggal') !== '' ? $get('tanggal') : date('Y-m-d'),
			'pemilik' => $get('pemilik') !== '' ? (int) $get('pemilik') : (int) $this->user['id'],
			'terbuka' => $get('terbuka') === 'buat' ? 'buat' : '');
		return array(Sales_period::resolve($get('periode'), $get('dari'), $get('sampai'), date('Y-m-d')), Pdc_order_filter::parse($in), $o);
	}

	/** @return string|NULL pesan galat pengaturan */
	protected function _invalid(array $o)
	{
		if ( ! $this->_template($o['template_id'])) return 'Pilih template pesan yang aktif.';
		$d = $o['tanggal'];
		$ok = preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && checkdate((int) substr($d, 5, 2), (int) substr($d, 8, 2), (int) substr($d, 0, 4));
		if ( ! $ok || $d < date('Y-m-d') || $d > date('Y-m-d', strtotime('+1 year'))) {
			return 'Pilih tanggal dari hari ini sampai setahun ke depan.';
		}
		return isset($this->_owners()[$o['pemilik']]) ? NULL : 'Pemilik follow up harus akun Primaderma Center yang aktif.';
	}

	/** @return array|NULL template aktif */
	protected function _template($id)
	{
		$t = $id ? $this->pdc_followup_model->template($id) : NULL;
		return $t && $t['aktif'] ? $t : NULL;
	}

	/** @return array<int, string> id akun => nama: akun PDC aktif + akun yang sedang login (mis. Admin) */
	protected function _owners()
	{
		$owners = array_column($this->pdc_salesman_model->accounts(), 'nama_lengkap', 'id');
		return array((int) $this->user['id'] => $this->user['nama_lengkap']) + $owners;
	}
}
