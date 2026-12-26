/* ManasFresh admin helpers (no inline handlers: CSP). */
(function () {
  'use strict';
  // Confirm before submitting dangerous forms: <button data-confirm="...">
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-confirm]');
    if (b && !window.confirm(b.getAttribute('data-confirm'))) { e.preventDefault(); }
  });
  // Auto-submit selects
  Array.prototype.forEach.call(document.querySelectorAll('select[data-autosubmit]'), function (s) {
    s.addEventListener('change', function () { s.form.submit(); });
  });
  // Partial advance live calculator (mirrors section 11.3 in integer paise)
  var calc = document.getElementById('pa-calc');
  if (calc) {
    var out = document.getElementById('pa-calc-out');
    var form = calc.closest('form') || document;
    function toPaise(v) {
      var m = String(v || '').trim().match(/^(\d{1,10})(?:\.(\d{1,2}))?$/);
      if (!m) { return null; }
      return parseInt(m[1], 10) * 100 + parseInt(((m[2] || '') + '00').slice(0, 2), 10);
    }
    function fmt(p) { return '₹' + (p / 100).toFixed(2); }
    function run() {
      var total = toPaise(calc.value);
      var type = (form.querySelector('[name=partial_advance_type]') || {}).value;
      var value = (form.querySelector('[name=partial_advance_value]') || {}).value;
      var min = toPaise((form.querySelector('[name=partial_advance_min_amount]') || {}).value) || 0;
      var minOrder = toPaise((form.querySelector('[name=partial_advance_min_order_value]') || {}).value) || 0;
      if (total === null) { out.textContent = 'Enter an order amount.'; return; }
      if (total < minOrder) { out.textContent = 'Not available: order is below the minimum order value ' + fmt(minOrder) + '.'; return; }
      var adv = type === 'fixed' ? (toPaise(value) || 0) : Math.ceil(total * (parseInt(value, 10) || 0) / 10000) * 100;
      adv = Math.max(adv, min);
      if (adv >= total) { out.textContent = 'Not available: advance ' + fmt(adv) + ' is not less than the order total.'; return; }
      out.textContent = 'Advance ' + fmt(adv) + ' now, balance ' + fmt(total - adv) + ' later.';
    }
    ['input', 'change'].forEach(function (ev) { (calc.closest('form') || document).addEventListener(ev, run); });
    run();
  }
})();
