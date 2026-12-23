<?php

defined('BASEPATH') OR exit('No direct script access allowed');

$hook['pre_system'][] = array(
	'class'    => '',
	'function' => 'pf_security_headers',
	'filename' => 'Security_headers.php',
	'filepath' => 'hooks',
);

$hook['pre_system'][] = array(
	'class'    => '',
	'function' => 'pf_error_page',
	'filename' => 'Error_page.php',
	'filepath' => 'hooks',
);

$hook['pre_system'][] = array(
	'class'    => '',
	'function' => 'pf_maintenance',
	'filename' => 'Maintenance.php',
	'filepath' => 'hooks',
);
