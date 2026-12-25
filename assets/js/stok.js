/* Stok toko (views/stok/index.php, revisi UI 25 Des 2026): tab jenis + pencarian (tersimpan di URL), kelompok
   Perlu perhatian → Belum diisi / Belum dicek → "n produk aman" (dilipat), modal kondisi tester tanpa reload.
   Hitung ulang stok Admin & stok opname BA di halaman tersendiri (stok-massal.js). */
/*
 * - Tab & kata cari disimpan di URL (?jenis=Tester&q=…): bertahan saat ganti toko, refresh, dan tombol Back; kembali ke bawaan
 *   saat halaman dibuka dari menu/dashboard. ?status= lama: Aman / Baik = lipatan "aman" terbuka; selain itu (perhatian, Menipis,
 *   Belum dicek, …) = tampilan bawaan — kelompok Perlu perhatian & Belum diisi / Belum dicek selalu terlihat.
 * - Saat mencari, semua produk yang cocok tampil (lipatan diabaikan).
 * - Simpan kondisi tester tidak memuat ulang halaman: baris, ringkasan & riwayat diganti HTML dari server; baris pindah ke
 *   kelompok barunya (urutan awal tetap) dan disorot sebentar.
 */
(function () {
	var DATA = JSON.parse(document.getElementById('stok-data').textContent);
	var CLS = DATA.cls, LABEL = DATA.label, DEFAULT_JENIS = DATA.defaultJenis;
	var box = document.querySelector('[data-stock-filters]'), list = document.getElementById('stock-table');
	if (!box || !list) return;   // toko yang stok awalnya belum diisi (tanpa daftar)
	var search = box.querySelector('[data-filter-q]'), result = document.querySelector('[data-result]');
	var emptyRow = list.querySelector('[data-empty-row]'), toggle = list.querySelector('[data-safe-toggle]');
	var groups = {};
	list.querySelectorAll('[data-stock-group]').forEach(function (g) { groups[g.dataset.stockGroup] = g; });
	var state = { jenis: DATA.filter.jenis, q: DATA.filter.q, open: ['Aman', 'Baik'].indexOf(DATA.filter.status) !== -1 };

	function rows() { return [].slice.call(list.querySelectorAll('[data-row]')); }
	rows().forEach(function (r, i) { r.dataset.i = i; });
	function norm(s) { return (s || '').toLowerCase().trim(); }
	function matches(row, jenis, q) {
		if (row.dataset.fJenis !== jenis) return false;
		q = norm(q);
		return !q || q.split(/\s+/).every(function (w) { return row.dataset.fQ.indexOf(w) !== -1; });
	}
	// Baris ke daftar kelompoknya, di posisi urutan awal
	function place(row) {
		var ul = groups[row.dataset.fGroup].querySelector('[data-group-list]');
		var next = [].slice.call(ul.children).filter(function (x) { return x !== row && +x.dataset.i > +row.dataset.i; })[0];
		ul.insertBefore(row, next || null);
	}
	function paintTabs(all) {
		box.querySelectorAll('[data-filter-jenis]').forEach(function (b) {
			var v = b.dataset.filterJenis, on = v === state.jenis;
			b.className = on ? CLS.tabOn : CLS.tab;
			b.setAttribute('aria-pressed', on ? 'true' : 'false');
			b.querySelector('[data-count]').textContent = all.filter(function (r) { return matches(r, v, state.q); }).length;
		});
	}
	function paintGroups(count, searching) {
		Object.keys(groups).forEach(function (k) {
			var g = groups[k];
			g.classList.toggle('hidden', count[k] === 0);
			g.querySelector('[data-group-count]').textContent = count[k];
			g.querySelector('[data-group-label]').textContent = LABEL.group[state.jenis][k];
		});
		var open = searching || state.open;
		toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
		toggle.classList.toggle('hidden', searching);
		groups.aman.querySelector('[data-group-list]').classList.toggle('hidden', !open);
	}
	function paintEmpty(total, ofJenis, searching) {
		var what = LABEL.jenis[state.jenis].toLowerCase();
		emptyRow.classList.toggle('hidden', total > 0);
		emptyRow.querySelector('[data-filter-clear]').classList.toggle('hidden', !searching);
		emptyRow.querySelector('[data-empty-text]').textContent = searching
			? 'Tidak ada ' + what + ' dengan kata "' + state.q.trim() + '" di toko ini. Periksa ejaan atau hapus filter.'
			: 'Belum ada ' + what + ' aktif di Data Master.';
		result.textContent = searching ? 'Menampilkan ' + total + ' dari ' + ofJenis + ' ' + what : ofJenis + ' ' + what;
		result.classList.toggle('sr-only', !searching);
	}
	function saveUrl() {
		var p = new URLSearchParams(location.search);
		['jenis', 'status', 'perhatian', 'q'].forEach(function (k) { p.delete(k); });
		if (state.jenis !== DEFAULT_JENIS) p.set('jenis', state.jenis);
		if (state.q.trim()) p.set('q', state.q.trim());
		var qs = p.toString();
		history.replaceState(history.state, '', location.pathname + (qs ? '?' + qs : '') + location.hash);
		document.querySelectorAll('[data-keep-filter]').forEach(function (h) { h.value = h.name === 'q' ? state.q.trim() : h.name === 'jenis' ? state.jenis : ''; });
	}
	function render() {
		var all = rows(), searching = !!norm(state.q), count = { perhatian: 0, belum: 0, aman: 0 };
		all.forEach(function (r) {
			var hit = matches(r, state.jenis, state.q);
			if (hit) count[r.dataset.fGroup]++;
			r.classList.toggle('hidden', !hit);
		});
		var ofJenis = all.filter(function (r) { return r.dataset.fJenis === state.jenis; }).length;
		paintTabs(all);
		paintGroups(count, searching);
		paintEmpty(count.perhatian + count.belum + count.aman, ofJenis, searching);
		document.querySelectorAll('[data-restock]').forEach(function (r) { r.classList.toggle('hidden', r.dataset.restock !== state.jenis); });
		document.querySelectorAll('[data-filter-clear]').forEach(function (b) {
			if (!b.closest('[data-empty-row]')) { b.classList.toggle('hidden', !searching); b.classList.toggle('inline-flex', searching); }
		});
		saveUrl();
	}
	box.addEventListener('click', function (e) {
		var b = e.target.closest('[data-filter-jenis]');
		if (!b) return;
		state.jenis = b.dataset.filterJenis;
		state.open = false;
		render();
	});
	toggle.addEventListener('click', function () { state.open = !state.open; render(); });
	var t = null;
	search.addEventListener('input', function () { clearTimeout(t); t = setTimeout(function () { state.q = search.value; render(); }, 120); });
	document.addEventListener('click', function (e) {
		if (!e.target.closest('[data-filter-clear]')) return;
		state.q = ''; search.value = '';
		render();
		search.focus();
	});

	/* ---- Simpan tanpa reload: ganti bagian yang berubah ---- */
	var lastTrigger = null;
	function fromHtml(html) {
		var tpl = document.createElement('template');
		tpl.innerHTML = html.trim();
		return tpl.content.firstElementChild;
	}
	function swap(sel, html) {
		var old = document.querySelector(sel);
		if (old && html) old.replaceWith(fromHtml(html));
	}
	function applyFragments(f, modalSel) {
		swap('[data-stock-summary]', f.summary);
		swap('[data-stock-movements]', f.movements);
		var row = fromHtml(f.row), old = list.querySelector('[data-row][data-produk="' + f.produk_id + '"]');
		row.dataset.i = old ? old.dataset.i : rows().length;
		if (old) old.remove();
		place(row);
		row.classList.add('bg-brand-mint-50');
		setTimeout(function () { row.classList.remove('bg-brand-mint-50'); }, 2500);
		render();
		// Fokus kembali ke tombol pemicu (atau tombol yang sama di baris baru)
		setTimeout(function () {
			var btn = lastTrigger && document.body.contains(lastTrigger) ? lastTrigger : row.querySelector('[data-modal-open="' + modalSel + '"]');
			if (btn) btn.focus();
		}, 60);
	}
	// Modal dirender di bawah skrip ini dan event-nya tidak bubble → dengarkan di fase capture
	var MODALS = '#tester-modal';
	document.addEventListener('modal:open', function (e) {
		if (e.target.matches && e.target.matches(MODALS)) lastTrigger = e.detail && e.detail.trigger || null;
	}, true);
	document.addEventListener('ajax:done', function (e) {
		var m = e.target.closest && e.target.closest(MODALS);
		if (m && e.detail && e.detail.ok && e.detail.fragments) applyFragments(e.detail.fragments, '#' + m.id);
	}, true);

	render();
})();

if (document.querySelector('#tester-modal')) {
	// Nama produk di modal mengikuti tombol yang diklik
	document.getElementById('tester-modal').addEventListener('modal:open', function (e) {
		var t = e.detail && e.detail.trigger;
		this.querySelector('[data-tester-name]').textContent = t ? t.dataset.testerName : '';
	});
}

/* ---------- Riwayat pergerakan stok (views/stok/_movements.php) ----------
 * Chip jenis menyaring baris yang sudah dimuat (judul tanggal tanpa baris ikut disembunyikan); "Muat lebih banyak" mengambil
 * 20 pergerakan berikutnya (Stok::riwayat). Delegasi di document: daftar dirender ulang setelah simpan stok. */
(function () {
	function box() { return document.querySelector('[data-stock-movements]'); }
	function applyFilter(root) {
		var on = root.querySelector('[data-mv-filter][aria-pressed="true"]'), type = on ? on.dataset.mvFilter : '', shown = 0, header = null, headerRows = 0;
		var close = function () { if (header) header.classList.toggle('hidden', headerRows === 0); };
		root.querySelectorAll('[data-mv-list] > li').forEach(function (li) {
			if (li.hasAttribute('data-mv-day')) { close(); header = li; headerRows = 0; return; }
			var hit = !type || li.dataset.mvType === type;
			li.classList.toggle('hidden', !hit);
			if (hit) { shown++; headerRows++; }
		});
		close();
		root.querySelector('[data-mv-empty]').classList.toggle('hidden', shown > 0);
	}
	document.addEventListener('click', function (e) {
		var chip = e.target.closest('[data-mv-filter]');
		if (!chip) return;
		var root = box();
		root.querySelectorAll('[data-mv-filter]').forEach(function (c) { c.setAttribute('aria-pressed', c === chip ? 'true' : 'false'); });
		applyFilter(root);
	});
	document.addEventListener('click', function (e) {
		var btn = e.target.closest('[data-mv-more]');
		if (!btn || btn.disabled) return;
		btn.disabled = true;
		fetch(btn.dataset.mvMore + '&sebelum=' + encodeURIComponent(btn.dataset.before), { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
			.then(function (r) { return r.json(); })
			.then(function (json) {
				btn.disabled = false;
				if (!json.ok) { showToast(json.message || 'Gagal memuat riwayat.'); return; }
				var root = box(), list = root.querySelector('[data-mv-list]'), t = document.createElement('template');
				t.innerHTML = json.html.trim();
				var days = list.querySelectorAll('[data-mv-day]'), lastDay = days.length ? days[days.length - 1].dataset.mvDay : null;
				var first = t.content.firstElementChild;
				if (first && first.dataset.mvDay && first.dataset.mvDay === lastDay) first.remove();   // tanggal yang sama berlanjut
				list.appendChild(t.content);
				var rows = list.querySelectorAll('[data-mv]');
				if (rows.length) btn.dataset.before = rows[rows.length - 1].dataset.mvId;
				root.querySelector('[data-mv-more-wrap]').classList.toggle('hidden', !json.more);
				applyFilter(root);
			})
			.catch(function () { btn.disabled = false; showToast('Gagal memuat riwayat. Periksa koneksi lalu coba lagi.'); });
	});
})();
