/* Impor analisis kulit — langkah "Produk yang Dipakai" (views/analisis_kulit/tambah.php): baris produk Jual + tanggal beli,
 * produk yang sama tidak bisa dipilih dua kali, dan saran dari produk yang pernah dibeli customer lama
 * (event customer:lookup dari analisis-kulit.js; data dari Analisis_kulit::cari_customer). */
document.addEventListener("DOMContentLoaded", function () {
	var form = document.querySelector('[data-analysis-form]');
	var box = form && form.querySelector('[data-products]');
	if (!box) return;
	var DATA = JSON.parse(document.getElementById('analisis-produk-data').textContent);
	var rows = box.querySelector('[data-product-rows]'), tpl = document.querySelector('[data-product-template]');
	var addBtn = box.querySelector('[data-product-add]'), suggest = box.querySelector('[data-product-suggest]'), chips = box.querySelector('[data-product-chips]');
	var seq = 0, suggestions = [];

	function chosen(except) {
		return [].map.call(rows.querySelectorAll('[data-product]'), function (s) { return s === except ? '' : s.value; }).filter(Boolean);
	}
	// Produk yang sudah dipilih di baris lain tidak bisa dipilih lagi; saran yang sudah ditambahkan disembunyikan
	function refresh() {
		rows.querySelectorAll('[data-product]').forEach(function (sel) {
			var taken = chosen(sel);
			[].forEach.call(sel.options, function (o) { if (o.value) o.disabled = taken.indexOf(o.value) !== -1; });
			if (sel._cb) sel._cb.refresh();
		});
		var n = rows.querySelectorAll('[data-product-row]').length, picked = chosen();
		box.querySelector('[data-product-empty]').classList.toggle('hidden', n > 0);
		addBtn.disabled = !DATA.produk.length || n >= Math.min(DATA.max, DATA.produk.length);
		var open = suggestions.filter(function (s) { return picked.indexOf(String(s.id)) === -1; });
		chips.innerHTML = open.map(function (s) {
			return '<button type="button" class="flex min-h-11 w-full items-start gap-2 rounded-lg border border-brand-mint-300 bg-white px-3 py-2 text-left hover:border-brand-mint-700" data-suggest="' + s.id + '">' +
				'<span class="mt-0.5 font-semibold text-brand-mint-800" aria-hidden="true">+</span><span class="min-w-0"><span class="block text-sm font-medium text-ink-900">' + escapeHtml(s.nama) + '</span>' +
				'<span class="block text-xs text-ink-600">Dibeli ' + escapeHtml(formatDate(s.tanggal)) + '</span></span></button>';
		}).join('');
		suggest.classList.toggle('hidden', !open.length || n >= DATA.max);
	}
	function formatDate(iso) {
		var d = new Date(iso + 'T00:00:00');
		return isNaN(d) ? iso : d.toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
	}
	function addRow(id, date) {
		var row = tpl.content.firstElementChild.cloneNode(true), i = seq++;
		var sel = row.querySelector('[data-product]'), when = row.querySelector('[data-product-date]');
		sel.name = 'produk[' + i + '][produk_id]';
		sel.id = 'produk-' + i;
		when.name = 'produk[' + i + '][tanggal_beli]';
		when.id = 'produk-' + i + '-tgl';
		row.querySelector('[data-label-product]').htmlFor = sel.id;
		row.querySelector('[data-label-date]').htmlFor = when.id;
		sel.innerHTML = '<option value="">Pilih produk…</option>' + DATA.produk.map(function (p) {
			return '<option value="' + p.id + '">' + escapeHtml((p.kode ? p.kode + ' · ' : '') + p.nama) + '</option>';
		}).join('');
		if (id) sel.value = String(id);
		if (date) when.value = date;
		rows.appendChild(row);
		if (window.enhanceCombobox) enhanceCombobox(sel);
		refresh();
		(id ? when : (sel._cb ? row.querySelector('[role=combobox]') : sel)).focus();
	}

	addBtn.addEventListener('click', function () { addRow(); });
	box.addEventListener('click', function (e) {
		var rm = e.target.closest('[data-product-remove]');
		if (rm) { rm.closest('[data-product-row]').remove(); refresh(); addBtn.focus(); }
		var s = e.target.closest('[data-suggest]');
		if (s) {
			var item = suggestions.filter(function (x) { return String(x.id) === s.dataset.suggest; })[0];
			if (item) addRow(item.id, item.tanggal);
		}
	});
	box.addEventListener('change', function (e) { if (e.target.matches('[data-product]')) refresh(); });
	form.addEventListener('customer:lookup', function (e) {
		suggestions = (e.detail && e.detail.produk) || [];
		refresh();
	});
	refresh();
});
