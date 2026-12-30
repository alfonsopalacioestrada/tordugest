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
