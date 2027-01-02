<?php

defined('BASEPATH') OR exit('No direct script access allowed');

defined('UI_CARD')             OR define('UI_CARD', 'rounded-lg border border-line-200 bg-white');
defined('UI_LABEL')            OR define('UI_LABEL', 'block text-sm font-medium text-ink-900');
defined('UI_HELP')             OR define('UI_HELP', 'mt-1 text-xs text-ink-600');
defined('UI_INPUT')            OR define('UI_INPUT', 'mt-1.5 block min-h-11 w-full rounded-md border border-line-500 bg-white px-3 py-2 text-base text-ink-900 placeholder:text-ink-500 transition-colors focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent aria-[invalid=true]:border-red-700 disabled:bg-line-100 disabled:text-ink-600 mouse:lg:min-h-10 lg:text-sm');
/** Kontrol isian ringkas di dalam tabel/baris (target, produk LogBook, pengecualian izin): tanpa lebar & padding — tambahkan sendiri */
defined('UI_CONTROL')          OR define('UI_CONTROL', 'min-h-11 rounded-md border border-line-500 bg-white text-sm tabular transition-colors focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent mouse:lg:min-h-9');
/** Tautan mandiri (bukan di dalam kalimat), mis. "Lihat semua" di kepala kartu: area sentuh 44px di bawah desktop */
// Tombol teks aksen (Ulangi, Ubah, Tambah …): sentuh 44 px, ringkas di desktop bermouse (audit UI 7 Des 2026)
defined('UI_BTN_TEXT')         OR define('UI_BTN_TEXT', 'inline-flex min-h-11 items-center gap-1 rounded-md px-2 text-sm font-medium '
	.'text-accent-strong transition-colors hover:bg-brand-pink-50 hover:text-brand-pink-800 mouse:lg:min-h-9');
defined('UI_LINK')             OR define('UI_LINK', 'inline-flex min-h-11 items-center gap-1 text-sm font-medium text-accent-strong transition-colors hover:text-brand-pink-800 mouse:lg:min-h-0');
defined('UI_FILTER')           OR define('UI_FILTER', 'block min-h-11 w-full rounded-md border border-line-500 bg-white px-3 py-2 text-base text-ink-900 mouse:lg:min-h-10 lg:text-sm placeholder:text-ink-500 transition-colors focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent');
defined('UI_BTN')              OR define('UI_BTN', 'inline-flex min-h-11 items-center justify-center gap-2 rounded-md mouse:lg:min-h-10 border border-line-500 bg-white px-3.5 py-2 text-sm font-semibold text-ink-900 transition-colors hover:bg-paper active:bg-line-100 disabled:cursor-not-allowed disabled:opacity-50');
defined('UI_BTN_PRIMARY')      OR define('UI_BTN_PRIMARY', 'inline-flex min-h-11 items-center justify-center gap-2 rounded-md mouse:lg:min-h-10 border border-accent bg-accent px-3.5 py-2 text-sm font-semibold text-white transition-colors hover:border-accent-strong hover:bg-accent-strong active:bg-brand-pink-900 disabled:cursor-not-allowed disabled:opacity-50');
defined('UI_BTN_ACCENT_OUTLINE') OR define('UI_BTN_ACCENT_OUTLINE', 'inline-flex min-h-11 items-center justify-center gap-2 rounded-md '
	.'mouse:lg:min-h-10 border border-accent bg-white px-3.5 py-2 text-sm font-semibold text-accent-strong transition-colors '
	.'hover:bg-brand-pink-50 active:bg-brand-pink-100 disabled:cursor-not-allowed disabled:opacity-50');
defined('UI_BTN_DANGER_OUTLINE') OR define('UI_BTN_DANGER_OUTLINE', 'inline-flex min-h-11 items-center justify-center gap-2 rounded-md mouse:lg:min-h-10 border border-red-700 bg-white px-3.5 py-2 text-sm font-semibold text-red-700 transition-colors hover:bg-red-50 disabled:cursor-not-allowed disabled:opacity-50');
defined('UI_BTN_DANGER')       OR define('UI_BTN_DANGER', 'inline-flex min-h-11 items-center justify-center gap-2 rounded-md mouse:lg:min-h-10 border border-red-700 bg-red-700 px-3.5 py-2 text-sm font-semibold text-white transition-colors hover:bg-red-800 disabled:cursor-not-allowed disabled:opacity-50');
defined('UI_ICON_BTN')         OR define('UI_ICON_BTN', 'inline-grid h-11 w-11 shrink-0 mouse:lg:h-10 mouse:lg:w-10 place-items-center rounded-md text-ink-600 transition-colors hover:bg-line-100 hover:text-ink-900');
defined('UI_TABLE_WRAP')       OR define('UI_TABLE_WRAP', 'scrollbar-thin overflow-x-auto xl:max-h-[70vh] xl:overflow-auto');
defined('UI_TH')               OR define('UI_TH', 'sticky top-0 z-10 whitespace-nowrap border-b border-line-300 bg-paper px-4 py-2.5 text-left text-xs font-medium text-ink-600');
defined('UI_TD')               OR define('UI_TD', 'px-4 py-2.5');
defined('UI_TABS')             OR define('UI_TABS', 'flex gap-1 overflow-x-auto rounded-md bg-line-100 p-1 text-sm font-medium');
defined('UI_TAB')              OR define('UI_TAB', 'flex min-h-11 items-center gap-1.5 whitespace-nowrap rounded px-3 py-1.5 mouse:lg:min-h-0 text-ink-600 transition-colors hover:text-ink-900');
defined('UI_TAB_ACTIVE')       OR define('UI_TAB_ACTIVE', 'flex min-h-11 items-center gap-1.5 whitespace-nowrap rounded bg-white mouse:lg:min-h-0 px-3 py-1.5 font-semibold text-ink-900 ring-1 ring-line-300');

if ( ! function_exists('icon')){
	function icon($name, $class = 'h-5 w-5')
	{
		$paths = icon_paths();
		$d     = isset($paths[$name]) ? $paths[$name] : $paths['sparkles'];
		return '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="'.$class.'" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="'.$d.'"/></svg>';
	}
}

if ( ! function_exists('icon_paths')){
	function icon_paths()
	{
		static $paths = NULL;
		if ($paths === NULL){
			$CI =& get_instance();
			$CI->config->load('icons', TRUE);
			$paths = $CI->config->item('paths', 'icons');
		}
		return $paths;
	}
}

if ( ! function_exists('status_badge')){
	function status_badge($status)
	{
		list($class, $ic) = status_badge_style($status);
		return '<span class="inline-flex items-center gap-1 whitespace-nowrap rounded-md px-1.5 py-0.5 text-xs font-semibold '.$class.'">'
			.icon($ic, 'h-3.5 w-3.5 shrink-0').html_escape($status).'</span>';
	}
}

if ( ! function_exists('status_badge_style')){
	/**
	 * @return array(kelas, nama ikon)
	 */
	function status_badge_style($status)
	{
		static $style = array(
			'draft'     => array('border border-dashed border-line-500 bg-white text-ink-700', 'pencil'),
			'terkirim'  => array('border border-brand-cream-300 bg-brand-cream-100 text-brand-cream-800', 'send'),
			'menunggu'  => array('border border-brand-peach-300 bg-brand-peach-100 text-brand-peach-800', 'clock'),
			'disetujui' => array('border border-brand-mint-300 bg-brand-mint-100 text-brand-mint-800', 'check-circle'),
			'ditolak'   => array('border border-brand-pink-700/50 bg-brand-pink-100 text-brand-pink-800', 'x-circle'),
		);
		static $neutral_icon = array('Masuk' => 'trend-up', 'Keluar' => 'trend-down');
		$family = status_badge_family($status);
		if ($family) return $style[$family];
		return array('border border-line-300 bg-line-100 text-ink-700', isset($neutral_icon[$status]) ? $neutral_icon[$status] : 'minus-circle');
	}
}

if ( ! function_exists('status_badge_family')){
	function status_badge_family($status)
	{
		static $family = array(
			'Draft' => 'draft', 'Belum Mulai' => 'draft', 'Nonaktif' => 'draft', 'Dibatalkan' => 'draft', 'Belum diisi' => 'draft', 'Belum dicek' => 'draft', 'Disimpan' => 'draft',
			'Terkirim' => 'terkirim', 'Berjalan' => 'terkirim', 'Terjadwal' => 'terkirim', 'Baru' => 'terkirim', 'Tidak aktif' => 'draft',
			'Menunggu' => 'menunggu', 'Pending' => 'menunggu', 'Menipis' => 'menunggu', 'Ditutup Otomatis' => 'menunggu', 'Kurang baik' => 'menunggu',
			'Cukup' => 'menunggu', 'Perlu perbaikan' => 'menunggu', 'Tidak berlaku' => 'draft', 'Kurang' => 'ditolak', 'Sesuai' => 'disetujui',   // checklist kunjungan TL
			'Disetujui' => 'disetujui', 'Valid' => 'disetujui', 'Selesai' => 'disetujui', 'Aman' => 'disetujui', 'Aktif' => 'disetujui', 'Baik' => 'disetujui',
			'Ditolak' => 'ditolak', 'Habis' => 'ditolak', 'Gagal' => 'ditolak', 'Invalid' => 'ditolak', 'Tidak hadir' => 'ditolak',
			'Hadir' => 'disetujui', 'Terlambat' => 'menunggu', 'Di luar jadwal' => 'draft', 'Diterima' => 'disetujui',   // jadwal pabrik
			'Berhasil' => 'disetujui', 'Belum pernah' => 'menunggu', 'Belum diatur' => 'menunggu',   // Pengaturan (Menyusul: netral)
			'Belum berjalan' => 'ditolak', 'Jumlah kurang' => 'menunggu', 'Rusak / ditolak' => 'ditolak', 'Dikirim' => 'terkirim',
			'Tidak sesuai' => 'ditolak', 'Normal' => 'disetujui', 'Perlu dicek' => 'ditolak', 'Tidak dipantau' => 'draft',
			'Setia' => 'disetujui', 'Potensial' => 'terkirim', 'Perlu perhatian' => 'menunggu', 'Hampir hilang' => 'ditolak',   // 074
			'Direncanakan' => 'draft', 'Dibalas' => 'menunggu', 'Membeli' => 'disetujui', 'Batal' => 'draft',   // follow up PDC (075)
		);
		if (isset($family[$status])) return $family[$status];
		return strpos((string) $status, 'Menunggu ') === 0 ? 'menunggu' : NULL;
	}
}

if ( ! function_exists('product_photo_url')){
	/**
	 * URL foto produk (migrasi 056) atau NULL bila belum ada. ?v= berganti saat foto diganti, karena foto di-cache browser 30 hari.
	 * @param array $p minimal id & foto
	 */
	function product_photo_url(array $p)
	{
		return empty($p['foto']) ? NULL : site_url('foto-produk/lihat/'.(int) $p['id']).'?v='.substr(sha1($p['foto']), 0, 10);
	}
}

if ( ! function_exists('product_thumb')){
	/**
	 * Thumbnail foto produk; tanpa foto → kotak ikon. Dekoratif (alt kosong) karena nama produk selalu tertulis di sebelahnya.
	 * @param string|NULL $url   product_photo_url()
	 * @param string      $size  kelas ukuran Tailwind, mis. 'h-10 w-10'
	 */
	function product_thumb($url, $size = 'h-10 w-10')
	{
		if ( ! $url) return '<span class="grid '.$size.' shrink-0 place-items-center rounded-md bg-line-100 text-ink-400" data-product-thumb="kosong">'.icon('cube', 'h-1/2 w-1/2').'</span>';
		return '<img src="'.html_escape($url).'" alt="" loading="lazy" decoding="async" class="'.$size.' shrink-0 rounded-md bg-line-100 object-cover ring-1 ring-inset ring-line-200" data-product-thumb="foto">';
	}
}

if ( ! function_exists('type_badge')){
	function type_badge($jenis)
	{
		static $dot = array('Jual' => 'bg-brand-pink-400', 'Purchase' => 'bg-brand-pink-400', 'Tester' => 'bg-brand-peach-400', 'Sample' => 'bg-brand-cream-500');
		$label = $jenis === 'Purchase' ? 'Beli' : $jenis;
		return '<span class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-md border border-line-300 bg-white px-1.5 py-0.5 text-xs font-medium text-ink-700">'
			.'<span class="h-2 w-2 rounded-sm '.(isset($dot[$jenis]) ? $dot[$jenis] : 'bg-line-500').'" aria-hidden="true"></span>'.html_escape($label).'</span>';
	}
}

if ( ! function_exists('role_badge')){
	function role_badge($role, $label)
	{
		static $class = array(   // Retail = pink, Primaderma Center = mint, Admin (semua bagian) = gelap — revisi UI Pengguna 26 Des 2026
			Role::ADMIN          => 'border-ink-900 bg-ink-900 text-white',
			Role::MANAGER_RETAIL => 'border-brand-pink-300 bg-brand-pink-100 text-brand-pink-800',
			Role::TL             => 'border-brand-pink-200 bg-brand-pink-50 text-brand-pink-800',
			Role::BA             => 'border-brand-pink-200 bg-white text-brand-pink-800',
			Role::SUPERVISOR_PDC => 'border-brand-mint-300 bg-brand-mint-100 text-brand-mint-800',
			Role::ADMIN_PDC      => 'border-brand-mint-200 bg-brand-mint-50 text-brand-mint-800',
			Role::BA_PDC         => 'border-brand-mint-200 bg-white text-brand-mint-800',
		);
		$cls = isset($class[$role]) ? $class[$role] : 'border-line-300 bg-line-100 text-ink-700'; // role baru yang dibuat Admin
		return '<span class="inline-flex whitespace-nowrap rounded-md border px-1.5 py-0.5 text-xs font-semibold '.$cls.'">'.html_escape($label).'</span>';
	}
}

if ( ! function_exists('initials')){
	/** Inisial avatar: huruf awal kata pertama & terakhir ("Rina Kartika" → RK), satu kata → dua huruf awal ("OLINE" → OL);
	 * keterangan dalam kurung & tanda baca diabaikan ("VIKKU MANTRA SAKTI (UFI)" → VS) */
	function initials($name)
	{
		$clean = preg_replace(array('/\([^)]*\)/u', '/[^\p{L}\p{N}\s]+/u'), ' ', (string) $name);
		$parts = preg_split('/\s+/u', trim($clean), -1, PREG_SPLIT_NO_EMPTY);
		if ( ! $parts) return '?';
		$word  = count($parts) > 1 ? mb_substr($parts[0], 0, 1).mb_substr(end($parts), 0, 1) : mb_substr($parts[0], 0, 2);
		return mb_strtoupper($word);
	}
}

if ( ! function_exists('avatar')){
	function avatar($name, $class = 'h-8 w-8 text-xs')
	{
		return '<span class="grid shrink-0 place-items-center rounded-full bg-line-100 font-semibold text-ink-700 ring-1 ring-inset ring-line-200 '.$class.'" aria-hidden="true">'.html_escape(initials($name)).'</span>';
	}
}

if ( ! function_exists('trend_poin')){
	/** Naik/turun persentase dibanding bulan sebelumnya ("▲ 1,5 poin" hijau / "▼ 2,0 poin" merah muda / "tetap") */
	function trend_poin($now, $prev)
	{
		$d = round((float) $now - (float) $prev, 1);
		if (abs($d) < 0.05) return '<span class="text-ink-500" data-trend="0">tetap</span>';
		$up = $d > 0;
		return '<span class="inline-flex items-center gap-0.5 font-medium '.($up ? 'text-brand-mint-800' : 'text-brand-pink-800').'" data-trend="'.$d.'">'.icon($up ? 'trend-up' : 'trend-down', 'h-3.5 w-3.5')
			.'<span class="sr-only">'.($up ? 'naik' : 'turun').'</span> '.number_format(abs($d), 1, ',', '.').' poin</span>';
	}
}

if ( ! function_exists('trend_persen')){
	/** Naik/turun persen dibanding periode sebelumnya ("▲ 12%" hijau / "▼ 5%" merah muda / "tetap"); pembanding 0 → "belum ada
	 * pembanding". $style: ikon (ikon tren), panah ("▲ 12%"), kata ("▲ Naik 12%"),
	 * chip (berlatar hijau / merah muda / abu, KPI Laporan Pembeli Online) */
	function trend_persen($now, $prev, $style = 'ikon')
	{
		$flat = $style === 'chip' ? 'rounded bg-line-100 px-1.5 py-0.5 text-xs font-semibold text-ink-700' : 'text-ink-500';
		if ((float) $prev <= 0) return '<span class="'.$flat.'" data-trend="baru">belum ada pembanding</span>';
		$d = (int) round(((float) $now - (float) $prev) / (float) $prev * 100);
		if ($d === 0) return '<span class="'.$flat.'" data-trend="0">tetap</span>';
		list($up, $icon) = array($d > 0, $style === 'ikon');
		$mark = $icon ? icon($up ? 'trend-up' : 'trend-down', 'h-3.5 w-3.5') : '<span aria-hidden="true">'.($up ? '▲' : '▼').'</span>';
		$chip = $style === 'chip' ? ' rounded px-1.5 py-0.5 text-xs font-semibold '.($up ? 'bg-brand-mint-50' : 'bg-brand-pink-50') : '';
		$word = $style === 'kata' ? ' '.($up ? 'Naik' : 'Turun') : '<span class="sr-only">'.($up ? 'naik' : 'turun').'</span>';
		return '<span class="inline-flex items-center '.($icon ? 'gap-0.5' : 'gap-1').' font-medium'.$chip.' '
			.($up ? 'text-brand-mint-800' : 'text-brand-pink-800').'" data-trend="'.$d.'">'.$mark.$word.' '.abs($d).'%</span>';
	}
}

if ( ! function_exists('stat_tile')){
	/**
	 * Ubin angka ringkasan (KPI): label kecil, angka besar `tabular`, satuan & subteks opsional — jarak & warna seragam (audit proporsi).
	 * $label = teks biasa (di-escape); $value_html = angka yang sudah diformat (HTML terpercaya). $o:
	 * unit (teks satuan kecil), sub (HTML terpercaya; array = beberapa baris), label_html (label berikon/berspan), tone (warna angka),
	 * size (ukuran angka, bawaan text-2xl), value_attr (atribut angka), href (wadah jadi <a>), class & attr (wadah), extra (HTML di dasar).
	 * Wadah bertanda data-stat-tile (uji proporsi).
	 */
	function stat_tile($label, $value_html, array $o = array())
	{
		$o += array('unit' => '', 'sub' => array(), 'label_html' => html_escape($label), 'tone' => 'text-ink-900', 'size' => 'text-2xl',
			'value_attr' => '', 'href' => '', 'class' => '', 'attr' => '', 'extra' => '');
		$unit = $o['unit'] !== '' ? ' <span class="text-sm font-normal text-ink-500">'.html_escape($o['unit']).'</span>' : '';
		$html = '<p class="text-sm text-ink-600">'.$o['label_html']."</p>\n"
			.'<p class="mt-1 '.$o['size'].' font-semibold tabular '.$o['tone'].'" '.$o['value_attr'].'>'.$value_html.$unit."</p>\n";
		foreach ((array) $o['sub'] as $line) $html .= '<p class="mt-1 text-xs text-ink-600">'.$line."</p>\n";
		$tag = $o['href'] !== '' ? 'a' : 'div';
		$href = $o['href'] !== '' ? ' href="'.$o['href'].'"' : '';
		return '<'.$tag.$href.' class="'.UI_CARD.' block p-4 '.$o['class'].'" data-stat-tile '.$o['attr'].">\n"
			.$html.$o['extra'].'</'.$tag.'>';
	}
}

if ( ! function_exists('back_button')){
	/** Tombol "Kembali" ke halaman induk (MY_Controller::render → page_back); kosong di halaman menu. JS memakai history.back() bila datang dari induk. */
	function back_button()
	{
		$url = get_instance()->load->get_var('page_back');
		return $url ? '<a href="'.site_url($url).'" class="'.UI_BTN.'" data-back>'.icon('arrow-left', 'h-4 w-4').' Kembali</a>' : '';
	}
}

if ( ! function_exists('page_header')){
	/**
	 * Judul halaman + tombol aksi. Urutan aksi: Kembali (otomatis) → aksi sekunder (Rekap, Ekspor) → satu aksi utama
	 * (Tambah / Input / Buat) paling kanan. Bila langsung diikuti tab bergaris bawah (data-an-tabs, Analitik), garis kepala
	 * dilepas: garis tab yang dipakai.
	 */
	function page_header($title, $subtitle = NULL, $actions = '')
	{
		$actions = back_button().$actions;
		return '<div class="mb-6 flex flex-col gap-4 border-b border-line-200 pb-5 sm:flex-row sm:items-end sm:justify-between'
			.' [&:has(+[data-an-tabs])]:mb-0 [&:has(+[data-an-tabs])]:border-b-0 [&:has(+[data-an-tabs])]:pb-3">'
			.'<div class="min-w-0"><h1 class="text-2xl text-ink-900 sm:leading-tight">'.html_escape($title).'</h1>'
			.($subtitle ? '<p class="mt-1 max-w-2xl text-sm text-ink-600">'.html_escape($subtitle).'</p>' : '')
			.'</div>'
			.($actions ? '<div class="flex shrink-0 flex-wrap gap-2">'.$actions.'</div>' : '')
			.'</div>';
	}
}

if ( ! function_exists('empty_state')){
	function empty_state($title, $text = '', $ic = 'search')
	{
		return '<div class="px-6 py-12 text-center" role="status">'
			.'<span class="mx-auto block w-fit text-ink-500" aria-hidden="true">'.icon($ic, 'h-6 w-6').'</span>'
			.'<p class="mt-2 text-sm font-semibold text-ink-900">'.html_escape($title).'</p>'
			.($text ? '<p class="mt-1 text-sm text-ink-600">'.html_escape($text).'</p>' : '')
			.'</div>';
	}
}

if ( ! function_exists('json_attr')){
	function json_attr($data)
	{
		return htmlspecialchars(json_encode($data), ENT_QUOTES, 'UTF-8');
	}
}

if ( ! function_exists('js_json')){
	function js_json($data)
	{
		return json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
	}
}

if ( ! function_exists('page_script')){
	function page_script($name)
	{
		$path = 'assets/js/'.$name.'.js';
		return '<script src="'.base_url($path.'?v='.@filemtime(FCPATH.$path)).'"></script>';
	}
}

if ( ! function_exists('page_data')){
	function page_data($id, $data)
	{
		return '<script type="application/json" id="'.html_escape($id).'">'.js_json($data).'</script>';
	}
}

if ( ! function_exists('filter_toggle')){
	/** Tombol buka/tutup filter tambahan di HP (form[data-filter-form]); jumlah filter aktif diisi app.js */
	function filter_toggle()
	{
		return '<button type="button" class="inline-flex min-h-11 items-center justify-center gap-2 rounded-md border border-line-500 bg-white px-3.5 py-2 text-sm font-semibold text-ink-900 md:hidden" aria-expanded="false" data-filter-toggle>'
			.icon('adjust', 'h-4 w-4').' Filter</button>';
	}
}

if ( ! function_exists('pabrik_nama')){
	/**
	 * Nama akun / toko dari catatan pabrik, atau "Belum dikenal · kode" bila kodenya belum ditautkan; $link = tombol Tautkan
	 * ke Pengaturan → Kode pabrik (Admin, migrasi 123). $jenis 'karyawan' | 'toko'.
	 */
	function pabrik_nama($name, $code, $jenis, $link = FALSE)
	{
		if ($name !== NULL && $name !== '') return html_escape($name);
		$out = '<span class="text-ink-600" data-pabrik-unknown>Belum dikenal · <span class="tabular">'.html_escape($code).'</span></span>';
		if ( ! $link) return $out;
		return $out.' <a href="'.site_url('pengaturan/kode').'#'.html_escape(rawurlencode($jenis.'-'.$code)).'" class="'.UI_LINK.'"'
			.' data-pabrik-link>Tautkan</a>';
	}
}
