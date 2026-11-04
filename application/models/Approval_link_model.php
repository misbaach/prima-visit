<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Link persetujuan tanpa login untuk Manager Retail (migrasi 038). Dibuat dari halaman surat yang menunggu MR, disalin lalu dikirim
 * lewat WhatsApp. Hanya hash SHA-256 token yang disimpan. Berlaku 48 jam, sekali pakai, wajib PIN TTD milik MR;
 * batal bila dibuat link baru untuk surat itu atau PIN salah MAX_WRONG_PIN kali. Keputusan diteruskan ke
 * Request_approval_model::decide atas nama MR (izin, tanda tangan & tahap diperiksa seperti biasa) dan ditandai "lewat link".
 *
 * @property Pin_model              $pin_model
 * @property User_model             $user_model
 * @property Permission_model       $permission_model
 * @property Request_approval_model $request_approval_model
 */
class Approval_link_model extends MY_Model {

	const LIFETIME      = 172800;   // 48 jam
	const MAX_WRONG_PIN = 5;
	const STEP          = 'MR';

	public function __construct()
	{
		parent::__construct();
		$this->load->model(array('pin_model', 'request_approval_model'));
	}

	/**
	 * @param array $request Stock_request_model::find
	 * @return array url, berlaku_sampai, mr (id, nama_lengkap, no_hp)
	 */
	public function create(array $request, $mr_id, $creator_id)
	{
		$mr    = $this->_eligible_mr($request, $mr_id);
		$token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
		$until = date('Y-m-d H:i:s', time() + self::LIFETIME);
		$this->_transaction(function () use ($request, $mr, $token, $until, $creator_id) {
			$this->_revoke_active($request['id']);
			$this->db->insert('approval_links', array('request_id' => (int) $request['id'], 'user_id' => (int) $mr['id'], 'token_hash' => hash('sha256', $token),
				'dibuat_oleh' => (int) $creator_id, 'dibuat_pada' => date('Y-m-d H:i:s'), 'berlaku_sampai' => $until));
		}, 'Gagal membuat link persetujuan.');
		return array('url' => site_url('ttd/'.$token), 'berlaku_sampai' => $until, 'mr' => $mr);
	}

	/** Manager Retail penanggung jawab surat (aktif) — pilihan penerima link + apakah sudah punya PIN & tanda tangan */
	public function candidates(array $request)
	{
		$emails = array_column($request['penanggung'][self::STEP], 'email');
		if ( ! $emails) return array();
		return $this->db->select('u.id, u.nama_lengkap, u.no_hp, u.pin_ttd_diatur IS NOT NULL AS punya_pin, u.tanda_tangan_url IS NOT NULL AS punya_ttd', FALSE)
			->from('users u')->join('roles r', 'r.id = u.role_id')->where(array('r.kode' => 'manager_retail', 'u.status_aktif' => 1))
			->where_in('u.email', $emails)->order_by('u.nama_lengkap')->get()->result_array();
	}

	protected function _eligible_mr(array $request, $mr_id)
	{
		if ($request['status'] !== 'Menunggu' || $request['tahap'] !== self::STEP) throw new Domain_exception('Link hanya bisa dibuat saat surat menunggu persetujuan Manager Retail.', array(), array(), 409);
		$mr = current(array_filter($this->candidates($request), function ($c) use ($mr_id) { return (int) $c['id'] === (int) $mr_id; }));
		if ( ! $mr) throw new Domain_exception('Pilih Manager Retail penanggung jawab surat ini.', array('mr_id' => 'Pilih Manager Retail penanggung jawab surat ini.'));
		if ( ! $mr['punya_pin']) throw new Domain_exception($mr['nama_lengkap'].' belum membuat PIN TTD. Minta ia login sekali dan membuat PIN di menu Akun → PIN TTD.', array(), array(), 409);
		if ( ! $mr['punya_ttd']) throw new Domain_exception($mr['nama_lengkap'].' belum punya tanda tangan. Minta ia login sekali dan membuat tanda tangan di menu Tanda Tangan.', array(), array(), 409);
		return $mr;
	}

	protected function _revoke_active($request_id)
	{
		$this->db->where(array('request_id' => (int) $request_id))->where('dipakai_pada IS NULL', NULL, FALSE)->where('dibatalkan_pada IS NULL', NULL, FALSE)
			->update('approval_links', array('dibatalkan_pada' => date('Y-m-d H:i:s')));
	}

	/** Link aktif terbaru surat ini (untuk info di halaman surat); token tidak bisa ditampilkan ulang */
	public function active_for($request_id)
	{
		return $this->db->select('l.id, l.dibuat_pada, l.berlaku_sampai, u.nama_lengkap AS mr_nama, c.nama_lengkap AS pembuat')->from('approval_links l')
			->join('users u', 'u.id = l.user_id')->join('users c', 'c.id = l.dibuat_oleh')->where('l.request_id', (int) $request_id)
			->where('l.dipakai_pada IS NULL', NULL, FALSE)->where('l.dibatalkan_pada IS NULL', NULL, FALSE)->where('l.berlaku_sampai >', date('Y-m-d H:i:s'))
			->order_by('l.id DESC')->limit(1)->get()->row_array();
	}

	/** @return array|NULL link + mr_nama + state (aktif | dipakai | kedaluwarsa | batal | selesai = surat sudah tidak menunggu MR) */
	public function resolve($token)
	{
		if ( ! preg_match('/^[A-Za-z0-9_-]{43}$/', (string) $token)) return NULL;
		$link = $this->db->select('l.*, u.nama_lengkap AS mr_nama, r.status, r.tahap')->from('approval_links l')->join('users u', 'u.id = l.user_id')
			->join('stock_requests r', 'r.id = l.request_id')->where('l.token_hash', hash('sha256', $token))->get()->row_array();
		return $link ? $link + array('state' => self::state($link)) : NULL;
	}

	public static function state(array $link)
	{
		if ($link['dipakai_pada']) return 'dipakai';
		if ($link['dibatalkan_pada']) return 'batal';
		if ($link['berlaku_sampai'] <= date('Y-m-d H:i:s')) return 'kedaluwarsa';
		return $link['status'] === 'Menunggu' && $link['tahap'] === self::STEP ? 'aktif' : 'selesai';
	}

	/**
	 * Keputusan lewat link. PIN salah → percobaan dihitung (link batal setelah MAX_WRONG_PIN kali), tanpa keputusan.
	 * @param array $decision keputusan (Disetujui | Ditolak), alasan
	 * @return array ok, sisa (sisa percobaan PIN bila salah) | selesai, tahap_berikut
	 */
	public function decide($token, $pin, array $decision)
	{
		return $this->_transaction(function () use ($token, $pin, $decision) {
			$link = $this->_lock_active($token);
			if ( ! $this->pin_model->verify($link['user_id'], $pin)) return $this->_wrong_pin($link);
			$this->db->where('id', (int) $link['id'])->update('approval_links', array('dipakai_pada' => date('Y-m-d H:i:s')));
			$result = $this->request_approval_model->decide($link['request_id'], $decision + array('lewat_link' => TRUE), $this->_approver($link['user_id']));
			return array('ok' => TRUE) + $result;
		}, 'Gagal menyimpan keputusan. Silakan coba lagi.');
	}

	protected function _lock_active($token)
	{
		$this->db->select('l.*, r.status, r.tahap')->from('approval_links l')->join('stock_requests r', 'r.id = l.request_id')->where('l.token_hash', hash('sha256', (string) $token));
		$link = $this->db->query($this->db->get_compiled_select().' FOR UPDATE')->row_array();
		if ( ! $link || self::state($link) !== 'aktif') throw new Domain_exception('Link ini sudah tidak berlaku. Muat ulang halaman.', array(), array(), 409);
		return $link;
	}

	protected function _wrong_pin(array $link)
	{
		$wrong  = (int) $link['gagal_pin'] + 1;
		$fields = array('gagal_pin' => $wrong) + ($wrong >= self::MAX_WRONG_PIN ? array('dibatalkan_pada' => date('Y-m-d H:i:s')) : array());
		$this->db->where('id', (int) $link['id'])->update('approval_links', $fields);
		return array('ok' => FALSE, 'sisa' => max(0, self::MAX_WRONG_PIN - $wrong));
	}

	/** Akun MR beserta izin efektifnya — keputusan diperiksa seperti saat ia login */
	protected function _approver($user_id)
	{
		$this->load->model(array('user_model', 'permission_model'));
		$user = $this->user_model->find($user_id);
		if ( ! $user || ! $user['status_aktif']) throw new Domain_exception('Akun Manager Retail tidak aktif.', array(), array(), 409);
		return $user + array('perms' => $this->permission_model->effective($user));
	}
}
