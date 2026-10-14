<?php

defined('BASEPATH') OR exit('No direct script access allowed');

$config['base_url']  = (string) getenv('SIGNATURE_BASE_URL');
$config['route']     = 'tanda-tangan';
$config['max_bytes'] = 2 * 1024 * 1024;
$config['types']     = array('jpg', 'jpeg', 'png');
