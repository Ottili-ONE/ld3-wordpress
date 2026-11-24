/**
 * LD3 Connector — Settings → LD3 Connector.
 * Localized config: { restBase, nonce, origin, loginUrl, i18n }
 */
(function () {
  'use strict';
  var cfg = window.ld3Connector || {};
  var i18n = cfg.i18n || {};

  function check() {
    var btn = document.querySelector('.ld3-check-btn');
    if (btn) btn.disabled = true;
    var label = document.querySelector('.ld3-status-label');
    if (label) label.textContent = i18n.checking || 'Checking…';

    fetch((cfg.restBase || '/wp-json/ld3/v1/') + 'check', {
      credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-WP-Nonce': cfg.nonce || '' }
    })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (!label) return;
        if (res && res.has_token && res.connected) {
          label.textContent = i18n.connected || 'Connected to LD3';
          label.setAttribute('data-tone', 'ok');
        } else if (res && res.has_token) {
          label.textContent = i18n.notConnected || 'Not connected';
          label.setAttribute('data-tone', 'warn');
        } else {
          label.textContent = i18n.notConnected || 'Not connected';
          label.setAttribute('data-tone', 'err');
        }
      })
      .catch(function () {
        if (label) {
          label.textContent = i18n.unreachable || 'Could not reach LD3';
          label.setAttribute('data-tone', 'err');
        }
      })
      .finally(function () { if (btn) btn.disabled = false; });
  }

  document.addEventListener('DOMContentLoaded', function () {
    var btn = document.querySelector('.ld3-check-btn');
    if (btn) {
      btn.addEventListener('click', function (e) { e.preventDefault(); check(); });
      check();
    }
  });
})();
