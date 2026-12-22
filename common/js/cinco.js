// Valoración con cinco datos (campañas): dirección, tipo, estado, nombre y móvil. Los metros los pone Catastro.
(function () {
  var $ = function (i) { return document.getElementById(i); }, f = $('f5'), via = null, inm = null, precios = null, t, clave = '';
  var msg = function (x, m) { var e = f.querySelector('.form-msg'); e.textContent = x || ''; e.className = 'form-msg ' + (m ? 'error' : ''); };
  var api = async function (p) { var r = await fetch('/api/catastro.php?' + new URLSearchParams(p)), j = await r.json(); if (!r.ok || j.error) throw new Error(j.error || 'x'); return j; };
  fetch('/api/precios.json').then(function (r) { return r.json(); }).then(function (j) { precios = j; });
  var barrio = function () { $('c-dis-l').hidden = $('c-mun').value !== 'TOLEDO'; }; barrio();
  var limpia = function () { inm = null; clave = ''; $('c-pisos').innerHTML = ''; };
  $('c-mun').onchange = function () { barrio(); via = null; $('c-calle').value = ''; limpia(); }; $('c-num').oninput = limpia;
  $('c-calle').oninput = function () { clearTimeout(t); via = null; limpia(); var q = this.value.trim(); if (q.length < 3) { $('c-calles').innerHTML = ''; return; }
    t = setTimeout(async function () { try { var j = await api({ accion: 'calles', municipio: $('c-mun').value, q: q }); $('c-calles').innerHTML = '';
      j.calles.slice(0, 10).forEach(function (c) { var li = document.createElement('li'); li.tabIndex = 0; li.setAttribute('role', 'option'); li.textContent = c.tipo + ' ' + c.nombre;
        li.onclick = li.onkeydown = function (e) { if (e.type === 'keydown' && e.key !== 'Enter') return; via = c; $('c-calle').value = li.textContent; $('c-calles').innerHTML = ''; $('c-num').focus(); }; $('c-calles').appendChild(li); }); } catch (e) { /* puede seguir escribiendo */ } }, 300); };
  $('c-num').onchange = function () { buscar().catch(function () {}); };
  async function buscar() {
    if (!via) throw new Error('Elige la calle de la lista.'); var n = $('c-num').value.trim(); if (!n) throw new Error('Pon el número.'); var k = via.nombre + n; if (clave === k) return; msg('Buscando en Catastro…');
    var j; try { j = await api({ accion: 'inmuebles', municipio: $('c-mun').value, tipo: via.tipo, calle: via.nombre, numero: n }); } catch (e) { throw new Error(e.message === 'no_encontrado' ? 'No encontramos ese número en Catastro. Revísalo.' : 'Catastro no responde ahora. Prueba en un minuto.'); }
    msg(''); clave = k; if (j.inmueble) { inm = j.inmueble; return; }
    var s = document.createElement('select'), l = document.createElement('label'); l.textContent = '¿Cuál es la tuya?'; s.innerHTML = '<option value="">Elige planta y puerta</option>'; (j.inmuebles || []).forEach(function (x, i) { var o = document.createElement('option'); o.value = i; o.textContent = [x.escalera && 'Esc. ' + x.escalera, x.planta && 'Planta ' + x.planta, x.puerta && 'Puerta ' + x.puerta, x.m2 && x.m2 + ' m²'].filter(Boolean).join(' · ') || x.rc; s.appendChild(o); });
    s.onchange = async function () { inm = null; if (s.value === '') return; var x = j.inmuebles[s.value]; inm = x; try { inm = Object.assign({}, x, (await api({ accion: 'rc', rc: x.rc })).inmueble); } catch (e) { inm = x; } }; l.appendChild(s); $('c-pisos').appendChild(l);
  }
  f.onsubmit = async function (ev) {
    ev.preventDefault(); var b = f.querySelector('button[type=submit]'); b.disabled = true;
    try {
      if ($('c-mun').value === 'TOLEDO' && !$('c-dis').value) throw new Error('Elige el barrio.');
      await buscar(); if (!inm) throw new Error('Elige tu planta y puerta.');
      var nom = $('c-nombre').value.trim().split(/\s+/); if (nom.length < 2) throw new Error('Pon tu nombre y apellidos.'); if ($('c-tel').value.replace(/\D/g, '').length < 9) throw new Error('Pon un móvil válido.'); if (!$('c-rgpd').checked) throw new Error('Tienes que aceptar la política de privacidad.');
      var mun = $('c-mun').value, z = mun === 'TOLEDO' ? 'toledo/' + $('c-dis').value : ''; if (!z) for (var k in precios.zonas) if (precios.zonas[k].catastro === mun) z = k;
      msg('Calculando…'); var casa = $('c-tipo').value === 'chalet', pl = parseInt(inm.planta, 10);
      var r = await fetch('/api/valorar.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ zona: z, catastro: inm, pagina: location.pathname + location.search, contacto: { nombre: nom[0], apellidos: nom.slice(1).join(' '), telefono: $('c-tel').value, rgpd: 1, informe: 1, comercial: $('c-com').checked ? 1 : 0, intencion: '', plazo: '' },
        vivienda: { tipo: $('c-tipo').value, estado: $('c-estado').value, planta: isNaN(pl) || casa ? '' : String(pl), ascensor: true, exterior: true, m2: inm.m2 || '' } }) }), j = await r.json(); if (!r.ok || !j.ok) throw new Error('No se ha podido calcular. Inténtalo otra vez.');
      var e = function (v) { return String(Math.round(v)).replace(/\B(?=(\d{3})+(?!\d))/g, '.') + ' €'; }, n = document.createElement('span'); n.textContent = nom[0];
      $('r5').innerHTML = j.valor ? '<div class="resultado"><p>' + n.innerHTML + ', el precio medio de mercado de tu casa es</p><p class="res-precio">' + e(j.valor.medio) + '</p><p class="res-rango">entre ' + e(j.valor.min) + ' y ' + e(j.valor.max) + '</p>' + (j.alquiler ? '<p>Si la alquilas: unos <b>' + e(j.alquiler.medio) + ' al mes</b> (estimación).</p>' : '') + window.testigosHtml(j) + '<p>Está hecho sin ver la casa. Con una visita gratuita comprobamos estado y calidades, y afinamos el precio.</p></div>'
        : '<div class="resultado"><h2>Gracias, ' + n.innerHTML + '</h2><p>En esta zona no hay suficientes datos para darte un precio al momento sin equivocarnos. Una persona del equipo te lo prepara a mano.</p></div>';
      f.hidden = true; $('r5').hidden = false; $('cinco').scrollIntoView({ behavior: 'smooth' });
    } catch (e) { msg(e.message, 1); } finally { b.disabled = false; }
  };
})();
