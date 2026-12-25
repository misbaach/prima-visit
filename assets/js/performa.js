/* Performa BA (views/performa/index.php, revisi UI 25 Des 2026): ketuk BA di podium / daftar → rapor dimuat tanpa memuat ulang
 * (GET performa/rapor/<id>). Desktop ≥ 1280 px: panel menempel di kanan (tutup = daftar selebar halaman); HP & tablet: lembar bawah.
 * ?ba=<id> disimpan di URL agar refresh / Back membuka BA yang sama. */
(function () {
	var panel = document.querySelector('[data-rapor-panel]');
	var board = document.getElementById('perf-board');
	var conf = document.getElementById('perf');
	if (!panel || !board || !conf) return;
	conf = JSON.parse(conf.textContent);
	var layout = document.querySelector('[data-perf-layout]');
	var body = panel.querySelector('[data-rapor-body]');
	var wide = window.matchMedia('(min-width: 1280px)');
	var current = body.querySelector('[data-rapor]').getAttribute('data-rapor');

	function mark() {
		board.querySelectorAll('[data-rapor]').forEach(function (a) {
			if (a.getAttribute('data-rapor') === current) a.setAttribute('aria-current', 'true');
			else a.removeAttribute('aria-current');
		});
	}

	function saveUrl(id) {
		var url = new URL(location.href);
		if (id) url.searchParams.set('ba', id); else url.searchParams.delete('ba');
		history.replaceState(history.state, '', url);
	}

	function show() {
		if (wide.matches) { layout.removeAttribute('data-closed'); return; }
		openModal(panel, { noFocus: true });
		var close = panel.querySelector('[data-rapor-close]');
		if (close) close.focus();
	}

	function hide() {
		if (wide.matches) layout.setAttribute('data-closed', '');
		else closeModal(panel);
		saveUrl(null);
	}

	function query(id) {
		var q = new URLSearchParams();
		Object.keys(conf.query).forEach(function (k) { if (conf.query[k] !== null) q.set(k, conf.query[k]); });
		return conf.rapor + '/' + id + '?' + q.toString();
	}

	function load(id) {
		if (id === current) { saveUrl(id); show(); return Promise.resolve(); }
		body.setAttribute('aria-busy', 'true');
		body.classList.add('opacity-60');
		return fetch(query(id), { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }, credentials: 'same-origin' })
			.then(function (res) { return res.json(); })
			.then(function (json) {
				if (!json.ok) throw new Error(json.message);
				body.innerHTML = json.html;
				body.scrollTop = 0;
				current = id;
				mark();
				saveUrl(id);
				show();
			})
			.catch(function () { if (window.showToast) showToast('Rapor gagal dimuat. Coba lagi.', true); })
			.then(function () { body.removeAttribute('aria-busy'); body.classList.remove('opacity-60'); });
	}

	board.addEventListener('click', function (e) {
		var link = e.target.closest('a[data-rapor]');
		if (!link || e.metaKey || e.ctrlKey || e.shiftKey || e.button === 1) return;   // buka di tab baru = halaman detail
		e.preventDefault();
		load(link.getAttribute('data-rapor'));
	});

	panel.addEventListener('click', function (e) {
		if (e.target.closest('[data-rapor-close]')) hide();
		else if (e.target === panel) saveUrl(null);   // ketuk latar lembar: app.js menutup modal
	});

	mark();
	// openModal dari app.js (dimuat sesudah skrip halaman) — tunggu semua skrip selesai
	document.addEventListener('DOMContentLoaded', function () { if (panel.dataset.open === '1' && !wide.matches) show(); });
})();
