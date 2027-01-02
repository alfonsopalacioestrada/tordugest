(function () {
  var en = /^en/.test(document.documentElement.lang);
  var aviso = document.getElementById('tordu-cookies');
  // El botón de WhatsApp aparece al bajar, para no tapar el principio de la página.
  var wa = document.getElementById('tordu-wa');
  function verWa() { wa.style.display = scrollY > 300 ? '' : 'none'; }
  if (wa) { verWa(); addEventListener('scroll', verWa, { passive: true }); }
  function mapa(c) {
    var f = document.createElement('iframe');
    f.src = c.dataset.mapa; f.title = en ? 'Map of La Quintana del Tordu, in Oles' : 'Mapa de La Quintana del Tordu, en Oles'; f.allowFullscreen = true;
    c.replaceWith(f);
  }
  function mapas() { document.querySelectorAll('.tordu-mapa').forEach(mapa); }
  document.querySelectorAll('.tordu-mapa button').forEach(function (b) { b.addEventListener('click', function () { mapa(b.parentNode); }); });
  if (/(^|; )tordu_cookies=si/.test(document.cookie)) mapas();
  // El formulario de Contacto responde en el idioma de WordPress.
  var nf = en && document.querySelector('.nf-form-cont');
  if (nf) new MutationObserver(function () {
    var r = nf.parentNode.querySelector('.nf-response-msg'), t = 'Thank you. We have received your message and will get back to you soon.';
    if (r && r.textContent.trim() && r.textContent !== t) r.textContent = t;
  }).observe(nf.parentNode, { childList: true, subtree: true });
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
