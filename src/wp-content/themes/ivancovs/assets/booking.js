(function () {
  var form = document.querySelector('form.ivs-book');
  if (!form) return;
  var cfg;
  try { cfg = JSON.parse(form.getAttribute('data-ivs')); } catch (e) { return; }
  var T = cfg.t;
  var calEl = form.querySelector('.ivs-cal');
  var hint = form.querySelector('.ivs-hint');
  var times = form.querySelector('.ivs-times');
  var sum = form.querySelector('.ivs-sum');
  var btn = form.querySelector('button[type=submit]');
  var inFrom = form.querySelector('[name=ivs_from]');
  var inTo = form.querySelector('[name=ivs_to]');
  var qtySel = form.querySelector('[name=quantity]');
  var free = {};
  var comps = cfg.comps || [];
  var kit = comps.length > 0;
  var cfree = {};
  var endfree = {}, cend = {}, ret = [];
  var kitInputs = form.querySelectorAll('.ivs-kit input');
  var max = 1;
  var from = '', to = '';
  var today = cfg.today;
  var view = today.slice(0, 7); // YYYY-MM

  function dayWord(n) {
    if (T.days !== 'суток') return T.days;
    var a = n % 100, b = n % 10;
    return (a > 10 && a < 15) ? 'суток' : b === 1 ? 'сутки' : (b > 1 && b < 5) ? 'суток' : 'суток';
  }
  function pad(n) { return (n < 10 ? '0' : '') + n; }
  function ymd(y, m, d) { return y + '-' + pad(m) + '-' + pad(d); }
  function utc(s) { var p = s.split('-'); return Date.UTC(+p[0], +p[1] - 1, +p[2]); }
  function addDays(s, n) { var d = new Date(utc(s) + n * 86400000); return ymd(d.getUTCFullYear(), d.getUTCMonth() + 1, d.getUTCDate()); }
  function dow(s) { return (new Date(utc(s)).getUTCDay() + 6) % 7; } // 0 = Monday
  var special = { open: [], closed: [] };
  // Выходные обычные дни; закрыты только даты, отмеченные Дмитрием (праздники).
  function weekend(s) { return special.closed.indexOf(s) >= 0; }
  // Сутки календарные: день выдачи считается; день возврата нет, если вернуть до 12:00, и да, если позже; в один день: одни сутки.
  function isLate() { return !!tTo && tTo.value > '12:00'; }
  function days(a, b) {
    var n = Math.round((utc(b) - utc(a)) / 86400000);
    if (n > 0 && isLate()) n++;
    return Math.max(1, n);
  }
  function endOn(s) { return Object.prototype.hasOwnProperty.call(endfree, s) ? endfree[s] : max; }
  function freeOn(s) { return Object.prototype.hasOwnProperty.call(free, s) ? free[s] : max; }
  var last = addDays(today, cfg.horizon);

  // Цена: первые сутки и каждые следующие (как на сервере), без недель и месяцев.
  function price(n) {
    var next = cfg.next > 0 ? cfg.next : cfg.day;
    return n < 1 ? 0 : Math.round((cfg.day + (n - 1) * next) * 100) / 100;
  }
  function money(v) { return (Math.round(v * 100) / 100).toFixed(2).replace('.', ',') + ' ' + cfg.cur; }

  function want() { return kit ? 1 : Math.max(1, +qtySel.value || 1); }
  // Выбранное число приборов внутри комплекта: [{c: прибор, n: сколько}].
  function sel() {
    var out = [];
    for (var i = 0; i < comps.length; i++) {
      var c = comps[i], n = c.def;
      if (!c.fixed) {
        var inp = form.querySelector('[name="ivs_kit[' + c.id + ']"]');
        n = Math.max(1, Math.min(Math.floor(+inp.value) || 1, c.max));
      }
      out.push({ c: c, n: n });
    }
    return out;
  }
  function compFree(c, s) {
    var m = cfree[c.id];
    return m && Object.prototype.hasOwnProperty.call(m, s) ? m[s] : c.total;
  }
  // Доступен ли день: для обычного прибора свободно не меньше выбранного числа, для комплекта хватает каждого прибора.
  function compEnd(c, s) {
    var m = cend[c.id];
    return m && Object.prototype.hasOwnProperty.call(m, s) ? m[s] : c.total;
  }
  // Можно ли вернуть прибор утром этого дня (до 12:00).
  function endOk(s) {
    if (!kit) return endOn(s) >= want();
    var l = sel();
    for (var i = 0; i < l.length; i++) if (compEnd(l[i].c, s) < l[i].n) return false;
    return true;
  }
  // Период a..s: дни от выдачи до дня перед возвратом заняты целиком, в день возврата прибор нужен до 12:00.
  function canEnd(a, s) {
    if (s < a || weekend(s) || s > last || !endOk(s)) return false;
    var stop = s === a ? s : addDays(s, -1);
    for (var c = a; c <= stop; c = addDays(c, 1)) if (!availOk(c)) return false;
    return true;
  }
  function availOk(s) {
    if (!kit) return freeOn(s) >= want();
    var l = sel();
    for (var i = 0; i < l.length; i++) if (compFree(l[i].c, s) < l[i].n) return false;
    return true;
  }
  function ratio() {
    if (!kit) return 1;
    var a = 0, b = 0, l = sel();
    for (var i = 0; i < l.length; i++) { var p = l[i].c.price > 0 ? l[i].c.price : 1; a += p * l[i].n; b += p * l[i].c.def; }
    return b > 0 ? Math.min(1, a / b) : 1;
  }
  function pickable(s) {
    if (s <= today || s > last || weekend(s)) return false;
    if (from && !to && s >= from && canEnd(from, s)) return true;
    return availOk(s);
  }

  function render() {
    var y = +view.slice(0, 4), m = +view.slice(5, 7);
    var first = ymd(y, m, 1);
    var count = new Date(Date.UTC(y, m, 0)).getUTCDate();
    var h = '<div class="ivs-cal-head"><button type="button" data-nav="-1" aria-label="‹">‹</button><b>' +
      cfg.months[m - 1] + ' ' + y + '</b><button type="button" data-nav="1" aria-label="›">›</button></div><div class="ivs-grid">';
    for (var i = 0; i < 7; i++) h += '<span class="wd">' + T.wd[i] + '</span>';
    for (i = 0; i < dow(first); i++) h += '<span></span>';
    for (var d = 1; d <= count; d++) {
      var s = ymd(y, m, d), cls = 'd';
      var ok = pickable(s);
      var past = s <= today || s > last;
      if (past) cls += ' off';
      else if (!availOk(s) && !(from && !to && canEnd(from, s))) cls += ' busy';
      if (from && s === from) cls += ' sel start';
      else if (to && s === to) cls += ' sel end';
      else if (from && to && s > from && s < to) cls += ' mid';
      h += '<button type="button" class="' + cls + '" data-d="' + s + '"' + (ok ? '' : ' disabled') + '>' + d + '</button>';
    }
    h += '</div><div class="ivs-legend"><span class="free">■</span> ' + (cfg.lang === 'ru' ? 'свободно' : cfg.lang === 'en' ? 'free' : 'brīvs') + ' <span class="busy">■</span> ' + (cfg.lang === 'ru' ? 'занято' : cfg.lang === 'en' ? 'taken' : 'aizņemts') + '</div>';
    calEl.innerHTML = h;
  }

  function rangeOk(a, b) {
    return canEnd(a, b);
  }

  var tFrom = form.querySelector('[name=ivs_t_from]');
  var tTo = form.querySelector('[name=ivs_t_to]');
  // В день, когда прибор возвращают утром, выдача с 13:00; при выдаче и возврате в один день возврат позже выдачи.
  function syncTimes() {
    var late = from && ret.indexOf(from) >= 0, i, o;
    for (i = 0; i < tFrom.options.length; i++) {
      o = tFrom.options[i];
      o.disabled = o.hidden = late && o.value < '13:00';
    }
    if (tFrom.options[tFrom.selectedIndex].disabled) tFrom.value = '13:00';
    var same = from && to && from === to;
    // Возврат после 12:00 занимает и день возврата: если он занят, остаются только утренние часы.
    var lateBlocked = !!(from && to && from !== to && !availOk(to));
    for (i = 0; i < tTo.options.length; i++) {
      o = tTo.options[i];
      o.disabled = o.hidden = (!!same && o.value <= tFrom.value) || (lateBlocked && o.value > '12:00');
    }
    if (tTo.options[tTo.selectedIndex].disabled) {
      for (i = 0; i < tTo.options.length; i++) if (!tTo.options[i].disabled) { tTo.selectedIndex = i; break; }
    }
  }
  tFrom.addEventListener('change', function () { syncTimes(); if (from && to) renderSum(days(from, to)); });
  tTo.addEventListener('change', function () { if (from && to) renderSum(days(from, to)); });

  function update() {
    var ready = from && to;
    times.hidden = !ready;
    sum.hidden = !ready;
    btn.disabled = !ready;
    inFrom.value = from;
    inTo.value = to;
    if (!from) { hint.textContent = T.pick; return; }
    if (!to) { hint.textContent = T.ret; return; }
    hint.textContent = '';
    var n = days(from, to);
    renderSum(n);
    syncTimes();
  }

  function renderSum(n) {
    var q = kit ? 1 : (+qtySel.value || 1);
    var r = ratio();
    var rent = Math.round(price(n) * r * 100) / 100 * q;
    var dep = cfg.deposit * r * q;
    var vat = Math.round(rent * 21) / 100;
    var h = '<div class="row"><span>' + T.rent + ': ' + n + ' ' + dayWord(n) + '</span><span></span></div>' +
      '<div class="row"><span>' + T.ex + '</span><span>' + money(rent) + '</span></div>' +
      '<div class="row"><span>' + T.vatl + '</span><span>' + money(vat) + '</span></div>' +
      '<div class="row tot"><span>' + T.inc + '</span><span>' + money(Math.round((rent + vat) * 100) / 100) + '</span></div>';
    if (dep > 0) h += '<div class="row"><span>' + T.dep + '</span><span>' + money(dep) + '</span></div>';
    if (n > 0 && isLate()) h += '<div class="vatnote">' + T.late + '</div>';
    sum.innerHTML = h;
  }

  calEl.addEventListener('click', function (e) {
    var nav = e.target.closest('[data-nav]');
    if (nav) {
      var y = +view.slice(0, 4), m = +view.slice(5, 7) + (+nav.getAttribute('data-nav'));
      if (m < 1) { m = 12; y--; } else if (m > 12) { m = 1; y++; }
      var v = y + '-' + pad(m);
      if (v < today.slice(0, 7) || v > last.slice(0, 7)) return;
      view = v; render(); return;
    }
    var b = e.target.closest('[data-d]');
    if (!b || b.disabled) return;
    var s = b.getAttribute('data-d');
    if (!from || to || s < from) { from = s; to = ''; }
    else {
      // Внутри периода не должно быть полностью занятых дней.
      if (!canEnd(from, s)) { hint.textContent = T.busy; from = s; to = ''; if (!pickable(s)) from = ''; }
      else to = s;
    }
    render(); update();
  });

  (function () {
    var o = '';
    for (var q = 1; q <= Math.max(1, cfg.max || 1); q++) o += '<option value="' + q + '">' + q + '</option>';
    qtySel.innerHTML = o;
  })();
  function onQty() {
    // Календарь пересчитывается под выбранное число штук: занятым считается день, где свободно меньше.
    if (from && to && !rangeOk(from, to)) { from = ''; to = ''; hint.textContent = T.busy; }
    else if (from && !to && !availOk(from)) { from = ''; }
    render(); update();
  }
  qtySel.addEventListener('change', onQty);
  for (var ki = 0; ki < kitInputs.length; ki++) kitInputs[ki].addEventListener('input', onQty);
  for (var kj = 0; kj < kitInputs.length; kj++) kitInputs[kj].addEventListener('change', function () {
    var mx = +this.max || 1, v = Math.floor(+this.value) || 1;
    this.value = Math.max(1, Math.min(v, mx));
    onQty();
  });

  render(); update();
  fetch(cfg.rest, { cache: 'no-store' }).then(function (r) { return r.json(); }).then(function (j) {
    free = j.free || {}; cfree = j.cfree || {}; endfree = j.endfree || {}; cend = j.cend || {}; ret = j.ret || []; max = j.max || 1; if (j.days) special = { open: j.days.open || [], closed: j.days.closed || [] }; render(); update();
  }).catch(function () {});
})();
