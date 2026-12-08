(function () {
	'use strict';

	var cfg = typeof EOSITE_RFLOW_ADMIN !== 'undefined' ? EOSITE_RFLOW_ADMIN : null;
	var toast = document.getElementById('eosite-rflow-toast');

	function showToast(msg) {
		if (!toast || !msg) {
			return;
		}
		toast.textContent = msg;
		toast.classList.add('is-visible');
		setTimeout(function () {
			toast.classList.remove('is-visible');
		}, 2800);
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

	function formToObj(form) {
		var obj = {};
		form.querySelectorAll('input, select, textarea').forEach(function (el) {
			if (!el.name) {
				return;
			}
			if (el.type === 'checkbox') {
				obj[el.name] = el.checked ? 1 : 0;
			} else {
				obj[el.name] = el.value;
			}
		});
		return obj;
	}

	// Post Editor Live SERP Preview Metabox
	var mbTitle = document.getElementById('eosite-rflow-mb-title');
	var mbDesc = document.getElementById('eosite-rflow-mb-desc');
	var mbKw = document.getElementById('eosite-rflow-mb-kw');
	var prevTitle = document.getElementById('eosite-rflow-mb-prev-title');
	var prevDesc = document.getElementById('eosite-rflow-mb-prev-desc');
	var tPxEl = document.getElementById('eosite-rflow-mb-t-px');
	var dPxEl = document.getElementById('eosite-rflow-mb-d-px');
	var kwBadge = document.getElementById('eosite-rflow-mb-kw-badge');

	function refreshSerpMetabox() {
		if (!mbTitle || !prevTitle) {
			return;
		}
		var t = mbTitle.value.trim() || mbTitle.getAttribute('placeholder') || '';
		var d = mbDesc ? mbDesc.value.trim() : '';
		prevTitle.textContent = t;
		if (prevDesc) {
			prevDesc.textContent = d || 'Add a compelling meta description to control how search engines summarize this page.';
		}
		if (tPxEl) {
			tPxEl.textContent = Math.round(t.length * 9) + 'px / 580px';
		}
		if (dPxEl) {
			dPxEl.textContent = Math.round(d.length * 6) + 'px / 920px';
		}
		if (kwBadge && mbKw) {
			var k = mbKw.value.trim().toLowerCase();
			if (!k) {
				kwBadge.textContent = 'No keyword';
			} else {
				var inT = t.toLowerCase().indexOf(k) !== -1;
				var inD = d.toLowerCase().indexOf(k) !== -1;
				kwBadge.textContent = (inT && inD) ? 'In Title + Desc' : (inT ? 'In Title' : (inD ? 'In Desc' : 'Missing in Title/Desc'));
			}
		}
	}

	if (mbTitle) {
		mbTitle.addEventListener('input', refreshSerpMetabox);
	}
	if (mbDesc) {
		mbDesc.addEventListener('input', refreshSerpMetabox);
	}
	if (mbKw) {
		mbKw.addEventListener('input', refreshSerpMetabox);
	}
	refreshSerpMetabox();

	// Studio Tabs & ARIA Keyboard Nav
	var tabs = Array.prototype.slice.call(document.querySelectorAll('.eosite-rflow-tab'));
	var panes = Array.prototype.slice.call(document.querySelectorAll('.eosite-rflow-tab-pane'));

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

	// Audit table filtering & search
	var activeFilter = 'all';
	var searchInput = document.getElementById('eosite-rflow-audit-search');

	function filterAuditRows() {
		var q = searchInput ? searchInput.value.trim().toLowerCase() : '';
		document.querySelectorAll('.eosite-rflow-audit-row').forEach(function (row) {
			var flags = row.getAttribute('data-flags') || '';
			var title = row.getAttribute('data-title') || '';
			var matchFilter = (activeFilter === 'all')
				|| (activeFilter === 'issues' && flags.trim() !== '')
				|| (flags.indexOf(activeFilter) !== -1);
			var matchQuery = !q || title.indexOf(q) !== -1;
			row.style.display = (matchFilter && matchQuery) ? '' : 'none';
		});
	}

	document.querySelectorAll('.eosite-rflow-filter').forEach(function (btn) {
		btn.addEventListener('click', function () {
			activeFilter = btn.getAttribute('data-filter') || 'all';
			document.querySelectorAll('.eosite-rflow-filter').forEach(function (b) {
				b.classList.toggle('is-active', b === btn);
			});
			filterAuditRows();
		});
	});
	if (searchInput) {
		searchInput.addEventListener('input', filterAuditRows);
	}

	document.querySelectorAll('.eosite-rflow-meta-title, .eosite-rflow-meta-desc').forEach(function (inp) {
		inp.addEventListener('input', function () {
			var meter = inp.nextElementSibling ? inp.nextElementSibling.querySelector('span') : null;
			if (!meter) {
				return;
			}
			var isTitle = inp.classList.contains('eosite-rflow-meta-title');
			var px = Math.round((inp.value || '').length * (isTitle ? 9 : 6));
			meter.textContent = px + 'px / ' + (isTitle ? '580px' : '920px');
		});
	});

	document.querySelectorAll('.eosite-rflow-save-meta-btn').forEach(function (btn) {
		btn.addEventListener('click', async function () {
			var row = btn.closest('.eosite-rflow-audit-row');
			if (!row) {
				return;
			}
			btn.disabled = true;
			try {
				var res = await postRest('save-meta', {
					post_id: row.getAttribute('data-post'),
					meta_title: row.querySelector('.eosite-rflow-meta-title').value,
					meta_desc: row.querySelector('.eosite-rflow-meta-desc').value
				});
				showToast(res.message || (cfg ? cfg.i18n.saved : 'Saved'));
			} finally {
				btn.disabled = false;
			}
		});
	});

	var autofillBtn = document.getElementById('eosite-rflow-autofill-btn');
	if (autofillBtn) {
		autofillBtn.addEventListener('click', async function () {
			autofillBtn.disabled = true;
			try {
				var res = await postRest('autofill-desc', {});
				showToast(res.message || 'Done');
				if (res.filled > 0) {
					setTimeout(function () { window.location.reload(); }, 600);
				}
			} finally {
				autofillBtn.disabled = false;
			}
		});
	}

	var importBtn = document.getElementById('eosite-rflow-import-btn');
	if (importBtn) {
		importBtn.addEventListener('click', async function () {
			importBtn.disabled = true;
			try {
				var res = await postRest('import-meta', {});
				showToast(res.message || 'Imported');
				if (res.imported > 0) {
					setTimeout(function () { window.location.reload(); }, 600);
				}
			} finally {
				importBtn.disabled = false;
			}
		});
	}

	function bindAjaxForm(id, route, reloadOnSuccess, extraCb) {
		var form = document.getElementById(id);
		if (!form) {
			return;
		}
		form.addEventListener('submit', async function (ev) {
			ev.preventDefault();
			var res = await postRest(route, formToObj(form));
			showToast(res.message || (cfg ? cfg.i18n.saved : 'Saved'));
			if (extraCb) {
				extraCb(res);
			}
			if (reloadOnSuccess) {
				setTimeout(function () { window.location.reload(); }, 450);
			}
		});
	}

	bindAjaxForm('eosite-rflow-link-rule-form', 'save-link-rule', true);
	bindAjaxForm('eosite-rflow-link-cfg-form', 'save-link-cfg', false);
	bindAjaxForm('eosite-rflow-schema-form', 'save-schema', false, function (res) {
		var pre = document.getElementById('eosite-rflow-schema-pre');
		if (pre && res.preview) {
			pre.textContent = res.preview;
		}
		var scoreEl = document.getElementById('eosite-rflow-schema-score');
		var checksEl = document.getElementById('eosite-rflow-schema-checks');
		if (res.health && scoreEl) {
			scoreEl.textContent = res.health.score + '% (' + res.health.grade + ')';
			scoreEl.classList.toggle('eosite-rflow-pill-good', res.health.score >= 85);
			scoreEl.classList.toggle('eosite-rflow-pill-warn', res.health.score < 85);
		}
		if (res.health && Array.isArray(res.health.checks) && checksEl) {
			while (checksEl.firstChild) {
				checksEl.removeChild(checksEl.firstChild);
			}
			res.health.checks.forEach(function (chk) {
				var li = document.createElement('li');
				li.className = chk.ok ? 'is-ok' : 'is-warn';
				var strong = document.createElement('strong');
				strong.textContent = chk.label || '';
				var span = document.createElement('span');
				span.textContent = chk.ok ? ('+' + chk.points + ' pts') : (chk.hint || '');
				li.appendChild(strong);
				li.appendChild(span);
				checksEl.appendChild(li);
			});
		}
	});
	bindAjaxForm('eosite-rflow-redirect-form', 'save-redirect', true);
	bindAjaxForm('eosite-rflow-indexnow-cfg-form', 'indexnow-save', false);
	bindAjaxForm('eosite-rflow-indexnow-submit-form', 'indexnow-submit', false);
	bindAjaxForm('eosite-rflow-hygiene-form', 'save-hygiene', false);

	document.querySelectorAll('.eosite-rflow-del-lr-btn').forEach(function (btn) {
		btn.addEventListener('click', async function () {
			var res = await postRest('delete-link-rule', { id: btn.getAttribute('data-id') });
			showToast(res.message || 'Deleted');
			setTimeout(function () { window.location.reload(); }, 400);
		});
	});

	document.querySelectorAll('.eosite-rflow-prefill-link-btn').forEach(function (btn) {
		btn.addEventListener('click', function () {
			var kwEl = document.getElementById('eosite-rflow-kw-input');
			var tgtEl = document.getElementById('eosite-rflow-kw-target');
			if (kwEl) {
				kwEl.value = btn.getAttribute('data-kw') || '';
			}
			if (tgtEl) {
				tgtEl.value = btn.getAttribute('data-url') || '';
			}
			showToast('Prefilled keyword and target URL.');
		});
	});

	document.querySelectorAll('.eosite-rflow-del-rd-btn').forEach(function (btn) {
		btn.addEventListener('click', async function () {
			var res = await postRest('delete-redirect', { id: btn.getAttribute('data-id') });
			showToast(res.message || 'Deleted');
			setTimeout(function () { window.location.reload(); }, 400);
		});
	});

	var clear404 = document.getElementById('eosite-rflow-clear-404');
	if (clear404) {
		clear404.addEventListener('click', async function () {
			var res = await postRest('clear-404', {});
			showToast(res.message || 'Cleared');
			setTimeout(function () { window.location.reload(); }, 400);
		});
	}

	document.querySelectorAll('.eosite-rflow-prefill-404').forEach(function (btn) {
		btn.addEventListener('click', function () {
			var src = document.getElementById('eosite-rflow-rd-src');
			if (src) {
				src.value = btn.getAttribute('data-path') || '';
				src.focus();
			}
		});
	});

	var auditSmBtn = document.getElementById('eosite-rflow-audit-sitemap-btn');
	var smInput = document.getElementById('eosite-rflow-sitemap-url');
	var smOut = document.getElementById('eosite-rflow-sitemap-out');
	if (auditSmBtn && smOut) {
		auditSmBtn.addEventListener('click', async function () {
			smOut.textContent = cfg ? cfg.i18n.checking : 'Checking...';
			var res = await postRest('audit-sitemap', { sitemap_url: smInput ? smInput.value : '' });
			smOut.textContent = JSON.stringify(res, null, 2);
		});
	}

	// Bulk CSV Redirect Import
	var csvFile = document.getElementById('eosite-rflow-rd-csv-file');
	var csvText = document.getElementById('eosite-rflow-rd-csv-text');
	var csvBtn = document.getElementById('eosite-rflow-rd-csv-btn');
	if (csvFile && csvText) {
		csvFile.addEventListener('change', function () {
			var file = csvFile.files && csvFile.files[0];
			if (!file) {
				return;
			}
			var reader = new FileReader();
			reader.onload = function (ev) {
				csvText.value = String((ev && ev.target && ev.target.result) || '');
			};
			reader.readAsText(file);
		});
	}
	if (csvBtn && csvText) {
		csvBtn.addEventListener('click', async function () {
			if (!csvText.value.trim()) {
				showToast('Select a CSV file or paste CSV rows first.');
				return;
			}
			csvBtn.disabled = true;
			try {
				var res = await postRest('import-redirects-csv', { csv: csvText.value });
				showToast(res.message || 'CSV processed.');
				if (res.imported > 0 || res.updated > 0) {
					setTimeout(function () { window.location.reload(); }, 650);
				}
			} finally {
				csvBtn.disabled = false;
			}
		});
	}

	// Settings JSON Export & Import
	var exportJsonBtn = document.getElementById('eosite-rflow-export-json-btn');
	if (exportJsonBtn && cfg) {
		exportJsonBtn.addEventListener('click', async function () {
			exportJsonBtn.disabled = true;
			try {
				var res = await fetch(cfg.restRoot + 'export-settings', {
					method: 'GET',
					headers: { 'X-WP-Nonce': cfg.nonce }
				});
				var data = await res.json();
				var blob = new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' });
				var url = URL.createObjectURL(blob);
				var a = document.createElement('a');
				a.href = url;
				a.download = 'eosite-rankflow-settings.json';
				document.body.appendChild(a);
				a.click();
				document.body.removeChild(a);
				URL.revokeObjectURL(url);
				showToast('RankFlow settings exported.');
			} finally {
				exportJsonBtn.disabled = false;
			}
		});
	}

	var importJsonFile = document.getElementById('eosite-rflow-import-json-file');
	var importJsonText = document.getElementById('eosite-rflow-import-json-text');
	var importJsonBtn = document.getElementById('eosite-rflow-import-json-btn');
	if (importJsonFile && importJsonText) {
		importJsonFile.addEventListener('change', function () {
			var file = importJsonFile.files && importJsonFile.files[0];
			if (!file) {
				return;
			}
			var reader = new FileReader();
			reader.onload = function (ev) {
				importJsonText.value = String((ev && ev.target && ev.target.result) || '');
			};
			reader.readAsText(file);
		});
	}
	if (importJsonBtn && importJsonText) {
		importJsonBtn.addEventListener('click', async function () {
			var raw = importJsonText.value.trim();
			if (!raw) {
				showToast('Provide exported RankFlow JSON first.');
				return;
			}
			var parsed;
			try {
				parsed = JSON.parse(raw);
			} catch (e) {
				showToast('Invalid JSON syntax.');
				return;
			}
			importJsonBtn.disabled = true;
			try {
				var res = await postRest('import-settings', parsed);
				showToast(res.message || 'Imported.');
				if (Array.isArray(res.applied) && res.applied.length > 0) {
					setTimeout(function () { window.location.reload(); }, 650);
				}
			} finally {
				importJsonBtn.disabled = false;
			}
		});
	}
})();
