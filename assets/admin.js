(function () {
	'use strict';
	var root = document.querySelector('.as-studio');
	if (!root || typeof ASENT_DATA === 'undefined') return;

	var toast = document.getElementById('asent-toast') || document.querySelector('.as-toast');
	function showToast(msg) {
		if (!toast) return;
		toast.textContent = msg;
		toast.classList.add('is-visible');
		setTimeout(function () { toast.classList.remove('is-visible'); }, 3200);
	}
	if (toast && toast.classList.contains('is-visible')) {
		setTimeout(function () { toast.classList.remove('is-visible'); }, 3500);
	}

	root.querySelectorAll('.as-tab').forEach(function (btn) {
		btn.addEventListener('click', function () {
			var target = btn.getAttribute('data-tab');
			root.querySelectorAll('.as-tab').forEach(function (t) {
				t.classList.toggle('is-active', t === btn);
				t.setAttribute('aria-selected', t === btn ? 'true' : 'false');
			});
			root.querySelectorAll('.as-tab-pane').forEach(function (p) {
				p.classList.toggle('is-active', p.getAttribute('data-pane') === target);
			});
		});
	});

	var filterInput = document.getElementById('asent-filter-input');
	if (filterInput) {
		filterInput.addEventListener('input', function () {
			var q = filterInput.value.trim().toLowerCase();
			root.querySelectorAll('#asent-options-table tbody tr').forEach(function (tr) {
				var hay = tr.getAttribute('data-search') || '';
				tr.style.display = (!q || hay.indexOf(q) !== -1) ? '' : 'none';
			});
		});
	}

	var copyBtn = document.getElementById('asent-copy-report');
	if (copyBtn && navigator.clipboard) {
		copyBtn.addEventListener('click', function () {
			navigator.clipboard.writeText(copyBtn.getAttribute('data-report') || '{}').then(function () {
				showToast(ASENT_DATA.i18n.copied);
			});
		});
	}

	var modal = document.getElementById('asent-payload-modal');
	var modalTitle = document.getElementById('asent-modal-title');
	var modalMeta = document.getElementById('asent-modal-meta');
	var modalBody = document.getElementById('asent-modal-body');
	var modalClose = document.getElementById('asent-modal-close');
	if (modalClose && modal) {
		modalClose.addEventListener('click', function () { modal.hidden = true; });
		modal.addEventListener('click', function (e) { if (e.target === modal) modal.hidden = true; });
	}

	async function postAjax(action, params) {
		var fd = new FormData();
		fd.append('action', action);
		fd.append('nonce', ASENT_DATA.nonce);
		Object.keys(params).forEach(function (k) { fd.append(k, params[k]); });
		var r = await fetch(ASENT_DATA.ajaxUrl, { method: 'POST', body: fd });
		return r.json();
	}

	root.addEventListener('click', async function (e) {
		var inspBtn = e.target.closest('.as-inspect-btn');
		if (inspBtn && modal) {
			var key = inspBtn.getAttribute('data-opt');
			modalTitle.textContent = key;
			modalMeta.textContent = ASENT_DATA.i18n.loading;
			modalBody.textContent = '';
			modal.hidden = false;
			var res = await postAjax('asent_inspect_option', { option_name: key });
			if (res.success && res.data) {
				modalMeta.textContent = 'Vendor: ' + res.data.vendor + ' | Autoload: ' + res.data.autoload + ' | Raw Bytes: ' + res.data.bytes;
				modalBody.textContent = res.data.preview;
			} else {
				modalMeta.textContent = (res.data && res.data.message) || 'Error loading payload';
			}
			return;
		}

		var togBtn = e.target.closest('.as-toggle-btn');
		if (togBtn) {
			var opt = togBtn.getAttribute('data-opt');
			var mode = togBtn.getAttribute('data-mode') || 'off';
			if (mode === 'off' && !window.confirm(ASENT_DATA.i18n.confirm)) return;
			togBtn.disabled = true;
			var res2 = await postAjax('asent_toggle_autoload', { option_name: opt, mode: mode });
			if (res2.success && res2.data) {
				showToast(res2.data.message);
				setTimeout(function () { window.location.reload(); }, 600);
			} else {
				togBtn.disabled = false;
				showToast((res2.data && res2.data.message) || 'Update failed');
			}
		}
	});
})();
