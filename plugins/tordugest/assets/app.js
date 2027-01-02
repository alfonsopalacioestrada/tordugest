// En pantallas táctiles el campo de fecha del sistema se dibuja distinto en cada móvil y en iPhone se
// desborda y sale vacío. Se muestra un campo propio y el del sistema queda encima, transparente,
// para que al tocar se abra el selector de siempre.
const dates = [];
const touch = window.matchMedia('(pointer: coarse)').matches;
const en = /^en/.test(document.documentElement.lang);
const nice = v => new Date(v + 'T12:00:00').toLocaleDateString(en ? 'en-GB' : 'es-ES', { weekday: 'short', day: 'numeric', month: 'short' }).replace(/[.,]/g, '');
const refreshDates = () => dates.forEach(f => f());
document.querySelectorAll('input[type=date]').forEach(x => {
  if (touch) {
    const box = document.createElement('span'), txt = document.createElement('span');
    box.className = 'date';
    txt.setAttribute('aria-hidden', 'true');
    x.before(box);
    box.append(txt, x);
    dates.push(() => { txt.textContent = x.value ? nice(x.value) : en ? 'Choose a day' : 'Elegir día'; box.classList.toggle('empty', !x.value); });
  }
  x.addEventListener('change', () => {
    const out = x.name === 'in' && x.form.elements.out;
    if (out && x.value) {
      const d = new Date(x.value + 'T12:00:00Z');
      d.setUTCDate(d.getUTCDate() + 1);
      out.min = d.toISOString().slice(0, 10);
      if (out.value && out.value <= x.value) out.value = '';
    }
    refreshDates();
  });
  x.addEventListener('input', refreshDates);
});
refreshDates();
window.addEventListener('pageshow', refreshDates);

// Elegir entrada y salida tocando el calendario. Sin JavaScript se usan los campos de fecha.
const cal = document.querySelector('.months'), form = document.getElementById('precio');
if (cal && form) {
  const days = [...cal.querySelectorAll('button')], hint = document.getElementById('pista');
  let a = cal.dataset.in, b = cal.dataset.out;
  const paint = () => { refreshDates(); days.forEach(x => {
    const d = x.dataset.d, end = d === a || d === b;
    x.classList.toggle('end', end);
    x.classList.toggle('range', !!(a && b) && d > a && d < b);
    x.setAttribute('aria-pressed', end);
  }); };
  cal.addEventListener('click', ev => {
    const x = ev.target.closest('button');
    if (!x) return;
    const d = x.dataset.d;
    const blocked = a && days.some(y => y.classList.contains('busy') && y.dataset.d >= a && y.dataset.d < d);
    if (a && !b && d > a && !blocked) {
      b = d; form.in.value = a; form.out.value = b; paint();
      hint.textContent = en ? 'Working out the price…' : 'Calculando el precio…';
      form.requestSubmit();
      return;
    }
    if (x.classList.contains('busy')) { hint.textContent = en ? 'That night is already taken. Choose another arrival day.' : 'Esa noche ya está ocupada. Elige otra entrada.'; return; }
    a = d; b = ''; form.in.value = a; form.out.value = ''; paint();
    hint.textContent = blocked ? (en ? 'Some nights in between are taken. We have set this date as your new arrival; now choose your departure.' : 'Hay noches ocupadas en medio. Hemos puesto esta fecha como nueva entrada; elige la salida.') : (en ? 'Now tap your departure day.' : 'Ahora toca el día de salida.');
  });
  paint();
}
