// Formularios de avisos y contacto: envían a /api/ y muestran el resultado.
(function () {
  var BASE = (location.pathname.match(/^\/plesk-site-preview\/[^/]+\/https?\/[^/]+/) || [''])[0];
  function tel(v) { return (v || '').replace(/[^\d+]/g, ''); }
  document.querySelectorAll('form[data-api]').forEach(function (form) {
    form.addEventListener('submit', async function (ev) {
      ev.preventDefault();
      var msg = form.querySelector('.form-msg');
      var datos = Object.fromEntries(new FormData(form).entries());
      msg.className = 'form-msg';
      if (!datos.nombre || tel(datos.telefono).length < 9) { msg.textContent = 'Pon tu nombre y un teléfono válido.'; msg.classList.add('error'); return; }
      if (!form.querySelector('[name=rgpd]').checked) { msg.textContent = 'Tienes que aceptar la política de privacidad.'; msg.classList.add('error'); return; }
      datos.pagina = location.pathname;
      var btn = form.querySelector('button'); btn.disabled = true;
      try {
        var r = await fetch(BASE + '/api/' + form.dataset.api + '.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(datos) });
        var j = await r.json();
        if (!r.ok || !j.ok) throw new Error(j.error || 'error');
        msg.textContent = form.dataset.api === 'aviso' ? '¡Hecho! Te avisaremos en cuanto entre algo que encaje.' : '¡Recibido! Te contestamos enseguida.';
        msg.classList.add('ok'); form.reset();
      } catch (e) {
        msg.textContent = 'No se ha podido enviar. Inténtalo otra vez en un momento.'; msg.classList.add('error');
      } finally { btn.disabled = false; }
    });
  });
})();

// En qué se apoya la valoración: siempre se dice cuántas viviendas comparables hay de verdad.
window.testigosHtml = function (j) {
  var e = function (t) { var x = document.createElement('span'); x.textContent = t == null ? '' : String(t); return x.innerHTML; }, n = function (v) { return String(Math.round(v)).replace(/\B(?=(\d{3})+(?!\d))/g, '.') + ' €'; };
  var t = j.testigos || [], s = j.metodo === 'testigos' ? '<p>Precio medio de mercado <b>avalado por ' + j.n + ' viviendas de tu zona</b> con características parecidas.</p>'
    : '<p>Precio medio de mercado de ' + e(j.zona) + ', ajustado a tu vivienda.' + (t.length ? ' Hemos encontrado además <b>' + t.length + (t.length === 1 ? ' vivienda comparable' : ' viviendas comparables') + '</b>.' : '') + '</p>';
  return s + (t.length ? '<table class="carac"><tr><th>Zona</th><th>Vivienda</th><th>Precio</th></tr>' + t.slice(0, 10).map(function (x) { return '<tr><td>' + e(x.zona) + '</td><td>' + x.m2 + ' m²' + (x.hab ? ' · ' + x.hab + ' hab.' : '') + '</td><td>' + n(x.precio) + '</td></tr>'; }).join('') + '</table>' : '');
};
