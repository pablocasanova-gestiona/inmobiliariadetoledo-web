// CRM · Inmobiliaria de Toledo. Una sola página; los datos llegan de /crm/api.php.
'use strict';
const $ = s => document.querySelector(s);
const app = $('#app');
let L = null, YO = null; // listas (etapas, tipos…) y usuario

const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const eur = n => n == null || n === '' ? '' : Number(n).toLocaleString('es-ES', { maximumFractionDigits: 0 }) + ' €';
const fecha = f => { if (!f) return ''; const d = new Date(f.length <= 10 ? f + 'T12:00' : f); return isNaN(d) ? esc(f) : d.toLocaleDateString('es-ES', { day: '2-digit', month: 'short' }) + (f.length > 10 && f.includes('T') && !/T00:00/.test(f) && f.length <= 16 ? ' ' + f.slice(11, 16) : ''); };
const hoy = () => new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10);
const tel = t => String(t || '').replace(/[^\d+]/g, '');
const wa = t => { let d = tel(t).replace(/^\+/, ''); if (d.length === 9) d = '34' + d; return d; };
const nom = c => esc(((c.nombre || '') + ' ' + (c.apellidos || '')).trim() || 'Sin nombre');
const opts = (o, sel, vacio) => (vacio !== undefined ? `<option value="">${esc(vacio)}</option>` : '') + Object.entries(o).map(([k, v]) => `<option value="${esc(k)}"${String(k) === String(sel ?? '') ? ' selected' : ''}>${esc(v)}</option>`).join('');
const eti = e => `<span class="eti e-${esc(e)}">${esc(L?.etapas?.[e] || e)}</span>`;

function aviso(t, mal) { const a = $('#aviso'); a.textContent = t; a.className = 'aviso' + (mal ? ' mal' : ''); a.hidden = false; clearTimeout(aviso.t); aviso.t = setTimeout(() => a.hidden = true, mal ? 6000 : 3000); }

async function api(accion, datos = {}) {
  const r = await fetch('/crm/api.php', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CRM': '1' }, body: JSON.stringify({ accion, ...datos }) });
  let j; try { j = await r.json(); } catch { throw new Error('El servidor no responde bien. Inténtalo otra vez.'); }
  if (r.status === 401 && accion !== 'entrar') { YO = null; pintarEntrar(); throw new Error(j.error || 'Vuelve a entrar'); }
  if (!j.ok && !j.duplicado) throw new Error(j.error || 'Error');
  return j;
}

function datosForm(f) {
  const d = {};
  for (const el of f.elements) { if (!el.name) continue; d[el.name] = el.type === 'checkbox' ? (el.checked ? 1 : 0) : el.value; }
  return d;
}

// ---------- entrar ----------
async function inicio() {
  try {
    const e = await api('estado');
    if (e.usuario) { YO = e.usuario; return arrancar(); }
    pintarEntrar(!e.hay_usuarios);
  } catch (er) { app.innerHTML = `<div class="entrar"><p class="error">${esc(er.message)}</p></div>`; }
}

function pintarEntrar(alta) {
  $('#menu').hidden = true; $('#yo').textContent = '';
  app.innerHTML = alta ? `<form class="entrar" id="f"><h1>Primer acceso</h1>
    <p class="nota">Crea tu cuenta de Dirección. Necesitas el código de primer acceso que te dio Claude (solo vale una vez).</p>
    <label>Código de primer acceso<input name="codigo" required autocomplete="off" autocapitalize="characters" placeholder="XXXX-XXXX-XXXX-XXXX"></label>
    <label>Tu nombre<input name="nombre" required autocomplete="name"></label>
    <label>Tu correo<input name="email" type="email" required autocomplete="username"></label>
    <label>Contraseña (mínimo 12, con letras y números)<input name="clave" type="password" required minlength="12" autocomplete="new-password"></label>
    <label class="marcas"><span><input type="checkbox" id="ver"> Ver la contraseña</span></label>
    <p class="error" id="err"></p><button class="btn">Crear mi cuenta</button></form>`
    : `<form class="entrar" id="f"><h1>Entrar al CRM</h1>
    <label>Correo<input name="email" type="email" required autocomplete="username"></label>
    <label>Contraseña<input name="clave" type="password" required autocomplete="current-password"></label>
    <label class="marcas"><span><input type="checkbox" id="ver"> Ver la contraseña</span></label>
    <p class="error" id="err"></p><button class="btn">Entrar</button></form>`;
  $('#ver').onchange = e => { app.querySelector('[name=clave]').type = e.target.checked ? 'text' : 'password'; };
  $('#f').onsubmit = async ev => {
    ev.preventDefault(); const b = ev.target.querySelector('button'); b.disabled = true; $('#err').textContent = '';
    try { await api(alta ? 'alta' : 'entrar', datosForm(ev.target)); const e = await api('estado'); YO = e.usuario; arrancar(); }
    catch (er) { $('#err').textContent = er.message; b.disabled = false; }
  };
}

async function arrancar() {
  $('#menu').hidden = false; $('#yo').textContent = YO.nombre;
  if (!location.hash) location.hash = '#panel';
  window.onhashchange = ruta; ruta();
}

function ruta() {
  const h = location.hash.slice(1) || 'panel', [v, id] = h.split('/');
  document.querySelectorAll('#menu a').forEach(a => a.classList.toggle('on', a.dataset.v === v || (v === 'c' && a.dataset.v === 'contactos') || ((v === 'i' || v === 'v') && a.dataset.v === 'inmuebles')));
  window.scrollTo(0, 0);
  const f = { panel, contactos, c: () => fichaContacto(id), inmuebles, i: () => fichaInmueble(id), v: () => fichaValoracion(id), captura: () => captura(h.slice('captura/'.length)), tareas, equipo }[v] || panel;
  Promise.resolve(f()).catch(er => { app.innerHTML = `<p class="error">${esc(er.message)}</p>`; });
}

// ---------- panel ----------
async function panel() {
  const d = await api('panel'); L = d.listas; YO = d.usuario; $('#yo').textContent = YO.nombre;
  const c = d.cifras;
  const cif = (n, t, href, cl = '') => `<div class="cifra ${cl}" data-h="${href}"><b>${n}</b><span>${t}</span></div>`;
  const hh = new Date().getHours(), saludo = hh < 6 ? 'Buenas noches' : hh < 14 ? 'Buenos días' : hh < 21 ? 'Buenas tardes' : 'Buenas noches';
  app.innerHTML = `<h1>${saludo}, ${esc(YO.nombre.split(' ')[0])}</h1>
  ${d.importados ? `<div class="caja"><b>${d.importados}</b> contacto(s) nuevo(s) llegados por la web desde la última vez. Ya están en tu lista.</div>` : ''}
  <div class="cifras">
    ${cif(c.sin_atender, 'Sin atender (nuevos)', '#contactos/nuevo', c.sin_atender ? 'mal' : 'ok')}
    ${cif(c.vencidas, 'Seguimientos vencidos', '#tareas', c.vencidas ? 'mal' : 'ok')}
    ${cif(c.vendedores, 'Vendedores activos', '#contactos/vendedor')}
    ${cif(c.compradores, 'Compradores activos', '#contactos/comprador')}
    ${cif(c.captacion, 'Inmuebles en captación', '#inmuebles/captacion')}
    ${cif(c.en_cartera, 'Inmuebles en cartera', '#inmuebles')}
    ${cif(c.exclusivas, 'En exclusiva', '#inmuebles')}
  </div>
  <h2>Embudo</h2><div class="embudo">${Object.entries(L.etapas).map(([k, v]) => `<div>${eti(k)} ${d.embudo[k] || 0}</div>`).join('')}</div>
  <div class="acciones"><a class="btn" href="#c/nuevo">+ Contacto</a><a class="btn sec" href="#i/nuevo">+ Inmueble</a></div>
  <div class="dos"><div><h2>Qué hay que hacer</h2>${listaPend(d.pendientes.slice(0, 15))}</div>
  <div><h2>Últimos contactos</h2><div class="lista">${d.recientes.map(filaContacto).join('') || '<p class="vacia">Todavía no hay contactos.</p>'}</div></div></div>`;
  app.querySelectorAll('[data-h]').forEach(x => x.onclick = () => { const [v, f] = x.dataset.h.slice(1).split('/'); sessionStorage.setItem('filtro-' + v, f || ''); location.hash = '#' + v; if (v === location.hash.slice(1)) ruta(); });
  enganchar();
}

function listaPend(l) {
  if (!l.length) return '<div class="lista"><p class="vacia">Nada pendiente. 👍</p></div>';
  return '<div class="lista">' + l.map(p => `<div class="fila" data-c="${p.contacto_id || ''}" data-i="${p.inmueble_id || ''}">
    <div class="q"><b>${esc(p.texto || 'Seguimiento')}</b><small>${p.nombre != null ? nom(p) : ''}${p.ref ? ' · ' + esc(p.ref) : ''}${p.telefono ? ' · ' + esc(p.telefono) : ''}</small></div>
    <div class="d ${p.vencida ? 'venc' : ''}">${fecha(p.fecha)}<br>
      <button class="btn peq sec" data-hecho="${p.de}:${p.de === 'tarea' ? p.id : p.contacto_id}">Hecho</button></div></div>`).join('') + '</div>';
}

function enganchar() {
  app.querySelectorAll('.fila[data-c],.fila[data-i]').forEach(f => f.onclick = ev => {
    if (ev.target.closest('button,a')) return;
    if (f.dataset.c) location.hash = '#c/' + f.dataset.c; else if (f.dataset.i) location.hash = '#i/' + f.dataset.i;
  });
  app.querySelectorAll('[data-hecho]').forEach(b => b.onclick = async () => {
    const [de, id] = b.dataset.hecho.split(':'); b.disabled = true;
    try { await api(de === 'tarea' ? 'hecha' : 'hecho_contacto', { id: +id }); aviso('Hecho'); ruta(); } catch (er) { aviso(er.message, 1); b.disabled = false; }
  });
}

const filaContacto = c => `<div class="fila" data-c="${c.id}"><div class="q"><b>${nom(c)}</b>
  <small>${esc(L.tipos[c.tipo] || c.tipo)} · ${esc(L.origenes[c.origen] || c.origen)}${c.telefono ? ' · ' + esc(c.telefono) : ''}${c.presupuesto ? ' · hasta ' + eur(c.presupuesto) : ''}</small></div>
  <div class="d">${eti(c.etapa)}<br>${c.proxima_fecha ? `<span class="${c.proxima_fecha.slice(0, 10) < hoy() ? 'venc' : ''}">${fecha(c.proxima_fecha)}</span>` : fecha(c.creado)}</div></div>`;

// ---------- contactos ----------
async function contactos() {
  if (!L) await cargarListas();
  const pre = sessionStorage.getItem('filtro-contactos') || ''; sessionStorage.removeItem('filtro-contactos');
  app.innerHTML = `<div class="ficha-cab"><h1>Contactos</h1><a class="btn" href="#c/nuevo">+ Nuevo</a></div>
  <form class="barra" id="fb"><input name="q" placeholder="Buscar por nombre, teléfono, correo, zona…" type="search">
  <select name="tipo">${opts(L.tipos, L.tipos[pre] ? pre : '', 'Todos los tipos')}</select>
  <select name="etapa">${opts(L.etapas, pre === 'nuevo' ? 'nuevo' : '', 'Todas las etapas')}</select>
  <select name="origen">${opts(L.origenes, '', 'Todos los orígenes')}</select>
  <label class="marcas"><span><input type="checkbox" name="activos" value="1" ${pre && pre !== 'nuevo' ? 'checked' : ''}> Solo activos</span></label></form>
  <div id="res" class="lista"><p class="vacia">Buscando…</p></div>`;
  const f = $('#fb'); let t;
  const buscar = async () => { const d = datosForm(f); d.activos = d.activos ? '1' : ''; const r = await api('contactos', d);
    $('#res').innerHTML = r.contactos.map(filaContacto).join('') || '<p class="vacia">No hay contactos con ese filtro.</p>'; enganchar(); };
  f.oninput = () => { clearTimeout(t); t = setTimeout(buscar, 250); }; f.onsubmit = e => { e.preventDefault(); buscar(); };
  buscar();
}

async function cargarListas() { const d = await api('panel'); L = d.listas; }

async function fichaContacto(id) {
  if (!L) await cargarListas();
  if (id === 'nuevo') return formContacto({ etapa: 'nuevo', tipo: 'comprador', origen: 'telefono', responsable: YO.id, proxima_accion: 'Llamar', proxima_fecha: hoy() });
  const d = await api('contacto', { id: +id }); const c = d.contacto;
  const buscaComprador = ['comprador', 'inquilino'].includes(c.tipo);
  app.innerHTML = `<div class="ficha-cab"><h1>${nom(c)}</h1>${eti(c.etapa)}</div>
  <p class="atajos">${c.telefono ? `<a class="btn peq" href="tel:${esc(tel(c.telefono))}">📞 Llamar</a><a class="btn peq sec" href="https://wa.me/${esc(wa(c.telefono))}" target="_blank" rel="noopener">WhatsApp</a>` : ''}
  ${c.email ? `<a class="btn peq sec" href="mailto:${esc(c.email)}">Correo</a>` : ''}<button class="btn peq sec" id="editar">Editar ficha</button></p>
  <div class="dos"><div>
  <div class="caja"><b>${esc(L.tipos[c.tipo])}</b> · ${esc(L.origenes[c.origen])} · desde ${fecha(c.creado)}<br>
    ${c.telefono ? esc(c.telefono) + ' · ' : ''}${esc(c.email)}<br>
    ${buscaComprador ? `Busca: ${esc(c.operacion || 'compra')} ${c.tipo_inmueble ? '· ' + esc(L.tipos_inm[c.tipo_inmueble]) : ''} ${c.zonas ? '· en ' + esc(c.zonas) : ''} ${c.presupuesto ? '· hasta ' + eur(c.presupuesto) : ''} ${c.hab_min ? '· ' + c.hab_min + '+ hab.' : ''}<br>` : ''}
    ${c.proxima_accion || c.proxima_fecha ? `<b>Próximo paso:</b> ${esc(c.proxima_accion)} <span class="${(c.proxima_fecha || '').slice(0, 10) < hoy() ? 'venc' : ''}">${fecha(c.proxima_fecha)}</span> <button class="btn peq sec" data-hecho="contacto:${c.id}">Hecho</button><br>` : ''}
    ${c.notas ? `<p>${esc(c.notas).replace(/\n/g, '<br>')}</p>` : ''}
    ${c.consentimiento ? '' : '<p class="nota">⚠️ Sin consentimiento registrado para comunicaciones comerciales.</p>'}</div>
  ${actividadForm()}
  <h2>Historial</h2>${historia(d.actividades)}
  </div><div>
  ${c.tipo === 'vendedor' || c.tipo === 'propietario_alquiler' || d.inmuebles.length ? `<h2>Sus inmuebles</h2><div class="lista">${d.inmuebles.map(filaInmueble).join('') || '<p class="vacia">Ninguno todavía.</p>'}</div>
  <p><a class="btn peq" href="#i/nuevo" id="nuevoInm">+ Inmueble de este propietario</a></p>` : ''}
  ${buscaComprador ? `<h2>Inmuebles que le encajan (${d.cruces.length})</h2><div class="lista">${d.cruces.map(filaInmueble).join('') || '<p class="vacia">Ahora mismo ninguno de la cartera encaja. Cuando entre uno, saldrá aquí.</p>'}</div>` : ''}
  </div></div>`;
  $('#editar').onclick = () => formContacto(c);
  const ni = $('#nuevoInm'); if (ni) ni.onclick = () => sessionStorage.setItem('prop-nuevo', c.id);
  engancharActividad({ contacto_id: c.id }); enganchar();
}

function actividadForm() {
  return `<form class="caja" id="fa"><b>Apuntar algo</b>
  <div class="rejilla mt"><label>Qué<select name="tipo">${opts(L.actividades, 'llamada')}</select></label>
  <label>Fecha (si es para más adelante)<input type="date" name="fecha"></label>
  <label class="ancho">Qué ha pasado / qué hay que hacer<textarea name="texto" required></textarea></label>
  <label>Siguiente paso<input name="siguiente" placeholder="Ej.: enseñarle el piso de Bargas"></label>
  <label>Para cuándo<input type="date" name="siguiente_fecha"></label></div>
  <div class="acciones"><button class="btn">Guardar</button></div></form>`;
}

function engancharActividad(a) {
  $('#fa').onsubmit = async ev => { ev.preventDefault(); const b = ev.target.querySelector('button'); b.disabled = true;
    try { await api('actividad', { ...a, ...datosForm(ev.target) }); aviso('Apuntado'); ruta(); } catch (er) { aviso(er.message, 1); b.disabled = false; } };
}

function historia(l) {
  if (!l.length) return '<p class="nota">Sin movimientos todavía.</p>';
  return '<ul class="historia">' + l.map(a => `<li class="${a.hecha ? '' : 'pend'}"><b>${esc(L.actividades[a.tipo] || a.tipo)}</b>${a.c_nombre != null && a.contacto_id ? ' · <a href="#c/' + a.contacto_id + '">' + nom({ nombre: a.c_nombre, apellidos: a.c_apellidos }) + '</a>' : ''} ${esc(a.texto).replace(/\n/g, '<br>')}
    <small>${a.hecha ? '' : '⏳ Pendiente para '}${fecha(a.fecha || a.creado)}${a.usuario_nombre ? ' · ' + esc(a.usuario_nombre) : ''} ${a.hecha ? '' : `<button class="btn peq sec" data-hecho="tarea:${a.id}">Hecho</button>`}</small></li>`).join('') + '</ul>';
}

function formContacto(c) {
  const us = opts(L.usuarios, c.responsable, 'Sin asignar');
  app.innerHTML = `<h1>${c.id ? 'Editar ' + nom(c) : 'Contacto nuevo'}</h1><form id="fc" class="caja">
  <div class="rejilla">
  <label>Nombre<input name="nombre" value="${esc(c.nombre)}" autocomplete="off"></label>
  <label>Apellidos<input name="apellidos" value="${esc(c.apellidos)}" autocomplete="off"></label>
  <label>Teléfono<input name="telefono" type="tel" value="${esc(c.telefono)}"></label>
  <label>Correo<input name="email" type="email" value="${esc(c.email)}"></label>
  <label>Tipo<select name="tipo">${opts(L.tipos, c.tipo)}</select></label>
  <label>Origen<select name="origen">${opts(L.origenes, c.origen)}</select></label>
  <label>Etapa<select name="etapa">${opts(L.etapas, c.etapa)}</select></label>
  <label>Responsable<select name="responsable">${us}</select></label>
  <label>Próximo paso<input name="proxima_accion" value="${esc(c.proxima_accion)}"></label>
  <label>Fecha del próximo paso<input type="date" name="proxima_fecha" value="${esc((c.proxima_fecha || '').slice(0, 10))}"></label>
  </div>
  <h2>Si busca vivienda</h2><div class="rejilla">
  <label>Operación<select name="operacion">${opts({ compra: 'Compra', alquiler: 'Alquiler' }, c.operacion, '—')}</select></label>
  <label>Tipo de inmueble<select name="tipo_inmueble">${opts(L.tipos_inm, c.tipo_inmueble, 'Cualquiera')}</select></label>
  <label>Zonas (separadas por comas)<input name="zonas" value="${esc(c.zonas)}" placeholder="Bargas, Olías, Buenavista"></label>
  <label>Presupuesto máximo (€)<input name="presupuesto" inputmode="numeric" value="${esc(c.presupuesto)}"></label>
  <label>Habitaciones mínimas<input name="hab_min" inputmode="numeric" value="${esc(c.hab_min)}"></label>
  </div>
  <label class="ancho mt">Notas<textarea name="notas">${esc(c.notas)}</textarea></label>
  <div class="marcas mt"><label><input type="checkbox" name="consentimiento" ${c.consentimiento ? 'checked' : ''}> Ha dado su consentimiento para recibir comunicaciones (RGPD)</label></div>
  <p class="error" id="err"></p>
  <div class="acciones"><button class="btn">Guardar</button><a class="btn sec" href="${c.id ? '#c/' + c.id : '#contactos'}">Cancelar</a>
  ${c.id && YO.rol === 'direccion' ? '<button type="button" class="btn mal" id="borrar">Borrar contacto</button>' : ''}</div></form>`;
  const enviar = async forzar => {
    const r = await api('guardar_contacto', { id: c.id || 0, datos: datosForm($('#fc')), forzar });
    if (r.duplicado) {
      if (confirm(r.error + '\n\n¿Abrir esa ficha? (Cancelar = guardar igualmente como contacto aparte)')) { location.hash = '#c/' + r.duplicado.id; return; }
      return enviar(1);
    }
    aviso('Guardado'); location.hash = '#c/' + r.id;
  };
  $('#fc').onsubmit = async ev => { ev.preventDefault(); $('#err').textContent = ''; try { await enviar(0); } catch (er) { $('#err').textContent = er.message; } };
  const b = $('#borrar'); if (b) b.onclick = async () => { if (!confirm('¿Borrar este contacto y su historial? No se puede deshacer.')) return; try { await api('borrar_contacto', { id: c.id }); aviso('Borrado'); location.hash = '#contactos'; } catch (er) { aviso(er.message, 1); } };
}

// ---------- inmuebles ----------
const filaInmueble = i => `<div class="fila" data-i="${i.id}"><div class="q"><b>${esc(i.ref || '')} · ${esc(L.tipos_inm[i.tipo] || i.tipo)} en ${esc(i.zona || i.direccion || '—')}</b>
  <small>${esc(i.direccion)}${i.m2 ? ' · ' + i.m2 + ' m²' : ''}${i.hab ? ' · ' + i.hab + ' hab.' : ''}${i.prop_nombre ? ' · ' + nom({ nombre: i.prop_nombre, apellidos: i.prop_apellidos }) : ''}</small></div>
  <div class="d"><span class="eti">${esc(L.estados_inm[i.estado] || i.estado)}</span>${i.exclusiva == 1 ? '<span class="eti e-cerrado">Exclusiva</span>' : ''}<br>${i.precio ? eur(i.precio) + (i.operacion === 'alquiler' ? '/mes' : '') : i.valor_estimado ? '≈ ' + eur(i.valor_estimado) : ''}</div></div>`;

async function inmuebles() {
  if (!L) await cargarListas();
  const pre = sessionStorage.getItem('filtro-inmuebles') || ''; sessionStorage.removeItem('filtro-inmuebles');
  app.innerHTML = `<div class="ficha-cab"><h1>Inmuebles</h1><a class="btn" href="#i/nuevo">+ Nuevo</a></div>
  <form class="barra" id="fb"><input name="q" type="search" placeholder="Buscar por referencia, calle, zona, propietario…">
  <select name="operacion">${opts({ venta: 'Venta', alquiler: 'Alquiler' }, '', 'Venta y alquiler')}</select>
  <select name="estado">${opts(L.estados_inm, pre, 'Todos los estados')}</select>
  <select name="tipo">${opts(L.tipos_inm, '', 'Todos los tipos')}</select></form>
  <div id="res" class="lista"><p class="vacia">Buscando…</p></div>`;
  const f = $('#fb'); let t;
  const buscar = async () => { const r = await api('inmuebles', datosForm(f)); $('#res').innerHTML = r.inmuebles.map(filaInmueble).join('') || '<p class="vacia">No hay inmuebles con ese filtro.</p>'; enganchar(); };
  f.oninput = () => { clearTimeout(t); t = setTimeout(buscar, 250); }; f.onsubmit = e => { e.preventDefault(); buscar(); };
  buscar();
}

async function fichaInmueble(id) {
  if (!L) await cargarListas();
  if (id === 'nuevo') { const p = sessionStorage.getItem('prop-nuevo'); sessionStorage.removeItem('prop-nuevo'); return formInmueble({ operacion: 'venta', tipo: 'piso', estado: 'captacion', propietario_id: p || '', responsable: YO.id }); }
  const d = await api('inmueble', { id: +id }); const i = d.inmueble, p = d.propietario;
  const si = (k, t) => i[k] == 1 ? `<span class="eti">${t}</span>` : '';
  app.innerHTML = `<div class="ficha-cab"><h1>${esc(i.ref)} · ${esc(L.tipos_inm[i.tipo])} en ${esc(i.zona || '—')}</h1><span class="eti">${esc(L.estados_inm[i.estado])}</span>${i.exclusiva == 1 ? '<span class="eti e-cerrado">Exclusiva</span>' : ''}</div>
  <p class="atajos"><button class="btn peq sec" id="editar">Editar ficha</button>${i.rc ? `<a class="btn peq sec" target="_blank" rel="noopener" href="https://www1.sedecatastro.gob.es/CYCBienInmueble/OVCConCiud.aspx?RefC=${encodeURIComponent(i.rc)}">Ver en Catastro</a>` : ''}</p>
  <div class="dos"><div><div class="caja">
    <b>${i.operacion === 'alquiler' ? 'Alquiler' : 'Venta'}</b> · ${i.precio ? eur(i.precio) + (i.operacion === 'alquiler' ? '/mes' : '') : 'sin precio'}${i.valor_estimado ? ' · valor estimado ' + eur(i.valor_estimado) : ''}<br>
    ${esc(i.direccion)}${i.rc ? ' · RC ' + esc(i.rc) : ''}<br>
    ${i.m2 ? i.m2 + ' m² · ' : ''}${i.hab ? i.hab + ' hab. · ' : ''}${i.banos ? i.banos + ' baños · ' : ''}${i.planta ? 'planta ' + esc(i.planta) + ' · ' : ''}${esc(i.conservacion)}<br>
    ${si('ascensor', 'Ascensor')}${si('garaje', 'Garaje')}${si('terraza', 'Terraza')}${si('piscina', 'Piscina')}${si('trastero', 'Trastero')}${si('exterior', 'Exterior')}
    ${i.comision || i.fin_encargo ? `<br>Honorarios: ${esc(i.comision || '—')} · Encargo hasta ${fecha(i.fin_encargo) || '—'}` : ''}
    ${i.descripcion ? `<p>${esc(i.descripcion).replace(/\n/g, '<br>')}</p>` : ''}</div>
    ${p ? `<h2>Propietario</h2><div class="lista">${filaContacto(p)}</div>` : '<p class="nota">Sin propietario asignado.</p>'}
    ${actividadForm()}<h2>Historial</h2>${historia(d.actividades)}</div>
  <div>${i.operacion === 'venta' ? await valoracionesDe(i.id) : ''}<h2>Compradores que encajan (${d.cruces.length})</h2><div class="lista">${d.cruces.map(filaContacto).join('') || '<p class="vacia">Ningún comprador activo encaja ahora mismo.</p>'}</div>
  <p class="nota">Encaja si coincide la operación, el precio cabe en su presupuesto (+5 %), tiene las habitaciones que pide y está en una de sus zonas.</p></div></div>`;
  $('#editar').onclick = () => formInmueble(i);
  engancharActividad({ inmueble_id: i.id, contacto_id: '' }); enganchar(); engancharValoraciones(i.id);
}

async function formInmueble(i) {
  const props = (await api('contactos', { activos: '' })).contactos;
  const po = Object.fromEntries(props.map(c => [c.id, ((c.nombre || '') + ' ' + (c.apellidos || '')).trim() + (c.telefono ? ' · ' + c.telefono : '')]));
  const ch = (k, t) => `<label><input type="checkbox" name="${k}" ${i[k] == 1 ? 'checked' : ''}> ${t}</label>`;
  app.innerHTML = `<h1>${i.id ? 'Editar ' + esc(i.ref) : 'Inmueble nuevo'}</h1><form id="fi" class="caja"><div class="rejilla">
  <label>Operación<select name="operacion">${opts({ venta: 'Venta', alquiler: 'Alquiler' }, i.operacion)}</select></label>
  <label>Tipo<select name="tipo">${opts(L.tipos_inm, i.tipo)}</select></label>
  <label>Estado<select name="estado">${opts(L.estados_inm, i.estado)}</select></label>
  <label>Precio (€)<input name="precio" inputmode="numeric" value="${esc(i.precio)}"></label>
  <label>Valor estimado (€)<input name="valor_estimado" inputmode="numeric" value="${esc(i.valor_estimado)}"></label>
  <label>Zona / barrio / pueblo<input name="zona" value="${esc(i.zona)}"></label>
  <label class="ancho">Dirección<input name="direccion" value="${esc(i.direccion)}"></label>
  <label>Referencia catastral<input name="rc" value="${esc(i.rc)}" maxlength="20"></label>
  <label>Metros (m²)<input name="m2" inputmode="numeric" value="${esc(i.m2)}"></label>
  <label>Habitaciones<input name="hab" inputmode="numeric" value="${esc(i.hab)}"></label>
  <label>Baños<input name="banos" inputmode="numeric" value="${esc(i.banos)}"></label>
  <label>Planta<input name="planta" value="${esc(i.planta)}"></label>
  <label>Conservación<select name="conservacion">${opts({ reformar: 'A reformar', bueno: 'Buen estado', reformado: 'Reformado', nuevo: 'Obra nueva' }, i.conservacion, '—')}</select></label>
  <label>Propietario<select name="propietario_id">${opts(po, i.propietario_id, 'Sin propietario')}</select></label>
  <label>Responsable<select name="responsable">${opts(L.usuarios, i.responsable, 'Sin asignar')}</select></label>
  <label>Honorarios<input name="comision" value="${esc(i.comision)}" placeholder="Ej.: 3 % + IVA"></label>
  <label>Fin del encargo<input type="date" name="fin_encargo" value="${esc(i.fin_encargo)}"></label>
  </div><div class="marcas my">${ch('exclusiva', '<b>En exclusiva</b>')}${ch('ascensor', 'Ascensor')}${ch('garaje', 'Garaje')}${ch('terraza', 'Terraza')}${ch('piscina', 'Piscina')}${ch('trastero', 'Trastero')}${ch('exterior', 'Exterior')}</div>
  <label>Descripción<textarea name="descripcion">${esc(i.descripcion)}</textarea></label>
  <p class="error" id="err"></p><div class="acciones"><button class="btn">Guardar</button><a class="btn sec" href="${i.id ? '#i/' + i.id : '#inmuebles'}">Cancelar</a>
  ${i.id && YO.rol === 'direccion' ? '<button type="button" class="btn mal" id="borrar">Borrar inmueble</button>' : ''}</div></form>`;
  $('#fi').onsubmit = async ev => { ev.preventDefault(); $('#err').textContent = '';
    try { const r = await api('guardar_inmueble', { id: i.id || 0, datos: datosForm(ev.target) }); aviso('Guardado'); location.hash = '#i/' + r.id; } catch (er) { $('#err').textContent = er.message; } };
  const b = $('#borrar'); if (b) b.onclick = async () => { if (!confirm('¿Borrar este inmueble y su historial? No se puede deshacer.')) return; try { await api('borrar_inmueble', { id: i.id }); aviso('Borrado'); location.hash = '#inmuebles'; } catch (er) { aviso(er.message, 1); } };
}

// ---------- tareas ----------
async function tareas() {
  if (!L) await cargarListas();
  const d = await api('tareas'); const v = d.pendientes.filter(p => p.vencida), r = d.pendientes.filter(p => !p.vencida);
  app.innerHTML = `<h1>Tareas y seguimientos</h1><h2>Vencidas (${v.length})</h2>${listaPend(v)}<h2>Próximas (${r.length})</h2>${listaPend(r)}`;
  enganchar();
}

// ---------- equipo ----------
async function equipo() {
  const d = await api('usuarios');
  app.innerHTML = `<h1>Equipo y cuenta</h1>
  <div class="caja"><b>Mi contraseña</b><form id="fk" class="rejilla mt">
    <label>Actual<input type="password" name="actual" required autocomplete="current-password"></label>
    <label>Nueva (12+, letras y números)<input type="password" name="nueva" required minlength="12" autocomplete="new-password"></label>
    <div><button class="btn">Cambiar</button></div></form></div>
  <h2>Personas con acceso</h2><table><tr><th>Nombre</th><th>Correo</th><th>Rol</th><th>Último acceso</th><th></th></tr>
  ${d.usuarios.map(u => `<tr><td>${esc(u.nombre)}</td><td>${esc(u.email)}</td><td>${u.rol === 'direccion' ? 'Dirección' : 'Agente'}</td><td>${fecha(u.ultimo) || '—'}</td>
    <td>${d.direccion && u.id !== d.yo ? `<button class="btn peq sec" data-u="${u.id}" data-a="${u.activo ? 0 : 1}">${u.activo ? 'Quitar acceso' : 'Dar acceso'}</button>` : u.activo ? '' : 'Sin acceso'}</td></tr>`).join('')}</table>
  ${d.direccion ? `<form id="fu" class="caja mt"><b>Dar de alta a alguien del equipo</b><div class="rejilla mt">
    <label>Nombre<input name="nombre" required></label><label>Correo<input name="email" type="email" required></label>
    <label>Rol<select name="rol"><option value="agente">Agente</option><option value="direccion">Dirección</option></select></label>
    <label>Contraseña inicial (dásela en persona)<input name="clave" type="text" required minlength="12" autocomplete="off"></label></div>
    <div class="acciones"><button class="btn">Dar de alta</button></div></form>
    <div class="acciones"><a class="btn sec" href="/crm/api.php?exportar=contactos">Descargar contactos (Excel/CSV)</a><a class="btn sec" href="/crm/api.php?exportar=inmuebles">Descargar inmuebles</a><button class="btn sec" id="reg">Ver registro de accesos</button></div><div id="regl"></div>` : ''}
  <div class="caja mt"><b>Botón «Añadir como testigo» (Idealista y Fotocasa)</b>
    <p class="nota">Arrastra este botón a la barra de marcadores de tu navegador (una sola vez). Cuando estés viendo un anuncio en Idealista o Fotocasa, púlsalo: se abre el CRM con el anuncio leído para que lo revises y lo guardes como testigo.</p>
    <p><a class="btn" id="marcador" href="#">➕ Testigo IT</a></p></div>
  <div class="acciones"><button class="btn mal" id="salir">Salir del CRM</button></div>`;
  const mk = $('#marcador'); mk.setAttribute('href', marcador()); mk.onclick = e => { e.preventDefault(); aviso('No lo pulses aquí: arrástralo a la barra de marcadores.'); };
  $('#fk').onsubmit = async ev => { ev.preventDefault(); try { await api('clave', datosForm(ev.target)); ev.target.reset(); aviso('Contraseña cambiada'); } catch (er) { aviso(er.message, 1); } };
  $('#salir').onclick = async () => { await api('salir'); YO = null; location.hash = ''; pintarEntrar(false); };
  app.querySelectorAll('[data-u]').forEach(b => b.onclick = async () => { const u = d.usuarios.find(x => x.id == b.dataset.u);
    try { await api('guardar_usuario', { id: u.id, nombre: u.nombre, rol: u.rol, activo: +b.dataset.a }); aviso('Hecho'); equipo(); } catch (er) { aviso(er.message, 1); } });
  const fu = $('#fu'); if (fu) fu.onsubmit = async ev => { ev.preventDefault(); try { await api('guardar_usuario', datosForm(ev.target)); aviso('Alta hecha'); equipo(); } catch (er) { aviso(er.message, 1); } };
  const rg = $('#reg'); if (rg) rg.onclick = async () => { const r = await api('registro');
    $('#regl').innerHTML = `<table><tr><th>Cuándo</th><th>Quién</th><th>Qué</th><th>IP</th></tr>${r.registro.map(x => `<tr><td>${fecha(x.momento)} ${esc((x.momento || '').slice(11, 16))}</td><td>${esc(x.nombre || '—')}</td><td>${esc(x.accion)} ${esc(x.detalle || '')}</td><td>${esc(x.ip)}</td></tr>`).join('')}</table>`; };
}

inicio();

// ======================= VALORACIONES CON TESTIGOS =======================
const FUENTES_DEF = { cartera: 'Cartera propia', venta_propia: 'Venta cerrada propia', portal: 'Portal inmobiliario', cooperacion: 'Agencia colaboradora', notaria: 'Dato notarial / registral', cartel: 'Cartel / particular', otro: 'Otro' };
const CONS = { reformar: 'A reformar', bueno: 'Buen estado', reformado: 'Reformado', nuevo: 'Obra nueva' };
const EXTRAS = { ascensor: 'Ascensor', garaje: 'Garaje', terraza: 'Terraza', piscina: 'Piscina', trastero: 'Trastero', exterior: 'Exterior' };
const pct = x => (x >= 1 ? '+' : '') + Math.round((x - 1) * 100) + ' %';
const FIAB = { alta: 'Alta', media: 'Media', baja: 'Baja' };

async function valoracionesDe(inmuebleId) {
  const r = await api('valoraciones', { inmueble_id: inmuebleId });
  return `<h2>Valoraciones con testigos</h2><div class="lista">${r.valoraciones.map(v => `<div class="fila" data-v="${v.id}"><div class="q"><b>${v.valor ? eur(v.valor) : 'Sin valor todavía'}</b>
    <small>${v.n} testigos válidos · ${v.estado === 'emitida' ? 'Informe emitido ' + fecha(v.emitida) : 'Borrador'}</small></div><div class="d">${fecha(v.creado)}</div></div>`).join('') || '<p class="vacia">Ninguna todavía.</p>'}</div>
    <p><button class="btn peq" id="nuevaVal">+ Nueva valoración con testigos</button></p>`;
}

function engancharValoraciones(inmuebleId) {
  app.querySelectorAll('.fila[data-v]').forEach(f => f.onclick = () => location.hash = '#v/' + f.dataset.v);
  const b = $('#nuevaVal'); if (b) b.onclick = async () => { b.disabled = true;
    try { const r = await api('nueva_valoracion', { inmueble_id: inmuebleId }); if (r.sugeridos) aviso(r.sugeridos + ' testigos de la zona añadidos solos'); location.hash = '#v/' + r.id; } catch (er) { aviso(er.message, 1); b.disabled = false; } };
}

function formTestigo(t = {}) {
  const ch = k => `<label><input type="checkbox" name="${k}" ${t[k] == 1 || (k === 'exterior' && t[k] === undefined) ? 'checked' : ''}> ${EXTRAS[k]}</label>`;
  return `<div class="rejilla">
  <label>Fuente<select name="fuente">${opts(FUENTES_DEF, t.fuente || 'portal')}</select></label>
  <label>Precio de<select name="tipo_precio">${opts({ oferta: 'Oferta (anunciado)', cierre: 'Cierre (vendido)' }, t.tipo_precio || 'oferta')}</select></label>
  <label>Fecha del dato<input type="date" name="fecha" value="${esc(t.fecha || hoy())}"></label>
  <label>Tipo<select name="tipo">${opts(L.tipos_inm, t.tipo || 'piso')}</select></label>
  <label class="ancho">Dirección (calle; el número no sale en el informe)<input name="direccion" value="${esc(t.direccion)}"></label>
  <label>Zona / barrio / pueblo<input name="zona" value="${esc(t.zona)}"></label>
  <label>Precio (€)<input name="precio" inputmode="numeric" required value="${esc(t.precio)}"></label>
  <label>Metros (m²)<input name="m2" inputmode="numeric" required value="${esc(t.m2)}"></label>
  <label>Habitaciones<input name="hab" inputmode="numeric" value="${esc(t.hab)}"></label>
  <label>Baños<input name="banos" inputmode="numeric" value="${esc(t.banos)}"></label>
  <label>Planta (Bj, 1, 2… At)<input name="planta" value="${esc(t.planta)}"></label>
  <label>Estado<select name="conservacion">${opts(CONS, t.conservacion || 'bueno')}</select></label>
  <label>Año de construcción<input name="ano" inputmode="numeric" value="${esc(t.ano)}"></label>
  <label class="ancho">Enlace al anuncio<input name="enlace" type="url" value="${esc(t.enlace)}"></label>
  </div><div class="marcas my">${Object.keys(EXTRAS).map(ch).join('')}</div>
  <label>Notas<input name="notas" value="${esc(t.notas)}"></label>`;
}

async function fichaValoracion(id) {
  if (!L) await cargarListas();
  const d = await api('valoracion', { id: +id }); const v = d.valoracion, s = d.inmueble, c = d.calculo, z = d.zona;
  const contactos = (await api('contactos', {})).contactos; const po = Object.fromEntries(contactos.map(x => [x.id, ((x.nombre || '') + ' ' + (x.apellidos || '')).trim()]));
  const fila = t => `<tr class="${t.incluido == 1 && !t.atipico ? '' : 'fuera'}">
    <td><input type="checkbox" data-inc="${t.id}" ${t.incluido == 1 ? 'checked' : ''} title="Usar este testigo"></td>
    <td><b>${esc(t.direccion || '—')}</b><br><small>${esc(t.zona)} · ${esc(L.tipos_inm[t.tipo] || t.tipo)} · ${esc((d.fuentes || FUENTES_DEF)[t.fuente] || t.fuente)} · ${t.tipo_precio === 'cierre' ? 'cierre' : 'oferta'} ${fecha(t.fecha)}${t.enlace ? ` · <a href="${esc(t.enlace)}" target="_blank" rel="noopener">anuncio</a>` : ''}</small>
      ${t.avisos.length ? `<br><small class="venc">${t.avisos.map(esc).join(' · ')}</small>` : ''}</td>
    <td>${eur(t.precio)}<br><small>${t.m2} m²${t.hab ? ' · ' + t.hab + ' hab.' : ''}${t.planta ? ' · pl. ' + esc(t.planta) : ''}</small></td>
    <td>${t.eur_m2.toLocaleString('es-ES')}</td>
    <td title="Superficie ${pct(t.factores.superficie)}, estado ${pct(t.factores.estado)}, planta ${pct(t.factores.planta)}, antigüedad ${pct(t.factores.antiguedad)}, extras ${pct(t.factores.extras)}${t.negociacion ? ', negociación -' + Math.round(t.negociacion * 100) + ' %' : ''}">${pct(t.factor_total * (1 - t.negociacion))}</td>
    <td><b>${t.eur_m2_hom.toLocaleString('es-ES')}</b></td>
    <td><input class="coef" data-coef="${t.id}" value="${t.coef_manual || ''}" placeholder="1,00" title="Coeficiente extra a mano (0,50–1,50), p. ej. 0,95 si es peor por algo que no se ve en los datos"></td>
    <td>${t.atipico || (t.forzado != 1 && t.avisos.some(a => a.startsWith('Poco parecido'))) ? `<button class="btn peq sec" data-forzar="${t.id}">Usar igual</button>` : t.forzado == 1 ? `<button class="btn peq sec" data-noforzar="${t.id}">Quitar forzado</button>` : ''}<button class="btn peq sec" data-quitar="${t.id}" title="Quitar de esta valoración">✕</button></td></tr>`;
  app.innerHTML = `<div class="ficha-cab"><h1>Valoración · ${esc(s.ref)} ${esc(L.tipos_inm[s.tipo] || '')} en ${esc(s.zona || '—')}</h1><span class="eti ${v.estado === 'emitida' ? 'e-cerrado' : ''}">${v.estado === 'emitida' ? 'Emitida' : 'Borrador'}</span></div>
  <p><a href="#i/${s.id}">← Volver al inmueble</a></p>
  <div class="resultado caja">
    <div><span>Valor de mercado</span><b>${c.valor ? eur(c.valor) : '—'}</b><small>${c.valor ? 'entre ' + eur(c.min) + ' y ' + eur(c.max) : 'Añade testigos y los m² de la vivienda'}</small></div>
    <div><span>€/m² homogeneizado</span><b>${c.eur_m2 ? c.eur_m2.toLocaleString('es-ES') : '—'}</b><small>${z && z.venta ? 'Zona (' + esc(z.nombre) + '): ' + z.venta.toLocaleString('es-ES') + ' €/m²' : ''}</small></div>
    <div><span>Testigos válidos</span><b class="${c.suficiente ? '' : 'venc'}">${c.n} / ${c.minimo}</b><small>${c.suficiente ? 'Informe completo' : 'Faltan ' + (c.minimo - c.n) + ' para el informe completo'}</small></div>
    <div><span>Fiabilidad</span><b>${c.fiabilidad ? FIAB[c.fiabilidad] : '—'}</b><small>${c.cv != null ? 'Dispersión ' + Math.round(c.cv * 100) + ' %' : ''}</small></div>
  </div>
  <div class="acciones"><button class="btn" id="emitir">Emitir informe</button>${v.token ? `<a class="btn sec" target="_blank" href="/crm/informe.php?t=${esc(v.token)}">Ver informe emitido</a><button class="btn sec" id="copiarEnlace">Copiar enlace para el cliente</button>` : ''}
    <a class="btn sec" target="_blank" href="/crm/informe.php?id=${v.id}">Vista previa</a></div>
  <form id="fs" class="caja"><b>La vivienda que valoramos</b>${s.rc ? ` <button type="button" class="btn peq sec" id="catastro">Traer m² y año de Catastro</button>` : ''}
  <div class="rejilla mt">
    <label>Tipo<select name="tipo">${opts(L.tipos_inm, s.tipo)}</select></label>
    <label>Metros (m²)<input name="m2" inputmode="numeric" value="${esc(s.m2)}"></label>
    <label>Año de construcción<input name="ano" inputmode="numeric" value="${esc(s.ano)}"></label>
    <label>Planta<input name="planta" value="${esc(s.planta)}"></label>
    <label>Habitaciones<input name="hab" inputmode="numeric" value="${esc(s.hab)}"></label>
    <label>Baños<input name="banos" inputmode="numeric" value="${esc(s.banos)}"></label>
    <label>Estado<select name="conservacion">${opts(CONS, s.conservacion || 'bueno')}</select></label>
  </div><div class="marcas my">${Object.entries(EXTRAS).map(([k, t]) => `<label><input type="checkbox" name="${k}" ${s[k] == 1 ? 'checked' : ''}> ${t}</label>`).join('')}</div>
  <div class="rejilla">
    <label>Para qué<select name="finalidad">${opts({ venta: 'Venta', alquiler: 'Alquiler', herencia: 'Herencia / reparto', divorcio: 'Divorcio / liquidación', otra: 'Otra' }, v.finalidad)}</select></label>
    <label>Cliente (sale en el informe)<select name="cliente_id">${opts(po, v.cliente_id, 'Sin cliente')}</select></label>
    <label>Descuento de negociación en precios de oferta (%)<input name="negociacion" inputmode="decimal" value="${esc(String(Math.round(v.negociacion * 1000) / 10).replace('.', ','))}"></label>
    <label>Precio de salida recomendado (€)<input name="precio_salida" inputmode="numeric" value="${esc(v.precio_salida)}" placeholder="${c.valor ? Math.min(Math.round(c.valor * 1.04 / 1000) * 1000, c.max) : ''}"></label>
    <label class="ancho">Conclusiones del agente (salen en el informe)<textarea name="conclusiones">${esc(v.conclusiones)}</textarea></label>
  </div><div class="acciones"><button class="btn">Guardar y recalcular</button></div></form>
  <h2>Testigos (${c.filas.length})</h2>
  <div class="tabla"><table class="testigos"><tr><th></th><th>Testigo</th><th>Precio</th><th>€/m²</th><th>Ajuste</th><th>€/m² ajustado</th><th>Coef. a mano</th><th></th></tr>
  ${c.filas.map(fila).join('') || '<tr><td colspan="8" class="vacia">Sin testigos todavía. Añádelos abajo.</td></tr>'}</table></div>
  <p class="nota">Pasa el ratón sobre «Ajuste» para ver el detalle. Los testigos en gris no cuentan (desmarcados o atípicos).</p>
  <div class="acciones"><button class="btn sec" id="abrirBanco">+ De mi banco de testigos y cartera</button><button class="btn sec" id="abrirNuevo">+ Testigo a mano</button><button class="btn sec" id="abrirPegar">+ Pegar de hoja de cálculo</button></div>
  <div id="zonaAnadir"></div>`;

  const sujeto = () => { const x = datosForm($('#fs')); return x; };
  $('#fs').onsubmit = async ev => { ev.preventDefault(); const x = sujeto();
    try { await api('guardar_valoracion', { id: v.id, sujeto: x, negociacion: x.negociacion, precio_salida: x.precio_salida, conclusiones: x.conclusiones, finalidad: x.finalidad, cliente_id: x.cliente_id }); aviso('Recalculado'); fichaValoracion(id); } catch (er) { aviso(er.message, 1); } };
  const cat = $('#catastro'); if (cat) cat.onclick = async () => { try {
      const r = await (await fetch('/api/catastro.php?accion=rc&rc=' + encodeURIComponent(s.rc))).json();
      if (!r.inmueble) throw new Error('Catastro no ha devuelto datos para esa referencia.');
      const f = $('#fs'); if (r.inmueble.m2) f.m2.value = r.inmueble.m2; if (r.inmueble.ano) f.ano.value = r.inmueble.ano; if (r.inmueble.planta && !f.planta.value) f.planta.value = r.inmueble.planta;
      aviso('Datos de Catastro puestos: ' + (r.inmueble.m2 || '?') + ' m² construidos, año ' + (r.inmueble.ano || '?') + '. Pulsa Guardar.'); } catch (er) { aviso(er.message, 1); } };
  app.querySelectorAll('[data-inc]').forEach(b => b.onchange = () => marcar(b.dataset.inc, { incluido: b.checked ? 1 : 0 }));
  app.querySelectorAll('[data-forzar]').forEach(b => b.onclick = () => marcar(b.dataset.forzar, { forzado: 1 }));
  app.querySelectorAll('[data-noforzar]').forEach(b => b.onclick = () => marcar(b.dataset.noforzar, { forzado: 0 }));
  app.querySelectorAll('[data-coef]').forEach(b => b.onchange = () => marcar(b.dataset.coef, { coef_manual: b.value }));
  app.querySelectorAll('[data-quitar]').forEach(b => b.onclick = async () => { await api('quitar_testigo', { valoracion_id: v.id, testigo_id: +b.dataset.quitar }); fichaValoracion(id); });
  async function marcar(tid, cambios) {
    const t = c.filas.find(x => x.id == tid);
    try { await api('marcar_testigo', { valoracion_id: v.id, testigo_id: +tid, incluido: t.incluido, forzado: t.forzado, coef_manual: t.coef_manual || '', motivo: t.motivo || '', ...cambios }); fichaValoracion(id); } catch (er) { aviso(er.message, 1); }
  }
  $('#emitir').onclick = async () => {
    try { let r = await api('emitir_valoracion', { id: v.id });
      if (r.pocos) { if (!confirm(r.error + '\n\n¿Emitirlo igualmente como informe PROVISIONAL?')) return; r = await api('emitir_valoracion', { id: v.id, provisional: 1 }); }
      aviso('Informe emitido'); window.open('/crm/informe.php?t=' + r.token, '_blank'); fichaValoracion(id);
    } catch (er) { aviso(er.message, 1); } };
  const ce = $('#copiarEnlace'); if (ce) ce.onclick = async () => { const u = location.origin + '/crm/informe.php?t=' + v.token; try { await navigator.clipboard.writeText(u); aviso('Enlace copiado. Pégalo en un WhatsApp o correo al cliente.'); } catch { prompt('Copia este enlace:', u); } };
  const zona = $('#zonaAnadir');
  $('#abrirNuevo').onclick = () => { zona.innerHTML = `<form class="caja" id="ft"><b>Testigo nuevo</b>${formTestigo({ zona: s.zona, tipo: s.tipo })}<div class="acciones"><button class="btn">Añadir</button></div></form>`;
    $('#ft').onsubmit = async ev => { ev.preventDefault(); try { await api('testigo', { valoracion_id: v.id, datos: datosForm(ev.target) }); aviso('Testigo añadido'); fichaValoracion(id); } catch (er) { aviso(er.message, 1); } }; zona.scrollIntoView(); };
  $('#abrirPegar').onclick = () => { zona.innerHTML = `<form class="caja" id="fp"><b>Pegar testigos de una hoja de cálculo</b>
    <p class="nota">Copia en Excel o Google Sheets las filas con su primera fila de títulos y pégalas aquí. Columnas que entiendo: <b>precio</b> y <b>m2</b> (obligatorias), direccion, zona, tipo, hab, banos, planta, ascensor, garaje, terraza, piscina, trastero, exterior, estado, año, fecha, oferta/cierre, fuente, enlace, notas. En las columnas de sí/no vale «sí» o «x».</p>
    <textarea name="texto" rows="8" placeholder="direccion&#9;zona&#9;precio&#9;m2&#9;hab&#10;Calle Real&#9;Bargas&#9;165000&#9;120&#9;3"></textarea><div class="acciones"><button class="btn">Añadir testigos</button></div></form>`;
    $('#fp').onsubmit = async ev => { ev.preventDefault(); try { const r = await api('pegar_testigos', { valoracion_id: v.id, texto: ev.target.texto.value }); aviso(r.n + ' testigos añadidos' + (r.avisos.length ? '. Revisa: ' + r.avisos.join(' · ') : ''), r.avisos.length > 0); fichaValoracion(id); } catch (er) { aviso(er.message, 1); } }; zona.scrollIntoView(); };
  $('#abrirBanco').onclick = async () => {
    const pintar = async q => { const r = await api('banco_testigos', { valoracion_id: v.id, q });
      $('#bancoL').innerHTML = r.testigos.map(t => `<label class="fila"><input type="checkbox" value="${t.id}"><span class="q"><b>${esc(t.direccion || '—')} · ${eur(t.precio)}</b><small>${esc(t.zona)} · ${t.m2} m² · ${Math.round(t.precio / t.m2).toLocaleString('es-ES')} €/m² · ${esc(r.fuentes[t.fuente] || t.fuente)} · ${fecha(t.fecha)}</small></span></label>`).join('') || '<p class="vacia">No hay testigos guardados de esa zona. Prueba con otra palabra o añádelos.</p>'; };
    zona.innerHTML = `<div class="caja"><b>Banco de testigos</b> <span class="nota">(todos los que habéis guardado y vuestra cartera con precio)</span>
      <div class="barra mt"><input id="bancoQ" type="search" placeholder="Zona o calle" value="${esc(s.zona)}"></div><div class="lista" id="bancoL"><p class="vacia">Buscando…</p></div>
      <div class="acciones"><button class="btn" id="bancoOk">Añadir los marcados</button></div></div>`;
    let tt; $('#bancoQ').oninput = e => { clearTimeout(tt); tt = setTimeout(() => pintar(e.target.value), 250); };
    $('#bancoOk').onclick = async () => { const ids = [...zona.querySelectorAll('#bancoL input:checked')].map(x => +x.value); if (!ids.length) return aviso('Marca al menos uno', 1);
      await api('anadir_testigos', { valoracion_id: v.id, ids }); aviso(ids.length + ' testigos añadidos'); fichaValoracion(id); };
    pintar(s.zona); zona.scrollIntoView(); };
}

// ---------- captura de anuncios (botón «Añadir como testigo» desde Idealista / Fotocasa) ----------
function leerAnuncio(d) {
  const t = String(d.texto || ''), ti = String(d.titulo || ''), todo = ti + '\n' + t, low = todo.toLowerCase();
  const num = s => s ? +String(s).replace(/\./g, '').replace(',', '.') : '';
  const m = (re, txt = todo) => { const x = txt.match(re); return x ? x[1] : ''; };
  const precio = num(m(/(\d{1,3}(?:\.\d{3})+|\d{4,7})\s*€(?!\s*\/\s*m)/));
  const m2 = num(m(/(\d{2,4}(?:,\d+)?)\s*m²\s*(?:construidos)?/i));
  const tipo = /ático|atico/i.test(ti) ? 'atico' : /dúplex|duplex/i.test(ti) ? 'duplex' : /estudio/i.test(ti) ? 'estudio' : /adosad/i.test(ti) ? 'adosado' : /chalet|casa|unifamiliar|villa/i.test(ti) ? 'chalet' : /local/i.test(ti) ? 'local' : 'piso';
  const pl = m(/planta\s+(\d{1,2})\s*ª/i) || (/\bbajo\b|planta baja/i.test(low) ? 'Bj' : '');
  const cons = /para reformar|a reformar/.test(low) ? 'reformar' : /obra nueva|a estrenar/.test(low) ? 'nuevo' : /reformad/.test(low) ? 'reformado' : 'bueno';
  const sitio = /fotocasa/i.test(d.url || '') ? 'Fotocasa' : /idealista/i.test(d.url || '') ? 'Idealista' : 'portal';
  const lugar = ti.replace(/^.*?\ben (venta|alquiler)\b\s*(en)?\s*/i, '').trim();
  const partes = lugar.split(',').map(x => x.trim()).filter(Boolean);
  return { fuente: 'portal', tipo_precio: 'oferta', fecha: hoy(), tipo, precio, m2, hab: num(m(/(\d{1,2})\s*(?:hab\.|habitaci|dormitorio)/i)), banos: num(m(/(\d{1,2})\s*baño/i)),
    planta: pl, ascensor: /con ascensor/.test(low) ? 1 : 0, garaje: /plaza de garaje|garaje incluido|con garaje/.test(low) ? 1 : 0, terraza: /terraza/.test(low) ? 1 : 0,
    piscina: /piscina/.test(low) ? 1 : 0, trastero: /trastero/.test(low) ? 1 : 0, exterior: /\binterior\b/.test(low) && !/\bexterior\b/.test(low) ? 0 : 1, conservacion: cons,
    ano: num(m(/construido en\s+(\d{4})/i)), direccion: partes[0] || '', zona: partes.length >= 3 ? partes[partes.length - 2] : (partes[1] || ''),
    enlace: String(d.url || '').split('?')[0], notas: 'Anuncio de ' + sitio };
}

async function captura(b64) {
  if (!L) await cargarListas();
  let d = {}; try { d = JSON.parse(decodeURIComponent(escape(atob(decodeURIComponent(b64))))); } catch { app.innerHTML = '<p class="error">No he podido leer el anuncio. Vuelve a pulsar el botón en la página del anuncio.</p>'; return; }
  const t = leerAnuncio(d); const vals = (await api('valoraciones', {})).valoraciones.filter(v => v.estado !== 'emitida');
  app.innerHTML = `<h1>Añadir testigo desde ${esc(t.notas.replace('Anuncio de ', ''))}</h1><p class="nota">He leído el anuncio. <b>Revisa los datos</b> (sobre todo precio, metros y planta) antes de guardar.</p>
  <form class="caja" id="ft">${formTestigo(t)}<label class="mt">Añadirlo también a la valoración<select name="valoracion_id">${opts(Object.fromEntries(vals.map(v => [v.id, (v.ref || '') + ' · ' + (v.zona || v.direccion || '')])), '', 'Solo al banco de testigos')}</select></label>
  <div class="acciones"><button class="btn">Guardar testigo</button></div></form>`;
  $('#ft').onsubmit = async ev => { ev.preventDefault(); const x = datosForm(ev.target); const vid = +x.valoracion_id || 0; delete x.valoracion_id;
    try { await api('testigo', { valoracion_id: vid, datos: x }); aviso('Testigo guardado'); history.replaceState(null, '', '#panel'); if (vid) location.hash = '#v/' + vid; else { app.innerHTML = '<div class="caja"><b>Testigo guardado en el banco.</b> Ya puedes cerrar esta pestaña y seguir en el portal.</div>'; } } catch (er) { aviso(er.message, 1); } };
}

function marcador() {
  const js = `(()=>{const q=s=>(document.querySelector(s)||{}).innerText||'';const d={url:location.href,titulo:q('h1')||document.title,texto:(q('main')||document.body.innerText).slice(0,6000)};window.open('${location.origin}/crm/#captura/'+encodeURIComponent(btoa(unescape(encodeURIComponent(JSON.stringify(d))))),'_blank')})()`;
  return 'javascript:' + encodeURIComponent(js);
}
