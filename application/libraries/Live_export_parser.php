<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Pembaca file ekspor Seller Center untuk live selling PDC (migrasi 085, docs/keputusan/2026-12-18-live-selling-pdc.md §3.2–3.3).
 * - TikTok: baris 1 = periode ("2026-11-01 ~ 2026-11-30"), judul kolom di baris "Room ID…", satu baris per sesi; angka gaya
 *   Inggris ("Rp75,400.00"). Omzet final = jumlah Attributed GMV.
 * - Shopee: judul kolom di baris "Periode Data…", satu baris rekap sebulan; angka gaya Indonesia ("Rp6.044.900"), durasi
 *   "37j56m59d". Omzet final = Penjualan(Pesanan Siap Dikirim).
 * Galat format → Domain_exception; baris sesi TikTok yang tidak terbaca masuk "ditolak" beserta alasannya.
 */
class Live_export_parser {

	const TIKTOK = array('room_id' => 'Room ID', 'judul' => 'Room Title', 'mulai' => 'Start Time', 'selesai' => 'End Time',
		'gmv' => 'Attributed GMV', 'produk' => 'Attributed items sold', 'pesanan' => 'Attributed orders', 'pembeli' => 'Customers',
		'penonton' => 'Views', 'komentar' => 'Comments', 'pengikut' => 'New followers');
	const SHOPEE = array('periode' => 'Periode Data', 'user_id' => 'User Id', 'omzet' => 'Penjualan(Pesanan Siap Dikirim)',
		'omzet_dibuat' => 'Penjualan(Pesanan Dibuat)', 'pesanan' => 'Pesanan(Pesanan Siap Dikirim)',
		'produk' => 'Produk Terjual(Pesanan Siap Dikirim)', 'sesi' => 'Jumlah Livestream', 'durasi' => 'Jumlah Durasi Livestream',
		'penonton' => 'Penonton', 'komentar' => 'Komentar', 'keranjang' => 'Tambah ke Keranjang');
	const COUNTS = array('pesanan', 'produk', 'pembeli', 'penonton', 'komentar', 'pengikut');
	const MAX_SECONDS = 86400;

	/**
	 * @param string $path file CSV
	 * @return array platform, periode [awal, akhir]|NULL, user_id (Shopee), ringkasan, sesi[] (TikTok), ditolak[] [baris, alasan]
	 */
	public static function parse($path)
	{
		$rows = self::rows((string) file_get_contents($path));
		foreach ($rows as $i => $r){
			$first = trim((string) $r[0]);
			if ($first === 'Room ID') return self::_tiktok($rows, $i);
			if ($first === 'Periode Data') return self::_shopee($rows, $i);
		}
		throw new Domain_exception('Format file tidak dikenali. Unggah file CSV ekspor asli dari Seller Center Shopee atau TikTok.');
	}

	/**
	 * Sesuaikan hasil parse() dengan bulan $month (Y-m): Shopee harus tepat sebulan penuh; sesi TikTok di luar bulan ditolak.
	 * @return array hasil parse() + peringatan[]
	 */
	public static function fit(array $x, $month)
	{
		$whole = array($month.'-01', date('Y-m-t', strtotime($month.'-01')));
		$x['peringatan'] = array();
		if ($x['platform'] === 'shopee' && $x['periode'] !== $whole) throw new Domain_exception('Periode file '
			.self::_period_text($x['periode']).' — harus tepat satu bulan ('.self::_period_text($whole).'). Ekspor ulang sebulan penuh.');
		if ($x['platform'] === 'tiktok') $x = self::_fit_tiktok($x, $month, $whole);
		return $x;
	}

	/** @return array[] baris CSV (BOM dibuang, pemisah , atau ; dikenali, teks non-UTF-8 dianggap Windows-1252) */
	public static function rows($text)
	{
		if (strncmp($text, "\xEF\xBB\xBF", 3) === 0) $text = substr($text, 3);
		if ( ! mb_check_encoding($text, 'UTF-8')) $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
		$head  = substr($text, 0, 2000);
		$delim = substr_count($head, ';') > substr_count($head, ',') ? ';' : ',';
		$h = fopen('php://temp', 'r+');
		fwrite($h, $text);
		rewind($h);
		$rows = array();
		while (($r = fgetcsv($h, 0, $delim, '"', '')) !== FALSE) $rows[] = $r;
		fclose($h);
		return $rows;
	}

	/** "Rp6.044.900" / "9.999" (gaya Indonesia, tanpa desimal) → 6044900; "-" / kosong → 0 */
	public static function number_id($value)
	{
		$value = explode(',', (string) $value)[0];
		return (int) preg_replace('/\D/', '', $value);
	}

	/** "Rp75,400.00" / "1,234" (gaya Inggris) → dibulatkan ke rupiah / bilangan bulat */
	public static function number_en($value)
	{
		$value = preg_replace('/[^\d.]/', '', (string) $value);
		return $value === '' ? 0 : (int) round((float) $value);
	}

	/** "37j56m59d" / "56m59d" → detik; "-" / kosong → 0; tidak terbaca → NULL */
	public static function duration_id($value)
	{
		$value = str_replace(' ', '', trim((string) $value));
		if ($value === '' || $value === '-') return 0;
		if ( ! preg_match('/^(?:(\d+)j)?(?:(\d+)m)?(?:(\d+)d)?$/', $value, $m)) return NULL;
		$m += array(1 => 0, 2 => 0, 3 => 0);
		return (int) $m[1] * 3600 + (int) $m[2] * 60 + (int) $m[3];
	}

	protected static function _tiktok(array $rows, $at)
	{
		$cols = self::_columns($rows[$at], self::TIKTOK);
		$x = array('platform' => 'tiktok', 'periode' => self::_tiktok_period($rows[0]), 'user_id' => NULL,
			'sesi' => array(), 'ditolak' => array());
		for ($i = $at + 1, $n = count($rows); $i < $n; $i++){
			$v = self::_pick($rows[$i], $cols);
			if ($v['room_id'] === '' && $v['mulai'] === '') continue;
			$why = self::_tiktok_error($v, $x['sesi']);
			if ($why) $x['ditolak'][] = array($i + 1, $why);
			else $x['sesi'][$v['room_id']] = self::_tiktok_session($v);
		}
		$x['sesi'] = array_values($x['sesi']);
		$x['ringkasan'] = self::tiktok_sum($x['sesi']);
		return $x;
	}

	protected static function _tiktok_error(array $v, array $seen)
	{
		if ( ! preg_match('/^\d{6,25}$/', $v['room_id'])) return 'Room ID rusak — file mungkin pernah dibuka & disimpan ulang di Excel.';
		if (isset($seen[$v['room_id']])) return 'Room ID ganda di file ini.';
		$from = self::_datetime($v['mulai']);
		$to   = self::_datetime($v['selesai']);
		if ( ! $from || ! $to) return 'Jam mulai/selesai tidak terbaca.';
		$secs = strtotime($to) - strtotime($from);
		return $secs < 1 || $secs > self::MAX_SECONDS ? 'Durasi tidak wajar.' : NULL;
	}

	protected static function _tiktok_session(array $v)
	{
		$s = array('room_id' => $v['room_id'], 'judul' => mb_substr($v['judul'], 0, 255) ?: NULL, 'mulai' => self::_datetime($v['mulai']),
			'selesai' => self::_datetime($v['selesai']), 'gmv' => self::number_en($v['gmv']));
		$s['durasi_detik'] = strtotime($s['selesai']) - strtotime($s['mulai']);
		foreach (self::COUNTS as $k) $s[$k] = self::number_en($v[$k]);
		return $s;
	}

	/** @return array ringkasan sesi TikTok: omzet (jumlah GMV), pesanan, produk, sesi, durasi_detik, penonton, komentar */
	public static function tiktok_sum(array $sessions)
	{
		$sum = array('omzet' => array_sum(array_column($sessions, 'gmv')), 'omzet_dibuat' => NULL, 'sesi' => count($sessions),
			'durasi_detik' => array_sum(array_column($sessions, 'durasi_detik')), 'keranjang' => NULL);
		foreach (array('pesanan', 'produk', 'penonton', 'komentar') as $k) $sum[$k] = array_sum(array_column($sessions, $k));
		return $sum;
	}

	protected static function _tiktok_period(array $first)
	{
		$ok = preg_match('/^(\d{4}-\d{2}-\d{2})\s*~\s*(\d{4}-\d{2}-\d{2})$/', trim((string) $first[0]), $m);
		return $ok ? array($m[1], $m[2]) : NULL;
	}

	/** Sesi di luar bulan → ditolak; periode file yang tidak mencakup sebulan penuh → peringatan */
	protected static function _fit_tiktok(array $x, $month, array $whole)
	{
		$label = tanggal_indo($month.'-01', 'bulan');
		$keep  = array();
		foreach ($x['sesi'] as $s){
			if (substr($s['mulai'], 0, 7) === $month) $keep[] = $s;
			else $x['ditolak'][] = array('Room ID '.$s['room_id'],
				'Sesi '.tanggal_indo(substr($s['mulai'], 0, 10), 'short').' di luar '.$label.'.');
		}
		if ($x['sesi'] && ! $keep) throw new Domain_exception('Tidak ada sesi '.$label.' di file ini. Pastikan bulan yang dipilih benar.');
		if ($x['periode'] && ($x['periode'][0] > $whole[0] || $x['periode'][1] < $whole[1]))
			$x['peringatan'][] = 'Periode file '.self::_period_text($x['periode']).' tidak mencakup '.$label
				.' penuh — sesi di luar periode itu tidak ikut.';
		$x['sesi'] = $keep;
		$x['ringkasan'] = self::tiktok_sum($keep);
		return $x;
	}

	protected static function _shopee(array $rows, $at)
	{
		$cols = self::_columns($rows[$at], self::SHOPEE);
		$v = isset($rows[$at + 1]) ? self::_pick($rows[$at + 1], $cols) : NULL;
		if ( ! $v || $v['periode'] === '') throw new Domain_exception('Baris data ekspor Shopee kosong.');
		$ok = preg_match('/^(\d{2})-(\d{2})-(\d{4})\s*-\s*(\d{2})-(\d{2})-(\d{4})$/', $v['periode'], $m);
		if ( ! $ok) throw new Domain_exception('Periode Data "'.$v['periode'].'" tidak terbaca.');
		return array('platform' => 'shopee', 'periode' => array("$m[3]-$m[2]-$m[1]", "$m[6]-$m[5]-$m[4]"),
			'user_id' => preg_replace('/\D/', '', $v['user_id']), 'ringkasan' => self::_shopee_sum($v),
			'sesi' => array(), 'ditolak' => array());
	}

	protected static function _shopee_sum(array $v)
	{
		$secs = self::duration_id($v['durasi']);
		if ($secs === NULL) throw new Domain_exception('Jumlah Durasi Livestream "'.$v['durasi'].'" tidak terbaca.');
		$sum = array('durasi_detik' => $secs);
		foreach (array('omzet', 'omzet_dibuat', 'pesanan', 'produk', 'sesi', 'penonton', 'komentar', 'keranjang') as $k)
			$sum[$k] = self::number_id($v[$k]);
		return $sum;
	}

	/** @return array kunci => indeks kolom (kemunculan pertama judul) */
	protected static function _columns(array $header, array $map)
	{
		$header = array_map('trim', array_map('strval', $header));
		$cols = array();
		foreach ($map as $key => $title){
			$i = array_search($title, $header, TRUE);
			if ($i === FALSE)
				throw new Domain_exception('Kolom "'.$title.'" tidak ada di file. Unggah file ekspor asli dari Seller Center.');
			$cols[$key] = $i;
		}
		return $cols;
	}

	protected static function _pick(array $row, array $cols)
	{
		return array_map(function ($i) use ($row) { return isset($row[$i]) ? trim((string) $row[$i]) : ''; }, $cols);
	}

	protected static function _datetime($value)
	{
		$t = DateTime::createFromFormat('!Y-m-d H:i:s', $value);
		return $t && $t->format('Y-m-d H:i:s') === $value ? $value : NULL;
	}

	protected static function _period_text(array $p = NULL)
	{
		return $p ? rentang_tanggal($p[0], $p[1]) : '(tidak terbaca)';
	}
}
