(function () {
  var aviso = document.getElementById('tordu-cookies');
  function mapa(c) {
    var f = document.createElement('iframe');
    f.src = c.dataset.mapa; f.title = 'Mapa de La Quintana del Tordu, en Oles'; f.allowFullscreen = true;
    c.replaceWith(f);
  }
  function mapas() { document.querySelectorAll('.tordu-mapa').forEach(mapa); }
  document.querySelectorAll('.tordu-mapa button').forEach(function (b) { b.addEventListener('click', function () { mapa(b.parentNode); }); });
  if (/(^|; )tordu_cookies=si/.test(document.cookie)) mapas();
  if (!aviso) return;
  aviso.addEventListener('click', function (e) {
    var v = e.target.getAttribute('data-cookies');
    if (!v) return;
    document.cookie = 'tordu_cookies=' + v + ';path=/;max-age=31536000;SameSite=Lax' + (location.protocol === 'https:' ? ';Secure' : '');
    aviso.hidden = true;
    if (v === 'si') mapas(); else if (document.querySelector('iframe[src*="google."]')) location.reload();
  });
  document.querySelectorAll('#tordu-cambiar,.tordu-cambiar').forEach(function (b) {
    b.addEventListener('click', function () { aviso.hidden = false; aviso.scrollIntoView(); aviso.querySelector('button').focus(); });
  });
})();
