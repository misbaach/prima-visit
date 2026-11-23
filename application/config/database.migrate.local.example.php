<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/*
 * Akun database khusus perintah migrasi (`php index.php migrate …`) — hak penuh atas database aplikasi. Cron harian memakai akun web.
 * Salin menjadi database.migrate.local.php (di folder yang sama) lalu isi. Aplikasi web tetap memakai database.local.php
 * dengan akun ber-hak SELECT, INSERT, UPDATE, DELETE saja. Jangan pernah menulis kata sandi asli di file contoh ini.
 */
$db_migrate = array(
	'username' => 'NAMA-AKUN-MIGRASI',
	'password' => 'ISI-KATA-SANDI-AKUN-MIGRASI',
);
