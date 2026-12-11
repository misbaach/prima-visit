<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once __DIR__.'/Ufi_feed.php';

/**
 * Karyawan pabrik → akun Prima Field (dipanggil Ufi_sync_model, jenis 'karyawan'). Keputusan pengguna 2 Des 2026:
 * akun dibuat & dinonaktifkan otomatis, pabrik menang untuk nama, peran & status aktif.
 * - Dicocokkan lewat EMAIL kantor (kode karyawan dari vendor masih kosong; bila kelak terisi, ikut disimpan di kode_pabrik).
 * - Peran dari jabatan (ROLES); jabatan lain dilewati & dilaporkan. Akun Admin TIDAK PERNAH diubah atau dinonaktifkan,
 *   begitu pula akun berperan Primaderma Center (Role::PDC, migrasi 068 — dibuat manual, bukan dari jabatan pabrik).
 * - Akun baru: kata sandi acak + wajib diganti; Admin membagikannya lewat Pengguna → Reset sandi. Kota tugas diatur Admin
 *   (API tidak memberikannya); kota, no. HP, tanda tangan & PIN akun lama tidak pernah disentuh sinkron.
 * - Akun tertaut yang tidak ada lagi di jawaban API dinonaktifkan, kecuali separuh atau lebih hilang (jawaban diduga tidak lengkap).
 * - Setelah sinkron, status aktif toko dihitung ulang (BA dinonaktifkan pabrik → tokonya bisa ikut nonaktif).
 *
 * @property User_model           $user_model
 * @property Remember_token_model $remember_token_model
 * @property Store_ba_model       $store_ba_model
 */
class Ufi_employee_model extends MY_Model implements Ufi_feed {

	const ROLES     = array('BEAUTY ADVISOR' => Role::BA, 'TEAM LEADER BA' => Role::TL, 'SALES MANAGER BA' => Role::MANAGER_RETAIL);
	const PUBLISHED = 'Published';

	/** @var int[] kode role => id */
	protected $roles = array();

	public function endpoint()
	{
		return 'employee';
	}

	public function request_body()
	{
		return array('Publication Status' => self::PUBLISHED);
	}

	/**
	 * @param array $rows hasil API employee: code, name, email, job_title, publication_status
	 * @return array baru, diubah, dinonaktifkan, ditahan, dilewati (alasan => jumlah)
	 */
	public function sync(array $rows)
	{
		if ( ! $rows) throw new RuntimeException('API karyawan mengembalikan 0 karyawan; tidak ada yang diubah.');
		$this->load->model(array('user_model', 'password_model', 'remember_token_model', 'store_ba_model'));
		$this->roles = array_column($this->db->select('id, kode')->get('roles')->result_array(), 'id', 'kode');
		$sum = $this->_transaction(function () use ($rows) {
			$sum  = array('baru' => 0, 'diubah' => 0, 'dinonaktifkan' => 0, 'ditahan' => 0, 'dilewati' => array());
			$seen = array();
			foreach ($rows as $row) $this->_sync_one($row, $sum, $seen);
			$this->_deactivate_missing($seen, $sum);
			return $sum;
		});
		$this->store_ba_model->refresh();
		return $sum;
	}

	public function summary(array $s)
	{
		$text = 'akun baru '.$s['baru'].', diubah '.$s['diubah'].', dinonaktifkan '.$s['dinonaktifkan'];
		foreach ($s['dilewati'] as $why => $n) $text .= ', dilewati '.$n.' ('.$why.')';
		if ($s['baru']) $text .= '. Akun baru: bagikan kata sandi lewat Pengguna → Reset sandi & atur kota tugasnya';
		if ($s['ditahan']) $text .= '. '.$s['ditahan'].' akun tidak ada di jawaban API tetapi TIDAK dinonaktifkan'
			.' (jawaban API diduga tidak lengkap)';
		return $text.'.';
	}

	protected function _sync_one(array $r, array &$sum, array &$seen)
	{
		$emp = $this->_employee($r);
		if (is_string($emp)) return $this->_skip($sum, $emp);
		$user = $this->db->get_where('users', array('email' => $emp['email']))->row_array();
		if ( ! $user && ! $emp['aktif']) return $this->_skip($sum, 'tidak aktif di pabrik');
		$seen[] = $user ? (int) $user['id'] : $this->_create($emp, $sum);
		if ( ! $user) return;
		if ((int) $user['role_id'] === (int) $this->roles[Role::ADMIN]) return $this->_skip($sum, 'akun Admin tidak diubah');
		$pdc = in_array((int) $user['role_id'], $this->_role_ids(Role::PDC), TRUE);
		if ($pdc) return $this->_skip($sum, 'akun Primaderma Center tidak diubah');
		$this->_update($user, $emp, $sum);
	}

	/** @param string[] $codes kode peran → id yang ada di tabel roles. @return int[] */
	protected function _role_ids(array $codes)
	{
		return array_map('intval', array_values(array_intersect_key($this->roles, array_flip($codes))));
	}

	/** @return array|string data karyawan yang sudah dirapikan, atau alasan dilewati */
	protected function _employee(array $r)
	{
		$email = strtolower(trim((string) (isset($r['email']) ? $r['email'] : '')));
		$job   = strtoupper(trim((string) (isset($r['job_title']) ? $r['job_title'] : '')));
		$name  = trim((string) (isset($r['name']) ? $r['name'] : ''));
		if ( ! filter_var($email, FILTER_VALIDATE_EMAIL)) return 'tanpa email';
		if ( ! isset(self::ROLES[$job], $this->roles[self::ROLES[$job]])) return 'jabatan tidak dikenal';
		if ($name === '') return 'tanpa nama';
		$code = trim((string) (isset($r['code']) ? $r['code'] : ''));
		return array(
			'email'   => $email,
			'nama'    => $name,
			'role_id' => (int) $this->roles[self::ROLES[$job]],
			'kode'    => $code !== '' ? $code : NULL,
			'aktif'   => isset($r['publication_status']) && $r['publication_status'] === self::PUBLISHED,
		);
	}

	/** @return int id akun baru */
	protected function _create(array $emp, array &$sum)
	{
		$id = $this->user_model->save_with_password(NULL, array('nama_lengkap' => $emp['nama'], 'email' => $emp['email'],
			'role_id' => $emp['role_id'], 'status_aktif' => 1, 'password' => Password_model::random(12)));
		$this->db->where('id', $id)->update('users', array('dari_pabrik' => 1, 'kode_pabrik' => $emp['kode']));
		$sum['baru']++;
		return $id;
	}

	/** Hanya nama, peran, status & penanda pabrik — kota, no. HP, tanda tangan, PIN tidak disentuh */
	protected function _update(array $user, array $emp, array &$sum)
	{
		$data = array('nama_lengkap' => nama_besar($emp['nama']), 'role_id' => $emp['role_id'], 'status_aktif' => (int) $emp['aktif'])
			+ array('dari_pabrik' => 1) + ($emp['kode'] ? array('kode_pabrik' => $emp['kode']) : array());
		if ( ! array_diff_assoc(array_map('strval', $data), array_map('strval', array_intersect_key($user, $data)))) return;
		$this->db->where('id', (int) $user['id'])->update('users', $data);
		if ( ! $emp['aktif'] && $user['status_aktif']) $this->remember_token_model->delete_all($user['id']);
		$sum['diubah']++;
	}

	/** Akun tertaut (bukan Admin) yang aktif tetapi tidak ada di jawaban API → nonaktif; ditahan bila separuh atau lebih */
	protected function _deactivate_missing(array $seen, array &$sum)
	{
		$base = function () {
			$kept = $this->_role_ids(array_merge(array(Role::ADMIN), Role::PDC));   // Admin & akun PDC tidak dinonaktifkan sinkron
			return $this->db->where('dari_pabrik', 1)->where_not_in('role_id', $kept);
		};
		$linked = $base()->count_all_results('users');
		$query  = $base()->where('status_aktif', 1);
		if ($seen) $query->where_not_in('id', $seen);
		$missing = array_map('intval', array_column($query->select('id')->get('users')->result_array(), 'id'));
		if ($missing && count($missing) * 2 >= $linked) return $sum['ditahan'] = count($missing);
		foreach ($missing as $id) $this->_deactivate($id);
		$sum['dinonaktifkan'] = count($missing);
	}

	protected function _deactivate($id)
	{
		$this->db->where('id', $id)->update('users', array('status_aktif' => 0));
		$this->remember_token_model->delete_all($id);
	}

	protected function _skip(array &$sum, $why)
	{
		$sum['dilewati'][$why] = (isset($sum['dilewati'][$why]) ? $sum['dilewati'][$why] : 0) + 1;
	}
}
