// Valorador: dirección -> Catastro -> características -> datos -> precio.
(function () {
  var BASE = (location.pathname.match(/^\/plesk-site-preview\/[^/]+\/https?\/[^/]+/) || [''])[0];
  var $ = function (s) { return document.querySelector(s); };
  var estado = { zona: '', inmueble: null };
  var pasos = document.querySelectorAll('.pasos-v li');
  var precios = null;

  function irA(n) {
    ['#v-paso1', '#v-paso2', '#v-paso3', '#v-paso4'].forEach(function (id, i) { $(id).hidden = i !== n - 1; });
    pasos.forEach(function (li, i) { li.className = i < n - 1 ? 'hecho' : (i === n - 1 ? 'activo' : ''); });
    $('#valorador').scrollIntoView({ behavior: 'smooth', block: 'start' });
  }
  function aviso(form, texto, tipo) { var m = form.querySelector('.form-msg'); m.textContent = texto || ''; m.className = 'form-msg ' + (tipo || ''); }
  async function api(params) {
    var r = await fetch(BASE + '/api/catastro.php?' + new URLSearchParams(params));
    var j = await r.json();
    if (!r.ok || j.error) throw new Error(j.error || 'Catastro no responde');
    return j;
  }
  function claveZona() {
    var mun = $('#v-municipio').value;
    if (mun === 'TOLEDO') { var d = $('#v-distrito').value; return d ? 'toledo/' + d : 'toledo'; }
    for (var k in precios.zonas) if (precios.zonas[k].catastro === mun) return k;
    return '';
  }

  fetch(BASE + '/api/precios.json').then(function (r) { return r.json(); }).then(function (j) { precios = j; prellenar(); });

  function prellenar() {
    var z = new URLSearchParams(location.search).get('zona');
    if (!z || !precios.zonas[z]) return;
    if (z.indexOf('toledo') === 0) { $('#v-municipio').value = 'TOLEDO'; if (z.indexOf('/') > 0) $('#v-distrito').value = z.split('/')[1]; }
    else if (precios.zonas[z].catastro) $('#v-municipio').value = precios.zonas[z].catastro;
    mostrarDistrito();
  }
  function mostrarDistrito() { $('#v-distrito-l').hidden = $('#v-municipio').value !== 'TOLEDO'; }
  $('#v-municipio').addEventListener('change', function () { mostrarDistrito(); $('#v-calle').value = ''; $('#v-calles').innerHTML = ''; estado.via = null; });
  mostrarDistrito();

  // Autocompletar calles
  var t;
  $('#v-calle').addEventListener('input', function () {
    clearTimeout(t); estado.via = null;
    var q = this.value.trim();
    if (q.length < 3) { $('#v-calles').innerHTML = ''; return; }
    t = setTimeout(async function () {
      try {
        var j = await api({ accion: 'calles', municipio: $('#v-municipio').value, q: q });
        $('#v-calles').innerHTML = '';
        j.calles.slice(0, 12).forEach(function (c) {
          var li = document.createElement('li'); li.setAttribute('role', 'option'); li.tabIndex = 0;
          li.textContent = c.tipo + ' ' + c.nombre;
          li.onclick = li.onkeydown = function (ev) {
            if (ev.type === 'keydown' && ev.key !== 'Enter') return;
            estado.via = c; $('#v-calle').value = li.textContent; $('#v-calles').innerHTML = ''; $('#v-numero').focus();
          };
          $('#v-calles').appendChild(li);
        });
      } catch (e) { /* silencio: el usuario puede seguir escribiendo */ }
    }, 300);
  });

  $('#v-usar-rc').addEventListener('click', function (ev) { ev.preventDefault(); $('#v-rc-l').hidden = false; $('#v-rc').focus(); });

  // Paso 1
  $('#v-paso1').addEventListener('submit', async function (ev) {
    ev.preventDefault(); var f = this;
    if ($('#v-municipio').value === 'TOLEDO' && !$('#v-distrito').value) { aviso(f, 'Elige el barrio de Toledo.', 'error'); return; }
    var rc = $('#v-rc').value.trim().toUpperCase();
    var btn = f.querySelector('button'); btn.disabled = true; aviso(f, 'Buscando en Catastro…');
    try {
      var j;
      if (rc) j = await api({ accion: 'rc', rc: rc });
      else {
        if (!estado.via) { aviso(f, 'Elige la calle de la lista.', 'error'); return; }
        if (!$('#v-numero').value.trim()) { aviso(f, 'Pon el número.', 'error'); return; }
        j = await api({ accion: 'inmuebles', municipio: $('#v-municipio').value, tipo: estado.via.tipo, calle: estado.via.nombre, numero: $('#v-numero').value.trim() });
      }
      estado.zona = claveZona();
      aviso(f, '');
      pintarInmuebles(j);
      irA(2);
    } catch (e) { aviso(f, e.message === 'no_encontrado' ? 'No encontramos ese número en Catastro. Revisa la calle y el número, o usa la referencia catastral.' : 'Catastro no responde ahora mismo. Prueba otra vez en un minuto.', 'error'); }
    finally { btn.disabled = false; }
  });

  function pintarInmuebles(j) {
    var cont = $('#v-inmuebles'); cont.innerHTML = '';
    if (j.inmueble) { elegir(j.inmueble); return; }
    var lista = j.inmuebles || [];
    var p = document.createElement('p'); p.innerHTML = '<b>En ese número hay ' + lista.length + ' viviendas. ¿Cuál es la tuya?</b>'; cont.appendChild(p);
    var div = document.createElement('div'); div.className = 'lista-bi';
    lista.forEach(function (x) {
      var b = document.createElement('button'); b.type = 'button';
      b.textContent = [x.escalera && 'Esc. ' + x.escalera, x.planta && 'Planta ' + x.planta, x.puerta && 'Puerta ' + x.puerta, x.m2 && x.m2 + ' m²'].filter(Boolean).join(' · ') || x.rc;
      b.onclick = async function () {
        div.querySelectorAll('button').forEach(function (o) { o.classList.remove('sel'); }); b.classList.add('sel');
        try { var d = await api({ accion: 'rc', rc: x.rc }); elegir(Object.assign({}, x, d.inmueble)); } catch (e) { elegir(x); }
      };
      div.appendChild(b);
    });
    cont.appendChild(div);
  }
  function elegir(bi) {
    estado.inmueble = bi;
    var fc = $('#v-ficha'); fc.hidden = false;
    fc.innerHTML = '<b>' + (bi.direccion || '') + '</b><br>' + [bi.uso, bi.m2 && bi.m2 + ' m² construidos (Catastro)', bi.ano && 'construido en ' + bi.ano].filter(Boolean).join(' · ');
    if (bi.m2) $('#v-m2').value = bi.m2;
    if (bi.planta && /^\d+$/.test(bi.planta)) $('#v-paso2').planta.value = parseInt(bi.planta, 10);
  }

  // Paso 2
  $('#v-paso2').addEventListener('submit', function (ev) {
    ev.preventDefault();
    if (!(+$('#v-m2').value > 10)) { aviso(this, 'Pon los metros construidos.', 'error'); return; }
    aviso(this, ''); irA(3);
  });

  // Paso 3 -> valoración en el servidor (guarda el contacto y calcula)
  $('#v-paso3').addEventListener('submit', async function (ev) {
    ev.preventDefault(); var f = this;
    var d = Object.fromEntries(new FormData(f).entries());
    if (!d.nombre || !d.apellidos || (d.telefono || '').replace(/\D/g, '').length < 9) { aviso(f, 'Pon nombre, apellidos y un teléfono válido.', 'error'); return; }
    if (!d.rgpd) { aviso(f, 'Tienes que aceptar la política de privacidad.', 'error'); return; }
    var c = Object.fromEntries(new FormData($('#v-paso2')).entries());
    ['ascensor', 'garaje', 'terraza', 'exterior', 'piscina'].forEach(function (k) { c[k] = !!c[k]; });
    var cuerpo = { contacto: d, vivienda: c, zona: estado.zona, catastro: estado.inmueble, pagina: location.pathname + location.search };
    var btn = f.querySelector('button'); btn.disabled = true; aviso(f, 'Calculando…');
    try {
      var r = await fetch(BASE + '/api/valorar.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(cuerpo) });
      var j = await r.json();
      if (!r.ok || !j.ok) throw new Error(j.error || 'error');
      resultado(j, d);
      irA(4);
    } catch (e) { aviso(f, 'No se ha podido calcular. Inténtalo otra vez.', 'error'); }
    finally { btn.disabled = false; }
  });

  function eur(n) { return String(Math.round(n)).replace(/\B(?=(\d{3})+(?!\d))/g, '.') + ' €'; }
  function resultado(j, d) {
    var s = $('#v-paso4');
    if (!j.valor) {
      s.innerHTML = '<div class="resultado"><h2>Gracias, ' + esc(d.nombre) + '</h2><p>En esta zona no hay suficientes datos públicos para darte el precio al momento sin equivocarnos. ' +
        '<b>Te lo prepara una persona del equipo con viviendas parecidas a la tuya y te lo enviamos.</b></p></div>';
      return;
    }
    s.innerHTML = '<div class="resultado"><p>' + esc(d.nombre) + ', tu vivienda vale aproximadamente</p>' +
      '<p class="res-precio">' + eur(j.valor.medio) + '</p>' +
      '<p class="res-rango">entre ' + eur(j.valor.min) + ' y ' + eur(j.valor.max) + '</p>' +
      '<div class="res-cajas"><div><b>' + eur(j.valor.m2) + '/m²</b><br>precio estimado por metro</div>' +
      (j.alquiler ? '<div><b>' + eur(j.alquiler.medio) + '/mes</b><br>si la alquilas</div>' : '') +
      '<div><b>' + esc(j.zona) + '</b><br>precio medio zona: ' + (j.base ? eur(j.base) + '/m²' : 'sin dato')+ '</div></div>' +
      window.testigosHtml(j) + (d.informe ? '<p><b>Ahora te preparamos el informe completo</b> con los testigos de tu zona y te lo enviamos.</p>' : '') +
      '<p class="fuente">Base: ' + esc(j.fuente) + ' y metros de Catastro, ajustado por estado, planta, ascensor, garaje, terraza y orientación.</p></div>';
  }
  function esc(t) { var x = document.createElement('span'); x.textContent = t == null ? '' : String(t); return x.innerHTML; }
})();
