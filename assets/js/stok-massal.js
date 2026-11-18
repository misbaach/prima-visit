/* Barang masuk / stok opname banyak produk sekaligus (views/stok/massal.php):
 * selisih stok opname per baris, ringkasan di bilah bawah, dan pencarian produk. */
document.addEventListener("DOMContentLoaded", function () {
	var form = document.querySelector('[data-batch-form]');
	if (!form) return;
	var masuk = form.dataset.jenis === 'masuk';
	var rows = [].slice.call(form.querySelectorAll('[data-batch-row]'));
	var fmt = function (n) { return n.toLocaleString('id-ID'); };

	function filled() { return rows.filter(function (r) { return r.querySelector('[data-batch-qty]').value.trim() !== ''; }); }
	function diff(row) {
		var v = row.querySelector('[data-batch-qty]').value.trim();
		return v === '' ? null : parseInt(v, 10) - parseInt(row.dataset.stok, 10);
	}
	// Tampilan baris: tersorot bila diisi; stok opname menampilkan selisih fisik − sistem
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
		if (!list.length) { out.textContent = 'Belum ada jumlah yang diisi.'; return; }
		if (masuk) {
			var total = list.reduce(function (s, r) { return s + (parseInt(r.querySelector('[data-batch-qty]').value, 10) || 0); }, 0);
			out.textContent = list.length + ' produk · ' + fmt(total) + ' unit masuk';
			return;
		}
		var changed = list.filter(function (r) { return diff(r) !== 0; }).length;
		out.textContent = list.length + ' produk dihitung · ' + (changed ? changed + ' ada selisih' : 'semua sesuai');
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
		if (filled().length) return;
		e.preventDefault();
		showToast('Isi jumlah minimal satu produk.', true);
	});
	form.addEventListener('ajax:done', function (e) { if (e.detail && e.detail.ok && window.markSaved) window.markSaved(); });
	refresh();
});
