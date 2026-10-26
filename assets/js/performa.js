/* Performa BA: urutkan tabel per kolom (views/performa/index.php) */
// Urutkan tabel saat judul kolom diklik (klik lagi = balik arah)
(function () {
	var table = document.getElementById('perf-table');
	if (!table) return;
	var tbody = table.querySelector('tbody');
	var state = { key: 'konsumen', dir: -1 }; // sama dengan urutan bawaan server
	var select = document.querySelector('[data-perf-sort]');
	// Arah awal: teks, jam check-in & lupa check-out naik (kecil = baik); lainnya turun (besar = baik)
	function natural(key) { return key === 'nama' || key === 'checkin' || key === 'lupa' ? 1 : -1; }
	function sortBy(key, dir) {
		state.key = key; state.dir = dir;
		var th = table.querySelector('th[data-sort="' + key + '"]');
		var rows = Array.prototype.slice.call(tbody.querySelectorAll('tr[data-row]'));
		rows.sort(function (a, b) {
			var va = a.getAttribute('data-v-' + key), vb = b.getAttribute('data-v-' + key);
			if (th.dataset.sortType === 'text') return va.localeCompare(vb, 'id') * dir;
			return (parseFloat(va) - parseFloat(vb)) * dir;
		});
		var empty = tbody.querySelector('[data-empty-row]');
		rows.forEach(function (r, i) { tbody.insertBefore(r, empty); r.querySelector('[data-rank]').textContent = i + 1; });
		table.querySelectorAll('th[data-sort]').forEach(function (h) { h.removeAttribute('aria-sort'); h.classList.remove('text-ink-900'); });
		th.setAttribute('aria-sort', dir > 0 ? 'ascending' : 'descending');
		th.classList.add('text-ink-900');
		if (select && select.value !== key) select.value = key;
	}
	table.querySelectorAll('th[data-sort]').forEach(function (th) {
		th.addEventListener('click', function () {
			var key = th.dataset.sort;
			sortBy(key, state.key === key ? -state.dir : natural(key));
		});
	});
	if (select) select.addEventListener('change', function () { sortBy(select.value, natural(select.value)); });
})();
