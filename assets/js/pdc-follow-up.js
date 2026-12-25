/* Follow up WhatsApp Primaderma Center (migrasi 075): tombol status di setiap follow up (views/pdc/_follow_up_item.php) dan
 * modal "Buat follow up" (views/pdc/_follow_up_modal.php). Variabel pesan diisi seperti Wa_message::render — variabel yang
 * kosong dibiarkan {seperti_ini} supaya BA melihatnya. Pesan yang sudah diubah manual tidak ditimpa lagi. {nama_ba} sengaja
 * dibiarkan: diisi nama BA yang login saat pesan ditampilkan & WhatsApp dibuka (migrasi 093).
 * Dipakai juga Follow up Retail (migrasi 094, views/follow_up/_modal.php): tanpa saran cek kulit & peringatan persetujuan WA,
 * dengan peringatan "sudah disapa" (data-fu-recent) dan vars.pesan = pesan tersimpan saat mengubah follow up. Tombol status dengan
 * data-fu-from (panel Follow up Retail, revisi UI 25 Des 2026) mengirim isi kotak pesannya: pesan itu yang dikunci saat terkirim. */
document.addEventListener('DOMContentLoaded', function () {
	document.addEventListener('click', function (e) {
		var btn = e.target.closest('[data-fu-status]');
		if (!btn) return;
		var data = { status: btn.dataset.fuStatus };
		var box = btn.dataset.fuFrom && document.querySelector(btn.dataset.fuFrom);   // panel Follow up Retail: isi kotak pesan ikut dikunci
		if (box) data.pesan = box.querySelector('[data-fu-send-text]').value;
		btn.disabled = true;
		api(btn.dataset.fuUrl, data).then(function (json) { btn.disabled = false; handleResponse(json); });
	});

	var form = document.querySelector('[data-fu-form]');
	if (!form) return;
	var tpl = form.querySelector('[data-fu-template]'), pesan = form.querySelector('[data-fu-pesan]'), produk = form.querySelector('[data-fu-produk]');
	var vars = {}, edited = false, picked = false;
	var saran = form.querySelector('[data-fu-saran]'), saranList = form.querySelector('[data-fu-saran-list]');

	function render(text) {
		return text.replace(/\{([a-z_]+)\}/g, function (m, key) {
			var v = key === 'produk' ? produk.value.trim() : vars[key];
			return v ? v : m;
		});
	}
	function refresh() { if (!edited) pesan.value = render(tpl.options[tpl.selectedIndex].dataset.isi || ''); }

	pesan.addEventListener('input', function () { edited = pesan.value.trim() !== ''; });
	tpl.addEventListener('change', function () { edited = false; refresh(); });
	produk.addEventListener('input', refresh);

	// Saran produk dari hasil cek kulit (migrasi 092): ketukan pertama mengganti produk bawaan, berikutnya menambahkan
	function showSaran(names) {
		if (!saran) return;
		saranList.textContent = '';
		(names || []).forEach(function (name) {
			var b = document.createElement('button');
			b.type = 'button';
			b.className = 'inline-flex min-h-11 items-center rounded-full bg-brand-mint-50 px-3 text-sm font-medium text-brand-mint-900 ring-1 ring-inset ring-brand-mint-200 transition-colors hover:bg-brand-mint-100 mouse:lg:min-h-8';
			b.textContent = name;
			b.dataset.fuSaranItem = name;
			saranList.appendChild(b);
		});
		saran.classList.toggle('hidden', !(names || []).length);
	}
	if (saranList) saranList.addEventListener('click', function (e) {
		var b = e.target.closest('[data-fu-saran-item]');
		if (!b) return;
		var name = b.dataset.fuSaranItem, now = produk.value.trim();
		if (!picked || now === '') produk.value = name;
		else if (now.split(', ').indexOf(name) < 0) produk.value = (now + ', ' + name).slice(0, produk.maxLength);
		picked = true;
		refresh();
	});

	document.getElementById('followup-modal').addEventListener('modal:open', function (e) {
		var t = e.detail.trigger;
		if (!t) return;
		vars = JSON.parse(t.dataset.fuVars || '{}');
		picked = false;
		showSaran(vars.saran);
		form.querySelector('[data-fu-customer-label]').textContent = t.dataset.fuCustomer || '';
		toggleNote('[data-fu-consent-warning]', t.dataset.fuConsent !== '1', null);
		toggleNote('[data-fu-recent-warning]', !!t.dataset.fuRecent, t.dataset.fuRecent);
		// Template aturan otomatis (migrasi 076) / template follow up yang diubah dipilih langsung; selain itu template sejenis tugas
		var saved = typeof vars.pesan === 'string';
		var pick = Array.prototype.filter.call(tpl.options, function (o) {
			return vars.template || saved ? o.value === vars.template : o.dataset.jenis === vars.jenis;
		})[0] || tpl.options[1] || tpl.options[0];
		tpl.value = pick.value;
		edited = saved;
		if (saved) pesan.value = vars.pesan;
		refresh();
	});

	function toggleNote(selector, show, text) {
		var el = form.querySelector(selector);
		if (!el) return;
		if (text !== null) el.textContent = text || '';
		el.classList.toggle('hidden', !show);
	}
});
