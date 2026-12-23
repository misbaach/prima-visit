<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Verifikasi bulanan live selling — Tahap 2b (/pdc/live/verifikasi, migrasi 086, docs/keputusan/2026-12-18-live-selling-pdc.md §4.7).
 * BA mengajukan bulannya setelah tanggal kunci & semua ekspor akunnya terunggah; Supervisor (pdc.live_verify) menyetujui atau
 * mengembalikan dengan catatan; Admin PDC (pdc.live_settings) bisa membuka kunci bulan yang sudah disetujui. Rekap Excel per BA
 * termasuk insentif (Tahap 3, migrasi 097: final bila disetujui, selain itu perkiraan).
 *
 * @property Pdc_live_model          $pdc_live_model
 * @property Pdc_live_review_model   $pdc_live_review_model
 * @property Pdc_live_export_model   $pdc_live_export_model
 * @property Pdc_live_setting_model  $pdc_live_setting_model
 */
class Pdc_live_verifikasi extends MY_Controller {

	const PERM  = 'pdc.live';
	const PERMS = array('ajukan' => 'pdc.live', 'setujui' => 'pdc.live_verify', 'kembalikan' => 'pdc.live_verify',
		'buka' => 'pdc.live_settings');
	const NOTE_REQUIRED = array('kembalikan', 'buka');

	public function __construct()
	{
		parent::__construct();
		$this->require_perm(self::PERM);
		$this->load->model(array('pdc_live_review_model', 'pdc_live_export_model', 'pdc_live_setting_model'));
	}

	/** POST aksi (ajukan | setujui | kembalikan | buka), ba (id BA; ajukan = diri sendiri), bulan (Y-m), catatan */
	public function simpan()
	{
		$this->require_post();
		$aksi  = input_str($this->input->post('aksi'));
		$month = input_str($this->input->post('bulan'));
		if ( ! isset(self::PERMS[$aksi])) throw new Domain_exception('Tindakan tidak dikenal.');
		$this->require_perm(self::PERMS[$aksi]);
		$d = array('aksi' => $aksi, 'catatan' => trim(input_str($this->input->post('catatan'))), 'oleh' => (int) $this->user['id'],
			'ba' => $aksi === 'ajukan' ? (int) $this->user['id'] : (int) $this->input->post('ba'));
		$this->_check($d, $month);
		$this->pdc_live_review_model->act($d['ba'], $month, $d);
		$this->json_ok('Bulan '.tanggal_indo($month.'-01', 'bulan').': '.strtolower(Pdc_live_review_model::ACTIONS[$aksi]).'.',
			array('reload' => TRUE));
	}

	/** GET bulan (Y-m) — rekap Excel per BA (pemegang pdc.live_verify) */
	public function rekap()
	{
		$this->require_perm('pdc.live_verify');
		$month = $this->month_param('bulan', 13);
		$this->load->model('pdc_live_model');
		$recap = $this->pdc_live_model->recap($month);
		$rows  = array_map(function ($r) use ($month) { return $this->_recap_row($month, $r); }, $recap['rows']);
		if ($recap['tanpa_ba']) $rows[] = $this->_recap_row($month, array('nama_lengkap' => '(Tanpa BA)', 'final' => $recap['tanpa_ba']));
		$this->xlsx('rekap-live-'.$month, array('Bulan', 'BA', 'Status verifikasi', 'Hari live', 'Sesi', 'Total durasi (menit)',
			'Hari kurang target', 'Omzet sementara', 'Omzet final Shopee', 'Omzet final TikTok', 'Omzet final total', 'Pesanan',
			'Status insentif', 'Rumus berlaku sejak', 'Insentif omzet', 'Bonus tingkat', 'Insentif jam live', 'Insentif total'),
			$rows, 'Rekap live');
	}

	/** Bulan sudah lewat, bukan bulan sendiri (selain ajukan), catatan wajib untuk kembalikan / buka, syarat ajukan */
	/** @param array $d aksi, ba, catatan, oleh */
	protected function _check(array $d, $month)
	{
		if ( ! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) || $month >= date('Y-m'))
			throw new Domain_exception('Verifikasi hanya untuk bulan yang sudah lewat.');
		if ($d['aksi'] !== 'ajukan' && $d['ba'] === $d['oleh'])
			throw new Domain_exception('Bulan Anda sendiri diverifikasi oleh orang lain.');
		if (in_array($d['aksi'], self::NOTE_REQUIRED, TRUE) && $d['catatan'] === '')
			throw new Domain_exception('Tulis catatan alasannya.', array('catatan' => 'Catatan wajib diisi.'));
		if (mb_strlen($d['catatan']) > 255)
			throw new Domain_exception('Catatan terlalu panjang.', array('catatan' => 'Paling banyak 255 karakter.'));
		if ($d['aksi'] === 'ajukan') $this->_check_ready($d['ba'], $month);
	}

	/** Ajukan: sudah tanggal kunci, BA memegang akun di bulan itu, dan tiap akunnya sudah punya ekspor aktif */
	protected function _check_ready($ba, $month)
	{
		$open = Pdc_live_export_model::unlock_date($month);
		if (date('Y-m-d') < $open)
			throw new Domain_exception('Bulan ini baru bisa diajukan mulai '.tanggal_indo($open, 'short').' '.substr($open, 0, 4).'.');
		$accounts = $this->pdc_live_setting_model->accounts_in_month($ba, $month);
		if ( ! $accounts) throw new Domain_exception('Tidak ada akun live yang Anda pegang di bulan ini.');
		$active  = $this->pdc_live_export_model->active(array_column($accounts, 'id'), $month);
		$missing = array_filter($accounts, function ($a) use ($active) { return ! isset($active[$a['id']]); });
		if ($missing)
			throw new Domain_exception('Unggah dulu ekspor bulanan akun: '.implode(', ', array_column($missing, 'nama_toko')).'.');
	}

	/** Satu baris Excel rekap; $r baris recap() atau baris "(Tanpa BA)" (hanya nama & final) */
	protected function _recap_row($month, array $r)
	{
		$r += array('status' => NULL, 'hari' => NULL, 'sesi' => NULL, 'detik' => NULL, 'kurang' => NULL, 'omzet' => NULL);
		$f = $r['final'] ?: array('shopee' => NULL, 'tiktok' => NULL, 'total' => NULL, 'pesanan' => NULL);
		return array_merge(array(tanggal_indo($month.'-01', 'bulan'), $r['nama_lengkap'],
			$r['status'] ? Pdc_live_review_model::LABELS[$r['status']] : '', $r['hari'], $r['sesi'],
			$r['detik'] === NULL ? NULL : (int) round($r['detik'] / 60), $r['kurang'], $r['omzet'],
			$f['shopee'], $f['tiktok'], $f['total'], $f['pesanan']), self::_incentive_cells($r));
	}

	/** 6 kolom insentif (Tahap 3, migrasi 097); kosong untuk bulan berjalan & baris "(Tanpa BA)" */
	protected static function _incentive_cells(array $r)
	{
		$x = isset($r['insentif']) ? $r['insentif'] : NULL;
		if ( ! $x) return array_fill(0, 6, NULL);
		$since = $x['aturan'] ? tanggal_indo($x['aturan']['berlaku_sejak'].'-01', 'bulan') : NULL;
		$money = $x['aturan'] ? array($x['omzet'], $x['tingkat'], $x['jam'], $x['total']) : array(NULL, NULL, NULL, NULL);
		return array_merge(array(Pdc_live_incentive_model::LABELS[$x['status']], $since), $money);
	}
}
