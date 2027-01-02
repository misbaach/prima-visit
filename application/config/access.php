<?php

defined('BASEPATH') OR exit('No direct script access allowed');

$config['roles'] = array(
	'ba'             => array('id' => 1, 'nama_role' => 'Beauty Advisor', 'deskripsi' => 'Mengisi LogBook customer di toko tempatnya bertugas'),
	'tl'             => array('id' => 2, 'nama_role' => 'Team Leader', 'deskripsi' => 'Mengunjungi toko dan memantau kinerja BA di wilayahnya'),
	'admin'          => array('id' => 3, 'nama_role' => 'Admin', 'deskripsi' => 'Mengelola data master, akun, dan permission'),
	'manager_retail' => array('id' => 5, 'nama_role' => 'Manager Retail', 'deskripsi' => 'Memvalidasi surat permohonan, memantau kunjungan TL & seluruh BA'),
	// Primaderma Center (migrasi 068, docs/RANCANGAN-PDC.md): unit terpisah, tidak melihat data toko lapangan
	'ba_pdc'         => array('id' => 6, 'nama_role' => 'BA PDC', 'deskripsi' => 'Beauty Advisor Primaderma Center: melayani pelanggan toko PDC'),
	'supervisor_pdc' => array('id' => 7, 'nama_role' => 'Supervisor PDC', 'deskripsi' => 'Kepala toko Primaderma Center: memantau tim & penjualan PDC'),
	'admin_pdc'      => array('id' => 8, 'nama_role' => 'Admin PDC', 'deskripsi' => 'Pengelola modul Primaderma Center: template WhatsApp, aturan otomatis, sinkron Jubelio, ekspor'),
	// Analitik gabungan PR 4 (migrasi 119, docs/keputusan/2026-12-27-analitik-gabungan.md §3): nasional, Retail + PDC + Online
	'direktur'       => array('id' => 9, 'nama_role' => 'Direktur', 'deskripsi' => 'Membaca laporan penjualan semua kanal (tampilan eksekutif, angka saja)'),
	'manager_pe'     => array('id' => 10, 'nama_role' => 'Manager PE', 'deskripsi' => 'Product Executive: laporan penjualan semua kanal (tampilan eksekutif) & penanda harga / promo'),
	'pe'             => array('id' => 11, 'nama_role' => 'PE', 'deskripsi' => 'Product Executive: Analitik semua kanal & penanda harga / promo'),
);

$config['permissions'] = array(
	array('kode_fitur' => 'logbook.create',      'nama_fitur' => 'Input LogBook customer',              'modul' => 'LogBook'),
	array('kode_fitur' => 'logbook.view_own',    'nama_fitur' => 'Lihat LogBook milik sendiri',         'modul' => 'LogBook'),
	array('kode_fitur' => 'logbook.view_all',    'nama_fitur' => 'Lihat LogBook seluruh tim',           'modul' => 'LogBook'),
	array('kode_fitur' => 'logbook.edit',        'nama_fitur' => 'Edit LogBook (semua isian; stok & data customer ikut dikoreksi)', 'modul' => 'LogBook'),   // Admin (105)
	array('kode_fitur' => 'followup.manage',     'nama_fitur' => 'Follow up WhatsApp customer milik sendiri & template pribadi', 'modul' => 'Follow up'),   // BA (094)
	array('kode_fitur' => 'followup.view_all',   'nama_fitur' => 'Pantau follow up WhatsApp BA (rekap per toko & daftar, baca saja; TL & MR sesuai wilayah)', 'modul' => 'Follow up'),   // Admin (094); TL & MR (098)
	array('kode_fitur' => 'followup.analitik',   'nama_fitur' => 'Buat follow up WhatsApp Retail dari hasil filter Analitik (masuk ke BA terakhir yang melayani)', 'modul' => 'Follow up'),   // Admin, MR, TL (109)
	array('kode_fitur' => 'followup.handover',   'nama_fitur' => 'Pindahkan follow up BA nonaktif ke BA lain (per toko)', 'modul' => 'Follow up'),   // Admin (098)
	array('kode_fitur' => 'followup.template',   'nama_fitur' => 'Kelola template WhatsApp bersama untuk semua BA', 'modul' => 'Follow up'),   // Admin (094)
	array('kode_fitur' => 'stok.view',           'nama_fitur' => 'Lihat stok toko & kondisi tester',    'modul' => 'Stok'),
	array('kode_fitur' => 'stok.manage',         'nama_fitur' => 'Penyesuaian stok Produk Jual & Sample', 'modul' => 'Stok'),
	array('kode_fitur' => 'stok.kondisi_tester', 'nama_fitur' => 'Catat kondisi tester (BA: toko di kotanya)', 'modul' => 'Stok'),
	array('kode_fitur' => 'stok.opname',         'nama_fitur' => 'Stok opname Produk Jual (BA: toko di kotanya)', 'modul' => 'Stok'),
	array('kode_fitur' => 'stok.verifikasi_selisih', 'nama_fitur' => 'Verifikasi selisih stok opname',  'modul' => 'Stok'),   // Admin (067; TL dicabut 108, MR 111)
	array('kode_fitur' => 'stok_tl.view',        'nama_fitur' => 'Lihat stok sample & tester di TL (TL: stoknya sendiri)', 'modul' => 'Stok'),   // 124
	array('kode_fitur' => 'stok_tl.manage',      'nama_fitur' => 'Koreksi stok TL & isi stok awal', 'modul' => 'Stok'),   // Admin (124)
	array('kode_fitur' => 'stok_tl.kirim',       'nama_fitur' => 'Catat kiriman sample & tester ke TL', 'modul' => 'Stok'),   // PE & Admin (125)
	array('kode_fitur' => 'target.manage',       'nama_fitur' => 'Atur target / KPI toko & BA',         'modul' => 'Target'),
	array('kode_fitur' => 'target.view_own',     'nama_fitur' => 'Lihat target & pencapaian sendiri',   'modul' => 'Target'),
	array('kode_fitur' => 'performa.view',       'nama_fitur' => 'Lihat performa Beauty Advisor',       'modul' => 'Laporan'),
	array('kode_fitur' => 'laporan.penjualan',   'nama_fitur' => 'Laporan penjualan & sample',          'modul' => 'Laporan'),
	array('kode_fitur' => 'laporan.export',      'nama_fitur' => 'Ekspor laporan (Excel)',          'modul' => 'Laporan'),
	array('kode_fitur' => 'permohonan.create',   'nama_fitur' => 'Buat surat permohonan produk',        'modul' => 'Permohonan'),
	array('kode_fitur' => 'permohonan.approve',  'nama_fitur' => 'Validasi surat permohonan — tahap Team Leader', 'modul' => 'Permohonan'),
	array('kode_fitur' => 'permohonan.approve_mr', 'nama_fitur' => 'Validasi surat permohonan — tahap Manager Retail', 'modul' => 'Permohonan'),
	array('kode_fitur' => 'permohonan.email',    'nama_fitur' => 'Kirim ulang email surat permohonan',  'modul' => 'Permohonan'),
	array('kode_fitur' => 'permohonan.receive_any', 'nama_fitur' => 'Catat penerimaan kiriman surat BA mana pun', 'modul' => 'Permohonan'),   // Admin (migrasi 060, keputusan D2)
	array('kode_fitur' => 'master.kota',         'nama_fitur' => 'Kelola kota & retailer',              'modul' => 'Data Master'),
	array('kode_fitur' => 'master.toko',         'nama_fitur' => 'Kelola toko',                         'modul' => 'Data Master'),
	array('kode_fitur' => 'penugasan.ba',        'nama_fitur' => 'Atur penugasan BA ke toko',           'modul' => 'Data Master'),   // Admin (066; TL dicabut 108, MR 111)
	array('kode_fitur' => 'master.produk',       'nama_fitur' => 'Kelola produk & stok',                'modul' => 'Data Master'),
	array('kode_fitur' => 'produk.foto',         'nama_fitur' => 'Unggah / ganti foto produk',          'modul' => 'Data Master'),   // Admin saja (migrasi 056)
	array('kode_fitur' => 'master.ba',           'nama_fitur' => 'Kelola Beauty Advisor',               'modul' => 'Data Master'),
	array('kode_fitur' => 'akses.users',         'nama_fitur' => 'Kelola pengguna & role',              'modul' => 'Akun & Akses'),
	array('kode_fitur' => 'akses.permission',    'nama_fitur' => 'Atur permission',                     'modul' => 'Akun & Akses'),
	// migrasi 120: semua halaman yang diizinkan hanya dibaca — simpan & ubah ditolak server (MY_Controller), kecuali Akun saya & penanda
	array('kode_fitur' => 'akses.pantau',        'modul' => 'Akun & Akses',
		'nama_fitur' => 'Pantau saja: halaman yang diizinkan hanya dibaca (simpan & ubah ditolak, kecuali Akun saya & penanda Analitik)'),
	array('kode_fitur' => 'wilayah.nasional',    'nama_fitur' => 'Melihat data semua kota (nasional)',  'modul' => 'Akun & Akses'),   // Admin & MR (migrasi 059); tanpa ini & tanpa kota = tidak ada data
	array('kode_fitur' => 'kunjungan_tl.record', 'nama_fitur' => 'Catat kunjungan Team Leader ke toko', 'modul' => 'Kunjungan'),
	array('kode_fitur' => 'kunjungan_tl.view',   'nama_fitur' => 'Pantau kunjungan Team Leader',       'modul' => 'Laporan'),
	array('kode_fitur' => 'absensi_pabrik.view', 'nama_fitur' => 'Lihat absensi dari sistem pabrik',    'modul' => 'Laporan'),   // Admin & MR (migrasi 063)
	array('kode_fitur' => 'jadwal_pabrik.view',  'nama_fitur' => 'Lihat jadwal & kehadiran dari sistem pabrik', 'modul' => 'Laporan'),   // semua (064)
	array('kode_fitur' => 'analisis_kulit.import', 'nama_fitur' => 'Impor laporan analisis kulit (LineVu) — diarsipkan', 'modul' => 'Analisis Kulit'),
	array('kode_fitur' => 'analisis_kulit.view_all', 'nama_fitur' => 'Lihat semua hasil analisis kulit', 'modul' => 'Analisis Kulit'),
	array('kode_fitur' => 'analisis_kulit.delete', 'nama_fitur' => 'Hapus hasil analisis kulit', 'modul' => 'Analisis Kulit'),
	array('kode_fitur' => 'markvu.scan',         'nama_fitur' => 'Analisis Kulit Mark-Vu: pindai QR & simpan hasil', 'modul' => 'Analisis Kulit'),   // BA, TL, Admin (102)
	array('kode_fitur' => 'markvu.view',         'nama_fitur' => 'Analisis Kulit Mark-Vu: lihat hasil (BA: tokonya, TL & MR: wilayahnya)', 'modul' => 'Analisis Kulit'),   // BA, Admin (102; TL dicabut 108, MR 111)
	array('kode_fitur' => 'markvu.delete',       'nama_fitur' => 'Hapus hasil Analisis Kulit Mark-Vu', 'modul' => 'Analisis Kulit'),   // Admin (102)
	array('kode_fitur' => 'customer.view',       'nama_fitur' => 'Lihat data customer',                 'modul' => 'Customer'),
	array('kode_fitur' => 'customer.edit',       'nama_fitur' => 'Ubah data customer (nama, no HP, gender, tanggal lahir, alamat)', 'modul' => 'Customer'),
	array('kode_fitur' => 'customer.create',     'nama_fitur' => 'Tambah customer (mis. cek kulit tanpa belanja)', 'modul' => 'Customer'),   // Admin & semua peran PDC (087)
	array('kode_fitur' => 'pdc.toko',            'nama_fitur' => 'Kelola toko Primaderma Center',       'modul' => 'Primaderma Center'),   // Admin (068)
	array('kode_fitur' => 'pdc.sync',            'nama_fitur' => 'Sinkron Jubelio sekarang',            'modul' => 'Primaderma Center'),   // Admin & Admin PDC (069)
	array('kode_fitur' => 'pdc.sales',           'nama_fitur' => 'Lihat penjualan Primaderma Center',   'modul' => 'Primaderma Center'),   // Admin, Admin & Supervisor PDC (073)
	array('kode_fitur' => 'pdc.export',          'nama_fitur' => 'Ekspor Excel penjualan Primaderma Center', 'modul' => 'Primaderma Center'),   // Admin & Admin PDC (073)
	array('kode_fitur' => 'pdc.serve',           'nama_fitur' => 'Pelanggan Primaderma Center: profil, catatan & status kontak', 'modul' => 'Primaderma Center'),   // Admin & semua peran PDC (074)
	array('kode_fitur' => 'pdc.settings',        'nama_fitur' => 'Kelola template pesan & aturan follow up WhatsApp Primaderma Center', 'modul' => 'Primaderma Center'),   // Admin & Admin PDC (075; aturan 076)
	array('kode_fitur' => 'pdc.tester',          'nama_fitur' => 'Tester Primaderma Center: pajang, cek kondisi & exp, tarik', 'modul' => 'Primaderma Center'),   // Admin & semua peran PDC (081)
	array('kode_fitur' => 'pdc.merge',           'nama_fitur' => 'Gabung pelanggan ganda (Primaderma Center)', 'modul' => 'Primaderma Center'),   // Admin, Admin & Supervisor PDC (079)
	array('kode_fitur' => 'pdc.linevu',          'nama_fitur' => 'Analisis Kulit Primaderma Center: impor LineVu & lihat hasil', 'modul' => 'Primaderma Center'),   // Admin & semua peran PDC (082)
	array('kode_fitur' => 'pdc.linevu_delete',   'nama_fitur' => 'Hapus hasil Analisis Kulit Primaderma Center', 'modul' => 'Primaderma Center'),   // Admin & Admin PDC (082)
	array('kode_fitur' => 'pdc.live',            'nama_fitur' => 'Live selling: lapor sesi live & lihat laporan sendiri', 'modul' => 'Primaderma Center'),   // Admin & semua peran PDC (084)
	array('kode_fitur' => 'pdc.live_verify',     'nama_fitur' => 'Live selling: pantau laporan semua BA PDC', 'modul' => 'Primaderma Center'),   // Admin, Admin & Supervisor PDC (084)
	array('kode_fitur' => 'pdc.live_settings',   'nama_fitur' => 'Live selling: kelola akun live, BA penanggung jawab & target durasi', 'modul' => 'Primaderma Center'),   // Admin & Admin PDC (084)
	array('kode_fitur' => 'pdc.online',          'nama_fitur' => 'Pembeli Online: database pembeli Shopee & Tokopedia, riwayat & analitik', 'modul' => 'Primaderma Center'),   // Admin, Admin & Supervisor PDC (110)
	// Analitik gabungan (migrasi 117, docs/keputusan/2026-12-27-analitik-gabungan.md): kanal yang terlihat di Laporan Analitik
	array('kode_fitur' => 'analitik.retail',     'nama_fitur' => 'Analitik: lihat penjualan Retail (LogBook BA, dalam wilayah akun)', 'modul' => 'Analitik'),
	array('kode_fitur' => 'analitik.pdc',        'nama_fitur' => 'Analitik: lihat penjualan kasir Primaderma Center', 'modul' => 'Analitik'),
	array('kode_fitur' => 'analitik.online',     'nama_fitur' => 'Analitik: lihat penjualan Online (Shopee & Tokopedia)', 'modul' => 'Analitik'),
	// migrasi 118: kartu dampak penanda (harga naik) & menambah / menghapus penanda — Admin PDC tidak (keputusan 27 Des 2026)
	array('kode_fitur' => 'analitik.dampak',     'nama_fitur' => 'Analitik: lihat dampak penanda (setelah harga naik, promo, kampanye)', 'modul' => 'Analitik'),
	array('kode_fitur' => 'analitik.penanda',    'nama_fitur' => 'Analitik: tambah & hapus penanda (harga, promo, kampanye)', 'modul' => 'Analitik'),
	// migrasi 119: hanya Laporan ringkas + Unduh PDF, langsung dibuka setelah login (Direktur & Manager PE; Admin tidak)
	array('kode_fitur' => 'analitik.eksekutif',  'nama_fitur' => 'Analitik: tampilan eksekutif (hanya Laporan ringkas & Unduh PDF)', 'modul' => 'Analitik'),
);

$config['role_permissions'] = array(
	'ba'    => array('logbook.create', 'logbook.view_own', 'stok.view', 'stok.kondisi_tester', 'stok.opname', 'target.view_own',
	                 'permohonan.create', 'customer.view', 'jadwal_pabrik.view', 'followup.manage', 'markvu.scan', 'markvu.view'),   // LineVu diarsipkan (052); Mark-Vu (102)
	// TL tanpa Analisis Kulit, Selisih Stok, Target & KPI, Penugasan BA, Produk (belum diperlukan — migrasi 108, keputusan 25 Des 2026)
	'tl'    => array('logbook.view_all', 'stok.view', 'performa.view', 'laporan.penjualan', 'laporan.export', 'permohonan.approve',
	                 'kunjungan_tl.record', 'customer.view', 'jadwal_pabrik.view', 'followup.view_all', 'followup.analitik', 'analitik.retail',
	                 'analitik.dampak', 'stok_tl.view'),
	'admin' => array_values(array_diff(array_column($config['permissions'], 'kode_fitur'),
		array('logbook.create', 'logbook.view_own', 'target.view_own', 'permohonan.create', 'kunjungan_tl.record', 'stok.opname', 'analisis_kulit.import',
			'followup.manage', 'analitik.eksekutif', 'akses.pantau'))),   // Admin memantau follow up BA (followup.view_all), tidak mengirim   // Admin: Penyesuaian stok; analisis kulit diarsipkan (migrasi 052)
	// Manager Retail: memantau TL & seluruh BA (LogBook, Performa, Target, Follow up — nasional, keputusan 24 Des 2026);
	// ringkasan BA di Dashboard tetap kota tanpa TL. Tanpa Analisis Kulit, Selisih Stok, Kota & Retailer, Toko, Penugasan BA (belum
	// diperlukan — migrasi 111, keputusan 26 Des 2026; selisih kota tanpa TL dicek Admin). Laporan Penjualan + semua ekspor Excel
	// (migrasi 121, keputusan 28 Des 2026). Analitik Retail saja, tanpa Primaderma Center & Online (migrasi 122, 28 Des 2026)
	'manager_retail' => array('permohonan.approve_mr', 'kunjungan_tl.view', 'wilayah.nasional', 'target.manage', 'performa.view',
	                          'logbook.view_all', 'customer.view', 'absensi_pabrik.view', 'jadwal_pabrik.view', 'followup.view_all',
	                          'followup.analitik', 'analitik.retail', 'analitik.dampak', 'analitik.penanda', 'laporan.penjualan',
	                          'laporan.export', 'stok_tl.view'),
	// Primaderma Center (migrasi 068): izin fitur PDC ditambahkan per tahap (docs/RANCANGAN-PDC.md); tanpa izin lapangan.
	// Data Customer = buku customer bersama (migrasi 071); ubah data tetap Admin; tambah customer baru boleh (087, keputusan 20 Des 2026).
	'ba_pdc'         => array('customer.view', 'customer.create', 'pdc.serve', 'pdc.tester', 'pdc.linevu', 'pdc.live'),
	'supervisor_pdc' => array('customer.view', 'customer.create', 'pdc.sales', 'pdc.serve', 'pdc.merge', 'pdc.tester', 'pdc.linevu', 'pdc.live',
	                          'pdc.live_verify', 'pdc.online', 'analitik.pdc', 'analitik.online', 'analitik.dampak'),
	'admin_pdc'      => array('pdc.sync', 'customer.view', 'customer.create', 'pdc.sales', 'pdc.export', 'pdc.serve', 'pdc.settings', 'pdc.merge',
	                          'pdc.tester', 'pdc.linevu', 'pdc.linevu_delete', 'pdc.live', 'pdc.live_verify', 'pdc.live_settings',
	                          'pdc.online', 'analitik.pdc', 'analitik.online'),
	// Analitik gabungan PR 4 (migrasi 119): Analitik nasional. PE (PR 5, migrasi 120): juga halaman TL & Supervisor PDC, baca saja
	'direktur'       => array('wilayah.nasional', 'analitik.retail', 'analitik.pdc', 'analitik.online', 'analitik.dampak', 'analitik.eksekutif'),
	'manager_pe'     => array('wilayah.nasional', 'analitik.retail', 'analitik.pdc', 'analitik.online', 'analitik.dampak', 'analitik.eksekutif',
	                          'analitik.penanda'),
	'pe'             => array('wilayah.nasional', 'analitik.retail', 'analitik.pdc', 'analitik.online', 'analitik.dampak', 'analitik.penanda',
	                          'akses.pantau', 'logbook.view_all', 'stok.view', 'performa.view', 'laporan.penjualan', 'laporan.export',
	                          'kunjungan_tl.view', 'customer.view', 'jadwal_pabrik.view', 'followup.view_all', 'pdc.sales', 'pdc.serve',
	                          'pdc.tester', 'pdc.linevu', 'pdc.live', 'pdc.live_verify', 'pdc.online', 'stok_tl.view', 'stok_tl.kirim'),
);
