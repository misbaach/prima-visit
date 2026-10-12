/* Target bulanan: hitung perubahan, simpan massal & salin bulan lalu (views/target/index.php) */
(function () {
	var form = document.querySelector('[data-target-form]');
	var inputs = form.querySelectorAll('input[data-m]');

	function changedRows() {
		var rows = {};
		inputs.forEach(function (i) {
			if (i.value.trim() !== i.dataset.initial) rows[i.closest('[data-entity]').dataset.entity] = true;
		});
		return Object.keys(rows);
	}
	function refresh() {
		var n = 0;
		inputs.forEach(function (i) {
			var changed = i.value.trim() !== i.dataset.initial;
			i.classList.toggle('bg-brand-peach-50', changed);
			i.classList.toggle('border-brand-peach-400', changed);
			if (changed) n++;
		});
		var rows = changedRows().length;
		form.querySelector('[data-dirty-text]').textContent = n ? n + ' nilai berubah di ' + rows + ' ' + form.dataset.noun + ' — belum disimpan.' : 'Belum ada perubahan.';
		form.querySelector('[data-save]').disabled = !n;
		form.querySelector('[data-reset]').disabled = !n;
	}
	form.addEventListener('input', function (e) { if (e.target.matches('input[data-m]')) refresh(); });

	// Input Rupiah: tampilkan pemisah ribuan saat selesai mengetik (server menerima dengan/tanpa titik)
	form.addEventListener('blur', function (e) {
		if (!e.target.matches('[data-currency]')) return;
		var d = e.target.value.replace(/\D/g, '');
		e.target.value = d ? Number(d).toLocaleString('id-ID') : '';
		refresh();
	}, true);

	// Isi semua: terapkan ke baris yang sedang tampil (hasil filter/pencarian)
	form.querySelectorAll('[data-apply-all]').forEach(function (btn) {
		btn.addEventListener('click', function () {
			var m = btn.dataset.applyAll;
			var v = form.querySelector('[data-fill-all="' + m + '"]').value.trim();
			form.querySelectorAll('[data-row]:not(.hidden) input[data-m="' + m + '"]').forEach(function (i) { i.value = v; });
			refresh();
		});
	});

	form.querySelector('[data-reset]').addEventListener('click', function () {
		inputs.forEach(function (i) { i.value = i.dataset.initial; });
		refresh();
	});

	// Simpan: kirim hanya baris yang berubah (semua KPI di baris itu)
	form.addEventListener('submit', function (e) {
		e.preventDefault();
		var payload = { periode: form.periode.value, tab: form.tab.value };
		changedRows().forEach(function (id) {
			form.querySelectorAll('[data-entity="' + id + '"] input[data-m]').forEach(function (i) {
				payload['rows[' + id + '][' + i.dataset.m + ']'] = i.value.trim();
			});
		});
		var btn = form.querySelector('[data-save]');
		btn.disabled = true;
		api(form.getAttribute('action'), payload).then(function (json) {
			if (json.ok) {
				// Tandai tersimpan sebelum halaman dimuat ulang (agar peringatan "belum disimpan" tidak muncul)
				inputs.forEach(function (i) { i.dataset.initial = i.value.trim(); });
				refresh();
			} else {
				btn.disabled = false;
			}
			handleResponse(json);
		});
	});

	// Peringatan bila meninggalkan halaman dengan perubahan belum disimpan
	window.addEventListener('beforeunload', function (e) {
		if (changedRows().length) { e.preventDefault(); e.returnValue = ''; }
	});

	// Salin dari bulan lalu (setelah konfirmasi)
	var copyBtn = document.querySelector('[data-copy-prev]');
	if (copyBtn) {
		copyBtn.addEventListener('confirm:ok', function () {
			api('target/salin', { periode: form.periode.value, tab: form.tab.value }).then(function (json) { handleResponse(json); });
		});
	}
})();
