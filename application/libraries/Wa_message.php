<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Pesan WhatsApp follow up Primaderma Center (migrasi 075): nama panggilan, variabel template, dan tautan WhatsApp.
 * BA membuka WhatsApp dengan pesan terisi lalu menekan kirim sendiri — aplikasi tidak pernah mengirim pesan.
 * Pengisian variabel di form ada juga di assets/js/pdc-follow-up.js (aturan sama: variabel kosong dibiarkan agar terlihat).
 * {nama_ba} (SENDER) tidak diisi saat follow up dibuat: pesan disimpan dengan {nama_ba} lalu diisi nama panggilan akun yang
 * sedang login saat pesan ditampilkan / WhatsApp dibuka (sign), dan dikunci ke pesan saat ditandai terkirim (migrasi 093).
 */
class Wa_message {

	const VARIABLES = array(
		'nama'            => 'Nama panggilan pelanggan, mis. "Salsa"',
		'produk'          => 'Produk yang di-follow up (bawaan: barang terakhir dibeli)',
		'tanggal_belanja' => 'Tanggal belanja terakhir di Primaderma Center',
		'nama_ba'         => 'Nama panggilan BA yang mengirim (diisi otomatis saat WhatsApp dibuka)',
		'cara_pakai'      => 'Cara pakai produk (diisi di Pengaturan → Produk)',
		'tanggal_cek'     => 'Tanggal cek kulit LineVu terakhir di Primaderma Center',
		'ringkasan_kulit' => 'Hasil cek kulit terakhir yang punya saran produk, mis. "pori-pori dan sebum berminyak"',
	);
	/** Variabel follow up Retail (migrasi 094) — {toko} & {tanggal_kunjungan} dari LogBook asal / terakhir customer */
	const RETAIL_VARIABLES = array(
		'nama'              => 'Nama panggilan customer, mis. "Salsa"',
		'produk'            => 'Produk di LogBook (beli, atau sample bila tidak membeli)',
		'toko'              => 'Nama toko kunjungan LogBook',
		'tanggal_kunjungan' => 'Tanggal kunjungan LogBook',
		'nama_ba'           => 'Nama panggilan BA yang mengirim (diisi otomatis saat WhatsApp dibuka)',
	);
	const HONORIFICS = array('IBU', 'BU', 'BAPAK', 'PAK', 'KAK', 'KAKAK', 'MBAK', 'MBA', 'MAS', 'NY', 'NN', 'SDR', 'SDRI', 'DR', 'HJ', 'H');
	const MAX_LENGTH = 1000;
	const SENDER = 'nama_ba';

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

	/** {nama_ba}: username akun bila diisi (migrasi 112 — BA keberatan nama depannya dipakai), selain itu nama panggilan */
	public static function sender(array $user)
	{
		return empty($user['username']) ? self::panggilan($user['nama_lengkap']) : ucfirst($user['username']);
	}

	/** @param array $vars nama variabel => nilai; nilai kosong → {variabel} dibiarkan supaya BA melihatnya */
	public static function render($isi, array $vars)
	{
		return preg_replace_callback('/\{([a-z_]+)\}/', function ($m) use ($vars) {
			return isset($vars[$m[1]]) && $vars[$m[1]] !== '' ? $vars[$m[1]] : $m[0];
		}, (string) $isi);
	}

	/**
	 * @param array|NULL $variables daftar variabel (bawaan VARIABLES PDC; Retail: RETAIL_VARIABLES)
	 * @return string[] variabel yang dikenal tetapi belum terisi di pesan, mis. array('produk') — {nama_ba} boleh tersisa
	 */
	public static function leftover($pesan, $variables = NULL)
	{
		preg_match_all('/\{('.implode('|', array_keys($variables ?: self::VARIABLES)).')\}/', (string) $pesan, $m);
		return array_values(array_diff(array_unique($m[1]), array(self::SENDER)));
	}

	/** {nama_ba} → nama panggilan pengirim (akun yang login); nama kosong → dibiarkan */
	public static function sign($pesan, $nama)
	{
		return $nama === '' ? (string) $pesan : str_replace('{'.self::SENDER.'}', $nama, (string) $pesan);
	}

	/**
	 * Kebalikan sign untuk pesan lama yang namanya sudah terisi (migrasi 093): nama di posisi {nama_ba} template dikembalikan
	 * menjadi {nama_ba}. Variabel lain di template dicocokkan dengan teks apa pun.
	 * @return string|NULL NULL bila template tanpa {nama_ba} atau pesan sudah diubah sehingga tidak cocok lagi dengan template
	 */
	public static function unsign($pesan, $isi, $nama)
	{
		$parts = explode('{'.self::SENDER.'}', (string) $isi);
		if (count($parts) < 2 || $nama === '') return NULL;
		$any = function ($part) { return preg_replace('/\\\\\{[a-z_]+\\\\\}/', '.*?', preg_quote($part, '/')); };
		$re  = '/^'.implode('('.preg_quote($nama, '/').')', array_map($any, $parts)).'/su';
		if ( ! preg_match($re, (string) $pesan, $m, PREG_OFFSET_CAPTURE)) return NULL;
		for ($i = count($m) - 1; $i > 0; $i--) $pesan = substr_replace($pesan, '{'.self::SENDER.'}', $m[$i][1], strlen($nama));
		return $pesan;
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
