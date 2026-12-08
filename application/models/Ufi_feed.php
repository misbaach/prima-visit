<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Satu jenis data dari API pabrik (United Farmatic) yang disinkronkan Ufi_sync_model::run — refactor Tahap 1, 8 Des 2026.
 * Alur sama untuk semua jenis: fetch(endpoint, request_body) → sync(rows) → summary(sum) → tercatat di ufi_sync_runs.
 * Penerap: Ufi_store_model (toko), Ufi_employee_model (karyawan), Ufi_absensi_model (absensi), Ufi_jadwal_model (jadwal).
 * Jenis baru (mis. produk) cukup menerapkan interface ini lalu didaftarkan di Ufi_sync_model::FEEDS.
 */
interface Ufi_feed {

	/** @return string nama endpoint API, mis. 'store', 'visit_store' */
	public function endpoint();

	/** @return array isi permintaan POST ke endpoint itu */
	public function request_body();

	/**
	 * Simpan baris dari API (dalam transaksi). Melempar RuntimeException bila jawaban tidak layak dipakai
	 * (mis. daftar toko kosong) — sinkron tercatat gagal & tidak ada yang diubah.
	 * @return array angka ringkasan (baru, diubah, …)
	 */
	public function sync(array $rows);

	/** @return string ringkasan untuk Pengaturan, log Cron & pesan "Sinkron sekarang" */
	public function summary(array $sum);
}
