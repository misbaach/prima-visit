/* Jadwal: agenda per hari (HP), modal jadwal manual / rotasi, peringatan hari libur (views/jadwal/index.php) */
// Pilih hari di agenda (HP/tablet)
document.querySelectorAll('[data-agenda-day]').forEach(function (tab) {
	tab.addEventListener('click', function () {
		document.querySelectorAll('[data-agenda-day]').forEach(function (t) { t.setAttribute('aria-selected', t === tab ? 'true' : 'false'); });
		document.querySelectorAll('[data-agenda-panel]').forEach(function (p) { p.classList.toggle('hidden', p.dataset.agendaPanel !== tab.dataset.agendaDay); });
	});
});

(function () {
	var DATA     = JSON.parse(document.getElementById('jadwal-data').textContent);
	var STORES   = DATA.stores;
	// Tanggal libur per kota (kunci 0 = nasional); peringatan memakai libur nasional + kota BA terpilih
	var HOL_BY_KOTA = DATA.holidays;
	function holidaysOf(kota) { return (HOL_BY_KOTA[0] || []).concat(kota ? (HOL_BY_KOTA[kota] || []) : []); }
	var HOLIDAYS = holidaysOf(DATA.kota);

	/* Jadwal manual: toko mengikuti kota BA */
	var sForm = document.querySelector('[data-schedule-form]');
	if (sForm) {
		var baSel = sForm.querySelector('[data-ba-select]');
		var stSel = sForm.querySelector('[data-store-select]');
		function fillStores(keep) {
			var opt = baSel.options[baSel.selectedIndex];
			var kota = opt ? opt.dataset.kota : null;
			var list = STORES.filter(function (s) { return String(s.kota_id) === String(kota); });
			stSel.innerHTML = kota ? '<option value="">Pilih toko</option>' + list.map(function (s) { return '<option value="' + s.id + '">' + escapeHtml(s.nama) + '</option>'; }).join('')
			                       : '<option value="">Pilih BA terlebih dahulu</option>';
			if (keep) stSel.value = keep;
		}
		baSel.addEventListener('change', function () { fillStores(); });
		sForm.querySelector('[data-date-input]').addEventListener('change', function () {
			var opt = baSel.options[baSel.selectedIndex];
			sForm.querySelector('[data-holiday-warn]').classList.toggle('hidden', holidaysOf(opt ? opt.dataset.kota : 0).indexOf(this.value) === -1);
		});
		document.getElementById('schedule-modal').addEventListener('modal:open', function (e) {
			var fill = e.detail.fill || {};
			fillStores(fill.store_id);
			sForm.querySelector('[data-delete-schedule]').classList.toggle('hidden', !fill.id);
			sForm.querySelector('[data-schedule-info]').classList.toggle('hidden', !fill.id);
			sForm.querySelector('[data-schedule-info-text]').textContent = fill._info || '';
			sForm.querySelector('[data-delete-schedule]').dataset.confirmUrl = fill.id ? 'jadwal/batal/' + fill.id : '';
			sForm.querySelector('[data-holiday-warn]').classList.add('hidden');
		});
	}

	/* Rotasi: pratinjau jumlah jadwal */
	var rForm = document.querySelector('[data-rotasi-form]');
	if (rForm) {
		function preview() {
			var from = new Date(rForm.dari.value), to = new Date(rForm.sampai.value);
			var bas = rForm.querySelectorAll('[data-rot-ba]:checked').length;
			var days = 0, skipped = 0;
			if (!isNaN(from) && !isNaN(to) && to >= from) {
				for (var d = new Date(from); d <= to; d.setDate(d.getDate() + 1)) {
					var iso = d.toISOString().slice(0, 10);
					if (rForm.lewati_libur.checked && HOLIDAYS.indexOf(iso) !== -1) skipped++; else days++;
				}
			}
			rForm.querySelector('[data-rotasi-preview]').innerHTML = (to < from)
				? '<span class="text-red-600">Tanggal akhir harus setelah tanggal awal.</span>'
				: 'Akan dibuat sekitar <b class="text-ink-900">' + (days * bas) + ' jadwal</b> untuk ' + bas + ' BA selama ' + days + ' hari' + (skipped ? ' (' + skipped + ' hari libur dilewati)' : '') + '.';
		}
		rForm.addEventListener('change', preview);
		rForm.querySelector('[data-check-all]').addEventListener('change', function () {
			var on = this.checked;
			rForm.querySelectorAll('[data-rot-ba]').forEach(function (c) { c.checked = on; });
			preview();
		});
		document.getElementById('rotasi-modal').addEventListener('modal:open', function () { setTimeout(preview, 0); });
		// openModal() ada di app.js yang dimuat setelah skrip halaman ini
		if (DATA.openRotasi) document.addEventListener('DOMContentLoaded', function () { openModal('#rotasi-modal', { reset: false }); });
	}

})();
