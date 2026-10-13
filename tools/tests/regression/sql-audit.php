<?php

$log = file_get_contents($argv[1]);
preg_match_all("/^\S+\s+(\d+) Query\tselect @@version_comment/m", $log, $cli);
$cli_threads = array_flip($cli[1]);

preg_match_all("/^\S+\s+(\d+) Query\t((?:UPDATE|DELETE)[\s\S]*?)(?=\n\d{4}-\d{2}-\d{2}T|\z)/m", $log, $m, PREG_SET_ORDER);
$bad = array();
foreach ($m as $q){
	$sql = preg_replace('/\s+/', ' ', $q[2]);
	if (isset($cli_threads[$q[1]]) || stripos($sql, 'WHERE') !== FALSE || is_migration($sql)) continue;
	$bad[substr($sql, 0, 160)] = TRUE;
}
echo count($m), ' UPDATE/DELETE diperiksa, tanpa WHERE: ', count($bad), "\n";
foreach (array_keys($bad) as $sql) echo "  $sql\n";
exit($bad ? 1 : 0);

function is_migration($sql)
{
	return preg_match('/^UPDATE (`migrations` SET `version`|logbooks SET status_validasi|cities c JOIN|logbooks l JOIN customers c)/', $sql) === 1;
}
