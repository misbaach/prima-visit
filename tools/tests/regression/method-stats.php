<?php
/**
 * Konvensi kode (REFACTOR_PLAN Langkah 6.2), dijalankan lewat `bash tools/tests/run.sh methods`:
 *  - method maks. LIMIT baris (tanpa komentar & baris kurung saja), kecuali alat seed di EXEMPT;
 *  - baris maks. LINE_LIMIT karakter (tab dihitung TAB) di FOLDERS (views/, migrations/, config/ tidak diperiksa).
 *    Baris panjang yang sudah ada tercatat di line-length-baseline.txt (file:baris + sidik isi baris, dicocokkan per file & sidik
 *    sehingga tidak terganggu nomor baris yang bergeser). Baris panjang BARU membuat --check gagal; daftar hanya boleh berkurang.
 * Opsi: --check (keluar 1 bila melanggar), --prune-baseline (buang entri yang sudah rapi, tidak pernah menambah),
 *       --init-baseline (buat daftar awal, hanya bila belum ada).
 */

const LIMIT  = 15;
const LINE_LIMIT = 140;
const TAB    = 4;
const FOLDERS = array('controllers', 'core', 'helpers', 'hooks', 'libraries', 'models');
const EXEMPT = array('controllers/Migrate.php', 'libraries/Dummy_data.php');
const BRACKETS_ONLY = array('', '{', '}', '};', '});', ')', ');');
const FLAGS  = array('--check', '--prune-baseline', '--init-baseline');
define('BASELINE', __DIR__.'/line-length-baseline.txt');

$args  = array_slice($argv, 1);
$check = in_array('--check', $args, TRUE);
$root  = rtrim(str_replace('\\', '/', current(array_diff($args, FLAGS)) ?: dirname(__DIR__, 3).'/application'), '/');
$files = php_files($root);

$methods = array();
foreach ($files as $file){
	foreach (methods_in($file) as $method){
		$method['file'] = substr($file, strlen($root) + 1);
		$methods[] = $method;
	}
}
usort($methods, function ($a, $b) { return $b['lines'] - $a['lines']; });
$over = array_filter($methods, function ($m) { return $m['lines'] > LIMIT && ! in_array($m['file'], EXEMPT, TRUE); });

$long = long_lines($files, $root);
if (in_array('--init-baseline', $args, TRUE) && ! is_file(BASELINE)) write_baseline($long);
$lines = split_long($long, read_baseline());
if (in_array('--prune-baseline', $args, TRUE) && $lines['fixed']) $lines = prune_baseline($lines);

report($methods, $over);
report_lines($lines);
exit($check && ($over || $lines['new']) ? 1 : 0);

function php_files($root)
{
	$files = array();
	foreach (FOLDERS as $folder){
		if ( ! is_dir("$root/$folder")) continue;
		$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/$folder", FilesystemIterator::SKIP_DOTS));
		foreach ($iterator as $f) if ($f->getExtension() === 'php') $files[] = str_replace('\\', '/', $f->getPathname());
	}
	sort($files);
	return $files;
}

/** @return array */
function methods_in($file)
{
	$tokens = token_get_all(file_get_contents($file));
	$found  = array();
	foreach ($tokens as $i => $token){
		if ( ! is_array($token) || $token[0] !== T_FUNCTION) continue;
		$name = next_name($tokens, $i);
		if ($name === NULL) continue;
		list($params, $body_start) = parameters($tokens, $i);
		if ($body_start === NULL) continue;
		$found[] = array('name' => $name, 'lines' => body_lines($tokens, $body_start), 'params' => $params);
	}
	return $found;
}

function next_name(array $tokens, $i)
{
	for ($j = $i + 1; isset($tokens[$j]) && is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE; $j++);
	return isset($tokens[$j]) && is_array($tokens[$j]) && $tokens[$j][0] === T_STRING ? $tokens[$j][1] : NULL;
}

/** @return array(jumlah parameter, indeks token '{' badan method atau NULL) */
function parameters(array $tokens, $i)
{
	$depth = 0; $params = 0;
	for ($k = $i; isset($tokens[$k]); $k++){
		$t = $tokens[$k];
		if ($t === '(') $depth++;
		elseif ($t === ')' && --$depth === 0) break;
		elseif ($depth === 1 && is_array($t) && $t[0] === T_VARIABLE) $params++;
	}
	for (; isset($tokens[$k]) && $tokens[$k] !== '{' && $tokens[$k] !== ';'; $k++);
	return array($params, isset($tokens[$k]) && $tokens[$k] === '{' ? $k : NULL);
}

function body_lines(array $tokens, $start)
{
	$depth = 0; $body = '';
	for ($m = $start; isset($tokens[$m]); $m++){
		$t = $tokens[$m];
		$text = is_array($t) ? $t[1] : $t;
		if ($t === '{' || (is_array($t) && in_array($t[0], array(T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES), TRUE))) $depth++;
		if ($t === '}' && --$depth === 0) break;
		$is_comment = is_array($t) && in_array($t[0], array(T_COMMENT, T_DOC_COMMENT), TRUE);
		$body .= $is_comment ? str_repeat("\n", substr_count($text, "\n")) : $text;
	}
	$lines = array_filter(array_map('trim', explode("\n", $body)), function ($line) { return ! in_array($line, BRACKETS_ONLY, TRUE); });
	return count($lines);
}

function report(array $methods, array $over)
{
	$many_params = array_filter($methods, function ($m) { return $m['params'] > 3; });
	printf("Total method: %d | > %d baris (di luar pengecualian): %d | parameter > 3: %d\n", count($methods), LIMIT, count($over), count($many_params));
	foreach ($over as $m) printf("  %3d baris  %s::%s\n", $m['lines'], $m['file'], $m['name']);
	echo "Terpanjang:\n";
	foreach (array_slice($methods, 0, 10) as $m) printf("  %3d baris  %s::%s%s\n", $m['lines'], $m['file'], $m['name'], in_array($m['file'], EXEMPT, TRUE) ? ' (pengecualian)' : '');
	echo "Parameter > 3:\n";
	foreach ($many_params as $m) printf("  %s::%s (%d)\n", $m['file'], $m['name'], $m['params']);
}

/** @return array baris > LINE_LIMIT: file, line, hash (sidik isi baris tanpa spasi tepi) */
function long_lines(array $files, $root)
{
	$long = array();
	foreach ($files as $file){
		foreach (file($file, FILE_IGNORE_NEW_LINES) as $i => $text){
			if (mb_strlen(str_replace("\t", str_repeat(' ', TAB), rtrim($text, "\r"))) <= LINE_LIMIT) continue;
			$long[] = array('file' => substr($file, strlen($root) + 1), 'line' => $i + 1, 'hash' => substr(sha1(trim($text)), 0, 12));
		}
	}
	return $long;
}

/** @return array "file<TAB>sidik" => jumlah entri di line-length-baseline.txt */
function read_baseline()
{
	$counts = array();
	if ( ! is_file(BASELINE)) return $counts;
	foreach (file(BASELINE, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $row){
		if ($row[0] === '#') continue;
		list($where, $hash) = explode("\t", $row) + array(1 => '');
		$key = preg_replace('/:\d+$/', '', $where)."\t".$hash;
		$counts[$key] = (isset($counts[$key]) ? $counts[$key] : 0) + 1;
	}
	return $counts;
}

/** @return array new (baris panjang yang belum tercatat), known (tercatat), fixed (jumlah entri baseline yang barisnya sudah rapi) */
function split_long(array $long, array $baseline)
{
	$new = $known = array();
	foreach ($long as $l){
		$key = $l['file']."\t".$l['hash'];
		if (empty($baseline[$key])){ $new[] = $l; continue; }
		$baseline[$key]--;
		$known[] = $l;
	}
	return array('new' => $new, 'known' => $known, 'fixed' => array_sum($baseline));
}

/** Tulis ulang daftar hanya dengan entri yang masih tercatat (nomor baris ikut diperbarui); baris baru TIDAK pernah ditambahkan */
function prune_baseline(array $lines)
{
	write_baseline($lines['known']);
	echo 'line-length-baseline.txt: '.$lines['fixed'].' entri yang sudah rapi dibuang.'.PHP_EOL;
	return array('fixed' => 0) + $lines;
}

function write_baseline(array $long)
{
	$rows = array('# Baris > '.LINE_LIMIT.' karakter yang sudah ada sebelum aturan ini (REFACTOR_PLAN 6.2): file:baris<TAB>sidik isi baris.',
		'# Hanya boleh berkurang. Setelah merapikan baris: php tools/tests/regression/method-stats.php --prune-baseline');
	foreach ($long as $l) $rows[] = $l['file'].':'.$l['line']."\t".$l['hash'];
	file_put_contents(BASELINE, implode("\n", $rows)."\n");
}

function report_lines(array $r)
{
	printf("Baris > %d karakter: %d tercatat di baseline, %d baru, %d entri baseline sudah rapi%s\n", LINE_LIMIT, count($r['known']), count($r['new']),
		$r['fixed'], $r['fixed'] ? ' (jalankan --prune-baseline)' : '');
	foreach ($r['new'] as $l) printf("  BARU  %s:%d\n", $l['file'], $l['line']);
}
