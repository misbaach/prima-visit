/* Follow up WhatsApp Primaderma Center (migrasi 075): tombol status di setiap follow up (views/pdc/_follow_up_item.php) dan
 * modal "Buat follow up" (views/pdc/_follow_up_modal.php). Variabel pesan diisi seperti Wa_message::render — variabel yang
 * kosong dibiarkan {seperti_ini} supaya BA melihatnya. Pesan yang sudah diubah manual tidak ditimpa lagi. {nama_ba} sengaja
 * dibiarkan: diisi nama BA yang login saat pesan ditampilkan & WhatsApp dibuka (migrasi 093). */
document.addEventListener('DOMContentLoaded', function () {
	document.addEventListener('click', function (e) {
		var btn = e.target.closest('[data-fu-status]');
		if (!btn) return;
		btn.disabled = true;
		api(btn.dataset.fuUrl, { status: btn.dataset.fuStatus }).then(function (json) { btn.disabled = false; handleResponse(json); });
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
	saranList.addEventListener('click', function (e) {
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
		form.querySelector('[data-fu-consent-warning]').classList.toggle('hidden', t.dataset.fuConsent === '1');
		// Template aturan otomatis (migrasi 076) dipilih langsung; selain itu template sejenis tugas
		var pick = Array.prototype.filter.call(tpl.options, function (o) {
			return vars.template ? o.value === vars.template : o.dataset.jenis === vars.jenis;
		})[0] || tpl.options[1] || tpl.options[0];
		tpl.value = pick.value;
		edited = false;
		refresh();
	});
});
