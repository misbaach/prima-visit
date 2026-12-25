/* Target & KPI (revisi UI 26 Des 2026): tab KPI di HP (views/target/index.php) dan halaman Atur target (views/target/atur.php).
   Salin dari bulan lalu memakai data-confirm-url bawaan app.js. */
(function () {
	// Tab berbentuk pil: klik / panah kiri-kanan memilih tab, onSelect(kode KPI)
	function tabs(buttons, onSelect) {
		function select(btn, focus) {
			buttons.forEach(function (b) {
				var on = b === btn;
				b.setAttribute('aria-selected', on ? 'true' : 'false');
				b.tabIndex = on ? 0 : -1;
			});
			if (focus) btn.focus();
			onSelect(btn.dataset.kpiTab || btn.dataset.kpiEditTab);
		}
		buttons.forEach(function (btn, i) {
			btn.addEventListener('click', function () { select(btn, false); });
			btn.addEventListener('keydown', function (e) {
				var step = { ArrowRight: 1, ArrowLeft: -1 }[e.key];
				if (!step) return;
				e.preventDefault();
				select(buttons[(i + step + buttons.length) % buttons.length], true);
			});
		});
	}

	// Halaman capaian / realisasi: satu KPI tampil sekaligus di bawah lg
	var viewTabs = Array.prototype.slice.call(document.querySelectorAll('[data-kpi-tabs] [data-kpi-tab]'));
	if (viewTabs.length) {
		tabs(viewTabs, function (m) {
			document.querySelectorAll('[data-kpi-panel]').forEach(function (p) { p.classList.toggle('max-lg:hidden', p.dataset.kpiPanel !== m); });
		});
	}

	var form = document.querySelector('[data-target-form]');
	if (!form) return;

	var inputs = Array.prototype.slice.call(form.querySelectorAll('#target-table input[data-m]'));
	var uses = Array.prototype.slice.call(form.querySelectorAll('[data-kpi-use]'));
	var editTabs = Array.prototype.slice.call(form.querySelectorAll('[data-kpi-edit-tab]'));
	var off = form.querySelector('[data-kpi-off]');
	var tab = form.dataset.kpiCurrent, saving = false;

	function used(m) { return uses.some(function (c) { return c.value === m && c.checked; }); }
	function setUsed(m, on) { uses.forEach(function (c) { if (c.value === m) c.checked = on; }); render(); }
	function norm(input, v) { return input.hasAttribute('data-currency') ? v.replace(/\D/g, '') : v.trim(); }
	// Nilai yang akan disimpan: KPI tidak dipakai = kosong untuk semua BA
	function value(input) { return used(input.dataset.m) ? input.value.trim() : ''; }
	function changed(input) { return norm(input, value(input)) !== norm(input, input.dataset.initial); }
	function label(m) { var b = form.querySelector('[data-kpi-edit-tab="' + m + '"]'); return b ? b.textContent.replace('✓', '').trim() : m; }

	function render() {
		form.querySelectorAll('[data-kpi-col]').forEach(function (c) {
			c.classList.toggle('hidden', !used(c.dataset.kpiCol));
			c.classList.toggle('max-lg:hidden', c.dataset.kpiCol !== tab);
		});
		editTabs.forEach(function (b) {
			var on = used(b.dataset.kpiEditTab);
			b.toggleAttribute('data-used', on);
			b.querySelector('[data-used-mark]').classList.toggle('hidden', !on);
		});
		off.classList.toggle('hidden', used(tab));
		off.querySelector('[data-kpi-off-name]').textContent = label(tab);
		var matrix = form.querySelector('[data-matrix]');
		matrix.classList.toggle('max-lg:hidden', !used(tab));
		matrix.toggleAttribute('data-many', uses.filter(function (c) { return c.checked; }).length > 2);   // > 2 KPI: tombol ringkas "Isi"
		form.querySelector('[data-tab-label]').textContent = label(tab);
		refresh();
	}

	function refresh() {
		var n = 0;
		inputs.forEach(function (i) {
			var c = changed(i);
			i.classList.toggle('bg-accent-soft', c);
			i.classList.toggle('border-accent', c);
			i.classList.toggle('bg-white', !c);
			i.classList.toggle('border-line-300', !c);
			if (c) n++;
		});
		form.querySelector('[data-dirty-text]').textContent = n ? n + ' target diubah' : 'Belum ada perubahan';
		form.querySelector('[data-save]').disabled = !n || saving;
		return n;
	}

	function money(input) {
		var d = input.value.replace(/\D/g, '');
		input.value = d ? Number(d).toLocaleString('id-ID') : '';
	}

	tabs(editTabs, function (m) { tab = m; form.dataset.kpiCurrent = m; render(); });
	uses.forEach(function (c) { c.addEventListener('change', render); });
	off.querySelector('[data-kpi-on]').addEventListener('click', function () { setUsed(tab, true); });
	form.querySelectorAll('[data-kpi-drop]').forEach(function (b) {
		b.addEventListener('click', function () { setUsed(b.dataset.kpiDrop, false); });
	});

	form.addEventListener('input', function (e) { if (e.target.matches('input[data-m]')) refresh(); });
	// Rupiah: pemisah ribuan saat selesai mengetik (server menerima dengan/tanpa titik)
	form.addEventListener('blur', function (e) { if (e.target.matches('[data-currency]')) { money(e.target); refresh(); } }, true);

	// Samakan untuk semua BA
	form.querySelectorAll('[data-apply-all]').forEach(function (btn) {
		btn.addEventListener('click', function () {
			var m = btn.dataset.applyAll, src = form.querySelector('[data-fill-all="' + m + '"]');
			if (src.hasAttribute('data-currency')) money(src);
			inputs.forEach(function (i) { if (i.dataset.m === m) i.value = src.value.trim(); });
			refresh();
		});
	});

	// Simpan: kirim BA yang berubah, keempat KPI-nya (KPI tidak dipakai = kosong)
	form.addEventListener('submit', function (e) {
		e.preventDefault();
		var payload = { periode: form.periode.value, kota: form.kota.value }, ids = {};
		inputs.forEach(function (i) { if (changed(i)) ids[i.closest('[data-entity]').dataset.entity] = true; });
		inputs.forEach(function (i) {
			var id = i.closest('[data-entity]').dataset.entity;
			if (ids[id]) payload['rows[' + id + '][' + i.dataset.m + ']'] = value(i);
		});
		var btn = form.querySelector('[data-save]');
		saving = true;
		setBusy(btn, true);
		api(form.getAttribute('action'), payload).then(function (json) {
			if (!json.ok) { saving = false; setBusy(btn, false); refresh(); }
			handleResponse(json);
		});
	});

	window.addEventListener('beforeunload', function (e) {
		if (!saving && refresh()) { e.preventDefault(); e.returnValue = ''; }
	});

	render();
})();
