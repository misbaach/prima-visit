<?php

$_SERVER['CI_ENV'] = 'production';

$root = dirname(__DIR__);
$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));

if (preg_match('#^/assets/[A-Za-z0-9._/-]+\.(css|js|woff2|png|jpg|svg|ico)$#', $path) && strpos($path, '..') === FALSE && is_file($root.$path)){
	return FALSE;
}

$_SERVER['SCRIPT_NAME']     = '/index.php';
$_SERVER['PHP_SELF']        = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = $root.'/index.php';
chdir($root);
require $root.'/index.php';
