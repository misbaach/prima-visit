<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Wa_message.php';

if ( ! function_exists('retail_followup_button')){
	/**
	 * Tombol pembuka modal follow up WhatsApp Retail (views/follow_up/_modal.php, assets/js/pdc-follow-up.js) — migrasi 094.
	 * @param array $c id, nama_customer, no_hp
	 * @param array $o fill (nilai form tambahan: id, template_id, produk, catatan, tanggal_rencana), vars (variabel pesan: toko,
	 *                 tanggal_kunjungan, jenis, template, pesan = pesan tersimpan saat mengubah), recent (peringatan sudah disapa),
	 *                 label, title (judul modal), class, icon ('' = tanpa ikon)
	 */
	function retail_followup_button(array $c, array $o = array())
	{
		$o += array('fill' => array(), 'vars' => array(), 'recent' => '', 'label' => 'Follow up', 'title' => 'Buat follow up',
			'class' => UI_BTN, 'icon' => 'send');
		$fill = $o['fill'] + array('id' => '', 'customer_id' => (int) $c['id'], 'tanggal_rencana' => date('Y-m-d'));
		$vars = $o['vars'] + array('nama' => Wa_message::panggilan($c['nama_customer']), 'jenis' => 'umum', 'template' => '');
		return '<button type="button" class="'.$o['class'].'" data-modal-open="#followup-modal" data-title="'.html_escape($o['title'])
			.'" data-fill="'.json_attr($fill).'" data-fu-vars="'.json_attr($vars)
			.'" data-fu-customer="'.html_escape($c['nama_customer'].' · '.format_hp($c['no_hp']))
			.'" data-fu-recent="'.html_escape($o['recent']).'">'.($o['icon'] ? icon($o['icon'], 'h-4 w-4').' ' : '')
			.html_escape($o['label']).'</button>';
	}
}

if ( ! function_exists('retail_followup_recent')){
	/**
	 * Peringatan agar customer tidak disapa beruntun: tim Primaderma Center atau BA lain sudah mengirim WhatsApp dalam
	 * Retail_followup_model::RECENT_DAYS hari terakhir. @return string '' bila tidak ada
	 */
	function retail_followup_recent($pdc, $retail)
	{
		if ( ! $pdc && ! $retail) return '';
		$who = (string) $pdc >= (string) $retail ? 'tim Primaderma Center' : 'BA lain';
		return 'Customer ini sudah disapa '.$who.' ('.waktu_lalu(max((string) $pdc, (string) $retail)).'). Hindari pesan beruntun.';
	}
}
