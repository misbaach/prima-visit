/* Edit LogBook Admin (views/logbook/ubah.php): baris produk, chip topik, wilayah berantai. Kirim lewat data-ajax-form (app.js). */
(function () {
	var form = document.querySelector('[data-logbook-edit]');
	if (!form) return;
	var next = JSON.parse(document.getElementById('logbook-edit').textContent).next;

	/* ---- Baris produk: tambah dari <template> per jenis (indeks items[n] baru), hapus baris ---- */
	form.querySelectorAll('[data-add-item]').forEach(function (btn) {
		btn.addEventListener('click', function () {
			var group = btn.closest('[data-group]');
			var html  = group.querySelector('[data-row-template]').innerHTML.replace(/items\[\d+\]/g, 'items[' + next + ']')
				.replace(/qty-\d+/g, 'qty-n' + next);
			next++;
			group.querySelector('[data-rows]').insertAdjacentHTML('beforeend', html);
			var rows = group.querySelectorAll('[data-item-row]');
			rows[rows.length - 1].querySelector('select').focus();
		});
	});
	form.addEventListener('click', function (e) {
		var del = e.target.closest('[data-remove-item]');
		if (del) del.closest('[data-item-row]').remove();
	});

	/* ---- Chip topik ---- */
	form.querySelectorAll('[data-topic]').forEach(function (chip) {
		chip.addEventListener('click', function () {
			var ta = form.topik_edukasi;
			ta.value = ta.value ? ta.value.replace(/\s*$/, '') + '; ' + chip.dataset.topic : chip.dataset.topic;
			ta.focus();
		});
	});

	/* ---- Wilayah berantai: provinsi → kabupaten/kota → kecamatan ---- */
	var base = document.querySelector('meta[name="base-url"]').content + '/wilayah/';
	var prov = form.provinsi_kode, kab = form.kabupaten_kode, kec = form.kecamatan_kode;
	function fill(select, items, label) {
		select.innerHTML = '<option value="">' + label + '</option>' + items.map(function (it) {
			return '<option value="' + escapeHtml(it.kode) + '">' + escapeHtml(it.nama) + '</option>';
		}).join('');
		select.disabled = !items.length;
		if (select._cb) select._cb.refresh();
	}
	function load(select, url, label, source) {
		fill(select, [], label);
		if (!source.value) return;
		var want = source.value;
		fetch(base + url + want, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
			.then(function (r) { return r.json(); })
			.then(function (j) { if (source.value === want) fill(select, j.items || [], label); })
			.catch(function () { showToast('Daftar wilayah gagal dimuat. Periksa koneksi internet.', true); });
	}
	prov.addEventListener('change', function () {
		fill(kec, [], 'Pilih kecamatan');
		load(kab, 'kabupaten/', 'Pilih kota/kabupaten', prov);
	});
	kab.addEventListener('change', function () { load(kec, 'kecamatan/', 'Pilih kecamatan', kab); });

	/* ---- Sebelum dikirim: minimal satu produk, foto selesai dikompres ---- */
	form.addEventListener('ajax:before', function (e) {
		var problem = !form.querySelector('[data-item-row] select option:checked:not([value=""])')
			? 'Tambahkan minimal satu produk (tester, sample, atau produk dibeli).'
			: (window.photoBusy && photoBusy(form) ? 'Tunggu sebentar, foto masih diproses.' : '');
		if (!problem) return;
		e.preventDefault();
		showToast(problem, true);
	});
	form.addEventListener('ajax:done', function (e) { if (e.detail.ok && window.markSaved) markSaved(); });
})();
