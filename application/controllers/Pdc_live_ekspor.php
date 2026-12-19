<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Live_export_parser.php';

/**
 * Ekspor bulanan live selling — Tahap 2a (/pdc/live/ekspor, migrasi 085, docs/keputusan/2026-12-18-live-selling-pdc.md §4.4–4.6).
 * BA mengunggah CSV ekspor Seller Center per akun per bulan mulai tanggal kunci (tgl 15 bulan berikutnya): pertama diperiksa
 * & ditampilkan pratinjaunya, lalu disimpan (simpan=1). Unggah: BA yang memegang akun di bulan itu atau pdc.live_settings.
 * Lihat & unduh file: BA tersebut atau pdc.live_verify.
 *
 * @property Pdc_live_export_model  $pdc_live_export_model
 * @property Pdc_live_setting_model $pdc_live_setting_model
 * @property Live_export_file       $live_export_file
 */
class Pdc_live_ekspor extends MY_Controller {

	const PERM = 'pdc.live';

	public function __construct()
	{
		parent::__construct();
		$this->require_perm(self::PERM);
		$this->load->model(array('pdc_live_export_model', 'pdc_live_setting_model'));
		$this->load->library('live_export_file');
	}

	/** POST akun_id, bulan (Y-m), berkas (CSV), simpan (1 = simpan setelah pratinjau) */
	public function unggah()
	{
		$this->require_post();
		$month = input_str($this->input->post('bulan'));
		$this->_check_month($month);
		$akun = $this->pdc_live_setting_model->find_account((int) $this->input->post('akun_id'));
		if ( ! $akun || ! $this->_may_upload($akun['id'], $month))
			throw new Domain_exception('Akun ini bukan tanggung jawab Anda di bulan itu.');
		$this->_check_unlocked($akun['id'], $month);
		$file = $this->_file();
		$x = $this->_for_field('berkas', function () use ($file, $akun, $month) { return $this->_read($file['tmp_name'], $akun, $month); });
		if ($this->input->post('simpan') !== '1') return $this->json_ok('Periksa ringkasan, lalu tekan Simpan ekspor.',
			array('preview' => $this->_preview($akun, $month, $x)));
		$this->_store($file, $akun + array('bulan' => $month), $x);
		$this->json_ok('Ekspor '.$akun['nama_toko'].' '.tanggal_indo($month.'-01', 'bulan').' tersimpan.', array('reload' => TRUE));
	}

	/** Rincian satu unggahan: ringkasan, pencocokan dengan laporan harian, riwayat unggahan */
	public function lihat($id = 0)
	{
		$e = $this->pdc_live_export_model->find($id);
		if ( ! $e || ! $this->_may_view($e)) return $this->_not_found();
		$sessions = $e['platform'] === 'tiktok' ? $this->pdc_live_export_model->sessions($e['id']) : array();
		$this->render('pdc/live_ekspor', array('e' => $e, 'sessions' => $sessions,
			'match' => $this->pdc_live_export_model->match($e, $sessions),
			'history' => $this->pdc_live_export_model->history($e['akun_id'], $e['bulan'])), array('title' => 'Ekspor '.$e['nama_toko'],
			'active' => 'pdc_live',
			'breadcrumbs' => array('Live selling' => 'pdc/live?bulan='.$e['bulan'], 'Ekspor '.$e['nama_toko'] => NULL)));
	}

	/** Unduh file CSV asli */
	public function berkas($id = 0)
	{
		$e = $this->pdc_live_export_model->find($id);
		$file = $e && $this->_may_view($e) ? $this->live_export_file->path($e['berkas']) : NULL;
		if ( ! $file) return $this->_not_found();
		$this->live_export_file->download($file, $e['nama_berkas']);
	}

	protected function _may_upload($akun_id, $month)
	{
		if ($this->can('pdc.live_settings')) return TRUE;
		$held = $this->pdc_live_setting_model->accounts_in_month($this->user['id'], $month);
		return in_array((int) $akun_id, array_map('intval', array_column($held, 'id')), TRUE);
	}

	protected function _may_view(array $e)
	{
		return $this->can('pdc.live_verify') || $this->_may_upload($e['akun_id'], $e['bulan']);
	}

	/** Bulan yang sudah lewat & sudah sampai tanggal kunci */
	protected function _check_month($month)
	{
		if ( ! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) || $month >= date('Y-m'))
			throw new Domain_exception('Ekspor hanya untuk bulan yang sudah lewat.');
		$open = Pdc_live_export_model::unlock_date($month);
		if (date('Y-m-d') < $open) throw new Domain_exception('Ekspor '.tanggal_indo($month.'-01', 'bulan').' baru bisa diunggah mulai '
			.tanggal_indo($open, 'short').' '.substr($open, 0, 4).', agar angka platform (batal & atribusi) sudah stabil.');
	}

	/** Bulan yang sudah diajukan / disetujui (salah satu BA pemegang akun) tidak bisa diunggah ulang (migrasi 086) */
	protected function _check_unlocked($akun_id, $month)
	{
		$this->load->model('pdc_live_review_model');
		foreach ($this->pdc_live_setting_model->holders_in_month($akun_id, $month) as $ba){
			if ($this->pdc_live_review_model->locked($ba, $month))
				throw new Domain_exception('Bulan ini sudah diajukan atau disetujui untuk verifikasi, jadi ekspornya terkunci.');
		}
	}

	/** @return array entri $_FILES berkas yang lolos cek dasar */
	protected function _file()
	{
		$f = isset($_FILES['berkas']['error']) && ! is_array($_FILES['berkas']['error']) ? $_FILES['berkas'] : NULL;
		$error = ! $f || $f['error'] === UPLOAD_ERR_NO_FILE ? 'Pilih file CSV ekspor dari Seller Center.'
			: $this->live_export_file->error($f);
		if ($error) throw new Domain_exception($error, array('berkas' => $error));
		return $f;
	}

	/** Baca & sesuaikan file dengan akun dan bulan; galat format / akun yang salah → Domain_exception */
	protected function _read($tmp, array $akun, $month)
	{
		$x = Live_export_parser::fit(Live_export_parser::parse($tmp), $month);
		$platform = Pdc_live_setting_model::PLATFORMS;
		if ($x['platform'] !== $akun['platform']) throw new Domain_exception('File ini ekspor '.$platform[$x['platform']]
			.', sedangkan akunnya '.$platform[$akun['platform']].'.');
		if ($x['platform'] === 'shopee') $this->_check_shopee($akun, $x['user_id']);
		$taken = $this->pdc_live_export_model->rooms_elsewhere(array_column($x['sesi'], 'room_id'), $akun['id']);
		if ($taken) throw new Domain_exception(count($taken).' sesi di file ini sudah diunggah untuk akun '
			.implode(', ', array_unique($taken)).'. Pastikan akun yang dipilih benar.');
		return $x;
	}

	protected function _check_shopee(array $akun, $user_id)
	{
		if ( ! $akun['shopee_user_id']) throw new Domain_exception('User Id Shopee akun ini belum diisi. Minta Admin PDC mengisinya di'
			.' Pengaturan live (User Id di file: '.$user_id.').');
		if ($akun['shopee_user_id'] !== $user_id) throw new Domain_exception('User Id di file ('.$user_id.') bukan milik '
			.$akun['nama_toko'].' ('.$akun['shopee_user_id'].'). Pastikan file diekspor dari toko yang benar.');
	}

	protected function _preview(array $akun, $month, array $x)
	{
		$e = $akun + $x['ringkasan'] + array('akun_id' => $akun['id'], 'bulan' => $month);
		$active = $this->pdc_live_export_model->active(array($akun['id']), $month);
		return $this->load->view('pdc/_live_ekspor_pratinjau', array('akun' => $akun, 'bulan' => $month, 'x' => $x,
			'match' => $this->pdc_live_export_model->match($e, $x['sesi']), 'replaces' => isset($active[$akun['id']])), TRUE);
	}

	/** Simpan file asli lalu datanya; file dihapus lagi bila penyimpanan data gagal */
	protected function _store(array $file, array $akun, array $x)
	{
		$path = $this->live_export_file->store($file['tmp_name']);
		try{
			$this->pdc_live_export_model->save($x + array('akun_id' => $akun['id'], 'bulan' => $akun['bulan'], 'berkas' => $path,
				'nama_berkas' => mb_substr((string) $file['name'], 0, 150), 'diunggah_oleh' => $this->user['id']));
		}
		catch (Throwable $err){
			$this->live_export_file->delete($path);
			throw $err;
		}
	}
}
