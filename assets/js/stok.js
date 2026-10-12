/* Stok toko: filter jenis/status/cari (tersimpan di URL), modal stok masuk/opname & kondisi tester (views/stok/index.php) */
/*
 * Filter daftar stok: tab jenis (Produk jual / Tester) + status (per jenis) + pencarian kode/nama.
 * - Disimpan di URL (?jenis=Tester&status=perhatian&q=…): bertahan saat ganti toko, refresh, dan tombol Back;
 *   kembali ke default saat halaman dibuka dari menu/dashboard.
 * - Simpan stok / kondisi tester tidak memuat ulang halaman: baris, ringkasan, dan riwayat diganti
 *   dengan HTML dari server, jadi filter & posisi gulir tetap. Baris yang berubah dan tidak lagi cocok
 *   dengan filter tetap terlihat (ditandai) sampai filter diubah.
 */
(function () {
	var DATA = JSON.parse(document.getElementById('stok-data').textContent);
	var CLS = DATA.cls;
	var LABEL = DATA.label;
	var DEFAULT_JENIS = DATA.defaultJenis;
	var box = document.querySelector('[data-stock-filters]'), list = document.getElementById('stock-table');
	var chipsBox = list.previousElementSibling, search = box.querySelector('[data-filter-q]');
	var emptyRow = list.querySelector('[data-empty-row]'), legend = document.querySelector('[data-min-legend]');
	var state = { jenis: DATA.filter.jenis, status: DATA.filter.status, q: DATA.filter.q };

	function rows() { return [].slice.call(list.querySelectorAll('[data-row]')); }
	function norm(s) { return (s || '').toLowerCase().trim(); }
	function matches(row, jenis, status, q) {
		if (row.dataset.fJenis !== jenis) return false;
		q = norm(q);
		if (q && q.split(/\s+/).some(function (w) { return row.dataset.fQ.indexOf(w) === -1; })) return false;
		if (status === 'perhatian') return row.dataset.fPerhatian === '1';
		return !status || row.dataset.fStatus === status;
	}
	function unpin(row) {
		row.removeAttribute('data-pinned');
		var n = row.querySelector('[data-pin-note]');
		if (n) n.remove();
	}
	function render() {
		var all = rows(), shown = 0, pinned = 0;
		all.forEach(function (r) {
			var hit = matches(r, state.jenis, state.status, state.q), pin = !hit && r.hasAttribute('data-pinned');
			r.classList.toggle('hidden', !hit && !pin);
			if (hit) shown++;
			if (pin) pinned++;
		});
		var ofJenis = all.filter(function (r) { return r.dataset.fJenis === state.jenis; }).length;
		// Tab: jumlah per jenis (mengikuti pencarian)
		box.querySelectorAll('[data-filter-jenis]').forEach(function (b) {
			var v = b.dataset.filterJenis, on = v === state.jenis;
			b.className = on ? CLS.tabOn : CLS.tab;
			b.setAttribute('aria-pressed', on ? 'true' : 'false');
			b.querySelector('[data-count]').textContent = all.filter(function (r) { return matches(r, v, '', state.q); }).length;
		});
		// Status: hanya grup milik jenis aktif
		chipsBox.querySelectorAll('[data-status-group]').forEach(function (g) {
			var mine = g.dataset.statusGroup === state.jenis;
			g.classList.toggle('hidden', !mine);
			if (!mine) return;
			g.querySelectorAll('[data-filter-status]').forEach(function (b) {
				var v = b.dataset.filterStatus, on = v === state.status;
				b.className = on ? CLS.chipOn : CLS.chip;
				b.setAttribute('aria-pressed', on ? 'true' : 'false');
				b.querySelector('[data-count]').textContent = all.filter(function (r) { return matches(r, state.jenis, v, state.q); }).length;
			});
		});
		var active = !!(state.status || state.q);
		chipsBox.querySelector('[data-result]').textContent = (active ? 'Menampilkan ' + shown + ' dari ' + ofJenis + ' ' + LABEL.jenis[state.jenis].toLowerCase() : ofJenis + ' ' + LABEL.jenis[state.jenis].toLowerCase())
			+ (state.status === '' && !state.q ? ' · yang perlu perhatian di atas' : '')
			+ (pinned ? ' · ' + pinned + ' baru diperbarui' : '');
		document.querySelectorAll('[data-filter-clear]').forEach(function (b) {
			if (!b.closest('[data-empty-row]')) { b.classList.toggle('hidden', !active); b.classList.toggle('inline-flex', active); }
		});
		emptyRow.classList.toggle('hidden', shown + pinned > 0);
		var desc = [];
		if (state.status) desc.push('status "' + LABEL.status[state.jenis][state.status] + '"');
		if (state.q) desc.push('kata "' + state.q.trim() + '"');
		emptyRow.querySelector('[data-empty-text]').textContent = 'Tidak ada ' + LABEL.jenis[state.jenis].toLowerCase() + ' dengan ' + desc.join(' dan ') + ' di toko ini. Periksa ejaan atau hapus filter.';
		if (legend) legend.classList.toggle('hidden', state.jenis !== 'Jual');
		// URL & form ganti toko ikut menyimpan filter
		var p = new URLSearchParams(location.search);
		['jenis', 'status', 'perhatian', 'q'].forEach(function (k) { p.delete(k); });
		if (state.jenis !== DEFAULT_JENIS) p.set('jenis', state.jenis);
		if (state.status) p.set('status', state.status);
		if (state.q.trim()) p.set('q', state.q.trim());
		var qs = p.toString();
		history.replaceState(history.state, '', location.pathname + (qs ? '?' + qs : '') + location.hash);
		document.querySelectorAll('[data-keep-filter]').forEach(function (h) { h.value = h.name === 'q' ? state.q.trim() : (state[h.name] || ''); });
	}
	function setFilter(key, val) {
		state[key] = val;
		// Ganti jenis: status yang tidak ada di jenis baru dikosongkan
		if (key === 'jenis' && !(state.status in LABEL.status[val])) state.status = '';
		rows().forEach(unpin); // filter diubah → baris yang ditahan ikut disaring
		render();
	}
	box.addEventListener('click', function (e) {
		var b = e.target.closest('[data-filter-jenis]');
		if (b) setFilter('jenis', b.dataset.filterJenis);
	});
	chipsBox.addEventListener('click', function (e) {
		var b = e.target.closest('[data-filter-status]');
		if (b) setFilter('status', b.dataset.filterStatus);
	});
	var t = null;
	search.addEventListener('input', function () { clearTimeout(t); t = setTimeout(function () { setFilter('q', search.value); }, 120); });
	document.addEventListener('click', function (e) {
		if (!e.target.closest('[data-filter-clear]')) return;
		state.status = ''; state.q = ''; search.value = '';
		rows().forEach(unpin);
		render();
		search.focus();
	});

	/* ---- Simpan tanpa reload: ganti bagian yang berubah ---- */
	var lastTrigger = null;
	function fromHtml(html) {
		var t = document.createElement('template');
		t.innerHTML = html.trim();
		return t.content.firstElementChild;
	}
	function applyFragments(f, modalSel) {
		document.querySelector('[data-stock-summary]').replaceWith(fromHtml(f.summary));
		document.querySelector('[data-stock-movements]').replaceWith(fromHtml(f.movements));
		var row = fromHtml(f.row), old = list.querySelector('[data-row][data-produk="' + f.produk_id + '"]');
		if (old) old.replaceWith(row); else list.insertBefore(row, emptyRow);
		if (!matches(row, state.jenis, state.status, state.q)) {
			row.setAttribute('data-pinned', '');
			var note = document.createElement('p');
			note.setAttribute('data-pin-note', '');
			note.className = 'mt-2 rounded-md bg-brand-cream-100 px-2.5 py-1.5 text-xs text-brand-cream-800';
			note.textContent = 'Diperbarui — sekarang tidak cocok dengan filter, akan disembunyikan saat filter diubah.';
			row.appendChild(note);
		}
		row.classList.add('bg-brand-mint-50');
		setTimeout(function () { row.classList.remove('bg-brand-mint-50'); }, 2500);
		render();
		// Fokus kembali ke tombol pemicu (atau tombol yang sama di baris baru)
		setTimeout(function () {
			var t = lastTrigger && document.body.contains(lastTrigger) ? lastTrigger : row.querySelector('[data-modal-open="' + modalSel + '"]');
			if (t) t.focus();
		}, 60);
	}
	// Modal dirender di bawah skrip ini dan event-nya tidak bubble → dengarkan di fase capture
	var MODALS = '#stock-modal, #tester-modal';
	document.addEventListener('modal:open', function (e) {
		if (e.target.matches && e.target.matches(MODALS)) lastTrigger = e.detail && e.detail.trigger || null;
	}, true);
	document.addEventListener('ajax:done', function (e) {
		var m = e.target.closest && e.target.closest(MODALS);
		if (m && e.detail && e.detail.ok && e.detail.fragments) applyFragments(e.detail.fragments, '#' + m.id);
	}, true);

	render();
})();

if (document.querySelector('#stock-modal')) {
	// Barang masuk: jumlah ≥ 1. Stok opname: isi hasil hitung fisik (≥ 0), sistem menghitung selisihnya.
	(function () {
		var form = document.querySelector('[data-stock-form]');
		function sync() {
			var opname = form.jenis.value === 'Stok Opname';
			form.querySelector('[data-jumlah]').min = opname ? '0' : '1';
			form.querySelector('[data-jumlah-label]').textContent = opname ? 'Jumlah fisik di toko' : 'Jumlah masuk';
			form.querySelector('[data-jenis-help]').textContent = opname
				? 'Hitung barang yang ada di toko lalu isi jumlahnya — selisih dengan stok sistem disesuaikan otomatis dan tercatat di riwayat.'
				: 'Barang yang baru diterima toko. Semua perubahan tercatat di riwayat toko.';
		}
		form.jenis.addEventListener('change', sync);
		document.getElementById('stock-modal').addEventListener('modal:open', function () { setTimeout(sync, 0); });
	})();
}

if (document.querySelector('#tester-modal')) {
	// Nama produk di modal mengikuti tombol yang diklik
	document.getElementById('tester-modal').addEventListener('modal:open', function (e) {
		var t = e.detail && e.detail.trigger;
		this.querySelector('[data-tester-name]').textContent = t ? t.dataset.testerName : '';
	});
}
