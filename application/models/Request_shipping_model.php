<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Cara kirim surat Tester & Sample (migrasi 047), dipilih Manager Retail saat menyetujui (tahap terakhir):
 * Pandu (ekspedisi, no. resi opsional) atau diantar sendiri oleh Team Leader / Manager Retail / driver pabrik.
 * No. resi boleh diisi / diubah belakangan oleh Manager Retail atau Admin selama kiriman belum dicatat diterima.
 */
class Request_shipping_model extends MY_Model {

	const CARA = array('Pandu' => 'Pandu (jasa ekspedisi)', 'Antar' => 'Diantar sendiri');
	const PENGANTAR = array('TL' => 'Team Leader', 'MR' => 'Manager Retail', 'Driver' => 'Driver pabrik');
	const RESI_PATTERN = '/^[A-Z0-9][A-Z0-9\-\/ ]{3,39}$/';

	/** Surat ini wajib memilih cara kirim bila disetujui di tahap ini (Tester & Sample, tahap terakhir) */
	public static function required(array $request, array $decision)
	{
		return $decision['keputusan'] === 'Disetujui' && $request['jalur'] === 'standar' && Request_approval_model::next_step($request['jalur'], $request['tahap']) === NULL;
	}

	/**
	 * @param array $input cara_kirim, pengantar, no_resi
	 * @return array kolom stock_requests: cara_kirim, pengantar, no_resi
	 */
	public function clean(array $input)
	{
		$cara = isset($input['cara_kirim']) ? (string) $input['cara_kirim'] : '';
		if ( ! isset(self::CARA[$cara])) throw new Domain_exception('Pilih cara kirim tester & sample: Pandu atau diantar sendiri.', array('cara_kirim' => 'Pilih cara kirim.'));
		if ($cara === 'Pandu') return array('cara_kirim' => 'Pandu', 'pengantar' => NULL, 'no_resi' => $this->resi(isset($input['no_resi']) ? $input['no_resi'] : ''));
		$who = isset($input['pengantar']) ? (string) $input['pengantar'] : '';
		if ( ! isset(self::PENGANTAR[$who])) throw new Domain_exception('Pilih siapa yang mengantar: Team Leader, Manager Retail, atau driver pabrik.', array('pengantar' => 'Pilih pengantar.'));
		return array('cara_kirim' => 'Antar', 'pengantar' => $who, 'no_resi' => NULL);
	}

	/** @return string|NULL no. resi rapi (huruf besar); kosong = NULL */
	public function resi($raw)
	{
		$resi = strtoupper(preg_replace('/\s+/', ' ', trim((string) $raw)));
		if ($resi === '') return NULL;
		if ( ! preg_match(self::RESI_PATTERN, $resi)) throw new Domain_exception('No. resi 4–40 karakter: huruf, angka, tanda - atau /.', array('no_resi' => 'No. resi tidak sah.'));
		return $resi;
	}

	/** Isi / ubah no. resi Pandu selama kiriman belum diterima */
	public function update_resi($id, $raw)
	{
		$resi = $this->resi($raw);
		$this->db->select('id, nomor, status, cara_kirim, diterima_pada')->where('id', (int) $id);
		$r = $this->db->get('stock_requests')->row_array();
		if ( ! $r || $r['status'] !== 'Disetujui' || $r['cara_kirim'] !== 'Pandu' || $r['diterima_pada']) throw new Domain_exception('No. resi hanya bisa diisi untuk kiriman Pandu yang belum diterima.', array(), array(), 409);
		$this->db->where('id', (int) $id)->update('stock_requests', array('no_resi' => $resi));
		return array('nomor' => $r['nomor'], 'no_resi' => $resi);
	}

	/** Teks ringkas untuk linimasa / email, mis. "Pandu · resi JNE123" atau "Diantar Team Leader" */
	public static function label(array $request)
	{
		if ($request['cara_kirim'] === 'Pandu') return 'Pandu'.($request['no_resi'] ? ' · resi '.$request['no_resi'] : ' · resi belum diisi');
		return $request['cara_kirim'] === 'Antar' ? 'Diantar '.(isset(self::PENGANTAR[$request['pengantar']]) ? self::PENGANTAR[$request['pengantar']] : 'sendiri') : '';
	}
}
