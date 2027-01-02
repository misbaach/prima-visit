/* Isian stok banyak produk sekaligus (views/stok/massal.php, revisi UI 25 Des 2026): Hitung ulang stok Admin (chip alasan +
 * catatan, migrasi 048) / stok opname BA (migrasi 049) — tab Produk jual / Sample, tombol − / +, "Hanya yang diisi", selisih per
 * baris, ringkasan "Yang akan berubah" (kolom kanan desktop / lembar dari bilah bawah HP) & pencarian produk.
 * Opname: fisik < sistem → kotak alasan (wajib) & foto (rusak / kedaluwarsa) per baris; dicek lagi di server (migrasi 067).
 * Kirim ke TL (migrasi 125): isian = jumlah dikirim (bukan stok sebenarnya), kolom kanan = stok TL setelah diterima. */
document.addEventListener("DOMContentLoaded", function () {
	var form = document.querySelector('[data-batch-form]');
	if (!form) return;
	var rows = [].slice.call(form.querySelectorAll('[data-batch-row]'));
	var tabs = [].slice.call(form.querySelectorAll('[data-batch-tab]'));
	var search = form.querySelector('[data-batch-search]'), only = form.querySelector('[data-batch-only]');
	var fmt = function (n) { return n.toLocaleString('id-ID'); };
	var signed = function (n) { return (n > 0 ? '+' : n < 0 ? '−' : '') + fmt(Math.abs(n)); };
	var state = { jenis: tabs.length ? tabs[0].dataset.batchTab : null };
	var kirim = form.dataset.mode === 'kirim';

	function qty(row) { return row.querySelector('[data-batch-qty]'); }
	function filled() { return rows.filter(function (r) { return qty(r).value.trim() !== ''; }); }
	function diff(row) {
		var v = qty(row).value.trim();
		return v === '' ? null : parseInt(v, 10) - (kirim ? 0 : parseInt(row.dataset.stok, 10));
	}
	// Tampilan baris: tersorot bila diisi; selisih stok sebenarnya − sistem
	function paint(row) {
		var d = diff(row), has = d !== null && !isNaN(d);
		row.toggleAttribute('data-on', qty(row).value.trim() !== '');
		var el = row.querySelector('[data-diff]'), num = row.querySelector('[data-diff-num]');
		el.textContent = !has ? '' : kirim ? 'Dikirim ' + fmt(d) + ' — stok TL menjadi ' + fmt(d + parseInt(row.dataset.stok, 10)) : d === 0 ? 'Sesuai dengan sistem' : (d > 0 ? 'Selisih +' : 'Selisih −') + fmt(Math.abs(d)) + ' — stok menjadi ' + fmt(d + parseInt(row.dataset.stok, 10));
		el.className = 'block text-xs font-medium md:hidden ' + (d === 0 ? 'text-brand-mint-800' : 'text-brand-peach-800');
		num.textContent = !has ? '–' : kirim ? fmt(d + parseInt(row.dataset.stok, 10)) : d === 0 ? '0' : signed(d);
		num.className = 'hidden text-right font-semibold tabular md:block ' + (!has || d === 0 ? 'text-ink-500' : d > 0 ? 'text-brand-mint-800' : 'text-brand-peach-800');
		shortage(row, has && d < 0);
	}
	var PHOTO = ['rusak', 'kedaluwarsa'];
	// Kotak alasan hanya untuk baris yang kurang; select dinonaktifkan saat tersembunyi agar tidak ikut terkirim
	function shortage(row, on) {
		var box = row.querySelector('[data-shortage]');
		if (!box) return;
		box.classList.toggle('hidden', !on);
		var sel = box.querySelector('[data-shortage-reason]');
		sel.disabled = !on;
		box.querySelector('[data-shortage-photo]').classList.toggle('hidden', !on || PHOTO.indexOf(sel.value) === -1);
	}
	function short() { return rows.filter(function (r) { var d = diff(r); return d !== null && !isNaN(d) && d < 0; }); }
	// Galat sebelum kirim: alasan kosong, atau foto belum ada untuk rusak / kedaluwarsa
	function shortageErrors() {
		var errors = {};
		short().forEach(function (r) {
			var sel = r.querySelector('[data-shortage-reason]'), file = r.querySelector('[data-shortage-photo] input[type=file]');
			if (!sel.value) errors[sel.name] = 'Pilih alasan barang kurang.';
			else if (PHOTO.indexOf(sel.value) !== -1 && !(file.files && file.files.length)) errors[file.name] = 'Foto barang wajib untuk alasan ini.';
		});
		return errors;
	}
	function reviewItem(r) {
		var li = document.createElement('li'), d = diff(r), now = parseInt(r.dataset.stok, 10);
		li.className = 'flex items-baseline justify-between gap-3';
		li.innerHTML = '<span class="min-w-0 truncate text-ink-800"></span><span class="shrink-0 tabular text-ink-600"></span>';
		li.firstChild.textContent = r.dataset.name;
		li.lastChild.innerHTML = fmt(now) + ' → <b class="font-semibold text-ink-900">' + fmt(now + d) + ' pcs</b>';
		return li;
	}
	function summary() {
		var list = filled(), out = form.querySelector('[data-batch-summary]');
		var delta = list.reduce(function (a, r) { return a + (diff(r) || 0); }, 0), changed = list.filter(function (r) { return diff(r) !== 0; });
		var kurang = form.dataset.mode === 'opname' ? short().length : 0;
		out.textContent = !list.length ? 'Belum ada stok yang diisi.'
			: list.length + ' produk diisi · ' + (changed.length ? changed.length + ' berubah' : 'semua sudah sesuai') + (kurang ? ' · ' + kurang + ' kurang (wajib alasan)' : '');
		form.querySelector('[data-batch-delta]').textContent = list.length ? signed(delta) + ' pcs' : '';
		form.querySelector('[data-review-count]').textContent = changed.length;
		form.querySelector('[data-review-delta]').textContent = signed(delta) + ' pcs';
		var ul = form.querySelector('[data-review-list]');
		ul.replaceChildren.apply(ul, changed.map(reviewItem));
		form.querySelector('[data-review-empty]').classList.toggle('hidden', list.length > 0);
		if (list.length && !changed.length) form.querySelector('[data-review-empty]').textContent = 'Semua isian sama dengan stok sekarang.';
		tabs.forEach(function (t) {
			t.querySelector('[data-tab-filled]').textContent = list.filter(function (r) { return r.dataset.jenis === t.dataset.batchTab; }).length;
		});
	}
	// Baris tampil: tab aktif, kata cari, "Hanya yang diisi"
	function filter() {
		var words = search ? search.value.toLowerCase().split(/\s+/).filter(Boolean) : [], shown = 0;
		rows.forEach(function (r) {
			var hit = (!state.jenis || r.dataset.jenis === state.jenis) && words.every(function (w) { return r.dataset.q.indexOf(w) !== -1; })
				&& (!only || !only.checked || qty(r).value.trim() !== '');
			r.classList.toggle('hidden', !hit);
			if (hit) shown++;
		});
		var empty = form.querySelector('[data-batch-empty]');
		if (empty) empty.classList.toggle('hidden', shown > 0);
		tabs.forEach(function (t) { t.setAttribute('aria-pressed', t.dataset.batchTab === state.jenis ? 'true' : 'false'); });
	}
	function refresh(row) { if (row) paint(row); else rows.forEach(paint); summary(); }

	form.addEventListener('input', function (e) { if (e.target.matches('[data-batch-qty]')) refresh(e.target.closest('[data-batch-row]')); });
	form.addEventListener('change', function (e) {
		if (e.target.matches('[data-shortage-reason]')) paint(e.target.closest('[data-batch-row]'));
		if (e.target.matches('[data-batch-only]')) filter();
		if (e.target.matches('[data-reason]')) reasonHint();
	});
	form.addEventListener('click', function (e) {
		var b = e.target.closest('[data-step]');
		if (b) {
			var input = qty(b.closest('[data-batch-row]')), base = input.value.trim() === '' ? (kirim ? 0 : parseInt(b.closest('[data-batch-row]').dataset.stok, 10)) : parseInt(input.value, 10) || 0;
			input.value = Math.max(0, Math.max(0, base) + parseInt(b.dataset.step, 10));
			input.dispatchEvent(new Event('input', { bubbles: true }));
			return;
		}
		var t = e.target.closest('[data-batch-tab]');
		if (t) { state.jenis = t.dataset.batchTab; filter(); }
	});
	if (search) search.addEventListener('input', filter);

	// Alasan "Lainnya": catatan wajib
	var note = form.querySelector('[data-note-optional]');
	function reason() { var r = form.querySelector('[data-reason]:checked'); return r ? r.value : ''; }
	function reasonHint() { if (note) note.textContent = reason() === 'Lainnya' ? '(wajib)' : '(opsional)'; }

	form.addEventListener('ajax:before', function (e) {
		if (!filled().length) { e.preventDefault(); showToast('Isi jumlah minimal satu produk.', true); return; }
		if (form.dataset.mode === 'penyesuaian') {
			var r = reason(), len = form.catatan.value.trim().length;
			if (!r && len < 5) { e.preventDefault(); closeModal(form.querySelector('#batch-review')); showFieldErrors(form, { alasan: 'Pilih alasan penyesuaian.' }); return; }
			if (r === 'Lainnya' && len < 5) { e.preventDefault(); closeModal(form.querySelector('#batch-review')); showFieldErrors(form, { catatan: 'Tulis alasannya (minimal 5 karakter).' }); return; }
		}
		if (form.dataset.mode !== 'opname') return;
		if (window.photoBusy && window.photoBusy(form)) { e.preventDefault(); showToast('Tunggu, foto masih diproses.', true); return; }
		var errors = shortageErrors();
		if (Object.keys(errors).length) { e.preventDefault(); closeModal(form.querySelector('#batch-review')); showFieldErrors(form, errors); }
	});
	form.addEventListener('ajax:done', function (e) { if (e.detail && e.detail.ok && window.markSaved) window.markSaved(); });
	reasonHint();
	filter();
	refresh();
});
