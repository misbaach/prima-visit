<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'models/Stock_request_model.php';    // konstanta status surat
require_once APPPATH.'models/Request_receipt_model.php';  // konstanta kondisi terima

/**
 * Timeline halaman detail surat (permohonan/lihat): Diajukan → validasi per tahap → dikirim ke email → diterima di toko.
 * PHP murni (tanpa get_instance); diuji di tools/tests/unit/request_timeline.php. Label yang berasal dari model/library CI
 * (nama tahap, penerima email, cara kirim) dihitung pemanggil lalu diberikan lewat $labels.
 */
class Request_timeline {

	/**
	 * @param array $request Stock_request_model::find (steps, approvals, penanggung, emails, items, …)
	 * @param array $labels  steps (Request_approval_model::STEP_LABELS), recipient (Request_letter::recipient_label),
	 *                       ship (Request_shipping_model::label, NULL bila belum ada)
	 * @return array baris judul, state (done | current | rejected | todo | skip), ket
	 */
	public function build(array $request, array $labels)
	{
		$rows = array(array('judul' => 'Diajukan', 'state' => 'done', 'ket' => $request['ba_nama'].' (Beauty Advisor) · '.self::when($request['dibuat_pada'])));
		foreach ($request['steps'] as $step) $rows[] = array('judul' => 'Validasi '.$labels['steps'][$step]) + $this->_step($request, $step);
		$rows[] = $request['jalur'] === 'tl' ? $this->_allocated($request) : $this->_sent($request, $labels['recipient'], $labels['ship']);
		$rows[] = $this->_received($request);
		return $rows;
	}

	/** Tanggal & jam ringkas, mis. "24 Nov 15:09"; '' bila kosong */
	public static function when($dt)
	{
		return $dt ? tanggal_indo(substr($dt, 0, 10), 'short').' '.substr($dt, 11, 5) : '';
	}

	/** @return array state, ket satu tahap persetujuan */
	protected function _step(array $r, $step)
	{
		$a = isset($r['approvals'][$step]) ? $r['approvals'][$step] : NULL;
		if ($a) return $this->_decision($a);
		if ($r['status'] === Stock_request_model::PENDING && $r['tahap'] === $step) return array('state' => 'current', 'ket' => 'Menunggu '.$this->_names($r['penanggung'][$step]));
		if ($r['status'] === Stock_request_model::CANCELLED && $step === $r['steps'][0]){
			return array('state' => 'rejected', 'ket' => 'Dibatalkan '.$r['ba_nama'].' (pemohon) · '.self::when($r['diputuskan_pada']));
		}
		if ($r['status'] !== Stock_request_model::PENDING){
			return array('state' => 'skip', 'ket' => self::_closed($r) ? 'Tidak dilanjutkan' : 'Tidak tercatat (surat lama)');
		}
		return array('state' => 'todo', 'ket' => '');
	}

	protected function _decision(array $a)
	{
		$ok = $a['keputusan'] === Stock_request_model::APPROVED;
		return array('state' => $ok ? 'done' : 'rejected',
			'ket' => ($ok ? Stock_request_model::APPROVED : Stock_request_model::REJECTED).' oleh '.$a['nama_lengkap']
				.' · '.self::when($a['waktu']).( ! empty($a['lewat_link']) ? ' · lewat link WhatsApp' : '')
				.($ok && ! empty($a['alasan']) ? ' · '.$a['alasan'] : ''));   // jalur tl: jumlah yang dikurangi
	}

	protected static function _closed(array $r)
	{
		return in_array($r['status'], array(Stock_request_model::REJECTED, Stock_request_model::CANCELLED), TRUE);
	}

	/** Jalur stok TL (migrasi 126): setelah Manager Retail menyetujui, Team Leader mengalokasikan barangnya */
	protected function _allocated(array $r)
	{
		if (self::_closed($r)) return array('judul' => 'Dialokasikan Team Leader', 'state' => 'skip', 'ket' => '');
		$ket = $r['status'] === Stock_request_model::APPROVED ? 'Menunggu Team Leader mengalokasikan' : 'Setelah disetujui Manager Retail';
		return array('judul' => 'Dialokasikan Team Leader', 'state' => 'todo', 'ket' => $ket);
	}

	/** Penanggung jawab tahap yang sedang berjalan; Admin bila belum ada akun penyetuju */
	protected function _names(array $people)
	{
		$names = array_column($people, 'nama');
		return $names ? implode(', ', $names) : 'Admin Primaderma';
	}

	/** Email otomatis setelah MR menyetujui: Produk Jual → distributor; Tester & Sample → pabrik / gudang + cara kirim (migrasi 047) */
	protected function _sent(array $r, $recipient, $ship)
	{
		$last  = $r['emails'] ? $r['emails'][0] : NULL;
		$state = $last ? ($last['status'] !== 'Gagal' ? 'done' : 'rejected') : (self::_closed($r) ? 'skip' : 'todo');
		$ket   = $last ? $last['status'].' · '.self::when($last['dibuat_pada']) : 'Otomatis setelah disetujui Manager Retail';
		return array('judul' => 'Dikirim ke '.$recipient, 'state' => $state, 'ket' => $ket.($ship ? ' · '.$ship : ''));
	}

	/** Penerimaan + review per produk (migrasi 046) */
	protected function _received(array $r)
	{
		$judul = $r['jalur'] === 'jual' ? 'Barang diterima di toko' : 'Tester/sample diterima di toko';
		if ($r['diterima_pada']) return array('judul' => $judul, 'state' => 'done', 'ket' => 'Dicatat '.$r['penerima_barang'].' · '.self::when($r['diterima_pada']).$this->_review($r['items']));
		$wait = $r['status'] === Stock_request_model::APPROVED && $r['jalur'] !== 'tl';
		$ket  = $wait ? 'Menunggu '.$r['ba_nama'].' mencatat penerimaan' : '';
		return array('judul' => $judul, 'state' => self::_closed($r) ? 'skip' : 'todo', 'ket' => $ket);
	}

	/** Ringkasan kondisi, mis. " · 3 sesuai, 1 kurang"; '' bila belum ada review */
	protected function _review(array $items)
	{
		$kondisi = array_count_values(array_filter(array_column($items, 'kondisi_terima')));
		$count   = function ($k) use ($kondisi) { return isset($kondisi[$k]) ? $kondisi[$k].' '.strtolower($k) : ''; };
		$review  = implode(', ', array_filter(array_map($count, Request_receipt_model::KONDISI)));
		return $review ? ' · '.$review : '';
	}
}
