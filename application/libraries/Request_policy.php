<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Siapa boleh apa terhadap satu surat permohonan (Langkah 2 rencana refactor, temuan F8).
 * Class PHP murni: tanpa get_instance() & tanpa memuat model — semua masukan lewat parameter, jadi mudah diuji.
 * $user = akun yang sedang masuk (id, role), $perms = permission efektif (Permission_model::effective).
 * Request_approval_model harus sudah dimuat pemanggil (konstanta STEP_PERMS).
 */
class Request_policy {

	/** Angka kewajaran tester (Tester_audit_model): penyetuju (TL / MR) & Admin, tidak untuk BA */
	public function can_audit(array $user, array $perms)
	{
		return (bool) array_intersect(array_values(Request_approval_model::STEP_PERMS), $perms) || $user['role'] === 'admin';
	}

	/** Nama ekspedisi & no. resi diisi / diubah selama kiriman ekspedisi belum diterima */
	public function can_edit_resi(array $request, array $user, array $perms)
	{
		$open = $request['status'] === 'Disetujui' && $request['cara_kirim'] === 'Ekspedisi' && ! $request['diterima_pada'];
		return $open && (in_array('permohonan.approve_mr', $perms, TRUE) || $user['role'] === 'admin');
	}

	/** Pencatat penerimaan: BA pemohon atau Admin (mewakili); surat Tester & Sample juga Team Leader (sering mengantar sendiri) */
	public function can_receive(array $request, array $user, array $perms)
	{
		if ($request['status'] !== 'Disetujui' || $request['diterima_pada']) return FALSE;
		return $request['ba_id'] === (int) $user['id'] || $user['role'] === 'admin' || ($request['jalur'] === 'standar' && in_array('permohonan.approve', $perms, TRUE));
	}

	/** Saat surat menunggu Manager Retail: BA pemohon, Team Leader, atau Admin boleh mengirim link TTD ke MR */
	public function can_link(array $request, array $user, array $perms)
	{
		$step = $request['status'] === 'Menunggu' && $request['tahap'] === 'MR';   // = Approval_link_model::STEP (model belum dimuat)
		return $step && ($request['ba_id'] === (int) $user['id'] || in_array('permohonan.approve', $perms, TRUE) || $user['role'] === 'admin');
	}
}
