/* Form LogBook: customer (cari no HP), profil kulit, item produk, ringkasan & kirim (views/logbook/tambah.php) */
(function () {
	var PRODUCTS = JSON.parse(document.getElementById('logbook-products').textContent);
	var page = document.querySelector('[data-logbook-page]');
	var form = page.querySelector('[data-logbook-form]');

	/* ---- Jam default = sekarang ---- */
	function setNow() {
		var d = new Date();
		form.querySelector('[data-now]').value = String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0');
	}
	setNow();

	/* ---- Tanggal kunjungan: bawaan hari ini (dari server), boleh mundur sampai batas min; tanggal mundur diberi tanda ---- */
	var visitDate = form.querySelector('[data-visit-date]');
	var today = visitDate.max;
	function dateOk() { return !!visitDate.value && visitDate.value >= visitDate.min && visitDate.value <= visitDate.max; }
	function markBackdate() {
		var back = !!visitDate.value && visitDate.value < today;
		form.querySelector('[data-backdate]').classList.toggle('hidden', !back);
		form.querySelector('[data-visit-date-help]').classList.toggle('hidden', back);
		if (dateOk()) showError('tanggal', false);
	}
	visitDate.addEventListener('change', markBackdate);
	visitDate.addEventListener('input', markBackdate);

	/* ---- Pencarian customer dari nomor HP (AJAX) ---- */
	var phone = form.querySelector('[data-phone]');
	var found = form.querySelector('[data-found]');
	var isNew = form.querySelector('[data-new]');
	var lookupTimer = null, lastLookup = '';
	/* sama dengan normalize_hp(): 62… → 0…, nomor lengkap tanpa 0 (8…, 9–12 digit) → 08… */
	function digits() { return phone.value.replace(/\D/g, '').replace(/^62/, '0').replace(/^(8\d{8,11})$/, '0$1'); }
	/* ---- Kunci profil customer lama (fitur 6): nama, gender, tanggal lahir, alamat & wilayah yang sudah terisi tidak bisa diubah BA.
	   Server juga memakai data tersimpan; perbaikan lewat Admin (Data Customer). Ganti ke nomor lain → kunci dibuka & isian dikosongkan. */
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
		form.querySelectorAll('[name="gender"]').forEach(function (r) { r.disabled = !!c && !!c.gender; if (!c && was) r.checked = false; });
		var area = !!c && !!c.kecamatan_kode;
		['provinsi_kode', 'kabupaten_kode', 'kecamatan_kode'].forEach(function (n, i) {
			var s = form[n];
			s.disabled = area || (i > 0 && s.options.length <= 1);
			if (s._cb) s._cb.refresh();
		});
	}
	phone.addEventListener('input', function () {
		clearTimeout(lookupTimer);
		var d = digits();
		if (d.length < 10) { found.classList.add('hidden'); isNew.classList.add('hidden'); isNew.classList.remove('flex'); custHistory.hide(); lastLookup = ''; if (profileLocked) setLocked(null); return; }
		lookupTimer = setTimeout(function () {
			if (d === lastLookup) return;
			lastLookup = d;
			fetch(document.querySelector('meta[name="base-url"]').content + '/logbook/cari_customer?hp=' + encodeURIComponent(d), { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
				.then(function (r) { return r.json(); })
				.then(function (json) {
					if (d !== digits()) return; // input sudah berubah
					var c = json.customer;
					found.classList.toggle('hidden', !c);
					isNew.classList.toggle('hidden', !!c);
					isNew.classList.toggle('flex', !c);
					if (!c && profileLocked) setLocked(null);
					if (c) {
						form.nama_customer.value = c.nama;
						form.alamat.value = c.alamat || '';
						form.tanggal_lahir.value = c.tanggal_lahir || '';
						form.skincare_sebelumnya.value = c.skincare_sebelumnya || '';
						checkRadio('gender', c.gender);
						checkRadio('tipe_kulit', c.tipe_kulit || '');
						// Kebutuhan kulit tidak diisi otomatis (bisa berubah tiap kunjungan): kosongkan, tampilkan yang terakhir sebagai referensi
						form.querySelectorAll('[name="kebutuhan[]"]').forEach(function (cb) { cb.checked = false; });
						var needHint = form.querySelector('[data-need-last]'), k = c.kebutuhan_terakhir;
						var lastAll = k.daftar.concat(k.lain ? ['"' + k.lain + '"'] : []);
						needHint.textContent = lastAll.length ? 'Terakhir' + (k.tanggal ? ' (' + k.tanggal + ')' : '') + ': ' + lastAll.join(', ') + ' — tanyakan lagi, kebutuhan bisa berubah.' : '';
						needHint.classList.toggle('hidden', !lastAll.length);
						form.kebutuhan_lain.value = '';
						form.kebutuhan_lain.dispatchEvent(new Event('input'));
						(c.kecamatan_kode ? wilayah.set(c.provinsi_kode, c.kabupaten_kode, c.kecamatan_kode) : Promise.resolve()).then(function () { if (d === digits()) setLocked(c); });
						showError('nama_customer', false);
						showError('gender', false);
						showError('wilayah', false);
						found.querySelector('[data-found-name]').textContent = c.nama;
						var code = found.querySelector('[data-found-code]'), who = c.identitas || {};
						code.textContent = who.kode || ''; code.href = who.url || '#';
						found.querySelector('[data-found-join]').textContent = [who.bergabung, who.status].filter(Boolean).join(' · ');
						found.querySelector('[data-found-count]').textContent = c.statistik.kunjungan ? '(' + c.statistik.kunjungan + ' kunjungan)' : '';
					}
					custHistory.show(c);
				})
				.catch(function () {});
		}, 300);
	});

	/* ---- Panel riwayat customer lama (repeat customer) ---- */
	var custHistory = (function () {
		var card = page.querySelector('[data-cust-history]');
		var aside = card.parentNode, customerSection = form.querySelector('[data-customer-section]');
		var lg = window.matchMedia('(min-width: 1024px)');
		var SHOW = 3; // kunjungan yang langsung terlihat; sisanya lewat tombol
		// Desktop: di bawah Ringkasan (tombol Simpan tidak bergeser). HP: tepat di bawah Data Customer, bukan di dasar halaman.
		function place() {
			if (lg.matches) { if (card.parentNode !== aside) aside.appendChild(card); }
			else if (card.previousElementSibling !== customerSection) customerSection.insertAdjacentElement('afterend', card);
		}
		place();
		if (lg.addEventListener) lg.addEventListener('change', place);
		// Rupiah ringkas untuk ruang sempit (Rp 3,9 jt / Rp 98 rb); nilai lengkap di title
		function rp(v) {
			return v >= 1e6 ? 'Rp ' + (v / 1e6).toLocaleString('id-ID', { maximumFractionDigits: 1 }) + ' jt'
				: v >= 1e3 ? 'Rp ' + Math.round(v / 1e3).toLocaleString('id-ID') + ' rb' : rupiah(v);
		}
		// Satu baris per jenis produk, ditandai warna yang sama dengan label jenis di seluruh aplikasi
		var JENIS = [['dibeli', 'Beli', 'bg-brand-pink-400'], ['sample', 'Sample', 'bg-brand-cream-500'], ['tester', 'Tester', 'bg-brand-peach-400']];
		function visit(r, i) {
			var lines = JENIS.filter(function (j) { return r[j[0]].length; }).map(function (j) {
				return '<li class="flex gap-1.5"><span class="mt-1 h-2 w-2 shrink-0 rounded-sm ' + j[2] + '" aria-hidden="true"></span>'
					+ '<span class="min-w-0"><span class="font-medium text-ink-900">' + j[1] + ':</span> ' + r[j[0]].map(escapeHtml).join(', ') + '</span></li>';
			});
			var need = r.kebutuhan.concat(r.kebutuhan_lain ? ['"' + r.kebutuhan_lain + '"'] : []);
			var meta = 'BA ' + r.ba + (need.length ? ' · Butuh: ' + need.join(', ') : '') + ' · Edukasi: ' + r.topik;
			return '<li class="py-2' + (i >= SHOW ? ' hidden' : '') + '" data-h-visit>'
				+ '<div class="flex items-baseline justify-between gap-2">'
				+ '<p class="min-w-0 truncate text-sm"><span class="font-semibold text-ink-900">' + escapeHtml(r.tanggal) + '</span> <span class="text-ink-600">· ' + escapeHtml(r.toko) + '</span></p>'
				+ (r.nilai ? '<span class="shrink-0 text-xs font-semibold tabular text-ink-900" title="' + rupiah(r.nilai) + '">' + rp(r.nilai) + '</span>' : '<span class="shrink-0 text-xs text-ink-500">tidak beli</span>')
				+ '</div>'
				+ (lines.length ? '<ul class="mt-1 space-y-0.5 text-xs text-ink-700">' + lines.join('') + '</ul>' : '')
				+ '<p class="mt-0.5 line-clamp-2 text-xs text-ink-600" title="' + escapeHtml(meta) + '">' + escapeHtml(meta) + '</p></li>';
		}
		var toggle = card.querySelector('[data-h-toggle]');
		toggle.addEventListener('click', function () {
			var open = toggle.getAttribute('aria-expanded') !== 'true';
			card.querySelectorAll('[data-h-visit]').forEach(function (li, i) { if (i >= SHOW) li.classList.toggle('hidden', !open); });
			toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
			toggle.textContent = open ? 'Tampilkan lebih sedikit' : toggle.dataset.more;
		});
		return {
			show: function (c) {
				card.classList.toggle('hidden', !c);
				if (!c) { form.querySelector('[data-need-last]').classList.add('hidden'); return; }
				var s = c.statistik;
				card.querySelector('[data-h-sub]').textContent = c.nama + (s.pertama ? ' · customer sejak ' + s.pertama : '');
				card.querySelector('[data-h-kunjungan]').textContent = s.kunjungan + '×';
				var bel = card.querySelector('[data-h-belanja]');
				bel.textContent = rp(s.belanja);
				bel.title = rupiah(s.belanja);
				card.querySelector('[data-h-terakhir]').textContent = s.terakhir || '—';
				// Profil kulit terakhir — tipe kulit sudah terisi di form, kebutuhan ditanyakan ulang
				var k = c.kebutuhan_terakhir;
				card.querySelector('[data-h-profil]').innerHTML = '<p><span class="font-medium text-ink-900">Tipe kulit:</span> ' + escapeHtml(c.tipe_kulit || 'belum diketahui') + '</p>'
					+ '<p><span class="font-medium text-ink-900">Kebutuhan terakhir' + (k.tanggal ? ' (' + escapeHtml(k.tanggal) + ')' : '') + ':</span> '
					+ (k.daftar.length || k.lain ? escapeHtml(k.daftar.concat(k.lain ? ['"' + k.lain + '"'] : []).join(', ')) : 'belum dicatat') + '</p>';
				// Sering dibeli (maks. 3) + "Beli lagi" bila stoknya ada di toko ini
				var fav = c.favorit.slice(0, 3);
				card.querySelector('[data-h-fav-wrap]').classList.toggle('hidden', !fav.length);
				card.querySelector('[data-h-fav]').innerHTML = fav.map(function (f) {
					var p = findProduct(f.id), ada = p && p.stok > 0;
					return '<li class="flex items-center gap-2 text-sm">'
						+ '<span class="min-w-0 flex-1"><span class="block truncate font-medium text-ink-900" title="' + escapeHtml(f.kode + ' · ' + f.nama) + '">' + escapeHtml(f.nama) + '</span>'
						+ '<span class="block text-xs text-ink-600">' + f.kali + '× dibeli · terakhir ' + escapeHtml(f.terakhir) + '</span></span>'
						+ (ada
							? '<button type="button" class="inline-flex min-h-11 mouse:lg:min-h-9 shrink-0 items-center rounded-md border border-line-300 px-2.5 text-sm font-medium text-accent-strong hover:border-accent hover:bg-brand-pink-50" data-buy-again="' + f.id + '" aria-label="Beli lagi ' + escapeHtml(f.nama) + '">+ Beli lagi</button>'
							: '<span class="shrink-0 text-xs text-ink-500">Stok habis</span>')
						+ '</li>';
				}).join('');
				card.querySelector('[data-h-list]').innerHTML = c.riwayat.map(visit).join('') || '<li class="py-2 text-sm text-ink-600">Belum ada LogBook untuk customer ini.</li>';
				var extra = c.riwayat.length - SHOW;
				toggle.dataset.more = 'Tampilkan ' + extra + ' kunjungan lagi';
				toggle.textContent = toggle.dataset.more;
				toggle.setAttribute('aria-expanded', 'false');
				toggle.classList.toggle('hidden', extra <= 0);
				toggle.classList.toggle('inline-flex', extra > 0);
				card.querySelector('[data-h-more]').textContent = s.kunjungan > c.riwayat.length ? c.riwayat.length + ' kunjungan terakhir dari total ' + s.kunjungan + '.' : '';
			},
			hide: function () { card.classList.add('hidden'); form.querySelector('[data-need-last]').classList.add('hidden'); },
			focus: function () { card.scrollIntoView({ behavior: 'smooth', block: 'start' }); card.focus({ preventScroll: true }); }
		};
	})();
	found.querySelector('[data-show-history]').addEventListener("click", function () { custHistory.focus(); });
	page.querySelector('[data-cust-history]').addEventListener('click', function (e) {
		var b = e.target.closest('[data-buy-again]');
		if (!b) return;
		// Tambah ke "Produk Dibeli"; bila sudah ada, jumlahnya ditambah 1
		var rowsEl = form.querySelector('[data-group="Purchase"] [data-rows]');
		var existing = [].filter.call(rowsEl.querySelectorAll('[data-item-product]'), function (s) { return s.value === b.dataset.buyAgain; })[0];
		if (existing) {
			var q = existing.closest('[data-item-row]').querySelector('[data-item-qty]');
			q.value = (parseInt(q.value, 10) || 0) + 1;
		} else {
			addRow('Purchase', b.dataset.buyAgain);
		}
		update();
		showToast('Ditambahkan ke Produk Dibeli.');
	});

	/* ---- Penghitung karakter "kebutuhan lain" ---- */
	form.kebutuhan_lain.addEventListener('input', function () {
		form.querySelector('[data-need-count]').textContent = form.kebutuhan_lain.value.length + '/255';
	});

	/* ---- Chip topik ---- */
	form.querySelectorAll('[data-topic]').forEach(function (chip) {
		chip.addEventListener('click', function () {
			var ta = form.topik_edukasi;
			ta.value = ta.value ? ta.value.replace(/\s*$/, '') + '; ' + chip.dataset.topic : chip.dataset.topic;
			showError('topik_edukasi', false);
			ta.focus();
		});
	});

	/* ---- Baris produk ---- */
	// Tester: tanpa qty (hanya "dicobakan"). Produk dibeli & sample (fitur 4): qty maksimal = stok toko ini;
	// yang stoknya 0 tidak bisa dipilih (mencegah stok minus — diisi lewat surat permohonan / Admin di halaman Stok).
	var tpl = form.querySelector('[data-row-template]');
	var problem = '';
	var STOCKED = { Purchase: 'Jual', Sample: 'Sample' };
	function sisa(p) { return p && p.stok > 0 ? p.stok : 0; }
	function optionsFor(groupKey) {
		var list = (PRODUCTS[form.querySelector('[data-group="' + groupKey + '"]').dataset.source] || []).slice();
		if (STOCKED[groupKey]) list.sort(function (a, b) { return (sisa(b) > 0) - (sisa(a) > 0); }); // yang ada stoknya dulu
		return '<option value="">Pilih produk…</option>' + list.map(function (p) {
			var label = (p.kode ? p.kode + ' · ' : '') + p.nama, extra = '', off = '';
			if (STOCKED[groupKey]) {
				extra = sisa(p) > 0 ? (groupKey === 'Purchase' && p.harga ? ' — ' + rupiah(p.harga) : '') + ' · stok ' + sisa(p) : ' — stok habis';
				off = sisa(p) > 0 ? '' : ' disabled data-habis';
			}
			return '<option value="' + p.id + '"' + off + '>' + escapeHtml(label + extra) + '</option>';
		}).join('');
	}
	// Foto produk terpilih di samping pilihan (migrasi 056) — tanpa foto: kotak ikon bawaan dari template
	var NO_PHOTO = tpl.content.querySelector('[data-item-thumb]').innerHTML;
	function setThumb(row) {
		var p = findProduct(row.querySelector('[data-item-product]').value), box = row.querySelector('[data-item-thumb]');
		if (!p || !p.foto) { box.innerHTML = NO_PHOTO; return; }
		box.innerHTML = '<img src="' + escapeHtml(p.foto) + '" alt="" decoding="async" class="h-11 w-11 shrink-0 rounded-md bg-line-100 object-cover ring-1 ring-inset ring-line-200" data-product-thumb="foto">';
	}
	form.addEventListener('change', function (e) { if (e.target.matches('[data-item-product]')) setThumb(e.target.closest('[data-item-row]')); });
	function addRow(groupKey, pid) {
		var group = form.querySelector('[data-group="' + groupKey + '"]');
		var row   = tpl.content.firstElementChild.cloneNode(true);
		var sel   = row.querySelector('[data-item-product]');
		sel.innerHTML = optionsFor(groupKey);
		if (groupKey === 'Tester') {
			var box = row.querySelector('[data-qty-box]');
			box.outerHTML = '<span class="shrink-0 rounded-md bg-brand-peach-50 px-2 py-1 text-xs font-medium text-brand-peach-800">Dicobakan</span>';
		}
		group.querySelector('[data-rows]').appendChild(row);
		if (pid) sel.value = String(pid);
		setThumb(row);
		if (!pid) sel.focus();
		update();
	}
	/** Pilihan produk dibeli & sample diperbarui setelah stok berubah (simpan berhasil / ditolak server) — pilihan yang ada dipertahankan */
	function refreshPurchaseOptions() {
		Object.keys(STOCKED).forEach(function (key) {
			form.querySelectorAll('[data-group="' + key + '"] [data-item-product]').forEach(function (sel) {
				var v = sel.value;
				sel.innerHTML = optionsFor(key);
				sel.value = v;
			});
		});
		update();
	}
	// Produk dibeli / sample: satu baris per produk (produk di baris lain dikunci), jumlah maksimal = stok toko ini
	function checkStock(groupKey) {
		var group = form.querySelector('[data-group="' + groupKey + '"]'), what = groupKey === 'Sample' ? 'sample' : 'produk dibeli', good = true;
		var rows = [].slice.call(group.querySelectorAll('[data-item-row]'));
		var chosen = rows.map(function (r) { return r.querySelector('[data-item-product]').value; });
		rows.forEach(function (row, i) {
			var sel  = row.querySelector('[data-item-product]');
			var p    = findProduct(sel.value);
			var note = row.querySelector('[data-item-note]');
			var qtyEl = row.querySelector('[data-item-qty]');
			[].forEach.call(sel.options, function (o) {
				if (o.value) o.disabled = o.hasAttribute('data-habis') || (chosen.indexOf(o.value) !== -1 && chosen.indexOf(o.value) !== i);
			});
			row.classList.remove('border-red-300');
			note.className = 'mt-1.5 hidden text-xs';
			if (!p) { qtyEl.removeAttribute('max'); return; }
			var max = sisa(p);
			qtyEl.max = Math.max(1, max);
			note.classList.remove('hidden');
			if (max <= 0) {
				row.classList.add('border-red-300'); note.classList.add('text-red-700');
				note.textContent = '✕ Stok ' + p.nama + ' di toko ini habis — hapus baris ini.';
				good = false; problem = problem || 'Ada ' + what + ' yang stoknya habis.';
			} else if (rowQty(row) > max) {
				row.classList.add('border-red-300'); note.classList.add('text-red-700');
				note.textContent = '✕ Stok di toko ini tinggal ' + max + ' ' + p.satuan + '.';
				good = false; problem = problem || 'Jumlah ' + what + ' melebihi stok toko.';
			} else {
				note.classList.add('text-ink-600');
				note.textContent = 'Stok di toko ini ' + max + ' ' + p.satuan + (rowQty(row) === max ? ' — sudah jumlah maksimal.' : '.');
			}
		});
		// Semua produk jenis ini habis → tidak bisa menambah baris
		var anyStock = (PRODUCTS[STOCKED[groupKey]] || []).some(function (p) { return sisa(p) > 0; });
		group.querySelector('[data-add-item]').disabled = !anyStock;
		group.querySelector('[data-stock-empty]').classList.toggle('hidden', anyStock);
		return good;
	}
	form.querySelectorAll('[data-add-item]').forEach(function (btn) {
		btn.addEventListener('click', function () { addRow(btn.dataset.addItem); });
	});
	form.addEventListener('click', function (e) {
		var q = e.target.closest('[data-qty]');
		if (q) {
			var input = q.parentNode.querySelector('[data-item-qty]');
			var max = input.max ? parseInt(input.max, 10) : Infinity;
			input.value = Math.min(max, Math.max(1, (parseInt(input.value, 10) || 1) + parseInt(q.dataset.qty, 10)));
			update();
		}
		var rm = e.target.closest('[data-remove-item]');
		if (rm) { rm.closest('[data-item-row]').remove(); update(); }
	});
	form.addEventListener('change', update);
	form.addEventListener('input', function (e) { if (e.target.matches('[data-item-qty]')) update(); });

	function findProduct(id) {
		for (var k in PRODUCTS) for (var i = 0; i < PRODUCTS[k].length; i++) if (String(PRODUCTS[k][i].id) === String(id)) return PRODUCTS[k][i];
		return null;
	}
	function rupiah(v) { return 'Rp ' + Math.round(v).toLocaleString('id-ID'); }
	function rowQty(row) {
		var el = row.querySelector('[data-item-qty]');
		return el ? (parseInt(el.value, 10) || 0) : null; // null = Tester (tanpa qty)
	}

	/** Hitung ringkasan, cek tester ganda & stok produk dibeli. Return false bila ada yang harus diperbaiki (alasan di `problem`). */
	function update() {
		var sums = { Tester: 0, Sample: 0, Purchase: 0 };
		var testers = {}, ok = true, nilai = 0;
		problem = '';
		form.querySelectorAll('[data-group]').forEach(function (g) {
			g.querySelectorAll('[data-item-row]').forEach(function (row) {
				var pid = row.querySelector('[data-item-product]').value;
				if (!pid) return;
				if (g.dataset.group === 'Tester') { sums.Tester++; return; }
				var qty = rowQty(row);
				sums[g.dataset.group] += qty;
				if (g.dataset.group === 'Purchase') { var pp = findProduct(pid); nilai += qty * (pp && pp.harga ? pp.harga : 0); }
			});
		});
		Object.keys(sums).forEach(function (k) { form.querySelector('[data-sum="' + k + '"]').textContent = sums[k]; });
		form.querySelector('[data-sum-nilai]').textContent = rupiah(nilai);

		// Tester yang sama tidak perlu dipilih dua kali
		form.querySelectorAll('[data-group="Tester"] [data-item-row]').forEach(function (row) {
			var pid  = row.querySelector('[data-item-product]').value;
			var note = row.querySelector('[data-item-note]');
			var dup  = !!(pid && testers[pid]);
			if (pid) testers[pid] = true;
			row.classList.toggle('border-red-300', dup);
			note.classList.toggle('hidden', !dup);
			note.classList.toggle('text-red-600', dup);
			if (dup) { note.textContent = '✕ Tester ini sudah dipilih.'; ok = false; problem = problem || 'Tester yang sama dipilih dua kali.'; }
		});

		if (!checkStock('Purchase')) ok = false;
		if (!checkStock('Sample')) ok = false;
		return ok;
	}
	update(); // keadaan awal (mis. semua produk jual habis)

	/* ---- Follow-up ---- */
	var fuToggle = form.querySelector('[data-followup-toggle]');
	var fu = form.querySelector('[data-followup]');
	fuToggle.addEventListener('change', function () {
		fu.classList.toggle('hidden', !fuToggle.checked);
		fu.classList.toggle('grid', fuToggle.checked);
		form.tanggal_follow_up.required = fuToggle.checked;
	});

	/* ---- Error per field ---- */
	function showError(name, show, text) {
		var el = form.querySelector('[data-error="' + name + '"]');
		if (el) {
			if (text) el.textContent = text;
			el.classList.toggle('hidden', !show);
		}
		var input = form.querySelector('[name="' + name + '"]');
		if (input && input.type !== 'radio') input.classList.toggle('border-red-400', !!show);
		if (name === 'wilayah') {
			['provinsi_kode', 'kabupaten_kode', 'kecamatan_kode'].forEach(function (n) {
				var s = form[n];
				var bad = !!show && !s.value;
				if (s._cb) { s._cb.input.classList.toggle('border-red-400', bad); s._cb.input.setAttribute('aria-invalid', bad ? 'true' : 'false'); }
			});
		}
		return show;
	}
	function checkRadio(name, value) {
		form.querySelectorAll('[name="' + name + '"]').forEach(function (r) { r.checked = (r.value === value); });
	}
	function radioValue(name) {
		var r = form.querySelector('[name="' + name + '"]:checked');
		return r ? r.value : '';
	}

	/* ---- Wilayah berantai: provinsi → kabupaten/kota → kecamatan (data dari server, di-cache) ---- */
	var wilayah = (function () {
		var base = document.querySelector('meta[name="base-url"]').content + '/wilayah/';
		var cache = {};
		var prov = form.provinsi_kode, kab = form.kabupaten_kode, kec = form.kecamatan_kode;
		function load(url) {
			if (!cache[url]) {
				cache[url] = fetch(base + url, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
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
		function clear(select, label) { fill(select, [], label); }
		function loadKab(p) {
			clear(kab, 'Pilih kota/kabupaten'); clear(kec, 'Pilih kecamatan');
			return p ? load('kabupaten/' + p).then(function (items) { if (prov.value === p) fill(kab, items, 'Pilih kota/kabupaten'); }) : Promise.resolve();
		}
		function loadKec(k) {
			clear(kec, 'Pilih kecamatan');
			return k ? load('kecamatan/' + k).then(function (items) { if (kab.value === k) fill(kec, items, 'Pilih kecamatan'); }) : Promise.resolve();
		}
		prov.addEventListener('change', function () { loadKab(prov.value); });
		kab.addEventListener('change', function () { loadKec(kab.value); });
		kec.addEventListener('change', function () { if (kec.value) showError('wilayah', false); });
		return {
			/** Pilih wilayah lengkap secara berurutan (isi otomatis customer lama) */
			set: function (p, k, c) {
				prov.value = p; if (prov._cb) prov._cb.refresh();
				return loadKab(p).then(function () {
					kab.value = k; if (kab._cb) kab._cb.refresh();
					return loadKec(k);
				}).then(function () { kec.value = c || ''; if (kec._cb) kec._cb.refresh(); });
			},
			valid: function () { return !!(prov.value && kab.value && kec.value); },
		};
	})();
	form.addEventListener('input', clearFixed);
	form.addEventListener('change', clearFixed);
	function clearFixed(e) {
		var n = e.target.name;
		if (n === 'no_hp' && digits().length >= 10) showError('no_hp', false);
		if (n === 'nama_customer' && form.nama_customer.value.trim()) showError('nama_customer', false);
		if (n === 'gender') showError('gender', false);
		if (n === 'tanggal_lahir') showError('tanggal_lahir', false);
		if (n === 'topik_edukasi' && form.topik_edukasi.value.trim()) showError('topik_edukasi', false);
		if (e.target.matches('[data-item-product]') && e.target.value) showError('items', false);
		if (n === 'foto') showError('foto', false);
	}

	/* ---- Simpan ke server ---- */
	form.addEventListener('submit', function (e) {
		e.preventDefault();
		var bad = false;
		bad = showError('no_hp', digits().length < 10) || bad;
		bad = showError('nama_customer', !form.nama_customer.value.trim()) || bad;
		bad = showError('gender', !radioValue('gender')) || bad;
		bad = showError('tanggal_lahir', !!form.tanggal_lahir.value && form.tanggal_lahir.value > form.tanggal_lahir.max) || bad;
		bad = showError('wilayah', !wilayah.valid()) || bad;
		bad = showError('topik_edukasi', !form.topik_edukasi.value.trim()) || bad;
		bad = showError('tanggal', !dateOk()) || bad;

		var payload = {
			store_id: form.store_id.value, tanggal: visitDate.value, no_hp: phone.value, nama_customer: form.nama_customer.value, gender: radioValue('gender'),
			tanggal_lahir: form.tanggal_lahir.value, tipe_kulit: radioValue('tipe_kulit'),
			kebutuhan: [].map.call(form.querySelectorAll('[name="kebutuhan[]"]:checked'), function (cb) { return cb.value; }),
			skincare_sebelumnya: form.skincare_sebelumnya.value, kebutuhan_lain: form.kebutuhan_lain.value,
			provinsi_kode: form.provinsi_kode.value, kabupaten_kode: form.kabupaten_kode.value, kecamatan_kode: form.kecamatan_kode.value,
			alamat: form.alamat.value, jam_kunjungan: form.jam_kunjungan.value, topik_edukasi: form.topik_edukasi.value
		};
		if (fuToggle.checked) {
			payload.tanggal_follow_up = form.tanggal_follow_up.value;
			payload.catatan_follow_up = form.catatan_follow_up.value;
		}
		var foto = form.querySelector('[name=foto]');   // foto bersama customer (opsional), sudah dikompres photo-input.js
		if (foto && foto.files.length) payload.foto = foto.files[0];
		var n = 0;
		form.querySelectorAll('[data-group]').forEach(function (g) {
			g.querySelectorAll('[data-item-row]').forEach(function (row) {
				var pid = row.querySelector('[data-item-product]').value;
				if (!pid) return;
				payload['items[' + n + '][produk_id]'] = pid;
				payload['items[' + n + '][jenis_item]'] = g.dataset.group;
				if (g.dataset.group !== 'Tester') payload['items[' + n + '][jumlah]'] = rowQty(row);
				n++;
			});
		});
		bad = showError('items', n === 0) || bad;
		if (fuToggle.checked && !form.tanggal_follow_up.value) { form.tanggal_follow_up.reportValidity(); bad = true; }
		if (!update()) { bad = true; showToast(problem, true); }
		if (window.photoBusy && photoBusy(form)) { bad = true; showToast('Tunggu sebentar, foto masih diproses.', true); }
		if (bad) {
			var first = form.querySelector('[data-error]:not(.hidden), .border-red-300');
			if (first) first.scrollIntoView({ behavior: 'smooth', block: 'center' });
			return;
		}

		var btns = form.querySelectorAll('[type=submit]');
		btns.forEach(function (b) { b.disabled = true; });
		api('logbook/simpan', payload).then(function (json) {
			btns.forEach(function (b) { b.disabled = false; });
			if (!json.ok) {
				// Stok berubah sejak form dibuka (mis. terjual BA lain) → perbarui pilihan & tandai barisnya
				if (json.stock) {
					json.stock.forEach(function (s) { var p = findProduct(s.id); if (p) p.stok = s.sisa; });
					refreshPurchaseOptions();
				}
				Object.keys(json.errors || {}).forEach(function (k) {
					var key = /^(provinsi|kabupaten|kecamatan)_kode$/.test(k) ? 'wilayah' : k;
					showError(key, true, json.errors[k]);
				});
				showToast(json.message, true);
				return;
			}
			// Perbarui stok lokal sesuai hasil server (produk yang habis tidak bisa dipilih untuk customer berikutnya)
			(json.stock || []).forEach(function (s) { var p = findProduct(s.id); if (p) p.stok = s.sisa; });
			refreshPurchaseOptions();
			var lines = [];
			var success = page.querySelector('[data-success]');
			var picker = document.querySelector('[data-store-name]'), toko = picker ? picker.textContent.trim() : '';
			var tgl = visitDate.value < today ? new Date(visitDate.value + 'T00:00:00').toLocaleDateString('id-ID', { day: 'numeric', month: 'short' }) + ' ' : '';
			success.querySelector('[data-success-text]').textContent = '#' + json.id + ' · ' + form.nama_customer.value + ' · ' + tgl + form.jam_kunjungan.value
				+ (toko ? ' · ' + toko : '') + ' · ' + n + ' produk dicatat.';
			success.querySelector('[data-success-stock]').innerHTML = lines.join('');
			form.classList.add('hidden');
			success.classList.remove('hidden');
			window.markSaved(); // sudah tersimpan: ganti toko tidak perlu konfirmasi
			window.scrollTo({ top: 0, behavior: 'smooth' });
			showToast(json.message);
		});
	});

	page.querySelector('[data-next]').addEventListener('click', function () {
		var keepProv = form.provinsi_kode.value, keepKab = form.kabupaten_kode.value, keepDate = visitDate.value;
		if (profileLocked) setLocked(null);
		form.reset();
		visitDate.value = keepDate;   // LogBook susulan berturut-turut: tanggal kunjungan tetap
		markBackdate();
		form.kebutuhan_lain.dispatchEvent(new Event('input')); // penghitung karakter kembali 0
		wilayah.set(keepProv, keepKab, '');
		form.querySelectorAll('[data-rows]').forEach(function (r) { r.innerHTML = ''; });
		found.classList.add('hidden');
		isNew.classList.add('hidden');
		custHistory.hide();
		form.querySelector('[data-need-last]').classList.add('hidden');
		fu.classList.add('hidden');
		fu.classList.remove('grid');
		lastLookup = '';
		setNow();
		update();
		page.querySelector('[data-success]').classList.add('hidden');
		form.classList.remove('hidden');
		phone.focus();
	});
})();
