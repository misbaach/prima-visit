<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once __DIR__.'/Stock_request_model.php';   // konstanta status surat (DECISIONS dihitung saat objek pertama dibuat)

/**
 * Alur persetujuan surat permohonan (migrasi 045): kedua jalur BA → Team Leader → Manager Retail (kota tanpa TL: langsung MR).
 * Surat Produk Jual yang disetujui MR langsung dikirim ke email distributor (Request_letter::send_if_done) — tahap Admin Wilayah
 * dan tanda tangan toko ditiadakan.
 *
 * @property Permission_model $permission_model
 * @property Tl_request_model $tl_request_model
 */
class Request_approval_model extends MY_Model {

	const STEPS = array('TL', 'MR');   // sama untuk jalur standar & jual (migrasi 045); kota tanpa TL: lihat steps_of()
	const STEP_LABELS = array('TL' => 'Team Leader', 'MR' => 'Manager Retail');
	const STEP_PERMS = array('TL' => 'permohonan.approve', 'MR' => 'permohonan.approve_mr');
	const STEP_ROLES = array('TL' => Role::TL, 'MR' => Role::MANAGER_RETAIL);
	const DECISIONS = array(Stock_request_model::APPROVED, Stock_request_model::REJECTED);

	public static function steps_for(array $perms)
	{
		return array_keys(array_filter(self::STEP_PERMS, function ($perm) use ($perms) { return in_array($perm, $perms, TRUE); }));
	}

	public static function status_label(array $request)
	{
		if ($request['status'] !== Stock_request_model::PENDING || empty($request['tahap'])) return $request['status'];
		return 'Menunggu '.self::STEP_LABELS[$request['tahap']];
	}

	public static function steps_of(array $request)
	{
		return empty($request['tanpa_tl']) ? self::STEPS : array_values(array_diff(self::STEPS, array('TL')));
	}

	public static function reviews_attachments(array $request)
	{
		$has_files = ! empty($request['lampiran_surat']) || ! empty($request['lampiran_kondisi']) || ! empty($request['foto_item']) || ! empty($request['surat_asal_id']);   // + foto wadah tester lama, foto kiriman surat asal (surat susulan, migrasi 054)
		return $has_files && $request['status'] === Stock_request_model::PENDING && $request['tahap'] === self::steps_of($request)[0];
	}

	public function first_step($kota_id)
	{
		return $this->has_team_leader($kota_id) ? 'TL' : 'MR';
	}

	public function has_team_leader($kota_id)
	{
		return $this->db->from('users u')->join('roles ro', 'ro.id = u.role_id')
			->join('user_cities uc', 'uc.user_id = u.id')->where(array('ro.kode' => self::STEP_ROLES['TL'], 'u.status_aktif' => 1, 'uc.kota_id' => (int) $kota_id))->count_all_results() > 0;
	}

	public static function next_step($step)
	{
		$index = array_search($step, self::STEPS, TRUE);
		return isset(self::STEPS[$index + 1]) ? self::STEPS[$index + 1] : NULL;
	}

	/**
	 * @param array $decision 
	 * @param array $approver 
	 * @return array 
	 */
	public function decide($id, array $decision, array $approver)
	{
		$this->_validate_decision($decision, $approver);
		return $this->_transaction(function () use ($id, $decision, $approver) {
			$request = $this->_lock_pending($id, $approver['perms']);
			$this->_check_attachments_reviewed($request, $decision);
			$decision['kirim'] = $this->_shipping($request, $decision);   // Tester & Sample disetujui MR: cara kirim wajib (migrasi 047)
			$decision['catatan'] = $this->_tl_stock($request, $decision);
			$this->_record_decision($request, $decision, $approver);
			return $this->_advance($request, $decision, $approver['id']);
		}, 'Gagal menyimpan keputusan.');
	}

	protected function _validate_decision(array $decision, array $approver)
	{
		$verdict = $decision['keputusan'];
		if ( ! in_array($verdict, self::DECISIONS, TRUE)) $this->_conflict('Keputusan tidak dikenal.');
		if ($verdict === Stock_request_model::REJECTED && mb_strlen(trim((string) $decision['alasan'])) < 5) $this->_conflict('Alasan penolakan wajib diisi (minimal 5 karakter).');
		if ($verdict === Stock_request_model::APPROVED && empty($approver['tanda_tangan_url'])) $this->_conflict('Unggah tanda tangan Anda terlebih dahulu sebelum menyetujui surat.');
	}

	protected function _check_attachments_reviewed(array $request, array $decision)
	{
		if ($decision['keputusan'] !== Stock_request_model::APPROVED || ! empty($decision['lampiran_ok']) || ! self::reviews_attachments($request)) return;
		$this->_conflict('Periksa lampiran surat '.$request['nomor'].' lalu centang "Lampiran sudah saya periksa" sebelum menyetujui. Lampiran tidak sesuai? Tolak surat ini.');
	}

	/** @return array kolom cara kirim (kosong bila tahap ini tidak memerlukannya) */
	protected function _shipping(array $request, array $decision)
	{
		$this->load->model('request_shipping_model');
		if ( ! Request_shipping_model::required($request, $decision)) return array();
		return $this->request_shipping_model->clean(isset($decision['kirim']) ? (array) $decision['kirim'] : array());
	}

	/** Jalur tl: ditolak = pesanan stok TL dilepas; disetujui = jumlah boleh dikurangi. @return string|NULL catatan pengurangan */
	protected function _tl_stock(array $request, array $decision)
	{
		if ($request['jalur'] !== 'tl') return NULL;
		$this->load->model('tl_request_model');
		if ($decision['keputusan'] === Stock_request_model::REJECTED) return $this->tl_request_model->release($request);
		return $this->tl_request_model->reduce($request, isset($decision['jumlah']) ? (array) $decision['jumlah'] : array());
	}

	protected function _lock_pending($id, array $perms)
	{
		$this->db->select('id, nomor, status, tahap, jalur, tl_id, tanpa_tl, surat_asal_id, lampiran_surat, lampiran_kondisi,
			(SELECT COUNT(foto) FROM stock_request_items i WHERE i.request_id = stock_requests.id) AS foto_item', FALSE)
			->where('id', (int) $id);
		$this->where_store('store_id');
		$request = $this->_get_for_update('stock_requests');
		if ( ! $request) $this->_conflict('Surat permohonan tidak ditemukan.');
		if ($request['status'] !== Stock_request_model::PENDING) $this->_conflict('Surat '.$request['nomor'].' sudah '.strtolower($request['status']).' sebelumnya.');
		$perm = isset(self::STEP_PERMS[$request['tahap']]) ? self::STEP_PERMS[$request['tahap']] : NULL;
		if ( ! $perm || ! in_array($perm, $perms, TRUE)) $this->_conflict('Surat '.$request['nomor'].' sedang '.strtolower(self::status_label($request)).' — bukan tahap Anda.');
		return $request;
	}

	protected function _record_decision(array $request, array $decision, array $approver)
	{
		$approved = $decision['keputusan'] === Stock_request_model::APPROVED;
		$this->db->insert('stock_request_approvals', array(
			'request_id' => (int) $request['id'], 'tahap' => $request['tahap'], 'user_id' => (int) $approver['id'], 'keputusan' => $decision['keputusan'],
			'alasan' => $approved ? $decision['catatan'] : trim($decision['alasan']),
			'ttd_file' => $approved ? $approver['tanda_tangan_url'] : NULL, 'waktu' => date('Y-m-d H:i:s'),
			'lewat_link' => empty($decision['lewat_link']) ? 0 : 1,
		));
	}

	protected function _advance(array $request, array $decision, $user_id)
	{
		$next = $decision['keputusan'] === Stock_request_model::APPROVED ? self::next_step($request['tahap']) : NULL;
		$fields = $next === NULL ? $this->_closing_fields($decision, $user_id) : array('tahap' => $next);
		$this->db->where('id', (int) $request['id'])->update('stock_requests', $fields);
		return array('selesai' => $next === NULL, 'tahap_berikut' => $next);
	}

	protected function _closing_fields(array $decision, $user_id)
	{
		return array('status' => $decision['keputusan'], 'tahap' => NULL, 'diputuskan_oleh' => (int) $user_id, 'diputuskan_pada' => date('Y-m-d H:i:s'),
			'alasan_penolakan' => $decision['keputusan'] === Stock_request_model::REJECTED ? trim($decision['alasan']) : NULL) + (empty($decision['kirim']) ? array() : $decision['kirim']);
	}

	protected function _conflict($message)
	{
		throw new Domain_exception($message, array(), array(), 409);
	}

	public function approvers($kota_id)
	{
		$area = array('kota_id' => (int) $kota_id);
		$approvers = array('TL' => array(), 'MR' => array());
		foreach ($this->_approver_accounts() as $user){
			$step = array_search($user['kode'], self::STEP_ROLES, TRUE);
			if ($this->_covers($step, $user, $area)) $approvers[$step][] = array('nama' => $user['nama_lengkap'], 'email' => $user['email']);
		}
		return $approvers;
	}

	protected function _approver_accounts()
	{
		return $this->db->select('u.id, u.nama_lengkap, u.email, u.kota_id, ro.kode, (SELECT GROUP_CONCAT(uc.kota_id) FROM user_cities uc WHERE uc.user_id = u.id) AS kota_tl', FALSE)
			->from('users u')->join('roles ro', 'ro.id = u.role_id')
			->where('u.status_aktif', 1)->where_in('ro.kode', array_values(self::STEP_ROLES))->order_by('u.id')->get()->result_array();
	}

	/** Penanggung surat di kota itu: TL kota tersebut; MR pemegang wilayah.nasional (D1) atau MR berkota itu — sama dengan batas wilayah datanya */
	protected function _covers($step, array $user, array $area)
	{
		if ($step === 'TL') return in_array((string) $area['kota_id'], explode(',', (string) $user['kota_tl']), TRUE);   // TL bisa memegang beberapa kota
		return (int) $user['kota_id'] === $area['kota_id'] || $this->_nationwide($user);
	}

	/** Permission efektif akun (role + pengecualian per akun) memuat wilayah.nasional — Region_scope::is_nationwide */
	protected function _nationwide(array $user)
	{
		$this->load->model('permission_model');
		return Region_scope::is_nationwide($this->permission_model->effective(array('id' => $user['id'], 'role' => $user['kode'])));
	}

	public function addressees(array $request)
	{
		$lines = array();
		foreach (self::steps_of($request) as $step){
			$names   = array_column($request['penanggung'][$step], 'nama');
			$lines[] = $this->_addressee_title($step, $request).($names ? ' ('.implode(', ', $names).')' : ' (diwakili Admin Primaderma)');
		}
		return $lines;
	}

	protected function _addressee_title($step, array $request)
	{
		return self::STEP_LABELS[$step].($step === 'MR' ? '' : ' Wilayah '.$request['nama_kota']);
	}
}
