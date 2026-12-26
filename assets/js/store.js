/*
 * ManasFresh storefront + customer account controllers. Plain JS, no build step.
 * Every dynamic value is escaped with esc() before it is placed in HTML.
 */
(function () {
  'use strict';

  var MF = window.MF;
  var cfg = MF.config;
  var api = MF.api;
  var base = cfg.base || '/';

  // ------------------------------------------------------------------ helpers
  function esc(v) {
    return String(v === null || v === undefined ? '' : v)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
  }
  function $(sel, root) { return (root || document).querySelector(sel); }
  function $$(sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); }
  function u(path, q) {
    var s = base + path;
    if (q) {
      var p = Object.keys(q).filter(function (k) { return q[k] !== null && q[k] !== undefined && q[k] !== ''; })
        .map(function (k) { return encodeURIComponent(k) + '=' + encodeURIComponent(q[k]); });
      if (p.length) { s += '?' + p.join('&'); }
    }
    return s;
  }
  function money(dec) {
    if (dec === null || dec === undefined || dec === '') { return ''; }
    var s = String(dec);
    var neg = s.charAt(0) === '-';
    if (neg) { s = s.slice(1); }
    var parts = s.split('.');
    var r = parts[0];
    var last3 = r.slice(-3);
    var rest = r.slice(0, -3);
    if (rest) { r = rest.replace(/\B(?=(\d{2})+(?!\d))/g, ',') + ',' + last3; }
    return (neg ? '-' : '') + '₹' + r + '.' + ((parts[1] || '00') + '00').slice(0, 2);
  }
  function label(s) { return String(s || '').replace(/_/g, ' ').replace(/\b\w/g, function (c) { return c.toUpperCase(); }); }
  var methodLabels = { wallet: 'Wallet', upi: 'UPI', bank_transfer: 'Bank transfer', cod: 'Cash on delivery', cod_cash: 'Cash on delivery' };
  function methodLabel(m) { return m ? (methodLabels[m] || label(m)) : 'Not chosen yet'; }
  function fmtDate(iso, withTime) {
    if (!iso) { return ''; }
    var d = new Date(iso);
    var o = { day: '2-digit', month: 'short', year: 'numeric', timeZone: 'Asia/Kolkata' };
    if (withTime) { o.hour = '2-digit'; o.minute = '2-digit'; }
    try { return d.toLocaleString('en-IN', o); } catch (e) { return d.toISOString(); }
  }
  var badgeColors = {
    pending: 'warning', confirmed: 'info', processing: 'primary', shipped: 'primary', delivered: 'success', returned: 'secondary', cancelled: 'secondary',
    proof_uploaded: 'info', partially_paid: 'info', paid: 'success', failed: 'danger', refunded: 'secondary', partially_refunded: 'secondary', retained: 'secondary', void: 'secondary',
    awaiting_payment: 'warning', verified: 'success', rejected: 'danger', approved: 'success'
  };
  function badge(s) { return '<span class="badge badge-status text-bg-' + (badgeColors[s] || 'secondary') + '">' + esc(label(s)) + '</span>'; }

  function toast(message, type) {
    var area = $('#mf-toast-area');
    if (!area) { alert(message); return; }
    var div = document.createElement('div');
    div.className = 'alert alert-' + (type || 'success') + ' alert-dismissible fade show mt-3';
    div.setAttribute('role', type === 'danger' ? 'alert' : 'status');
    div.innerHTML = esc(message) + '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>';
    area.prepend(div);
    if (type !== 'danger') { setTimeout(function () { div.remove(); }, 6000); }
    div.scrollIntoView({ block: 'nearest' });
  }
  function errMsg(err) {
    var m = err && err.message ? err.message : 'Something went wrong.';
    if (err && err.errors) {
      var extra = Object.keys(err.errors).map(function (k) { return err.errors[k]; }).filter(function (x) { return x && m.indexOf(x) < 0; });
      if (extra.length && err.status === 422) { m += ' ' + extra.join(' '); }
    }
    return m;
  }

  /** Show field errors next to inputs (aria-describedby / aria-invalid). */
  function fieldErrors(form, errors) {
    $$('.is-invalid', form).forEach(function (el) { el.classList.remove('is-invalid'); el.removeAttribute('aria-invalid'); });
    $$('.invalid-feedback[data-dynamic]', form).forEach(function (el) { el.remove(); });
    var first = null;
    Object.keys(errors || {}).forEach(function (name) {
      var input = form.querySelector('[name="' + name + '"]');
      if (!input) { return; }
      input.classList.add('is-invalid');
      input.setAttribute('aria-invalid', 'true');
      var id = (input.id || name) + '-error';
      var fb = document.getElementById(id);
      if (!fb) {
        fb = document.createElement('div');
        fb.className = 'invalid-feedback';
        fb.id = id;
        fb.setAttribute('data-dynamic', '1');
        (input.closest('.input-group') || input).insertAdjacentElement('afterend', fb);
      }
      fb.textContent = errors[name];
      fb.classList.add('d-block');
      var desc = (input.getAttribute('aria-describedby') || '').split(' ').filter(Boolean);
      if (desc.indexOf(id) < 0) { desc.push(id); input.setAttribute('aria-describedby', desc.join(' ')); }
      if (!first) { first = input; }
    });
    if (first) { first.focus(); }
  }

  function busy(btn, on, text) {
    if (!btn) { return; }
    if (on) {
      btn.dataset.label = btn.innerHTML;
      btn.disabled = true;
      btn.innerHTML = '<span class="spinner-border spinner-border-sm" aria-hidden="true"></span> ' + esc(text || 'Please wait…');
    } else {
      btn.disabled = false;
      if (btn.dataset.label) { btn.innerHTML = btn.dataset.label; }
    }
  }

  function setCartCount(n) { $$('[data-cart-count]').forEach(function (el) { el.textContent = String(n); }); }

  function renderQr(container, text) {
    if (!container || typeof window.qrcode !== 'function') { return; }
    var qr = window.qrcode(0, 'M');
    qr.addData(text);
    qr.make();
    var count = qr.getModuleCount();
    var cell = Math.max(2, Math.floor(200 / (count + 8)));
    var canvas = document.createElement('canvas');
    canvas.width = canvas.height = cell * (count + 8);
    canvas.className = 'qr-canvas border rounded';
    canvas.setAttribute('role', 'img');
    canvas.setAttribute('aria-label', 'UPI QR code');
    var ctx = canvas.getContext('2d');
    ctx.fillStyle = '#fff';
    ctx.fillRect(0, 0, canvas.width, canvas.height);
    ctx.save();
    ctx.translate(cell * 4, cell * 4);
    ctx.fillStyle = '#000';
    for (var r = 0; r < count; r++) {
      for (var c = 0; c < count; c++) {
        if (qr.isDark(r, c)) { ctx.fillRect(c * cell, r * cell, cell, cell); }
      }
    }
    ctx.restore();
    container.innerHTML = '';
    container.appendChild(canvas);
  }

  function formData(form) {
    var out = {};
    new FormData(form).forEach(function (v, k) { out[k] = typeof v === 'string' ? v.trim() : v; });
    return out;
  }

  function stateOptions(selected) {
    return '<option value="">Choose state</option>' + (cfg.states || []).map(function (s) {
      return '<option value="' + esc(s.code) + '"' + (s.code === selected ? ' selected' : '') + '>' + esc(s.name) + '</option>';
    }).join('');
  }

  /** Payment instructions (UPI link + QR, or bank details). */
  function instructionsHtml(ins) {
    if (!ins) { return ''; }
    if (ins.method === 'upi') {
      return '<div class="border rounded p-3 bg-white">' +
        '<p class="mb-1">Pay exactly <strong>' + esc(money(ins.amount)) + '</strong> to UPI ID <strong class="user-select-all">' + esc(ins.upi_id) + '</strong> (' + esc(ins.payee_name) + ')' + (ins.upi_number ? ' · UPI number ' + esc(ins.upi_number) : '') + '.</p>' +
        '<p class="small text-muted mb-2">Reference: ' + esc(ins.reference) + '</p>' +
        '<div class="d-flex flex-wrap gap-3 align-items-center"><div data-qr="' + esc(ins.upi_link) + '"></div>' +
        '<a class="btn btn-success" href="' + esc(ins.upi_link) + '"><i class="bi bi-phone" aria-hidden="true"></i> Pay with a UPI app</a></div>' +
        '<p class="small text-muted mt-2 mb-0">After paying, upload a screenshot below. The link only fills in the amount; we confirm the payment after checking the proof.</p></div>';
    }
    if (ins.method === 'bank_transfer') {
      return '<div class="border rounded p-3 bg-white"><p class="mb-2">Transfer exactly <strong>' + esc(money(ins.amount)) + '</strong> to:</p>' +
        '<dl class="row small mb-0">' +
        '<dt class="col-sm-4">Account name</dt><dd class="col-sm-8">' + esc(ins.account_name) + '</dd>' +
        '<dt class="col-sm-4">Account number</dt><dd class="col-sm-8 user-select-all">' + esc(ins.account_number) + '</dd>' +
        '<dt class="col-sm-4">IFSC</dt><dd class="col-sm-8 user-select-all">' + esc(ins.ifsc) + '</dd>' +
        '<dt class="col-sm-4">Bank</dt><dd class="col-sm-8">' + esc(ins.bank_name) + (ins.branch ? ', ' + esc(ins.branch) : '') + '</dd>' +
        '<dt class="col-sm-4">Reference</dt><dd class="col-sm-8">' + esc(ins.reference) + '</dd></dl>' +
        '<p class="small text-muted mt-2 mb-0">Upload the transfer receipt (screenshot or PDF) below with the UTR number.</p></div>';
    }
    return '';
  }
  function activateQrs(root) { $$('[data-qr]', root).forEach(function (el) { renderQr(el, el.getAttribute('data-qr')); }); }

  // ------------------------------------------------------------------ Firebase (only in firebase OTP mode)
  var fb = { ready: null, verifier: null };
  function loadScript(src) {
    return new Promise(function (resolve, reject) {
      var s = document.createElement('script');
      s.src = src; s.async = true;
      s.onload = resolve; s.onerror = function () { reject(new Error('Could not load ' + src)); };
      document.head.appendChild(s);
    });
  }
  function firebaseReady() {
    if (fb.ready) { return fb.ready; }
    var v = '10.12.2';
    fb.ready = loadScript('https://www.gstatic.com/firebasejs/' + v + '/firebase-app-compat.js')
      .then(function () { return loadScript('https://www.gstatic.com/firebasejs/' + v + '/firebase-auth-compat.js'); })
      .then(function () {
        if (!window.firebase.apps.length) { window.firebase.initializeApp(cfg.firebase); }
        return window.firebase.auth();
      });
    return fb.ready;
  }
  /** Send an SMS through Firebase; resolves to a confirmationResult. */
  function firebaseSend(phone, containerId) {
    return firebaseReady().then(function (auth) {
      if (fb.verifier) { try { fb.verifier.clear(); } catch (e) { /* ignore */ } }
      fb.verifier = new window.firebase.auth.RecaptchaVerifier(containerId, { size: 'invisible' });
      return auth.signInWithPhoneNumber(phone, fb.verifier);
    });
  }
  function firebaseConfirm(confirmation, code) {
    return confirmation.confirm(code).then(function (cred) {
      return cred.user.getIdToken(true).then(function (token) {
        return window.firebase.auth().signOut().then(function () { return token; }); // server session takes over
      });
    });
  }

  // ------------------------------------------------------------------ OTP widget (login, reauth, change phone)
  /**
   * Renders phone/OTP inputs into `root` and resolves with the verified result:
   *   server modes -> {challenge_id, phone, otp}; firebase -> {firebase_id_token, phone}
   */
  function otpWidget(root, opts) {
    var uid = 'otp' + Math.random().toString(36).slice(2, 8);
    return new Promise(function (resolve) {
      root.innerHTML =
        '<form class="otp-phone" novalidate>' +
        (opts.fixedPhone ? '<p class="mb-2">' + esc(opts.title || 'We will send an OTP to') + ' <strong>' + esc(opts.fixedPhone) + '</strong>.</p>' :
          '<label class="form-label" for="' + uid + '-p">' + esc(opts.title || 'Mobile number') + '</label>' +
          '<div class="input-group"><span class="input-group-text">+91</span><input type="tel" class="form-control" id="' + uid + '-p" name="phone" inputmode="numeric" maxlength="14" autocomplete="tel-national" required></div>') +
        '<div id="' + uid + '-rc"></div>' +
        '<button class="btn btn-success mt-2" type="submit">Send OTP</button></form>' +
        '<form class="otp-code d-none mt-3" novalidate>' +
        '<p class="small otp-msg"></p><label class="form-label" for="' + uid + '-c">Enter the 6-digit OTP</label>' +
        '<input type="text" class="form-control otp-input w-auto" id="' + uid + '-c" name="otp" inputmode="numeric" maxlength="6" autocomplete="one-time-code" required>' +
        '<div class="d-flex gap-2 mt-2"><button class="btn btn-success" type="submit">Verify</button>' +
        '<button class="btn btn-link otp-resend" type="button" disabled>Resend OTP</button></div></form>';
      var pf = $('.otp-phone', root), cf = $('.otp-code', root);
      var state = { challenge: null, phone: null, confirmation: null, timer: null };
      function countdown(sec) {
        var btn = $('.otp-resend', root);
        clearInterval(state.timer);
        btn.disabled = true;
        var left = sec;
        btn.textContent = 'Resend in ' + left + 's';
        state.timer = setInterval(function () {
          left--;
          if (left <= 0) { clearInterval(state.timer); btn.disabled = false; btn.textContent = 'Resend OTP'; }
          else { btn.textContent = 'Resend in ' + left + 's'; }
        }, 1000);
      }
      function send(btn) {
        var phone = opts.fixedPhone || ('+91' + String(formData(pf).phone || '').replace(/\D/g, '').slice(-10));
        busy(btn, true, 'Sending…');
        var p;
        if (cfg.otp_mode === 'firebase') {
          p = firebaseSend(phone, uid + '-rc').then(function (conf) {
            state.confirmation = conf; state.phone = phone;
            return { message: 'OTP sent to ' + phone + '.', resend_after_seconds: 60 };
          });
        } else {
          p = api.post('auth/request-otp.php', { phone: phone, purpose: opts.purpose }).then(function (r) {
            state.challenge = r.data.challenge_id; state.phone = phone;
            return { message: r.message, resend_after_seconds: r.data.resend_after_seconds };
          });
        }
        return p.then(function (r) {
          busy(btn, false);
          pf.classList.add('d-none');
          cf.classList.remove('d-none');
          $('.otp-msg', root).textContent = r.message;
          countdown(r.resend_after_seconds || cfg.otp_resend_cooldown_seconds || 60);
          $('[name=otp]', cf).focus();
        }, function (err) {
          busy(btn, false);
          if (err.errors && err.errors.phone) { fieldErrors(pf, { phone: err.errors.phone }); } else { toast(errMsg(err), 'danger'); }
        });
      }
      pf.addEventListener('submit', function (e) { e.preventDefault(); send($('button[type=submit]', pf)); });
      $('.otp-resend', root).addEventListener('click', function (e) { send(e.target); });
      cf.addEventListener('submit', function (e) {
        e.preventDefault();
        var code = String(formData(cf).otp || '').replace(/\D/g, '');
        if (!/^\d{6}$/.test(code)) { fieldErrors(cf, { otp: 'Enter the 6-digit OTP.' }); return; }
        var btn = $('button[type=submit]', cf);
        if (cfg.otp_mode === 'firebase') {
          busy(btn, true, 'Verifying…');
          firebaseConfirm(state.confirmation, code).then(function (token) {
            busy(btn, false);
            resolve({ firebase_id_token: token, phone: state.phone, form: cf, button: btn });
          }, function () { busy(btn, false); fieldErrors(cf, { otp: 'The OTP is incorrect or has expired.' }); });
        } else {
          resolve({ challenge_id: state.challenge, phone: state.phone, otp: code, form: cf, button: btn });
        }
      });
      if (opts.fixedPhone && opts.autoSend) { send($('button[type=submit]', pf)); }
    });
  }

  /** Re-verify the current number. Resolves with a single-use reauth_challenge_id. */
  function reauth(root, title) {
    return new Promise(function (resolve, reject) {
      if (!cfg.user || !cfg.user.phone) { reject(new Error('Not signed in')); return; }
      var attempt = function () {
        otpWidget(root, { fixedPhone: cfg.user.phone, purpose: 'reauth', title: title || 'To continue, verify your current number' }).then(function (res) {
          busy(res.button, true, 'Verifying…');
          var body = res.firebase_id_token ? { firebase_id_token: res.firebase_id_token } : { challenge_id: res.challenge_id, otp: res.otp };
          api.post('auth/reauth.php', body).then(function (r) {
            resolve(r.data.reauth_challenge_id);
          }, function (err) {
            busy(res.button, false);
            if (err.code === 'INVALID_OTP') { fieldErrors(res.form, { otp: err.message }); } else { toast(errMsg(err), 'danger'); }
            attempt();
          });
        });
      };
      attempt();
    });
  }

  // ------------------------------------------------------------------ global behaviour
  document.addEventListener('click', function (e) {
    var t = e.target.closest('[data-action="logout"]');
    if (t) {
      e.preventDefault();
      api.post('auth/logout.php', {}).then(function () { window.location.href = u(''); }, function () { window.location.href = u(''); });
      return;
    }
    var add = e.target.closest('[data-add-to-cart]');
    if (add) {
      e.preventDefault();
      var pid = parseInt(add.getAttribute('data-add-to-cart'), 10);
      var qtyInput = add.getAttribute('data-qty-input') ? $(add.getAttribute('data-qty-input')) : null;
      var qty = parseInt(qtyInput ? qtyInput.value : (add.getAttribute('data-qty') || '1'), 10) || 1;
      if (!cfg.user) {
        try { sessionStorage.setItem('mf_pending_cart', JSON.stringify({ product_id: pid, quantity: qty })); } catch (err) { /* private mode */ }
        window.location.href = u('login.php', { next: window.location.pathname + window.location.search });
        return;
      }
      busy(add, true, 'Adding…');
      api.post('cart/add.php', { product_id: pid, quantity: qty }).then(function (r) {
        busy(add, false);
        setCartCount(r.data.count);
        toast(r.message + ' ');
      }, function (err) { busy(add, false); toast(errMsg(err), 'danger'); });
    }
  });
  $$('select[data-autosubmit]').forEach(function (s) { s.addEventListener('change', function () { s.form.submit(); }); });

  // ------------------------------------------------------------------ pages
  var pages = {};

  // Product: pincode check
  pages.product = function () {
    var form = $('[data-pincode-form]');
    if (!form) { return; }
    var out = $('#pin-result');
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var pin = $('#pin').value.trim();
      if (!/^[1-9]\d{5}$/.test(pin)) { out.innerHTML = '<span class="text-danger">Enter a valid 6-digit pincode.</span>'; return; }
      out.textContent = 'Checking…';
      api.get('init/pincode.php', { pincode: pin }).then(function (r) {
        var d = r.data;
        if (!d.serviceable) { out.innerHTML = '<span class="text-danger"><i class="bi bi-x-circle" aria-hidden="true"></i> ' + esc(d.reason || 'Delivery is not available to this pincode.') + '</span>'; return; }
        var cod = { full: 'Cash on delivery available', advance_only: 'Cash on delivery only with a part payment in advance', none: 'Cash on delivery not available' }[d.cod_policy];
        out.innerHTML = '<span class="text-success"><i class="bi bi-truck" aria-hidden="true"></i> Delivers in ' + esc(d.estimated_delivery_days || 'a few days') + '.</span><br>' +
          (d.prepaid_available ? 'Online payment (UPI / bank / wallet) available. ' : 'Online payment not available. ') + esc(cod) + '.';
      }, function (err) { out.innerHTML = '<span class="text-danger">' + esc(errMsg(err)) + '</span>'; });
    });
  };

  // Login
  pages.login = function () {
    var root = $('#login-root');
    if (!root) { return; }
    var next = root.getAttribute('data-next') || u('');
    function finish() {
      var pending = null;
      try { pending = JSON.parse(sessionStorage.getItem('mf_pending_cart') || 'null'); sessionStorage.removeItem('mf_pending_cart'); } catch (e) { pending = null; }
      if (pending && pending.product_id) {
        api.post('cart/add.php', { product_id: pending.product_id, quantity: pending.quantity || 1 }).then(function () { window.location.href = next; }, function () { window.location.href = next; });
      } else {
        window.location.href = next;
      }
    }
    var pf = $('#phone-form'), cf = $('#otp-form');
    var st = { challenge: null, phone: null, confirmation: null, timer: null };
    function countdown(sec) {
      var b = $('#resend-otp'); clearInterval(st.timer); b.disabled = true; var left = sec;
      b.textContent = 'Resend in ' + left + 's';
      st.timer = setInterval(function () { left--; if (left <= 0) { clearInterval(st.timer); b.disabled = false; b.textContent = 'Resend OTP'; } else { b.textContent = 'Resend in ' + left + 's'; } }, 1000);
    }
    function send(btn) {
      var digits = $('#login-phone').value.replace(/\D/g, '').replace(/^(91|0)(?=\d{10}$)/, '');
      $('#phone-err').textContent = '';
      if (!/^[6-9]\d{9}$/.test(digits)) { $('#phone-err').textContent = 'Enter a valid 10-digit Indian mobile number.'; $('#login-phone').setAttribute('aria-invalid', 'true'); $('#login-phone').focus(); return; }
      var phone = '+91' + digits;
      busy(btn, true, 'Sending…');
      var p = cfg.otp_mode === 'firebase'
        ? firebaseSend(phone, 'recaptcha-container').then(function (c) { st.confirmation = c; return { message: 'OTP sent to ' + phone + '.', resend: 60 }; })
        : api.post('auth/request-otp.php', { phone: phone, purpose: 'login' }).then(function (r) { st.challenge = r.data.challenge_id; return { message: r.message, resend: r.data.resend_after_seconds }; });
      p.then(function (r) {
        st.phone = phone; busy(btn, false);
        pf.classList.add('d-none'); cf.classList.remove('d-none');
        $('#otp-sent-msg').textContent = r.message;
        countdown(r.resend || 60);
        $('#login-otp').focus();
      }, function (err) { busy(btn, false); $('#phone-err').textContent = errMsg(err); });
    }
    pf.addEventListener('submit', function (e) { e.preventDefault(); send($('#send-otp')); });
    $('#resend-otp').addEventListener('click', function (e) { send(e.target); });
    $('#change-number').addEventListener('click', function () { cf.classList.add('d-none'); pf.classList.remove('d-none'); $('#login-phone').focus(); });
    cf.addEventListener('submit', function (e) {
      e.preventDefault();
      var code = $('#login-otp').value.replace(/\D/g, '');
      $('#otp-err').textContent = '';
      if (!/^\d{6}$/.test(code)) { $('#otp-err').textContent = 'Enter the 6-digit OTP.'; $('#login-otp').focus(); return; }
      var btn = $('button[type=submit]', cf);
      busy(btn, true, 'Verifying…');
      var p = cfg.otp_mode === 'firebase'
        ? firebaseConfirm(st.confirmation, code).then(function (token) { return api.post('auth/firebase-exchange.php', { id_token: token }); })
        : api.post('auth/verify-otp.php', { challenge_id: st.challenge, phone: st.phone, otp: code });
      p.then(finish, function (err) { busy(btn, false); $('#otp-err').textContent = err && err.message ? err.message : 'The OTP is incorrect or has expired.'; $('#login-otp').focus(); });
    });
  };

  // Cart
  pages.cart = function () {
    var root = $('#cart-root');
    function render(c) {
      setCartCount(c.count);
      if (!c.items.length) {
        root.innerHTML = '<div class="text-center py-5"><i class="bi bi-basket display-4 text-success" aria-hidden="true"></i><p class="mt-3">Your cart is empty.</p><a class="btn btn-success" href="' + esc(u('products.php')) + '">Start shopping</a></div>';
        return;
      }
      var rows = c.items.map(function (it) {
        return '<tr data-pid="' + it.product_id + '">' +
          '<td><img src="' + esc(it.image) + '" alt="" class="cart-thumb rounded"></td>' +
          '<td><a href="' + esc(it.url) + '">' + esc(it.name) + '</a><div class="small text-muted">' + esc(it.unit_label || '') + '</div>' +
          (it.issue ? '<div class="small text-danger" role="alert">' + esc(it.issue) + '</div>' : '') + '</td>' +
          '<td class="num">' + esc(money(it.unit_price)) + (it.mrp ? '<br><del class="small text-muted">' + esc(money(it.mrp)) + '</del>' : '') + '</td>' +
          '<td><label class="visually-hidden" for="q' + it.product_id + '">Quantity for ' + esc(it.name) + '</label>' +
          '<input type="number" class="form-control form-control-sm qty-input" id="q' + it.product_id + '" min="1" max="' + it.max_quantity + '" value="' + it.quantity + '" data-qty></td>' +
          '<td class="num fw-semibold">' + esc(money(it.line_total)) + '</td>' +
          '<td><button type="button" class="btn btn-sm btn-outline-danger" data-remove aria-label="Remove ' + esc(it.name) + '"><i class="bi bi-trash" aria-hidden="true"></i></button></td></tr>';
      }).join('');
      root.innerHTML = '<div class="table-responsive"><table class="table align-middle bg-white"><thead><tr><th><span class="visually-hidden">Image</span></th><th>Product</th><th class="num">Price</th><th>Qty</th><th class="num">Total</th><th><span class="visually-hidden">Remove</span></th></tr></thead><tbody>' + rows + '</tbody></table></div>' +
        '<div class="d-flex flex-wrap justify-content-between align-items-center gap-3">' +
        '<a href="' + esc(u('products.php')) + '">&larr; Continue shopping</a>' +
        '<div class="text-end"><p class="mb-1">Subtotal <strong class="fs-5">' + esc(money(c.subtotal)) + '</strong></p><p class="small text-muted mb-2">Shipping and payment options are shown at checkout. Prices include GST.</p>' +
        (c.can_checkout ? '<a class="btn btn-success btn-lg" href="' + esc(u('checkout.php')) + '">Proceed to checkout</a>' : '<button class="btn btn-success btn-lg" disabled>Proceed to checkout</button><p class="small text-danger mt-1 mb-0">Fix the highlighted items first.</p>') +
        '</div></div>';
    }
    function load() { api.get('cart/index.php').then(function (r) { render(r.data); }, function (err) { root.innerHTML = '<div class="alert alert-danger">' + esc(errMsg(err)) + '</div>'; }); }
    root.addEventListener('change', function (e) {
      if (!e.target.matches('[data-qty]')) { return; }
      var tr = e.target.closest('tr');
      var q = parseInt(e.target.value, 10);
      api.patch('cart/update.php', { product_id: parseInt(tr.getAttribute('data-pid'), 10), quantity: q }).then(function (r) { render(r.data); }, function (err) { toast(errMsg(err), 'danger'); load(); });
    });
    root.addEventListener('click', function (e) {
      var b = e.target.closest('[data-remove]');
      if (!b) { return; }
      var tr = b.closest('tr');
      if (!window.confirm('Remove this item from your cart?')) { return; }
      api.del('cart/remove.php', { product_id: tr.getAttribute('data-pid') }).then(function (r) { render(r.data); toast('Removed from cart.'); }, function (err) { toast(errMsg(err), 'danger'); });
    });
    load();
  };

  // Address form (checkout + addresses page)
  function addressFormHtml(a) {
    a = a || {};
    var f = function (name, lbl, attrs, val) {
      return '<div class="col-md-6"><label class="form-label" for="af-' + name + '">' + lbl + '</label><input class="form-control" id="af-' + name + '" name="' + name + '" value="' + esc(val !== undefined ? val : (a[name] || '')) + '" ' + (attrs || '') + '></div>';
    };
    return '<form class="address-form card card-body bg-light" novalidate>' +
      '<div class="row g-3">' +
      f('name', 'Full name', 'maxlength="150" required autocomplete="name"') +
      f('phone', 'Mobile number', 'maxlength="14" inputmode="numeric" required autocomplete="tel"', a.phone ? String(a.phone).replace(/^\+91/, '') : (cfg.user && cfg.user.phone ? cfg.user.phone.replace(/^\+91/, '') : '')) +
      '<div class="col-12"><label class="form-label" for="af-address_line1">Address (house, street)</label><input class="form-control" id="af-address_line1" name="address_line1" maxlength="255" required autocomplete="address-line1" value="' + esc(a.address_line1 || '') + '"></div>' +
      f('address_line2', 'Area / locality (optional)', 'maxlength="255" autocomplete="address-line2"') +
      f('landmark', 'Landmark (optional)', 'maxlength="150"') +
      f('city', 'City', 'maxlength="120" required autocomplete="address-level2"') +
      '<div class="col-md-6"><label class="form-label" for="af-state_code">State</label><select class="form-select" id="af-state_code" name="state_code" required>' + stateOptions(a.state_code) + '</select></div>' +
      f('pincode', 'Pincode', 'maxlength="6" inputmode="numeric" required autocomplete="postal-code"') +
      '<div class="col-md-6"><label class="form-label" for="af-address_type">Type</label><select class="form-select" id="af-address_type" name="address_type">' +
      ['home', 'office', 'other'].map(function (t) { return '<option value="' + t + '"' + (a.address_type === t ? ' selected' : '') + '>' + label(t) + '</option>'; }).join('') + '</select></div>' +
      '<div class="col-12"><details' + (a.gstin || a.company_name ? ' open' : '') + '><summary class="small">Business purchase? Add company name and GSTIN (optional)</summary><div class="row g-3 mt-1">' +
      f('company_name', 'Company name', 'maxlength="190"') + f('gstin', 'GSTIN', 'maxlength="15" autocapitalize="characters"') + '</div></details></div>' +
      '<div class="col-12 form-check ms-2"><input class="form-check-input" type="checkbox" id="af-default" name="is_default" value="1"' + (a.is_default ? ' checked' : '') + '><label class="form-check-label" for="af-default">Make this my default address</label></div>' +
      '</div><div class="mt-3 d-flex gap-2"><button class="btn btn-success" type="submit">Save address</button><button class="btn btn-link" type="button" data-cancel>Cancel</button></div></form>';
  }
  function readAddressForm(form) {
    var d = formData(form);
    d.is_default = !!form.querySelector('[name=is_default]').checked;
    ['address_line2', 'landmark', 'company_name', 'gstin'].forEach(function (k) { if (d[k] === '') { d[k] = null; } });
    return d;
  }

  // Checkout
  pages.checkout = function () {
    var st = { addresses: [], addressId: null, plan: 'full', method: null, mode: null, quote: null, key: MF.newKey(), placing: false };
    var addrRoot = $('#checkout-addresses'), payRoot = $('#checkout-payment'), sumRoot = $('#checkout-summary'), errRoot = $('#checkout-errors'), placeBtn = $('#place-order');

    function renderAddresses() {
      if (!st.addresses.length) { addrRoot.innerHTML = '<p class="small text-muted">You have no saved addresses yet.</p>'; showAddressForm(); return; }
      addrRoot.innerHTML = '<fieldset><legend class="visually-hidden">Choose an address</legend>' + st.addresses.map(function (a) {
        return '<div class="form-check border rounded p-3 ps-5 mb-2 bg-white"><input class="form-check-input" type="radio" name="addr" id="addr' + a.id + '" value="' + a.id + '"' + (a.id === st.addressId ? ' checked' : '') + '>' +
          '<label class="form-check-label w-100" for="addr' + a.id + '"><strong>' + esc(a.name) + '</strong> · ' + esc(a.phone) + (a.is_default ? ' <span class="badge text-bg-light">Default</span>' : '') +
          '<br><span class="small">' + esc([a.address_line1, a.address_line2, a.landmark, a.city, a.state, a.pincode].filter(Boolean).join(', ')) + '</span>' +
          (a.gstin ? '<br><span class="small text-muted">' + esc(a.company_name || '') + ' GSTIN ' + esc(a.gstin) + '</span>' : '') + '</label></div>';
      }).join('') + '</fieldset>';
    }
    function showAddressForm() {
      var slot = $('#address-form-slot');
      slot.innerHTML = addressFormHtml({});
      var form = $('form', slot);
      $('[data-cancel]', form).addEventListener('click', function () { slot.innerHTML = ''; });
      form.addEventListener('submit', function (e) {
        e.preventDefault();
        var btn = $('button[type=submit]', form); busy(btn, true, 'Saving…');
        api.post('user/addresses.php', readAddressForm(form)).then(function (r) {
          slot.innerHTML = ''; st.addresses.unshift(r.data); st.addressId = r.data.id; renderAddresses(); quote();
        }, function (err) { busy(btn, false); fieldErrors(form, err.errors); if (!err.errors || !Object.keys(err.errors).length) { toast(errMsg(err), 'danger'); } });
      });
      $('input', form).focus();
    }
    addrRoot.addEventListener('change', function (e) { if (e.target.name === 'addr') { st.addressId = parseInt(e.target.value, 10); st.method = null; quote(); } });
    $('[data-action="new-address"]').addEventListener('click', showAddressForm);

    function selectedRate() {
      if (st.plan === 'full') { return st.method === 'cod' ? 'cod' : 'prepaid'; }
      return st.mode === 'cod' ? 'cod' : 'prepaid';
    }

    function renderPayment(q) {
      var po = q.payment_options;
      var full = po.full, pa = po.partial_advance;
      var anyFull = full.some(function (f) { return f.available; });
      if (st.plan === 'full' && !anyFull && pa.available) { st.plan = 'partial_advance'; }
      if (st.plan === 'partial_advance' && !pa.available) { st.plan = 'full'; }
      var html = '<fieldset class="mb-3"><legend class="form-label fw-semibold">Payment plan</legend><div class="d-flex flex-wrap gap-3">' +
        '<div class="form-check"><input class="form-check-input" type="radio" name="plan" id="plan-full" value="full"' + (st.plan === 'full' ? ' checked' : '') + (anyFull ? '' : ' disabled') + '><label class="form-check-label" for="plan-full">Pay in full</label></div>' +
        '<div class="form-check"><input class="form-check-input" type="radio" name="plan" id="plan-pa" value="partial_advance"' + (st.plan === 'partial_advance' ? ' checked' : '') + (pa.available ? '' : ' disabled') + '><label class="form-check-label" for="plan-pa">Partial advance <span class="small text-muted">(pay part now, rest later)</span></label></div>' +
        '</div>' + (!pa.available && pa.reason && pa.reason !== 'Partial advance is not offered.' ? '<p class="small text-muted mb-0">Partial advance: ' + esc(pa.reason) + '</p>' : '') + '</fieldset>';
      if (st.plan === 'full') {
        if (st.method && !full.some(function (f) { return f.method === st.method && f.available; })) { st.method = null; }
        if (!st.method) { var first = full.filter(function (f) { return f.available; })[0]; st.method = first ? first.method : null; }
        html += '<fieldset><legend class="form-label fw-semibold">Pay with</legend>' + full.map(function (f) {
          return '<div class="form-check border rounded p-2 ps-5 mb-2 bg-white pay-option' + (f.available ? '' : ' disabled') + '"><input class="form-check-input" type="radio" name="method" id="m-' + f.method + '" value="' + f.method + '"' + (f.method === st.method ? ' checked' : '') + (f.available ? '' : ' disabled') + ' aria-describedby="m-' + f.method + '-d">' +
            '<label class="form-check-label w-100" for="m-' + f.method + '">' + esc(methodLabel(f.method)) + ' <span class="float-end small">' + esc(money(f.final_amount)) + '</span></label>' +
            '<div id="m-' + f.method + '-d" class="small text-muted">' + (f.available ? (f.method === 'cod' ? 'Pay in cash when the order arrives (shipping ' + esc(money(f.shipping_cost)) + ' incl. COD fee).' : (f.method === 'wallet' ? 'Paid instantly from your wallet.' : 'Pay now and upload the payment proof.')) : esc(f.reason)) + '</div></div>';
        }).join('') + '</fieldset>';
      } else {
        var modes = pa.modes.filter(function (m) { return m.available; });
        if (!st.mode || !modes.some(function (m) { return m.balance_mode === st.mode; })) { st.mode = modes.length ? modes[0].balance_mode : null; }
        var mode = pa.modes.filter(function (m) { return m.balance_mode === st.mode; })[0];
        var advMethods = mode ? mode.advance_methods : [];
        if (st.method && !advMethods.some(function (a) { return a.method === st.method && a.available; })) { st.method = null; }
        if (!st.method) { var fa = advMethods.filter(function (a) { return a.available; })[0]; st.method = fa ? fa.method : null; }
        html += '<div class="alert alert-success py-2" role="status">Pay <strong>' + esc(money(mode.advance_amount)) + '</strong> now. Balance <strong>' + esc(money(mode.balance_amount)) + '</strong> ' + (mode.balance_mode === 'cod' ? 'in cash on delivery.' : 'online before dispatch (within ' + esc(mode.balance_due_days) + ' days of confirmation).') + '</div>';
        if (pa.modes.length > 1) {
          html += '<fieldset class="mb-3"><legend class="form-label fw-semibold">How will you pay the balance?</legend>' + pa.modes.map(function (m) {
            return '<div class="form-check"><input class="form-check-input" type="radio" name="mode" id="mode-' + m.balance_mode + '" value="' + m.balance_mode + '"' + (m.balance_mode === st.mode ? ' checked' : '') + (m.available ? '' : ' disabled') + '><label class="form-check-label" for="mode-' + m.balance_mode + '">' + (m.balance_mode === 'cod' ? 'Cash on delivery' : 'Online before dispatch') + ' <span class="small text-muted">(total ' + esc(money(m.final_amount)) + ')</span></label>' + (m.available ? '' : '<div class="small text-muted">' + esc(m.reason) + '</div>') + '</div>';
          }).join('') + '</fieldset>';
        }
        html += '<fieldset class="mb-3"><legend class="form-label fw-semibold">Pay the advance with</legend>' + advMethods.map(function (a) {
          return '<div class="form-check"><input class="form-check-input" type="radio" name="method" id="am-' + a.method + '" value="' + a.method + '"' + (a.method === st.method ? ' checked' : '') + (a.available ? '' : ' disabled') + '><label class="form-check-label" for="am-' + a.method + '">' + esc(methodLabel(a.method)) + '</label>' + (a.available ? '' : ' <span class="small text-muted">' + esc(a.reason) + '</span>') + '</div>';
        }).join('') + '</fieldset>' +
          '<div class="border rounded p-2 bg-white small rich-content mb-2">' + pa.policy_text + '</div>' +
          '<div class="form-check"><input class="form-check-input" type="checkbox" id="accept-policy"' + (st.accepted ? ' checked' : '') + '><label class="form-check-label" for="accept-policy">I accept the partial advance terms above.</label></div>';
      }
      payRoot.innerHTML = html;
    }

    function renderSummary(q) {
      var tax = q.tax_type === 'igst' ? '<tr><td>IGST</td><td class="num">' + esc(money(q.igst_amount)) + '</td></tr>' :
        '<tr><td>CGST</td><td class="num">' + esc(money(q.cgst_amount)) + '</td></tr><tr><td>SGST</td><td class="num">' + esc(money(q.sgst_amount)) + '</td></tr>';
      var s = q.shipping;
      var items = q.items.map(function (it) {
        return '<tr><td>' + esc(it.name) + ' <span class="text-muted">× ' + it.quantity + '</span><div class="small text-muted">GST ' + esc(String(it.gst_percent).replace(/\.00$/, '')) + '% · taxable ' + esc(money(it.taxable_amount)) + '</div></td><td class="num">' + esc(money(it.line_total)) + '</td></tr>';
      }).join('');
      var pa = q.payment_options.partial_advance;
      var mode = st.plan === 'partial_advance' ? pa.modes.filter(function (m) { return m.balance_mode === st.mode; })[0] : null;
      sumRoot.innerHTML = '<table class="table table-sm summary-table mb-2"><tbody>' + items +
        '<tr><td>Subtotal</td><td class="num">' + esc(money(q.subtotal)) + '</td></tr>' +
        '<tr><td>Shipping <div class="small text-muted">' + esc(s.zone_name) + ' · ' + esc(label(s.rate_type)) + ' rate · ' + esc(s.estimated_delivery_days || '') + '</div></td><td class="num">' + esc(money(q.shipping_cost)) + '</td></tr>' +
        '<tr class="fw-bold fs-5"><td>Total</td><td class="num">' + esc(money(q.final_amount)) + '</td></tr>' +
        (mode ? '<tr class="text-success"><td>Pay now (advance)</td><td class="num">' + esc(money(mode.advance_amount)) + '</td></tr><tr><td>Balance ' + (mode.balance_mode === 'cod' ? 'on delivery' : 'before dispatch') + '</td><td class="num">' + esc(money(mode.balance_amount)) + '</td></tr>' : '') +
        '</tbody></table>' +
        '<details class="small"><summary>Tax and shipping details</summary><table class="table table-sm summary-table mt-2"><tbody>' +
        '<tr><td>Taxable value</td><td class="num">' + esc(money(q.taxable_amount)) + '</td></tr>' + tax +
        '<tr><td>Total GST</td><td class="num">' + esc(money(q.tax_amount)) + '</td></tr>' +
        '<tr><td>Actual weight</td><td class="num">' + esc(s.actual_weight_kg) + ' kg</td></tr>' +
        '<tr><td>Volumetric weight</td><td class="num">' + esc(s.volumetric_weight_kg) + ' kg</td></tr>' +
        '<tr><td>Chargeable weight</td><td class="num">' + esc(s.chargeable_weight_kg) + ' kg</td></tr>' +
        '<tr><td>Slab</td><td class="num">' + esc(s.slab_kg) + ' kg</td></tr>' +
        '<tr><td>Base rate</td><td class="num">' + esc(money(s.base_rate)) + '</td></tr>' +
        (s.extra_kg ? '<tr><td>Extra ' + esc(s.extra_kg) + ' kg</td><td class="num">' + esc(money(s.extra_kg_charge)) + '</td></tr>' : '') +
        (s.cod_fee !== '0.00' ? '<tr><td>COD handling fee</td><td class="num">' + esc(money(s.cod_fee)) + '</td></tr>' : '') +
        (s.minimum_applied ? '<tr><td>Minimum charge applied</td><td class="num">' + esc(money(s.minimum_charge)) + '</td></tr>' : '') +
        '<tr><td>GST on shipping (' + esc(String(s.gst_percent).replace(/\.00$/, '')) + '%)</td><td class="num">' + esc(money(s.tax_amount)) + '</td></tr>' +
        '</tbody></table><p class="text-muted mb-0">All prices include GST.' + (q.gst_charged ? '' : ' The seller does not charge GST on this order.') + '</p></details>';
    }

    function quote() {
      if (!st.addressId) { return; }
      errRoot.innerHTML = '';
      placeBtn.disabled = true;
      sumRoot.innerHTML = '<p class="text-muted small"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> Calculating…</p>';
      var body = { address_id: st.addressId, payment_plan: st.plan };
      if (st.method) { body.payment_method = st.method; }
      if (st.plan === 'partial_advance' && st.mode) { body.balance_mode = st.mode; }
      api.post('checkout/quote.php', body).then(function (r) {
        st.quote = r.data;
        renderPayment(r.data);
        // the rate type may change once a method/mode is picked: re-quote if needed
        var want = selectedRate();
        if (want !== r.data.rate_type) {
          var b2 = { address_id: st.addressId, payment_plan: st.plan, payment_method: st.method };
          if (st.plan === 'partial_advance') { b2.balance_mode = st.mode; }
          return api.post('checkout/quote.php', b2).then(function (r2) { st.quote = r2.data; renderSummary(r2.data); placeBtn.disabled = !st.method; });
        }
        renderSummary(r.data);
        placeBtn.disabled = !st.method;
      }, function (err) {
        payRoot.innerHTML = '';
        sumRoot.innerHTML = '';
        errRoot.innerHTML = '<div class="alert alert-danger mb-0">' + esc(errMsg(err)) + (err.code === 'CART_INVALID' || err.code === 'CART_EMPTY' ? ' <a href="' + esc(u('cart.php')) + '">Go to cart</a>' : '') + '</div>';
      });
    }

    payRoot.addEventListener('change', function (e) {
      if (e.target.name === 'plan') { st.plan = e.target.value; st.method = null; quote(); }
      else if (e.target.name === 'mode') { st.mode = e.target.value; st.method = null; quote(); }
      else if (e.target.name === 'method') { st.method = e.target.value; quote(); }
      else if (e.target.id === 'accept-policy') { st.accepted = e.target.checked; }
    });

    placeBtn.addEventListener('click', function () {
      if (st.placing || !st.addressId || !st.method) { return; }
      if (st.plan === 'partial_advance' && !st.accepted) { errRoot.innerHTML = '<div class="alert alert-warning mb-0">Please accept the partial advance terms.</div>'; $('#accept-policy').focus(); return; }
      var body = { address_id: st.addressId, payment_plan: st.plan, payment_method: st.method };
      if (st.plan === 'partial_advance') { body.balance_mode = st.mode; body.accept_advance_policy = true; }
      var notes = $('#order-notes').value.trim();
      if (notes) { body.notes = notes; }
      st.placing = true;
      busy(placeBtn, true, 'Placing order…');
      api.post('checkout/place-order.php', body, { idempotencyKey: st.key }).then(function (r) {
        setCartCount(0);
        window.location.href = u('user/order.php', { id: r.data.id, placed: 1 });
      }, function (err) {
        st.placing = false;
        busy(placeBtn, false);
        if (err.status !== 409 || err.code === 'IDEMPOTENCY_KEY_REUSED') { st.key = MF.newKey(); }
        errRoot.innerHTML = '<div class="alert alert-danger mb-0">' + esc(errMsg(err)) + '</div>';
        if (err.status === 422) { quote(); }
      });
    });

    api.get('user/addresses.php').then(function (r) {
      st.addresses = r.data.items;
      var def = st.addresses.filter(function (a) { return a.is_default; })[0] || st.addresses[0];
      st.addressId = def ? def.id : null;
      renderAddresses();
      if (st.addressId) { quote(); } else { sumRoot.innerHTML = '<p class="small text-muted">Add a delivery address to continue.</p>'; }
    }, function (err) { addrRoot.innerHTML = '<div class="alert alert-danger">' + esc(errMsg(err)) + '</div>'; });
  };

  // Orders list
  pages['user-orders'] = function () {
    var root = $('#orders-root');
    function load(page) {
      api.get('user/orders.php', { page: page }).then(function (r) {
        var d = r.data;
        if (!d.items.length) { root.innerHTML = '<p>You have not placed any orders yet. <a href="' + esc(u('products.php')) + '">Start shopping</a>.</p>'; return; }
        root.innerHTML = '<div class="list-group">' + d.items.map(function (o) {
          return '<a class="list-group-item list-group-item-action d-flex flex-wrap justify-content-between gap-2" href="' + esc(o.url) + '"><span><strong>' + esc(o.order_number) + '</strong><br><span class="small text-muted">' + esc(fmtDate(o.created_at)) + ' · ' + o.item_count + ' item(s)</span></span>' +
            '<span class="text-end">' + badge(o.order_status) + ' ' + badge(o.payment_status) + '<br><strong>' + esc(money(o.final_amount)) + '</strong></span></a>';
        }).join('') + '</div>' + (d.total_pages > 1 ? '<nav class="mt-3"><ul class="pagination">' + Array.from({ length: d.total_pages }, function (_, i) { return '<li class="page-item' + (i + 1 === d.page ? ' active' : '') + '"><button class="page-link" data-page="' + (i + 1) + '">' + (i + 1) + '</button></li>'; }).join('') + '</ul></nav>' : '');
      }, function (err) { root.innerHTML = '<div class="alert alert-danger">' + esc(errMsg(err)) + '</div>'; });
    }
    root.addEventListener('click', function (e) { var b = e.target.closest('[data-page]'); if (b) { load(parseInt(b.getAttribute('data-page'), 10)); } });
    load(1);
  };

  // Order detail: payments, proof upload, pay balance, cancel
  pages['user-order'] = function () {
    var root = $('#order-root');
    var id = parseInt(root.getAttribute('data-order-id'), 10);
    var params = new URLSearchParams(window.location.search);
    if (params.get('placed')) { toast('Thank you! Your order has been placed.'); }

    function paymentsTable(o) {
      return '<div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th>Part</th><th>Method</th><th class="num">Amount</th><th>Status</th><th>Date</th><th>Receipt</th></tr></thead><tbody>' +
        o.payments.map(function (p) {
          return '<tr' + (p.status === 'rejected' ? ' class="table-danger"' : '') + '><td>' + esc(label(p.purpose)) + '</td><td>' + esc(methodLabel(p.method)) + '</td><td class="num">' + esc(money(p.amount)) + '</td><td>' + badge(p.status) +
            (p.status === 'rejected' && p.reject_reason ? '<div class="small text-danger">' + esc(p.reject_reason) + '</div>' : '') + '</td><td class="small">' + esc(fmtDate(p.verified_at || p.proof_uploaded_at)) + '</td><td>' +
            (p.receipt_url ? '<a href="' + esc(p.receipt_url) + '">' + esc(p.receipt_number) + '</a>' : '') + (p.proof_url ? ' <a class="small" href="' + esc(p.proof_url) + '">proof</a>' : '') + '</td></tr>';
        }).join('') + '</tbody></table></div>';
    }

    function render(o) {
      var addr = o.shipping_address || {};
      var act = o.actionable_payment;
      var rejected = o.payments.filter(function (p) { return p.status === 'rejected'; })[0];
      var html = '';
      if (rejected) {
        html += '<div class="alert alert-danger" role="alert"><strong>Your ' + esc(rejected.purpose) + ' payment proof was rejected.</strong> ' + esc(rejected.reject_reason || '') + ' Please upload a correct proof below.</div>';
      }
      html += '<div class="card mb-3"><div class="card-body d-flex flex-wrap justify-content-between gap-2"><div><h2 class="h5 mb-1">' + esc(o.order_number) + '</h2><p class="small text-muted mb-0">Placed ' + esc(fmtDate(o.created_at, true)) + '</p></div>' +
        '<div class="text-end">' + badge(o.order_status) + ' ' + badge(o.payment_status) + '<p class="fs-5 fw-bold mb-0">' + esc(money(o.final_amount)) + '</p></div></div></div>';

      // pay now
      if (act) {
        html += '<section class="card mb-3 border-success" aria-labelledby="paynow-h"><div class="card-body"><h2 id="paynow-h" class="h5">To pay now: ' + esc(money(o.amount_due_now)) + ' <span class="small text-muted">(' + esc(act.purpose) + ')</span></h2>';
        if (o.payment_expires_at && o.order_status === 'pending') { html += '<p class="small text-danger">Pay before ' + esc(fmtDate(o.payment_expires_at, true)) + ' or the order is cancelled automatically.</p>'; }
        if (o.balance_due_by && act.purpose === 'balance') { html += '<p class="small">Balance due by ' + esc(fmtDate(o.balance_due_by)) + '. The order ships after the balance is paid.</p>'; }
        if (act.status === 'proof_uploaded') {
          html += '<p class="mb-2"><i class="bi bi-hourglass-split" aria-hidden="true"></i> Proof received – we are verifying it. You can replace it if you uploaded the wrong file.</p>';
        }
        if (o.needs_balance_method || act.purpose === 'balance') {
          html += '<form class="mb-3" data-pay-balance><fieldset><legend class="form-label">Pay the balance with</legend><div class="d-flex flex-wrap gap-2">' +
            ['wallet', 'upi', 'bank_transfer'].map(function (m) { return '<button type="submit" class="btn btn-outline-success" name="m" value="' + m + '"' + (act.method === m ? ' aria-pressed="true"' : '') + '>' + esc(methodLabel(m)) + '</button>'; }).join('') +
            '</div></fieldset></form>';
        }
        html += instructionsHtml(o.payment_instructions);
        if (act.method === 'upi' || act.method === 'bank_transfer') {
          html += '<form class="mt-3" data-proof novalidate><input type="hidden" name="purpose" value="' + esc(act.purpose) + '">' +
            '<div class="row g-2"><div class="col-md-6"><label class="form-label" for="proof-file">Payment screenshot / PDF (max 5 MB)</label><input class="form-control" type="file" id="proof-file" name="file" accept="image/jpeg,image/png,image/webp,application/pdf" required></div>' +
            '<div class="col-md-6"><label class="form-label" for="proof-ref">UTR / reference (optional)</label><input class="form-control" id="proof-ref" name="bank_reference" maxlength="150"></div></div>' +
            '<button class="btn btn-success mt-2" type="submit">' + (act.status === 'proof_uploaded' || act.status === 'rejected' ? 'Upload new proof' : 'Upload proof') + '</button></form>';
        }
        html += '</div></section>';
      }

      html += '<div class="row g-3"><div class="col-md-7">';
      html += '<section class="card mb-3"><div class="card-body"><h2 class="h6">Items</h2><table class="table table-sm"><tbody>' + o.items.map(function (it) {
        return '<tr><td>' + esc(it.name) + ' <span class="text-muted">× ' + it.quantity + '</span></td><td class="num">' + esc(money(it.total)) + '</td></tr>';
      }).join('') + '<tr><td>Shipping</td><td class="num">' + esc(money(o.shipping_cost)) + '</td></tr><tr class="fw-bold"><td>Total (incl. GST ' + esc(money(o.tax_amount)) + ')</td><td class="num">' + esc(money(o.final_amount)) + '</td></tr>' +
        (o.amount_refunded !== '0.00' ? '<tr class="text-success"><td>Refunded to wallet</td><td class="num">' + esc(money(o.amount_refunded)) + '</td></tr>' : '') +
        (o.rto_deduction_amount !== '0.00' ? '<tr><td>RTO charge retained</td><td class="num">' + esc(money(o.rto_deduction_amount)) + '</td></tr>' : '') +
        '</tbody></table></div></section>';
      html += '<section class="card mb-3"><div class="card-body"><h2 class="h6">Payments <span class="small text-muted">(' + (o.payment_plan === 'partial_advance' ? 'partial advance, balance ' + (o.balance_mode === 'cod' ? 'on delivery' : 'online') : 'full payment') + ')</span></h2>' + paymentsTable(o) + '</div></section>';
      html += '</div><div class="col-md-5">';
      var tl = o.timeline;
      html += '<section class="card mb-3"><div class="card-body"><h2 class="h6">Status</h2><ul class="timeline small mb-0">' +
        [['placed', 'Placed'], ['confirmed', 'Confirmed'], ['processing', 'Packed'], ['shipped', 'Shipped'], ['delivered', 'Delivered'], ['returned', 'Returned'], ['cancelled', 'Cancelled']].filter(function (s) { return tl[s[0]] || ['placed', 'confirmed', 'shipped', 'delivered'].indexOf(s[0]) >= 0 && ['cancelled', 'returned'].indexOf(o.order_status) < 0; }).map(function (s) {
          return '<li class="' + (tl[s[0]] ? '' : 'pending') + '">' + esc(s[1]) + (tl[s[0]] ? ' <span class="text-muted">' + esc(fmtDate(tl[s[0]], true)) + '</span>' : '') + '</li>';
        }).join('') + '</ul>' +
        (o.tracking_number ? '<p class="small mt-2 mb-0">Courier: ' + esc(o.courier_name || '') + '<br>Tracking: <strong>' + esc(o.tracking_number) + '</strong></p>' : '') +
        (o.cancel_reason ? '<p class="small mt-2 mb-0">Reason: ' + esc(o.cancel_reason) + '</p>' : '') + '</div></section>';
      html += '<section class="card mb-3"><div class="card-body"><h2 class="h6">Delivery address</h2><p class="small mb-0">' + esc(addr.name) + '<br>' + esc([addr.address_line1, addr.address_line2, addr.landmark].filter(Boolean).join(', ')) + '<br>' + esc(addr.city) + ', ' + esc(addr.state) + ' – ' + esc(addr.pincode) + '<br>' + esc(addr.phone) + (addr.gstin ? '<br>GSTIN ' + esc(addr.gstin) : '') + '</p></div></section>';
      if (o.invoice || o.credit_note) {
        html += '<section class="card mb-3"><div class="card-body"><h2 class="h6">Documents</h2><ul class="list-unstyled small mb-0">' +
          (o.invoice ? '<li><a href="' + esc(o.invoice.url) + '">' + esc(o.invoice.label) + ' ' + esc(o.invoice.number) + '</a></li>' : '') +
          (o.credit_note ? '<li><a href="' + esc(o.credit_note.url) + '">Credit Note ' + esc(o.credit_note.number) + '</a></li>' : '') + '</ul></div></section>';
      }
      if (o.can_cancel) {
        html += '<button type="button" class="btn btn-outline-danger w-100" data-cancel-order>Cancel order</button>';
      }
      html += '</div></div><p class="mt-3"><a href="' + esc(u('user/orders.php')) + '">&larr; All orders</a></p>';
      root.innerHTML = html;
      activateQrs(root);
      if (root.getAttribute('data-focus') === 'pay' && $('#paynow-h')) { $('#paynow-h').scrollIntoView(); }
    }

    function load() { api.get('user/order.php', { id: id }).then(function (r) { render(r.data); }, function (err) { root.innerHTML = '<div class="alert alert-danger">' + esc(errMsg(err)) + '</div>'; }); }

    root.addEventListener('submit', function (e) {
      var f = e.target;
      if (f.matches('[data-proof]')) {
        e.preventDefault();
        var file = $('[name=file]', f).files[0];
        if (!file) { fieldErrors(f, { file: 'Choose a file to upload.' }); return; }
        if (file.size > 5 * 1024 * 1024) { fieldErrors(f, { file: 'The file is larger than 5 MB.' }); return; }
        var fd = new FormData();
        fd.append('order_id', String(id));
        fd.append('purpose', $('[name=purpose]', f).value);
        var ref = $('[name=bank_reference]', f).value.trim();
        if (ref) { fd.append('bank_reference', ref); }
        fd.append('file', file);
        var btn = $('button[type=submit]', f); busy(btn, true, 'Uploading…');
        api.upload('checkout/payment-proof.php', fd, { idempotencyKey: MF.newKey() }).then(function (r) { toast(r.message); render(r.data); }, function (err) { busy(btn, false); fieldErrors(f, err.errors || {}); toast(errMsg(err), 'danger'); });
      } else if (f.matches('[data-pay-balance]')) {
        e.preventDefault();
        var m = e.submitter ? e.submitter.value : null;
        if (!m) { return; }
        if (m === 'wallet' && !window.confirm('Pay the balance from your wallet now?')) { return; }
        busy(e.submitter, true, '…');
        api.post('checkout/pay-balance.php', { order_id: id, method: m }, { idempotencyKey: MF.newKey() }).then(function (r) { toast(r.message); render(r.data); }, function (err) { toast(errMsg(err), 'danger'); load(); });
      }
    });
    root.addEventListener('click', function (e) {
      if (!e.target.closest('[data-cancel-order]')) { return; }
      var reason = window.prompt('Why are you cancelling? (optional)');
      if (reason === null) { return; }
      api.post('checkout/cancel.php', reason ? { order_id: id, reason: reason.slice(0, 1000) } : { order_id: id }, { idempotencyKey: MF.newKey() }).then(function (r) { toast(r.message); render(r.data); }, function (err) { toast(errMsg(err), 'danger'); });
    });
    load();
  };

  // Addresses
  pages['user-addresses'] = function () {
    var root = $('#addresses-root');
    function render(items) {
      root.innerHTML = '<button type="button" class="btn btn-success mb-3" data-new><i class="bi bi-plus" aria-hidden="true"></i> Add address</button><div id="addr-form"></div><div class="row g-3">' + items.map(function (a) {
        return '<div class="col-md-6"><div class="card h-100"><div class="card-body"><p class="mb-1"><strong>' + esc(a.name) + '</strong> ' + (a.is_default ? '<span class="badge text-bg-success">Default</span>' : '') + ' <span class="badge text-bg-light">' + esc(label(a.address_type)) + '</span></p>' +
          '<p class="small mb-2">' + esc([a.address_line1, a.address_line2, a.landmark, a.city, a.state, a.pincode].filter(Boolean).join(', ')) + '<br>' + esc(a.phone) + (a.gstin ? '<br>' + esc(a.company_name || '') + ' GSTIN ' + esc(a.gstin) : '') + '</p>' +
          '<div class="d-flex gap-2"><button class="btn btn-sm btn-outline-success" data-edit="' + a.id + '">Edit</button>' + (a.is_default ? '' : '<button class="btn btn-sm btn-outline-secondary" data-default="' + a.id + '">Make default</button>') + '<button class="btn btn-sm btn-outline-danger" data-delete="' + a.id + '">Delete</button></div></div></div></div>';
      }).join('') + '</div>';
      root._items = items;
    }
    function form(a) {
      var slot = $('#addr-form');
      slot.innerHTML = addressFormHtml(a || {}) + '<div class="mb-3"></div>';
      var f = $('form', slot);
      $('[data-cancel]', f).addEventListener('click', function () { slot.innerHTML = ''; });
      f.addEventListener('submit', function (e) {
        e.preventDefault();
        var btn = $('button[type=submit]', f); busy(btn, true, 'Saving…');
        var p = a && a.id ? api.patch('user/addresses.php?id=' + a.id, readAddressForm(f)) : api.post('user/addresses.php', readAddressForm(f));
        p.then(function (r) { toast(r.message); load(); }, function (err) { busy(btn, false); fieldErrors(f, err.errors); if (!err.errors || !Object.keys(err.errors).length) { toast(errMsg(err), 'danger'); } });
      });
      $('input', f).focus();
    }
    function find(id) { return (root._items || []).filter(function (a) { return a.id === id; })[0]; }
    root.addEventListener('click', function (e) {
      var t = e.target;
      if (t.closest('[data-new]')) { form({}); }
      else if (t.closest('[data-edit]')) { form(find(parseInt(t.closest('[data-edit]').getAttribute('data-edit'), 10))); }
      else if (t.closest('[data-default]')) { api.patch('user/addresses.php?id=' + t.closest('[data-default]').getAttribute('data-default'), { is_default: true }).then(load, function (err) { toast(errMsg(err), 'danger'); }); }
      else if (t.closest('[data-delete]')) {
        if (!window.confirm('Delete this address?')) { return; }
        api.del('user/addresses.php', { id: t.closest('[data-delete]').getAttribute('data-delete') }).then(function (r) { toast(r.message); render(r.data.items); }, function (err) { toast(errMsg(err), 'danger'); });
      }
    });
    function load() { api.get('user/addresses.php').then(function (r) { render(r.data.items); }, function (err) { root.innerHTML = '<div class="alert alert-danger">' + esc(errMsg(err)) + '</div>'; }); }
    load();
  };

  // Wallet
  pages['user-wallet'] = function () {
    var root = $('#wallet-root');
    var settings = null;
    function render(tx, reqs) {
      var s = settings || {};
      var html = '<div class="card mb-3 bg-success text-white"><div class="card-body d-flex justify-content-between align-items-center"><div><p class="mb-0 small">Wallet balance</p><p class="display-6 fw-bold mb-0">' + esc(money(tx.balance)) + '</p></div><i class="bi bi-wallet2 display-5" aria-hidden="true"></i></div></div>';
      html += '<div class="row g-3 mb-3">';
      if (s.upi_enabled || s.bank_enabled) {
        html += '<div class="col-md-6"><section class="card h-100"><div class="card-body"><h2 class="h6">Add money</h2><form data-topup novalidate>' +
          '<label class="form-label" for="tu-amount">Amount (₹' + esc(s.wallet_min_addition) + ' – ₹' + esc(s.wallet_max_addition) + ')</label><input class="form-control" id="tu-amount" name="amount" inputmode="decimal" required>' +
          '<button class="btn btn-outline-success btn-sm mt-2" type="button" data-topup-instr>Show payment details</button><div class="mt-2" data-topup-ins></div>' +
          '<label class="form-label mt-2" for="tu-file">Payment screenshot / PDF</label><input class="form-control" type="file" id="tu-file" name="file" accept="image/jpeg,image/png,image/webp,application/pdf" required>' +
          '<label class="form-label mt-2" for="tu-note">UTR / note (optional)</label><input class="form-control" id="tu-note" name="reference_note" maxlength="255">' +
          '<button class="btn btn-success mt-3" type="submit">Submit top-up</button></form></div></section></div>';
      }
      if (s.wallet_withdrawal_enabled) {
        html += '<div class="col-md-6"><section class="card h-100"><div class="card-body"><h2 class="h6">Withdraw to bank / UPI</h2><form data-withdraw novalidate>' +
          '<label class="form-label" for="wd-amount">Amount (min ₹' + esc(s.wallet_min_withdrawal) + ')</label><input class="form-control" id="wd-amount" name="amount" inputmode="decimal" required>' +
          '<fieldset class="mt-2"><legend class="form-label">Send to</legend><div class="form-check form-check-inline"><input class="form-check-input" type="radio" name="payout_method" id="wd-upi" value="upi" checked><label class="form-check-label" for="wd-upi">UPI</label></div>' +
          '<div class="form-check form-check-inline"><input class="form-check-input" type="radio" name="payout_method" id="wd-bank" value="bank_transfer"><label class="form-check-label" for="wd-bank">Bank account</label></div></fieldset>' +
          '<div data-wd-upi><label class="form-label" for="wd-upiid">UPI ID</label><input class="form-control" id="wd-upiid" name="upi_id" maxlength="320" placeholder="name@bank"></div>' +
          '<div data-wd-bank class="d-none"><label class="form-label" for="wd-an">Account holder name</label><input class="form-control" id="wd-an" name="bank_account_name" maxlength="150">' +
          '<label class="form-label mt-2" for="wd-acc">Account number</label><input class="form-control" id="wd-acc" name="bank_account_number" inputmode="numeric" maxlength="18">' +
          '<label class="form-label mt-2" for="wd-ifsc">IFSC</label><input class="form-control" id="wd-ifsc" name="bank_ifsc" maxlength="11"></div>' +
          '<p class="small text-muted mt-2 mb-0">The amount is held from your balance until we pay it out. Your bank/UPI details are stored encrypted.</p>' +
          '<button class="btn btn-success mt-2" type="submit">Request withdrawal</button></form></div></section></div>';
      }
      html += '</div>';
      html += '<section class="card mb-3"><div class="card-body"><h2 class="h6">Requests</h2>' + (reqs.items.length ? '<div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th>#</th><th>Type</th><th class="num">Amount</th><th>Status</th><th>Date</th><th></th></tr></thead><tbody>' + reqs.items.map(function (r) {
        return '<tr><td>WR-' + r.id + '</td><td>' + esc(r.request_type === 'topup' ? 'Top-up' : 'Withdrawal') + (r.payout_reference ? '<div class="small text-muted">UTR ' + esc(r.payout_reference) + '</div>' : '') + '</td><td class="num">' + esc(money(r.amount)) + '</td><td>' + badge(r.status) + (r.admin_notes ? '<div class="small text-danger">' + esc(r.admin_notes) + '</div>' : '') + '</td><td class="small">' + esc(fmtDate(r.created_at)) + '</td><td class="text-end">' +
          (r.receipt_number ? '<a class="small" href="' + esc(u('user/receipt.php', { wallet_request_id: r.id })) + '">' + esc(r.receipt_number) + '</a> ' : '') +
          (r.has_proof ? '<a class="small" href="' + esc(u('user/proof.php', { wallet_request_id: r.id })) + '">proof</a> ' : '') +
          (r.can_cancel ? '<button class="btn btn-sm btn-outline-danger" data-cancel-req="' + r.id + '">Cancel</button>' : '') + '</td></tr>';
      }).join('') + '</tbody></table></div>' : '<p class="small text-muted mb-0">No requests yet.</p>') + '</div></section>';
      html += '<section class="card"><div class="card-body"><h2 class="h6">Transactions</h2>' + (tx.items.length ? '<div class="table-responsive"><table class="table table-sm"><thead><tr><th>Date</th><th>Description</th><th class="num">Amount</th><th class="num">Balance</th></tr></thead><tbody>' + tx.items.map(function (t) {
        return '<tr><td class="small">' + esc(fmtDate(t.created_at, true)) + '</td><td>' + esc(t.description) + '</td><td class="num ' + (t.type === 'credit' ? 'text-success' : 'text-danger') + '">' + (t.type === 'credit' ? '+' : '−') + esc(money(t.amount)) + '</td><td class="num">' + esc(money(t.balance_after)) + '</td></tr>';
      }).join('') + '</tbody></table></div>' : '<p class="small text-muted mb-0">No transactions yet.</p>') + '</div></section>';
      root.innerHTML = html;
    }
    function load() {
      Promise.all([api.get('wallet/transactions.php', { page_size: 50 }), api.get('wallet/requests.php', { page_size: 50 }), settings ? Promise.resolve(null) : api.get('init/settings.php')]).then(function (rs) {
        if (rs[2]) { settings = rs[2].data; }
        render(rs[0].data, rs[1].data);
      }, function (err) { root.innerHTML = '<div class="alert alert-danger">' + esc(errMsg(err)) + '</div>'; });
    }
    root.addEventListener('change', function (e) {
      if (e.target.name === 'payout_method') {
        var bank = e.target.value === 'bank_transfer';
        $('[data-wd-bank]', root).classList.toggle('d-none', !bank);
        $('[data-wd-upi]', root).classList.toggle('d-none', bank);
      }
    });
    root.addEventListener('click', function (e) {
      if (e.target.closest('[data-topup-instr]')) {
        var f = $('[data-topup]', root);
        var amt = $('[name=amount]', f).value.trim();
        api.get('wallet/requests.php', { amount: amt, page_size: 1 }).then(function (r) {
          var box = $('[data-topup-ins]', root);
          box.innerHTML = (r.data.topup_instructions || []).map(instructionsHtml).join('<div class="my-2"></div>');
          activateQrs(box);
        }, function (err) { fieldErrors(f, err.errors && err.errors.amount ? { amount: err.errors.amount } : {}); toast(errMsg(err), 'danger'); });
      }
      var c = e.target.closest('[data-cancel-req]');
      if (c) {
        if (!window.confirm('Cancel this request?')) { return; }
        api.post('wallet/cancel-request.php', { request_id: parseInt(c.getAttribute('data-cancel-req'), 10) }, { idempotencyKey: MF.newKey() }).then(function (r) { toast(r.message); load(); }, function (err) { toast(errMsg(err), 'danger'); load(); });
      }
    });
    root.addEventListener('submit', function (e) {
      var f = e.target;
      e.preventDefault();
      var btn = $('button[type=submit]', f);
      if (f.matches('[data-topup]')) {
        var file = $('[name=file]', f).files[0];
        if (!file) { fieldErrors(f, { file: 'Upload the payment screenshot.' }); return; }
        var fd = new FormData();
        fd.append('amount', $('[name=amount]', f).value.trim());
        var note = $('[name=reference_note]', f).value.trim();
        if (note) { fd.append('reference_note', note); }
        fd.append('file', file);
        busy(btn, true, 'Submitting…');
        api.upload('wallet/requests.php', fd, { idempotencyKey: MF.newKey() }).then(function (r) { toast(r.message); load(); }, function (err) { busy(btn, false); fieldErrors(f, err.errors); toast(errMsg(err), 'danger'); });
      } else if (f.matches('[data-withdraw]')) {
        var d = formData(f);
        var body = { amount: d.amount, payout_method: d.payout_method };
        if (d.payout_method === 'upi') { body.upi_id = d.upi_id; } else { body.bank_account_name = d.bank_account_name; body.bank_account_number = d.bank_account_number; body.bank_ifsc = String(d.bank_ifsc || '').toUpperCase(); }
        busy(btn, true, 'Submitting…');
        api.post('wallet/withdrawals.php', body, { idempotencyKey: MF.newKey() }).then(function (r) { toast(r.message); load(); }, function (err) { busy(btn, false); fieldErrors(f, err.errors); toast(errMsg(err), 'danger'); });
      }
    });
    load();
  };

  // Profile + logout-all
  pages['user-profile'] = function () {
    var f = $('#profile-form');
    api.get('user/profile.php').then(function (r) {
      $('#pf-name').value = r.data.name || '';
      $('#pf-email').value = r.data.email || '';
      $('#pf-phone').value = r.data.phone || '';
      if (!r.data.profile_complete) { toast('Please add your name to complete your profile.', 'info'); }
    });
    f.addEventListener('submit', function (e) {
      e.preventDefault();
      var d = formData(f);
      var btn = $('button[type=submit]', f); busy(btn, true, 'Saving…');
      api.patch('user/profile.php', { name: d.name, email: d.email || null }).then(function (r) { busy(btn, false); fieldErrors(f, {}); toast(r.message); }, function (err) { busy(btn, false); fieldErrors(f, err.errors); if (!err.errors || !Object.keys(err.errors).length) { toast(errMsg(err), 'danger'); } });
    });
    $('[data-action="logout-all"]').addEventListener('click', function () {
      var slot = $('#reauth-slot');
      reauth(slot, 'To sign out of all devices, verify').then(function (grant) {
        return api.post('auth/logout-all.php', { reauth_challenge_id: grant }).then(function () { window.location.href = u('login.php'); });
      }).catch(function (err) { toast(errMsg(err), 'danger'); });
    });
  };

  // Change phone: reauth, then OTP on the new number
  pages['user-change-phone'] = function () {
    var root = $('#change-phone-root .card-body') || $('#change-phone-root');
    reauth(root, 'Step 1: verify your current number').then(function (grant) {
      var step2 = function () {
        otpWidget(root, { purpose: 'change_phone', title: 'Step 2: enter your new mobile number' }).then(function (res) {
          busy(res.button, true, 'Changing…');
          var body = res.firebase_id_token ? { reauth_challenge_id: grant, firebase_id_token: res.firebase_id_token } : { reauth_challenge_id: grant, challenge_id: res.challenge_id, new_phone: res.phone, otp: res.otp };
          api.post('user/change-phone.php', body).then(function (r) {
            root.innerHTML = '<div class="alert alert-success mb-0">' + esc(r.message) + ' New number: <strong>' + esc(r.data.user.phone) + '</strong>.</div>';
            cfg.user.phone = r.data.user.phone;
          }, function (err) {
            busy(res.button, false);
            if (err.code === 'REAUTH_REQUIRED') { toast(err.message, 'danger'); window.location.reload(); return; }
            if (err.code === 'INVALID_OTP') { fieldErrors(res.form, { otp: err.message }); return; }
            toast(errMsg(err), 'danger');
            step2();
          });
        });
      };
      step2();
    });
  };

  // Delete account
  pages['user-delete'] = function () {
    var root = $('#delete-account-root');
    if (!root) { return; }
    $('[data-action="start-delete"]', root).addEventListener('click', function () {
      reauth(root, 'To delete your account, verify').then(function (grant) {
        root.innerHTML = '<div class="alert alert-danger"><p class="mb-2"><strong>This cannot be undone.</strong></p><button class="btn btn-danger" type="button" data-confirm-delete>Delete my account</button> <a class="btn btn-link" href="' + esc(u('user/profile.php')) + '">Keep my account</a></div>';
        $('[data-confirm-delete]', root).addEventListener('click', function (e) {
          busy(e.target, true, 'Deleting…');
          api.post('user/delete-account.php', { reauth_challenge_id: grant }).then(function () { window.location.href = u('page.php', { slug: 'account-deletion' }); }, function (err) { busy(e.target, false); toast(errMsg(err), 'danger'); });
        });
      });
    });
  };

  var page = document.body.getAttribute('data-page');
  if (page && pages[page]) { pages[page](); }
  MF.util = { esc: esc, money: money, toast: toast, renderQr: renderQr };
})();
