<?php

defined('BASEPATH') OR exit('No direct script access allowed');

$hook['pre_system'][] = array(
	'class'    => '',
	'function' => 'pf_security_headers',
	'filename' => 'Security_headers.php',
	'filepath' => 'hooks',
);
