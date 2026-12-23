/* Tester Primaderma Center (views/pdc/tester.php, revisi 23 Des 2026 — migrasi 095):
 * - pilih banyak di tab Dipajang → bilah bawah "N tester dipilih" (Tandai sudah dicek / Tarik N tester);
 * - menu ⋯ per tester (Tandai sudah dicek langsung kirim; Ganti & Tarik membuka modal);
 * - modal pajang dua langkah: pilih produk (cari, yang sudah punya tester tidak bisa dipilih) → exp per produk + kondisi awal bersama;
 *   tombol "Pajang tester" di tab Tanpa tester langsung ke langkah 2 dengan produk itu terpilih. */
document.addEventListener('DOMContentLoaded', function () {
	'use strict';
	var $ = function (sel, root) { return (root || document).querySelector(sel); };
	var $$ = function (sel, root) { return [].slice.call((root || document).querySelectorAll(sel)); };

	/* ---------- Pilih banyak & bilah bawah ---------- */
	var bar = $('[data-tester-bulk]');
	function picked() { return $$('[data-tester-pick]:checked').map(function (c) { return c.value; }); }
	function paintBar() {
		if (!bar) return;
		var n = picked().length;
		bar.classList.toggle('hidden', n === 0);
		$('[data-tester-bulk-count]', bar).textContent = n;
		$('[data-tester-bulk-pull-count]', bar).textContent = n;
		document.body.style.paddingBottom = n ? bar.offsetHeight + 'px' : '';
	}
	document.addEventListener('change', function (e) { if (e.target.matches('[data-tester-pick]')) paintBar(); });
	paintBar();

	function markChecked(ids, btn) {
		setBusy(btn, true);
		api('pdc/tester/cek_massal', { ids: ids }).then(function (json) { setBusy(btn, false); handleResponse(json); });
	}
	var bulkCheck = $('[data-tester-bulk-check]');
	if (bulkCheck) bulkCheck.addEventListener('click', function () { markChecked(picked(), bulkCheck); });

	// Menu ⋯: tutup setelah memilih; "Tandai sudah dicek" langsung dikirim
	document.addEventListener('click', function (e) {
		var item = e.target.closest('[data-dropdown] button, [data-dropdown] a');
		if (!item || !item.closest('[data-tester]')) return;
		item.closest('[data-dropdown]').classList.add('hidden');
		if (item.dataset.testerMark) markChecked([item.dataset.testerMark], item.closest('[data-tester]').querySelector('[data-tester-more]'));
	});

	/* ---------- Modal tarik: satu tester (data-tester-ids) atau yang dipilih ---------- */
	var pull = $('#tester-pull-modal');
	if (pull) pull.addEventListener('modal:open', function (e) {
		var trigger = e.detail.trigger;
		var ids = trigger && trigger.dataset.testerIds ? [trigger.dataset.testerIds] : picked();
		$('[data-tester-ids]', pull).innerHTML = ids.map(function (id) {
			return '<input type="hidden" name="ids[]" value="' + escapeHtml(id) + '">';
		}).join('');
		var label = ids.length > 1 ? 'Tarik ' + ids.length + ' tester' : 'Tarik tester';
		if (!trigger || !trigger.dataset.title) $('[data-modal-title]', pull).textContent = label;
		$('[data-tester-pull-submit]', pull).textContent = label;
	});

	/* ---------- Modal pajang (2 langkah) ---------- */
	var add = $('#tester-add-modal');
	if (!add) return;
	var form = $('[data-tester-add-form]', add);
	var boxes = $$('[data-tester-catalog-item]', add);
	var search = $('[data-tester-catalog-q]', add);
	var expRows = $('[data-tester-exp-rows]', add);
	var tpl = $('[data-tester-exp-template]', add);
	var title = $('[data-modal-title]', add);
	var exps = {};   // exp yang sudah diisi per kode (tetap ada saat Kembali ke langkah 1)

	function chosen() { return boxes.filter(function (b) { return b.checked && !b.disabled; }); }
	function step(n) {
		$$('[data-tester-step]', add).forEach(function (s) {
			var on = s.dataset.testerStep === String(n);
			s.classList.toggle('hidden', !on);
			s.classList.toggle('flex', on);
		});
		title.textContent = n === 1 ? 'Pajang tester baru' : 'Atur ' + chosen().length + ' tester';
	}
	function paintCount() {
		var n = chosen().length;
		$('[data-tester-picked]', add).textContent = n + ' produk dipilih.';
		$('[data-tester-next-count]', add).textContent = n;
		$('[data-tester-next]', add).disabled = n === 0;
	}
	function filter() {
		var q = search.value.trim().toLowerCase(), shown = 0;
		$$('[data-tester-catalog-row]', add).forEach(function (row) {
			var on = q === '' || row.dataset.search.indexOf(q) !== -1;
			row.classList.toggle('hidden', !on);
			shown += on ? 1 : 0;
		});
		$('[data-tester-catalog-empty]', add).classList.toggle('hidden', shown > 0);
	}
	function saveExps() { $$('[data-tester-exp-date]', expRows).forEach(function (d) { exps[d.dataset.kode] = d.value; }); }
	function buildRows() {
		saveExps();
		expRows.innerHTML = '';
		chosen().forEach(function (b, i) {
			var li = tpl.content.firstElementChild.cloneNode(true);
			var kode = $('[data-tester-exp-kode]', li), date = $('[data-tester-exp-date]', li);
			kode.name = 'items[' + i + '][kode_barang]';
			kode.value = b.value;
			kode.setAttribute('data-keep', '');
			date.name = 'items[' + i + '][exp]';
			date.dataset.kode = b.value;
			date.value = exps[b.value] || '';
			date.setAttribute('aria-label', 'Tanggal exp ' + b.dataset.nama);
			$('[data-tester-exp-nama]', li).textContent = b.dataset.nama;
			$('[data-tester-exp-code]', li).textContent = b.value;
			expRows.appendChild(li);
		});
		$('[data-tester-submit-count]', add).textContent = chosen().length;
	}
	function toStep2() {
		buildRows();
		step(2);
		var first = $('[data-tester-exp-date]', expRows);
		if (first) first.focus();
	}

	add.addEventListener('modal:open', function (e) {
		exps = {};
		expRows.innerHTML = '';
		var cond = JSON.parse(form.dataset.testerNew || '{}');
		Object.keys(cond).forEach(function (k) {
			$$('[name="' + k + '"]', form).forEach(function (r) { r.checked = r.value === cond[k]; });
		});
		var kode = e.detail.trigger && e.detail.trigger.dataset.testerKode;
		var box = kode && boxes.filter(function (b) { return b.value === kode && !b.disabled; })[0];
		if (box) box.checked = true;
		filter();
		paintCount();
		if (box) toStep2(); else step(1);
	});
	boxes.forEach(function (b) { b.addEventListener('change', paintCount); });
	search.addEventListener('input', filter);
	search.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
	$('[data-tester-next]', add).addEventListener('click', toStep2);
	$('[data-tester-back]', add).addEventListener('click', function () { saveExps(); step(1); search.focus(); });
	form.addEventListener('ajax:before', function (e) { if ($('[data-tester-step="2"]', add).classList.contains('hidden')) e.preventDefault(); });
});
