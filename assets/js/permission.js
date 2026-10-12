/* Permission: matriks per role & pengecualian per akun (views/permission/index.php) */
(function () {
	/* Matriks per role */
	var matrix = document.querySelector('[data-matrix]');
	var boxes  = matrix.querySelectorAll('input[data-role]');
	function refreshMatrix() {
		var dirty = 0, counts = {};
		boxes.forEach(function (b) {
			var changed = (b.checked ? '1' : '0') !== b.dataset.initial;
			if (changed) dirty++;
			b.closest('td').classList.toggle('bg-brand-peach-50', changed);
			if (b.checked) counts[b.dataset.role] = (counts[b.dataset.role] || 0) + 1;
		});
		matrix.querySelectorAll('[data-col-count]').forEach(function (el) { el.textContent = counts[el.dataset.colCount] || 0; });
		matrix.querySelector('[data-dirty-text]').textContent = dirty ? dirty + ' perubahan belum disimpan.' : 'Belum ada perubahan.';
		matrix.querySelector('[data-matrix-save]').disabled = !dirty;
		matrix.querySelector('[data-matrix-reset]').disabled = !dirty;
	}
	matrix.addEventListener('change', refreshMatrix);
	matrix.querySelector('[data-matrix-reset]').addEventListener('click', function () {
		boxes.forEach(function (b) { b.checked = b.dataset.initial === '1'; });
		refreshMatrix();
	});
	matrix.addEventListener('submit', function (e) {
		e.preventDefault();
		var btn = matrix.querySelector('[data-matrix-save]');
		btn.disabled = true;
		api(matrix.getAttribute('action'), matrix).then(function (json) { btn.disabled = false; handleResponse(json); });
	});

	/* Pengecualian per akun */
	var ov = document.querySelector('[data-override-form]');
	var BADGE = JSON.parse(document.getElementById('permission-badges').textContent);
	var YES = BADGE.yes;
	var NO  = BADGE.no;
	function refreshOv() {
		var g = 0, r = 0;
		ov.querySelectorAll('[data-ov-row]').forEach(function (row) {
			var v = row.querySelector('[data-ov]').value;
			var allowed = v === 'grant' ? true : v === 'revoke' ? false : row.dataset.roleDefault === '1';
			if (v === 'grant') g++;
			if (v === 'revoke') r++;
			row.querySelector('[data-ov-result]').innerHTML = allowed ? YES : NO;
			row.classList.toggle('bg-brand-mint-50/50', v === 'grant');
			row.classList.toggle('bg-red-50/50', v === 'revoke');
		});
		document.querySelector('[data-count-grant]').textContent = g;
		document.querySelector('[data-count-revoke]').textContent = r;
	}
	ov.addEventListener('change', refreshOv);
	ov.addEventListener('submit', function (e) {
		e.preventDefault();
		api(ov.getAttribute('action'), ov).then(function (json) { handleResponse(json); });
	});
	refreshOv();
})();
