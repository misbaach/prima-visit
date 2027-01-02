/* Buat surat permohonan: baris produk, cek stok produk jual, tanda tangan pemohon (views/permohonan/buat.php) */
document.addEventListener("DOMContentLoaded", function () {
	var DATA = JSON.parse(document.getElementById('permohonan-buat-data').textContent);
	var PRODUCTS = DATA.products;
	var STOK = DATA.stok; // stok produk jual & sample saat ini: { toko: { produk: stok } }
	var STOCKED = ['Jual', 'Sample'];
	var TERSEDIA = DATA.tersedia; // On Available stok TL kota toko: { toko: { produk: tersedia } } — toko tanpa TL tidak ada
	var form = document.querySelector('[data-request-form]');
	var tpl = document.querySelector('[data-row-template]');
	var testerTpl = document.querySelector('[data-tester-template]');
	var seq = 0;

	// Sample & Tester dari stok TL: jumlah tersedia, atau null bila toko ini tidak lewat stok TL
	function free(key, id) {
		var t = TERSEDIA[form.store_id.value];
		return key === 'Jual' || !t ? null : (t[id] || 0);
	}
	function chosen(group, except) {
		return Array.prototype.map.call(group.querySelectorAll('[data-product]'), function (s) { return s === except ? '' : s.value; }).filter(Boolean);
	}
	// Produk yang sudah dipilih di baris lain grup yang sama tidak bisa dipilih lagi
	function refresh() {
		var total = 0, qty = 0;
		form.querySelectorAll('[data-group]').forEach(function (group) {
			var sels = group.querySelectorAll('[data-product]');
			sels.forEach(function (sel) {
				var taken = chosen(group, sel);
				Array.prototype.forEach.call(sel.options, function (o) { if (o.value) o.disabled = taken.indexOf(o.value) !== -1 || free(group.dataset.group, o.value) === 0; });
				var n = sel.value ? free(group.dataset.group, sel.value) : null, q = sel.closest('[data-item]').querySelector('[data-qty]');
				q.max = n === null ? 9999 : n;
				if (n && +q.value > n) q.value = n;
			});
			group.querySelector('[data-empty]').classList.toggle('hidden', sels.length > 0);
			group.querySelector('[data-add]').disabled = !PRODUCTS[group.dataset.group].length || sels.length >= PRODUCTS[group.dataset.group].length;
			total += sels.length;
			group.querySelectorAll('[data-qty]').forEach(function (q) { qty += parseInt(q.value, 10) || 0; });
		});
		form.querySelector('[data-summary]').textContent = total ? total + ' produk · ' + qty.toLocaleString('id-ID') + ' unit diminta' : 'Belum ada produk dipilih.';
		attachments();
	}
	// Lampiran wajib mengikuti jenis produk: Produk Jual → foto surat manual; Sample → satu foto kondisi; tiap Tester → foto wadah lamanya
	// (kecuali alasan "Baru"). Lampiran yang tidak wajib disembunyikan & dinonaktifkan (tidak ikut terkirim).
	function attachments() {
		var jual = !!form.querySelector('[data-group="Jual"] [data-item]');
		var sample = !!form.querySelector('[data-group="Sample"] [data-item]');
		[['lampiran_surat', jual], ['lampiran_kondisi', sample]].forEach(function (a) {
			var field = form.querySelector('[data-attach="' + a[0] + '"]');
			field.classList.toggle('hidden', !a[1]);
			field.querySelector('[data-photo-input]').disabled = !a[1];
		});
		form.querySelector('[data-attach-empty]').classList.toggle('hidden', jual || sample || !!form.querySelector('[data-group="Tester"] [data-item]'));
		form.querySelectorAll('[data-tester-extra]').forEach(function (extra) {
			var need = extra.querySelector('[data-tester-reason]').value !== 'Baru', photo = extra.querySelector('[data-tester-photo]');
			photo.classList.toggle('hidden', !need);
			photo.querySelector('[data-photo-input]').disabled = !need;
		});
	}
	function missingAttachments() {
		var missing = {};
		form.querySelectorAll('[data-attach]:not(.hidden) [data-photo-input]').forEach(function (input) {
			if (!input.files.length) missing[input.name] = input.closest('[data-attach]').dataset.missing;
		});
		return missing;
	}
	// Label pilihan produk; produk jual & sample ditambah stok saat ini di toko yang dipilih
	function label(key, p) {
		var n = free(key, p.id), tl = n === null ? '' : n > 0 ? 'tersedia di TL ' + n : 'habis di TL';
		var t = (p.kode ? p.kode + ' · ' : '') + p.nama + ' (' + p.satuan + ')';
		if (STOCKED.indexOf(key) === -1) return t + (tl && ' — ' + tl);
		if (!form.store_id.value) return t + ' — pilih toko untuk melihat stok';
		var s = (STOK[form.store_id.value] || {})[p.id];
		return t + (s === undefined ? ' — belum ada stok di toko ini' : s > 0 ? ' — stok saat ini ' + s : ' — stok habis') + (tl && ', ' + tl);
	}
	function stockNote(row) {
		var note = row.querySelector('[data-stock-note]'), id = row.querySelector('[data-product]').value, key = row.closest('[data-group]').dataset.group;
		var p = PRODUCTS[key].filter(function (x) { return String(x.id) === id; })[0], n = p ? free(key, p.id) : null;
		var stocked = STOCKED.indexOf(key) !== -1;
		note.classList.toggle('hidden', !p || !form.store_id.value || (!stocked && n === null));
		if (!p || !form.store_id.value) return;
		var s = (STOK[form.store_id.value] || {})[p.id], b = function (v) { return '<b class="font-semibold text-ink-900">' + v + ' ' + escapeHtml(p.satuan) + '</b>'; };
		note.innerHTML = [!stocked ? '' : s === undefined ? 'Belum ada stok produk ini di toko terpilih.' : s > 0 ? 'Stok saat ini di toko: ' + b(s)
			: '<span class="font-medium text-red-700">Stok di toko habis</span>', n === null ? '' : 'Tersedia di Team Leader: ' + b(n)].filter(Boolean).join(' · ');
	}
	// Ganti toko → angka stok toko & stok TL di semua pilihan ikut diperbarui (pilihan yang sudah dipilih tetap)
	form.store_id.addEventListener('change', function () {
		Object.keys(PRODUCTS).forEach(function (key) {
			form.querySelectorAll('[data-group="' + key + '"] [data-product]').forEach(function (sel) {
				[].forEach.call(sel.options, function (o) {
					var p = (PRODUCTS[key] || []).filter(function (x) { return String(x.id) === o.value; })[0];
					if (p) o.textContent = label(key, p);
				});
			});
			form.querySelectorAll('[data-group="' + key + '"] [data-item]').forEach(stockNote);
		});
	});
	/** @param {string} key  @param {number} [pid] produk terisi otomatis  @param {number} [qty] */
	function addRow(key, pid, qty) {
		var group = form.querySelector('[data-group="' + key + '"]');
		var row = tpl.content.firstElementChild.cloneNode(true);
		var i = seq++;
		var sel = row.querySelector('[data-product]');
		sel.name = 'items[' + i + '][produk_id]';
		sel.setAttribute('aria-label', 'Produk ' + (key === 'Jual' ? 'jual' : key.toLowerCase()));
		sel.innerHTML = '<option value="">Pilih produk…</option>' + PRODUCTS[key].map(function (p) {
			return '<option value="' + p.id + '">' + escapeHtml(label(key, p)) + '</option>';
		}).join('');
		// Stok toko (jual & sample) & tersedia di TL (sample & tester) juga tampil di bawah baris (teks pilihan terpotong di HP)
		row.insertAdjacentHTML('beforeend', '<p class="col-span-12 -mt-1 hidden text-xs text-ink-600" data-stock-note></p>');
		// Tester: alasan + foto wadah lama per baris
		if (key === 'Tester') {
			row.insertAdjacentHTML('beforeend', testerTpl.innerHTML.replace(/__i__/g, i));
			window.photoField(row.querySelector('[data-photo-field]'));
		}
		row.querySelector('[data-qty]').name = 'items[' + i + '][jumlah]';
		row.querySelector('[data-note]').name = 'items[' + i + '][catatan]';
		group.querySelector('[data-rows]').appendChild(row);
		if (pid) { sel.value = String(pid); row.querySelector('[data-qty]').value = qty || 1; stockNote(row); }
		refresh();
		if (!pid) sel.focus();
	}

	form.addEventListener('click', function (e) {
		var add = e.target.closest('[data-add]');
		if (add) addRow(add.dataset.add);
		var rm = e.target.closest('[data-remove]');
		if (rm) { rm.closest('[data-item]').remove(); refresh(); }
	});
	form.addEventListener('change', function (e) {
		refresh();
		var row = e.target.closest && e.target.closest('[data-item]');
		if (row && e.target.matches('[data-product]')) stockNote(row);
	});
	form.addEventListener('input', function (e) { if (e.target.matches('[data-qty]')) refresh(); });
	// Isi otomatis dari Stok Toko / dashboard (?isi=Jual|Sample): produk menipis / habis + jumlah usulan
	if (DATA.prefill.jenis) DATA.prefill.items.forEach(function (it) { addRow(DATA.prefill.jenis, it.id, it.qty); });
	form.addEventListener('ajax:before', function (e) {
		if (!form.querySelector('[data-item]')) { e.preventDefault(); showToast('Tambahkan minimal satu produk yang diminta.', true); return; }
		var mixed = form.querySelector('[data-group="Jual"] [data-item]') && form.querySelector('[data-group="Sample"] [data-item], [data-group="Tester"] [data-item]');
		if (mixed && TERSEDIA[form.store_id.value]) { e.preventDefault(); showToast('Ajukan Produk Jual di surat tersendiri: Sample & Tester kini diminta dari stok Team Leader.', true); return; }
		if (photoBusy(form)) { e.preventDefault(); showToast('Tunggu sebentar, foto lampiran masih diproses.', true); return; }
		var missing = missingAttachments();
		if (Object.keys(missing).length) { e.preventDefault(); showFieldErrors(form, missing); showToast(missing[Object.keys(missing)[0]], true); return; }
		if (!hasSign) {
			e.preventDefault();
			signErr.classList.remove('hidden');
			signBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
			signBtn.focus({ preventScroll: true });
		}
	});
	refresh();

	/* ---- Tanda tangan pemohon (digambar di modal, disimpan ke akun tanpa meninggalkan form) ---- */
	var hasSign = DATA.hasSign;
	var signBox = document.querySelector('[data-my-sign]'), signErr = signBox.querySelector('[data-my-sign-error]'), signBtn = signBox.querySelector('[data-my-sign-btn]');
	var signModal = document.getElementById('my-sign-modal'), signForm = signModal.querySelector('form');
	var pad = signaturePad(signForm);
	signModal.addEventListener('modal:open', function () { setTimeout(pad.setup, 30); });
	signForm.addEventListener('ajax:before', function (e) {
		if (pad.isEmpty()) { e.preventDefault(); showFieldErrors(signForm, { ttd_kanvas: 'Gambar tanda tangan Anda di dalam kotak terlebih dahulu.' }); return; }
		signForm.querySelector('[data-sign-value]').value = pad.toDataURL();
	});
	signForm.addEventListener('ajax:done', function (e) {
		if (!e.detail || !e.detail.ok || !e.detail.ttd) return;
		hasSign = true;
		var prev = signBox.querySelector('[data-my-sign-preview]');
		prev.innerHTML = '<img alt="Tanda tangan Anda" class="max-h-20 max-w-full object-contain">';
		prev.firstChild.src = e.detail.ttd;
		prev.classList.remove('hidden');
		signBox.querySelector('[data-my-sign-text]').textContent = 'Dibubuhkan otomatis di surat, di bagian Pemohon.';
		signBox.querySelector('[data-my-sign-label]').textContent = 'Ganti';
		signBtn.className = DATA.signedButtonClass;
		signErr.classList.add('hidden');
		setTimeout(function () { signBtn.focus(); }, 60);
	});
});
