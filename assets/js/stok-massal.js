/* Isian stok banyak produk sekaligus (views/stok/massal.php): penyesuaian Admin (alasan wajib, migrasi 048) /
 * stok opname BA (migrasi 049) — selisih isian − sistem per baris, ringkasan di bilah bawah, pencarian produk. */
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
	}
	function summary() {
		var list = filled(), out = form.querySelector('[data-batch-summary]');
		if (!list.length) { out.textContent = 'Belum ada stok yang diisi.'; return; }
		var changed = list.filter(function (r) { return diff(r) !== 0; }).length;
		out.textContent = list.length + ' produk diisi · ' + (changed ? changed + ' berubah' : 'semua sudah sesuai');
	}
	function refresh(row) { if (row) paint(row); else rows.forEach(paint); summary(); }

	form.addEventListener('input', function (e) { if (e.target.matches('[data-batch-qty]')) refresh(e.target.closest('[data-batch-row]')); });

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
		if (form.dataset.mode === 'penyesuaian' && form.catatan.value.trim().length < 5) { e.preventDefault(); showFieldErrors(form, { catatan: 'Tulis alasan penyesuaian (minimal 5 karakter).' }); }
	});
	form.addEventListener('ajax:done', function (e) { if (e.detail && e.detail.ok && window.markSaved) window.markSaved(); });
	refresh();
});
