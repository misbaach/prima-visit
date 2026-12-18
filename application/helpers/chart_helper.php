<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Grafik garis SVG sederhana dari server (tanpa pustaka JS; dipakai tab Analisis Kulit Data Customer, 17 Des 2026).
 * Garis lurus antar titik + angka di tiap titik agar mudah dibaca; sumbu Y mulai 0.
 * Seri: label, values (angka | NULL per label), tone (CHART_TONES), dash (garis putus — mis. pembanding), unit (mis. '%').
 */
const CHART_TONES = array(
	'pink'  => array('stroke-brand-pink-700', 'fill-brand-pink-700', 'bg-brand-pink-700'),
	'mint'  => array('stroke-brand-mint-700', 'fill-brand-mint-700', 'bg-brand-mint-700'),
	'peach' => array('stroke-brand-peach-600', 'fill-brand-peach-700', 'bg-brand-peach-600'),
	'ink'   => array('stroke-ink-500', 'fill-ink-600', 'bg-ink-500'),
);
const CHART_BOX = array(60, 22, 540, 166);   // kiri, atas, lebar, tinggi area plot (viewBox 640 × 220; sisa kanan untuk label tepi)
const CHART_EDGE = 100;                        // lebar viewBox − lebar area plot (label sumbu Y kiri + label tepi kanan)

if ( ! function_exists('line_chart')){
	/**
	 * @param string[] $labels label sumbu X @param array[] $series @param string $title judul untuk pembaca layar
	 * @param int $width lebar viewBox — grafik selebar kartu memakai 960, kartu setengah lebar 520, agar huruf tetap seukuran
	 */
	function line_chart(array $labels, array $series, $title, $width = 640)
	{
		chart_box($width);
		$max = chart_max($series);
		$svg = chart_grid($max).chart_x_labels($labels);
		foreach ($series as $i => $s) {
			$other = isset($series[1 - $i]) && $i < 2 ? array_values($series[1 - $i]['values']) : array();
			$svg  .= chart_series($s + array('other' => $other, 'first' => $i === 0), $max);
		}
		$wrap = '<div class="overflow-x-auto rounded focus-visible:outline focus-visible:outline-2 focus-visible:outline-accent"'
			.' tabindex="0">';
		$min  = $width < 640 ? 'min-w-[400px]' : 'min-w-[520px]';
		$open = '<svg viewBox="0 0 '.(int) $width.' 220" class="h-auto w-full '.$min.'" role="img"'
			.' aria-label="'.html_escape($title).'">';
		return $wrap.$open.$svg.'</svg></div>'.(count($series) > 1 ? chart_legend($series) : '');
	}
}

if ( ! function_exists('chart_max')){
	/** Batas atas sumbu Y: kelipatan rapi di atas nilai terbesar */
	function chart_max(array $series)
	{
		$values = array_filter(array_merge(...array_column($series, 'values')), 'is_numeric');
		$top    = $values ? max($values) : 0;
		$step   = $top > 50 ? 20 : ($top > 20 ? 10 : 5);
		return max($step, (int) ceil(($top * 1.15) / $step) * $step);
	}
}

if ( ! function_exists('chart_ticks')){
	/** Garis bantu sumbu Y dengan langkah rapi (1 / 2 / 2,5 / 5 × 10ⁿ) yang mencakup $top: 703 rb → 0, 250, 500, 750 rb */
	function chart_ticks($top, $lines = 3)
	{
		$raw  = max((float) $top, 1) / $lines;
		$mag  = pow(10, floor(log10($raw)));
		$step = $mag * 10;
		foreach (array(1, 2, 2.5, 5) as $f) if ($f * $mag >= $raw) { $step = $f * $mag; break; }
		return range(0, ceil(max((float) $top, 1) / $step) * $step, $step);
	}
}

if ( ! function_exists('chart_box')){
	/** Area plot grafik yang sedang digambar: line_chart() mengatur lebarnya, chart_point() & chart_grid() membacanya */
	function chart_box($width = NULL)
	{
		static $box = CHART_BOX;
		if ($width !== NULL) $box[2] = (int) $width - CHART_EDGE;
		return $box;
	}
}

if ( ! function_exists('chart_point')){
	/** @return float[] x, y titik ke-$i dari $n untuk nilai $v */
	function chart_point($i, $n, array $v)
	{
		list($l, $t, $w, $h) = chart_box();
		$x = $n > 1 ? $l + $i * $w / ($n - 1) : $l + $w / 2;
		return array(round($x, 1), round($t + $h - $v[0] / $v[1] * $h, 1));
	}
}

if ( ! function_exists('chart_grid')){
	function chart_grid($max)
	{
		list($l, $t, $w, $h) = chart_box();
		$out = '';
		foreach (array(0, 0.5, 1) as $f) {
			$y = round($t + $h - $f * $h, 1);
			$out .= '<line x1="'.$l.'" x2="'.($l + $w).'" y1="'.$y.'" y2="'.$y.'" class="stroke-line-200" stroke-dasharray="3 3"/>'
				.'<text x="'.($l - 18).'" y="'.($y + 4).'" text-anchor="end" class="fill-ink-600 text-[13px]">'.angka($max * $f).'</text>';
		}
		return $out;
	}
}

if ( ! function_exists('chart_x_labels')){
	function chart_x_labels(array $labels)
	{
		$out = '';
		foreach (array_values($labels) as $i => $label) {
			list($x) = chart_point($i, count($labels), array(0, 1));
			$out .= '<text x="'.$x.'" y="212" text-anchor="middle" class="fill-ink-600 text-[13px]">'.html_escape($label).'</text>';
		}
		return $out;
	}
}

if ( ! function_exists('chart_series')){
	/** Garis + titik + angka; angka di bawah titik bila nilainya lebih rendah dari seri lain di tanggal yang sama (agar tidak bertumpuk) */
	function chart_series(array $s, $max)
	{
		$tone = CHART_TONES[$s['tone']];
		$n    = count($s['values']);
		$pts  = $dots = '';
		foreach (array_values($s['values']) as $i => $v) {
			if ( ! is_numeric($v)) continue;
			list($x, $y) = chart_point($i, $n, array($v, $max));
			$o     = isset($s['other'][$i]) && is_numeric($s['other'][$i]) ? (float) $s['other'][$i] : NULL;
			$below = $o !== NULL && ($v < $o || ($v == $o && ! $s['first']));
			$pts  .= $x.','.$y.' ';
			$dots .= '<circle cx="'.$x.'" cy="'.$y.'" r="3.5" class="'.$tone[1].'"/>'
				.'<text x="'.$x.'" y="'.($below ? $y + 16 : $y - 8).'" text-anchor="middle" class="'.$tone[1].' text-[13px] font-semibold">'
				.angka(round($v)).(isset($s['unit']) ? $s['unit'] : '').'</text>';
		}
		$dash = empty($s['dash']) ? '' : ' stroke-dasharray="5 4"';
		return '<polyline points="'.trim($pts).'" fill="none" stroke-width="2" class="'.$tone[0].'"'.$dash.'/>'.$dots;
	}
}

if ( ! function_exists('chart_legend')){
	function chart_legend(array $series)
	{
		$out = '';
		foreach ($series as $s) {
			$mark = empty($s['dash']) ? 'h-0.5 w-4' : 'h-0.5 w-4 opacity-60';
			$out .= '<li class="inline-flex items-center gap-1.5">'
				.'<span class="'.$mark.' '.CHART_TONES[$s['tone']][2].'" aria-hidden="true"></span>'.html_escape($s['label']).'</li>';
		}
		return '<ul class="mt-2 flex flex-wrap justify-center gap-x-4 gap-y-1 text-xs text-ink-700">'.$out.'</ul>';
	}
}
