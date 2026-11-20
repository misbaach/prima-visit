/* Catat penerimaan kiriman + review per produk (views/permohonan/_terima.php → Permohonan::terima):
 * Kurang → isi jumlah diterima; Rusak → alasan wajib; foto kiriman wajib bila ada yang kurang / rusak (server tetap memeriksa).
 * Ada yang kurang / rusak → info surat susulan otomatis (migrasi 054). */
document.addEventListener("DOMContentLoaded", function () {
	var form = document.querySelector('[data-receive-form]');
	if (!form) return;
	var items = [].slice.call(form.querySelectorAll('[data-receive-item]'));
	var photo = form.querySelector('[data-receive-photo]');
	var photoLabel = photo.querySelector('[id$="-label"]');

	function choice(item) { var c = item.querySelector('[data-kondisi]:checked'); return c ? c.value : ''; }
	function paint(item) {
		var k = choice(item);
		item.querySelectorAll('[data-when]').forEach(function (box) {
			var on = box.dataset.when.split(' ').indexOf(k) !== -1;
			box.classList.toggle('hidden', !on);
			box.querySelectorAll('input').forEach(function (i) { i.disabled = !on; });
		});
		item.querySelector('[data-why-label]').textContent = k === 'Rusak' ? 'Alasan rusak / ditolak' : 'Keterangan (opsional)';
		item.querySelector('[data-why-req]').classList.toggle('hidden', k !== 'Rusak');
		item.classList.toggle('border-line-200', !k);
		item.classList.toggle('border-brand-mint-300', k === 'Sesuai');
		item.classList.toggle('border-brand-peach-300', k === 'Kurang' || k === 'Rusak');
	}
	function needsPhoto() { return items.some(function (it) { var k = choice(it); return k === 'Kurang' || k === 'Rusak'; }); }
	function summary() {
		var n = { Sesuai: 0, Kurang: 0, Rusak: 0, '': 0 };
		items.forEach(function (it) { n[choice(it)]++; });
		var parts = [];
		if (n.Sesuai) parts.push(n.Sesuai + ' sesuai');
		if (n.Kurang) parts.push(n.Kurang + ' kurang');
		if (n.Rusak) parts.push(n.Rusak + ' rusak');
		if (n['']) parts.push(n[''] + ' belum dipilih');
		form.querySelector('[data-receive-summary]').textContent = parts.join(' · ');
		photoLabel.textContent = needsPhoto() ? 'Foto kiriman (wajib)' : 'Foto kiriman (opsional)';
		form.querySelector('[data-receive-followup]').classList.toggle('hidden', !needsPhoto());
	}
	function refresh() { items.forEach(paint); summary(); }

	form.addEventListener('change', function (e) { if (e.target.matches('[data-kondisi]')) { paint(e.target.closest('[data-receive-item]')); summary(); } });
	form.querySelector('[data-receive-all]').addEventListener('click', function () {
		items.forEach(function (it) { it.querySelector('[data-kondisi][value="Sesuai"]').checked = true; });
		refresh();
	});
	document.getElementById('receive-modal').addEventListener('modal:open', function () { setTimeout(refresh, 0); });

	// Sebelum kirim: semua produk wajib punya kondisi; Rusak wajib alasan; foto wajib bila ada kurang / rusak
	form.addEventListener('ajax:before', function (e) {
		var errors = {};
		items.forEach(function (it) {
			var k = choice(it), name = it.querySelector('[data-kondisi]').name;
			if (!k) errors[name] = 'Pilih kondisi produk ini.';
			var why = it.querySelector('[name$="[alasan]"]');
			if (k === 'Rusak' && why.value.trim().length < 3) errors[why.name] = 'Tulis alasan rusak / ditolak.';
			var qty = it.querySelector('[name$="[jumlah]"]');
			if (k === 'Kurang' && (qty.value.trim() === '' || +qty.value < 0 || +qty.value > +qty.max)) errors[qty.name] = 'Isi 0–' + qty.max + '.';
		});
		var file = photo.querySelector('[data-photo-input]');
		if (needsPhoto() && !file.files.length) errors[file.name] = 'Foto kiriman wajib bila ada produk yang kurang / rusak.';
		if (Object.keys(errors).length) { e.preventDefault(); showFieldErrors(form, errors); return; }
		if (window.photoBusy && photoBusy(form)) { e.preventDefault(); showToast('Tunggu sebentar, foto masih diproses.', true); }
	});
	refresh();
});
