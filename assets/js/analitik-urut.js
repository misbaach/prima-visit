/* Tab urutan tabel Analitik Retail tanpa muat ulang (revisi 26 Des 2026): Produk → Semua produk (Nilai | Unit, views/analitik/produk.php)
 * dan Toko → Semua toko (Nilai | Kunjungan, views/analitik/toko.php). Urutan dihitung server (data-rank-<kunci> per baris, sama dengan
 * ?urut=), jadi hasilnya sama dengan tautan biasa. Yang ikut berganti: tab aktif, isi yang bergantung urutan ([data-an-sort-only]),
 * alamat (?urut=), tautan halaman ini & ekspornya (data-an-sort-paths) serta formulir saringan. Tanpa JavaScript tautan tetap memuat
 * halaman berurutan. Kunci bawaan "nilai" tidak ditulis di alamat. */
document.addEventListener('DOMContentLoaded', function () {
	'use strict';
	var nav = document.querySelector('[data-an-sort]');
	var body = document.querySelector('[data-an-sort-rows] tbody');
	if (!nav || !body) return;
	var all = function (sel) { return [].slice.call(document.querySelectorAll(sel)); };
	var paths = (nav.getAttribute('data-an-sort-paths') || '').split(' ');

	function samePage(href) {
		var path = new URL(href, location.href).pathname;
		return paths.some(function (p) { return p && path.slice(-p.length - 1) === '/' + p; });
	}

	function withSort(href, key) {
		var url = new URL(href, location.href);
		if (key === 'nilai') url.searchParams.delete('urut'); else url.searchParams.set('urut', key);
		return url.pathname + url.search;
	}

	function sortBy(key) {
		var attr = 'data-rank-' + key;
		[].slice.call(body.querySelectorAll('tr[' + attr + ']'))
			.sort(function (a, b) { return a.getAttribute(attr) - b.getAttribute(attr); })
			.forEach(function (tr) { body.appendChild(tr); });
		all('[data-an-sort-by]').forEach(function (a) {
			var on = a.getAttribute('data-an-sort-by') === key;
			a.className = nav.getAttribute(on ? 'data-on' : 'data-off');
			if (on) a.setAttribute('aria-current', 'true'); else a.removeAttribute('aria-current');
		});
		all('[data-an-sort-only]').forEach(function (el) { el.classList.toggle('hidden', el.getAttribute('data-an-sort-only') !== key); });
		nav.setAttribute('data-an-sort', key);
		keepSort(key);
		history.replaceState(history.state, '', withSort(location.href, key));
	}

	function keepSort(key) {
		all('a[href]').forEach(function (a) {
			if (!a.hasAttribute('data-an-sort-by') && samePage(a.href)) a.setAttribute('href', withSort(a.href, key));
		});
		all('form[method="get"]').forEach(function (f) {
			if (!samePage(f.action)) return;
			var input = f.querySelector('input[name="urut"]');
			if (key === 'nilai') { if (input) input.remove(); return; }
			if (!input) {
				input = document.createElement('input');
				input.type = 'hidden';
				input.name = 'urut';
				f.insertBefore(input, f.firstChild);
			}
			input.value = key;
		});
	}

	nav.addEventListener('click', function (e) {
		var a = e.target.closest('[data-an-sort-by]');
		if (!a || e.ctrlKey || e.metaKey || e.shiftKey || e.button) return;
		e.preventDefault();
		sortBy(a.getAttribute('data-an-sort-by'));
	});
});
