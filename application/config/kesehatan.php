<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Kesehatan sistem (Pengaturan → Kesehatan sistem, Cron::cek_kesehatan & Cron::rapikan_log — docs/keputusan/2026-12-26-kesehatan-sistem.md).
 * Hanya nama, waktu & ukuran berkas yang dibaca; isi backup dan pesan log tidak pernah ditampilkan atau dikirim.
 *
 * - backup_dirs: folder backup yang dicari berurutan; yang pertama ada dipakai. Server cPanel: $HOME/backups (di luar
 *   public_html, cron 02:00 & 02:30 + rclone 03:00 — docs/OPERASIONAL.md §6); laptop: folder backup Task Scheduler.
 *   Uji otomatis (PF_STORAGE_DIR) memakai <storage>/backups agar tidak membaca backup sungguhan.
 * - log_dir: log aplikasi (log-YYYY-MM-DD.php) & keluaran cron (*.log) — dirapikan tiap malam.
 */
$_pf_uji = (bool) getenv('PF_STORAGE_DIR');

$config['backup_dirs'] = $_pf_uji ? array(PF_STORAGE_DIR.'backups') : array(dirname(FCPATH).'/backups', 'C:/laragon/backup/offline_primaderma');
/** Pola nama backup database (server, laptop) & arsip foto (server saja) */
$config['backup_db']   = array('db-*.sql.gz', 'offline_primaderma_*.sql.gz');
$config['backup_foto'] = array('foto-*.tar.gz');
/** Log rclone (salinan ke Google Drive pribadi) di folder backup server */
$config['rclone_log']  = 'rclone.log';
/** Backup / salinan dianggap terlambat setelah sekian jam (cron harian + kelonggaran 6 jam) */
$config['telat_jam']   = 30;
/** Backup lebih kecil dari ini dianggap gagal (mysqldump gagal tetap menulis file gzip ±20 byte) */
$config['min_bytes']   = 1024;

/**
 * Email peringatan ke Admin (sekali sehari untuk masalah yang sama). Hanya server Linux (cPanel) dan uji otomatis (outbox):
 * laptop Windows = staging tanpa Cron pabrik/Jubelio, jadi statusnya hanya tampil di halaman. CLI selalu "development",
 * sehingga ENVIRONMENT tidak bisa dipakai untuk membedakan server & laptop.
 */
$config['email_peringatan'] = $_pf_uji || DIRECTORY_SEPARATOR === '/';

$config['log_dir']        =$_pf_uji ? PF_STORAGE_DIR.'logs/' : APPPATH.'logs/';
/** Log aplikasi lebih lama dari sekian hari dihapus */
$config['log_simpan_hari'] = 30;
/** Keluaran cron (*.log) yang melewati batas dipangkas, menyisakan bagian terbaru */
$config['log_cron_maks']  = 1048576;
$config['log_cron_sisa']  = 262144;
