/*
 * Pindai QR Mark-Vu (Analisis Kulit Retail, migrasi 102 — docs/keputusan/2026-12-24-markvu-retail.md).
 * QR dibaca di perangkat (kamera: BarcodeDetector bawaan bila ada, selain itu jsQR; foto QR: jsQR beberapa ukuran & potongan;
 * atau tautan ditempel) → TABLET mengambil laporan dari API Mark-Vu (server cPanel tidak bisa membuka port 8871) → jawaban
 * dikirim apa adanya ke server untuk dibaca & diperiksa (pratinjau) → BA memeriksa data customer → simpan (form AJAX biasa).
 * Tautan & isi laporan tidak pernah ditulis ke console.
 * Form data customer (form simpan di halaman pindai & form Hubungkan ke customer di halaman hasil, Tahap 1B): nomor HP diketik →
 * customer lama dikenali (data-markvu-cari).
 * Tahap 2B: laporan gagal diambil → form "Simpan tautan dulu" (status Menunggu data); Ambil ulang (CFG.ulang) membaca tautan
 * yang tersimpan otomatis, lalu simpan melengkapi hasil yang sama.
 * Tahap 3A: setelah laporan sisi QR, tablet mengambil laporan lengkap 3 sisi wajah (daftar sisi, laporan, Baumann, indikator, foto
 * cahaya sisi depan; paling banyak 4 permintaan bersamaan). Gagal → tetap lanjut dengan laporan sisi QR saja. Lengkapi laporan
 * (CFG.lengkapi): dibaca otomatis lalu langsung disimpan ke hasil lama.
 */
/* Foto laporan (Tahap 2A): halaman hasil meminta server mengambil foto yang belum ada — bertahap, diulang selama masih ada yang
 * terunduh (paling banyak 6 kali per buka halaman) */
document.addEventListener('DOMContentLoaded', function () {   // window.api (app.js) dimuat di footer
	'use strict';
	var rounds = 0;
	function next() {
		var box = document.querySelector('[data-markvu-photo-pending]');
		if (!box || rounds++ >= 6) return;
		window.api(box.getAttribute('data-markvu-photo-pending'), {}).then(function (json) {
			if (!json.ok || !json.html) return;
			box.outerHTML = json.html;
			if (json.pending && json.terunduh > 0) next();
		}).catch(function () {});
	}
	next();
});

var markvuCustomer = (function () {
	'use strict';
	var form = document.querySelector('[data-markvu-customer-form]');
	if (!form) return null;
	var phone = form.querySelector('[data-markvu-phone]');
	function q(sel) { return form.querySelector(sel); }
	function hide(sel, hidden) { var el = q(sel); if (el) el.classList.toggle('hidden', hidden); }

	function gender(value) {
		form.querySelectorAll('[data-markvu-gender]').forEach(function (r) { r.checked = r.value === value; });
	}
	function show(c) {
		var digits = phone.value.replace(/\D/g, '');
		hide('[data-markvu-found]', !c);
		hide('[data-markvu-new]', !!c || digits.length < 10);
		hide('[data-markvu-nophone]', digits.length > 0);
		if (!c) return;
		q('[data-markvu-found]').textContent = 'Customer lama: ' + c.nama + '. Nama, gender & tanggal lahir di profilnya tidak diubah.';
		q('[data-markvu-name]').value = c.nama;
		if (c.tanggal_lahir) q('[data-markvu-birth]').value = c.tanggal_lahir;
		if (c.gender) gender(c.gender);
	}
	var lookupTimer = 0;
	phone.addEventListener('input', function () {
		clearTimeout(lookupTimer);
		var digits = phone.value.replace(/\D/g, '');
		if (digits.length < 10) { show(null); return; }
		lookupTimer = setTimeout(function () {
			fetch(phone.dataset.markvuCari + '?hp=' + encodeURIComponent(phone.value), { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
				.then(function (r) { return r.json(); })
				.then(function (json) { show(json.customer); })
				.catch(function () {});
		}, 350);
	});
	return { form: form, phone: phone, gender: gender, show: show };
})();

(function () {
	'use strict';
	var root = document.querySelector('[data-markvu-source]');
	if (!root) return;
	var CFG = JSON.parse(document.getElementById('markvu-config').textContent);
	var UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/;
	function $(sel) { return document.querySelector(sel); }
	var statusEl = $('[data-markvu-status]'), form = markvuCustomer.form, preview = $('[data-markvu-preview]');
	var scanner = $('[data-markvu-scanner]'), video = $('[data-markvu-video]');
	var busy = false;

	function setStatus(msg, isError) {
		statusEl.textContent = msg;
		statusEl.classList.toggle('text-red-700', !!isError);
		statusEl.classList.toggle('text-ink-700', !isError);
	}

	/* ---------- tautan: hanya laporan Mark-Vu (server memeriksa ulang) ---------- */
	function linkOf(text) {
		var u;
		try { u = new URL(String(text || '').trim()); } catch (e) { return null; }
		if (u.protocol !== 'https:' || u.hostname.toLowerCase() !== CFG.host || Number(u.port) !== CFG.port) return null;
		var cfxh = (u.searchParams.get('cfxh') || '').toLowerCase(), jgbm = (u.searchParams.get('jgbm') || '').toLowerCase();
		return UUID.test(cfxh) && UUID.test(jgbm) ? { url: u.href, cfxh: cfxh } : null;
	}

	function vendor(path) {
		return fetch(CFG.api + path, { credentials: 'omit', referrerPolicy: 'no-referrer', cache: 'no-store' }).then(function (r) {
			if (!r.ok) throw new Error('HTTP ' + r.status);
			return r.text();
		});
	}

	function load(text) {
		if (busy) return;
		var link = linkOf(text);
		if (!link) { setStatus('Ini bukan QR laporan Mark-Vu. Pindai QR yang muncul di layar alat setelah cek kulit.', true); return; }
		stopCamera();
		busy = true;
		offerPending(null);
		setStatus('Mengambil laporan dari Mark-Vu…');
		Promise.all([vendor('GetReportResultItemNewVersion?cfxh=' + link.cfxh + '&xtyy=Indonesia'), vendor('GetSkinMeasurement?cfxh=' + link.cfxh)])
			.then(function (res) {
				return full(link, res[0], res[1]).then(function (lengkap) {
					return (CFG.lengkapi ? attach : read)(link.url, res[0], res[1], lengkap);
				});
			}, function () {
				setStatus('Laporan tidak bisa diambil dari Mark-Vu. Periksa internet perangkat ini (bila memakai wifi toko, coba data seluler), lalu coba lagi.', true);
				offerPending(link.url);
			})
			.then(function () { busy = false; });
	}

	/* ---------- laporan lengkap 3 sisi wajah (Tahap 3A) — server memeriksa ulang semuanya ---------- */
	function vendorJson(path) {
		return vendor(path).then(function (t) {
			var d = JSON.parse(t);
			if (!d || !d.success) throw new Error('kosong');
			return d;
		});
	}
	/** Jalankan tugas (fungsi → Promise) paling banyak n bersamaan; tugas yang gagal dilewati */
	function pool(tasks, n, onEach) {
		var i = 0;
		function worker() {
			if (i >= tasks.length) return Promise.resolve();
			var task = tasks[i++];
			return task().catch(function () {}).then(function () { onEach(); return worker(); });
		}
		var workers = [];
		for (var k = 0; k < Math.min(n, tasks.length); k++) workers.push(worker());
		return Promise.all(workers);
	}
	/** Tugas pengambilan satu sisi; laporan sisi QR dipakai ulang */
	function sideTasks(link, report, side, d) {
		var c = d.cfxh, q = '?cfxh=' + c + '&xtyy=Indonesia', tasks = [];
		var put = function (path, keep) { tasks.push(function () { return vendorJson(path).then(keep); }); };
		if (c === link.cfxh) d.laporan = JSON.parse(report);
		else put('GetReportResultItemNewVersion' + q, function (v) { d.laporan = v; });
		put('GetJffxResultItems' + q, function (v) { d.baumann = v; });
		if (side.cjbw === 'FRONT') put('GetFacePhotosNew' + q, function (v) { d.cahaya = v; });
		CFG.indikator.forEach(function (code) { put('GetPfjcResultItem' + q + '&jclx=' + code, function (v) { d.indikator[code] = v; }); });
		return tasks;
	}
	/** @return Promise<string> kiriman `lengkap` (JSON) atau '' bila tidak bisa diambil */
	function full(link, report, measure) {
		var cffz = '';
		try { cffz = String((JSON.parse(measure).api_data || {}).cffz || '').toLowerCase(); } catch (e) { cffz = ''; }
		if (!UUID.test(cffz)) return Promise.resolve('');
		setStatus('Mengambil laporan lengkap 3 sisi wajah…');
		return vendorJson('GetCfxxkByCffz?cffz=' + cffz).then(function (sides) {
			var data = {}, tasks = [], done = 0;
			(Array.isArray(sides.api_data) ? sides.api_data : []).slice(0, 3).forEach(function (side) {
				var c = String(side.cfxh || '').toLowerCase();
				if (UUID.test(c)) tasks = tasks.concat(sideTasks(link, report, side, data[c] = { cfxh: c, indikator: {} }));
			});
			return pool(tasks, 4, function () {
				setStatus('Mengambil laporan lengkap 3 sisi wajah… ' + Math.round(++done * 100 / tasks.length) + '%');
			}).then(function () { return JSON.stringify({ sisi: sides, data: data }); });
		}).catch(function () { return ''; });
	}

	/* Lengkapi laporan: langsung disimpan ke hasil lama (tanpa pratinjau & form customer) */
	function attach(url, report, measure, lengkap) {
		if (!lengkap) { setStatus('Data 3 sisi wajah tidak bisa diambil dari Mark-Vu. Periksa internet perangkat ini, lalu coba lagi.', true); return; }
		setStatus('Menyimpan laporan lengkap…');
		return window.api(CFG.lengkapi.url, { tautan: url, laporan: report, pengukuran: measure, lengkap: lengkap }).then(function (json) {
			if (!json.ok) { setStatus(json.message, true); return; }
			window.handleResponse(json);
		});
	}

	/* Gagal diambil → tawarkan simpan tautan saja (bukan saat Ambil ulang: tautannya sudah tersimpan) */
	var pending = $('[data-markvu-pending-form]');
	function offerPending(url) {
		if (!pending) return;
		pending.hidden = !url;
		if (!url) return;
		pending.querySelector('[data-markvu-pending-tautan]').value = url;
		preview.hidden = true;
		form.hidden = true;
	}

	/* ---------- pratinjau: server membaca & memeriksa kiriman ---------- */
	function read(url, report, measure, lengkap) {
		setStatus('Membaca laporan…');
		var data = { tautan: url, laporan: report, pengukuran: measure, lengkap: lengkap };
		if (CFG.ulang) data.ulang = CFG.ulang.id;
		return window.api(CFG.pratinjau, data).then(function (json) {
			if (!json.ok) { setStatus(json.message, true); return; }
			field('tautan').value = url; field('laporan').value = report; field('pengukuran').value = measure; field('lengkap').value = lengkap;
			$('[data-markvu-preview-body]').innerHTML = json.html;   // HTML dari server (teks vendor sudah di-escape)
			preview.hidden = false;
			form.hidden = false;
			fill(json.profil, json.customer);
			done(json.sudah, json.menunggu);
			var msg = json.lengkap ? 'Laporan lengkap terbaca (' + json.lengkap + ').' : 'Laporan terbaca.';
			setStatus(json.sudah || json.menunggu ? 'QR ini sudah pernah disimpan.' : msg + ' Periksa hasil & data customer di bawah, lalu simpan.', !!(json.sudah || json.menunggu));
			preview.scrollIntoView({ behavior: 'smooth', block: 'start' });
		});
	}
	function field(name) { return form.querySelector('[data-markvu-field="' + name + '"]'); }

	/** QR sudah tersimpan: lengkap → buka hasilnya; Menunggu data → lengkapi lewat Ambil ulang. Simpan dikunci. */
	function done(url, waitUrl) {
		$('[data-markvu-sudah]').classList.toggle('hidden', !url);
		$('[data-markvu-menunggu]').classList.toggle('hidden', !waitUrl);
		if (url) $('[data-markvu-sudah-link]').href = url;
		if (waitUrl) $('[data-markvu-menunggu-link]').href = waitUrl;
		var submit = form.querySelector('[type=submit]');
		submit.disabled = !!(url || waitUrl) || submit.hasAttribute('data-no-store');
	}

	/* ---------- data customer: profil dari alat, customer lama dari nomor HP ---------- */
	function fill(p, c) {
		markvuCustomer.phone.value = p.no_hp || '';
		$('[data-markvu-name]').value = (p.nama || '').toUpperCase();
		$('[data-markvu-birth]').value = p.tanggal_lahir || '';
		markvuCustomer.gender(p.gender);
		markvuCustomer.show(c);
	}

	/* ---------- membaca QR ---------- */
	var canvas = document.createElement('canvas');
	var ctx = canvas.getContext('2d', { willReadFrequently: true });
	/** jsQR pada sumber (video/gambar) yang diperkecil ke $size px sisi terpanjang; $crop = bagian tengah (0–1) */
	function decode(src, w, h, size, crop) {
		var cw = w * crop, ch = h * crop, scale = Math.min(1, size / Math.max(cw, ch));
		canvas.width = Math.round(cw * scale); canvas.height = Math.round(ch * scale);
		ctx.drawImage(src, (w - cw) / 2, (h - ch) / 2, cw, ch, 0, 0, canvas.width, canvas.height);
		var img = ctx.getImageData(0, 0, canvas.width, canvas.height);
		var r = window.jsQR(img.data, img.width, img.height, { inversionAttempts: 'attemptBoth' });
		return r ? r.data : null;
	}

	var stream = null, timer = 0, detector = null;
	if ('BarcodeDetector' in window) {
		try { detector = new window.BarcodeDetector({ formats: ['qr_code'] }); } catch (e) { detector = null; }
	}
	function startCamera() {
		if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
			setStatus('Kamera tidak bisa dipakai di peramban ini. Gunakan "Unggah foto QR" atau "Tempel tautan".', true);
			return;
		}
		navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false }).then(function (s) {
			stream = s;
			video.srcObject = s;
			scanner.classList.remove('hidden');
			video.play();
			setStatus('Arahkan kamera ke QR di layar alat Mark-Vu…');
			tick();
		}, function () {
			setStatus('Kamera tidak bisa dibuka (izin ditolak?). Gunakan "Unggah foto QR" atau "Tempel tautan".', true);
		});
	}
	function tick() {
		if (!stream) return;
		if (video.readyState < 2) { timer = setTimeout(tick, 200); return; }
		var next = function (code) { if (code) load(code); else if (stream) timer = setTimeout(tick, 200); };
		if (detector) {
			detector.detect(video).then(function (codes) { next(codes.length ? codes[0].rawValue : null); }, function () { detector = null; next(null); });
		} else {
			next(decode(video, video.videoWidth, video.videoHeight, 800, 1));
		}
	}
	function stopCamera() {
		clearTimeout(timer);
		if (stream) stream.getTracks().forEach(function (t) { t.stop(); });
		stream = null;
		scanner.classList.add('hidden');
	}

	/** Foto QR (layar alat difoto): beberapa ukuran & potongan tengah sampai terbaca */
	function readPhoto(file) {
		var img = new Image(), url = URL.createObjectURL(file);
		setStatus('Membaca QR di foto…');
		img.onload = function () {
			var tries = [[1200, 1], [800, 1], [1600, 1], [1000, 0.6], [800, 0.4]], code = null;
			for (var i = 0; i < tries.length && !code; i++) code = decode(img, img.naturalWidth, img.naturalHeight, tries[i][0], tries[i][1]);
			URL.revokeObjectURL(url);
			if (code) load(code);
			else setStatus('QR di foto tidak terbaca. Foto ulang lebih dekat & tidak miring, atau gunakan "Tempel tautan".', true);
		};
		img.onerror = function () { URL.revokeObjectURL(url); setStatus('File ini bukan gambar.', true); };
		img.src = url;
	}

	/* ---------- tombol ---------- */
	$('[data-markvu-camera]').addEventListener('click', function () { if (!stream) startCamera(); });
	$('[data-markvu-stop]').addEventListener('click', function () { stopCamera(); setStatus('Kamera dihentikan.'); });
	$('[data-markvu-photo]').addEventListener('change', function (e) {
		var file = e.target.files[0];
		e.target.value = '';
		if (file) { stopCamera(); readPhoto(file); }
	});
	var toggle = $('[data-markvu-paste-toggle]'), paste = $('[data-markvu-paste]');
	toggle.addEventListener('click', function () {
		var open = paste.classList.toggle('hidden') === false;
		toggle.setAttribute('aria-expanded', String(open));
		if (open) paste.querySelector('input').focus();
	});
	paste.addEventListener('submit', function (e) { e.preventDefault(); load(paste.querySelector('input').value); });
	document.addEventListener('visibilitychange', function () { if (document.hidden) stopCamera(); });

	/* Ambil ulang / Lengkapi laporan: tautan yang tersimpan dibaca otomatis (window.api dari app.js tersedia setelah DOMContentLoaded) */
	var auto = CFG.ulang || CFG.lengkapi;
	if (auto) {
		var retry = function () { load(auto.tautan); };
		$('[data-markvu-ulang-retry]').addEventListener('click', retry);
		document.addEventListener('DOMContentLoaded', retry);
	}
})();
