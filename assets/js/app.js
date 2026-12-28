/*
 * Prima Field — perilaku umum semua halaman: tombol sibuk, toast, api() (POST + CSRF), laci menu, tabel kartu,
 * filter ringkas, dropdown, notifikasi, modal, konfirmasi, form AJAX, combobox, tab, dan kanvas tanda tangan.
 * Dimuat di layouts/footer.php, setelah skrip halaman (assets/js/<halaman>.js).
 */
(function () {
	'use strict';

	function $(sel, root) { return (root || document).querySelector(sel); }
	function $$(sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); }
	function meta(name) { var m = $('meta[name="' + name + '"]'); return m ? m.content : ''; }

	window.escapeHtml = function (s) { var d = document.createElement('div'); d.textContent = s == null ? '' : s; return d.innerHTML; };

	var SPINNER = '<svg class="h-4 w-4 shrink-0 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true" data-spinner><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".25" stroke-width="3"/><path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>';
	window.setBusy = function (btn, busy) {
		if (!btn) return;
		btn.disabled = !!busy;
		btn.setAttribute('aria-busy', busy ? 'true' : 'false');
		var s = btn.querySelector('[data-spinner]');
		if (busy && !s) btn.insertAdjacentHTML('afterbegin', SPINNER);
		if (!busy && s) s.remove();
	};

	// action (opsional): {label, run} — tombol di dalam toast, mis. "Urungkan" (Tugas Hari Ini PDC); toast bertahan lebih lama
	window.showToast = function (message, isError, action) {
		var body = $('[data-toast-body]');
		function hide() { body.classList.add('hidden'); body.classList.remove('flex'); }
		body.textContent = message;
		if (action) {
			var b = document.createElement('button');
			b.type = 'button';
			b.className = 'pointer-events-auto -my-2 ml-4 min-h-11 font-semibold underline underline-offset-2';
			b.textContent = action.label;
			b.addEventListener('click', function () { clearTimeout(window.__toastTimer); hide(); action.run(); });
			body.appendChild(b);
		}
		body.classList.toggle('bg-red-700', !!isError);
		body.classList.toggle('bg-ink-900', !isError);
		body.classList.remove('hidden');
		body.classList.add('flex');
		clearTimeout(window.__toastTimer);
		window.__toastTimer = setTimeout(hide, isError ? 5000 : (action ? 8000 : 3200));
	};
	var flash = document.getElementById('flash-data');
	if (flash) showToast(JSON.parse(flash.textContent));

	/* ---------- Toast setelah reload (dipakai respons {reload:true}) ---------- */
	try {
		var pendingToast = sessionStorage.getItem('pd_toast');
		if (pendingToast) { sessionStorage.removeItem('pd_toast'); showToast(pendingToast); }
	} catch (e) {}

	/* ---------- API: POST ke controller (CSRF + JSON) ---------- */
	// api('logbook/simpan', {no_hp: '0812…'}) atau api(url, formElement). Resolve: JSON {ok, message, ...}
	window.api = function (url, data) {
		var fd = data instanceof HTMLFormElement ? new FormData(data) : new FormData();
		if (data && !(data instanceof HTMLFormElement)) {
			Object.keys(data).forEach(function (k) {
				var v = data[k];
				if (Array.isArray(v)) v.forEach(function (x) { fd.append(k + '[]', x); });
				else if (v !== null && v !== undefined) fd.append(k, v);
			});
		}
		fd.set(meta('csrf-name'), meta('csrf-hash'));
		var full = /^https?:/.test(url) ? url : meta('base-url') + '/' + url.replace(/^\//, '');
		return fetch(full, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
			.then(function (res) {
				return res.json().catch(function () {
					return { ok: false, message: res.status === 419 ? 'Sesi keamanan kedaluwarsa. Muat ulang halaman lalu coba lagi.' : 'Terjadi kesalahan pada server (' + res.status + ').' };
				}).then(function (json) {
					if (res.status === 401) { setTimeout(function () { location.href = meta('base-url') + '/login'; }, 1200); }
					return json;
				});
			})
			.catch(function () { return { ok: false, message: 'Tidak dapat terhubung ke server. Periksa koneksi internet.' }; });
	};

	/** Tindak lanjut standar atas respons JSON */
	window.handleResponse = function (json, opts) {
		opts = opts || {};
		if (!json.ok) { showToast(json.message || 'Gagal memproses permintaan.', true); return false; }
		if (json.notice) { showNotice(json.notice.title, json.notice.html); }
		if (json.redirect) { try { sessionStorage.setItem('pd_toast', json.message); } catch (e) {} location.href = json.redirect; return true; }
		if (json.reload || opts.reload) {
			if (!json.notice) { try { sessionStorage.setItem('pd_toast', json.message); } catch (e) {} location.reload(); }
			else { $('#notice-modal').addEventListener('click', function once(e) { if (e.target.closest('[data-modal-close]') || e.target.matches('[data-modal]')) { location.reload(); } }); }
			return true;
		}
		if (json.message && !json.notice) showToast(json.message);
		return true;
	};

	window.showNotice = function (title, html) {
		var m = $('#notice-modal');
		$('[data-notice-title]', m).textContent = title;
		$('[data-notice-body]', m).innerHTML = html;
		openModal(m, { noFocus: true, reset: false });
	};

	/* ---------- Laci menu (HP/tablet; di desktop sidebar selalu terlihat) ---------- */
	var sidebar = $('#sidebar'), overlay = $('#sidebar-overlay'), lastOpener = null;
	function drawerMode() { return !window.matchMedia('(min-width: 1280px)').matches; }
	// Lapisan gelap memudar masuk/keluar (26 Des 2026); hidden dipasang lagi setelah memudar agar tidak menghalangi klik
	var overlayTimer = null;
	function showOverlay(on) {
		clearTimeout(overlayTimer);
		if (on) { overlay.classList.remove('hidden'); requestAnimationFrame(function () { overlay.classList.remove('opacity-0'); }); return; }
		overlay.classList.add('opacity-0');
		overlayTimer = setTimeout(function () { overlay.classList.add('hidden'); }, 300);
	}
	function setExpanded(v) { $$('[data-sidebar-open]').forEach(function (b) { b.setAttribute('aria-expanded', v ? 'true' : 'false'); }); }
	function openSidebar(e) {
		lastOpener = e && e.currentTarget || null;
		sidebar.classList.remove('-translate-x-full'); showOverlay(true);
		document.body.classList.add('overflow-hidden');
		setExpanded(true);
		var cur = $('[aria-current="page"]', sidebar) || $('a, button', sidebar);
		if (cur) setTimeout(function () { cur.focus(); }, 50);
	}
	function closeSidebar() {
		if (!drawerMode() || sidebar.classList.contains('-translate-x-full')) return;
		sidebar.classList.add('-translate-x-full'); showOverlay(false);
		if (!$('[data-modal].flex')) document.body.classList.remove('overflow-hidden');
		setExpanded(false);
		if (lastOpener) lastOpener.focus();
	}
	$$('[data-sidebar-open]').forEach(function (el) { el.addEventListener('click', openSidebar); });
	$$('[data-sidebar-close]').forEach(function (el) { el.addEventListener('click', closeSidebar); });
	document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeSidebar(); });

	/* ---------- Tabel → kartu di HP/tablet: label tiap nilai dari judul kolom (lihat app.css, table[data-cards]) ---------- */
	function cardLabels(table) {
		var heads = $$('thead th', table).map(function (th) {
			return { label: th.hasAttribute('data-card-label') ? th.getAttribute('data-card-label') : [].map.call(th.childNodes, function (n) { return n.nodeName === 'BR' ? ' ' : n.textContent; }).join('').replace(/\s+/g, ' ').trim(), card: th.getAttribute('data-card') || '' };
		});
		$$('tbody > tr', table).forEach(function (tr) {
			[].forEach.call(tr.children, function (td, i) {
				var h = heads[i];
				if (!h || td.hasAttribute('colspan')) return;
				if (!td.hasAttribute('data-label')) td.setAttribute('data-label', h.card && h.card !== 'more' ? '' : h.label);
				if (h.card && !td.hasAttribute('data-card')) td.setAttribute('data-card', h.card);
			});
			cardToggle(tr);
		});
	}
	window.cardLabels = cardLabels;

	/* Kartu: kolom sekunder (<th data-card="more">) terlipat di HP/tablet — tombol "Info lainnya" per kartu, sebaris dengan
	   tombol aksi bila ada (td[data-card="actions"]), jika tidak di sel sendiri (td[data-card="toggle"]). Gaya: app.css */
	function cardToggle(tr) {
		var more = $$(':scope > td[data-card="more"]', tr).length;
		if (!more || $('[data-card-toggle]', tr)) return;
		var host = $(':scope > td[data-card="actions"]', tr), btn = document.createElement('button');
		var label = function (open) { btn.textContent = open ? 'Sembunyikan' : 'Info lainnya (' + more + ')'; };
		btn.type = 'button';
		btn.setAttribute('data-card-toggle', '');
		btn.setAttribute('aria-expanded', 'false');
		label(false);
		if (!host) {
			host = tr.appendChild(document.createElement('td'));
			host.setAttribute('data-card', 'toggle');
		}
		host.insertBefore(btn, host.firstChild);
		btn.addEventListener('click', function () {
			var open = !tr.hasAttribute('data-card-open');
			tr.toggleAttribute('data-card-open', open);
			btn.setAttribute('aria-expanded', open ? 'true' : 'false');
			label(open);
		});
	}

	/* Desktop: wadah tabel kartu yang lebih lebar dari layar → kolom pertama menempel & tepi memudar (app.css) */
	function tableEdges(wrap) {
		var max = wrap.scrollWidth - wrap.clientWidth;
		wrap.toggleAttribute('data-overflow', max > 1);
		wrap.toggleAttribute('data-more-left', max > 1 && wrap.scrollLeft > 1);
		wrap.toggleAttribute('data-more-right', max > 1 && wrap.scrollLeft < max - 1);
	}

	/* ---------- Filter ringkas di HP: hanya [data-filter-main] + tombol, sisanya dibuka lewat "Filter" ---------- */
	// Tombol dirender server (filter_toggle()) & filter tambahan terlipat lewat CSS sejak halaman tampil — tanpa lompatan
	$$('form[data-filter-form]').forEach(function (form) {
		var btn = $('[data-filter-toggle]', form);
		if (!btn) return;
		var extra = [].filter.call(form.children, function (el) { return !el.hasAttribute('data-filter-main') && !el.hasAttribute('data-filter-actions'); });
		// Filter aktif = pilihan selain "Semua" (select bernilai) — tetap terlihat walau terlipat
		var active = extra.filter(function (el) { var f = el.matches('select, input') ? el : $('select, input', el); return f && f.tagName === 'SELECT' && f.value; }).length;
		if (active) btn.insertAdjacentHTML('beforeend', ' <span class="rounded-full bg-accent px-1.5 text-xs leading-5 text-white tabular">' + active + '</span><span class="sr-only"> filter aktif</span>');
		// Terlipat sejak awal lewat CSS (app.css); di sini hanya buka/tutup
		btn.addEventListener('click', function () {
			var open = btn.getAttribute('aria-expanded') !== 'true';
			form.toggleAttribute('data-filter-open', open);
			btn.setAttribute('aria-expanded', open ? 'true' : 'false');
		});
	});
	$$('table[data-cards]').forEach(function (t) {
		cardLabels(t);
		if (t.tBodies[0]) new MutationObserver(function () { cardLabels(t); }).observe(t.tBodies[0], { childList: true });
		var wrap = t.parentElement;
		if (!wrap || !window.ResizeObserver) return;
		wrap.addEventListener('scroll', function () { tableEdges(wrap); }, { passive: true });
		var ro = new ResizeObserver(function () { tableEdges(wrap); });
		ro.observe(t);
		ro.observe(wrap);
	});

	document.addEventListener('click', function (e) {
		var toggle = e.target.closest('[data-dropdown-toggle]');
		$$('[data-dropdown]').forEach(function (dd) {
			if (toggle && dd === $(toggle.dataset.dropdownToggle)) dd.classList.toggle('hidden');
			else if (!dd.contains(e.target)) dd.classList.add('hidden');
		});
		$$('details[data-pop][open]').forEach(function (d) { if (!d.contains(e.target)) d.open = false; });
	});

	// Saringan bertingkap (details[data-pop]): satu terbuka; panel layar lebar yang melewati tepi kanan dirapatkan ke kanan tombol
	document.addEventListener('toggle', function (e) {
		var d = e.target;
		if (!d.matches || !d.matches('details[data-pop]') || !d.open) return;
		$$('details[data-pop][open]').forEach(function (o) { if (o !== d) o.open = false; });
		var panel = d.lastElementChild;
		panel.classList.replace('sm:right-0', 'sm:left-0');
		if (panel.getBoundingClientRect().right > document.documentElement.clientWidth - 8) panel.classList.replace('sm:left-0', 'sm:right-0');
	}, true);

	/* ---------- Notifikasi: tiap item dibuka lewat notifikasi/buka (tandai dibaca di server); tombol "Tandai semua dibaca" ---------- */
	(function () {
		var menu = $('#notif-menu');
		var btn = menu && $('[data-notif-read-all]', menu);
		if (!btn) return;
		var markRead = function (a) {
			a.dataset.notifItem = 'read';
			a.classList.remove('bg-brand-pink-50');
			var dot = $('[data-notif-dot]', a);
			if (dot) dot.remove();
			var ic = a.querySelector('svg');
			if (ic) ic.setAttribute('class', 'mt-0.5 h-5 w-5 shrink-0 text-ink-500');
		};
		btn.addEventListener('click', function () {
			btn.disabled = true;
			api('notifikasi/baca', {}).then(function (json) {
				if (!json.ok) { btn.disabled = false; return; }
				var badge = $('[data-notif-badge]');
				if (badge) badge.remove();
				$('[data-notif-toggle]').setAttribute('aria-label', 'Notifikasi');
				$('[data-notif-status]', menu).textContent = 'Semua sudah dibaca';
				$$('[data-notif-item="unread"]', menu).forEach(markRead);
				var first = $('[data-notif-item]', menu);
				btn.remove();
				if (first) first.focus();
			}).catch(function () { btn.disabled = false; });
		});
	})();

	// <button data-modal-open="#id" data-title="Ubah Kota" data-fill='{"nama_kota":"Jakarta"}'>
	window.openModal = function (modal, opts) {
		opts = opts || {};
		if (typeof modal === 'string') modal = $(modal);
		if (!modal) return;
		var form = $('form', modal);
		if (form && opts.reset !== false) {
			form.reset();
			$$('input[type=hidden]', form).forEach(function (h) { if (h.name !== meta('csrf-name') && !h.hasAttribute('data-keep')) h.value = ''; });
			clearErrors(form);
		}
		if (form && opts.fill) {
			Object.keys(opts.fill).forEach(function (key) {
				$$('[name="' + key + '"]', form).forEach(function (el) {
					var val = opts.fill[key];
					if (el.type === 'checkbox') el.checked = Array.isArray(val) ? val.map(String).indexOf(el.value) !== -1 : !!val;   // kotak centang ganda: name="x[]" + array
					else if (el.type === 'radio') el.checked = (String(el.value) === String(val));
					else el.value = (val === null || val === undefined) ? '' : val;
				});
			});
		}
		if (opts.title) $$('[data-modal-title]', modal).forEach(function (el) { el.textContent = opts.title; });
		if (opts.submit) $$('[data-modal-submit]', modal).forEach(function (el) { el.textContent = opts.submit; });

		modal.classList.remove('hidden');
		modal.classList.add('flex');
		document.body.classList.add('overflow-hidden');
		requestAnimationFrame(function () {
			var panel = $('[data-drawer-panel]', modal);
			if (panel) panel.classList.remove('translate-x-full');
			var first = $('input:not([type=hidden]):not([readonly]), select, textarea', modal);
			if (first && !opts.noFocus) first.focus();
		});
		modal.dispatchEvent(new CustomEvent('modal:open', { detail: opts }));
	};

	window.closeModal = function (modal) {
		if (typeof modal === 'string') modal = $(modal);
		if (!modal) return;
		var panel = $('[data-drawer-panel]', modal);
		if (panel) panel.classList.add('translate-x-full');
		setTimeout(function () {
			modal.classList.add('hidden');
			modal.classList.remove('flex');
			if (!$('[data-modal].flex')) document.body.classList.remove('overflow-hidden');
		}, panel ? 180 : 0);
	};

	document.addEventListener('click', function (e) {
		var opener = e.target.closest('[data-modal-open]');
		if (opener) {
			e.preventDefault();
			var fill = null;
			if (opener.dataset.fill) { try { fill = JSON.parse(opener.dataset.fill); } catch (err) {} }
			openModal(opener.dataset.modalOpen, { fill: fill, title: opener.dataset.title, submit: opener.dataset.submitLabel, trigger: opener });
			return;
		}
		var closer = e.target.closest('[data-modal-close]');
		if (closer) { closeModal(closer.closest('[data-modal]')); return; }
		if (e.target.matches('[data-modal]')) closeModal(e.target);
	});

	document.addEventListener('keydown', function (e) {
		if (e.key !== 'Escape') return;
		var open = $$('[data-modal].flex');
		if (open.length) closeModal(open[open.length - 1]);
		$$('[data-dropdown]').forEach(function (dd) { dd.classList.add('hidden'); });
		closeSidebar();
	});

	// <button data-confirm="Hapus toko ini?" data-confirm-title="Hapus toko" data-confirm-url="master/hapus/toko/3" data-confirm-remove="tr">
	// data-confirm-data='{"x":1}' (opsional) ikut dikirim ke data-confirm-url
	var pendingConfirm = null;
	document.addEventListener('click', function (e) {
		var btn = e.target.closest('[data-confirm]');
		if (!btn) return;
		e.preventDefault();
		openConfirm(btn);
	});
	function openConfirm(btn) {
		pendingConfirm = btn;
		var m = $('#confirm-modal');
		$('[data-confirm-title]', m).textContent = btn.dataset.confirmTitle || 'Yakin?';
		$('[data-confirm-text]', m).textContent = btn.dataset.confirm;
		var accept = $('[data-confirm-accept]', m), tone = btn.dataset.confirmTone === 'primary' ? 'primary' : 'danger';
		accept.textContent = btn.dataset.confirmOk || 'Ya, lanjutkan';
		accept.className = accept.dataset[tone === 'primary' ? 'classPrimary' : 'classDanger'];
		$$('[data-confirm-icon]', m).forEach(function (el) { el.classList.toggle('hidden', el.dataset.confirmIcon !== tone); });
		setBusy(accept, false);
		openModal(m, { noFocus: true });
		accept.focus();
	}
	/**
	 * Konfirmasi dari kode: confirmAction({title, text, ok, tone: 'danger'|'primary', onConfirm: fn → Promise})
	 * Memakai dialog yang sama dengan tombol data-confirm.
	 */
	window.confirmAction = function (o) {
		var el = document.createElement('button');
		el.dataset.confirm = o.text || '';
		el.dataset.confirmTitle = o.title || 'Yakin?';
		el.dataset.confirmOk = o.ok || 'Ya, lanjutkan';
		if (o.tone) el.dataset.confirmTone = o.tone;
		el.__onConfirm = o.onConfirm;
		openConfirm(el);
	};
	$('[data-confirm-accept]').addEventListener('click', function () {
		var btn = pendingConfirm, accept = this;
		if (!btn) return;
		function done(json) {
			closeModal('#confirm-modal');
			pendingConfirm = null;
			if (btn.dataset.confirmRemove && json.ok && !json.reload) {
				var row = btn.closest(btn.dataset.confirmRemove);
				if (row) { row.style.transition = 'opacity .2s'; row.style.opacity = '0'; setTimeout(function () { row.remove(); refreshTables(); }, 200); }
			}
			if (json.ok) btn.dispatchEvent(new CustomEvent('confirm:ok', { bubbles: true, detail: json }));
		}
		if (btn.__onConfirm) {
			setBusy(accept, true);
			Promise.resolve(btn.__onConfirm()).then(function () { setBusy(accept, false); closeModal('#confirm-modal'); pendingConfirm = null; });
		} else if (btn.dataset.confirmUrl) {
			setBusy(accept, true);
			api(btn.dataset.confirmUrl, btn.dataset.confirmData ? JSON.parse(btn.dataset.confirmData) : {}).then(function (json) { setBusy(accept, false); handleResponse(json); done(json); });
		} else {
			done({ ok: true });
		}
	});

	// <form action="…" data-ajax-form> — kirim ke controller, tampilkan error per field, lalu tutup modal / muat ulang.
	function clearErrors(form) {
		$$('[data-field-error]', form).forEach(function (el) { el.remove(); });
		$$('[aria-invalid="true"]', form).forEach(function (el) {
			el.removeAttribute('aria-invalid');
			var ids = (el.getAttribute('aria-describedby') || '').split(' ').filter(function (id) { return id.indexOf('err-') !== 0; });
			if (ids.length) el.setAttribute('aria-describedby', ids.join(' ')); else el.removeAttribute('aria-describedby');
		});
	}
	window.showFieldErrors = function (form, errors) {
		clearErrors(form);
		var first = null;
		Object.keys(errors || {}).forEach(function (name) {
			var input = $('[name="' + name + '"]', form) || $('[name="' + name + '[]"]', form);
			var p = document.createElement('p');
			p.className = 'mt-1 flex items-start gap-1 text-xs font-medium text-red-700';
			p.setAttribute('data-field-error', '');
			p.id = 'err-' + name.replace(/[^a-z0-9_-]/gi, '_');
			p.textContent = errors[name];
			if (input) {
				input.setAttribute('aria-invalid', 'true');
				input.setAttribute('aria-describedby', ((input.getAttribute('aria-describedby') || '') + ' ' + p.id).trim());
				var wrap = input.closest('[data-field]') || input.parentNode;
				wrap.appendChild(p);
				first = first || input;
			} else {
				form.prepend(p);
			}
		});
		if (first) first.focus();
	};

	document.addEventListener('submit', function (e) {
		var form = e.target;
		if (!form.matches('[data-ajax-form]')) return;
		e.preventDefault();
		if (!form.checkValidity()) { form.reportValidity(); return; }
		var ev = new CustomEvent('ajax:before', { cancelable: true, detail: { form: form } });
		if (!form.dispatchEvent(ev)) return;

		var btns = $$('[type=submit]', form);
		var main = (e.submitter && form.contains(e.submitter)) ? e.submitter : btns[0];
		btns.forEach(function (b) { b.disabled = true; });
		setBusy(main, true);
		form.setAttribute('aria-busy', 'true');
		api(form.getAttribute('action'), form).then(function (json) {
			btns.forEach(function (b) { b.disabled = false; });
			setBusy(main, false);
			form.removeAttribute('aria-busy');
			if (!json.ok && json.errors && Object.keys(json.errors).length) {
				showFieldErrors(form, json.errors);
				showToast(json.message, true);
				return;
			}
			form.dispatchEvent(new CustomEvent('ajax:done', { detail: json }));
			if (json.ok) {
				var modal = form.closest('[data-modal]');
				if (modal && !json.notice) closeModal(modal);
				if (form.dataset.reset !== 'false') form.reset();
			}
			handleResponse(json, { reload: form.dataset.reload !== 'false' });
		});
	});

	// <select id="x" name="x" data-combobox data-placeholder="Cari…" data-empty="Pilih … dulu"> — select asli tetap menyimpan nilai
	// (dikirim ke server); input teks role="combobox" + listbox menggantikan tampilannya. Opsi boleh diganti lewat JS:
	// panggil select._cb.refresh() setelah mengubah <option> / disabled. Nilai berubah → event "change" pada select.
	window.enhanceCombobox = function (select) {
		if (select._cb) return select._cb;
		var id = select.id || ('cb' + Math.random().toString(36).slice(2, 8));
		select.id = id;
		var wrap = document.createElement('div');
		wrap.className = 'relative';
		wrap.innerHTML = '<input type="text" role="combobox" aria-autocomplete="list" aria-expanded="false" autocomplete="off" spellcheck="false" class="' + select.className + ' pr-9">' +
			'<span class="pointer-events-none absolute inset-y-0 right-2.5 flex items-center text-ink-500" aria-hidden="true"><svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.06l3.71-3.83a.75.75 0 111.08 1.04l-4.25 4.39a.75.75 0 01-1.08 0L5.21 8.27a.75.75 0 01.02-1.06z" clip-rule="evenodd"/></svg></span>' +
			'<ul role="listbox" class="absolute z-30 mt-1 hidden max-h-64 w-full overflow-auto rounded-md border border-line-300 bg-white py-1 text-sm shadow-lg"></ul>';
		select.parentNode.insertBefore(wrap, select);
		select.classList.add('hidden');
		select.setAttribute('tabindex', '-1');
		select.setAttribute('aria-hidden', 'true');
		var input = wrap.querySelector('input'), list = wrap.querySelector('ul');
		input.id = id + '-cb';
		list.id = id + '-list';
		input.setAttribute('aria-controls', list.id);
		document.querySelectorAll('label[for="' + id + '"]').forEach(function (l) { l.htmlFor = input.id; });
		var opts = [], shown = [], active = -1;

		function norm(s) { return String(s).toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); }
		function current() { var o = select.options[select.selectedIndex]; return o && o.value ? o.text : ''; }
		function refresh() {
			opts = [].filter.call(select.options, function (o) { return o.value !== ''; }).map(function (o) { return { value: o.value, text: o.text, key: norm(o.text) }; });
			input.disabled = select.disabled;
			input.placeholder = select.disabled ? (select.dataset.empty || '') : (select.dataset.placeholder || 'Cari…');
			input.value = current();
			close();
		}
		function render(q) {
			var words = norm(q).split(/\s+/).filter(Boolean);
			shown = opts.filter(function (o) { return words.every(function (w) { return o.key.indexOf(w) !== -1; }); });
			list.innerHTML = shown.length ? shown.map(function (o, i) {
				return '<li role="option" id="' + id + '-o' + i + '" data-i="' + i + '" aria-selected="' + (o.value === select.value) + '" class="cursor-pointer px-3 py-2 text-ink-900 hover:bg-brand-pink-50 aria-selected:font-semibold">' + escapeHtml(o.text) + '</li>';
			}).join('') : '<li class="px-3 py-2 text-ink-600" role="option" aria-disabled="true" aria-selected="false">Tidak ditemukan</li>';   // listbox wajib berisi option (aria-required-children)
			var sel = shown.findIndex(function (o) { return o.value === select.value; });
			move(sel >= 0 ? sel : (shown.length ? 0 : -1));
		}
		function move(i) {
			var items = list.querySelectorAll('[role=option]');
			if (items[active]) items[active].classList.remove('bg-brand-pink-50');
			active = i;
			if (items[i]) {
				items[i].classList.add('bg-brand-pink-50');
				input.setAttribute('aria-activedescendant', items[i].id);
				items[i].scrollIntoView({ block: 'nearest' });
			} else input.removeAttribute('aria-activedescendant');
		}
		function open(q) { if (input.disabled) return; render(q); list.classList.remove('hidden'); input.setAttribute('aria-expanded', 'true'); }
		function close() { list.classList.add('hidden'); input.setAttribute('aria-expanded', 'false'); input.removeAttribute('aria-activedescendant'); active = -1; }
		function choose(i) {
			var o = shown[i];
			if (!o) return;
			var changed = select.value !== o.value;
			select.value = o.value;
			input.value = o.text;
			close();
			if (changed) select.dispatchEvent(new Event('change', { bubbles: true }));
		}
		input.addEventListener('focus', function () { input.select(); open(''); });
		input.addEventListener('input', function () { open(input.value); });
		input.addEventListener('keydown', function (e) {
			var isOpen = !list.classList.contains('hidden');
			if (e.key === 'ArrowDown') { e.preventDefault(); if (!isOpen) open(''); else move(Math.min(shown.length - 1, active + 1)); }
			else if (e.key === 'ArrowUp') { e.preventDefault(); if (isOpen) move(Math.max(0, active - 1)); }
			else if (e.key === 'Enter') { if (isOpen && active >= 0) { e.preventDefault(); choose(active); } }
			else if (e.key === 'Escape') { if (isOpen) { e.preventDefault(); e.stopPropagation(); input.value = current(); close(); } }
			else if (e.key === 'Tab' && isOpen && active >= 0 && input.value !== current() && shown.length === 1) { choose(0); }
		});
		input.addEventListener('blur', function () { setTimeout(function () { input.value = current(); close(); }, 120); });
		list.addEventListener('mousedown', function (e) { e.preventDefault(); var li = e.target.closest('[role=option]'); if (li) choose(+li.dataset.i); });
		select.addEventListener('change', function () { if (input.value !== current()) input.value = current(); });

		select._cb = { refresh: refresh, input: input };
		refresh();
		return select._cb;
	};
	document.querySelectorAll('select[data-combobox]').forEach(enhanceCombobox);

	// <input data-table-search="#tbl">, <select data-table-filter="#tbl" data-filter-key="status">, baris: <tr data-row data-f-status="Aktif">
	// Baris dengan beberapa nilai (mis. BA dua kota): data-f-kota="Jombang|Nganjuk" — cocok bila salah satunya sama
	function refreshTables() {
		var tables = {};
		$$('[data-table-search],[data-table-filter]').forEach(function (el) {
			tables[el.dataset.tableSearch || el.dataset.tableFilter] = true;
		});
		Object.keys(tables).forEach(function (sel) {
			var table = $(sel);
			if (!table) return;
			var q = '', filters = [];
			$$('[data-table-search="' + sel + '"]').forEach(function (el) { q = el.value.trim().toLowerCase(); });
			$$('[data-table-filter="' + sel + '"]').forEach(function (el) { if (el.value) filters.push([el.dataset.filterKey, el.value]); });
			var shown = 0;
			$$('[data-row]', table).forEach(function (row) {
				var ok = !q || row.textContent.toLowerCase().indexOf(q) !== -1;
				filters.forEach(function (f) { if (ok && ('|' + row.getAttribute('data-f-' + f[0]) + '|').indexOf('|' + f[1] + '|') === -1) ok = false; });
				row.classList.toggle('hidden', !ok);
				if (ok) shown++;
			});
			var empty = $('[data-empty-row]', table);
			if (empty) empty.classList.toggle('hidden', shown > 0);
			$$('[data-table-count="' + sel + '"]').forEach(function (el) { el.textContent = shown; });
		});
	}
	window.refreshTables = refreshTables;
	document.addEventListener('input', function (e) { if (e.target.matches('[data-table-search]')) refreshTables(); });
	document.addEventListener('change', function (e) { if (e.target.matches('[data-table-filter]')) refreshTables(); });
	refreshTables();

	/* ---------- Kontrol deklaratif (pengganti atribut onchange / onclick di view) ---------- */
	// data-autosubmit: kirim form saat nilai berubah · data-navigate="<url awal>": buka url awal + nilai terpilih
	// data-toast-title: klik menampilkan title tombol sebagai toast (mis. alasan tombol nonaktif)
	document.addEventListener('change', function (e) {
		var el = e.target;
		if (el.matches('[data-autosubmit]') && el.form) el.form.submit();
		if (el.matches('[data-navigate]')) location.href = el.dataset.navigate + el.value;
	});

	/* ---------- Ganti toko hari ini BA tanpa kehilangan isian ---------- */
	// Isian di dalam [data-guard-unsaved] menandai halaman "belum disimpan"; form yang di-reset (mis. "Customer berikutnya")
	// atau halaman yang memanggil markSaved() membersihkannya. Tautan "Ganti" toko ([data-store-change]) lalu minta konfirmasi dulu.
	document.addEventListener('input', markUnsaved);
	document.addEventListener('change', markUnsaved);
	document.addEventListener('reset', function () { window.markSaved(); });
	function markUnsaved(e) {
		if (e.isTrusted && e.target.closest('[data-guard-unsaved]')) document.body.dataset.unsaved = '1';
	}
	window.markSaved = function () { delete document.body.dataset.unsaved; };
	document.addEventListener('click', function (e) {
		var link = e.target.closest('[data-store-change]');
		if (!link || !document.body.dataset.unsaved) return;
		e.preventDefault();
		confirmAction({ title: 'Ganti toko?', text: 'Isian yang belum disimpan di halaman ini akan hilang.', ok: 'Ganti toko', tone: 'primary', onConfirm: function () { location.href = link.href; } });
	});
	/* ---------- Tombol "Kembali" ke halaman induk (back_button) ---------- */
	// Datang dari halaman induk → history.back() agar filter & posisi gulir induk tetap; ada isian belum disimpan → konfirmasi dulu.
	document.addEventListener('click', function (e) {
		var link = e.target.closest('[data-back]');
		if (!link || e.ctrlKey || e.metaKey || e.shiftKey) return;
		e.preventDefault();
		var go = function () {
			var ref = document.referrer ? new URL(document.referrer) : null, to = new URL(link.href);
			var page = function (u) { return u.pathname.replace(/^\/index\.php(?=\/|$)/, ''); };   // /index.php/customer = /customer
			if (ref && ref.origin === to.origin && page(ref) === page(to) && history.length > 1) history.back();
			else location.href = link.href;
		};
		if (document.body.dataset.unsaved) confirmAction({ title: 'Tinggalkan halaman?', text: 'Isian yang belum disimpan di halaman ini akan hilang.', ok: 'Tinggalkan', tone: 'primary', onConfirm: go });
		else go();
	});
	// <button data-copy="#id">: salin teks elemen itu ke clipboard (teks pengingat Pembeli Online)
	document.addEventListener('click', function (e) {
		var btn = e.target.closest('[data-copy]');
		if (!btn) return;
		var el = $(btn.dataset.copy), done = function () { showToast('Teks tersalin.'); };
		var select = function () { getSelection().selectAllChildren(el); if (document.execCommand('copy')) done(); };   // izin clipboard ditolak / http
		if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(el.textContent.trim()).then(done, select);
		else select();
	});
	document.addEventListener('click', function (e) {
		var btn = e.target.closest('[data-toast-title]');
		if (btn) showToast(btn.title);
		if (e.target.closest('[data-print]')) window.print();   // Cetak / Unduh PDF (Laporan Penjualan, Laporan Pembeli Online)
		var more = e.target.closest('[data-show-rows]');   // baris sisa tabel (pdc/_online_area.php)
		if (more) {
			more.closest('section').querySelectorAll('[data-row-extra]').forEach(function (r) { r.classList.remove('hidden'); });
			more.remove();
		}
		var range = e.target.closest('[data-range]');   // pilihan cepat rentang tanggal (partials/date_range.php)
		if (!range) return;
		var r = range.dataset.range.split('|');
		range.form.elements.dari.value = r[0];
		range.form.elements.sampai.value = r[1];
		range.form.submit();
	});

	document.addEventListener('click', function (e) {
		var tab = e.target.closest('[data-tab]');
		if (!tab) return;
		var group = tab.closest('[data-tabs]');
		$$('[data-tab]', group).forEach(function (t) {
			var on = (t === tab);
			t.setAttribute('aria-selected', on ? 'true' : 'false');
			var panel = $('[data-tab-panel="' + t.dataset.tab + '"]');
			if (panel) panel.classList.toggle('hidden', !on);
		});
	});

	// root berisi [data-sign-canvas], [data-sign-hint] (petunjuk "Tanda tangan di sini") dan [data-sign-clear] (tombol Ulangi).
	// Pointer events (jari/stylus/mouse), tajam di layar HiDPI, hasil PNG transparan. Panggil setup() setelah kanvas terlihat.
	window.signaturePad = function (root, opts) {
		opts = opts || {};
		var canvas = $('[data-sign-canvas]', root), ctx = canvas.getContext('2d');
		var hint = $('[data-sign-hint]', root);
		var drawing = false, dirty = false, last = null;
		function changed() { root.dispatchEvent(new CustomEvent('sign:change', { detail: { empty: !dirty } })); }
		function clear() {
			ctx.clearRect(0, 0, canvas.width, canvas.height);
			dirty = false;
			if (hint) hint.classList.remove('hidden');
			changed();
		}
		function setup() {
			var ratio = window.devicePixelRatio || 1, rect = canvas.getBoundingClientRect();
			if (!rect.width) return;
			canvas.width = Math.round(rect.width * ratio);
			canvas.height = Math.round(rect.height * ratio);
			ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
			ctx.lineWidth = opts.width || 2.6; ctx.lineCap = 'round'; ctx.lineJoin = 'round'; ctx.strokeStyle = opts.ink || '#1E2978';
			clear();
		}
		function point(e) { var r = canvas.getBoundingClientRect(); return { x: e.clientX - r.left, y: e.clientY - r.top }; }
		canvas.addEventListener('pointerdown', function (e) {
			e.preventDefault();
			canvas.setPointerCapture(e.pointerId);
			drawing = true; last = point(e);
			ctx.beginPath(); ctx.arc(last.x, last.y, ctx.lineWidth / 2.2, 0, Math.PI * 2); ctx.fillStyle = ctx.strokeStyle; ctx.fill();
			if (hint) hint.classList.add('hidden');
		});
		canvas.addEventListener('pointermove', function (e) {
			if (!drawing) return;
			var p = point(e);
			ctx.beginPath(); ctx.moveTo(last.x, last.y); ctx.lineTo(p.x, p.y); ctx.stroke();
			last = p;
			if (!dirty) { dirty = true; changed(); }
		});
		['pointerup', 'pointercancel', 'pointerleave'].forEach(function (t) { canvas.addEventListener(t, function () { drawing = false; }); });
		var btn = $('[data-sign-clear]', root);
		if (btn) btn.addEventListener('click', clear);
		return {
			setup: setup,
			clear: clear,
			isEmpty: function () { return !dirty; },
			toDataURL: function () { return canvas.toDataURL('image/png'); }
		};
	};
})();
