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
  document.querySelectorAll('#menu a').forEach(a => a.classList.toggle('on', a.dataset.v === v || (v === 'c' && a.dataset.v === 'contactos') || (v === 'i' && a.dataset.v === 'inmuebles')));
  window.scrollTo(0, 0);
  const f = { panel, contactos, c: () => fichaContacto(id), inmuebles, i: () => fichaInmueble(id), tareas, equipo }[v] || panel;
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
  <div><h2>Compradores que encajan (${d.cruces.length})</h2><div class="lista">${d.cruces.map(filaContacto).join('') || '<p class="vacia">Ningún comprador activo encaja ahora mismo.</p>'}</div>
  <p class="nota">Encaja si coincide la operación, el precio cabe en su presupuesto (+5 %), tiene las habitaciones que pide y está en una de sus zonas.</p></div></div>`;
  $('#editar').onclick = () => formInmueble(i);
  engancharActividad({ inmueble_id: i.id, contacto_id: '' }); enganchar();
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
  <div class="acciones"><button class="btn mal" id="salir">Salir del CRM</button></div>`;
  $('#fk').onsubmit = async ev => { ev.preventDefault(); try { await api('clave', datosForm(ev.target)); ev.target.reset(); aviso('Contraseña cambiada'); } catch (er) { aviso(er.message, 1); } };
  $('#salir').onclick = async () => { await api('salir'); YO = null; location.hash = ''; pintarEntrar(false); };
  app.querySelectorAll('[data-u]').forEach(b => b.onclick = async () => { const u = d.usuarios.find(x => x.id == b.dataset.u);
    try { await api('guardar_usuario', { id: u.id, nombre: u.nombre, rol: u.rol, activo: +b.dataset.a }); aviso('Hecho'); equipo(); } catch (er) { aviso(er.message, 1); } });
  const fu = $('#fu'); if (fu) fu.onsubmit = async ev => { ev.preventDefault(); try { await api('guardar_usuario', datosForm(ev.target)); aviso('Alta hecha'); equipo(); } catch (er) { aviso(er.message, 1); } };
  const rg = $('#reg'); if (rg) rg.onclick = async () => { const r = await api('registro');
    $('#regl').innerHTML = `<table><tr><th>Cuándo</th><th>Quién</th><th>Qué</th><th>IP</th></tr>${r.registro.map(x => `<tr><td>${fecha(x.momento)} ${esc((x.momento || '').slice(11, 16))}</td><td>${esc(x.nombre || '—')}</td><td>${esc(x.accion)} ${esc(x.detalle || '')}</td><td>${esc(x.ip)}</td></tr>`).join('')}</table>`; };
}

inicio();
