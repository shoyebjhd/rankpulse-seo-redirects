(function () {
  'use strict';

  var cfg = window.RankPulseAdmin || {};
  var toast = document.getElementById('rp-toast');

  function showToast(msg) {
    if (!toast) return;
    toast.textContent = msg;
    toast.classList.add('is-visible');
    setTimeout(function () { toast.classList.remove('is-visible'); }, 2600);
  }

  function postAjax(action, params, cb) {
    var body = new URLSearchParams(Object.assign({ action: action, nonce: cfg.nonce || '' }, params || {}));
    fetch(cfg.ajaxUrl || window.ajaxurl, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
      body: body.toString()
    }).then(function (r) { return r.json(); }).then(cb).catch(function () {
      showToast('Request error.');
    });
  }

  document.querySelectorAll('.rp-tab').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var target = btn.getAttribute('data-tab');
      document.querySelectorAll('.rp-tab').forEach(function (t) { t.classList.toggle('is-active', t === btn); });
      document.querySelectorAll('.rp-pane').forEach(function (p) { p.classList.toggle('is-active', p.getAttribute('data-pane') === target); });
    });
  });

  document.querySelectorAll('.rp-filter').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var f = btn.getAttribute('data-filter');
      document.querySelectorAll('.rp-filter').forEach(function (b) { b.classList.toggle('is-active', b === btn); });
      document.querySelectorAll('.rp-audit-row').forEach(function (row) {
        var flags = row.getAttribute('data-flags') || '';
        if (f === 'all') row.style.display = '';
        else if (f === 'issues') row.style.display = flags.trim() !== '' ? '' : 'none';
        else row.style.display = flags.indexOf(f) !== -1 ? '' : 'none';
      });
    });
  });

  document.querySelectorAll('.rp-meta-title, .rp-meta-desc').forEach(function (inp) {
    inp.addEventListener('input', function () {
      var meter = inp.nextElementSibling ? inp.nextElementSibling.querySelector('span') : null;
      if (!meter) return;
      var isTitle = inp.classList.contains('rp-meta-title');
      var px = Math.round((inp.value || '').length * (isTitle ? 9 : 6));
      meter.textContent = px + 'px / ' + (isTitle ? '580px' : '920px');
    });
  });

  document.querySelectorAll('.rp-save-meta-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var row = btn.closest('.rp-audit-row');
      if (!row) return;
      btn.disabled = true;
      postAjax('rankpulse_save_meta', {
        post_id: row.getAttribute('data-post'),
        meta_title: row.querySelector('.rp-meta-title').value,
        meta_desc: row.querySelector('.rp-meta-desc').value
      }, function (res) {
        btn.disabled = false;
        showToast((res && res.data && res.data.message) || 'Saved');
      });
    });
  });

  var autoFillBtn = document.getElementById('rp-autofill-btn');
  if (autoFillBtn) {
    autoFillBtn.addEventListener('click', function () {
      autoFillBtn.disabled = true;
      postAjax('rankpulse_autofill_desc', {}, function (res) {
        autoFillBtn.disabled = false;
        showToast((res && res.data && res.data.message) || 'Done');
        if (res && res.success && res.data && res.data.filled > 0) {
          setTimeout(function () { window.location.reload(); }, 500);
        }
      });
    });
  }

  var linkRuleForm = document.getElementById('rp-link-rule-form');
  if (linkRuleForm) {
    linkRuleForm.addEventListener('submit', function (e) {
      e.preventDefault();
      var fd = new FormData(linkRuleForm);
      var data = {};
      fd.forEach(function (v, k) { data[k] = v; });
      postAjax('rankpulse_save_link_rule', data, function (res) {
        showToast((res && res.data && res.data.message) || 'Saved');
        if (res && res.success) setTimeout(function () { window.location.reload(); }, 400);
      });
    });
  }

  document.querySelectorAll('.rp-del-lr-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      postAjax('rankpulse_delete_link_rule', { id: btn.getAttribute('data-id') }, function (res) {
        showToast((res && res.data && res.data.message) || 'Removed');
        if (res && res.success) setTimeout(function () { window.location.reload(); }, 400);
      });
    });
  });

  document.querySelectorAll('.rp-prefill-link-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var kwEl = document.getElementById('rp-kw-input');
      var tgtEl = document.getElementById('rp-kw-target');
      if (kwEl) kwEl.value = btn.getAttribute('data-kw') || '';
      if (tgtEl) tgtEl.value = btn.getAttribute('data-url') || '';
      showToast('Prefilled keyword & target path in Internal Link form.');
    });
  });

  var linkCfgForm = document.getElementById('rp-link-cfg-form');
  if (linkCfgForm) {
    linkCfgForm.addEventListener('submit', function (e) {
      e.preventDefault();
      var fd = new FormData(linkCfgForm);
      var data = {};
      fd.forEach(function (v, k) { data[k] = v; });
      postAjax('rankpulse_save_link_cfg', data, function (res) {
        showToast((res && res.data && res.data.message) || 'Saved');
      });
    });
  }

  var schemaForm = document.getElementById('rp-schema-form');
  if (schemaForm) {
    schemaForm.addEventListener('submit', function (e) {
      e.preventDefault();
      var fd = new FormData(schemaForm);
      var data = {};
      fd.forEach(function (v, k) { data[k] = v; });
      postAjax('rankpulse_save_schema', data, function (res) {
        showToast((res && res.data && res.data.message) || 'Saved');
        var pre = document.getElementById('rp-schema-preview');
        if (pre && res && res.data && res.data.preview) pre.textContent = res.data.preview;
      });
    });
  }

  var redForm = document.getElementById('rp-redirect-form');
  if (redForm) {
    redForm.addEventListener('submit', function (e) {
      e.preventDefault();
      var fd = new FormData(redForm);
      var data = {};
      fd.forEach(function (v, k) { data[k] = v; });
      postAjax('rankpulse_save_redirect', data, function (res) {
        showToast((res && res.data && res.data.message) || 'Saved');
        if (res && res.success) setTimeout(function () { window.location.reload(); }, 400);
      });
    });
  }

  document.querySelectorAll('.rp-del-red-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      postAjax('rankpulse_delete_redirect', { id: btn.getAttribute('data-id') }, function (res) {
        showToast((res && res.data && res.data.message) || 'Removed');
        if (res && res.success) setTimeout(function () { window.location.reload(); }, 400);
      });
    });
  });

  document.querySelectorAll('.rp-fix-404-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var src = document.getElementById('rp-red-src');
      var dest = document.getElementById('rp-red-dest');
      if (src) src.value = btn.getAttribute('data-path') || '';
      if (dest) dest.focus();
      showToast('Loaded 404 path into redirect form.');
    });
  });

  var clear404 = document.getElementById('rp-clear-404-btn');
  if (clear404) {
    clear404.addEventListener('click', function () {
      postAjax('rankpulse_clear_404', {}, function (res) {
        showToast((res && res.data && res.data.message) || 'Cleared');
        if (res && res.success) setTimeout(function () { window.location.reload(); }, 400);
      });
    });
  }

  var hygForm = document.getElementById('rp-hygiene-form');
  if (hygForm) {
    hygForm.addEventListener('submit', function (e) {
      e.preventDefault();
      var fd = new FormData(hygForm);
      var data = {};
      fd.forEach(function (v, k) { data[k] = v; });
      postAjax('rankpulse_save_hygiene', data, function (res) {
        showToast((res && res.data && res.data.message) || 'Saved');
      });
    });
  }

  var csvBtn = document.getElementById('rp-export-csv-btn');
  if (csvBtn) {
    csvBtn.addEventListener('click', function () {
      var lines = ['Post ID,Title,SEO Title,Meta Description,Flags'];
      document.querySelectorAll('.rp-audit-row').forEach(function (row) {
        var pid = row.getAttribute('data-post') || '';
        var ptitle = '"' + (row.getAttribute('data-title') || '').replace(/"/g, '""') + '"';
        var mt = '"' + (row.querySelector('.rp-meta-title').value || '').replace(/"/g, '""') + '"';
        var md = '"' + (row.querySelector('.rp-meta-desc').value || '').replace(/"/g, '""') + '"';
        var fl = '"' + (row.getAttribute('data-flags') || '') + '"';
        lines.push([pid, ptitle, mt, md, fl].join(','));
      });
      var blob = new Blob([lines.join('\n')], { type: 'text/csv;charset=utf-8;' });
      var a = document.createElement('a');
      a.href = URL.createObjectURL(blob);
      a.download = 'rankpulse-seo-audit.csv';
      a.click();
    });
  }

  var graphCsvBtn = document.getElementById('rp-export-graph-btn');
  if (graphCsvBtn) {
    graphCsvBtn.addEventListener('click', function () {
      var pane = document.querySelector('.rp-pane[data-pane="links"] .rp-panel:nth-child(2) tbody');
      if (!pane) return;
      var lines = ['Title,Type,Inbound,Outbound'];
      pane.querySelectorAll('tr').forEach(function (tr) {
        var tds = tr.querySelectorAll('td');
        if (tds.length < 3) return;
        var title = '"' + (tds[0].querySelector('strong') ? tds[0].querySelector('strong').textContent : '').replace(/"/g, '""') + '"';
        var typ = '"' + (tds[0].querySelector('.rp-kpi-sub') ? tds[0].querySelector('.rp-kpi-sub').textContent : '').replace(/"/g, '""') + '"';
        var inv = (tds[1].textContent || '').trim();
        var outv = (tds[2].textContent || '').trim();
        lines.push([title, typ, inv, outv].join(','));
      });
      var b = new Blob([lines.join('\n')], { type: 'text/csv;charset=utf-8;' });
      var dl = document.createElement('a');
      dl.href = URL.createObjectURL(b);
      dl.download = 'rankpulse-link-graph.csv';
      dl.click();
    });
  }

  var redCsvBtn = document.getElementById('rp-export-redirects-btn');
  if (redCsvBtn) {
    redCsvBtn.addEventListener('click', function () {
      var tbody = document.querySelector('#rp-redirect-form tbody');
      if (!tbody) { showToast('No active redirect rules to export.'); return; }
      var lines = ['Source,Target,Code,Hits'];
      tbody.querySelectorAll('tr').forEach(function (tr) {
        var codes = tr.querySelectorAll('code');
        var tds = tr.querySelectorAll('td');
        if (codes.length >= 2 && tds.length >= 3) {
          lines.push(['"' + codes[0].textContent.trim() + '"', '"' + codes[1].textContent.trim() + '"', tds[1].textContent.trim(), tds[2].textContent.trim()].join(','));
        }
      });
      var b = new Blob([lines.join('\n')], { type: 'text/csv;charset=utf-8;' });
      var dl = document.createElement('a');
      dl.href = URL.createObjectURL(b);
      dl.download = 'rankpulse-redirects.csv';
      dl.click();
    });
  }
})();
