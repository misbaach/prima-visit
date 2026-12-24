/* Laci detail LogBook: buka dari daftar, isi dari data-logbook baris (views/partials/logbook_drawer.php) */
(function () {
	var drawer = document.getElementById('lb-drawer');
	var TYPE   = JSON.parse(document.getElementById('lb-type-badges').textContent);
	var DASH   = '<span class="font-normal text-ink-500">—</span>';

	function esc(s) { return escapeHtml(s); }
	function set(key, html) { drawer.querySelectorAll('[data-lb="' + key + '"]').forEach(function (el) { el.innerHTML = html; }); }
	function fmtDate(s) {
		if (!s) return '—';
		var d = new Date(s.substr(0, 10) + 'T00:00:00');
		return d.toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }) + (s.length > 10 ? ' · ' + s.substr(11, 5) : '');
	}

	function render(lb) {
		set('id_label', '#' + lb.id);
		set('nama_customer', esc(lb.nama_customer));
		var profile = drawer.querySelector('[data-lb-customer]');
		profile.href = lb.customer_url; profile.querySelector('span').textContent = lb.kode_customer ? lb.kode_customer + ' · profil customer' : 'Profil customer';
		set('no_hp', esc(lb.no_hp));
		set('gender', lb.gender ? esc(lb.gender) + (lb.umur !== null ? ' · ' + lb.umur + ' th' : '') : DASH);
		set('tipe_kulit', lb.tipe_kulit ? esc(lb.tipe_kulit) : DASH);
		set('skincare', lb.skincare_sebelumnya ? esc(lb.skincare_sebelumnya) : DASH);
		// Pilihan kebutuhan = label; "kebutuhan lain" (teks bebas BA) di bawahnya
		set('kebutuhan', lb.kebutuhan.length || lb.kebutuhan_lain
			? lb.kebutuhan.map(function (k) { return '<span class="rounded bg-brand-cream-100 px-1.5 py-0.5 text-xs text-brand-cream-800">' + esc(k) + '</span>'; }).join('')
				+ (lb.kebutuhan_lain ? '<span class="block w-full text-sm text-ink-700">Lainnya: ' + esc(lb.kebutuhan_lain) + '</span>' : '')
			: DASH);
		set('alamat', esc(lb.alamat_lengkap));
		set('waktu', fmtDate(lb.tanggal) + ' · ' + esc(lb.jam_kunjungan));
		set('dibuat_pada', fmtDate(lb.dibuat_pada));
		set('ba_nama', esc(lb.ba_nama));
		set('toko_nama', esc(lb.toko_nama));
		drawer.querySelector('[data-lb-section="diubah"]').classList.toggle('hidden', !lb.diubah);
		set('diubah', lb.diubah ? fmtDate(lb.diubah.pada) + ' · ' + esc(lb.diubah.oleh || '') : '');
		var edit = drawer.querySelector('[data-lb-edit]');   // hanya untuk pemegang izin logbook.edit (Admin)
		if (edit) edit.href = edit.dataset.base + lb.id;
		set('topik_edukasi', esc(lb.topik_edukasi));
		set('items', lb.items_view.map(function (it) {
			return '<li class="flex items-center justify-between gap-3 px-3 py-2"><span class="flex min-w-0 items-center gap-2">' + TYPE[it.jenis] +
				'<span class="shrink-0 font-mono text-xs text-ink-600">' + esc(it.kode) + '</span><span class="truncate text-ink-700">' + esc(it.produk) + '</span></span>' +
				(it.jumlah === null
					? '<span class="shrink-0 text-xs text-ink-600">dicobakan</span>'
					: '<span class="shrink-0 font-medium text-ink-900 tabular">' + it.jumlah + ' ' + esc(it.satuan) + '</span>') + '</li>';
		}).join(''));
		var img = drawer.querySelector('[data-lb-foto]');
		drawer.querySelector('[data-lb-section="foto"]').classList.toggle('hidden', !lb.foto_url);
		img.removeAttribute('src');   // foto LogBook sebelumnya tidak sempat tampil
		if (lb.foto_url) { img.src = lb.foto_url; img.alt = 'Foto BA bersama ' + lb.nama_customer; drawer.querySelector('[data-lb-foto-link]').href = lb.foto_url; }
		drawer.querySelector('[data-lb-section="followup"]').classList.toggle('hidden', !lb.tanggal_follow_up);
		set('followup', lb.tanggal_follow_up ? '<span class="font-medium">' + fmtDate(lb.tanggal_follow_up) + '</span> — ' + esc(lb.catatan_follow_up || '') : '');
	}

	document.addEventListener('click', function (e) {
		var btn = e.target.closest('[data-lb-open]');
		if (!btn) return;
		e.preventDefault();
		render(JSON.parse(btn.dataset.lbOpen));
		openModal(drawer, { noFocus: true });
	});
})();
