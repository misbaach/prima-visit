<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Wa_message.php';

if ( ! function_exists('followup_button')){
	/**
	 * Tombol pembuka modal "Buat follow up" (views/pdc/_follow_up_modal.php, assets/js/pdc-follow-up.js).
	 * @param array $c id, nama_customer, no_hp, wa_setuju_pada (opsional)
	 * @param array $o sumber (manual | ulang_tahun | baru | perhatian | aturan | habis | cek_kulit | siklus), aturan_id & template (id
	 *                 template aturan), kunci, produk, terakhir (tanggal belanja terakhir), tanggal_cek (cek kulit terakhir, migrasi
	 *                 091), kulit (Pdc_skin_suggestion_model::for_customer — saran produk & {ringkasan_kulit}, migrasi 092), label,
	 *                 class, icon ('' = tanpa ikon)
	 */
	function followup_button(array $c, array $o = array())
	{
		$o += array('sumber' => 'manual', 'aturan_id' => '', 'template' => '', 'kunci' => '', 'produk' => '', 'terakhir' => NULL,
			'tanggal_cek' => NULL, 'kulit' => NULL, 'label' => 'Follow up', 'class' => UI_BTN, 'icon' => 'send');
		$fill = array('customer_id' => (int) $c['id'], 'sumber' => $o['sumber'], 'aturan_id' => (string) $o['aturan_id'],
			'kunci' => (string) $o['kunci'], 'produk' => (string) $o['produk'], 'tanggal_rencana' => date('Y-m-d'));
		$who  = $c['nama_customer'].' · '.format_hp($c['no_hp']);
		return '<button type="button" class="'.$o['class'].'" data-modal-open="#followup-modal" data-fill="'.json_attr($fill)
			.'" data-fu-vars="'.json_attr(followup_vars($c, $o)).'" data-fu-customer="'.html_escape($who)
			.'" data-fu-consent="'.(empty($c['wa_setuju_pada']) ? '0' : '1').'" data-fu-open="'.html_escape($o['sumber']).'">'
			.($o['icon'] ? icon($o['icon'], 'h-4 w-4').' ' : '').html_escape($o['label']).'</button>';
	}
}

if ( ! function_exists('followup_vars')){
	/** Variabel pesan untuk modal follow up (lihat followup_button) + saran: produk saran dari hasil cek kulit (tombol isi {produk}) */
	function followup_vars(array $c, array $o)
	{
		$date = function ($d) { return $d ? tanggal_indo($d, 'short').' '.date('Y', strtotime($d)) : ''; };
		$skin = $o['kulit'] ?: array('tanggal' => NULL, 'ringkasan' => '', 'produk' => array());
		return array('nama' => Wa_message::panggilan($c['nama_customer']), 'template' => (string) $o['template'],
			'jenis' => $o['sumber'] === 'manual' ? 'pemakaian' : $o['sumber'], 'tanggal_belanja' => $date($o['terakhir']),
			'tanggal_cek' => $date($o['tanggal_cek'] ?: $skin['tanggal']), 'ringkasan_kulit' => $skin['ringkasan'],
			'saran' => $skin['produk']);
	}
}
