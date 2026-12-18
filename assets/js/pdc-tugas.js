/* Tugas Hari Ini Primaderma Center (views/pdc/tugas.php, revisi UI 17 Des 2026): "Lewati" tanpa memuat ulang — baris dilepas
 * dari tabel, angka ringkasan dikurangi, lalu toast "Urungkan" mengembalikannya (POST pdc/tugas/urungkan). */
document.addEventListener('DOMContentLoaded', function () {
	var subtitle = document.querySelector('main h1 + p');   // "68 tugas, diurutkan …" (page_header)

	function bump(el, d) {
		var n = Math.max(0, (parseInt(el.textContent.replace(/\D/g, ''), 10) || 0) + d);
		el.textContent = n.toLocaleString('id-ID');
		return n;
	}

	/** Angka bagian $type (kotak ringkasan & "Lihat semua (N)") dan jumlah tugas di subjudul ikut berubah sebanyak d */
	function shift(type, d) {
		var left = null;
		document.querySelectorAll('[data-task-total="' + type + '"]').forEach(function (el) { left = bump(el, d); });
		if (subtitle) subtitle.textContent = subtitle.textContent.replace(/^[\d.]+/, function (n) {
			return Math.max(0, parseInt(n.replace(/\D/g, ''), 10) + d).toLocaleString('id-ID');
		});
		var section = document.querySelector('[data-task-section="' + type + '"]');
		var tile = document.querySelector('[data-task-tile="' + type + '"]');
		if (section) section.hidden = !section.querySelector('[data-task]');
		if (tile) tile.hidden = left === 0;
	}

	function undo(row, place, data) {
		api('pdc/tugas/urungkan', data).then(function (json) {
			if (!json.ok) return handleResponse(json);
			place.parent.insertBefore(row, place.next);
			shift(data.jenis, 1);
			showToast(json.message);
		});
	}

	document.addEventListener('click', function (e) {
		var btn = e.target.closest('[data-task-skip]');
		if (!btn) return;
		var row = btn.closest('[data-task]'), data = JSON.parse(btn.dataset.taskSkip);
		setBusy(btn, true);
		api('pdc/tugas/lewati', data).then(function (json) {
			setBusy(btn, false);
			if (!json.ok) return handleResponse(json);
			var place = { parent: row.parentNode, next: row.nextSibling };
			row.remove();
			shift(data.jenis, -1);
			showToast(json.message, false, { label: 'Urungkan', run: function () { undo(row, place, data); } });
		});
	});
});
