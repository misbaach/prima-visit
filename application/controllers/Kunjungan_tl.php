<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * @property Tl_visit_model     $tl_visit_model
 * @property Master_model       $master_model
 * @property Tl_checklist_model $tl_checklist_model
 * @property Photo_upload       $photo_upload
 */
class Kunjungan_tl extends MY_Controller {

	const PER_PAGE    = 20;
	const EXPORT_HEADER = array('Tanggal', 'Team Leader', 'Toko', 'Retailer', 'Kota', 'Check-in', 'Check-out', 'Durasi', 'Status',
		'Skor (%)', 'Nilai', 'Catatan untuk BA', 'Tindak Lanjut', 'Tenggat');

	protected $read_only_session = array('foto');

	public function __construct()
	{
		parent::__construct();
		$this->load->model(array('tl_visit_model', 'master_model'));
	}

	public function index()
	{
		$this->require_perm('kunjungan_tl.record');
		$period = array('dari' => date('Y-m-d', strtotime('-30 days')), 'sampai' => date('Y-m-d'), 'tl' => $this->user['id']);
		$recent = $this->tl_visit_model->history($period, 8);
		$active = $this->tl_visit_model->active($this->user['id']);
		$this->load->model('tl_checklist_model');
		$this->render('kunjungan_tl/index', array(
			'active'   => $active,
			'stores'   => $this->master_model->visitable_stores(),   // termasuk toko yang belum ada BA (pengajuan TL)
			'sections' => $active ? $this->tl_checklist_model->sections_of($active['id']) : array(),
			'recent'   => array_values(array_filter($recent, function ($v) { return $v['status'] !== Tl_visit_model::RUNNING; })),
		), array('title' => 'Kunjungan Toko', 'active' => 'kunjungan_tl'));
	}

	public function check_in()
	{
		$this->require_perm('kunjungan_tl.record');
		$this->require_post();
		$visit = $this->tl_visit_model->check_in($this->user['id'], (int) $this->input->post('store_id'));
		$this->json_ok('Check-in di '.$visit['toko'].' tercatat pukul '.$visit['check_in'].'.', array('reload' => TRUE));
	}

	/** Simpan satu bagian checklist (jawaban, catatan, foto) pada kunjungan yang sedang berjalan */
	public function simpan_bagian()
	{
		$this->require_perm('kunjungan_tl.record');
		$this->require_post();
		$this->load->model('tl_checklist_model');
		$bagian = input_str($this->input->post('bagian'));
		if ( ! isset(Tl_checklist_model::SECTIONS[$bagian])) return $this->json_error('Bagian checklist tidak dikenal.');
		$saved = $this->_save_section($bagian);
		$judul = Tl_checklist_model::SECTIONS[$bagian]['judul'];
		$this->json_ok('Bagian '.$judul.' tersimpan.', $this->_progress($saved['visit_id'], $bagian));
	}

	public function check_out()
	{
		$this->require_perm('kunjungan_tl.record');
		$this->require_post();
		$visit = $this->tl_visit_model->check_out($this->user['id']);
		$score = $visit['skor'] !== NULL ? ' — skor '.$visit['skor'].'%, nilai '.$visit['nilai'] : '';
		$this->json_ok('Kunjungan di '.$visit['toko'].' selesai pukul '.$visit['check_out'].$score.'.',
			array('redirect' => site_url('kunjungan-tl/lihat/'.$visit['id'])));
	}

	/** Detail kunjungan: TL pemilik, atau pemantau (Manager Retail / Admin) dalam wilayahnya */
	public function lihat($id = 0)
	{
		$visit = $this->_visible_visit($id);
		$this->load->model('tl_checklist_model');
		$this->render('kunjungan_tl/lihat', array('v' => $visit, 'sections' => $this->tl_checklist_model->sections_of($visit['id'])),
			array('title' => 'Kunjungan '.$visit['toko'], 'active' => $this->can('kunjungan_tl.view') ? 'pantau_tl' : 'kunjungan_tl'));
	}

	/** Foto satu bagian checklist — hanya bagi yang boleh melihat kunjungannya */
	public function foto($id = 0, $bagian = '')
	{
		$visit = $this->_visible_visit($id);
		$this->load->library('photo_upload');
		$where = array('visit_id' => $visit['id'], 'bagian' => (string) $bagian);
		$path  = $this->db->select('foto')->get_where('tl_visit_sections', $where)->row('foto');
		$file = $this->photo_upload->path($path);
		if ( ! $file) return $this->_not_found();
		$this->photo_upload->send($file);
	}

	public function pantau()
	{
		$this->require_perm('kunjungan_tl.view');
		$filter = $this->_filters();
		$stats  = $this->tl_visit_model->history_stats($filter);
		$paging = $this->paginate($stats['total'], self::PER_PAGE);
		$this->render('kunjungan_tl/pantau', array(
			'rows'       => $this->tl_visit_model->history($filter, self::PER_PAGE, $paging['offset']),
			'stats'      => $stats, 'total' => $stats['total'], 'f' => $filter,
			'rekap'      => $this->tl_visit_model->summary_per_tl($filter), 'today_tl' => $this->tl_visit_model->today_overview(),
			'tls'        => $this->tl_visit_model->team_leaders(), 'stores' => $this->master_model->stores(),
			'can_export' => $this->can('laporan.export'),
		) + $paging, array('title' => 'Kunjungan Team Leader', 'active' => 'pantau_tl'));
	}

	public function export()
	{
		$this->require_perm('kunjungan_tl.view');
		$this->require_perm('laporan.export');
		$filter = $this->_filters();
		$export = array('file' => 'kunjungan_tl_'.$filter['dari'].'_'.$filter['sampai'], 'header' => self::EXPORT_HEADER,
			'title' => 'Kunjungan TL', 'total' => $this->tl_visit_model->history_stats($filter)['total']);
		$this->stream_xlsx($export, function ($limit, $offset) use ($filter) {
			return array_map(array($this, '_export_row'), $this->tl_visit_model->history($filter, $limit, $offset));
		});
	}

	protected function _export_row(array $v)
	{
		return array($v['tanggal'], $v['tl'], $v['toko'], $v['retailer'], $v['kota'], $v['check_in'], $v['check_out'], $v['durasi'],
			$v['status'], $v['skor'] !== NULL ? (int) $v['skor'] : '', (string) $v['nilai'], (string) ($v['catatan_ba'] ?: $v['catatan']),
			(string) $v['tindak_lanjut'], (string) $v['tenggat']);
	}

	/** Foto baru disimpan dulu; dihapus lagi bila bagian gagal disimpan, foto lama dibuang setelah berhasil */
	protected function _save_section($bagian)
	{
		$this->load->library('photo_upload');
		$file = $this->photo_upload->posted('foto');
		$label = 'Foto '.strtolower(Tl_checklist_model::SECTIONS[$bagian]['judul']);
		$foto  = ! $file ? NULL : $this->_for_field('foto', function () use ($file, $label) {
			return $this->photo_upload->save($file, 'kunjungan', $label);
		});
		$input = array('jawaban' => (array) $this->input->post('jawaban'), 'catatan' => $this->input->post('catatan'), 'foto' => $foto);
		$saved = $this->photo_upload->rollback_on_failure(array($foto), function () use ($bagian, $input) {
			return $this->tl_visit_model->save_section($this->user['id'], $bagian, $input);
		});
		$this->photo_upload->delete($saved['foto_lama']);
		return $saved;
	}

	/** @return array tersimpan (bagian yang sudah disimpan), kurang (judul bagian wajib yang belum), skor sementara, foto_url bagian ini */
	protected function _progress($visit_id, $bagian)
	{
		$sections = $this->tl_checklist_model->sections_of($visit_id);
		$foto     = empty($sections[$bagian]['foto']) ? NULL : site_url('kunjungan-tl/foto/'.(int) $visit_id.'/'.$bagian).'?v='.time();
		return array('tersimpan' => array_keys($sections), 'kurang' => Tl_checklist_model::missing($sections),
			'skor' => Tl_checklist_model::score($sections), 'foto_url' => $foto);
	}

	protected function _visible_visit($id)
	{
		$visit = $this->can('kunjungan_tl.view') ? $this->tl_visit_model->find_visible($id, NULL) : NULL;
		if ( ! $visit && $this->can('kunjungan_tl.record')) $visit = $this->tl_visit_model->find_visible($id, $this->user['id']);
		if ( ! $visit) show_404();
		return $visit;
	}

	protected function _filters()
	{
		$status = input_str($this->input->get('status'));
		return array(
			'dari'   => $this->date_param('dari', date('Y-m-d', strtotime('-13 days'))),
			'sampai' => $this->date_param('sampai', date('Y-m-d')),
			'tl'     => (int) $this->input->get('tl'),
			'toko'   => (int) $this->input->get('toko'),
			'status' => in_array($status, Tl_visit_model::STATUSES, TRUE) ? $status : '',
		);
	}
}
