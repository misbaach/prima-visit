/* Isian stok banyak produk sekaligus (views/stok/massal.php): penyesuaian Admin (alasan wajib, migrasi 048) /
 * stok opname BA (migrasi 049) — selisih isian − sistem per baris, ringkasan di bilah bawah, pencarian produk.
 * Opname: fisik < sistem → kotak alasan (wajib) & foto (rusak / kedaluwarsa) per baris; dicek lagi di server (migrasi 067). */
document.addEventListener("DOMContentLoaded", function () {
	var form = document.querySelector('[data-batch-form]');
	if (!form) return;
	var rows = [].slice.call(form.querySelectorAll('[data-batch-row]'));
	var fmt = function (n) { return n.toLocaleString('id-ID'); };

	function filled() { return rows.filter(function (r) { return r.querySelector('[data-batch-qty]').value.trim() !== ''; }); }
	function diff(row) {
		var v = row.querySelector('[data-batch-qty]').value.trim();
		return v === '' ? null : parseInt(v, 10) - parseInt(row.dataset.stok, 10);
	}
	// Tampilan baris: tersorot bila diisi; selisih stok sebenarnya − sistem
	function paint(row) {
		var on = row.querySelector('[data-batch-qty]').value.trim() !== '';
		row.classList.toggle('bg-brand-mint-50', on);
		var el = row.querySelector('[data-diff]');
		if (!el) return;
		var d = diff(row);
		el.textContent = d === null || isNaN(d) ? '' : d === 0 ? 'Sesuai dengan sistem' : (d > 0 ? 'Selisih +' : 'Selisih −') + fmt(Math.abs(d)) + ' — stok menjadi ' + fmt(d + parseInt(row.dataset.stok, 10));
		el.className = 'block text-xs font-medium ' + (d === 0 ? 'text-brand-mint-800' : 'text-brand-peach-800');
		shortage(row, d !== null && !isNaN(d) && d < 0);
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
	function summary() {
		var list = filled(), out = form.querySelector('[data-batch-summary]');
		if (!list.length) { out.textContent = 'Belum ada stok yang diisi.'; return; }
		var changed = list.filter(function (r) { return diff(r) !== 0; }).length;
		var kurang = form.dataset.mode === 'opname' ? short().length : 0;
		out.textContent = list.length + ' produk diisi · ' + (changed ? changed + ' berubah' : 'semua sudah sesuai') + (kurang ? ' · ' + kurang + ' kurang (wajib alasan)' : '');
	}
	function refresh(row) { if (row) paint(row); else rows.forEach(paint); summary(); }

	form.addEventListener('input', function (e) { if (e.target.matches('[data-batch-qty]')) refresh(e.target.closest('[data-batch-row]')); });
	form.addEventListener('change', function (e) { if (e.target.matches('[data-shortage-reason]')) paint(e.target.closest('[data-batch-row]')); });

	var search = form.querySelector('[data-batch-search]');
	if (search) search.addEventListener('input', function () {
		var words = search.value.toLowerCase().split(/\s+/).filter(Boolean), shown = 0;
		rows.forEach(function (r) {
			var hit = words.every(function (w) { return r.dataset.q.indexOf(w) !== -1; });
			r.classList.toggle('hidden', !hit);
			if (hit) shown++;
		});
		form.querySelector('[data-batch-empty]').classList.toggle('hidden', shown > 0);
		form.querySelectorAll('[data-batch-head]').forEach(function (h) { h.classList.toggle('hidden', words.length > 0); });   // judul Produk Jual / Sample saat tidak mencari
	});

	form.addEventListener('ajax:before', function (e) {
		if (!filled().length) { e.preventDefault(); showToast('Isi stok sebenarnya minimal satu produk.', true); return; }
		if (form.dataset.mode === 'penyesuaian' && form.catatan.value.trim().length < 5) { e.preventDefault(); showFieldErrors(form, { catatan: 'Tulis alasan penyesuaian (minimal 5 karakter).' }); return; }
		if (form.dataset.mode !== 'opname') return;
		if (window.photoBusy && window.photoBusy(form)) { e.preventDefault(); showToast('Tunggu, foto masih diproses.', true); return; }
		var errors = shortageErrors();
		if (Object.keys(errors).length) { e.preventDefault(); showFieldErrors(form, errors); }
	});
	form.addEventListener('ajax:done', function (e) { if (e.detail && e.detail.ok && window.markSaved) window.markSaved(); });
	refresh();
});
