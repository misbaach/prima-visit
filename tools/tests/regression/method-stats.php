<?php
/**
 * Statistik panjang method kode aplikasi (konvensi: maks. 10 baris kode per method).
 * Baris dihitung tanpa baris kosong, komentar, dan baris yang hanya berisi kurung.
 *
 * Pemakaian: php method-stats.php [--check] [folder application]
 *   --check  keluar dengan kode 1 bila ada method > 10 baris di luar pengecualian (alat seed data demo)
 */
const LIMIT  = 10;
const FOLDERS = array('controllers', 'core', 'helpers', 'hooks', 'libraries', 'models');
const EXEMPT = array('controllers/Migrate.php', 'libraries/Dummy_data.php');
const BRACKETS_ONLY = array('', '{', '}', '};', '});', ')', ');');

$args  = array_slice($argv, 1);
$check = in_array('--check', $args, TRUE);
$root  = rtrim(str_replace('\\', '/', current(array_diff($args, array('--check'))) ?: dirname(__DIR__, 3).'/application'), '/');

$methods = array();
foreach (php_files($root) as $file)
{
	foreach (methods_in($file) as $method)
	{
		$method['file'] = substr($file, strlen($root) + 1);
		$methods[] = $method;
	}
}
usort($methods, function ($a, $b) { return $b['lines'] - $a['lines']; });
$over = array_filter($methods, function ($m) { return $m['lines'] > LIMIT && ! in_array($m['file'], EXEMPT, TRUE); });

report($methods, $over);
exit($check && $over ? 1 : 0);

/** Semua berkas .php di folder kode aplikasi (rekursif) */
function php_files($root)
{
	$files = array();
	foreach (FOLDERS as $folder)
	{
		if ( ! is_dir("$root/$folder")) continue;
		$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/$folder", FilesystemIterator::SKIP_DOTS));
		foreach ($iterator as $f) if ($f->getExtension() === 'php') $files[] = str_replace('\\', '/', $f->getPathname());
	}
	sort($files);
	return $files;
}

/** @return array daftar array(name, lines, params) untuk tiap fungsi bernama di berkas */
function methods_in($file)
{
	$tokens = token_get_all(file_get_contents($file));
	$found  = array();
	foreach ($tokens as $i => $token)
	{
		if ( ! is_array($token) || $token[0] !== T_FUNCTION) continue;
		$name = next_name($tokens, $i);
		if ($name === NULL) continue;                       // closure
		list($params, $body_start) = parameters($tokens, $i);
		if ($body_start === NULL) continue;                 // method abstrak / interface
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
	for ($k = $i; isset($tokens[$k]); $k++)
	{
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
	for ($m = $start; isset($tokens[$m]); $m++)
	{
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
