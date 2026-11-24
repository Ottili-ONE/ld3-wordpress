/**
 * LD3 Connector admin dashboard JS.
 * Uses localized ld3Connector: { restBase, nonce, origin, connectUrl, i18n }
 */
(function () {
  'use strict';
  var cfg = window.ld3Connector || {};
  var i18n = cfg.i18n || {};

  function api(path, opts) {
    opts = opts || {};
    var headers = Object.assign({ 'Accept': 'application/json' }, opts.headers || {});
    if (cfg.nonce) headers['X-WP-Nonce'] = cfg.nonce;
    return fetch((cfg.restBase || '/wp-json/ld3/v1/') + path, Object.assign({}, opts, { headers: headers, credentials: 'same-origin' }))
      .then(function (r) {
        return r.json().catch(function () { return { error: r.status }; }).then(function (data) {
          if (!r.ok) throw Object.assign(new Error('HTTP ' + r.status), { status: r.status, data: data });
          return data;
        });
      });
  }

  function setStatus(msg, tone) {
    document.querySelectorAll('.ld3-status-label').forEach(function (el) {
      el.textContent = msg;
      el.setAttribute('data-tone', tone || '');
      el.className = 'ld3-status-label' + (tone ? ' ld3-' + tone : '');
    });
  }

  function check() {
    var btns = document.querySelectorAll('.ld3-check-btn');
    btns.forEach(function (b) { b.disabled = true; });
    setStatus(i18n.checking || 'Checking…', 'warn');
    api('check').then(function (res) {
      var origin = res.origin || cfg.origin || '';
      if (res.connected) {
        setStatus((i18n.connected || 'Connected') + (origin ? ' — ' + origin : ''), 'ok');
      } else if (res.reachable) {
        setStatus((i18n.reachable || 'LD3 reachable (login required)') + (origin ? ' — ' + origin : ''), 'warn');
      } else {
        setStatus((i18n.unreachable || 'Could not reach LD3') + (origin ? ' — ' + origin : ''), 'err');
      }
    }).catch(function () {
      setStatus(i18n.unreachable || 'Could not reach LD3', 'err');
    }).finally(function () {
      btns.forEach(function (b) { b.disabled = false; });
    });
  }

  function connect(e) {
    if (e) e.preventDefault();
    var url = cfg.connectUrl || (e.currentTarget && e.currentTarget.getAttribute('href'));
    if (url) window.location.href = url;
  }

  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.ld3-check-btn').forEach(function (b) {
      b.addEventListener('click', function (e) { e.preventDefault(); check(); });
    });
    document.querySelectorAll('.ld3-connect-btn').forEach(function (b) {
      b.addEventListener('click', connect);
    });
    if (document.querySelector('.ld3-check-btn')) {
      check();
      setInterval(check, 30000);
    }
  });
})();
