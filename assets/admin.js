(function () {
  'use strict';

  var cfg = window.RankPulseAdmin || {};
  var toast = document.getElementById('rp-toast');

  function showToast(msg) {
    if (!toast) return;
    toast.textContent = msg;
    toast.classList.add('is-visible');
    setTimeout(function () { toast.classList.remove('is-visible'); }, 2500);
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

  document.querySelectorAll('.rp-save-meta-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var row = btn.closest('.rp-audit-row');
      if (!row) return;
      var pid = row.getAttribute('data-post');
      var mt = row.querySelector('.rp-meta-title').value;
      var md = row.querySelector('.rp-meta-desc').value;
      btn.disabled = true;
      postAjax('rankpulse_save_meta', { post_id: pid, meta_title: mt, meta_desc: md }, function (res) {
        btn.disabled = false;
        showToast((res && res.data && res.data.message) || 'Saved');
      });
    });
  });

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
      var p = btn.getAttribute('data-path');
      var src = document.getElementById('rp-red-src');
      var dest = document.getElementById('rp-red-dest');
      if (src) src.value = p || '';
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
})();
