<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Alur persetujuan bertingkat surat permohonan produk.
 *
 * Jalur ditentukan isi surat:
 * - "standar" (hanya Tester/Sample): Team Leader → Manager Retail → selesai.
 * - "jual" (ada Produk Jual):        Team Leader → Manager Retail → Admin Wilayah → TTD Toko (kanvas) → selesai,
 *   lalu surat dikirim ke email distributor & Admin Wilayah (Request_letter::send_email).
 *
 * Riwayat keputusan tiap tahap: stock_request_approvals. Pelanggaran aturan → Domain_exception status 409.
 */
class Request_approval_model extends MY_Model {

	/** Urutan tahap per jalur */
	const STEPS = array('standar' => array('TL', 'MR'), 'jual' => array('TL', 'MR', 'AW', 'TOKO'));

	const STEP_LABELS = array('TL' => 'Team Leader', 'MR' => 'Manager Retail', 'AW' => 'Admin Wilayah', 'TOKO' => 'TTD Toko');

	/** Permission yang berhak memutuskan tiap tahap (TTD Toko: BA pemilik surat) */
	const STEP_PERMS = array('TL' => 'permohonan.approve', 'MR' => 'permohonan.approve_mr', 'AW' => 'permohonan.approve_aw');

	/** Role pemegang tiap tahap (untuk menampilkan nama penanggung jawab) */
	const STEP_ROLES = array('TL' => 'tl', 'MR' => 'manager_retail', 'AW' => 'admin_wilayah');

	const DECISIONS = array('Disetujui', 'Ditolak');

	/** Tahap yang bisa diputuskan pengguna dengan permission ini */
	public static function steps_for(array $perms)
	{
		return array_keys(array_filter(self::STEP_PERMS, function ($perm) use ($perms) { return in_array($perm, $perms, TRUE); }));
	}

	/** Label status untuk tampilan, mis. "Menunggu Manager Retail" */
	public static function status_label(array $request)
	{
		if ($request['status'] !== 'Menunggu' || empty($request['tahap'])) return $request['status'];
		return $request['tahap'] === 'TOKO' ? 'Menunggu TTD Toko' : 'Menunggu '.self::STEP_LABELS[$request['tahap']];
	}

	/** Tahap sesudah $step pada jalur ini; NULL = tahap terakhir */
	public static function next_step($jalur, $step)
	{
		$steps = self::STEPS[$jalur];
		$index = array_search($step, $steps, TRUE);
		return isset($steps[$index + 1]) ? $steps[$index + 1] : NULL;
	}

	/* ------------------------------------------------------------------
	 * Keputusan
	 * ------------------------------------------------------------------ */

	/**
	 * Setujui / tolak tahap yang sedang berjalan.
	 *
	 * @param array $decision keputusan (Disetujui|Ditolak), alasan (wajib bila ditolak)
	 * @param array $approver akun yang memutuskan (id, ttd_file) + perms (permission efektif)
	 * @return array array(selesai => bool, tahap_berikut => string|NULL)
	 */
	public function decide($id, array $decision, array $approver)
	{
		$this->_validate_decision($decision, $approver);
		return $this->_transaction(function () use ($id, $decision, $approver) {
			$request = $this->_lock_pending($id, $approver['perms']);
			$this->_record_decision($request, $decision, $approver);
			return $this->_advance($request, $decision, $approver['id']);
		}, 'Gagal menyimpan keputusan.');
	}

	protected function _validate_decision(array $decision, array $approver)
	{
		$verdict = $decision['keputusan'];
		if ( ! in_array($verdict, self::DECISIONS, TRUE)) $this->_conflict('Keputusan tidak dikenal.');
		if ($verdict === 'Ditolak' && mb_strlen(trim((string) $decision['alasan'])) < 5) $this->_conflict('Alasan penolakan wajib diisi (minimal 5 karakter).');
		if ($verdict === 'Disetujui' && empty($approver['ttd_file'])) $this->_conflict('Unggah tanda tangan Anda terlebih dahulu sebelum menyetujui surat.');
	}

	/** Surat yang menunggu tahap milik pengguna (dalam wilayahnya), dikunci sampai transaksi selesai */
	protected function _lock_pending($id, array $perms)
	{
		$this->db->select('id, nomor, status, tahap, jalur')->where('id', (int) $id);
		$this->where_store('store_id');
		$request = $this->_get_for_update('stock_requests');
		if ( ! $request) $this->_conflict('Surat permohonan tidak ditemukan.');
		if ($request['status'] !== 'Menunggu') $this->_conflict('Surat '.$request['nomor'].' sudah '.strtolower($request['status']).' sebelumnya.');
		$perm = isset(self::STEP_PERMS[$request['tahap']]) ? self::STEP_PERMS[$request['tahap']] : NULL;
		if ( ! $perm || ! in_array($perm, $perms, TRUE)) $this->_conflict('Surat '.$request['nomor'].' sedang '.strtolower(self::status_label($request)).' — bukan tahap Anda.');
		return $request;
	}

	protected function _record_decision(array $request, array $decision, array $approver)
	{
		$approved = $decision['keputusan'] === 'Disetujui';
		$this->db->insert('stock_request_approvals', array(
			'request_id' => (int) $request['id'], 'tahap' => $request['tahap'], 'user_id' => (int) $approver['id'], 'keputusan' => $decision['keputusan'],
			'alasan' => $approved ? NULL : trim($decision['alasan']), 'ttd_file' => $approved ? $approver['ttd_file'] : NULL, 'waktu' => date('Y-m-d H:i:s'),
		));
	}

	/** Lanjut ke tahap berikut, atau selesai (ditolak / tahap terakhir disetujui) */
	protected function _advance(array $request, array $decision, $user_id)
	{
		$next = $decision['keputusan'] === 'Disetujui' ? self::next_step($request['jalur'], $request['tahap']) : NULL;
		$fields = $next === NULL ? $this->_closing_fields($decision, $user_id) : array('tahap' => $next);
		$this->db->where('id', (int) $request['id'])->update('stock_requests', $fields);
		return array('selesai' => $next === NULL, 'tahap_berikut' => $next);
	}

	protected function _closing_fields(array $decision, $user_id)
	{
		return array('status' => $decision['keputusan'], 'tahap' => NULL, 'diputuskan_oleh' => (int) $user_id, 'diputuskan_pada' => date('Y-m-d H:i:s'),
			'alasan_penolakan' => $decision['keputusan'] === 'Ditolak' ? trim($decision['alasan']) : NULL);
	}

	/**
	 * Tanda tangan pihak toko (tahap terakhir jalur produk jual). Hanya BA pemilik surat (atau Admin).
	 *
	 * @param array $signer    akun yang menyimpan (id, role)
	 * @param array $signature nama, jabatan, file (hasil Signature::save_canvas)
	 */
	public function sign_store($id, array $signer, array $signature)
	{
		$this->_transaction(function () use ($id, $signer, $signature) {
			$request = $this->_lock_awaiting_store($id, $signer);
			$fields  = $this->_store_signature_fields($request, $signer, $signature); // dihitung dulu: berisi query, jangan di tengah rantai where()->update()
			$this->db->where('id', (int) $request['id'])->update('stock_requests', $fields);
		}, 'Gagal menyimpan tanda tangan toko.');
	}

	protected function _lock_awaiting_store($id, array $signer)
	{
		$this->db->select('id, nomor, ba_id, status, tahap')->where('id', (int) $id);
		$request = $this->_get_for_update('stock_requests');
		if ( ! $request || ($signer['role'] !== 'admin' && (int) $request['ba_id'] !== (int) $signer['id'])) $this->_conflict('Surat permohonan tidak ditemukan.');
		if ($request['status'] !== 'Menunggu' || $request['tahap'] !== 'TOKO') $this->_conflict('Surat '.$request['nomor'].' tidak sedang menunggu tanda tangan toko.');
		return $request;
	}

	/** Surat selesai; pemutus = Admin Wilayah yang menyetujui tahap sebelumnya */
	protected function _store_signature_fields(array $request, array $signer, array $signature)
	{
		$aw  = $this->db->select('user_id')->where(array('request_id' => (int) $request['id'], 'tahap' => 'AW'))->get('stock_request_approvals')->row();
		$now = date('Y-m-d H:i:s');
		$position = trim((string) $signature['jabatan']);
		return array('status' => 'Disetujui', 'tahap' => NULL, 'ttd_toko_file' => $signature['file'], 'ttd_toko_nama' => trim($signature['nama']),
			'ttd_toko_jabatan' => $position !== '' ? $position : NULL, 'ttd_toko_pada' => $now,
			'diputuskan_oleh' => $aw ? (int) $aw->user_id : (int) $signer['id'], 'diputuskan_pada' => $now);
	}

	protected function _conflict($message)
	{
		throw new Domain_exception($message, array(), array(), 409);
	}

	/* ------------------------------------------------------------------
	 * Penanggung jawab
	 * ------------------------------------------------------------------ */

	/**
	 * Penanggung jawab tiap tahap untuk kota toko: array('TL' => [array(nama, email)...], 'MR' => [...], 'AW' => [...]).
	 * Team Leader: kota toko. Manager Retail: kota toko, atau nasional bila tanpa kota. Admin Wilayah: provinsi kota toko.
	 */
	public function approvers($kota_id)
	{
		$area = array('kota_id' => (int) $kota_id, 'provinsi_kode' => $this->db->select('provinsi_kode')->get_where('cities', array('id' => (int) $kota_id))->row('provinsi_kode'));
		$approvers = array('TL' => array(), 'MR' => array(), 'AW' => array());
		foreach ($this->_approver_accounts() as $user)
		{
			$step = array_search($user['kode'], self::STEP_ROLES, TRUE);
			if ($this->_covers($step, $user, $area)) $approvers[$step][] = array('nama' => $user['nama_lengkap'], 'email' => $user['email']);
		}
		return $approvers;
	}

	protected function _approver_accounts()
	{
		return $this->db->select('u.nama_lengkap, u.email, u.kota_id, u.provinsi_kode, ro.kode')->from('users u')->join('roles ro', 'ro.id = u.role_id')
			->where('u.status_aktif', 1)->where_in('ro.kode', array_values(self::STEP_ROLES))->order_by('u.id')->get()->result_array();
	}

	/** Apakah akun pemegang $step bertanggung jawab atas toko di $area (kota_id, provinsi_kode)? */
	protected function _covers($step, array $user, array $area)
	{
		if ($step === 'AW') return $area['provinsi_kode'] !== NULL && $user['provinsi_kode'] === $area['provinsi_kode'];
		return (int) $user['kota_id'] === $area['kota_id'] || ($step === 'MR' && $user['kota_id'] === NULL);
	}

	/** Baris "Kepada" di surat: tiap tahap penyetuju dengan nama penanggung jawabnya */
	public function addressees(array $request)
	{
		$lines = array();
		foreach (array_diff(self::STEPS[$request['jalur']], array('TOKO')) as $step)
		{
			$names   = array_column($request['penanggung'][$step], 'nama');
			$lines[] = $this->_addressee_title($step, $request).($names ? ' ('.implode(', ', $names).')' : ' (diwakili Admin Primaderma)');
		}
		return $lines;
	}

	protected function _addressee_title($step, array $request)
	{
		if ($step === 'AW') return 'Admin Wilayah '.($request['nama_provinsi'] ?: $request['nama_kota']);
		return self::STEP_LABELS[$step].($step === 'MR' ? '' : ' Wilayah '.$request['nama_kota']);
	}
}
