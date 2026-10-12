<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/*
| Komponen tampilan (HTML) sistem desain Primaderma: ikon, badge, judul halaman, avatar, keadaan kosong,
| serta kelas Tailwind dasar (konstanta UI_*). Semua teks dari data di-escape di sini.
| Format angka/tanggal/nomor HP ada di format_helper.
*/

// Kelas dasar komponen (sistem desain Primaderma). Fokus: outline aksen global + cincin aksen pada input.
defined('UI_CARD')             OR define('UI_CARD', 'rounded-lg border border-line-200 bg-white');
defined('UI_LABEL')            OR define('UI_LABEL', 'block text-sm font-medium text-ink-900');
defined('UI_HELP')             OR define('UI_HELP', 'mt-1 text-xs text-ink-600');
defined('UI_INPUT')            OR define('UI_INPUT', 'mt-1.5 block w-full rounded-md border border-line-500 bg-white px-3 py-2 text-base text-ink-900 placeholder:text-ink-500 transition-colors focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent aria-[invalid=true]:border-red-700 disabled:bg-line-100 disabled:text-ink-600 lg:text-sm');
defined('UI_FILTER')           OR define('UI_FILTER', 'block min-h-11 w-full rounded-md border border-line-500 bg-white px-3 py-2 text-base text-ink-900 lg:min-h-10 lg:text-sm placeholder:text-ink-500 transition-colors focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent');
defined('UI_BTN')              OR define('UI_BTN', 'inline-flex min-h-11 items-center justify-center gap-2 rounded-md lg:min-h-10 border border-line-500 bg-white px-3.5 py-2 text-sm font-semibold text-ink-900 transition-colors hover:bg-paper active:bg-line-100 disabled:cursor-not-allowed disabled:opacity-50');
defined('UI_BTN_PRIMARY')      OR define('UI_BTN_PRIMARY', 'inline-flex min-h-11 items-center justify-center gap-2 rounded-md lg:min-h-10 border border-accent bg-accent px-3.5 py-2 text-sm font-semibold text-white transition-colors hover:border-accent-strong hover:bg-accent-strong active:bg-brand-pink-900 disabled:cursor-not-allowed disabled:opacity-50');
// Destruktif: OUTLINE untuk tombol pemicu (selalu diikuti konfirmasi), SOLID hanya untuk tombol final di dalam dialog
defined('UI_BTN_DANGER_OUTLINE') OR define('UI_BTN_DANGER_OUTLINE', 'inline-flex min-h-11 items-center justify-center gap-2 rounded-md lg:min-h-10 border border-red-700 bg-white px-3.5 py-2 text-sm font-semibold text-red-700 transition-colors hover:bg-red-50 disabled:cursor-not-allowed disabled:opacity-50');
defined('UI_BTN_DANGER')       OR define('UI_BTN_DANGER', 'inline-flex min-h-11 items-center justify-center gap-2 rounded-md lg:min-h-10 border border-red-700 bg-red-700 px-3.5 py-2 text-sm font-semibold text-white transition-colors hover:bg-red-800 disabled:cursor-not-allowed disabled:opacity-50');
defined('UI_ICON_BTN')         OR define('UI_ICON_BTN', 'inline-grid h-11 w-11 shrink-0 lg:h-10 lg:w-10 place-items-center rounded-md text-ink-600 transition-colors hover:bg-line-100 hover:text-ink-900');
// Tabel: wrapper scroll (header sticky di dalamnya), sel dengan kepadatan tinggi
defined('UI_TABLE_WRAP')       OR define('UI_TABLE_WRAP', 'scrollbar-thin overflow-x-auto xl:max-h-[70vh] xl:overflow-auto');
defined('UI_TH')               OR define('UI_TH', 'sticky top-0 z-10 whitespace-nowrap border-b border-line-300 bg-paper px-4 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-ink-600');
defined('UI_TD')               OR define('UI_TD', 'px-4 py-2.5');
// Tab/segmen (filter status, periode)
defined('UI_TABS')             OR define('UI_TABS', 'flex gap-1 overflow-x-auto rounded-md bg-line-100 p-1 text-sm font-medium');
defined('UI_TAB')              OR define('UI_TAB', 'flex min-h-10 items-center gap-1.5 whitespace-nowrap rounded px-3 py-1.5 lg:min-h-0 text-ink-600 transition-colors hover:text-ink-900');
defined('UI_TAB_ACTIVE')       OR define('UI_TAB_ACTIVE', 'flex min-h-10 items-center gap-1.5 whitespace-nowrap rounded bg-white lg:min-h-0 px-3 py-1.5 font-semibold text-ink-900 ring-1 ring-line-300');

if ( ! function_exists('icon'))
{
	/** SVG ikon outline (dekoratif: aria-hidden). Nama tak dikenal → sparkles. */
	function icon($name, $class = 'h-5 w-5')
	{
		$paths = icon_paths();
		$d     = isset($paths[$name]) ? $paths[$name] : $paths['sparkles'];
		return '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="'.$class.'" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="'.$d.'"/></svg>';
	}
}

if ( ! function_exists('icon_paths'))
{
	/** Peta nama ikon => path SVG dari config/icons.php (dimuat sekali per request) */
	function icon_paths()
	{
		static $paths = NULL;
		if ($paths === NULL)
		{
			$CI =& get_instance();
			$CI->config->load('icons', TRUE);
			$paths = $CI->config->item('paths', 'icons');
		}
		return $paths;
	}
}

if ( ! function_exists('status_badge'))
{
	/** Badge status: warna + teks + ikon (aman buta warna) — lihat status_badge_style() */
	function status_badge($status)
	{
		list($class, $ic) = status_badge_style($status);
		return '<span class="inline-flex items-center gap-1 whitespace-nowrap rounded-md px-1.5 py-0.5 text-xs font-semibold '.$class.'">'
			.icon($ic, 'h-3.5 w-3.5 shrink-0').html_escape($status).'</span>';
	}
}

if ( ! function_exists('status_badge_style'))
{
	/**
	 * Kelas & ikon badge — 5 keluarga dari sistem desain:
	 *   draft (putih, garis putus-putus, pensil) · terkirim (cream, kirim) · menunggu (peach, jam)
	 *   disetujui (mint, centang) · ditolak (pink + garis tegas, silang).
	 * "Menunggu …" (tahap surat permohonan) = keluarga menunggu. Status lain (arah stok) = badge netral dengan ikonnya sendiri.
	 *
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

if ( ! function_exists('status_badge_family'))
{
	/** Keluarga badge sebuah status; NULL = netral */
	function status_badge_family($status)
	{
		static $family = array(
			'Draft' => 'draft', 'Belum Mulai' => 'draft', 'Nonaktif' => 'draft', 'Dibatalkan' => 'draft', 'Belum diisi' => 'draft', 'Belum dicek' => 'draft', 'Disimpan' => 'draft',
			'Terkirim' => 'terkirim', 'Berjalan' => 'terkirim', 'Terjadwal' => 'terkirim',
			'Menunggu' => 'menunggu', 'Pending' => 'menunggu', 'Menipis' => 'menunggu', 'Ditutup Otomatis' => 'menunggu', 'Kurang baik' => 'menunggu',
			'Disetujui' => 'disetujui', 'Valid' => 'disetujui', 'Selesai' => 'disetujui', 'Aman' => 'disetujui', 'Aktif' => 'disetujui', 'Baik' => 'disetujui',
			'Ditolak' => 'ditolak', 'Habis' => 'ditolak', 'Gagal' => 'ditolak',
		);
		if (isset($family[$status])) return $family[$status];
		return strpos((string) $status, 'Menunggu ') === 0 ? 'menunggu' : NULL;
	}
}

if ( ! function_exists('type_badge'))
{
	/** Badge jenis produk/item (Jual, Tester, Sample; item "Purchase" ditampilkan "Beli") */
	function type_badge($jenis)
	{
		static $dot = array('Jual' => 'bg-brand-pink-400', 'Purchase' => 'bg-brand-pink-400', 'Tester' => 'bg-brand-peach-400', 'Sample' => 'bg-brand-cream-500');
		$label = $jenis === 'Purchase' ? 'Beli' : $jenis;
		return '<span class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-md border border-line-300 bg-white px-1.5 py-0.5 text-xs font-medium text-ink-700">'
			.'<span class="h-2 w-2 rounded-sm '.(isset($dot[$jenis]) ? $dot[$jenis] : 'bg-line-500').'" aria-hidden="true"></span>'.html_escape($label).'</span>';
	}
}

if ( ! function_exists('role_badge'))
{
	function role_badge($role, $label)
	{
		static $class = array(
			'admin'          => 'border-ink-900 bg-ink-900 text-white',
			'admin_wilayah'  => 'border-brand-mint-300 bg-brand-mint-100 text-brand-mint-800',
			'manager_retail' => 'border-brand-peach-300 bg-brand-peach-100 text-brand-peach-800',
			'tl'             => 'border-brand-pink-300 bg-brand-pink-100 text-brand-pink-800',
			'ba'             => 'border-line-300 bg-white text-ink-700',
		);
		$cls = isset($class[$role]) ? $class[$role] : 'border-line-300 bg-line-100 text-ink-700'; // role baru yang dibuat Admin
		return '<span class="inline-flex whitespace-nowrap rounded-md border px-1.5 py-0.5 text-xs font-semibold '.$cls.'">'.html_escape($label).'</span>';
	}
}

if ( ! function_exists('initials'))
{
	/** Inisial nama untuk avatar: huruf pertama kata pertama & terakhir */
	function initials($name)
	{
		$parts = preg_split('/\s+/', trim((string) $name));
		$first = mb_strtoupper(mb_substr($parts[0], 0, 1));
		return count($parts) > 1 ? $first.mb_strtoupper(mb_substr(end($parts), 0, 1)) : $first;
	}
}

if ( ! function_exists('avatar'))
{
	function avatar($name, $class = 'h-8 w-8 text-xs')
	{
		return '<span class="grid shrink-0 place-items-center rounded-full bg-brand-peach-100 font-semibold text-brand-peach-800 '.$class.'" aria-hidden="true">'.html_escape(initials($name)).'</span>';
	}
}

if ( ! function_exists('page_header'))
{
	/** Judul & subjudul selalu di-escape (teks biasa); $actions = HTML tombol yang dirakit view */
	function page_header($title, $subtitle = NULL, $actions = '')
	{
		return '<div class="mb-6 flex flex-col gap-4 border-b border-line-200 pb-5 sm:flex-row sm:items-end sm:justify-between">'
			.'<div class="min-w-0"><h1 class="font-display text-2xl font-semibold text-ink-900 sm:text-[1.75rem] sm:leading-tight">'.html_escape($title).'</h1>'
			.($subtitle ? '<p class="mt-1 max-w-3xl text-sm text-ink-600">'.html_escape($subtitle).'</p>' : '')
			.'</div>'
			.($actions ? '<div class="flex shrink-0 flex-wrap gap-2">'.$actions.'</div>' : '')
			.'</div>';
	}
}

if ( ! function_exists('empty_state'))
{
	function empty_state($title, $text = '', $ic = 'search')
	{
		return '<div class="px-6 py-12 text-center" role="status">'
			.'<span class="mx-auto block w-fit text-ink-500" aria-hidden="true">'.icon($ic, 'h-6 w-6').'</span>'
			.'<p class="mt-2 text-sm font-semibold text-ink-900">'.html_escape($title).'</p>'
			.($text ? '<p class="mt-1 text-sm text-ink-600">'.html_escape($text).'</p>' : '')
			.'</div>';
	}
}

if ( ! function_exists('json_attr'))
{
	/** JSON untuk atribut HTML (data-*), aman di dalam tanda kutip */
	function json_attr($data)
	{
		return htmlspecialchars(json_encode($data), ENT_QUOTES, 'UTF-8');
	}
}

if ( ! function_exists('js_json'))
{
	/** JSON untuk ditanam di <script>: karakter < > & ' " di-escape agar tidak bisa menutup tag script */
	function js_json($data)
	{
		return json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
	}
}

if ( ! function_exists('page_script'))
{
	/** <script src> untuk assets/js/<nama>.js; ?v= waktu ubah berkas agar cache browser ikut diperbarui */
	function page_script($name)
	{
		$path = 'assets/js/'.$name.'.js';
		return '<script src="'.base_url($path.'?v='.@filemtime(FCPATH.$path)).'"></script>';
	}
}

if ( ! function_exists('page_data'))
{
	/** Data PHP untuk JS halaman: <script type="application/json" id="$id">, dibaca dengan JSON.parse(...textContent) */
	function page_data($id, $data)
	{
		return '<script type="application/json" id="'.html_escape($id).'">'.js_json($data).'</script>';
	}
}
