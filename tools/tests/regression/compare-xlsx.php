<?php

function parts($file)
{
	$zip = new ZipArchive();
	$zip->open($file);
	$out = array();
	for ($i = 0; $i < $zip->numFiles; $i++){
		$out[$zip->getNameIndex($i)] = preg_replace('#<dcterms:created[^<]*</dcterms:created>#', '', $zip->getFromIndex($i));
	}
	return $out;
}

$same = 0; $problems = array();
foreach (glob($argv[1].'/*.xlsx') as $a){
	$b = $argv[2].'/'.basename($a);
	if ( ! is_file($b)) { $problems[] = 'HILANG '.basename($a); continue; }
	$pa = parts($a); $pb = parts($b);
	if ($pa === $pb) { $same++; continue; }
	$problems[] = 'BEDA   '.basename($a).': '.implode(', ', array_keys(array_diff_assoc($pa, $pb) + array_diff_assoc($pb, $pa)));
}
echo "$same file Excel sama, ".count($problems)." beda\n";
foreach ($problems as $p) echo "  $p\n";
exit($problems ? 1 : 0);
