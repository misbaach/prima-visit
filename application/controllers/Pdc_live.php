<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Live selling BA PDC — Tahap 1 laporan harian (/pdc/live, migrasi 084, docs/keputusan/2026-12-18-live-selling-pdc.md §4.3).
 * BA melapor tiap sesi (akun, jam mulai, durasi, foto layar "Live Berakhir", omzet sementara) untuk akun yang dipegangnya;
 * durasi harian dibandingkan dengan target BA (kurang = peringatan). Pemegang pdc.live_verify melihat ringkasan semua BA.
 *
 * @property Pdc_live_model           $pdc_live_model
 * @property Pdc_live_setting_model   $pdc_live_setting_model
 * @property Photo_upload             $photo_upload
 * @property Pdc_live_review_model    $pdc_live_review_model
 * @property Pdc_live_incentive_model $pdc_live_incentive_model
 */
class Pdc_live extends MY_Controller {

	const PERM   = 'pdc.live';
	const MONTHS = 13;
	const LATE_SECONDS = 600;   // jam selesai boleh sedikit melewati jam server (jam HP berbeda)

	public function __construct()
	{
		parent::__construct();
		$this->require_perm(self::PERM);
		$this->load->model(array('pdc_live_model', 'pdc_live_setting_model'));
	}

	/** GET bulan (Y-m), ba (pemegang pdc.live_verify) */
	public function index()
	{
		$month = $this->month_param('bulan', self::MONTHS);
		$ba    = $this->can('pdc.live_verify') ? (int) $this->input->get('ba') : (int) $this->user['id'];
		if ( ! $ba) return $this->render('pdc/live_tim', $this->_base($month) + $this->pdc_live_model->recap($month),
			array('title' => 'Live selling', 'active' => 'pdc_live'));
		$this->_detail($ba, $month);
	}

	/** POST id (0 = baru), akun_id, mulai (Y-m-d\TH:i), jam, menit, detik, omzet, catatan, foto, tetap (abaikan "mungkin ganda") */
	public function simpan()
	{
		$this->require_post();
		$data = array('omzet' => preg_replace('/\D/', '', input_str($this->input->post('omzet')))) + $this->input->post();
		if ( ! $this->validate($this->_rules(), $data)) return;
		$id  = (int) $this->input->post('id');
		$old = $id ? $this->_own($id) : NULL;
		$d   = $this->_input($data);
		$this->_check_open($d['mulai'], $old);
		$this->_check($d, $old);
		$this->_store($id, $d, $old);
		$this->json_ok('Laporan live '.tanggal_indo(substr($d['mulai'], 0, 10), 'short').' tersimpan.', array('reload' => TRUE));
	}

	/** POST id — hanya laporan sendiri */
	public function hapus()
	{
		$this->require_post();
		$s = $this->_own((int) $this->input->post('id'));
		$this->_check_open($s['mulai']);
		$this->pdc_live_model->delete($s['id']);
		$this->load->library('photo_upload');
		$this->photo_upload->delete($s['foto']);
		$this->json_ok('Laporan live dihapus.', array('reload' => TRUE));
	}

	/** Foto layar laporan: pelapor sendiri atau pemegang pdc.live_verify */
	public function foto($id = 0)
	{
		$s = $this->pdc_live_model->find($id);
		if ( ! $s || ((int) $s['user_id'] !== (int) $this->user['id'] && ! $this->can('pdc.live_verify'))) return $this->_not_found();
		$this->load->library('photo_upload');
		$file = $this->photo_upload->path($s['foto']);
		if ( ! $file) return $this->_not_found();
		$this->photo_upload->send($file);
	}

	protected function _detail($ba, $month)
	{
		$own  = $ba === (int) $this->user['id'];
		$name = $own ? $this->user['nama_lengkap']
			: $this->db->select('nama_lengkap')->get_where('users', array('id' => $ba))->row('nama_lengkap');
		if ($name === NULL) show_404();
		$page = array('title' => $own ? 'Live selling' : $name, 'active' => 'pdc_live');
		if ( ! $own) $page['breadcrumbs'] = array('Live selling' => 'pdc/live?bulan='.$month, $name => NULL);
		$review = $this->_review($ba, $month);
		$locked = $review && in_array($review['status'], Pdc_live_review_model::LOCKED, TRUE);
		$this->render('pdc/live', $this->_base($month) + array('ba' => array('id' => $ba, 'nama' => $name), 'own' => $own,
			'days' => $this->pdc_live_model->days($ba, $month), 'sessions' => $this->pdc_live_model->sessions($ba, $month),
			'target' => $this->pdc_live_setting_model->target_now($ba), 'exports' => $this->_exports($ba, $month),
			'review' => $review, 'locked' => $locked, 'can_upload' => ! $locked && ($own || $this->can('pdc.live_settings')),
			'can_verify' => $this->can('pdc.live_verify'),
			'accounts' => $own ? $this->pdc_live_setting_model->accounts_of($ba) : array()), $page);
	}

	/** Ekspor bulanan per akun (Tahap 2a, migrasi 085) — hanya untuk bulan yang sudah lewat; NULL untuk bulan berjalan */
	protected function _exports($ba, $month)
	{
		if ($month >= date('Y-m')) return NULL;
		$this->load->model('pdc_live_export_model');
		return $this->pdc_live_export_model->overview($ba, $month);
	}

	/** Verifikasi bulan (Tahap 2b, migrasi 086): status, riwayat & insentif (Tahap 3, migrasi 097); NULL untuk bulan berjalan */
	protected function _review($ba, $month)
	{
		$this->load->model(array('pdc_live_review_model', 'pdc_live_incentive_model'));
		if ($month >= date('Y-m')) return NULL;
		return array('status' => $this->pdc_live_review_model->status($ba, $month),
			'history' => $this->pdc_live_review_model->history($ba, $month),
			'insentif' => $this->pdc_live_incentive_model->of($ba, $month));
	}

	/** Laporan di bulan yang sudah diajukan / disetujui tidak bisa ditambah, diubah, atau dihapus */
	protected function _check_open($mulai, array $old = NULL)
	{
		$this->load->model('pdc_live_review_model');
		$months = array_unique(array(substr($mulai, 0, 7), $old ? substr($old['mulai'], 0, 7) : substr($mulai, 0, 7)));
		foreach ($months as $m) if ($this->pdc_live_review_model->locked($this->user['id'], $m))
			throw new Domain_exception('Laporan '.tanggal_indo($m.'-01', 'bulan').' sudah diajukan atau disetujui, jadi terkunci.',
				array('mulai' => 'Bulan ini terkunci untuk verifikasi.'));
	}

	protected function _base($month)
	{
		return array('bulan' => $month, 'months' => self::month_options(self::MONTHS), 'can_settings' => $this->can('pdc.live_settings'));
	}

	protected function _rules()
	{
		return array(
			'akun_id' => array('Akun live', 'required|is_natural_no_zero'),
			'mulai'   => array('Jam mulai', 'required|callback__datetime'),
			'jam'     => array('Jam', 'is_natural|less_than_equal_to[24]'),
			'menit'   => array('Menit', 'is_natural|less_than[60]'),
			'detik'   => array('Detik', 'is_natural|less_than[60]'),
			'omzet'   => array('Omzet sementara', 'is_natural|max_length[12]'),
			'catatan' => array('Catatan', 'trim|max_length[255]'),
		);
	}

	protected function _input(array $p)
	{
		$p += array('jam' => 0, 'menit' => 0, 'detik' => 0, 'omzet' => '', 'catatan' => '');
		return array('akun_id' => (int) $p['akun_id'], 'user_id' => (int) $this->user['id'],
			'mulai' => str_replace('T', ' ', substr($p['mulai'], 0, 16)).':00',
			'durasi_detik' => (int) $p['jam'] * 3600 + (int) $p['menit'] * 60 + (int) $p['detik'],
			'omzet_sementara' => $p['omzet'] === '' ? NULL : (int) $p['omzet'], 'catatan' => trim((string) $p['catatan']) ?: NULL);
	}

	/** Durasi wajar, sesi sudah selesai, akun dipegang BA pada tanggal sesi, dan bukan laporan ganda (kecuali tetap=1) */
	protected function _check(array $d, array $old = NULL)
	{
		$secs = $d['durasi_detik'];
		if ($secs < 1 || $secs > Pdc_live_model::MAX_SECONDS)
			throw new Domain_exception('Durasi tidak valid.', array('jam' => 'Isi durasi live (paling lama 24 jam).'));
		if (strtotime($d['mulai']) + $secs > time() + self::LATE_SECONDS)
			throw new Domain_exception('Sesi belum selesai.', array('mulai' => 'Jam mulai ditambah durasi melewati waktu sekarang.'));
		$akun = $this->pdc_live_setting_model->find_account($d['akun_id']);
		$host = $akun ? $this->pdc_live_setting_model->host_on($akun['id'], substr($d['mulai'], 0, 10)) : NULL;
		if ( ! $akun || ! $akun['aktif'] || $host !== $d['user_id'])
			throw new Domain_exception('Akun ini bukan tanggung jawab Anda pada tanggal tersebut.',
				array('akun_id' => 'Pilih akun yang Anda pegang.'));
		$dup = $this->_duplicate($d, $old);
		if ($dup) throw new Domain_exception('Sudah ada laporan sesi pukul '.jam($dup['mulai'])
			.' di akun ini. Tekan Simpan sekali lagi bila memang sesi berbeda.', array(), array('ganda' => TRUE));
	}

	/** Laporan lain berjam mulai berdekatan; tidak dicek bila tetap=1 atau saat mengubah tanpa mengganti akun / jam mulai */
	protected function _duplicate(array $d, array $old = NULL)
	{
		$moved = ! $old || $old['mulai'] !== $d['mulai'] || (int) $old['akun_id'] !== $d['akun_id'];
		if ($this->input->post('tetap') === '1' || ! $moved) return NULL;
		return $this->pdc_live_model->duplicate($d['akun_id'], $d['mulai'], $old ? $old['id'] : 0);
	}

	/** Foto wajib untuk laporan baru; saat mengubah, foto baru menggantikan foto lama */
	protected function _store($id, array $d, array $old = NULL)
	{
		$this->load->library('photo_upload');
		$file = $this->photo_upload->posted('foto');
		if ( ! $file && ! $id)
			throw new Domain_exception('Foto layar wajib dilampirkan.', array('foto' => 'Lampirkan foto layar "Live Berakhir".'));
		$foto = $file ? $this->_for_field('foto', function () use ($file) {
			return $this->photo_upload->save($file, 'live', 'Foto layar live');
		}) : NULL;
		$this->photo_upload->rollback_on_failure(array($foto), function () use ($id, $d, $foto) {
			return $this->pdc_live_model->save($id, $d + array('foto' => $foto));
		});
		if ($foto && $old) $this->photo_upload->delete($old['foto']);
	}

	/** @return array laporan milik pengguna ini, atau 404 */
	protected function _own($id)
	{
		$s = $this->pdc_live_model->find($id);
		if ( ! $s || (int) $s['user_id'] !== (int) $this->user['id'])
			throw new Domain_exception('Laporan tidak ditemukan.', array(), array(), 404);
		return $s;
	}

	public function _datetime($value)
	{
		$t  = DateTime::createFromFormat('Y-m-d\TH:i', substr((string) $value, 0, 16));
		$ok = $t && $t->format('Y-m-d\TH:i') === substr((string) $value, 0, 16);
		if ( ! $ok) $this->form_validation->set_message('_datetime', 'Jam mulai tidak valid.');
		return $ok;
	}
}
