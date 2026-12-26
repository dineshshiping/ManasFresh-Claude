/*
 * ManasFresh API client.
 * - base URL from the page config (<script type="application/json" id="mf-config">)
 * - JSON envelope {success, message, data, error_code, errors}
 * - X-CSRF-Token on every mutation
 * - 15 s timeout; retries only for GET or requests that carry an Idempotency-Key
 * - 401 -> login page (with ?next=)
 */
(function () {
  'use strict';

  var cfgEl = document.getElementById('mf-config');
  var cfg = cfgEl ? JSON.parse(cfgEl.textContent || '{}') : {};
  var MF = (window.MF = window.MF || {});
  MF.config = cfg;
  var csrf = cfg.csrf || '';

  function ApiError(status, code, message, errors, data) {
    this.name = 'ApiError';
    this.status = status;
    this.code = code || 'ERROR';
    this.message = message || 'Something went wrong.';
    this.errors = errors || {};
    this.data = data || null;
  }
  ApiError.prototype = Object.create(Error.prototype);
  MF.ApiError = ApiError;

  MF.setCsrf = function (t) { if (t) { csrf = t; } };
  MF.getCsrf = function () { return csrf; };

  MF.newKey = function () {
    if (window.crypto && crypto.randomUUID) { return crypto.randomUUID(); }
    var a = new Uint8Array(16);
    (window.crypto || window.msCrypto).getRandomValues(a);
    return Array.prototype.map.call(a, function (b) { return ('0' + b.toString(16)).slice(-2); }).join('');
  };

  function buildUrl(path, query) {
    var url = (cfg.api || '/api/') + path.replace(/^\//, '');
    if (query) {
      var parts = [];
      Object.keys(query).forEach(function (k) {
        var v = query[k];
        if (v !== undefined && v !== null && v !== '') { parts.push(encodeURIComponent(k) + '=' + encodeURIComponent(v)); }
      });
      if (parts.length) { url += (url.indexOf('?') >= 0 ? '&' : '?') + parts.join('&'); }
    }
    return url;
  }

  function sleep(ms) { return new Promise(function (r) { setTimeout(r, ms); }); }

  function once(method, url, opts) {
    var ctrl = new AbortController();
    var timer = setTimeout(function () { ctrl.abort(); }, opts.timeout || 15000);
    var headers = { 'Accept': 'application/json' };
    var body;
    if (method !== 'GET') { headers['X-CSRF-Token'] = csrf; }
    if (opts.idempotencyKey) { headers['Idempotency-Key'] = opts.idempotencyKey; }
    if (opts.form) {
      body = opts.form; // FormData: browser sets the multipart boundary
    } else if (opts.body !== undefined) {
      headers['Content-Type'] = 'application/json';
      body = JSON.stringify(opts.body);
    }
    return fetch(url, { method: method, headers: headers, body: body, credentials: 'same-origin', signal: ctrl.signal })
      .then(function (res) {
        clearTimeout(timer);
        return res.text().then(function (text) {
          var json = null;
          try { json = text ? JSON.parse(text) : null; } catch (e) { json = null; }
          return { status: res.status, json: json, replayed: res.headers.get('Idempotent-Replayed') === 'true' };
        });
      }, function (err) {
        clearTimeout(timer);
        throw new ApiError(0, err && err.name === 'AbortError' ? 'TIMEOUT' : 'NETWORK', err && err.name === 'AbortError' ? 'The request timed out. Please try again.' : 'Network error. Check your connection and try again.');
      });
  }

  function request(method, path, opts) {
    opts = opts || {};
    var url = buildUrl(path, opts.query);
    var canRetry = method === 'GET' || !!opts.idempotencyKey;
    var attempts = canRetry ? 3 : 1;
    var attempt = 0;

    function run() {
      attempt++;
      return once(method, url, opts).then(function (r) {
        if (r.status >= 500 && r.status !== 503 && attempt < attempts) {
          return sleep(400 * attempt).then(run);
        }
        var env = r.json;
        if (!env || typeof env.success !== 'boolean') {
          throw new ApiError(r.status, 'BAD_RESPONSE', 'Unexpected response from the server.');
        }
        if (env.data && env.data.csrf_token) { MF.setCsrf(env.data.csrf_token); }
        if (!env.success) {
          if (r.status === 401 && !opts.noRedirect) {
            window.location.href = (cfg.base || '/') + 'login.php?next=' + encodeURIComponent(window.location.pathname + window.location.search);
          }
          throw new ApiError(r.status, env.error_code, env.message, env.errors, env.data);
        }
        env.replayed = r.replayed;
        return env;
      }, function (err) {
        if (canRetry && attempt < attempts && (err.code === 'NETWORK' || err.code === 'TIMEOUT')) {
          return sleep(500 * attempt).then(run);
        }
        throw err;
      });
    }
    return run();
  }

  MF.api = {
    get: function (path, query, opts) { return request('GET', path, Object.assign({ query: query }, opts || {})); },
    post: function (path, body, opts) { return request('POST', path, Object.assign({ body: body || {} }, opts || {})); },
    patch: function (path, body, opts) { return request('PATCH', path, Object.assign({ body: body || {} }, opts || {})); },
    del: function (path, query, opts) { return request('DELETE', path, Object.assign({ query: query }, opts || {})); },
    upload: function (path, formData, opts) { return request('POST', path, Object.assign({ form: formData }, opts || {})); },
    request: request
  };
})();
