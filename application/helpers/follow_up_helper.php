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

if ( ! function_exists('retail_followup_late')){
	/** @return int hari terlambat follow up yang belum dikirim (0 = hari ini / belum jatuh tempo / sudah dikirim) */
	function retail_followup_late(array $fu)
	{
		if ($fu['status'] !== 'direncanakan') return 0;
		return max(0, (int) ((strtotime(date('Y-m-d')) - strtotime($fu['tanggal_rencana'])) / 86400));
	}
}

if ( ! function_exists('retail_followup_pill')){
	/**
	 * Pil status di daftar & panel Follow up (revisi UI 25 Des 2026): Terlambat N hari (merah muda) · Hari ini (kuning) ·
	 * tanggal rencana (terjadwal) · Terkirim / Dibalas / Membeli / Batal.
	 */
	function retail_followup_pill(array $fu)
	{
		$late = retail_followup_late($fu);
		$plan = $fu['status'] === 'direncanakan';
		$tone = array('terkirim' => 'bg-brand-cream-100 text-brand-cream-800', 'dibalas' => 'bg-brand-peach-100 text-brand-peach-800',
			'membeli' => 'bg-brand-mint-100 text-brand-mint-800', 'batal' => 'bg-line-100 text-ink-700');
		if ($plan && $late) list($cls, $text) = array('bg-brand-pink-100 text-brand-pink-800', 'Terlambat '.angka($late).' hari');
		elseif ($plan && $fu['tanggal_rencana'] === date('Y-m-d')) list($cls, $text) = array('bg-amber-100 text-amber-900', 'Hari ini');
		elseif ($plan) list($cls, $text) = array('bg-line-100 text-ink-700', tanggal_indo($fu['tanggal_rencana'], 'short'));
		else list($cls, $text) = array($tone[$fu['status']], Retail_followup_model::LABELS[$fu['status']]);
		return '<span class="inline-flex shrink-0 whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-semibold '.$cls.'" data-fu-pill'
			.($late ? ' data-fu-late' : '').'>'.$text.'</span>';
	}
}

if ( ! function_exists('retail_followup_source')){
	/** "Otomatis · Ulang tahun" (pemicu otomatis, migrasi 096) / "Dari Analitik" (migrasi 109) / "Manual", lalu " · produk" — HTML */
	function retail_followup_source(array $fu)
	{
		$auto = isset(Retail_followup_model::AUTO[$fu['sumber']]);
		$head = $auto ? '<span data-fu-source="'.html_escape($fu['sumber']).'">Otomatis · '
			.Retail_followup_model::AUTO[$fu['sumber']].'</span>'
			: ($fu['sumber'] === 'analitik' ? '<span data-fu-source="analitik">Dari Analitik</span>' : 'Manual');
		return $head.($fu['produk'] ? ' · '.html_escape($fu['produk']) : '');
	}
}

if ( ! function_exists('retail_followup_context')){
	/**
	 * "Dari LogBook Putro Joyo, 20 Des 2026" / "Kunjungan terakhir …" — '' bila tanpa toko.
	 * @param array $vars Retail_followup_model::vars
	 */
	function retail_followup_context(array $fu, array $vars)
	{
		if ( ! $fu['toko']) return '';
		$from = in_array($fu['sumber'], array('logbook', 'sample', 'pembelian'), TRUE) ? 'Dari LogBook' : 'Kunjungan terakhir';
		return $from.' '.$vars['toko'].($vars['tanggal_kunjungan'] ? ', '.$vars['tanggal_kunjungan'] : '');
	}
}

if ( ! function_exists('wa_template_html')){
	/** Isi template dengan {variabel} disorot (kartu Template WA, revisi UI 25 Des 2026) — HTML */
	function wa_template_html($isi)
	{
		return preg_replace('/\{([a-z_]+)\}/', '<span class="rounded bg-brand-pink-50 px-0.5 font-medium text-accent-strong">{$1}</span>',
			html_escape((string) $isi));
	}
}
