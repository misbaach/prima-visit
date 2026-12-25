/* Follow up WhatsApp Retail — revisi UI 25 Des 2026 (docs/keputusan/2026-12-25-revisi-ui-follow-up-retail.md).
 * 1. Halaman BA (views/follow_up/index.php): baris [data-fu-open] menampilkan bagian [data-fu-detail] di panel #fu-detail — menempel di
 *    kanan pada layar ≥ xl (baris pertama / #fu-ID langsung terbuka), laci modal di bawahnya. Kotak pesan: template → teks dirangkai
 *    (variabel kosong dibiarkan {seperti_ini}), teks → tautan WhatsApp; draf disimpan di sessionStorage agar tidak hilang saat HP
 *    kembali dari WhatsApp. "Tandai terkirim" (pdc-follow-up.js, data-fu-from) mengirim isi kotak.
 * 2. Template WA (template.php Admin, template_saya.php BA): "Tampilkan contoh isi", sisipkan {variabel}, pratinjau, panel Template saya.
 * Dijalankan setelah DOMContentLoaded: app.js (openModal, closeModal) dimuat di footer. */
document.addEventListener('DOMContentLoaded', function () {
	var wide = window.matchMedia('(min-width: 1280px)');
	var VARS = /\{(nama|produk|toko|tanggal_kunjungan|nama_ba)\}/g;

	function fill(text, vars) {
		return String(text || '').replace(/\{([a-z_]+)\}/g, function (m, k) { return vars[k] ? vars[k] : m; });
	}
	// ≥ xl: panel biasa di kolom kanan (bukan dialog); di bawah xl: laci / modal
	function dock(el, on) {
		el.setAttribute('role', on ? 'region' : 'dialog');
		if (on) el.removeAttribute('aria-modal'); else el.setAttribute('aria-modal', 'true');
	}

	/* ---------- 1. Panel follow up BA ---------- */
	var panel = document.getElementById('fu-detail');
	if (panel) (function () {
		var sections = Array.prototype.slice.call(panel.querySelectorAll('[data-fu-detail]'));
		var current = null;

		function show(id, openSheet) {
			var sec = sections.filter(function (s) { return s.dataset.fuItem === id; })[0];
			if (!sec) return;
			current = id;
			sections.forEach(function (s) { s.hidden = s !== sec; });
			document.querySelectorAll('[data-fu-row]').forEach(function (r) {
				var on = r.dataset.fuRow === id, b = r.querySelector('[data-fu-open-row]');
				r.toggleAttribute('data-on', on);
				if (b) b.setAttribute('aria-current', on ? 'true' : 'false');
			});
			try { history.replaceState(null, '', '#fu-' + id); } catch (e) {}
			if (openSheet && !wide.matches) openModal(panel, { reset: false, noFocus: true });
		}

		document.addEventListener('click', function (e) {
			var btn = e.target.closest('[data-fu-open]');
			if (btn) show(btn.dataset.fuOpen, true);
		});

		function sync() {
			dock(panel, wide.matches);
			if (wide.matches) {
				if (panel.classList.contains('flex')) closeModal(panel);
				var hash = /^#fu-(\d+)$/.exec(location.hash), first = sections[0];
				show(current || (hash && sections.some(function (s) { return s.dataset.fuItem === hash[1]; }) ? hash[1] : first.dataset.fuItem), false);
			}
		}
		sync();
		wide.addEventListener('change', sync);

		sections.forEach(function (sec) { if (sec.querySelector('[data-fu-send]')) composer(sec); });
	})();

	function composer(sec) {
		var box = sec.querySelector('[data-fu-send]'), id = box.dataset.fuSend;
		var tpl = box.querySelector('[data-fu-send-template]'), text = box.querySelector('[data-fu-send-text]');
		var wa = box.querySelector('[data-fu-wa]'), sent = box.querySelector('[data-fu-status="terkirim"]');
		var err = box.querySelector('[data-fu-send-error]'), phone = box.dataset.fuPhoneWa;
		var vars = JSON.parse(sec.dataset.fuVars || '{}'), key = 'fu-draft-' + id;

		function left() { return (text.value.match(VARS) || []).filter(function (v, i, a) { return a.indexOf(v) === i; }); }
		function refresh() {
			var msg = text.value.trim();
			if (msg && phone) wa.href = 'https://api.whatsapp.com/send?phone=' + phone + '&text=' + encodeURIComponent(msg);
			else wa.removeAttribute('href');
			wa.toggleAttribute('aria-disabled', !(msg && phone));
			sent.disabled = !msg;
			err.classList.add('hidden');
		}
		function save() { try { sessionStorage.setItem(key, JSON.stringify({ t: tpl.value, m: text.value })); } catch (e) {} }

		tpl.addEventListener('change', function () {
			var opt = tpl.options[tpl.selectedIndex];
			text.value = fill(opt.dataset.isi, vars);
			refresh();
			save();
		});
		text.addEventListener('input', function () { refresh(); save(); });
		wa.addEventListener('click', function (e) {
			var rest = left();
			if (!rest.length) return;
			e.preventDefault();
			err.textContent = 'Isi atau hapus dulu ' + rest.join(', ') + ' di pesan.';
			err.classList.remove('hidden');
			text.focus();
		});
		try {
			var draft = JSON.parse(sessionStorage.getItem(key) || 'null');
			if (draft) { tpl.value = draft.t; text.value = draft.m; refresh(); }
		} catch (e) {}
	}

	// "Ubah rencana" menyimpan pesan baru dari modal: draf lama tidak dipakai lagi
	var modal = document.getElementById('followup-modal');
	if (modal) modal.addEventListener('modal:open', function (e) {
		var t = e.detail && e.detail.trigger;
		try { if (t && t.dataset.fill) sessionStorage.removeItem('fu-draft-' + JSON.parse(t.dataset.fill).id); } catch (err) {}
	});

	/* ---------- 2. Template WA ---------- */
	document.querySelectorAll('[data-fu-sample-toggle]').forEach(function (cb) {
		var page = cb.closest('[data-tpl-page]');
		cb.addEventListener('change', function () { page.toggleAttribute('data-sample', cb.checked); });
	});

	document.querySelectorAll('[data-tpl-form]').forEach(function (form) {
		var isi = form.querySelector('[data-tpl-isi]'), out = form.querySelector('[data-tpl-preview]');
		var sample = JSON.parse(form.dataset.fuSampleVars || '{}');
		function preview() { out.textContent = isi.value.trim() ? fill(isi.value, sample) : 'Tulis pesan untuk melihat contohnya.'; }
		isi.addEventListener('input', preview);
		form.addEventListener('click', function (e) {
			var chip = e.target.closest('[data-tpl-var]');
			if (!chip) return;
			isi.setRangeText('{' + chip.dataset.tplVar + '}', isi.selectionStart, isi.selectionEnd, 'end');
			isi.focus();
			preview();
		});
		form.closest('[data-modal]').addEventListener('modal:open', preview);
		preview();
	});

	// Panel "Template saya" (BA): menempel di kanan pada ≥ xl, laci di bawahnya
	var mine = document.getElementById('template-mine');
	if (mine) (function () {
		var form = mine.querySelector('form'), title = mine.querySelector('[data-modal-title]');
		function load(data, label) {
			form.reset();   // id tersembunyi tidak ikut kosong oleh reset: selalu diisi dari data
			clearErrors(form);
			Object.keys(data).forEach(function (k) { if (form.elements[k]) form.elements[k].value = data[k] === null ? '' : data[k]; });
			title.textContent = label;
			form.elements.isi.dispatchEvent(new Event('input'));
		}
		document.addEventListener('click', function (e) {
			var btn = e.target.closest('[data-tpl-open]'), cancel = e.target.closest('[data-tpl-cancel]');
			if (cancel) { load({ id: '', nama: '', jenis: 'umum', isi: '' }, 'Template saya baru'); if (!wide.matches) closeModal(mine); return; }
			if (!btn) return;
			load(JSON.parse(btn.dataset.fill || '{}'), btn.dataset.title);
			if (!wide.matches) openModal(mine, { reset: false, noFocus: true });
			else mine.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
			form.elements.nama.focus();
		});
		function sync() { dock(mine, wide.matches); if (wide.matches && mine.classList.contains('flex')) closeModal(mine); }
		sync();
		wide.addEventListener('change', sync);
	})();

	// Sama dengan clearErrors di app.js (tidak diekspor)
	function clearErrors(form) {
		form.querySelectorAll('[data-field-error]').forEach(function (el) { el.remove(); });
		form.querySelectorAll('[aria-invalid="true"]').forEach(function (el) { el.removeAttribute('aria-invalid'); });
	}
});
