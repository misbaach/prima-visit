<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Pesan WhatsApp follow up Primaderma Center (migrasi 075): nama panggilan, variabel template, dan tautan WhatsApp.
 * BA membuka WhatsApp dengan pesan terisi lalu menekan kirim sendiri — aplikasi tidak pernah mengirim pesan.
 * Pengisian variabel di form ada juga di assets/js/pdc-follow-up.js (aturan sama: variabel kosong dibiarkan agar terlihat).
 */
class Wa_message {

	const VARIABLES = array(
		'nama'            => 'Nama panggilan pelanggan, mis. "Salsa"',
		'produk'          => 'Produk yang di-follow up (bawaan: barang terakhir dibeli)',
		'tanggal_belanja' => 'Tanggal belanja terakhir di Primaderma Center',
		'nama_ba'         => 'Nama panggilan Anda',
		'cara_pakai'      => 'Cara pakai produk (diisi di Pengaturan → Produk)',
		'tanggal_cek'     => 'Tanggal cek kulit LineVu terakhir di Primaderma Center',
		'ringkasan_kulit' => 'Hasil cek kulit terakhir yang punya saran produk, mis. "pori-pori dan sebum berminyak"',
	);
	const HONORIFICS = array('IBU', 'BU', 'BAPAK', 'PAK', 'KAK', 'KAKAK', 'MBAK', 'MBA', 'MAS', 'NY', 'NN', 'SDR', 'SDRI', 'DR', 'HJ', 'H');
	const MAX_LENGTH = 1000;

	/** "IBU SALSA NABILA" → "Salsa" (sapaan di depan dilewati; nama satu kata tetap dipakai) */
	public static function panggilan($nama)
	{
		$words = preg_split('/\s+/', trim((string) $nama), -1, PREG_SPLIT_NO_EMPTY);
		foreach ($words as $i => $w) {
			$plain = strtoupper(rtrim($w, '.'));
			if ($i < count($words) - 1 && in_array($plain, self::HONORIFICS, TRUE)) continue;
			return mb_convert_case(mb_strtolower($w), MB_CASE_TITLE);
		}
		return '';
	}

	/** @param array $vars nama variabel => nilai; nilai kosong → {variabel} dibiarkan supaya BA melihatnya */
	public static function render($isi, array $vars)
	{
		return preg_replace_callback('/\{([a-z_]+)\}/', function ($m) use ($vars) {
			return isset($vars[$m[1]]) && $vars[$m[1]] !== '' ? $vars[$m[1]] : $m[0];
		}, (string) $isi);
	}

	/** @return string[] variabel yang dikenal tetapi belum terisi di pesan, mis. array('produk') */
	public static function leftover($pesan)
	{
		preg_match_all('/\{('.implode('|', array_keys(self::VARIABLES)).')\}/', (string) $pesan, $m);
		return array_values(array_unique($m[1]));
	}

	/** "0812-3456-7890" → "6281234567890"; NULL bila bukan nomor HP Indonesia */
	public static function number($hp)
	{
		$digits = preg_replace('/\D/', '', (string) $hp);
		if (strpos($digits, '0') === 0) $digits = '62'.substr($digits, 1);
		elseif (strpos($digits, '8') === 0) $digits = '62'.$digits;
		return preg_match('/^628\d{7,11}$/', $digits) ? $digits : NULL;
	}

	/**
	 * Tautan langsung ke api.whatsapp.com/send (tanpa lompatan wa.me): HP membuka aplikasi WhatsApp, laptop menawarkan
	 * aplikasi atau WhatsApp Web — pesan sudah terisi, BA tinggal menekan kirim.
	 * @return string|NULL
	 */
	public static function link($hp, $pesan)
	{
		$number = self::number($hp);
		return $number ? 'https://api.whatsapp.com/send?phone='.$number.'&text='.rawurlencode((string) $pesan) : NULL;
	}
}
