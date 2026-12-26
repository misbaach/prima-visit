/* Analitik Retail tab Toko (views/analitik/toko.php, revisi 26 Des 2026): tab urutan Nilai | Kunjungan di "Semua toko" mengurutkan
 * ulang baris tanpa muat ulang. Urutan dihitung server (data-rank-<kunci>, sama dengan ?urut=), jadi hasilnya sama dengan tautan biasa;
 * alamat (?urut=) dan tautan Ekspor Excel ikut berganti. Tanpa JavaScript tautan tetap memuat halaman berurutan. */
document.addEventListener('DOMContentLoaded', function () {
	'use strict';
	var nav = document.querySelector('[data-an-sort]');
	var body = document.querySelector('[data-an-stores] tbody');
	if (!nav || !body) return;

	function withSort(href, key) {
		var url = new URL(href, location.href);
		if (key === 'nilai') url.searchParams.delete('urut'); else url.searchParams.set('urut', key);
		return url.pathname + url.search;
	}

	function sortBy(key) {
		var attr = 'data-rank-' + key;
		[].slice.call(body.querySelectorAll('tr[data-an-store]'))
			.sort(function (a, b) { return a.getAttribute(attr) - b.getAttribute(attr); })
			.forEach(function (tr) { body.appendChild(tr); });
		[].slice.call(nav.querySelectorAll('[data-an-sort-by]')).forEach(function (a) {
			var on = a.getAttribute('data-an-sort-by') === key;
			a.className = nav.getAttribute(on ? 'data-on' : 'data-off');
			if (on) a.setAttribute('aria-current', 'true'); else a.removeAttribute('aria-current');
		});
		nav.setAttribute('data-an-sort', key);
		keepSort(key);
		history.replaceState(history.state, '', withSort(location.href, key));
	}

	/* Tautan periode, Hapus saringan & Ekspor Excel serta formulir saringan membawa urutan baru */
	var page = /\/analitik\/(toko|ekspor_toko)$/;
	function keepSort(key) {
		[].slice.call(document.querySelectorAll('a[href]')).forEach(function (a) {
			if (!a.hasAttribute('data-an-sort-by') && page.test(new URL(a.href).pathname)) a.setAttribute('href', withSort(a.href, key));
		});
		[].slice.call(document.querySelectorAll('form[method="get"]')).forEach(function (f) {
			if (!page.test(new URL(f.action).pathname)) return;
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
