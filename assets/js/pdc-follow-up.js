/* Follow up WhatsApp Primaderma Center (migrasi 075): tombol status di setiap follow up (views/pdc/_follow_up_item.php) dan
 * modal "Buat follow up" (views/pdc/_follow_up_modal.php). Variabel pesan diisi seperti Wa_message::render — variabel yang
 * kosong dibiarkan {seperti_ini} supaya BA melihatnya. Pesan yang sudah diubah manual tidak ditimpa lagi. */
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
	var vars = {}, edited = false;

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

	document.getElementById('followup-modal').addEventListener('modal:open', function (e) {
		var t = e.detail.trigger;
		if (!t) return;
		vars = JSON.parse(t.dataset.fuVars || '{}');
		vars.nama_ba = form.dataset.fuBa;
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
