/*
 * Pindai QR Mark-Vu (Analisis Kulit Retail, migrasi 102 — docs/keputusan/2026-12-24-markvu-retail.md).
 * QR dibaca di perangkat (kamera: BarcodeDetector bawaan bila ada, selain itu jsQR; foto QR: jsQR beberapa ukuran & potongan;
 * atau tautan ditempel) → TABLET mengambil laporan dari API Mark-Vu (server cPanel tidak bisa membuka port 8871) → jawaban
 * dikirim apa adanya ke server untuk dibaca & diperiksa (pratinjau) → BA memeriksa data customer → simpan (form AJAX biasa).
 * Tautan & isi laporan tidak pernah ditulis ke console.
 */
(function () {
	'use strict';
	var root = document.querySelector('[data-markvu-source]');
	if (!root) return;
	var CFG = JSON.parse(document.getElementById('markvu-config').textContent);
	var UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/;
	function $(sel) { return document.querySelector(sel); }
	var statusEl = $('[data-markvu-status]'), form = $('[data-markvu-form]'), preview = $('[data-markvu-preview]');
	var scanner = $('[data-markvu-scanner]'), video = $('[data-markvu-video]'), phone = $('[data-markvu-phone]');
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
		setStatus('Mengambil laporan dari Mark-Vu…');
		Promise.all([vendor('GetReportResultItemNewVersion?cfxh=' + link.cfxh + '&xtyy=Indonesia'), vendor('GetSkinMeasurement?cfxh=' + link.cfxh)])
			.then(function (res) { return read(link.url, res[0], res[1]); }, function () {
				setStatus('Laporan tidak bisa diambil dari Mark-Vu. Periksa internet perangkat ini (bila memakai wifi toko, coba data seluler), lalu coba lagi.', true);
			})
			.then(function () { busy = false; });
	}

	/* ---------- pratinjau: server membaca & memeriksa kiriman ---------- */
	function read(url, report, measure) {
		setStatus('Membaca laporan…');
		return window.api(CFG.pratinjau, { tautan: url, laporan: report, pengukuran: measure }).then(function (json) {
			if (!json.ok) { setStatus(json.message, true); return; }
			field('tautan').value = url; field('laporan').value = report; field('pengukuran').value = measure;
			$('[data-markvu-preview-body]').innerHTML = json.html;   // HTML dari server (teks vendor sudah di-escape)
			preview.hidden = false;
			form.hidden = false;
			fill(json.profil, json.customer);
			done(json.sudah);
			setStatus(json.sudah ? 'QR ini sudah pernah disimpan.' : 'Laporan terbaca. Periksa hasil & data customer di bawah, lalu simpan.', !!json.sudah);
			preview.scrollIntoView({ behavior: 'smooth', block: 'start' });
		});
	}
	function field(name) { return form.querySelector('[data-markvu-field="' + name + '"]'); }

	function done(url) {
		var box = $('[data-markvu-sudah]');
		box.classList.toggle('hidden', !url);
		if (url) $('[data-markvu-sudah-link]').href = url;
		form.querySelector('[type=submit]').disabled = !!url || form.querySelector('[type=submit]').hasAttribute('data-no-store');
	}

	/* ---------- data customer: profil dari alat, customer lama dari nomor HP ---------- */
	function fill(p, c) {
		phone.value = p.no_hp || '';
		$('[data-markvu-name]').value = (p.nama || '').toUpperCase();
		$('[data-markvu-birth]').value = p.tanggal_lahir || '';
		gender(p.gender);
		showCustomer(c);
	}
	function gender(value) {
		form.querySelectorAll('[data-markvu-gender]').forEach(function (r) { r.checked = r.value === value; });
	}
	function showCustomer(c) {
		var digits = phone.value.replace(/\D/g, '');
		var found = $('[data-markvu-found]');
		found.classList.toggle('hidden', !c);
		$('[data-markvu-new]').classList.toggle('hidden', !!c || digits.length < 10);
		$('[data-markvu-nophone]').classList.toggle('hidden', digits.length > 0);
		if (!c) return;
		found.textContent = 'Customer lama: ' + c.nama + '. Nama, gender & tanggal lahir di profilnya tidak diubah.';
		$('[data-markvu-name]').value = c.nama;
		if (c.tanggal_lahir) $('[data-markvu-birth]').value = c.tanggal_lahir;
		if (c.gender) gender(c.gender);
	}
	var lookupTimer = 0;
	phone.addEventListener('input', function () {
		clearTimeout(lookupTimer);
		var digits = phone.value.replace(/\D/g, '');
		if (digits.length < 10) { showCustomer(null); return; }
		lookupTimer = setTimeout(function () {
			fetch(CFG.cari + '?hp=' + encodeURIComponent(phone.value), { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
				.then(function (r) { return r.json(); })
				.then(function (json) { showCustomer(json.customer); })
				.catch(function () {});
		}, 350);
	});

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
})();
