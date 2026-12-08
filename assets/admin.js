(function () {
	'use strict';

	var root = document.querySelector('.eosite-apf-studio');
	if (!root) {
		return;
	}

	var cfg = typeof EOSITE_APF_ADMIN !== 'undefined' ? EOSITE_APF_ADMIN : null;
	var toast = document.getElementById('eosite-apf-toast');

	function showToast(msg) {
		if (!toast || !msg) {
			return;
		}
		toast.textContent = msg;
		toast.classList.add('is-visible');
		setTimeout(function () {
			toast.classList.remove('is-visible');
		}, 3000);
	}

	if (toast && toast.classList.contains('is-visible') && toast.textContent.trim()) {
		setTimeout(function () {
			toast.classList.remove('is-visible');
		}, 3400);
	}

	async function postRest(route, payload) {
		if (!cfg) {
			return {};
		}
		var res = await fetch(cfg.restRoot + route, {
			method: 'POST',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': cfg.nonce
			},
			body: JSON.stringify(payload || {})
		});
		return res.json();
	}

	var tabs = Array.prototype.slice.call(root.querySelectorAll('.eosite-apf-tab'));
	var panes = Array.prototype.slice.call(root.querySelectorAll('.eosite-apf-tab-pane'));

	function activateTab(btn) {
		var target = btn.getAttribute('data-tab');
		tabs.forEach(function (t) {
			var active = t === btn;
			t.classList.toggle('is-active', active);
			t.setAttribute('aria-selected', active ? 'true' : 'false');
		});
		panes.forEach(function (p) {
			p.classList.toggle('is-active', p.getAttribute('data-pane') === target);
		});
	}

	tabs.forEach(function (btn, idx) {
		btn.addEventListener('click', function () {
			activateTab(btn);
		});
		btn.addEventListener('keydown', function (ev) {
			if (ev.key === 'ArrowRight') {
				var next = tabs[(idx + 1) % tabs.length];
				next.focus();
				activateTab(next);
			} else if (ev.key === 'ArrowLeft') {
				var prev = tabs[(idx - 1 + tabs.length) % tabs.length];
				prev.focus();
				activateTab(prev);
			}
		});
	});

	var filterInput = document.getElementById('eosite-apf-filter-input');
	if (filterInput) {
		filterInput.addEventListener('input', function () {
			var q = filterInput.value.trim().toLowerCase();
			root.querySelectorAll('#eosite-apf-options-table tbody tr').forEach(function (tr) {
				var hay = tr.getAttribute('data-search') || '';
				tr.style.display = (!q || hay.indexOf(q) !== -1) ? '' : 'none';
			});
		});
	}

	var copyBtn = document.getElementById('eosite-apf-copy-report');
	if (copyBtn && navigator.clipboard) {
		copyBtn.addEventListener('click', function () {
			navigator.clipboard.writeText(copyBtn.getAttribute('data-report') || '{}').then(function () {
				showToast(cfg ? cfg.i18n.copied : 'Copied.');
			});
		});
	}

	var modal = document.getElementById('eosite-apf-payload-modal');
	var modalTitle = document.getElementById('eosite-apf-modal-title');
	var modalMeta = document.getElementById('eosite-apf-modal-meta');
	var modalBody = document.getElementById('eosite-apf-modal-body');
	var modalClose = document.getElementById('eosite-apf-modal-close');

	function closeModal() {
		if (modal) {
			modal.hidden = true;
		}
	}

	if (modalClose && modal) {
		modalClose.addEventListener('click', closeModal);
		modal.addEventListener('click', function (ev) {
			if (ev.target === modal) {
				closeModal();
			}
		});
		document.addEventListener('keydown', function (ev) {
			if (ev.key === 'Escape' && !modal.hidden) {
				closeModal();
			}
		});
	}

	root.addEventListener('click', async function (ev) {
		var inspBtn = ev.target.closest('.eosite-apf-inspect-btn');
		if (inspBtn && modal) {
			var key = inspBtn.getAttribute('data-opt');
			modalTitle.textContent = key || '';
			modalMeta.textContent = cfg ? cfg.i18n.loading : 'Loading...';
			modalBody.textContent = '';
			modal.hidden = false;
			var res = await postRest('inspect-option', { option_name: key });
			if (res && res.preview !== undefined) {
				modalMeta.textContent = 'Vendor: ' + res.vendor + ' | Autoload: ' + res.autoload + ' | Raw Bytes: ' + res.bytes;
				modalBody.textContent = res.preview;
			} else {
				modalMeta.textContent = (res && res.message) || 'Error loading payload.';
			}
			return;
		}

		var togBtn = ev.target.closest('.eosite-apf-toggle-btn');
		if (togBtn) {
			var opt = togBtn.getAttribute('data-opt');
			var mode = togBtn.getAttribute('data-mode') || 'off';
			if (mode === 'off' && cfg && !window.confirm(cfg.i18n.confirm)) {
				return;
			}
			togBtn.disabled = true;
			var res2 = await postRest('toggle-autoload', { option_name: opt, mode: mode });
			if (res2 && res2.ok) {
				showToast(res2.message);
				setTimeout(function () { window.location.reload(); }, 550);
			} else {
				togBtn.disabled = false;
				showToast((res2 && res2.message) || 'Update failed.');
			}
			return;
		}

		var purgeBtn = ev.target.closest('.eosite-apf-purge-btn');
		if (purgeBtn) {
			purgeBtn.disabled = true;
			try {
				var res3 = await postRest('purge-db', { kind: purgeBtn.getAttribute('data-kind') || 'transients' });
				showToast((res3 && res3.message) || 'Cleaned');
				setTimeout(function () { window.location.reload(); }, 600);
			} finally {
				purgeBtn.disabled = false;
			}
			return;
		}

		var cronBtn = ev.target.closest('.eosite-apf-cron-btn');
		if (cronBtn) {
			var act = cronBtn.getAttribute('data-action') || 'run';
			if (act === 'unschedule' && cfg && !window.confirm(cfg.i18n.unsched)) {
				return;
			}
			cronBtn.disabled = true;
			var res4 = await postRest('cron-action', {
				action: act,
				hook: cronBtn.getAttribute('data-hook'),
				timestamp: cronBtn.getAttribute('data-ts'),
				args: cronBtn.getAttribute('data-args')
			});
			showToast((res4 && res4.message) || 'Done');
			if (act === 'unschedule' && res4 && res4.ok) {
				setTimeout(function () { window.location.reload(); }, 500);
			} else {
				cronBtn.disabled = false;
			}
			return;
		}

		if (ev.target.closest('#eosite-apf-export-audit') && cfg) {
			var auditRes = await fetch(cfg.restUrl + 'export-audit', {
				method: 'GET',
				headers: { 'X-WP-Nonce': cfg.nonce }
			});
			var auditJson = await auditRes.json();
			var blob = new Blob([JSON.stringify(auditJson, null, 2)], { type: 'application/json' });
			var link = document.createElement('a');
			link.href = URL.createObjectURL(blob);
			link.download = 'eosite-autoload-audit.json';
			document.body.appendChild(link);
			link.click();
			document.body.removeChild(link);
			showToast(cfg.i18n.copied || 'Audit JSON downloaded.');
			return;
		}

		if (ev.target.closest('#eosite-apf-export-bp') && cfg) {
			var bpRes = await fetch(cfg.restUrl + 'blueprint', {
				method: 'GET',
				headers: { 'X-WP-Nonce': cfg.nonce }
			});
			var bpJson = await bpRes.json();
			var bpTa = document.getElementById('eosite-apf-bp-textarea');
			if (bpTa) {
				bpTa.value = JSON.stringify(bpJson, null, 2);
			}
			showToast(cfg.i18n.copied || 'Blueprint exported.');
			return;
		}

		if (ev.target.closest('#eosite-apf-import-bp')) {
			var impTa = document.getElementById('eosite-apf-bp-textarea');
			if (!impTa || !impTa.value.trim()) {
				return;
			}
			var impRes = await postRest('blueprint', { payload: impTa.value.trim() });
			showToast((impRes && impRes.message) || 'Imported.');
			if (impRes && impRes.ok) {
				setTimeout(function () { window.location.reload(); }, 550);
			}
			return;
		}

		var optTblBtn = ev.target.closest('.eosite-apf-opt-table-btn');
		if (optTblBtn) {
			optTblBtn.disabled = true;
			var tblRes = await postRest('optimize-table', { table: optTblBtn.getAttribute('data-table') });
			showToast((tblRes && tblRes.message) || 'Optimized.');
			if (tblRes && tblRes.ok) {
				setTimeout(function () { window.location.reload(); }, 550);
			} else {
				optTblBtn.disabled = false;
			}
		}
	});
})();
