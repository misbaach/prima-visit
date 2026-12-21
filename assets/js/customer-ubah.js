/* Ubah data customer (Admin, views/customer/_ubah.php) & Tambah customer (views/customer/tambah.php): wilayah berantai
 * provinsi → kota/kabupaten → kecamatan; modal Ubah diisi wilayah tersimpan saat dibuka. Data dari /wilayah/kabupaten|kecamatan/<kode>. */
document.addEventListener("DOMContentLoaded", function () {
	var form = document.querySelector('[data-customer-edit]');
	if (!form) return;
	var base = document.querySelector('meta[name="base-url"]').content + '/wilayah/';
	var prov = form.querySelector('[data-ce-prov]'), kab = form.querySelector('[data-ce-kab]'), kec = form.querySelector('[data-ce-kec]');
	var saved = JSON.parse(form.dataset.area || 'null');

	function load(url) {
		return fetch(base + url, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
			.then(function (r) { return r.json(); }).then(function (j) { return j.items || []; }).catch(function () { return []; });
	}
	function fill(select, items, label, value) {
		select.innerHTML = '<option value="">' + label + '</option>' + items.map(function (it) {
			return '<option value="' + escapeHtml(it.kode) + '">' + escapeHtml(it.nama) + '</option>';
		}).join('');
		select.disabled = !items.length;
		select.value = value || '';
	}
	function loadKab(p, k) {
		fill(kab, [], 'Pilih kota/kabupaten'); fill(kec, [], 'Pilih kecamatan');
		return p ? load('kabupaten/' + p).then(function (items) { if (prov.value === p) fill(kab, items, 'Pilih kota/kabupaten', k); }) : Promise.resolve();
	}
	function loadKec(k, c) {
		fill(kec, [], 'Pilih kecamatan');
		return k ? load('kecamatan/' + k).then(function (items) { if (kab.value === k) fill(kec, items, 'Pilih kecamatan', c); }) : Promise.resolve();
	}
	prov.addEventListener('change', function () { loadKab(prov.value); });
	kab.addEventListener('change', function () { loadKec(kab.value); });

	var modal = document.getElementById('customer-edit-modal');
	if (modal) modal.addEventListener('modal:open', function () {
		prov.value = saved ? saved.p : '';
		loadKab(prov.value, saved ? saved.k : '').then(function () { return loadKec(kab.value, saved ? saved.c : ''); });
	});
});
