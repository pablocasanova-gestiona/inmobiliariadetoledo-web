// Buscador con los filtros de Idealista sobre /api/inmuebles.php (lo que se publica en el CRM)
(function () {
  var BASE = (location.pathname.match(/^\/plesk-site-preview\/[^/]+\/https?\/[^/]+/) || [''])[0];
  var form = document.getElementById('filtros');
  var res = document.getElementById('resultados');
  var total = document.getElementById('b-total');
  var vacio = document.getElementById('b-vacio');
  var datos = [];
  var q = new URLSearchParams(location.search);
  ['op', 'zona', 'tipo', 'max', 'min'].forEach(function (k) {
    if (!q.get(k)) return;
    var el = form.elements[k];
    if (el instanceof RadioNodeList) { el.value = q.get(k); } else if (el) el.value = q.get(k);
  });
  function vals(n) { return Array.from(form.querySelectorAll('[name="' + n + '"]:checked')).map(function (x) { return x.value; }); }
  function num(n) { var v = form.elements[n].value.replace(/\D/g, ''); return v ? +v : null; }
  function eur(n) { return String(Math.round(n)).replace(/\B(?=(\d{3})+(?!\d))/g, '.') + ' €'; }
  function esc(t) { var x = document.createElement('span'); x.textContent = t == null ? '' : String(t); return x.innerHTML; }
  function plantaTipo(i) { var p = (i.planta || '').toLowerCase(); if (/bajo/.test(p)) return 'bajo'; if (i.ultima_planta) return 'ultima'; return p ? 'intermedia' : ''; }
  function tipoGrupo(i) { return { piso: 'pisos', atico: 'pisos', duplex: 'pisos', estudio: 'pisos', chalet: 'chalets', casa: 'chalets', terreno: 'terrenos', local: 'locales', garaje: 'garajes' }[i.tipo] || i.tipo; }

  function filtrar() {
    var op = form.elements.op.value, zona = form.elements.zona.value, tipo = form.elements.tipo.value;
    var min = num('min'), max = num('max'), m2min = num('m2min'), m2max = num('m2max');
    var hab = form.elements.hab.value, banos = form.elements.banos.value;
    var est = vals('estado'), car = vals('c'), pla = vals('planta'), sit = vals('situacion');
    var dias = form.elements.fecha.value ? +form.elements.fecha.value : null;
    var plano = form.querySelector('[name=plano]').checked, tour = form.querySelector('[name=tour]').checked;
    var ahora = Date.now();
    var r = datos.filter(function (i) {
      if (i.operacion !== op) return false;
      if (zona) {
        if (zona === 'toledo') { if (i.municipio !== 'Toledo') return false; }
        else if (zona.indexOf('toledo/') === 0) { if (i.zona !== zona.slice(7)) return false; }
        else if (i.municipio_slug !== zona) return false;
      }
      if (tipo === 'obra-nueva') { if (i.estado !== 'nuevo') return false; }
      else if (tipo && tipoGrupo(i) !== tipo) return false;
      if (min && i.precio < min) return false;
      if (max && i.precio > max) return false;
      if (m2min && (i.m2_construidos || 0) < m2min) return false;
      if (m2max && (i.m2_construidos || 0) > m2max) return false;
      if (hab !== '') { if (hab === '4' ? (i.habitaciones || 0) < 4 : i.habitaciones !== +hab) return false; }
      if (banos !== '') { if (banos === '3' ? (i.banos || 0) < 3 : i.banos !== +banos) return false; }
      if (est.length && est.indexOf(i.estado) < 0) return false;
      for (var k = 0; k < car.length; k++) { if (car[k] === 'garaje' ? !i.garaje : i[car[k]] !== true) return false; }
      if (pla.length && pla.indexOf(plantaTipo(i)) < 0) return false;
      if (sit.length && sit.indexOf(i.situacion || 'libre') < 0) return false;
      if (dias && (ahora - Date.parse(i.fecha_publicacion || 0)) > dias * 864e5) return false;
      if (plano && !i.plano) return false;
      if (tour && !i.tour) return false;
      return true;
    });
    var o = form.elements.orden.value;
    r.sort(function (a, b) {
      if (o === 'barato') return a.precio - b.precio;
      if (o === 'caro') return b.precio - a.precio;
      if (o === 'm2') return (b.m2_construidos || 0) - (a.m2_construidos || 0);
      return Date.parse(b.fecha_publicacion || 0) - Date.parse(a.fecha_publicacion || 0);
    });
    total.textContent = r.length === 1 ? '1 inmueble' : r.length + ' inmuebles';
    res.innerHTML = r.map(function (i) {
      var foto = (i.fotos || [])[0];
      return '<article class="tarjeta"><a href="/inmueble/' + encodeURIComponent(i.ref) + '/">' +
        (foto ? '<img src="' + esc(foto) + '" alt="' + esc(i.titulo) + '" loading="lazy">' : '<div class="sin-foto">Fotos próximamente</div>') +
        '<div class="t-in"><p class="t-precio">' + eur(i.precio) + (i.operacion === 'alquiler' ? '/mes' : '') + '</p><h3>' + esc(i.titulo) + '</h3>' +
        '<p class="t-rasgos">' + [i.habitaciones != null && i.habitaciones + ' hab.', i.m2_construidos && i.m2_construidos + ' m²', i.planta].filter(Boolean).map(esc).join(' · ') + '</p></div></a></article>';
    }).join('');
    vacio.hidden = r.length > 0;
    if (!r.length) {
      vacio.querySelector('[name=operacion]').value = op;
      vacio.querySelector('[name=zona]').value = form.elements.zona.selectedOptions[0].text;
    }
    history.replaceState(null, '', '?' + new URLSearchParams(new FormData(form)).toString());
  }
  form.addEventListener('change', filtrar);
  form.addEventListener('input', function (e) { if (e.target.inputMode === 'numeric') filtrar(); });
  fetch(BASE + '/api/inmuebles.php').then(function (r) { return r.json(); }).then(function (d) { datos = d; filtrar(); });
})();
