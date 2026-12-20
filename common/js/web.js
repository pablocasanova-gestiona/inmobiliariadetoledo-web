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
