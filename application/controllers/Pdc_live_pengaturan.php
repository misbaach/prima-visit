<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Pengaturan live selling PDC (/pdc/live/pengaturan, migrasi 084 — izin pdc.live_settings: Admin & Admin PDC):
 * akun live per platform, BA penanggung jawab akun, dan target durasi harian per BA. Penanggung jawab & target berlaku sejak
 * tanggal tertentu (hari ini atau sebelumnya — tanggal mundur dipakai bila BA sudah live sebelum diatur). Rumus insentif
 * (Tahap 3, migrasi 097) berlaku sejak bulan tertentu; bulan yang sudah disetujui tetap memakai rumus saat disetujui.
 *
 * @property Pdc_live_setting_model   $pdc_live_setting_model
 * @property Pdc_live_incentive_model $pdc_live_incentive_model
 */
class Pdc_live_pengaturan extends MY_Controller {

	const PERM = 'pdc.live_settings';
	const PERCENT = '/^\d{1,3}(\.\d{1,2})?$/';

	public function __construct()
	{
		parent::__construct();
		$this->require_perm(self::PERM);
		$this->load->model(array('pdc_live_setting_model', 'pdc_live_incentive_model'));
	}

	public function index()
	{
		$this->render('pdc/live_pengaturan', array('accounts' => $this->pdc_live_setting_model->accounts(),
			'bas' => $this->pdc_live_setting_model->bas(), 'rules' => $this->pdc_live_incentive_model->rules()),
			array('title' => 'Pengaturan live selling', 'active' => 'pdc_live',
			'breadcrumbs' => array('Live selling' => 'pdc/live', 'Pengaturan' => NULL)));
	}

	/** POST id (0 = baru), platform, nama_toko, pemilik, nama_mitra (wajib bila mitra), shopee_user_id, aktif */
	public function simpan_akun()
	{
		$this->require_post();
		if ( ! $this->validate($this->_account_rules())) return;
		$p = $this->input->post() + array('id' => 0, 'nama_mitra' => '', 'shopee_user_id' => '', 'aktif' => '');
		$d = array('platform' => $p['platform'], 'nama_toko' => trim($p['nama_toko']), 'pemilik' => $p['pemilik'],
			'nama_mitra' => $p['pemilik'] === 'mitra' ? trim($p['nama_mitra']) : NULL,
			'shopee_user_id' => $p['platform'] === 'shopee' ? (trim((string) $p['shopee_user_id']) ?: NULL) : NULL,
			'aktif' => empty($p['aktif']) ? 0 : 1);
		$id = (int) $p['id'];
		if ($id && ! $this->pdc_live_setting_model->find_account($id)) return $this->json_error('Akun tidak ditemukan.', array(), 404);
		$this->pdc_live_setting_model->save_account($id, $d, $this->user['id']);
		$this->json_ok('Akun live '.$d['nama_toko'].' tersimpan.', array('reload' => TRUE));
	}

	/** POST akun_id, user_id (kosong = tanpa BA), berlaku_sejak */
	public function simpan_ba()
	{
		$this->require_post();
		if ( ! $this->validate(array('akun_id' => array('Akun', 'required|is_natural_no_zero'),
			'user_id' => array('BA', 'callback__ba_or_none'),
			'berlaku_sejak' => array('Berlaku sejak', 'required|callback__past_date')))) return;
		$akun = $this->pdc_live_setting_model->find_account($this->input->post('akun_id'));
		if ( ! $akun) return $this->json_error('Akun tidak ditemukan.', array(), 404);
		$this->pdc_live_setting_model->set_host($akun['id'], array('user_id' => (int) $this->input->post('user_id') ?: NULL,
			'berlaku_sejak' => $this->input->post('berlaku_sejak'), 'dibuat_oleh' => $this->user['id']));
		$this->json_ok('Penanggung jawab '.$akun['nama_toko'].' tersimpan.', array('reload' => TRUE));
	}

	/** POST user_id, jam, menit (0 jam 0 menit = tanpa target), berlaku_sejak */
	public function simpan_target()
	{
		$this->require_post();
		if ( ! $this->validate(array('user_id' => array('BA', 'required|callback__ba_or_none'),
			'jam' => array('Jam', 'is_natural|less_than_equal_to[24]'), 'menit' => array('Menit', 'is_natural|less_than[60]'),
			'berlaku_sejak' => array('Berlaku sejak', 'required|callback__past_date')))) return;
		$minutes = (int) $this->input->post('jam') * 60 + (int) $this->input->post('menit');
		if ($minutes > 1440) return $this->json_error('Target paling lama 24 jam.', array('jam' => 'Target paling lama 24 jam per hari.'));
		$this->pdc_live_setting_model->set_target($this->input->post('user_id'), array('menit_per_hari' => $minutes,
			'berlaku_sejak' => $this->input->post('berlaku_sejak'), 'dibuat_oleh' => $this->user['id']));
		$this->json_ok($minutes ? 'Target durasi tersimpan.' : 'Target durasi dihapus mulai tanggal itu.', array('reload' => TRUE));
	}

	/** POST id (0 = baru), berlaku_sejak (Y-m), persen_shopee, persen_tiktok, rp_per_jam, tingkat[n][min|persen], catatan */
	public function simpan_rumus()
	{
		$this->require_post();
		$data = $this->_rule_input();
		if ( ! $this->validate($this->_rule_rules(), $data)) return;
		$id = (int) $this->input->post('id');
		if ($id && ! $this->pdc_live_incentive_model->find_rule($id)) return $this->json_error('Rumus tidak ditemukan.', array(), 404);
		$tiers = $this->_tiers($data['tingkat']);
		$this->pdc_live_incentive_model->save_rule($id, array('tingkat' => $tiers, 'rp_per_jam' => (int) $data['rp_per_jam'])
			+ $data, $this->user['id']);
		$this->json_ok('Rumus insentif sejak '.tanggal_indo($data['berlaku_sejak'].'-01', 'bulan').' tersimpan.', array('reload' => TRUE));
	}

	/** POST id — bulan yang sudah disetujui tetap memakai salinan rumusnya */
	public function hapus_rumus()
	{
		$this->require_post();
		$rule = $this->pdc_live_incentive_model->find_rule($this->input->post('id'));
		if ( ! $rule) return $this->json_error('Rumus tidak ditemukan.', array(), 404);
		$this->pdc_live_incentive_model->delete_rule($rule['id']);
		$this->json_ok('Rumus insentif sejak '.tanggal_indo($rule['berlaku_sejak'].'-01', 'bulan').' dihapus.', array('reload' => TRUE));
	}

	/** Isian rumus dirapikan: persen boleh memakai koma, rupiah hanya angka; paling banyak MAX_TIERS baris tingkat */
	protected function _rule_input()
	{
		$p   = $this->input->post();
		$pct = function ($k, $a) { return str_replace(',', '.', trim(input_str(isset($a[$k]) ? $a[$k] : ''))); };
		$rp  = function ($k, $a) { return preg_replace('/\D/', '', input_str(isset($a[$k]) ? $a[$k] : '')); };
		$tiers = array();
		$rows  = isset($p['tingkat']) && is_array($p['tingkat']) ? $p['tingkat'] : array();
		foreach (array_slice($rows, 0, Pdc_live_incentive_model::MAX_TIERS, TRUE) as $i => $t)
			if (is_array($t)) $tiers[(int) $i] = array('min' => $rp('min', $t), 'persen' => $pct('persen', $t));
		return array('berlaku_sejak' => trim(input_str($p['berlaku_sejak'] ?? '')), 'persen_shopee' => $pct('persen_shopee', $p),
			'persen_tiktok' => $pct('persen_tiktok', $p), 'rp_per_jam' => $rp('rp_per_jam', $p),
			'catatan' => trim(input_str($p['catatan'] ?? '')), 'tingkat' => $tiers);
	}

	protected function _rule_rules()
	{
		$pct = 'required|regex_match['.self::PERCENT.']|less_than_equal_to[100]';
		return array(
			'berlaku_sejak' => array('Berlaku sejak', 'required|callback__month'),
			'persen_shopee' => array('Persen Shopee', $pct),
			'persen_tiktok' => array('Persen TikTok', $pct),
			'rp_per_jam'    => array('Rupiah per jam', 'is_natural|max_length[9]'),
			'catatan'       => array('Catatan', 'max_length[255]'),
		);
	}

	/** @return array[] tingkat terisi [min, persen], urut batas omzet; baris kosong dilewati */
	protected function _tiers(array $tiers)
	{
		$out = array();
		foreach ($tiers as $i => $t) {
			if ($t['min'] === '' && $t['persen'] === '') continue;
			$tier = $this->_tier($i, $t);
			if (isset($out[$tier['min']]))
				throw new Domain_exception('Batas omzet tingkat tidak boleh sama.',
					array('tingkat['.$i.'][min]' => 'Batas ini sudah dipakai.'));
			$out[$tier['min']] = $tier;
		}
		ksort($out);
		return array_values($out);
	}

	protected function _tier($i, array $t)
	{
		$f = 'tingkat['.$i.']';
		if ( ! preg_match('/^\d{1,12}$/', $t['min']) || (int) $t['min'] < 1)
			throw new Domain_exception('Periksa bonus tingkat.', array($f.'[min]' => 'Isi batas omzet lebih dari Rp 0.'));
		if ( ! preg_match(self::PERCENT, $t['persen']) || (float) $t['persen'] <= 0 || (float) $t['persen'] > 100)
			throw new Domain_exception('Periksa bonus tingkat.', array($f.'[persen]' => 'Isi persen bonus 0,01 sampai 100.'));
		return array('min' => (int) $t['min'], 'persen' => (float) $t['persen']);
	}

	protected function _account_rules()
	{
		$mitra = $this->input->post('pemilik') === 'mitra' ? 'required|' : '';
		return array(
			'platform'       => array('Platform', 'required|in_list['.implode(',', array_keys(Pdc_live_setting_model::PLATFORMS)).']'),
			'nama_toko'      => array('Nama toko', 'trim|required|min_length[3]|max_length[120]'),
			'pemilik'        => array('Pemilik', 'required|in_list['.implode(',', array_keys(Pdc_live_setting_model::OWNERS)).']'),
			'nama_mitra'     => array('Nama mitra', 'trim|'.$mitra.'max_length[120]'),
			'shopee_user_id' => array('User Id Shopee', 'trim|numeric|max_length[30]'),
		);
	}

	public function _ba_or_none($id)
	{
		$ok = (string) $id === '' || $this->pdc_live_setting_model->is_ba($id);
		if ( ! $ok) $this->form_validation->set_message('_ba_or_none', 'Pilih BA PDC yang aktif.');
		return $ok;
	}

	public function _month($month)
	{
		$ok = (bool) preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $month);
		if ( ! $ok) $this->form_validation->set_message('_month', 'Pilih bulan mulai berlaku.');
		return $ok;
	}

	public function _past_date($date)
	{
		$t  = DateTime::createFromFormat('Y-m-d', (string) $date);
		$ok = $t && $t->format('Y-m-d') === $date && $date <= date('Y-m-d');
		if ( ! $ok) $this->form_validation->set_message('_past_date', 'Isi tanggal hari ini atau sebelumnya.');
		return $ok;
	}
}
