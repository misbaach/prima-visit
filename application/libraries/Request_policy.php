<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Siapa boleh apa terhadap satu surat permohonan (Langkah 2 rencana refactor, temuan F8).
 * Class PHP murni: tanpa get_instance() & tanpa memuat model — semua masukan lewat parameter, jadi mudah diuji.
 * $user = akun yang sedang masuk (id, role), $perms = permission efektif (Permission_model::effective).
 * Request_approval_model harus sudah dimuat pemanggil (konstanta STEP_PERMS).
 * Hanya permission, tanpa pengecekan role (F2): permission yang dicabut dari Admin benar-benar berlaku. Admin memegang
 * permohonan.approve / approve_mr / receive_any secara bawaan (config/access.php).
 */
class Request_policy {

	/** Angka kewajaran tester (Tester_audit_model): pemegang izin validasi (TL / MR, Admin bawaan), tidak untuk BA */
	public function can_audit(array $perms)
	{
		return (bool) array_intersect(array_values(Request_approval_model::STEP_PERMS), $perms);
	}

	/** Nama ekspedisi & no. resi diisi / diubah selama kiriman ekspedisi belum diterima */
	public function can_edit_resi(array $request, array $perms)
	{
		$open = $request['status'] === Stock_request_model::APPROVED && $request['cara_kirim'] === 'Ekspedisi' && ! $request['diterima_pada'];
		return $open && in_array('permohonan.approve_mr', $perms, TRUE);
	}

	/**
	 * Pencatat penerimaan: BA pemohon, pemegang permohonan.receive_any (Admin bawaan — mewakili, keputusan D2), atau
	 * untuk surat Tester & Sample juga Team Leader (sering mengantar sendiri)
	 */
	public function can_receive(array $request, array $user, array $perms)
	{
		$open = $request['status'] === Stock_request_model::APPROVED && ! $request['diterima_pada'];
		if ( ! $open || $request['jalur'] === 'tl') return FALSE;   // jalur tl: setelah dialokasikan TL (PR 3B)
		$tl = $request['jalur'] === 'standar' && in_array('permohonan.approve', $perms, TRUE);
		return $request['ba_id'] === (int) $user['id'] || in_array('permohonan.receive_any', $perms, TRUE) || $tl;
	}

	/** Surat stok TL (migrasi 126): BA pemohon membatalkan selama belum disetujui Team Leader */
	public function can_cancel(array $request, array $user)
	{
		$open = $request['jalur'] === 'tl' && $request['status'] === Stock_request_model::PENDING && $request['tahap'] === 'TL';
		return $open && $request['ba_id'] === (int) $user['id'];
	}

	/** Saat surat menunggu Manager Retail: BA pemohon, Team Leader, atau Admin boleh mengirim link TTD ke MR */
	public function can_link(array $request, array $user, array $perms)
	{
		$step = $request['status'] === Stock_request_model::PENDING && $request['tahap'] === 'MR';   // = Approval_link_model::STEP (model belum dimuat)
		return $step && ($request['ba_id'] === (int) $user['id'] || in_array('permohonan.approve', $perms, TRUE));
	}
}
