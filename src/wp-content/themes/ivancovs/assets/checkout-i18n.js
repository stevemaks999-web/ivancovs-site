(function () {
  var T = window.IVS_I18N;
  if (!T) return;
  var exact = {
    'Additional order information': T.extra,
    'Add coupons': T.coupon,
    'Phone': T.phone,
    'Proceed to Checkout': T.proceed,
    'Estimated total': T.estimate,
    'Предполагаемый итог': T.estimate,
    'Paredzamā kopsumma': T.estimate,
    'Total': T.estimate
  };
  function fix(s) {
    var t = s.trim();
    if (!t) return s;
    if (Object.prototype.hasOwnProperty.call(exact, t)) return s.replace(t, exact[t]);
    var out = s.replace(/\(optional\)/g, '(' + T.optional + ')').replace(/^(\s*)\+ Add\b/, '$1+ ' + T.add);
    out = out.replace(/^Phone\b/, T.phone);
    out = out.replace(/^Total price for (\d+) .* items?: (.*)$/, T.total + ' $1: $2');
    return out;
  }
  function walk(n) {
    if (n.nodeType === 3) {
      var v = fix(n.nodeValue);
      if (v !== n.nodeValue) n.nodeValue = v;
      return;
    }
    if (n.nodeType !== 1 || /^(SCRIPT|STYLE|TEXTAREA|INPUT)$/.test(n.tagName)) return;
    for (var c = n.firstChild; c; c = c.nextSibling) walk(c);
  }
  function placeholders(root) {
    var els = (root.querySelectorAll ? root.querySelectorAll('label, [placeholder]') : []);
    for (var i = 0; i < els.length; i++) {
      var ph = els[i].getAttribute && els[i].getAttribute('placeholder');
      if (ph) { var f = fix(ph); if (f !== ph) els[i].setAttribute('placeholder', f); }
    }
  }
  var busy = false;
  function run() {
    if (busy) return;
    busy = true;
    walk(document.body);
    placeholders(document);
    busy = false;
  }
  run();
  new MutationObserver(run).observe(document.body, { childList: true, subtree: true, characterData: true });

  /* Ссылка на договор прямо под галочкой согласия (просьба банка Citadele, 27.11.2026). */
  function addTermsLink() {
    if (!T.termsUrl) return;
    var inputs = document.querySelectorAll('input[id$="ivancovs-terms"], input[id*="ivancovs-terms"]');
    for (var i = 0; i < inputs.length; i++) {
      var box = inputs[i].closest('.wc-block-components-checkbox') || inputs[i].parentNode;
      if (!box || !box.parentNode || box.parentNode.querySelector('.ivs-terms-near')) continue;
      var p = document.createElement('p');
      p.className = 'ivs-terms-near';
      var a = document.createElement('a');
      a.href = T.termsUrl; a.target = '_blank'; a.rel = 'noopener'; a.textContent = T.termsLink;
      p.appendChild(a);
      box.parentNode.insertBefore(p, box.nextSibling);
    }
  }
  addTermsLink();
  new MutationObserver(addTermsLink).observe(document.body, { childList: true, subtree: true });

  /* Кнопка «Заполнить реквизиты» рядом с полем «Фирма»: берёт рег. номер и подставляет название, адрес, PVN. */
  function setVal(input, value) {
    var setter = Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype, 'value').set;
    setter.call(input, value);
    input.dispatchEvent(new Event('input', { bubbles: true }));
    input.dispatchEvent(new Event('change', { bubbles: true }));
    input.dispatchEvent(new Event('blur', { bubbles: true }));
  }
  function near(company, suffix) {
    var form = company.closest('form') || document;
    var list = form.querySelectorAll('input[id$="' + suffix + '"]');
    for (var i = 0; i < list.length; i++) {
      if (/^billing/.test(list[i].id)) return list[i];
    }
    return list[0] || null;
  }
  function addLookup() {
    if (!T.lookupUrl) return;
    var inputs = document.querySelectorAll('input[id$="company"]');
    for (var i = 0; i < inputs.length; i++) {
      var company = inputs[i];
      var box = company.closest('.wc-block-components-text-input') || company.parentNode;
      if (!box || box.parentNode.querySelector('.ivs-lookup')) continue;
      var wrap = document.createElement('div');
      wrap.className = 'ivs-lookup';
      wrap.style.cssText = 'margin:6px 0 12px;flex:0 0 100%;width:100%';
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.textContent = T.lookupBtn;
      btn.style.cssText = 'padding:8px 14px;border:1px solid currentColor;border-radius:6px;background:transparent;color:inherit;cursor:pointer;font:inherit;font-size:14px';
      var msg = document.createElement('div');
      msg.setAttribute('role', 'status');
      msg.style.cssText = 'margin-top:6px;font-size:13px';
      var note = document.createElement('div');
      note.style.cssText = 'margin-bottom:8px;font-size:13px;opacity:.8';
      note.textContent = T.companyNote || '';
      wrap.appendChild(note);
      wrap.appendChild(btn);
      wrap.appendChild(msg);
      box.parentNode.insertBefore(wrap, box.nextSibling);
      btn.addEventListener('click', makeHandler(company, btn, msg));
    }
  }
  function makeHandler(company, btn, msg) {
    return function () {
      var regInput = near(company, 'reg-nr');
      var reg = regInput ? regInput.value.replace(/^\s*LV/i, '').replace(/\D+/g, '') : '';
      if (reg.length !== 11) {
        msg.textContent = T.lookupNeed;
        if (regInput) regInput.focus();
        return;
      }
      btn.disabled = true;
      var label = btn.textContent;
      btn.textContent = T.lookupBusy;
      msg.textContent = '';
      fetch(T.lookupUrl + (T.lookupUrl.indexOf('?') > -1 ? '&' : '?') + 'reg=' + reg, { credentials: 'omit' })
        .then(function (r) { return r.json(); })
        .then(function (d) {
          if (!d || !d.found) { msg.textContent = T.lookupNone; return; }
          setVal(company, d.name || '');
          var a = near(company, 'legal-address');
          if (a && d.address) setVal(a, d.address);
          var v = near(company, 'vat-nr');
          if (v && d.vat) setVal(v, d.vat);
          if (regInput) setVal(regInput, reg);
          msg.textContent = d.active === false ? T.lookupOff : T.lookupOk;
        })
        .catch(function () { msg.textContent = T.lookupErr; })
        .then(function () { btn.disabled = false; btn.textContent = label; });
    };
  }
  addLookup();
  new MutationObserver(addLookup).observe(document.body, { childList: true, subtree: true });

  /* Цены с PVN: под каждой ценой в корзине и оформлении и под итогом (залог в PVN не входит). */
  var M = T.money || { dec: ',', thou: ' ', sym: '€', pos: 'right_space' };
  function parseMoney(t) {
    var x = String(t || '').split(M.thou).join('').replace(M.dec, '.').replace(/[^0-9.\-]/g, '');
    var n = parseFloat(x);
    return isNaN(n) ? null : n;
  }
  function fmtMoney(n) {
    var parts = (Math.round(n * 100) / 100).toFixed(2).split('.');
    parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, M.thou);
    var v = parts[0] + M.dec + parts[1];
    switch (M.pos) {
      case 'left': return M.sym + v;
      case 'left_space': return M.sym + ' ' + v;
      case 'right': return v + M.sym;
      default: return v + ' ' + M.sym;
    }
  }
  function setLine(host, cls, text) {
    var el = host.nextElementSibling;
    if (!el || !el.classList.contains(cls)) {
      el = document.createElement('div');
      el.className = cls + ' ivs-vatrow';
      host.parentNode.insertBefore(el, host.nextSibling);
    }
    if (el.textContent !== text) el.textContent = text;
  }
  function addVat() {
    var prices = document.querySelectorAll('.wc-block-components-product-price');
    for (var i = 0; i < prices.length; i++) {
      var v = prices[i].querySelector('.wc-block-components-product-price__value');
      var n = v ? parseMoney(v.textContent) : null;
      if (n !== null) setLine(prices[i], 'ivs-vat-item', fmtMoney(n * 1.21) + ' ' + T.incLine);
    }
    var foot = document.querySelector('.wc-block-components-totals-footer-item');
    if (!foot) return;
    var val = foot.querySelector('.wc-block-components-totals-item__value');
    if (!val) return;
    var dep = 0;
    var fees = document.querySelectorAll('.wc-block-components-totals-fees .wc-block-components-totals-item__value');
    for (var f = 0; f < fees.length; f++) dep += parseMoney(fees[f].textContent) || 0;
    var total;
    if (val.dataset.ivsInc && val.textContent.trim() === val.dataset.ivsInc && val.dataset.ivsDep === String(dep)) {
      total = parseFloat(val.dataset.ivsRaw);
    } else {
      total = parseMoney(val.textContent);
      if (total === null) return;
      val.dataset.ivsRaw = String(total);
      val.dataset.ivsDep = String(dep);
      var base0 = Math.max(0, total - dep);
      var vat0 = Math.round(base0 * 21) / 100;
      val.dataset.ivsInc = fmtMoney(total + vat0);
      val.textContent = val.dataset.ivsInc;
    }
    var base = Math.max(0, total - dep);
    var vat = Math.round(base * 21) / 100;
    var host = foot;
    var box = host.nextElementSibling;
    if (!box || !box.classList.contains('ivs-vat-total')) {
      box = document.createElement('div');
      box.className = 'ivs-vat-total ivs-vatrow';
      host.parentNode.insertBefore(box, host.nextSibling);
    }
    var txt = (T.exLbl || 'Без PVN') + ': ' + fmtMoney(total) + ' · ' + T.vatLbl + ': ' + fmtMoney(vat);
    if (box.textContent !== txt) box.textContent = txt;
  }
  addVat();
  new MutationObserver(addVat).observe(document.body, { childList: true, subtree: true, characterData: true });

  /* Ссылка на оформление из корзины сохраняет язык страницы (?ivl=ru|en). */
  function fixLinks() {
    if (!T.lang || T.lang === 'lv') return;
    var as = document.querySelectorAll('a[href*="/pirkuma-veiksana/"]');
    for (var i = 0; i < as.length; i++) {
      var h = as[i].getAttribute('href');
      if (h.indexOf('ivl=') < 0 && h.indexOf('/order-received/') < 0) as[i].setAttribute('href', h + (h.indexOf('?') > -1 ? '&' : '?') + 'ivl=' + T.lang);
    }
  }
  fixLinks();
  new MutationObserver(fixLinks).observe(document.body, { childList: true, subtree: true });
})();
