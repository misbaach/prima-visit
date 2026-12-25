/* Detail LogBook (views/partials/logbook_drawer.php): baris [data-lb-open] mengisi panel. Layar ≥ xl: panel menempel di kanan daftar
   (tanpa kunci gulir; daftar selebar halaman sampai baris dipilih); di bawah xl: laci modal (openModal). */
(function () {
	var drawer = document.getElementById('lb-drawer');
	if (!drawer) return;
	var layout = document.querySelector('[data-lb-layout]');
	var wide   = window.matchMedia('(min-width: 1280px)');
	var DASH   = '<span class="text-ink-500">—</span>';
	var GROUPS = [['Purchase', 'Produk dibeli'], ['Sample', 'Sample'], ['Tester', 'Tester dicobakan']];
	var H3     = 'text-xs font-semibold uppercase tracking-wider text-ink-600';

	function esc(s) { return escapeHtml(s); }
	function set(key, html) { drawer.querySelectorAll('[data-lb="' + key + '"]').forEach(function (el) { el.innerHTML = html; }); }
	function show(sel, on) { drawer.querySelector(sel).hidden = !on; }
	function jam(s) { return esc(String(s || '').replace(':', '.')); }
	function fmtDate(s) {
		if (!s) return '—';
		var d = new Date(s.substr(0, 10) + 'T00:00:00');
		return d.toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }) + (s.length > 10 ? ', ' + jam(s.substr(11, 5)) : '');
	}

	function items(list) {
		return GROUPS.map(function (g) {
			var rows = list.filter(function (it) { return it.jenis === g[0]; });
			if (!rows.length) return '';
			return '<section><h3 class="' + H3 + '">' + g[1] + ' · ' + rows.length + '</h3><ul class="mt-1 divide-y divide-line-100">' +
				rows.map(function (it) {
					return '<li class="flex items-baseline justify-between gap-3 py-2.5"><span class="min-w-0 break-words text-ink-900" title="' + esc(it.kode) + '">' +
						esc(it.produk) + '</span><span class="shrink-0 text-ink-700 tabular">' +
						(it.jumlah === null ? 'dicobakan' : it.jumlah + ' ' + esc(it.satuan)) + '</span></li>';
				}).join('') + '</ul></section>';
		}).join('');
	}

	function customer(lb) {
		set('no_hp', esc(lb.no_hp));
		set('gender', lb.gender ? esc(lb.gender) + (lb.umur !== null ? ' · ' + lb.umur + ' th' : '') : DASH);
		set('tipe_kulit', esc(lb.tipe_kulit));
		set('skincare', esc(lb.skincare_sebelumnya));
		show('[data-lb-opt="tipe_kulit"]', !!lb.tipe_kulit);
		show('[data-lb-opt="skincare"]', !!lb.skincare_sebelumnya);
		// Pilihan kebutuhan = label; "kebutuhan lain" (teks bebas BA) di bawahnya
		set('kebutuhan', lb.kebutuhan.length || lb.kebutuhan_lain
			? lb.kebutuhan.map(function (k) { return '<span class="rounded-full bg-line-100 px-3 py-1 text-sm text-ink-700">' + esc(k) + '</span>'; }).join('')
				+ (lb.kebutuhan_lain ? '<span class="block w-full text-sm text-ink-700">Lainnya: ' + esc(lb.kebutuhan_lain) + '</span>' : '')
			: DASH);
		set('alamat', esc(lb.alamat_lengkap));
	}

	function render(lb) {
		set('id_label', '#' + lb.id);
		set('waktu', fmtDate(lb.tanggal) + ', ' + jam(lb.jam_kunjungan));
		set('nama_customer', esc(lb.nama_customer));
		set('ba_nama', esc(lb.ba_nama));
		set('toko_nama', esc(lb.toko_nama));
		var edit = drawer.querySelector('[data-lb-edit]');   // hanya untuk pemegang izin logbook.edit (Admin)
		if (edit) edit.href = edit.dataset.base + lb.id;
		show('[data-lb-section="followup"]', !!lb.tanggal_follow_up);
		set('followup_tanggal', lb.tanggal_follow_up ? 'Follow up ' + fmtDate(lb.tanggal_follow_up) : '');
		set('followup', esc(lb.catatan_follow_up || ''));
		customer(lb);
		set('topik_edukasi', esc(lb.topik_edukasi));
		set('items', items(lb.items_view));
		var img = drawer.querySelector('[data-lb-foto]');
		show('[data-lb-section="foto"]', !!lb.foto_url);
		img.removeAttribute('src');   // foto LogBook sebelumnya tidak sempat tampil
		if (lb.foto_url) { img.src = lb.foto_url; img.alt = 'Foto BA bersama ' + lb.nama_customer; drawer.querySelector('[data-lb-foto-link]').href = lb.foto_url; }
		set('dibuat_pada', fmtDate(lb.dibuat_pada));
		var profile = drawer.querySelector('[data-lb-customer]');
		profile.href = lb.customer_url;
		profile.querySelector('span').textContent = lb.kode_customer ? 'Profil customer ' + lb.kode_customer : 'Profil customer';
		show('[data-lb-section="diubah"]', !!lb.diubah);
		set('diubah', lb.diubah ? fmtDate(lb.diubah.pada) + ' · ' + esc(lb.diubah.oleh || '') : '');
	}

	function select(btn) {
		document.querySelectorAll('[data-lb-open][aria-current]').forEach(function (b) { b.removeAttribute('aria-current'); });
		if (btn) btn.setAttribute('aria-current', 'true');
	}

	// ≥ xl: panel biasa di kolom kanan (bukan dialog); di bawah xl: laci modal
	function dock(on) {
		drawer.setAttribute('role', on ? 'region' : 'dialog');
		if (on) drawer.removeAttribute('aria-modal'); else drawer.setAttribute('aria-modal', 'true');
	}

	function open(btn) {
		render(JSON.parse(btn.dataset.lbOpen));
		select(btn);
		if (!wide.matches) { openModal(drawer, { noFocus: true }); return; }
		dock(true);
		drawer.classList.remove('hidden');
		drawer.classList.add('flex');
	}

	// Kolom kanan hanya ada selama panel terbuka (tutup / Esc → daftar selebar halaman)
	if (layout) new MutationObserver(function () {
		var on = drawer.classList.contains('flex');
		layout.toggleAttribute('data-split', on);
		if (!on) select(null);
	}).observe(drawer, { attributes: true, attributeFilter: ['class'] });

	document.addEventListener('click', function (e) {
		var btn = e.target.closest('[data-lb-open]');
		if (!btn) return;
		e.preventDefault();
		open(btn);
	});

	document.querySelectorAll('[data-lb-range]').forEach(function (b) {
		b.addEventListener('click', function () {
			var r = b.dataset.lbRange.split('|'), form = b.closest('form');
			form.elements.dari.value = r[0];
			form.elements.sampai.value = r[1];
			form.submit();
		});
	});

	// Ganti ukuran layar: detail yang sedang terbuka pindah antara panel & laci; awalnya tertutup
	function sync() {
		var cur = drawer.classList.contains('flex') && document.querySelector('[data-lb-open][aria-current]');
		if (cur) { closeModal(drawer); setTimeout(function () { open(cur); }, 200); return; }
		dock(false);
		drawer.classList.add('hidden');
		drawer.classList.remove('flex');
		document.body.classList.remove('overflow-hidden');
	}
	// Setelah app.js (escapeHtml, openModal — dimuat di footer) siap
	document.addEventListener('DOMContentLoaded', function () {
		sync();
		wide.addEventListener('change', sync);
	});
})();
