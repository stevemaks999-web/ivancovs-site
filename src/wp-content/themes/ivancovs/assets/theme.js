(function () {
  var r = document.documentElement;
  var b = document.getElementById('theme');
  function set(m) {
    r.setAttribute('data-theme', m);
    if (b) b.textContent = m === 'dark' ? '☀️' : '🌙';
    try { localStorage.setItem('ivt', m); } catch (e) {}
  }
  if (b) {
    set(r.getAttribute('data-theme') || 'light');
    b.addEventListener('click', function () { set(r.getAttribute('data-theme') === 'dark' ? 'light' : 'dark'); });
  }
  var bg = document.getElementById('burger');
  if (bg) bg.addEventListener('click', function () { document.body.classList.toggle('menu-open'); });

  /* Окно корзины: иконка в шапке, автооткрытие после «Забронировать» (?ivs_cart=open). */
  var dr = document.getElementById('ivs-drawer');
  var cb = document.getElementById('ivs-cart-btn');
  function drawer(open) {
    if (!dr) return;
    dr.hidden = !open;
    document.body.classList.toggle('drawer-open', open);
  }
  if (dr) {
    if (cb) cb.addEventListener('click', function (e) { e.preventDefault(); drawer(true); });
    dr.addEventListener('click', function (e) { if (e.target.closest('[data-close]')) drawer(false); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') drawer(false); });
    if (/[?&]ivs_cart=open\b/.test(location.search)) {
      drawer(true);
      try { history.replaceState(null, '', location.href.replace(/([?&])ivs_cart=open&?/, '$1').replace(/[?&]$/, '')); } catch (e) {}
    }
  }
  /* Стики-панель на телефоне: «Забронировать» отправляет форму, если даты выбраны, иначе плавно прокручивает к календарю. */
  var sb = document.querySelector('.stick .btn[href="#booking"]');
  if (sb) {
    sb.addEventListener('click', function (e) {
      e.preventDefault();
      var form = document.querySelector('form.ivs-book');
      var sub = form ? form.querySelector('button[type="submit"]') : null;
      if (form && sub && !sub.disabled) {
        form.requestSubmit ? form.requestSubmit(sub) : sub.click();
        return;
      }
      var target = document.getElementById('booking');
      if (target) target.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
  }
})();
