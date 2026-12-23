<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/*
 * Halaman error mandiri — tanpa layout/sidebar, CSS & ilustrasi inline — untuk 403, 404, 419, 429, 500 & 503.
 * Tidak memakai database maupun library CI, jadi aman dipanggil dari hook (fatal error, mode perawatan) dan MY_Security.
 * Template: views/errors/html/error_page.html · ilustrasi maskot: views/errors/art/<kode>.svg
 */

/** kode => label, judul, pesan, tombol (lihat pf_error_page_buttons), json (pesan untuk permintaan AJAX) */
const PF_ERROR_PAGES = array(
	403 => array(
		'label' => 'Akses ditolak', 'judul' => 'Anda tidak punya izin untuk halaman ini',
		'pesan' => 'Akun Anda tidak memiliki hak yang dibutuhkan untuk membuka halaman ini. Hubungi Admin bila Anda memerlukannya.',
		'tombol' => array('home', 'back'), 'json' => 'Anda tidak memiliki izin untuk tindakan ini.',
	),
	404 => array(
		'label' => 'Halaman tidak ditemukan', 'judul' => 'Halaman yang Anda cari tidak ada',
		'pesan' => 'Alamat yang Anda buka tidak tersedia, sudah dipindahkan, atau berada di luar wilayah akses akun Anda.',
		'tombol' => array('home', 'back'), 'json' => 'Data tidak ditemukan atau di luar wilayah akses Anda.',
	),
	419 => array(
		'label' => 'Halaman kedaluwarsa', 'judul' => 'Halaman ini terlalu lama dibiarkan terbuka',
		'pesan' => 'Demi keamanan, halaman yang lama terbuka perlu dimuat ulang sebelum mengirim data. Kembali ke halaman sebelumnya, '
			.'muat ulang, lalu kirim lagi — isian yang belum terkirim mungkin perlu diketik ulang.',
		'tombol' => array('back', 'home'), 'json' => 'Sesi keamanan kedaluwarsa. Muat ulang halaman lalu coba lagi.',
	),
	429 => array(
		'label' => 'Terlalu banyak permintaan', 'judul' => 'Tunggu sebentar sebelum mencoba lagi',
		'pesan' => 'Terlalu banyak permintaan dalam waktu singkat. Pembatasan ini melindungi akun dari tebakan kata sandi.',
		'tombol' => array('login'), 'json' => 'Terlalu banyak permintaan. Tunggu sebentar lalu coba lagi.',
	),
	500 => array(
		'label' => 'Gangguan server', 'judul' => 'Layanan sedang bermasalah',
		'pesan' => 'Permintaan Anda belum bisa diproses. Data Anda aman — coba lagi dalam beberapa menit. Bila berulang, hubungi Admin.',
		'tombol' => array('retry', 'home'), 'json' => 'Layanan sedang bermasalah. Coba lagi dalam beberapa menit.',
	),
	503 => array(
		'label' => 'Sedang perawatan', 'judul' => 'Prima Field sedang diperbarui',
		'pesan' => 'Kami sedang memasang pembaruan. Biasanya hanya beberapa menit — muat ulang halaman ini sebentar lagi. Data Anda aman.',
		'tombol' => array('reload'), 'json' => 'Prima Field sedang diperbarui. Coba lagi beberapa menit lagi.',
	),
);

/** Kode lain dari show_error() (mis. 400) memakai teks umum & ilustrasi 500 */
const PF_ERROR_PAGE_OTHER = array(
	'label' => 'Terjadi kesalahan', 'judul' => 'Permintaan tidak bisa diproses',
	'pesan' => 'Coba lagi, atau kembali ke Beranda. Bila berulang, hubungi Admin.',
	'tombol' => array('home', 'back'), 'json' => 'Permintaan tidak bisa diproses.',
);

const PF_ERROR_STATUS_TEXT = array(
	400 => 'Bad Request', 403 => 'Forbidden', 404 => 'Not Found', 419 => 'Page Expired', 429 => 'Too Many Requests',
	500 => 'Internal Server Error', 503 => 'Service Unavailable',
);

/**
 * Kirim halaman error (atau JSON untuk permintaan AJAX) lalu hentikan permintaan.
 * @param array $opt detail (teks tambahan, juga pesan JSON), retry_after (detik)
 */
function pf_error_page_exit($code, array $opt = array())
{
	$code = (int) $code;
	if ( ! headers_sent()){
		$protocol = isset($_SERVER['SERVER_PROTOCOL']) ? $_SERVER['SERVER_PROTOCOL'] : 'HTTP/1.1';
		$text     = isset(PF_ERROR_STATUS_TEXT[$code]) ? PF_ERROR_STATUS_TEXT[$code] : 'Error';
		header($protocol.' '.$code.' '.$text, TRUE, $code);
		header('Content-Type: '.(pf_error_page_is_ajax() ? 'application/json' : 'text/html').'; charset=UTF-8');
		header('Cache-Control: no-store');
		if ( ! empty($opt['retry_after'])) header('Retry-After: '.(int) $opt['retry_after']);
	}
	echo pf_error_page_body($code, $opt);
	exit;
}

/** @return string HTML, atau JSON {ok:false, message} untuk permintaan AJAX */
function pf_error_page_body($code, array $opt = array())
{
	if ( ! pf_error_page_is_ajax()) return pf_error_page_html($code, $opt);
	$page = pf_error_page_content($code);
	return json_encode(array('ok' => FALSE, 'message' => empty($opt['detail']) ? $page['json'] : $opt['detail']));
}

/** @return string */
function pf_error_page_html($code, array $opt = array())
{
	$code = (int) $code;
	$page = pf_error_page_content($code);
	$art  = isset(PF_ERROR_PAGES[$code]) ? $code : 500;
	return strtr((string) @file_get_contents(VIEWPATH.'errors/html/error_page.html'), array(
		'{KODE}'    => $code,
		'{LABEL}'   => pf_error_page_e($page['label']),
		'{JUDUL}'   => pf_error_page_e($page['judul']),
		'{PESAN}'   => pf_error_page_e($page['pesan']),
		'{DETAIL}'  => empty($opt['detail']) ? '' : '<p class="detail" data-error-detail>'.pf_error_page_e($opt['detail']).'</p>',
		'{GAMBAR}'  => (string) @file_get_contents(VIEWPATH.'errors/art/'.$art.'.svg'),
		'{TOMBOL}'  => pf_error_page_buttons($page['tombol']),
		'{BERANDA}' => pf_error_page_e(pf_error_page_home()),
	));
}

/** @return array */
function pf_error_page_content($code)
{
	return isset(PF_ERROR_PAGES[$code]) ? PF_ERROR_PAGES[$code] : PF_ERROR_PAGE_OTHER;
}

/** Tombol yang alamatnya tersedia; yang pertama tampil sebagai tombol utama. @return string */
function pf_error_page_buttons(array $keys)
{
	$all = array(
		'home'   => array('Ke Beranda', pf_error_page_home()),
		'back'   => array('Kembali ke halaman sebelumnya', pf_error_page_referer()),
		'retry'  => array('Coba lagi', pf_error_page_retry()),
		'reload' => array('Muat ulang', pf_error_page_retry()),
		'login'  => array('Kembali ke halaman masuk', pf_error_page_home().'login'),
	);
	$html = '';
	foreach ($keys as $key){
		if ($all[$key][1] === NULL) continue;
		$class = $html === '' ? 'btn' : 'btn ghost';
		$html .= '<a class="'.$class.'" href="'.pf_error_page_e($all[$key][1]).'" data-error-action="'.$key.'">'.$all[$key][0].'</a>';
	}
	return $html;
}

/** Akar aplikasi (mis. "/" atau "/subfolder/"), dari SCRIPT_NAME — tanpa config CI. @return string */
function pf_error_page_home()
{
	$script = isset($_SERVER['SCRIPT_NAME']) ? (string) $_SERVER['SCRIPT_NAME'] : '/index.php';
	return rtrim(str_replace('\\', '/', dirname($script)), '/').'/';
}

/** Halaman asal di situs yang sama; formulir (POST) boleh kembali ke alamatnya sendiri, GET tidak. @return string|NULL */
function pf_error_page_referer()
{
	$ref  = isset($_SERVER['HTTP_REFERER']) ? (string) $_SERVER['HTTP_REFERER'] : '';
	$url  = parse_url($ref);
	$host = isset($url['host']) ? $url['host'].(isset($url['port']) ? ':'.$url['port'] : '') : '';
	$here = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';
	$same = preg_match('#^https?://#i', $ref) && isset($_SERVER['HTTP_HOST']) && strcasecmp($host, $_SERVER['HTTP_HOST']) === 0;
	$path = (isset($url['path']) ? $url['path'] : '/').(isset($url['query']) ? '?'.$url['query'] : '');
	return $same && ($path !== $here || pf_error_page_retry() === NULL) ? $ref : NULL;
}

/** Alamat halaman ini untuk "Coba lagi" — hanya GET dan hanya jalur lokal (bukan //host lain). @return string|NULL */
function pf_error_page_retry()
{
	$uri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';
	$get = ! isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] === 'GET';
	return $get && preg_match('#^/(?![/\\\\])#', $uri) ? $uri : NULL;
}

function pf_error_page_is_ajax()
{
	return isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
}

/** @return string */
function pf_error_page_e($text)
{
	return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
}
