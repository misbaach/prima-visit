/* Input LogBook — wizard 4 langkah: Customer · Kulit & edukasi · Produk · Selesai (views/logbook/tambah.php + _tambah_*.php;
   revisi UI 25 Des 2026, docs/keputusan/2026-12-25-revisi-ui-input-logbook.md). Data yang dikirim ke logbook/simpan sama dengan form lama. */
(function () {
	var page = document.querySelector('[data-logbook-page]');
	if (!page) return;
	var PRODUCTS = JSON.parse(document.getElementById('logbook-products').textContent);
	var CONF = JSON.parse(document.getElementById('logbook-form').textContent);
	var form = page.querySelector('[data-logbook-form]');
	var BASE = document.querySelector('meta[name="base-url"]').content;
	var HARI = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
	var BULAN = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
	var GROUPS = ['Purchase', 'Tester', 'Sample'];
	var SOURCE = { Purchase: 'Jual', Tester: 'Tester', Sample: 'Sample' };
	var STOCKED = { Purchase: true, Sample: true };   // dibeli & sample: maks. = stok toko ini; stok 0 tidak bisa dipilih
	var COARSE = window.matchMedia('(pointer: coarse)').matches;

	function $(s, root) { return (root || page).querySelector(s); }
	function $$(s, root) { return [].slice.call((root || page).querySelectorAll(s)); }
	function show(el, on) { if (el) el.classList.toggle('hidden', !on); }
	function rupiah(v) { return 'Rp ' + Math.round(v).toLocaleString('id-ID'); }
	/* Rupiah ringkas (Rp 3,9 jt / Rp 96 rb) untuk bilah bawah & kartu */
	function rp(v) {
		var s = v >= 1e6 ? 'Rp ' + (v / 1e6).toLocaleString('id-ID', { maximumFractionDigits: 1 }) + ' jt'
			: v >= 1e3 ? 'Rp ' + Math.round(v / 1e3).toLocaleString('id-ID') + ' rb' : rupiah(v);
		return s.replace(/ /g, '\u00a0');   // tidak terpecah di ujung baris
	}
	function shortName(n) { return String(n || '').replace(/^PRIMADERMA\s+/i, ''); }
	function tgl(iso, day) {
		var d = new Date(iso + 'T00:00:00');
		return (day ? HARI[d.getDay()] + ', ' : '') + d.getDate() + ' ' + BULAN[d.getMonth()] + ' ' + d.getFullYear();
	}
	function markUnsaved() { document.body.dataset.unsaved = '1'; }

	/* =================== Langkah & bilah bawah =================== */
	var STEP = 1, REACHED = 1;
	var bar = $('[data-lb-bar]', form), next = $('[data-step-next]', bar), save = $('[data-step-save]', bar), back = $('[data-step-back]', bar);

	function go(n) {
		STEP = n;
		REACHED = Math.max(REACHED, n);
		$$('[data-step]', form).forEach(function (s) { show(s, +s.dataset.step === n); });
		if (n === 3) renderItems();
		if (n === 4) renderReview();
		refresh();
		window.scrollTo({ top: 0, behavior: 'smooth' });
	}
	/** Tab langkah + bilah bawah mengikuti isian (dipanggil tiap ada perubahan) */
	function refresh() {
		$$('[data-step-tab]').forEach(function (b) {
			var n = +b.dataset.stepTab;
			b.toggleAttribute('data-on', n <= STEP);
			b.toggleAttribute('data-done', n < STEP);
			b.disabled = n > REACHED;
			if (n === STEP) b.setAttribute('aria-current', 'step'); else b.removeAttribute('aria-current');
			$('[data-step-mark]', b).textContent = n < STEP ? '✓' : n;
		});
		var st = status(STEP), label = $('[data-step-label]', bar), text = $('[data-step-status]', bar);
		label.textContent = STEP === 4 ? 'Siap disimpan' : 'Langkah ' + STEP + ' dari 4';
		label.className = STEP === 4 ? 'block text-sm font-semibold text-ink-900' : 'block text-xs text-ink-600';
		text.textContent = st.text;
		text.className = 'line-clamp-2 text-sm leading-snug ' + (st.bad ? 'font-semibold text-red-700' : st.quiet ? 'text-ink-700' : STEP === 4 ? 'text-ink-700' : 'font-semibold text-ink-900');
		show(back, STEP > 1);
		show(next, STEP < 4);
		show(save, STEP === 4);
		if (st.bad || st.quiet) next.setAttribute('aria-disabled', 'true'); else next.removeAttribute('aria-disabled');
	}
	function status(n) {
		if (n === 1) return status1();
		if (n === 2) return topics().length ? { text: sumText() || topics().length + ' topik edukasi dipilih' } : { text: 'Pilih minimal 1 topik edukasi', bad: true };
		if (n === 3) {
			if (!count()) return { text: 'Tambahkan minimal satu produk', bad: true };
			return checkItems() ? { text: sumText() } : { text: problem, bad: true };
		}
		return { text: sumText() };
	}
	function status1() {
		if (digits().length < 10) return { text: 'Ketik nomor HP customer', quiet: true };
		if (lookup === 'pending') return { text: 'Mencari customer…', quiet: true };
		var m = missing1();
		if (m.length) return { text: 'Kurang: ' + m.join(', '), bad: true };
		return { text: customer ? 'Customer lama ditemukan' : 'Data customer baru lengkap' };
	}
	function missing1() {
		var m = [];
		if (!form.nama_customer.value.trim()) m.push('nama');
		if (!radioValue('gender')) m.push('gender');
		if (!wilayah.valid()) m.push('kecamatan');
		if (form.tanggal_lahir.value && form.tanggal_lahir.value > form.tanggal_lahir.max) m.push('tanggal lahir');
		if (!dateOk()) m.push('tanggal kunjungan');
		return m;
	}

	/** Cek langkah n; show = tampilkan pesan & fokus ke isian pertama yang kurang */
	function validate(n, showIt) {
		var bad = false;
		function check(name, cond) { if (showIt) showError(name, cond); bad = bad || cond; }
		if (n === 1) {
			if (lookup === 'pending') { if (showIt) showToast('Tunggu sebentar, data customer sedang dicari.', true); return false; }
			check('no_hp', digits().length < 10);
			if (digits().length >= 10) {
				if (showIt && missing1().length) openProfile(true);
				check('nama_customer', !form.nama_customer.value.trim());
				check('gender', !radioValue('gender'));
				check('wilayah', !wilayah.valid());
				check('tanggal_lahir', !!form.tanggal_lahir.value && form.tanggal_lahir.value > form.tanggal_lahir.max);
			}
			if (showIt && form.tanggal_lahir.value > form.tanggal_lahir.max) reveal($('[data-more-profile]', form), true);
			check('tanggal', !dateOk());
			if (showIt && !dateOk()) reveal($('[data-visit-edit]', form), true);
		}
		if (n === 2) check('topik_edukasi', !topics().length);
		if (n === 3) {
			check('items', !count());
			if (count() && !checkItems()) { bad = true; if (showIt) showToast(problem, true); }
		}
		if (n === 4) check('tanggal_follow_up', fuToggle.checked && !fuDate.value);
		if (bad && showIt) focusFirstError(n);
		return !bad;
	}
	function focusFirstError(n) {
		var err = $('[data-step="' + n + '"] [data-error]:not(.hidden)', form);
		if (!err) return;
		var name = err.dataset.error, el = form[name];
		if (name === 'gender') el = $('[name="gender"]', form);
		if (name === 'wilayah') el = ['provinsi_kode', 'kabupaten_kode', 'kecamatan_kode'].map(function (k) { return form[k]; }).filter(function (s) { return !s.value; })[0];
		if (el && el._cb) el = el._cb.input;
		if (name === 'topik_edukasi') el = $('[data-topic]', form);
		if (name === 'items') el = $('[data-add-item]:not(:disabled)', form);
		err.scrollIntoView({ behavior: 'smooth', block: 'center' });
		if (el && el.offsetParent && el.focus) el.focus({ preventScroll: true });
	}

	next.addEventListener('click', function () { if (validate(STEP, true)) go(STEP + 1); });
	back.addEventListener('click', function () { go(STEP - 1); });
	$$('[data-step-tab]').forEach(function (b) {
		b.addEventListener('click', function () {
			var to = +b.dataset.stepTab;
			for (var n = STEP; n < to; n++) if (!validate(n, true)) { if (n !== STEP) go(n); return; }
			go(to);
		});
	});
	form.addEventListener('click', function (e) {
		var g = e.target.closest('[data-goto-step]');
		if (g) go(+g.dataset.gotoStep);
	});
	form.addEventListener('input', refreshSoon);
	form.addEventListener('change', refreshSoon);
	var refreshTimer = null;
	function refreshSoon() { clearTimeout(refreshTimer); refreshTimer = setTimeout(refresh, 0); }

	/* ---- Tombol "+ …" yang membuka isian tambahan (aria-controls) ---- */
	function reveal(btn, open) {
		var box = btn && document.getElementById(btn.getAttribute('aria-controls'));
		if (!box) return;
		if (open === undefined) open = box.classList.contains('hidden');
		show(box, open);
		btn.setAttribute('aria-expanded', open ? 'true' : 'false');
		return open;
	}
	form.addEventListener('click', function (e) {
		var btn = e.target.closest('[data-reveal], [data-more-profile], [data-visit-edit]');
		if (!btn) return;
		var box = document.getElementById(btn.getAttribute('aria-controls'));
		var first = reveal(btn) && box.querySelector('input:not([type=hidden]):not([readonly]), textarea');
		if (first && !COARSE) first.focus();
	});
	function collapseAll() {
		$$('[data-reveal], [data-more-profile], [data-visit-edit]', form).forEach(function (b) { reveal(b, false); });
	}

	/* =================== Langkah 1: customer =================== */
	/* ---- Waktu kunjungan: bawaan sekarang; susulan boleh mundur sampai batas min (tanggal mundur diberi tanda) ---- */
	var visitDate = form.querySelector('[data-visit-date]'), jam = form.querySelector('[data-now]');
	var today = visitDate.max, jamTouched = false;
	function setNow() {
		var d = new Date();
		jam.value = String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0');
		visitLabel();
	}
	function dateOk() { return !!visitDate.value && visitDate.value >= visitDate.min && visitDate.value <= visitDate.max; }
	function visitLabel() {
		var back = !!visitDate.value && visitDate.value < today;
		show($('[data-backdate]', form), back);
		show($('[data-visit-date-help]', form), !back);
		if (dateOk()) showError('tanggal', false);
		var when = visitDate.value ? tgl(visitDate.value, true) + ', ' + jam.value.replace(':', '.') : 'Tanggal belum diisi';
		var prefix = back ? 'Susulan · ' : (!jamTouched && visitDate.value === today ? 'Sekarang · ' : '');
		$('[data-visit-label]', form).textContent = prefix + when;
	}
	visitDate.addEventListener('input', visitLabel);
	visitDate.addEventListener('change', visitLabel);
	jam.addEventListener('input', function (e) { if (e.isTrusted) jamTouched = true; visitLabel(); });
	setNow();

	/* ---- Cari customer dari nomor HP ---- */
	var phone = form.querySelector('[data-phone]');
	var found = $('[data-found]', form), isNew = $('[data-new]', form), profile = $('[data-profile]', form);
	var lookupTimer = null, lastLookup = '', lookup = '', customer = null;
	/* sama dengan normalize_hp(): 62… → 0…, nomor lengkap tanpa 0 (8…, 9–12 digit) → 08… */
	function digits() { return phone.value.replace(/\D/g, '').replace(/^62/, '0').replace(/^(8\d{8,11})$/, '0$1'); }
	phone.addEventListener('input', function () {
		clearTimeout(lookupTimer);
		var d = digits();
		if (d.length < 10) { setCustomer(null, ''); lastLookup = ''; return; }
		if (d === lastLookup) return;
		lookup = 'pending';
		lookupTimer = setTimeout(function () { findCustomer(d); }, 300);
	});
	function findCustomer(d) {
		lastLookup = d;
		fetch(BASE + '/logbook/cari_customer?hp=' + encodeURIComponent(d), { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
			.then(function (r) { return r.json(); })
			.then(function (json) { if (d === digits()) setCustomer(json.customer || null, json.customer ? 'found' : 'new'); })
			.catch(function () { if (d === digits()) setCustomer(null, 'new'); });   // gagal mencari: dicatat sebagai customer baru, server tetap memakai data tersimpan
	}
	/** state: '' (nomor belum lengkap) | 'found' (customer lama) | 'new' */
	function setCustomer(c, state) {
		if (customer && !c) setLocked(null);
		customer = c;
		lookup = c ? 'pending' : state;   // customer lama: tunggu wilayahnya terisi dulu
		phone.toggleAttribute('data-found', !!c);
		show(found, !!c);
		show(isNew, state === 'new');
		show($('[data-phone-hint]', form), !state);
		if (c) { openProfile(false); fillCustomer(c); }
		else { custHistory.hide(); openProfile(state === 'new'); }
		refresh();
	}
	function fillCustomer(c) {
		form.nama_customer.value = c.nama;
		form.alamat.value = c.alamat || '';
		form.tanggal_lahir.value = c.tanggal_lahir || '';
		form.skincare_sebelumnya.value = c.skincare_sebelumnya || '';
		checkRadio('gender', c.gender);
		checkRadio('tipe_kulit', c.tipe_kulit || '');
		// Kebutuhan kulit tidak diisi otomatis (bisa berubah tiap kunjungan): kosongkan, yang terakhir jadi referensi
		$$('[name="kebutuhan[]"]', form).forEach(function (cb) { cb.checked = false; });
		var hint = $('[data-need-last]', form), k = c.kebutuhan_terakhir, last = k.daftar.concat(k.lain ? ['"' + k.lain + '"'] : []);
		hint.textContent = last.length ? 'Terakhir' + (k.tanggal ? ' (' + k.tanggal + ')' : '') + ': ' + last.join(', ') + ' — tanyakan lagi, kebutuhan bisa berubah.' : '';
		show(hint, !!last.length);
		form.kebutuhan_lain.value = '';
		needCount();
		var area = c.kecamatan_kode ? wilayah.set(c.provinsi_kode, c.kabupaten_kode, c.kecamatan_kode) : Promise.resolve();
		var d = digits();
		area.then(function () {
			if (d !== digits()) return;
			lookup = 'found';
			setLocked(c);
			openProfile(missing1().length > 0);   // data wajib customer lama masih kosong → langsung minta dilengkapi
			refresh();
		});
		['nama_customer', 'gender', 'wilayah', 'no_hp'].forEach(function (n) { showError(n, false); });
		foundCard(c);
		custHistory.render(c);
	}
	function foundCard(c) {
		var words = c.nama.replace(/\(.*?\)/g, '').trim().split(/\s+/);
		$('[data-found-avatar]', found).textContent = (words[0] || '').charAt(0) + (words[1] || '').charAt(0);
		$('[data-found-name]', found).textContent = c.nama;
		$('[data-found-count]', found).textContent = c.statistik.kunjungan ? ' · ' + c.statistik.kunjungan + ' kunjungan' : '';
		var r = c.riwayat[0];
		$('[data-found-last]', found).textContent = r ? 'Terakhir ' + r.tanggal + ' di ' + r.toko + ' · edukasi "' + r.topik + '"'
			+ (r.dibeli.length ? ' · ' + r.dibeli.length + ' produk dibeli' : ' · tidak membeli') : 'Belum ada LogBook sebelumnya.';
		var code = $('[data-found-code]', found), who = c.identitas || {};
		code.textContent = who.kode || '';
		code.href = who.url || '#';
		$('[data-found-join]', found).textContent = [who.bergabung, who.status].filter(Boolean).join(' · ');
	}
	/** Profil customer: selalu untuk customer baru; customer lama lewat "Ubah data customer" (yang sudah tercatat terkunci) */
	function openProfile(open) {
		show(profile, open);
		show($('[data-profile-locked]', form), open && !!customer);
		$('[data-edit-customer]', form).setAttribute('aria-expanded', open && customer ? 'true' : 'false');
	}
	$('[data-edit-customer]', form).addEventListener('click', function () {
		openProfile(profile.classList.contains('hidden'));
		var first = $('input:not([readonly]):not([type=radio]):not([type=hidden])', profile);
		if (!profile.classList.contains('hidden') && first && !COARSE) first.focus();
	});
	$('[data-not-them]', form).addEventListener('click', function () {
		phone.value = '';
		lastLookup = '';
		setCustomer(null, '');
		phone.focus();
	});
	$('[data-show-history]', form).addEventListener('click', function () {
		openModal('#lb-history', { noFocus: true });
		$('[data-cust-history]').focus({ preventScroll: true });   // fokus ke lembar (pembaca layar), tanpa membuka keyboard
	});

	/* ---- Kunci profil customer lama (fitur 6): nama, gender, tanggal lahir, alamat & wilayah yang sudah terisi tidak bisa diubah BA.
	   Server juga memakai data tersimpan; perbaikan lewat Admin (Data Customer). Ganti nomor → kunci dibuka & isian dikosongkan. ---- */
	var profileLocked = false;
	function setLocked(c) {
		var was = profileLocked;
		profileLocked = !!c;
		['nama_customer', 'tanggal_lahir', 'alamat'].forEach(function (n) {
			var el = form[n], lock = !!c && !!el.value;
			if (!c && was) el.value = '';
			el.readOnly = lock;
			el.classList.toggle('bg-paper', lock);
			el.toggleAttribute('data-locked', lock);
		});
		$$('[name="gender"]', form).forEach(function (r) { r.disabled = !!c && !!c.gender; if (!c && was) r.checked = false; });
		var area = !!c && !!c.kecamatan_kode;
		['provinsi_kode', 'kabupaten_kode', 'kecamatan_kode'].forEach(function (n, i) {
			var s = form[n];
			s.disabled = area || (i > 0 && s.options.length <= 1);
			if (s._cb) s._cb.refresh();
		});
		if (!c && was) wilayah.reset();
	}

	/* ---- Wilayah: provinsi → kabupaten/kota → kecamatan. Bawaan = kabupaten yang paling sering dipakai customer toko ini ---- */
	var wilayah = (function () {
		var cache = {}, box = $('[data-wilayah]', form);
		var prov = form.provinsi_kode, kab = form.kabupaten_kode, kec = form.kecamatan_kode;
		var def = box.dataset.areaDefault ? JSON.parse(box.dataset.areaDefault) : null, keep = def;
		function load(url) {
			if (!cache[url]) {
				cache[url] = fetch(BASE + '/wilayah/' + url, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
					.then(function (r) { return r.json(); }).then(function (j) { return j.items || []; })
					.catch(function () { delete cache[url]; return []; });
			}
			return cache[url];
		}
		function fill(select, items, label) {
			select.innerHTML = '<option value="">' + label + '</option>' + items.map(function (it) {
				return '<option value="' + escapeHtml(it.kode) + '">' + escapeHtml(it.nama) + '</option>';
			}).join('');
			select.disabled = !items.length;
			if (select._cb) select._cb.refresh();
		}
		function loadKab(p) {
			fill(kab, [], 'Pilih kota/kabupaten'); fill(kec, [], 'Pilih kecamatan');
			return p ? load('kabupaten/' + p).then(function (items) { if (prov.value === p) fill(kab, items, 'Pilih kota/kabupaten'); }) : Promise.resolve();
		}
		function loadKec(k) {
			fill(kec, [], 'Pilih kecamatan');
			return k ? load('kecamatan/' + k).then(function (items) { if (kab.value === k) fill(kec, items, 'Pilih kecamatan'); }) : Promise.resolve();
		}
		function set(p, k, c) {
			prov.value = p || ''; if (prov._cb) prov._cb.refresh();
			return loadKab(p).then(function () {
				kab.value = k || ''; if (kab._cb) kab._cb.refresh();
				return loadKec(k);
			}).then(function () { kec.value = c || ''; if (kec._cb) kec._cb.refresh(); refresh(); });
		}
		/** Tampilkan pilihan provinsi & kota (customer dari kota lain / kabupaten berbeda dengan bawaan) */
		function full() {
			show($('[data-area-full]', box), true);
			show($('[data-area-note]', box), false);
		}
		prov.addEventListener('change', function () { loadKab(prov.value); });
		kab.addEventListener('change', function () { loadKec(kab.value); });
		kec.addEventListener('change', function () { if (kec.value) showError('wilayah', false); });
		var other = $('[data-area-other]', box);
		if (other) other.addEventListener('click', function () {
			full();
			set(prov.value, kab.value, kec.value).then(function () { if (!COARSE && kab._cb) kab._cb.input.focus(); });
		});
		return {
			set: function (p, k, c) { if (!def || k !== def.k) full(); return set(p, k, c); },
			valid: function () { return !!(prov.value && kab.value && kec.value); },
			/** Kembali ke provinsi & kota terakhir yang dipakai (customer berikutnya biasanya dari kota yang sama) */
			reset: function () { return keep ? set(keep.p, keep.k, '') : set('', '', ''); },
			remember: function () { if (prov.value && kab.value) keep = { p: prov.value, k: kab.value }; },
		};
	})();

	/* =================== Riwayat customer lama (lembar "Lihat riwayat") =================== */
	var custHistory = (function () {
		var card = $('[data-cust-history]'), SHOW = 3;
		var JENIS = [['dibeli', 'Beli', 'bg-brand-pink-400'], ['sample', 'Sample', 'bg-brand-cream-500'], ['tester', 'Tester', 'bg-brand-peach-400']];
		function visit(r, i) {
			var lines = JENIS.filter(function (j) { return r[j[0]].length; }).map(function (j) {
				return '<li class="flex gap-1.5"><span class="mt-1 h-2 w-2 shrink-0 rounded-sm ' + j[2] + '" aria-hidden="true"></span>'
					+ '<span class="min-w-0"><span class="font-medium text-ink-900">' + j[1] + ':</span> ' + r[j[0]].map(escapeHtml).join(', ') + '</span></li>';
			});
			var need = r.kebutuhan.concat(r.kebutuhan_lain ? ['"' + r.kebutuhan_lain + '"'] : []);
			var meta = 'BA ' + r.ba + (need.length ? ' · Butuh: ' + need.join(', ') : '') + ' · Edukasi: ' + r.topik;
			return '<li class="py-2.5' + (i >= SHOW ? ' hidden' : '') + '" data-h-visit>'
				+ '<div class="flex items-baseline justify-between gap-2">'
				+ '<p class="min-w-0 truncate text-sm"><span class="font-semibold text-ink-900">' + escapeHtml(r.tanggal) + '</span> <span class="text-ink-600">· ' + escapeHtml(r.toko) + '</span></p>'
				+ (r.nilai ? '<span class="shrink-0 text-sm font-semibold tabular text-ink-900" title="' + rupiah(r.nilai) + '">' + rp(r.nilai) + '</span>' : '<span class="shrink-0 text-xs text-ink-600">tidak beli</span>')
				+ '</div>'
				+ (lines.length ? '<ul class="mt-1 space-y-0.5 text-sm text-ink-700">' + lines.join('') + '</ul>' : '')
				+ '<p class="mt-0.5 line-clamp-2 text-xs text-ink-600" title="' + escapeHtml(meta) + '">' + escapeHtml(meta) + '</p></li>';
		}
		function fav(f) {
			var p = findProduct(f.id), ada = p && p.stok > 0;
			return '<li class="flex items-center gap-2 text-sm">'
				+ '<span class="min-w-0 flex-1"><span class="block truncate font-medium text-ink-900" title="' + escapeHtml(f.kode + ' · ' + f.nama) + '">' + escapeHtml(shortName(f.nama)) + '</span>'
				+ '<span class="block text-xs text-ink-600">' + f.kali + '× dibeli · terakhir ' + escapeHtml(f.terakhir) + '</span></span>'
				+ (ada ? '<button type="button" class="inline-flex min-h-11 shrink-0 items-center rounded-md border border-line-300 px-3 text-sm font-semibold text-accent-strong hover:border-accent hover:bg-brand-pink-50 mouse:lg:min-h-9" data-buy-again="' + f.id + '" aria-label="Beli lagi ' + escapeHtml(f.nama) + '">+ Beli lagi</button>'
					: '<span class="shrink-0 text-xs text-ink-600">Stok habis</span>')
				+ '</li>';
		}
		var toggle = $('[data-h-toggle]', card);
		toggle.addEventListener('click', function () {
			var open = toggle.getAttribute('aria-expanded') !== 'true';
			$$('[data-h-visit]', card).forEach(function (li, i) { if (i >= SHOW) show(li, open); });
			toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
			toggle.textContent = open ? 'Tampilkan lebih sedikit' : toggle.dataset.more;
		});
		card.addEventListener('click', function (e) {
			var b = e.target.closest('[data-buy-again]');
			if (!b) return;
			var e1 = entry('Purchase', b.dataset.buyAgain);
			setQty('Purchase', b.dataset.buyAgain, (e1 ? e1.qty : 0) + 1);
			showToast('Ditambahkan ke Produk dibeli.');
		});
		return {
			render: function (c) {
				var s = c.statistik, k = c.kebutuhan_terakhir;
				$('[data-h-sub]', card).textContent = c.nama + (s.pertama ? ' · customer sejak ' + s.pertama : '');
				$('[data-h-kunjungan]', card).textContent = s.kunjungan + '×';
				var bel = $('[data-h-belanja]', card);
				bel.textContent = rp(s.belanja);
				bel.title = rupiah(s.belanja);
				$('[data-h-terakhir]', card).textContent = s.terakhir || '—';
				$('[data-h-profil]', card).innerHTML = '<p><span class="font-medium text-ink-900">Tipe kulit:</span> ' + escapeHtml(c.tipe_kulit || 'belum diketahui') + '</p>'
					+ '<p><span class="font-medium text-ink-900">Kebutuhan terakhir' + (k.tanggal ? ' (' + escapeHtml(k.tanggal) + ')' : '') + ':</span> '
					+ (k.daftar.length || k.lain ? escapeHtml(k.daftar.concat(k.lain ? ['"' + k.lain + '"'] : []).join(', ')) : 'belum dicatat') + '</p>';
				var favs = c.favorit.slice(0, 3);
				show($('[data-h-fav-wrap]', card), !!favs.length);
				$('[data-h-fav]', card).innerHTML = favs.map(fav).join('');
				$('[data-h-list]', card).innerHTML = c.riwayat.map(visit).join('') || '<li class="py-2 text-sm text-ink-600">Belum ada LogBook untuk customer ini.</li>';
				var extra = c.riwayat.length - SHOW;
				toggle.dataset.more = 'Tampilkan ' + extra + ' kunjungan lagi';
				toggle.textContent = toggle.dataset.more;
				toggle.setAttribute('aria-expanded', 'false');
				show(toggle, extra > 0);
				toggle.classList.toggle('inline-flex', extra > 0);
				$('[data-h-more]', card).textContent = s.kunjungan > c.riwayat.length ? c.riwayat.length + ' kunjungan terakhir dari total ' + s.kunjungan + '.' : '';
			},
			hide: function () { show($('[data-need-last]', form), false); closeModal('#lb-history'); },
		};
	})();

	/* =================== Langkah 2: kulit & topik edukasi =================== */
	function needCount() { $('[data-need-count]', form).textContent = form.kebutuhan_lain.value.length + '/255'; }
	form.kebutuhan_lain.addEventListener('input', needCount);
	$$('[data-topic]', form).forEach(function (chip) {
		chip.addEventListener('click', function () {
			var on = chip.getAttribute('aria-pressed') !== 'true';
			chip.setAttribute('aria-pressed', on ? 'true' : 'false');
			show($('[data-topic-check]', chip), on);
			if (topics().length) showError('topik_edukasi', false);
			markUnsaved();
			refresh();
		});
	});
	/** Topik terpilih + materi lain yang diketik (dikirim sebagai satu teks "a; b; c") */
	function topics() {
		var list = $$('[data-topic][aria-pressed="true"]', form).map(function (c) { return c.dataset.topic; });
		var other = form.topik_edukasi.value.trim();
		return other ? list.concat(other) : list;
	}
	function resetTopics() {
		$$('[data-topic]', form).forEach(function (c) { c.setAttribute('aria-pressed', 'false'); show($('[data-topic-check]', c), false); });
	}

	/* =================== Langkah 3: produk (lembar pilih produk) =================== */
	var items = { Purchase: [], Tester: [], Sample: [] };   // [{ id, qty }] berurutan sesuai saat ditambahkan
	var problem = '';
	var NO_PHOTO = $('[data-no-photo]', form).innerHTML, TRASH = $('[data-icon-trash]', form).innerHTML;
	function findProduct(id) {
		for (var k in PRODUCTS) for (var i = 0; i < PRODUCTS[k].length; i++) if (String(PRODUCTS[k][i].id) === String(id)) return PRODUCTS[k][i];
		return null;
	}
	function sisa(p) { return p && p.stok > 0 ? p.stok : 0; }
	function entry(g, id) { return items[g].filter(function (it) { return String(it.id) === String(id); })[0]; }
	function count() { return items.Purchase.length + items.Tester.length + items.Sample.length; }
	function units(g) { return items[g].reduce(function (n, it) { return n + it.qty; }, 0); }
	function total() { return items.Purchase.reduce(function (n, it) { var p = findProduct(it.id); return n + it.qty * (p && p.harga ? p.harga : 0); }, 0); }
	function sumText() {
		var parts = [], t = total();
		if (units('Purchase')) parts.push('Beli ' + units('Purchase'));
		if (items.Tester.length) parts.push('Tester ' + items.Tester.length);
		if (units('Sample')) parts.push('Sample ' + units('Sample'));
		if (t) parts.push(rp(t));
		return parts.join(' · ');
	}
	/** Ubah jumlah (0 = hapus). Tester tanpa jumlah; dibeli & sample dibatasi stok toko ini. */
	function setQty(g, id, qty) {
		var it = entry(g, id), p = findProduct(id);
		if (!p) return;
		if (g === 'Tester') qty = qty > 0 ? 1 : 0;
		else if (qty > sisa(p)) qty = sisa(p);
		if (qty <= 0) items[g] = items[g].filter(function (x) { return x !== it; });
		else if (it) it.qty = qty;
		else items[g].push({ id: p.id, qty: qty });
		if (qty > 0) showError('items', false);
		markUnsaved();
		renderItems();
		refresh();
	}
	/** Masalah stok per baris (stok berubah sejak halaman dibuka, mis. terjual BA lain) */
	function rowProblem(g, it) {
		if (!STOCKED[g]) return '';
		var p = findProduct(it.id), max = sisa(p);
		if (max <= 0) return 'Stok ' + shortName(p.nama) + ' di toko ini habis, hapus dari daftar.';
		return it.qty > max ? 'Stok di toko ini tinggal ' + max + ' ' + p.satuan + '.' : '';
	}
	function checkItems() {
		problem = '';
		GROUPS.forEach(function (g) { items[g].forEach(function (it) { problem = problem || rowProblem(g, it); }); });
		return !problem;
	}
	function thumb(p) {
		return '<span class="hidden sm:contents" data-item-thumb>' + (p.foto
			? '<img src="' + escapeHtml(p.foto) + '" alt="" decoding="async" class="h-11 w-11 shrink-0 rounded-md bg-line-100 object-cover ring-1 ring-inset ring-line-200" data-product-thumb="foto">'
			: NO_PHOTO) + '</span>';
	}
	function sub(g, p) {
		if (g === 'Tester') return p.kode || 'Dicobakan';
		return (g === 'Purchase' && p.harga ? rp(p.harga) + ' · ' : '') + 'stok ' + sisa(p);
	}
	function stepper(it, p, attr) {
		var btn = 'grid min-h-11 min-w-11 place-items-center text-xl text-ink-700 hover:text-ink-900 active:bg-line-100 disabled:text-line-300 mouse:lg:min-h-9 mouse:lg:min-w-9';
		var name = escapeHtml(shortName(p.nama));
		return '<div class="flex shrink-0 items-center rounded-lg border border-line-300" data-qty-box>'
			+ '<button type="button" class="' + btn + '" ' + attr + '="-1" aria-label="' + (it.qty > 1 ? 'Kurangi ' : 'Hapus ') + name + '">−</button>'
			+ (attr === 'data-qty'
				? '<input type="number" min="1" max="' + Math.max(1, sisa(p)) + '" value="' + it.qty + '" class="w-10 border-0 p-0 text-center text-base font-semibold tabular focus:ring-0" data-item-qty aria-label="Jumlah ' + name + '">'
				: '<span class="w-8 text-center text-base font-semibold tabular" aria-live="polite">' + it.qty + '</span>')
			+ '<button type="button" class="' + btn + '" ' + attr + '="1" aria-label="Tambah ' + name + '"' + (it.qty >= sisa(p) ? ' disabled' : '') + '>+</button></div>';
	}
	function row(g, it) {
		var p = findProduct(it.id), warn = rowProblem(g, it);
		return '<li class="flex items-center gap-3 py-3" data-item-row data-pid="' + p.id + '">'
			+ thumb(p)
			+ '<div class="min-w-0 flex-1"><p class="line-clamp-2 text-base font-medium leading-snug text-ink-900" title="' + escapeHtml((p.kode ? p.kode + ' · ' : '') + p.nama) + '">' + escapeHtml(shortName(p.nama)) + '</p>'
			+ '<p class="text-sm text-ink-600">' + escapeHtml(sub(g, p)) + '</p>'
			+ (warn ? '<p class="text-sm font-medium text-red-700" data-item-note>✕ ' + escapeHtml(warn) + '</p>' : '') + '</div>'
			+ (g === 'Tester' ? '<span class="shrink-0 rounded-md bg-brand-peach-50 px-2 py-1 text-xs font-medium text-brand-peach-800">Dicobakan</span>'
				+ '<button type="button" class="grid min-h-11 min-w-11 shrink-0 place-items-center rounded-md text-ink-600 hover:bg-red-50 hover:text-red-700 mouse:lg:min-h-9 mouse:lg:min-w-9" data-remove-item aria-label="Hapus '
				+ escapeHtml(shortName(p.nama)) + '">' + TRASH + '</button>' : stepper(it, p, 'data-qty')) + '</li>';
	}
	function renderItems() {
		GROUPS.forEach(function (g) {
			var box = $('[data-group="' + g + '"]', form);
			$('[data-rows]', box).innerHTML = items[g].map(function (it) { return row(g, it); }).join('');
			if (g === 'Purchase') $('[data-group-total]', box).textContent = rp(total());
			else $('[data-group-count]', box).textContent = items[g].length ? (g === 'Tester' ? items[g].length + ' produk' : units(g) + ' sample') : '';
			var anyStock = (PRODUCTS[SOURCE[g]] || []).some(function (p) { return !STOCKED[g] || sisa(p) > 0; });
			$('[data-add-item]', box).disabled = !anyStock;
			show($('[data-stock-empty]', box), !anyStock);
		});
	}
	form.addEventListener('click', function (e) {
		var add = e.target.closest('[data-add-item]');
		if (add) return openPicker(add.dataset.addItem);
		var li = e.target.closest('[data-item-row]');
		if (!li) return;
		var g = li.closest('[data-group]').dataset.group, it = entry(g, li.dataset.pid), q = e.target.closest('[data-qty]');
		if (q) setQty(g, it.id, it.qty + parseInt(q.dataset.qty, 10));   // − pada jumlah 1 = hapus (sama dengan lembar pilih produk)
		if (e.target.closest('[data-remove-item]')) setQty(g, it.id, 0);
		if (q) { var again = $('[data-item-row][data-pid="' + it.id + '"] [data-qty="' + q.dataset.qty + '"]', form); if (again && !again.disabled) again.focus(); }
	});
	form.addEventListener('change', function (e) {
		if (!e.target.matches('[data-item-qty]')) return;
		var li = e.target.closest('[data-item-row]'), g = li.closest('[data-group]').dataset.group;
		setQty(g, li.dataset.pid, Math.max(1, parseInt(e.target.value, 10) || 1));
	});

	/* ---- Lembar pilih produk: cari, Tambah / − n + (tester: Pilih / Dipilih). Stok 0 tidak ditampilkan. ---- */
	var picker = document.getElementById('lb-picker'), search = $('[data-picker-search]', picker), list = $('[data-picker-list]', picker), pickGroup = 'Purchase';
	var TITLES = { Purchase: 'Produk dibeli', Tester: 'Tester dicobakan', Sample: 'Sample dibawa pulang' };
	function openPicker(g) {
		pickGroup = g;
		$('[data-picker-title]', picker).textContent = TITLES[g];
		$('[data-picker-sub]', picker).textContent = STOCKED[g] ? 'Stok ' + CONF.toko : '';
		search.value = '';
		renderPicker();
		openModal(picker, { noFocus: COARSE });
	}
	function pickRow(p) {
		var g = pickGroup, it = entry(g, p.id), name = escapeHtml(shortName(p.nama));
		var addCls = 'inline-flex min-h-11 shrink-0 items-center rounded-lg border-2 px-4 text-base font-semibold mouse:lg:min-h-9 mouse:lg:text-sm ';
		var control = g === 'Tester'
			? '<button type="button" class="' + addCls + (it ? 'border-accent bg-brand-pink-50 text-accent-strong' : 'border-line-300 text-ink-900 hover:border-accent') + '" aria-pressed="' + (it ? 'true' : 'false') + '" data-pick-toggle aria-label="' + (it ? 'Batalkan ' : 'Pilih ') + name + '">' + (it ? '✓ Dipilih' : 'Pilih') + '</button>'
			: it ? stepper(it, p, 'data-pick-qty')
				: '<button type="button" class="' + addCls + 'border-line-300 text-accent-strong hover:border-accent hover:bg-brand-pink-50" data-pick-add aria-label="Tambah ' + name + '">Tambah</button>';
		return '<li class="flex items-center gap-3 py-3" data-pick="' + p.id + '">'
			+ '<div class="min-w-0 flex-1"><p class="text-base font-medium leading-snug text-ink-900" title="' + escapeHtml((p.kode ? p.kode + ' · ' : '') + p.nama) + '">' + name + '</p>'
			+ '<p class="text-sm text-ink-600">' + escapeHtml(sub(g, p)) + '</p></div>' + control + '</li>';
	}
	function renderPicker() {
		var g = pickGroup, q = search.value.trim().toLowerCase(), all = PRODUCTS[SOURCE[g]] || [];
		var avail = all.filter(function (p) { return !STOCKED[g] || sisa(p) > 0; });
		var rows = avail.filter(function (p) { return !q || ((p.kode || '') + ' ' + p.nama).toLowerCase().indexOf(q) !== -1; });
		list.innerHTML = rows.map(pickRow).join('') || '<li class="py-8 text-center text-sm text-ink-600">' + (avail.length ? 'Tidak ada produk yang cocok.' : 'Belum ada produk yang bisa dipilih.') + '</li>';
		var note = $('[data-picker-note]', picker);
		note.textContent = STOCKED[g] ? (avail.length < all.length ? 'Produk dengan stok 0 di toko ini tidak bisa dipilih.' : '') : 'Tester yang tercatat habis tidak ditampilkan.';
		show(note, !!note.textContent);
		pickerDone();
	}
	function pickerDone() {
		var g = pickGroup, n = items[g].length;
		$('[data-picker-done]', picker).textContent = 'Selesai' + (n ? ' · ' + n + ' produk' + (g === 'Purchase' && total() ? ' · ' + rp(total()) : '') : '');
	}
	list.addEventListener('click', function (e) {
		var li = e.target.closest('[data-pick]');
		if (!li) return;
		var g = pickGroup, id = li.dataset.pick, it = entry(g, id), b = e.target.closest('[data-pick-add], [data-pick-qty], [data-pick-toggle]');
		if (!b) return;
		var qty = b.hasAttribute('data-pick-toggle') ? (it ? 0 : 1) : (it ? it.qty : 0) + parseInt(b.dataset.pickQty || '1', 10);
		setQty(g, id, qty);
		li.outerHTML = pickRow(findProduct(id));
		pickerDone();
		var fresh = $('[data-pick="' + id + '"]', list);
		var focus = b.dataset.pickQty && $('[data-pick-qty="' + b.dataset.pickQty + '"]:not(:disabled)', fresh);
		(focus || $('button:not(:disabled)', fresh)).focus();
	});
	search.addEventListener('input', renderPicker);
	$('[data-picker-done]', picker).addEventListener('click', function () {
		closeModal(picker);
		var add = $('[data-add-item="' + pickGroup + '"]', form);
		if (add) add.focus({ preventScroll: true });
	});

	/* =================== Langkah 4: follow up, foto, cek sebelum simpan =================== */
	var fuToggle = $('[data-followup-toggle]', form), fu = $('[data-followup]', form), fuDate = $('[data-followup-date]', form);
	function followUp() {
		show(fu, fuToggle.checked);
		var r = $('[data-followup-days]:checked', form);
		fuDate.value = fuToggle.checked && r ? r.value : '';
		if (fuDate.value) showError('tanggal_follow_up', false);
	}
	fuToggle.addEventListener('change', followUp);
	$$('[data-followup-days]', form).forEach(function (r) { r.addEventListener('change', followUp); });

	function renderReview() {
		var rows = {
			customer: form.nama_customer.value.trim() + ' · ' + phone.value.trim() + ' · ' + (customer ? 'customer lama' : 'customer baru'),
			edukasi: topics().join('; '),
		};
		GROUPS.forEach(function (g) {
			rows[g] = items[g].map(function (it) { return shortName(findProduct(it.id).nama) + (g === 'Tester' ? '' : ' ×' + it.qty); }).join(', ')
				+ (g === 'Purchase' && items[g].length ? ' · ' + rp(total()) : '');
		});
		Object.keys(rows).forEach(function (k) {
			var r = $('[data-review-row="' + k + '"]', form);
			show(r, !!rows[k]);
			$('[data-review-value]', r).textContent = rows[k];
		});
	}

	/* =================== Error per isian =================== */
	function showError(name, on, text) {
		var el = $('[data-error="' + name + '"]', form);
		if (el) {
			if (text) el.textContent = text;
			show(el, on);
		}
		var input = $('[name="' + name + '"]', form);
		if (input && input.type !== 'radio' && input.type !== 'hidden') input.classList.toggle('border-red-400', !!on);
		if (name === 'wilayah') {
			['provinsi_kode', 'kabupaten_kode', 'kecamatan_kode'].forEach(function (n) {
				var s = form[n], bad = !!on && !s.value;
				if (s._cb) { s._cb.input.classList.toggle('border-red-400', bad); s._cb.input.setAttribute('aria-invalid', bad ? 'true' : 'false'); }
			});
		}
		return on;
	}
	function checkRadio(name, value) { $$('[name="' + name + '"]', form).forEach(function (r) { r.checked = (r.value === value); }); }
	function radioValue(name) { var r = $('[name="' + name + '"]:checked', form); return r ? r.value : ''; }
	form.addEventListener('input', clearFixed);
	form.addEventListener('change', clearFixed);
	function clearFixed(e) {
		var n = e.target.name;
		if (n === 'no_hp' && digits().length >= 10) showError('no_hp', false);
		if (n === 'nama_customer' && form.nama_customer.value.trim()) showError('nama_customer', false);
		if (n === 'gender' || n === 'tanggal_lahir' || n === 'foto') showError(n, false);
		if (n === 'topik_edukasi' && topics().length) showError('topik_edukasi', false);
	}

	/* =================== Simpan =================== */
	function payload() {
		var data = {
			store_id: form.store_id.value, tanggal: visitDate.value, no_hp: phone.value, nama_customer: form.nama_customer.value, gender: radioValue('gender'),
			tanggal_lahir: form.tanggal_lahir.value, tipe_kulit: radioValue('tipe_kulit'),
			kebutuhan: $$('[name="kebutuhan[]"]:checked', form).map(function (cb) { return cb.value; }),
			skincare_sebelumnya: form.skincare_sebelumnya.value, kebutuhan_lain: form.kebutuhan_lain.value,
			provinsi_kode: form.provinsi_kode.value, kabupaten_kode: form.kabupaten_kode.value, kecamatan_kode: form.kecamatan_kode.value,
			alamat: form.alamat.value, jam_kunjungan: jam.value, topik_edukasi: topics().join('; '),
		};
		if (fuToggle.checked) { data.tanggal_follow_up = fuDate.value; data.catatan_follow_up = form.catatan_follow_up.value; }
		var foto = $('[name=foto]', form);   // foto bersama customer (opsional), sudah dikompres photo-input.js
		if (foto && foto.files.length) data.foto = foto.files[0];
		var n = 0;
		GROUPS.forEach(function (g) {
			items[g].forEach(function (it) {
				data['items[' + n + '][produk_id]'] = it.id;
				data['items[' + n + '][jenis_item]'] = g;
				if (g !== 'Tester') data['items[' + n + '][jumlah]'] = it.qty;
				n++;
			});
		});
		return data;
	}
	/* Langkah dari kesalahan server */
	var ERROR_STEP = { tanggal_follow_up: 4, catatan_follow_up: 4, foto: 4, topik_edukasi: 2, items: 3, skincare_sebelumnya: 2, kebutuhan_lain: 2, tipe_kulit: 2 };
	form.addEventListener('submit', function (e) {
		e.preventDefault();
		if (STEP < 4) { next.click(); return; }   // Enter di isian = Lanjut
		for (var n = 1; n <= 4; n++) if (!validate(n, false)) { go(n); validate(n, true); return; }
		if (window.photoBusy && photoBusy(form)) { showToast('Tunggu sebentar, foto masih diproses.', true); return; }
		if (!jamTouched && visitDate.value === today) setNow();   // "Sekarang" = saat disimpan
		save.disabled = true;
		api('logbook/simpan', payload()).then(function (json) {
			save.disabled = false;
			(json.stock || []).forEach(function (s) { var p = findProduct(s.id); if (p) p.stok = s.sisa; });
			if (json.ok) return saved(json);
			var keys = Object.keys(json.errors || {}), stepOf = function (k) { return ERROR_STEP[k] || (/^items/.test(k) ? 3 : 1); };
			if (json.stock || keys.length) go(json.stock ? 3 : Math.min.apply(null, keys.map(stepOf)));
			if (STEP === 1 && keys.length) openProfile(true);
			keys.forEach(function (k) { showError(/^(provinsi|kabupaten|kecamatan)_kode$/.test(k) ? 'wilayah' : k, true, json.errors[k]); });
			showToast(json.message, true);
		});
	});

	/* ---- Tersimpan: yang terjadi otomatis + Catat customer berikutnya ---- */
	var success = $('[data-success]');
	function saved(json) {
		var t = total(), stock = items.Purchase.concat(items.Sample).map(function (it) { return shortName(findProduct(it.id).nama) + ' ×' + it.qty; });
		var done = [];
		if (stock.length) done.push('Stok ' + CONF.toko + ' dikurangi: ' + stock.join(', '));
		if (fuToggle.checked && fuDate.value) done.push('Follow up WA dijadwalkan ' + tgl(fuDate.value));
		done.push('Masuk Riwayat LogBook' + (items.Purchase.length ? ' dan Laporan Penjualan' : ''));
		$('[data-success-text]', success).textContent = form.nama_customer.value.trim()
			+ ' · ' + (t ? rp(t) : count() + ' produk dicatat') + (visitDate.value < today ? ' · susulan ' + tgl(visitDate.value) : '');
		$('[data-success-auto]', success).innerHTML = done.map(function (d) {
			return '<li class="flex items-start gap-3 py-3"><span class="grid h-6 w-6 shrink-0 place-items-center rounded-full bg-brand-mint-50 text-sm font-bold text-brand-mint-700" aria-hidden="true">✓</span>'
				+ '<span class="min-w-0">' + escapeHtml(d) + '</span></li>';
		}).join('');
		success.dataset.logbookId = json.id;
		show(form, false);
		show($('[data-steps]'), false);
		show(success, true);
		window.markSaved();   // tersimpan: ganti toko tidak perlu konfirmasi
		window.scrollTo({ top: 0, behavior: 'smooth' });
		showToast(json.message);
		$('[data-next]', success).focus({ preventScroll: true });
	}
	$('[data-next]', success).addEventListener('click', function () {
		var keepDate = visitDate.value;
		wilayah.remember();
		phone.value = '';
		lastLookup = '';
		setCustomer(null, '');
		form.reset();
		visitDate.value = keepDate;   // LogBook susulan berturut-turut: tanggal kunjungan tetap
		jamTouched = false;
		setNow();
		wilayah.reset();
		needCount();
		resetTopics();
		collapseAll();
		items = { Purchase: [], Tester: [], Sample: [] };
		renderItems();
		followUp();
		REACHED = 1;
		show(success, false);
		show(form, true);
		show($('[data-steps]'), true);
		go(1);
		phone.focus();
	});

	renderItems();   // keadaan awal (mis. semua produk jual habis)
	refresh();
})();
