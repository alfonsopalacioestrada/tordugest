(function () {
  var btn = document.getElementById('top3'), links = document.querySelectorAll('.bar nav a');
  if (!btn) return;
  btn.hidden = false;
  btn.addEventListener('click', function () {
    var on = btn.getAttribute('aria-pressed') !== 'true', y = btn.parentNode;
    btn.setAttribute('aria-pressed', on);
    document.body.classList.toggle('only3', on);
    if (y.getBoundingClientRect().top <= 1) document.getElementById('visitar').scrollIntoView();
  });
  var mark = function () {
    var cur = null;
    links.forEach(function (a) { if (document.querySelector(a.hash).getBoundingClientRect().top < 140) cur = a; });
    links.forEach(function (a) { a === cur ? a.setAttribute('aria-current', 'true') : a.removeAttribute('aria-current'); });
  };
  addEventListener('scroll', mark, { passive: true });
  mark();
})();
// Tordumapa: al tocar un sitio se abre su ficha. Sin este código, cada sitio lleva a su apartado de la guía.
(function () {
  var mapa = document.getElementById('mapa'), open = null, from = null;
  if (!mapa) return;
  var close = function (back) {
    if (!open) return;
    open.hidden = true; from.classList.remove('on');
    if (back) from.focus({ preventScroll: true });
    open = from = null;
  };
  mapa.addEventListener('click', function (e) {
    var pin = e.target.closest('a.pin'), b = e.target.closest('.leyenda button');
    if (pin) {
      e.preventDefault();
      var same = pin === from;
      close();
      if (same) return;
      from = pin; open = document.getElementById('ficha-' + pin.hash.slice(1));
      pin.classList.add('on'); open.hidden = false; open.focus({ preventScroll: true });
    } else if (b) {
      var on = b.getAttribute('aria-pressed') !== 'true';
      close();
      mapa.querySelectorAll('.leyenda button').forEach(function (x) { x.setAttribute('aria-pressed', x === b && on); mapa.classList.toggle('f-' + x.dataset.c, x === b && on); });
    } else if (e.target.closest('.cerrar')) close(true);
    else if (e.target.closest('.ficha .go a[href^="#"]')) { document.body.classList.remove('only3'); var t = document.getElementById('top3'); if (t) t.setAttribute('aria-pressed', 'false'); close(); }
  });
  document.addEventListener('click', function (e) { if (open && !e.target.closest('.ficha, a.pin')) close(); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(true); });
})();
