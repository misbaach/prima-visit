/* Pengguna & Role (views/pengguna/index.php — revisi UI 26 Des 2026): tab Pengguna/Role, saringan daftar di peramban, panel ubah/tambah
   (≥ xl menempel di kanan daftar, di bawahnya laci layar penuh), dialog kata sandi sementara, nonaktifkan akun, dan akun ganda. */
(function () {
	var panel = document.getElementById('user-panel');
	if (!panel) return;
	var form   = panel.querySelector('[data-user-form]');
	var submit = form.querySelector('[data-modal-submit]');
	var layout = document.querySelector('[data-user-layout]');
	var wide   = window.matchMedia('(min-width: 1280px)');
	var ROLES  = JSON.parse(panel.dataset.roles);
	var HELP   = {
		role: 'Role menentukan menu dan data yang bisa dibuka.',
		tl: 'Boleh lebih dari satu kota. Surat permohonan dari kota-kota ini divalidasi Team Leader ini.',
		ba: 'Boleh lebih dari satu kota. Toko yang bisa dipilih BA mengikuti kota-kota ini.',
		single: 'Semua wilayah = nasional. Pilih satu kota untuk membatasi data.'
	};
	var current = null;   // akun yang sedang dibuka; null = tambah pengguna
	var initial = '';     // isi form saat panel dibuka → tombol simpan aktif hanya bila ada perubahan
	var roleFilter = new URLSearchParams(location.search).get('role') || '';

	function $(sel, root) { return (root || document).querySelector(sel); }
	function $$(sel, root) { return [].slice.call((root || document).querySelectorAll(sel)); }
	function show(el, on) { if (el) el.classList.toggle('hidden', !on); }
	function set(key, text) { $$('[data-up="' + key + '"]', panel).forEach(function (el) { el.textContent = text; }); }
	function field(name) { return form.elements.namedItem(name); }
	function url(params) {
		var u = new URL(location.href);
		Object.keys(params).forEach(function (k) { if (params[k]) u.searchParams.set(k, params[k]); else u.searchParams.delete(k); });
		history.replaceState(null, '', u);
	}

	/* ---------- Tab Pengguna / Role ---------- */
	var tabs = $$('[data-user-tab]');
	function showTab(key) {
		tabs.forEach(function (t) {
			var on = t.dataset.userTab === key, count = $('span', t);
			t.setAttribute('aria-selected', on ? 'true' : 'false');
			t.tabIndex = on ? 0 : -1;
			t.className = on ? t.dataset.on : t.dataset.off;
			count.className = on ? count.dataset.on : count.dataset.off;
			document.getElementById('pg-panel-' + t.dataset.userTab).hidden = !on;
		});
		url({ tab: key === 'role' ? 'role' : '' });
	}
	tabs.forEach(function (t, i) {
		t.addEventListener('click', function () { showTab(t.dataset.userTab); });
		t.addEventListener('keydown', function (e) {
			if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') return;
			var next = tabs[(i + (e.key === 'ArrowRight' ? 1 : tabs.length - 1)) % tabs.length];
			next.focus();
			showTab(next.dataset.userTab);
		});
	});

	/* ---------- Saringan: cari, bagian, status, role (dari tab Role / ?role=) ---------- */
	var search = $('[data-user-search]'), statusSelect = $('[data-user-status-select]'), chip = $('[data-user-role-chip]');
	function checked(name) { var r = $('input[name="' + name + '"]:checked'); return r ? r.value : ''; }
	function match(li, q, unit, status) {
		return (!q || li.dataset.q.indexOf(q) !== -1) && (!unit || li.dataset.unit === unit)
			&& (!status || li.dataset.status === status) && (!roleFilter || li.dataset.role === roleFilter);
	}
	function filter() {
		var q = search.value.trim().toLowerCase(), unit = checked('pg_unit'), status = checked('pg_status'), shown = 0;
		$$('[data-user-group]').forEach(function (g) {
			var n = 0;
			$$('[data-user-row]', g).forEach(function (li) { var ok = match(li, q, unit, status); li.hidden = !ok; if (ok) n++; });
			g.hidden = !n;
			$('[data-user-group-count]', g).textContent = n;
			shown += n;
		});
		show($('[data-user-empty]'), !shown);
	}
	function setRole(code) {
		roleFilter = ROLES[code] ? code : '';
		$('[data-user-role-name]').textContent = roleFilter ? ROLES[roleFilter].nama : '';
		show(chip, !!roleFilter);
		chip.classList.toggle('flex', !!roleFilter);
		url({ role: roleFilter });
		filter();
	}
	search.addEventListener('input', filter);
	$$('[data-user-unit]').forEach(function (r) { r.addEventListener('change', filter); });
	$$('[data-user-status]').forEach(function (r) {
		r.addEventListener('change', function () { statusSelect.value = r.value; filter(); });
	});
	statusSelect.addEventListener('change', function () {
		var r = $('[data-user-status][value="' + statusSelect.value + '"]');
		if (r) r.checked = true;
		filter();
	});
	$('[data-user-role-clear]').addEventListener('click', function () { setRole(''); });
	$$('[data-role-users]').forEach(function (a) {
		a.addEventListener('click', function (e) {
			e.preventDefault();
			showTab('pengguna');
			setRole(a.dataset.roleUsers);
			window.scrollTo({ top: 0 });
		});
	});

	/* ---------- Panel ubah / tambah ---------- */
	function role() { return ROLES[field('role').value] || null; }
	function chips(kind, on) {
		var g = $('[data-up-chips="' + kind + '"]', panel);
		show(g, on);
		$$('input', g).forEach(function (i) { i.disabled = !on; });   // grup tersembunyi tidak ikut terkirim
	}
	function areaMissing() { var r = role(); return !!(r && r.multi) && !$('[name="kota_ids[]"]:checked', form); }
	function syncRole() {
		var r = role(), code = field('role').value;
		show($('[data-up-area]', panel), !!r);
		chips('multi', !!(r && r.multi));
		chips('single', !!(r && !r.multi));
		set('role_help', r ? (r.deskripsi ? r.deskripsi + ' · ' : '') + r.perm + ' permission' : HELP.role);
		set('area_help', r && r.multi ? HELP[code] || HELP.ba : HELP.single);
	}
	function state() { return new URLSearchParams(new FormData(form)).toString(); }
	function missing() {
		var out = [];
		if (!field('nama_lengkap').value.trim()) out.push('nama');
		if (!field('email').value.trim()) out.push('email');
		if (!field('role').value) out.push('role');
		if (areaMissing()) out.push('wilayah');
		return out;
	}
	function update() {
		var miss = missing(), dirty = state() !== initial;
		show($('[data-up-area-warn]', panel), areaMissing());
		$('[data-up-missing]', panel).textContent = miss.length ? 'Kurang: ' + miss.join(', ') : '';
		submit.disabled = miss.length > 0 || (!!current && !dirty);
		submit.textContent = !current ? 'Buat akun' : (dirty ? 'Simpan perubahan' : 'Tidak ada perubahan');
	}

	function header(d) {
		var ini = $('[data-up="inisial"]', panel), st = $('[data-up="status"]', panel);
		show(ini, !!d);
		ini.textContent = d ? d.inisial : '';
		set('judul', d ? d.nama_lengkap : 'Tambah pengguna');
		set('label_nama', d ? 'Nama' : 'Nama lengkap');
		st.innerHTML = d ? '<span class="h-2 w-2 rounded-full ' + (d.status_aktif ? 'bg-brand-mint-600' : 'bg-line-500') + '" aria-hidden="true"></span>'
			+ (d.status_aktif ? 'Aktif' : 'Nonaktif') + ' · dibuat ' + escapeHtml(d.dibuat) : 'Kata sandi sementara dibuat otomatis';
	}
	function sections(d) {
		$$('[data-up-edit]', panel).forEach(function (el) { show(el, !!d); });
		$$('[data-up-add]', panel).forEach(function (el) { show(el, !d); });
		if (!d) return;
		var name = ROLES[d.role] ? ROLES[d.role].nama : d.role, link = $('[data-up-override-link]', panel);
		set('override', d.override ? d.override + ' pengecualian dari role ' + name + '.' : 'Tidak ada. Mengikuti role ' + name + '.');
		link.href = panel.dataset.permUrl + '?tab=akun&user=' + d.id;
		link.textContent = d.override ? 'Lihat pengecualian' : '+ Tambah pengecualian';
		show($('[data-up-reset-pin]', panel).closest('li'), d.pin);
		show($('[data-up-deactivate]', panel).closest('li'), d.status_aktif && !d.me);
		show($('[data-up-activate]', panel).closest('li'), !d.status_aktif);
		show($('[data-up-self]', panel), d.me);
	}
	function fill(d) {
		form.reset();
		showFieldErrors(form, {});
		field('id').value = d ? d.id : '';
		field('status_aktif').value = d ? d.status_aktif : 1;
		field('nama_lengkap').value = d ? d.nama_lengkap : '';
		field('email').value = d ? d.email : '';
		field('role').value = d ? d.role : '';
		var ids = d ? d.kota_ids.map(String) : [];
		$$('[name="kota_ids[]"]', form).forEach(function (c) { c.checked = ids.indexOf(c.value) !== -1; });
		$$('[name="kota_id"]', form).forEach(function (r) { r.checked = r.value === String(d && d.kota_id ? d.kota_id : ''); });
	}
	function select(btn) {
		$$('[data-user-open][aria-current]').forEach(function (b) { b.removeAttribute('aria-current'); });
		if (btn) btn.setAttribute('aria-current', 'true');
	}
	function dock(on) {
		panel.setAttribute('role', on ? 'region' : 'dialog');
		if (on) panel.removeAttribute('aria-modal'); else panel.setAttribute('aria-modal', 'true');
	}
	function open(d, btn) {
		current = d;
		fill(d);
		header(d);
		sections(d);
		syncRole();
		initial = state();
		update();
		select(btn);
		if (!wide.matches) openModal(panel, { reset: false, noFocus: true });
		else { panel.classList.remove('hidden'); panel.classList.add('flex'); }
		// Tambah → kolom nama; ubah → tombol tutup yang terlihat (daftar tetap di posisinya)
		var close = $$('[data-modal-close]', panel).filter(function (b) { return b.offsetParent; })[0];
		setTimeout(function () { (d && close ? close : field('nama_lengkap')).focus({ preventScroll: true }); }, 60);
	}
	function openRow(id) {
		var btn = $('[data-user-row="' + id + '"] [data-user-open]');
		if (btn) open(JSON.parse(btn.dataset.userOpen), btn);
		return btn;
	}

	document.addEventListener('click', function (e) {
		var btn = e.target.closest('[data-user-open]');
		if (btn) { open(JSON.parse(btn.dataset.userOpen), btn); return; }
		if (e.target.closest('[data-user-add]')) { open(null, null); return; }
		var fix = e.target.closest('[data-user-fix-area]');
		if (fix && openRow(fix.dataset.userFixArea)) setTimeout(function () { $('[data-up-area]', panel).scrollIntoView({ block: 'center' }); }, 250);
	});
	form.addEventListener('input', update);
	form.addEventListener('change', function (e) { if (e.target === field('role')) syncRole(); update(); });
	form.addEventListener('ajax:done', function (e) { if (e.detail.ok && e.detail.sandi) showPassword(e.detail.sandi, e.detail.nama, true); });

	// Kolom kanan hanya ada selama panel terbuka (Tutup / Esc → daftar selebar halaman)
	if (layout) new MutationObserver(function () {
		var on = panel.classList.contains('flex');
		layout.toggleAttribute('data-split', on && wide.matches);
		if (!on) select(null);
	}).observe(panel, { attributes: true, attributeFilter: ['class'] });

	// Ganti ukuran layar: panel yang terbuka pindah antara kolom kanan & laci tanpa kehilangan isian
	function sync() {
		var on = panel.classList.contains('flex');
		dock(wide.matches);
		if (layout) layout.toggleAttribute('data-split', on && wide.matches);
		if (!on) return;
		$('[data-drawer-panel]', panel).classList.remove('translate-x-full');
		document.body.classList.toggle('overflow-hidden', !wide.matches);
	}

	/* ---------- Keamanan akun ---------- */
	var pass = document.getElementById('pass-modal'), deact = document.getElementById('deact-modal');
	function showPassword(sandi, nama, reload) {
		$('[data-pass-name]', pass).textContent = nama;
		$('[data-pass-first]', pass).textContent = String(nama).split(' ')[0];
		$('[data-pass-value]', pass).textContent = sandi;
		$('[data-pass-copy-label]', pass).textContent = 'Salin';
		pass.dataset.reload = reload ? '1' : '';
		openModal(pass, { reset: false, noFocus: true });
		setTimeout(function () { $('[data-pass-copy]', pass).focus(); }, 60);
	}
	$('[data-pass-copy]', pass).addEventListener('click', function () {
		var text = $('[data-pass-value]', pass).textContent, label = $('[data-pass-copy-label]', pass);
		var done = function () { label.textContent = 'Tersalin'; };
		if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(text).then(done); return; }
		var range = document.createRange();
		range.selectNodeContents($('[data-pass-value]', pass));
		getSelection().removeAllRanges();
		getSelection().addRange(range);
		if (document.execCommand('copy')) done();
	});
	// Akun baru: daftar dimuat ulang setelah kata sandi ditutup (tombol, Esc, atau klik di luar)
	new MutationObserver(function () { if (pass.classList.contains('hidden') && pass.dataset.reload) location.reload(); })
		.observe(pass, { attributes: true, attributeFilter: ['class'] });

	panel.querySelector('[data-up-reset]').addEventListener('click', function () {
		var d = current;
		confirmAction({
			title: 'Reset kata sandi?', ok: 'Reset', tone: 'primary',
			text: 'Kata sandi acak baru dibuat untuk ' + d.nama_lengkap + ' dan langsung ditampilkan. Kata sandi lama tidak berlaku lagi.',
			onConfirm: function () {
				return api('pengguna/reset_password/' + d.id, {}).then(function (json) {
					if (json.ok) showPassword(json.sandi, json.nama, false); else handleResponse(json);
				});
			}
		});
	});
	panel.querySelector('[data-up-reset-pin]').addEventListener('click', function () {
		var d = current;
		confirmAction({
			title: 'Reset PIN TTD?', ok: 'Reset PIN',
			text: 'PIN TTD ' + d.nama_lengkap + ' akan dihapus. Ia perlu membuat PIN baru di menu Akun → PIN TTD sebelum memakai link persetujuan WhatsApp lagi.',
			onConfirm: function () { return api('pengguna/reset_pin/' + d.id, {}).then(function (json) { handleResponse(json); }); }
		});
	});
	function setStatus(active, btn) {
		setBusy(btn, true);
		return api('pengguna/status', { id: current.id, aktif: active ? 1 : 0 }).then(function (json) {
			setBusy(btn, false);
			handleResponse(json, { reload: json.ok });
		});
	}
	panel.querySelector('[data-up-deactivate]').addEventListener('click', function () {
		$('[data-deact-name]', deact).textContent = current.nama_lengkap;
		$('[data-deact-count]', deact).textContent = current.followup;
		show($('[data-deact-followup]', deact), current.followup > 0);
		openModal(deact, { reset: false, noFocus: true });
		setTimeout(function () { $('[data-modal-close]', deact).focus(); }, 60);
	});
	$('[data-deact-ok]', deact).addEventListener('click', function () { setStatus(false, this); });
	panel.querySelector('[data-up-activate]').addEventListener('click', function () { setStatus(true, this); });

	/* ---------- Akun ganda: tombol aktif setelah satu akun dipilih ---------- */
	$$('[data-twin-modal]').forEach(function (m) {
		var btn = $('[data-twin-submit]', m);
		function toggle() {
			var on = !!$('input[name="id"]:checked', m);
			btn.disabled = !on;
			btn.textContent = on ? 'Pakai akun ini' : 'Pilih satu akun dulu';
		}
		m.addEventListener('change', toggle);
		m.addEventListener('modal:open', function () { setTimeout(toggle, 0); });
	});

	setRole(roleFilter);
	// Setelah app.js (openModal, escapeHtml — dimuat di footer) siap
	document.addEventListener('DOMContentLoaded', function () {
		sync();
		wide.addEventListener('change', sync);
	});
})();
