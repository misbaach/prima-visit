<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<div class="mx-auto max-w-lg py-16">
	<p class="text-xs font-bold uppercase tracking-widest text-accent">Akses ditolak</p>
	<h1 class="mt-2 text-3xl font-semibold text-ink-900">Anda tidak punya izin untuk halaman ini</h1>
	<p class="mt-3 text-sm text-ink-700">Akun <span class="font-semibold text-ink-900"><?= html_escape($user['nama_lengkap']) ?></span> (<?= html_escape($role_label) ?>) tidak memiliki permission yang dibutuhkan. Hubungi Admin bila Anda memerlukannya.</p>
	<a href="<?= site_url('dashboard') ?>" class="<?= UI_BTN_PRIMARY ?> mt-6"><?= icon('arrow-left', 'h-4 w-4') ?> Kembali ke Dashboard</a>
</div>
