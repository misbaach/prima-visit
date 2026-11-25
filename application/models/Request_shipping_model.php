<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Cara kirim surat Tester & Sample (migrasi 047, 053), dipilih Manager Retail saat menyetujui (tahap terakhir):
 * jasa ekspedisi (nama ekspedisi & no. resi opsional) atau diantar sendiri oleh Team Leader / Manager Retail / driver pabrik.
 * Nama ekspedisi & no. resi boleh diisi / diubah belakangan oleh Manager Retail atau Admin selama kiriman belum dicatat diterima.
 */
class Request_shipping_model extends MY_Model {

	const CARA = array('Ekspedisi' => 'Jasa ekspedisi', 'Antar' => 'Diantar sendiri');
	const PENGANTAR = array('TL' => 'Team Leader', 'MR' => 'Manager Retail', 'Driver' => 'Driver pabrik');
	/** Saran nama ekspedisi (boleh diketik bebas) */
	const EKSPEDISI = array('Pandu', 'JNE', 'J&T Express', 'SiCepat', 'AnterAja', 'Pos Indonesia', 'TIKI', 'Lion Parcel');
	const RESI_PATTERN = '/^[A-Z0-9][A-Z0-9\-\/ ]{3,39}$/';
	const NAME_MAX = 60;

	/** Surat ini wajib memilih cara kirim bila disetujui di tahap ini (Tester & Sample, tahap terakhir) */
	public static function required(array $request, array $decision)
	{
		$last_step = Request_approval_model::next_step($request['tahap']) === NULL;
		return $decision['keputusan'] === Stock_request_model::APPROVED && $request['jalur'] === 'standar' && $last_step;
	}

	/**
	 * @param array $input cara_kirim, pengantar, ekspedisi, no_resi
	 * @return array kolom stock_requests: cara_kirim, pengantar, ekspedisi, no_resi
	 */
	public function clean(array $input)
	{
		$cara = isset($input['cara_kirim']) ? (string) $input['cara_kirim'] : '';
		if ( ! isset(self::CARA[$cara])) throw new Domain_exception('Pilih cara kirim tester & sample: jasa ekspedisi atau diantar sendiri.', array('cara_kirim' => 'Pilih cara kirim.'));
		if ($cara === 'Ekspedisi') return array('cara_kirim' => 'Ekspedisi', 'pengantar' => NULL) + $this->courier($input);
		$who = isset($input['pengantar']) ? (string) $input['pengantar'] : '';
		if ( ! isset(self::PENGANTAR[$who])) throw new Domain_exception('Pilih siapa yang mengantar: Team Leader, Manager Retail, atau driver pabrik.', array('pengantar' => 'Pilih pengantar.'));
		return array('cara_kirim' => 'Antar', 'pengantar' => $who, 'ekspedisi' => NULL, 'no_resi' => NULL);
	}

	/** @return array ekspedisi (nama, opsional) & no_resi (opsional) yang sudah dirapikan */
	public function courier(array $input)
	{
		$name = trim(preg_replace('/\s+/', ' ', strip_tags(isset($input['ekspedisi']) ? (string) $input['ekspedisi'] : '')));
		if (mb_strlen($name) > self::NAME_MAX) throw new Domain_exception('Nama ekspedisi maksimal '.self::NAME_MAX.' karakter.', array('ekspedisi' => 'Terlalu panjang.'));
		return array('ekspedisi' => $name !== '' ? $name : NULL, 'no_resi' => $this->resi(isset($input['no_resi']) ? $input['no_resi'] : ''));
	}

	/** @return string|NULL no. resi rapi (huruf besar); kosong = NULL */
	public function resi($raw)
	{
		$resi = strtoupper(preg_replace('/\s+/', ' ', trim((string) $raw)));
		if ($resi === '') return NULL;
		if ( ! preg_match(self::RESI_PATTERN, $resi)) throw new Domain_exception('No. resi 4–40 karakter: huruf, angka, tanda - atau /.', array('no_resi' => 'No. resi tidak sah.'));
		return $resi;
	}

	/** Isi / ubah nama ekspedisi & no. resi selama kiriman ekspedisi belum diterima */
	public function update_courier($id, array $input)
	{
		$data = $this->courier($input);
		$this->db->select('id, nomor, status, cara_kirim, no_resi, diterima_pada')->where('id', (int) $id);
		$r = $this->db->get('stock_requests')->row_array();
		if ( ! $r || $r['status'] !== Stock_request_model::APPROVED || $r['cara_kirim'] !== 'Ekspedisi' || $r['diterima_pada']) throw new Domain_exception('Ekspedisi & no. resi hanya bisa diisi untuk kiriman ekspedisi yang belum diterima.', array(), array(), 409);
		$resi_baru = $data['no_resi'] && $data['no_resi'] !== $r['no_resi'];   // notifikasi BA "no. resi diisi" (migrasi 055)
		$this->db->where('id', (int) $id)->update('stock_requests', $data + ($resi_baru ? array('resi_diisi_pada' => date('Y-m-d H:i:s')) : array()));
		return array('nomor' => $r['nomor']) + $data;
	}

	/** Teks ringkas untuk linimasa / email, mis. "Jasa ekspedisi JNE · resi JNE123" atau "Diantar Team Leader" */
	public static function label(array $request)
	{
		if ($request['cara_kirim'] === 'Ekspedisi'){
			return 'Jasa ekspedisi'.( ! empty($request['ekspedisi']) ? ' '.$request['ekspedisi'] : '').($request['no_resi'] ? ' · resi '.$request['no_resi'] : ' · resi belum diisi');
		}
		return $request['cara_kirim'] === 'Antar' ? 'Diantar '.(isset(self::PENGANTAR[$request['pengantar']]) ? self::PENGANTAR[$request['pengantar']] : 'sendiri') : '';
	}
}
