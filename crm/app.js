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
    if (e.usuario && !location.hash.startsWith('#clave/')) { YO = e.usuario; return arrancar(); }
    pintarEntrar(!e.hay_usuarios);
  } catch (er) { app.innerHTML = `<div class="entrar"><p class="error">${esc(er.message)}</p></div>`; }
}

const campoClave = (n, t, ac) => `<label>${t}<span class="clave"><input name="${n}" type="password" required autocomplete="${ac}"${ac === 'new-password' ? ' minlength="10"' : ''}><button type="button" class="ojo" aria-label="Ver la contraseña" title="Ver la contraseña">👁</button></span></label>`;
function engancharOjos() { app.querySelectorAll('.ojo').forEach(b => b.onclick = () => { const i = b.previousElementSibling, v = i.type === 'password'; i.type = v ? 'text' : 'password'; b.classList.toggle('on', v); b.setAttribute('aria-label', v ? 'Ocultar la contraseña' : 'Ver la contraseña'); }); }
function pintarEntrar(alta) {
  $('#menu').hidden = true; $('#yo').textContent = ''; document.body.classList.add('fuera-crm');
  const nueva = (location.hash.match(/^#clave\/([a-f0-9]{64})$/) || [])[1];
  if (nueva) return pintarNueva(nueva);
  app.innerHTML = alta ? `<form class="entrar" id="f"><p class="ap">Área privada</p><h1>Primer acceso</h1>
    <p class="nota">Crea tu cuenta de Dirección. Necesitas el código de primer acceso que te dio Claude (solo vale una vez).</p>
    <label>Código de primer acceso<input name="codigo" required autocomplete="off" autocapitalize="characters" placeholder="XXXX-XXXX-XXXX-XXXX"></label>
    <label>Tu nombre<input name="nombre" required autocomplete="name"></label>
    <label>Tu correo<input name="email" type="email" required autocomplete="username"></label>
    ${campoClave('clave', 'Contraseña (mínimo 10, con letras y números)', 'new-password')}
    <p class="error" id="err"></p><button class="btn">Crear mi cuenta</button></form>`
    : `<form class="entrar" id="f"><h1>Área privada</h1><p class="nota">Solo para el equipo de Inmobiliaria de Toledo.</p>
    <label>Correo<input name="email" type="email" required autocomplete="username"></label>
    ${campoClave('clave', 'Contraseña', 'current-password')}
    <div class="marcas"><label><input type="checkbox" name="recordar"> Mantener conectado (30 días en este equipo)</label></div>
    <p class="error" id="err"></p><button class="btn">Entrar</button>
    <p><button type="button" class="enlace" id="olvido">Recuperar contraseña</button></p></form>`;
  engancharOjos();
  const o = $('#olvido'); if (o) o.onclick = pintarOlvido;
  $('#f').onsubmit = async ev => {
    ev.preventDefault(); const b = ev.target.querySelector('button.btn'); b.disabled = true; $('#err').textContent = '';
    try { await api(alta ? 'alta' : 'entrar', datosForm(ev.target)); const e = await api('estado'); YO = e.usuario; arrancar(); }
    catch (er) { $('#err').textContent = er.message; b.disabled = false; }
  };
}
function pintarOlvido() {
  app.innerHTML = `<form class="entrar" id="f"><p class="ap">Área privada</p><h1>Recuperar contraseña</h1><p class="nota">Te mandamos un enlace a tu correo para poner una nueva. Vale una hora.</p>
    <label>Correo<input name="email" type="email" required autocomplete="username"></label><p class="error" id="err"></p><button class="btn">Enviar enlace</button> <button type="button" class="enlace" id="volver">Volver</button></form>`;
  $('#volver').onclick = () => pintarEntrar();
  $('#f').onsubmit = async ev => { ev.preventDefault(); try { await api('olvido', datosForm(ev.target)); ev.target.innerHTML = '<h1>Mira tu correo</h1><p>Si ese correo tiene acceso al CRM, te llegará un enlace en unos minutos. Mira también en «no deseado».</p>'; } catch (er) { $('#err').textContent = er.message; } };
}
function pintarNueva(token) {
  app.innerHTML = `<form class="entrar" id="f"><p class="ap">Área privada</p><h1>Contraseña nueva</h1>${campoClave('clave', 'Contraseña nueva (mínimo 10, con letras y números)', 'new-password')}<p class="error" id="err"></p><button class="btn">Guardar</button></form>`;
  engancharOjos();
  $('#f').onsubmit = async ev => { ev.preventDefault(); try { await api('clave_nueva', { token, clave: ev.target.clave.value }); history.replaceState(null, '', '/area-privada/'); aviso('Contraseña cambiada. Ya puedes entrar.'); pintarEntrar(); } catch (er) { $('#err').textContent = er.message; } };
}

async function arrancar() {
  document.body.classList.remove('fuera-crm'); $('#menu').hidden = false; $('#yo').textContent = YO.nombre;
  if (!location.hash || location.hash.startsWith('#clave/')) location.hash = '#panel';
  window.onhashchange = ruta; ruta();
}

function ruta() {
  const h = location.hash.slice(1) || 'panel', [v, id] = h.split('/');
  document.querySelectorAll('#menu a').forEach(a => a.classList.toggle('on', a.dataset.v === v || (v === 'c' && a.dataset.v === 'contactos') || ((v === 'i' || v === 'v') && a.dataset.v === 'inmuebles')));
  window.scrollTo(0, 0);
  const f = { panel, contactos, c: () => fichaContacto(id), inmuebles, i: () => fichaInmueble(id), v: () => fichaValoracion(id), captura: () => captura(h.slice('captura/'.length)), tareas, equipo, mercado, captacion: () => proceso('vendedor'), compradores: () => proceso('comprador'), agenda, facturacion, marketing: () => marketing(id) }[v] || panel;
  Promise.resolve(f()).catch(er => { app.innerHTML = `<p class="error">${esc(er.message)}</p>`; });
}

// ---------- panel ----------
async function panel() {
  const d = await api('panel'); L = d.listas; YO = d.usuario; ponerNivel();
  const c = d.cifras;
  const cif = (n, t, href, cl = '') => `<div class="cifra ${cl}" data-h="${href}"><b>${n}</b><span>${t}</span></div>`;
  const hh = new Date().getHours(), saludo = hh < 6 ? 'Buenas noches' : hh < 14 ? 'Buenos días' : hh < 21 ? 'Buenas tardes' : 'Buenas noches';
  app.innerHTML = `<h1>${saludo}, ${esc(YO.nombre.split(' ')[0])}</h1>
  ${d.importados ? `<div class="caja"><b>${d.importados}</b> contacto(s) nuevo(s) llegados por la web desde la última vez. Ya están en tu lista.</div>` : ''}
  <div id="guia"><p class="nota">Preparando tu día…</p></div>
  <details class="resumen"><summary>Resumen de la oficina</summary>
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
  <div><h2>Últimos contactos</h2><div class="lista">${d.recientes.map(filaContacto).join('') || '<p class="vacia">Todavía no hay contactos.</p>'}</div></div></div></details>`;
  guia();
  app.querySelectorAll('[data-h]').forEach(x => x.onclick = () => { const [v, f] = x.dataset.h.slice(1).split('/'); sessionStorage.setItem('filtro-' + v, f || ''); location.hash = '#' + v; if (v === location.hash.slice(1)) ruta(); });
  enganchar();
}

// ---------- «Tu día, paso a paso»: una tarjeta cada vez; el sistema dice qué hacer, qué decir y programa lo siguiente ----------
let GUIA = null, GUIA_I = 0;
async function guia(r) {
  try { GUIA = r || await api('guia'); } catch (er) { $('#guia').innerHTML = '<p class="error">' + esc(er.message) + '</p>'; return; }
  GUIA_I = 0; pintarGuia();
}
function pintarGuia() {
  const g = GUIA, P = g.pasos, el = $('#guia'); if (!el) return;
  const total = P.length + g.hechos_hoy;
  const barra = `<div class="g-prog"><div data-w="${total ? Math.round(g.hechos_hoy / total * 100) : 100}"></div></div><p class="g-cont"><b>${g.hechos_hoy}</b> hechos hoy · <b>${P.length}</b> por hacer</p>`;
  if (!P.length) { el.innerHTML = `<section class="g-card ok"><h2>🎉 Lo tienes todo al día</h2><p>No hay nada pendiente ahora mismo. Buen momento para buscar testigos o captar en tu zona.</p>${barra}</section>`; el.querySelectorAll('[data-w]').forEach(b => b.style.width = b.dataset.w + '%'); return; }
  const x = P[Math.min(GUIA_I, P.length - 1)];
  const R = g.resultados;
  el.innerHTML = `<section class="g-card ${x.aplazado ? 'aplazado' : ''}">
    <div class="g-top"><span class="g-paso">Paso ${GUIA_I + 1} de ${P.length}</span>${barra}</div>
    <h2><span class="g-ico">${x.icono}</span> ${esc(x.titulo)}</h2>
    ${x.fase ? `<span class="eti">${esc(x.fase)}</span>` : ''}<p class="g-porque">${esc(x.porque)}</p>
    ${x.guion ? `<div class="g-guion"><small>${x.anuncio_url ? 'Mensaje para el formulario del anuncio' : 'Qué decir'}</small><p>${esc(x.guion)}</p><button class="btn peq sec" id="gCopia">Copiar</button></div>` : ''}
    <div class="g-acc">
      ${x.telefono ? `<a class="btn grande ${x.mensaje ? 'sec' : ''}" href="tel:${esc(tel(x.telefono))}">📞 Llamar ${esc(x.telefono)}</a>` : ''}
      ${x.telefono && x.whatsapp ? `<a class="btn grande ${x.mensaje ? 'bien' : 'sec'}" target="_blank" rel="noopener" href="https://wa.me/${wa(x.telefono)}?text=${encodeURIComponent(x.guion || '')}">💬 WhatsApp</a>` : ''}
      ${x.telefono && !x.whatsapp ? `<span class="nota">WhatsApp: este cliente aún no ha dado permiso. Llámale.</span>` : ''}
      ${x.anuncio_url ? `<a class="btn grande" target="_blank" rel="noopener" href="${esc(x.anuncio_url)}">Abrir el anuncio y escribirle</a>` : ''}
      ${x.enlace ? `<a class="btn grande" href="${esc(x.enlace)}">Abrir y hacerlo ahora</a>` : x.contacto_id ? `<a class="btn peq sec" href="#c/${x.contacto_id}">Ver ficha</a>` : ''}
    </div>
    <label class="g-nota">Nota (opcional)<input id="gNota" placeholder="Ej.: prefiere que le llamen por la tarde"></label>
    ${x.clave.startsWith('proc:') && x.resultados.includes('cita') ? '<label class="g-nota">Si cierras visita, día y hora<input type="datetime-local" id="gCita"></label>' : ''}
    <p class="g-preg">¿Qué ha pasado?</p>
    <div class="g-res">${x.resultados.map(k => `<button class="btn ${k === 'luego' ? 'sec' : ['no_interesa', 'no_escribir', 'de_momento_no', 'no_visita', 'cancelada'].includes(k) ? 'g-no' : ['cita', 'interesa', 'si', 'enviado', 'senal', 'senal_aceptada', 'segunda', 'visita_hecha', 'escriturado', 'si_busca'].includes(k) ? 'bien' : ''}" data-res="${k}">${esc(R[k])}</button>`).join('')}</div>
    ${P.length > 1 ? `<details class="g-sig"><summary>Después: ${P.slice(GUIA_I + 1, GUIA_I + 4).map(y => esc(y.titulo)).join(' · ')}${P.length - GUIA_I > 4 ? '…' : ''}</summary>
      <ol>${P.map((y, i) => `<li class="${i === GUIA_I ? 'act' : ''}" data-ir="${i}">${y.icono} ${esc(y.titulo)}${y.aplazado ? ' <small>(aplazado)</small>' : ''}</li>`).join('')}</ol></details>` : ''}
  </section>`;
  el.querySelectorAll('[data-w]').forEach(b => b.style.width = b.dataset.w + '%'); // por CSP, sin estilos en línea
  const cp = $('#gCopia'); if (cp) cp.onclick = async () => { try { await navigator.clipboard.writeText(x.guion); aviso('Copiado'); } catch { aviso('No he podido copiar', 1); } };
  el.querySelectorAll('[data-res]').forEach(b => b.onclick = async () => {
    try { const r = await api('guia_resultado', { clave: x.clave, resultado: b.dataset.res, nota: $('#gNota').value, fecha: $('#gCita')?.value || '' }); aviso(r.mensaje); GUIA = r; GUIA_I = 0; pintarGuia(); } catch (er) { aviso(er.message, 1); } });
  el.querySelectorAll('[data-ir]').forEach(li => li.onclick = () => { GUIA_I = +li.dataset.ir; pintarGuia(); el.scrollIntoView({ behavior: 'smooth' }); });
}

function listaPend(l) {
  if (!l.length) return '<div class="lista"><p class="vacia">Nada pendiente. 👍</p></div>';
  return '<div class="lista">' + l.map(p => `<div class="fila" data-c="${p.contacto_id || ''}" data-i="${p.inmueble_id || ''}">
    <div class="q"><b>${esc(p.texto || 'Seguimiento')}</b><small>${p.nombre != null ? nom(p) : ''}${p.ref ? ' · ' + esc(p.ref) : ''}${p.telefono ? ' · ' + esc(p.telefono) : ''}</small></div>
    <div class="d ${p.vencida ? 'venc' : ''}">${fecha(p.fecha)}<br>
      ${p.de === 'proceso' ? '<small>del proceso</small>' : `<button class="btn peq sec" data-hecho="${p.de}:${p.de === 'tarea' ? p.id : p.contacto_id}">Hecho</button>`}</div></div>`).join('') + '</div>';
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

async function cargarListas() { const d = await api('panel'); L = d.listas; YO = d.usuario; ponerNivel(); }
const puedo = p => !!(YO && YO.permisos && YO.permisos[p]);
function ponerNivel() { $('#yo').textContent = YO.nombre + ' · ' + (L.roles[YO.rol] || YO.rol); document.querySelectorAll('#menu [data-p]').forEach(a => a.hidden = !puedo(a.dataset.p)); }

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
  ${d.procesos.map(cajaProceso).join('')}${actividadForm()}
  <h2>Historial</h2>${historia(d.actividades)}
  </div><div>
  ${c.tipo === 'vendedor' || c.tipo === 'propietario_alquiler' || d.inmuebles.length ? `<h2>Sus inmuebles</h2><div class="lista">${d.inmuebles.map(filaInmueble).join('') || '<p class="vacia">Ninguno todavía.</p>'}</div>
  <p><a class="btn peq" href="#i/nuevo" id="nuevoInm">+ Inmueble de este propietario</a></p>` : ''}
  ${buscaComprador ? `<h2>Inmuebles que le encajan (${d.cruces.length})</h2><div class="lista">${d.cruces.map(filaInmueble).join('') || '<p class="vacia">Ahora mismo ninguno de la cartera encaja. Cuando entre uno, saldrá aquí.</p>'}</div>` : ''}
  </div></div>`;
  $('#editar').onclick = () => formContacto(c);
  const ni = $('#nuevoInm'); if (ni) ni.onclick = () => sessionStorage.setItem('prop-nuevo', c.id);
  engancharActividad({ contacto_id: c.id }); enganchar(); engancharProceso();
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
  ${c.id && puedo('contactos_borrar') ? '<button type="button" class="btn mal" id="borrar">Borrar contacto</button>' : ''}</div></form>`;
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
    ${cajaPublicar(i, d.publicacion)}${actividadForm()}<h2>Historial</h2>${historia(d.actividades)}</div>
  <div>${i.operacion === 'venta' ? await valoracionesDe(i.id) : ''}<h2>Compradores que encajan (${d.cruces.length})</h2><div class="lista">${d.cruces.map(filaContacto).join('') || '<p class="vacia">Ningún comprador activo encaja ahora mismo.</p>'}</div>
  <p class="nota">Encaja si coincide la operación, el precio cabe en su presupuesto (+5 %), tiene las habitaciones que pide y está en una de sus zonas.</p></div></div>`;
  $('#editar').onclick = () => formInmueble(i);
  engancharActividad({ inmueble_id: i.id, contacto_id: '' }); enganchar(); engancharValoraciones(i.id); engancharPublicar(i, d.publicacion);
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
  <label>Certificado energético<select name="certificado">${opts({ tramite: 'En trámite', exento: 'Exento', A: 'A', B: 'B', C: 'C', D: 'D', E: 'E', F: 'F', G: 'G' }, i.certificado, 'Falta')}</select></label>
  <label>Propietario<select name="propietario_id">${opts(po, i.propietario_id, 'Sin propietario')}</select></label>
  <label>Responsable<select name="responsable">${opts(L.usuarios, i.responsable, 'Sin asignar')}</select></label>
  <label>Honorarios<input name="comision" value="${esc(i.comision)}" placeholder="Ej.: 3 % + IVA"></label>
  <label>Fin del encargo<input type="date" name="fin_encargo" value="${esc(i.fin_encargo)}"></label>
  </div><div class="marcas my">${ch('exclusiva', '<b>En exclusiva</b>')}${ch('ascensor', 'Ascensor')}${ch('garaje', 'Garaje')}${ch('terraza', 'Terraza')}${ch('piscina', 'Piscina')}${ch('trastero', 'Trastero')}${ch('exterior', 'Exterior')}</div>
  <label>Descripción<textarea name="descripcion">${esc(i.descripcion)}</textarea></label>
  <p class="error" id="err"></p><div class="acciones"><button class="btn">Guardar</button><a class="btn sec" href="${i.id ? '#i/' + i.id : '#inmuebles'}">Cancelar</a>
  ${i.id && puedo('inmuebles_borrar') ? '<button type="button" class="btn mal" id="borrar">Borrar inmueble</button>' : ''}</div></form>`;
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
  if (!L) await cargarListas();
  const d = await api('usuarios'); const DN = ['', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];
  const rolesMios = Object.fromEntries(Object.entries(d.roles).filter(([k], n) => d.direccion || n > d.mi_nivel));
  const gestiono = u => d.gestiona && u.id !== d.yo && (d.direccion || Object.keys(d.roles).indexOf(u.rol) > d.mi_nivel);
  app.innerHTML = `<h1>Equipo y permisos</h1>
  ${d.gestiona ? `<form id="fu" class="caja"><b>Dar de alta a una persona</b><div class="rejilla mt">
    <label>Nombre<input name="nombre" required></label><label>Correo<input name="email" type="email" required></label>
    <label>Nivel<select name="rol">${opts(rolesMios, 'comercial')}</select></label>
    ${campoClave('clave', 'Contraseña inicial (10+, letras y números; dásela en persona)', 'new-password')}</div>
    <div class="acciones"><button class="btn">Dar de alta</button></div></form>` : ''}
  <h2>Personas con acceso</h2><div class="tabla"><table><tr><th>Nombre</th><th>Correo</th><th>Nivel</th><th>Último acceso</th><th></th></tr>
  ${d.usuarios.map(u => `<tr><td>${esc(u.nombre)}</td><td>${esc(u.email)}</td><td>${gestiono(u) ? `<select data-nivel="${u.id}">${opts(rolesMios, u.rol)}</select>` : esc(d.roles[u.rol] || u.rol)}</td><td>${fecha(u.ultimo) || '—'}</td>
    <td>${gestiono(u) ? `<button class="btn peq sec" data-u="${u.id}" data-a="${u.activo ? 0 : 1}">${u.activo ? 'Quitar acceso' : 'Dar acceso'}</button>` : u.activo ? '' : 'Sin acceso'}</td></tr>`).join('')}</table></div>
  ${d.permisos ? `<h2>Qué puede ver y hacer cada nivel</h2><p class="nota">Marca o desmarca: se guarda al momento. Dirección lo puede todo siempre.</p><div class="tabla"><table class="permisos"><tr><th>Permiso</th>${Object.entries(d.roles).map(([k, v]) => `<th>${esc(v)}</th>`).join('')}</tr>
    ${Object.entries(d.permisos).map(([k, x], n, l) => `${!n || l[n - 1][1][0] !== x[0] ? `<tr class="grupo"><td colspan="5">${esc(x[0])}</td></tr>` : ''}<tr><td>${esc(x[1])}</td>${Object.keys(d.roles).map(ro => `<td><input type="checkbox" aria-label="${esc(d.roles[ro])}: ${esc(x[1])}" data-perm="${ro}:${k}" ${+d.matriz[ro][k] ? 'checked' : ''} ${ro === 'direccion' ? 'disabled' : ''}></td>`).join('')}</tr>`).join('')}</table></div>` : ''}
  ${d.agenda ? `<form id="fag" class="caja mt"><b>Horario de visitas</b><p class="nota">Con esto el cliente elige día y hora en su enlace. Sin horario, pide mañana o tarde y le llamáis.</p>
    ${[1, 2, 3, 4, 5, 6, 7].map(n => { const t = d.agenda.dias[n] || []; return `<div class="horario"><span>${DN[n]}</span>${[0, 1].map(k => `<input type="time" aria-label="${DN[n]}, ${k ? 'tarde' : 'mañana'}, desde" data-h="${n}:${k}:0" value="${esc(t[k]?.[0] || '')}"> a <input type="time" aria-label="${DN[n]}, ${k ? 'tarde' : 'mañana'}, hasta" data-h="${n}:${k}:1" value="${esc(t[k]?.[1] || '')}">`).join('<i></i>')}</div>`; }).join('')}
    <div class="rejilla mt"><label>Minutos por visita<input name="minutos" inputmode="numeric" value="${d.agenda.minutos}"></label><label>Antelación mínima (horas)<input name="antelacion" inputmode="numeric" value="${d.agenda.antelacion}"></label></div>
    <div class="acciones"><button class="btn">Guardar horario</button></div></form>
    <div class="caja"><b>Dossier con los 20 compromisos</b><p class="nota">Son compromisos por contrato: léelos antes de aprobarlos. Hasta entonces el enlace no se abre a los clientes.</p>
    <p><a class="btn sec" href="/dossier/" target="_blank">Ver el dossier</a> <button class="btn ${d.dossier_ok ? 'mal' : ''}" id="dosOk">${d.dossier_ok ? 'Retirar la aprobación' : 'Aprobar y abrir a los clientes'}</button></p></div>` : ''}
  ${d.portales ? `<div class="caja"><b>Portales donde se publica</b><p>${d.portales.map(p => `<span class="eti">${esc(p.nombre)}</span>${p.clave !== 'web' ? `<button class="enlace" data-portal-act="${esc(p.clave)}" data-a="${p.activo ? 0 : 1}">${p.activo ? 'quitar' : 'activar'}</button>` : ''}`).join(' ')}</p>
    <form id="fpo" class="barra"><input name="nombre" required placeholder="Otro portal, por ejemplo HABITACLIA"><button class="btn">Añadir portal</button></form></div>` : ''}
  <div class="caja"><b>Mi contraseña</b><form id="fk" class="rejilla mt">${campoClave('actual', 'Actual', 'current-password')}${campoClave('nueva', 'Nueva (10+, letras y números)', 'new-password')}<div><button class="btn">Cambiar</button></div></form></div>
  <div class="acciones">${puedo('exportar') ? '<a class="btn sec" href="/crm/api.php?exportar=contactos">Descargar contactos (Excel/CSV)</a><a class="btn sec" href="/crm/api.php?exportar=inmuebles">Descargar inmuebles</a>' : ''}${puedo('registro') ? '<button class="btn sec" id="reg">Ver registro de accesos</button>' : ''}</div><div id="regl"></div>
  <div class="caja mt"><b>Botón «Añadir como testigo» (Idealista y Fotocasa)</b>
    <p class="nota">Arrastra este botón a la barra de marcadores de tu navegador (una sola vez). Cuando estés viendo un anuncio en Idealista o Fotocasa, púlsalo: se abre el CRM con el anuncio leído para que lo revises y lo guardes como testigo.</p>
    <p><a class="btn" id="marcador" href="#">➕ Testigo IT</a></p></div>
  <div class="acciones"><button class="btn mal" id="salir">Salir</button></div>`;
  engancharOjos(); const va = async (f, t) => { try { await f(); aviso(t || 'Hecho'); equipo(); } catch (er) { aviso(er.message, 1); } };
  const mk = $('#marcador'); mk.setAttribute('href', marcador()); mk.onclick = e => { e.preventDefault(); aviso('No lo pulses aquí: arrástralo a la barra de marcadores.'); };
  $('#fk').onsubmit = async ev => { ev.preventDefault(); try { await api('clave', datosForm(ev.target)); ev.target.reset(); aviso('Contraseña cambiada'); } catch (er) { aviso(er.message, 1); } };
  $('#salir').onclick = async () => { await api('salir'); YO = null; L = null; location.hash = ''; pintarEntrar(false); };
  const us = id => d.usuarios.find(x => x.id == id);
  app.querySelectorAll('[data-u]').forEach(b => b.onclick = () => { const u = us(b.dataset.u); va(() => api('guardar_usuario', { id: u.id, nombre: u.nombre, rol: u.rol, activo: +b.dataset.a })); });
  app.querySelectorAll('[data-nivel]').forEach(b => b.onchange = () => { const u = us(b.dataset.nivel); va(() => api('guardar_usuario', { id: u.id, nombre: u.nombre, rol: b.value, activo: u.activo }), 'Nivel cambiado'); });
  app.querySelectorAll('[data-perm]').forEach(c => c.onchange = async () => { const [rol, permiso] = c.dataset.perm.split(':'); try { await api('guardar_permiso', { rol, permiso, valor: c.checked ? 1 : 0 }); aviso('Guardado'); } catch (er) { c.checked = !c.checked; aviso(er.message, 1); } });
  const fu = $('#fu'); if (fu) fu.onsubmit = ev => { ev.preventDefault(); va(() => api('guardar_usuario', datosForm(ev.target)), 'Alta hecha'); };
  const fa = $('#fag'); if (fa) fa.onsubmit = ev => { ev.preventDefault(); const dias = {}; const h = k => app.querySelector(`[data-h="${k}"]`).value; for (let n = 1; n <= 7; n++) for (const k of [0, 1]) if (h(`${n}:${k}:0`) && h(`${n}:${k}:1`)) (dias[n] ||= []).push([h(`${n}:${k}:0`), h(`${n}:${k}:1`)]); va(() => api('guardar_agenda', { dias, minutos: fa.minutos.value, antelacion: fa.antelacion.value }), 'Horario guardado'); };
  const dk = $('#dosOk'); if (dk) dk.onclick = () => { if (d.dossier_ok || confirm('¿Has leído los 20 compromisos y los apruebas? Se podrán abrir desde los enlaces que mandéis.')) va(() => api('aprobar_dossier', { valor: d.dossier_ok ? 0 : 1 })); };
  const fp = $('#fpo'); if (fp) fp.onsubmit = ev => { ev.preventDefault(); va(() => api('guardar_portal', datosForm(ev.target)), 'Portal añadido'); };
  app.querySelectorAll('[data-portal-act]').forEach(b => b.onclick = () => va(() => api('guardar_portal', { clave: b.dataset.portalAct, activo: +b.dataset.a })));
  const rg = $('#reg'); if (rg) rg.onclick = async () => { const r = await api('registro');
    $('#regl').innerHTML = `<div class="tabla"><table><tr><th>Cuándo</th><th>Quién</th><th>Qué</th><th>IP</th></tr>${r.registro.map(x => `<tr><td>${fecha(x.momento)} ${esc((x.momento || '').slice(11, 16))}</td><td>${esc(x.nombre || '—')}</td><td>${esc(x.accion)} ${esc(x.detalle || '')}</td><td>${esc(x.ip)}</td></tr>`).join('')}</table></div>`; };
}

// ---------- proceso: captación (propietarios) y compradores ----------
const cuando = f => !f ? '' : f.slice(0, 16) <= new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 16) ? '<b class="venc">Ahora</b>' : fecha(f);
const cajaProceso = x => `<div class="caja proceso"><span class="eti e-nuevo">${esc(x.fase)}</span> <b>${esc(x.que || 'Esperando')}</b> ${cuando(x.proximo)}${x.ref ? ' · ' + esc(x.ref) : ''}
  ${x.respuestas.length ? `<p class="nota">¿Ha contestado algo? Apúntalo aquí y el sistema cambia la fase.</p><div class="acciones">${x.respuestas.includes('cita') ? '<input type="datetime-local" class="pCita" aria-label="Día y hora de la visita">' : ''}${x.respuestas.map(k => `<button class="btn peq sec" data-resp="${x.id}:${k}">${esc(x.nombres[k] || k)}</button>`).join('')}</div>` : ''}</div>`;
function engancharProceso(alFinal) { app.querySelectorAll('[data-resp]').forEach(b => b.onclick = async () => { const [id, respuesta] = b.dataset.resp.split(':');
  try { const r = await api('proceso_respuesta', { id: +id, respuesta, fecha: b.parentElement.querySelector('.pCita')?.value || '' }); aviso(r.mensaje); (alFinal || ruta)(); } catch (er) { aviso(er.message, 1); } }); }
async function proceso(tipo) {
  if (!L) await cargarListas();
  const d = await api('procesos', { tipo }), V = tipo === 'vendedor', F = Object.entries(d.fases);
  const camino = V ? ['entrada', 'gestion_venta', 'en_venta', 'vendido'] : ['informacion', 'visita', 'segunda_visita', 'cierre', 'comprado']; const t0 = d.embudo?.[camino[0]] || 0;
  app.innerHTML = `<h1>${V ? 'Captación' : 'Compradores'}</h1><p class="nota">${V ? 'El secreto de la inmobiliaria: cuantos más inmuebles captemos, más venderemos.' : 'De la primera pregunta al notario.'} Cada persona avanza sola según lo que conteste.</p>
  ${d.embudo ? `<div class="camino">${camino.map((k, n) => `<div><b>${d.embudo[k] || 0}</b><span>${esc(d.fases[k])}</span><small>${n && t0 ? Math.round((d.embudo[k] || 0) / t0 * 100) + ' % de las entradas' : n ? '—' : 'han entrado'}</small></div>`).join('')}</div>` : ''}
  <div class="tablero">${F.map(([k, v]) => { const l = d.procesos.filter(x => x.fase === k); return `<section><h2>${esc(v)} <small>${l.length}</small></h2>${l.map(x => `<div class="ficha-p" data-c="${x.contacto_id}"><b>${nom(x)}</b><small>${esc(x.ref || '')} ${esc(x.zona || '')}${V && x.valor_estimado ? ' · ≈ ' + eur(x.valor_estimado) : ''}${!V && x.precio ? ' · ' + eur(x.precio) : ''}</small>${+x.no_escribir ? '<small class="venc">No quiere mensajes</small>' : x.que ? `<small>${esc(x.que)} · ${cuando(x.proximo)}</small>` : ''}</div>`).join('') || '<p class="vacia">—</p>'}</section>`; }).join('')}</div>`;
  app.querySelectorAll('.ficha-p').forEach(f => f.onclick = () => location.hash = '#c/' + f.dataset.c);
}
async function agenda() {
  const d = await api('agenda'); let dia = '';
  app.innerHTML = `<h1>Agenda de visitas</h1>${d.configurada ? '' : '<div class="avisos">Falta el horario de visitas. Hasta que Dirección lo ponga en Equipo, el cliente pide mañana o tarde y le llamáis para cerrar la hora.</div>'}
  ${d.citas.map(c => { const f = c.inicio.slice(0, 10), h = f !== dia ? `<h2>${new Date(f + 'T12:00').toLocaleDateString('es-ES', { weekday: 'long', day: 'numeric', month: 'long' })}</h2>` : ''; dia = f; return h + `<div class="lista"><div class="fila" data-c="${c.contacto_id}"><div class="q"><b>${c.inicio.slice(11, 16)} · ${nom(c)}</b><small>${esc(c.ref || '')} ${esc(c.direccion || c.zona || '')}${c.quien ? ' · con ' + esc(c.quien) : ''}</small></div><div class="d">${esc(c.telefono || '')}</div></div></div>`; }).join('') || '<div class="lista mt"><p class="vacia">No hay visitas cerradas.</p></div>'}`;
  enganchar();
}
async function facturacion() { if (!L) await cargarListas(); app.innerHTML = puedo('facturacion') ? '<h1>Facturación</h1><div class="caja"><b>En preparación.</b><p class="nota">Aquí irán las facturas de honorarios. Está aparcado hasta que Dirección lo decida.</p></div>' : '<p class="error">Tu nivel no permite ver Facturación.</p>'; }

// ---------- del contrato a publicar ----------
function cajaPublicar(i, d) {
  const listo = !d.falta.length;
  return `<h2>Fotos</h2><div class="fotos">${Array.from({ length: d.fotos }, (_, n) => `<figure><img src="/crm/documento.php?inm=${i.id}&foto=${n + 1}&v=${Date.now()}" alt="Foto ${n + 1}"><figcaption>${n ? `<button class="enlace" data-fport="${n + 1}">portada</button>` : '<b>Portada</b>'}<button class="enlace" data-fborra="${n + 1}">quitar</button></figcaption></figure>`).join('') || '<p class="nota">Sin fotos todavía.</p>'}</div>
  <p class="acciones"><label class="btn sec peq">+ Subir fotos<input type="file" id="fotosInm" accept="image/*" multiple hidden></label><button class="btn sec peq" id="autoc">✨ Completar lo que se pueda (Catastro y descripción)</button></p>
  <h2>Contrato y documentos</h2><div class="caja">${d.documentos.map(x => `<p><a href="/crm/documento.php?id=${x.id}" target="_blank" rel="noopener">${esc(x.nombre)}</a> · ${esc(d.doc_tipos[x.tipo])} · ${fecha(x.creado)} ${puedo('inmuebles_borrar') ? `<button class="enlace" data-dborra="${x.id}">borrar</button>` : ''}</p>`).join('') || '<p class="nota">Al subir el contrato, el inmueble pasa solo a EN VENTA.</p>'}
    <div class="barra"><select id="docTipo" aria-label="Tipo de documento">${opts(d.doc_tipos, 'exclusiva')}</select><label class="btn">Subir PDF o foto<input type="file" id="docF" accept="application/pdf,image/jpeg" hidden></label></div></div>
  <h2>Publicar</h2><div class="caja ${listo ? 'compartir' : ''}">${listo ? '<p class="ok-txt">✔ Ficha completa y contrato subido.</p>' : `<div class="avisos"><b>Para poder publicar falta:</b> ${d.falta.map(esc).join(' · ')}</div>`}
    ${d.portales.map(p => { const x = p.publicado; return `<div class="portal"><b>${esc(p.nombre)}</b><span>${!x ? 'No publicado' : p.clave === 'web' ? `<a href="/inmueble/${esc(i.ref)}/" target="_blank">Publicado: ver el anuncio</a>` : x.enlace ? `<a href="${esc(x.enlace)}" target="_blank" rel="noopener">Publicado: ver el anuncio</a>` : `Pendiente de subir a mano <input data-enl="${esc(p.clave)}" type="url" placeholder="Pega el enlace del anuncio">`}</span>
      <button class="btn peq ${x ? 'mal' : ''}" data-pub="${esc(p.clave)}" data-a="${x ? 0 : 1}" ${!puedo('publicar') || (!x && !listo) ? 'disabled' : ''}>${x ? 'No publicar' : 'Publicar'}</button></div>`; }).join('')}
    <p class="nota">WEB se publica al momento. Los demás portales aún no están conectados: se marcan, se suben a mano y se pega el enlace.</p></div>`;
}
function engancharPublicar(i, d) {
  const va = async f => { try { const r = await f(); aviso(r.mensaje || 'Hecho'); fichaInmueble(i.id); } catch (er) { aviso(er.message, 1); } }; const I = { inmueble_id: i.id };
  const leer = f => new Promise((ok, mal) => { const r = new FileReader(); r.onload = () => ok(r.result); r.onerror = mal; r.readAsDataURL(f); });
  $('#fotosInm').onchange = async ev => { let n = 0; for (const f of ev.target.files) try { aviso('Subiendo foto ' + (++n) + '…'); await api('subir_foto_inm', { ...I, data: await reducir(f) }); } catch (er) { aviso(er.message, 1); break; } fichaInmueble(i.id); };
  $('#autoc').onclick = () => va(() => api('autocompletar', I));
  $('#docF').onchange = ev => { const f = ev.target.files[0]; if (f) va(async () => api('subir_documento', { ...I, tipo: $('#docTipo').value, nombre: f.name, data: await leer(f) })); };
  app.querySelectorAll('[data-fport]').forEach(b => b.onclick = () => va(() => api('portada_foto_inm', { ...I, n: +b.dataset.fport })));
  app.querySelectorAll('[data-fborra]').forEach(b => b.onclick = () => { if (confirm('¿Quitar esta foto?')) va(() => api('borrar_foto_inm', { ...I, n: +b.dataset.fborra })); });
  app.querySelectorAll('[data-dborra]').forEach(b => b.onclick = () => { if (confirm('¿Borrar este documento? No se puede deshacer.')) va(() => api('borrar_documento', { ...I, id: +b.dataset.dborra })); });
  app.querySelectorAll('[data-pub]').forEach(b => b.onclick = () => va(() => api('publicar', { ...I, portal: b.dataset.pub, valor: +b.dataset.a })));
  app.querySelectorAll('[data-enl]').forEach(x => x.onchange = () => va(() => api('enlace_portal', { ...I, portal: x.dataset.enl, enlace: x.value })));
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
  return `${t.descripcion ? `<input type="hidden" name="descripcion" value="${esc(t.descripcion)}">` : ''}<div class="rejilla">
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
      ${t.avisos.length ? `<br><small class="venc">${t.avisos.map(esc).join(' · ')}</small>` : ''}${t.fuente === 'portal' && !/^https?:\/\//.test(t.enlace || '') ? '<br><small class="venc">Sin enlace al anuncio: el cliente no podrá comprobarlo</small>' : ''}</td>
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
  ${tendenciaCaja(d.tendencia, z)}
  ${revisionCaja(d)}
  <div class="acciones"><button class="btn" id="emitir" ${v.revisada_en ? '' : 'disabled title="Primero revisa la vista previa y pulsa «Dar por revisada»"'}>${v.token ? 'Volver a emitir (actualiza el informe del cliente)' : 'Emitir informe'}</button>
    ${v.revisada_en ? '' : '<span class="nota">Para emitir, primero revisa y pulsa «Dar por revisada».</span>'}</div>
  ${v.token ? compartirCaja(v, d.cliente_tel) : ''}
  ${catastroCaja(d.catastro, v, s, z)}
  ${fotosCaja(d.fotos, v)}
  <form id="fs" class="caja"><b>La vivienda que valoramos</b>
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
  engancharCatastro(v, s, id); engancharFotos(v, id); engancharCompartir(v, s, d); engancharRevision(d, id);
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
      aviso('Informe emitido. Ya puedes enviarlo por WhatsApp.'); fichaValoracion(id);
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
// ---------- Informe v2: tendencia, Catastro, fotos y envío ----------
function tendenciaCaja(T, z) {
  if (!T || !T.puntos) return `<div class="caja tend t-est"><b>Tendencia de la zona:</b> sin serie de precios todavía. Cárgala en <a href="#mercado">Mercado</a> (Notariado o informes mensuales) y el informe mostrará si sube, baja o está estable.</div>`;
  if (!T.suficiente) return `<div class="caja tend t-est"><b>Tendencia:</b> solo hay ${Object.keys(T.puntos).length} mes(es) de datos de ${esc(z?.nombre || 'la zona')}. Hacen falta 3. <a href="#mercado">Cargar más meses</a>.</div>`;
  const txt = { sube: '▲ SUBIENDO', baja: '▼ BAJANDO', estable: '▬ ESTABLE' }[T.direccion];
  return `<div class="caja tend t-${T.direccion === 'estable' ? 'est' : T.direccion}"><b>${txt} ${T.racha} ${T.racha === 1 ? 'mes' : 'meses'}</b> en ${esc(z?.nombre || 'la zona')} (${T.var_racha > 0 ? '+' : ''}${String(T.var_racha).replace('.', ',')} %). 3 m: ${fmtPct(T.var3)} · 6 m: ${fmtPct(T.var6)} · 12 m: ${fmtPct(T.var12)}<br><small>${esc(T.fuente)}</small></div>`;
}
const fmtPct = x => x == null ? '—' : (x > 0 ? '+' : '') + String(x).replace('.', ',') + ' %';

function catastroCaja(c, v, s, z) {
  const mun = z && z.clave && !String(z.clave).startsWith('toledo') ? z.nombre : 'TOLEDO';
  const datos = c && c.m2 ? `<div class="rejilla mt"><div><small>Ref. catastral</small><br><b>${esc(c.rc)}</b></div><div><small>Superficie construida</small><br><b>${c.m2} m²</b></div><div><small>Año</small><br><b>${esc(c.ano || '—')}</b></div><div><small>Uso</small><br><b>${esc(c.uso || '—')}</b></div>${c.participacion ? `<div><small>Participación</small><br><b>${esc(c.participacion)} %</b></div>` : ''}${c.mapa ? '<div><small>Plano y foto aérea</small><br><b>✔ en el informe</b></div>' : c.lat ? '<div><small>Plano</small><br><b class="venc">No se pudo descargar; vuelve a buscar</b></div>' : ''}</div>` : '<p class="nota">Sin datos de Catastro todavía. Búscala por dirección o por referencia catastral.</p>';
  return `<div class="caja" id="cajaCat"><b>Catastro</b> <small class="nota">(datos públicos: m² exactos, año, uso, parcela, plano y foto aérea)</small>${datos}
  <div class="rejilla mt"><label>Municipio<input id="catMun" value="${esc(mun)}"></label><label>Calle<input id="catCalle" placeholder="Sin «Calle», p. ej. ALJIBILLO" value=""></label><label>Número<input id="catNum" inputmode="numeric"></label>
  <label>o Ref. catastral<input id="catRc" value="${esc(s.rc || '')}"></label></div>
  <div class="acciones"><button class="btn peq" id="catBuscar" type="button">Buscar en Catastro</button></div><div id="catLista"></div>
  <div class="rejilla mt"><label>Valor catastral (del recibo del IBI que enseñe el cliente)<input id="valCat" inputmode="numeric" value="${esc(v.valor_catastral || '')}" placeholder="No es público: solo lo ve el titular"></label></div></div>`;
}
function engancharCatastro(v, s, id) {
  const traer = async rc => { try { const r = await api('catastro_valoracion', { id: v.id, rc });
      if (r.varios) { $('#catLista').innerHTML = '<p class="nota">Esa referencia tiene varios inmuebles. Elige:</p>' + r.varios.map(x => `<button class="btn peq sec" data-rc="${esc(x.rc)}">${esc(x.rc)} · ${esc(x.uso)} ${x.m2 ? x.m2 + ' m²' : ''}</button>`).join(' '); $('#catLista').querySelectorAll('[data-rc]').forEach(b => b.onclick = () => traer(b.dataset.rc)); return; }
      aviso('Catastro: ' + (r.catastro.m2 || '?') + ' m², año ' + (r.catastro.ano || '?') + '. Guardado y recalculado.'); fichaValoracion(id); } catch (er) { aviso(er.message, 1); } };
  $('#catBuscar').onclick = async () => {
    const rc = $('#catRc').value.trim();
    if (rc.length >= 14 && !$('#catCalle').value.trim()) return traer(rc);
    const q = new URLSearchParams({ accion: 'inmuebles', municipio: $('#catMun').value, calle: $('#catCalle').value, numero: $('#catNum').value });
    try { const r = await (await fetch('/api/catastro.php?' + q)).json();
      if (r.error) throw new Error(r.error === 'no_encontrado' ? 'Catastro no encuentra esa dirección. Prueba sin tildes, sin «Calle» o con la referencia.' : 'Revisa municipio, calle y número.');
      if (r.inmueble) return traer(r.inmueble.rc);
      $('#catLista').innerHTML = '<p class="nota">Elige el piso:</p>' + r.inmuebles.map(x => `<button class="btn peq sec" data-rc="${esc(x.rc)}">${esc([x.escalera && 'Esc. ' + x.escalera, x.planta && 'Pl. ' + x.planta, x.puerta && 'Pta. ' + x.puerta].filter(Boolean).join(' ') || x.rc)} · ${x.m2 || '?'} m²</button>`).join(' ');
      $('#catLista').querySelectorAll('[data-rc]').forEach(b => b.onclick = () => traer(b.dataset.rc));
    } catch (er) { aviso(er.message, 1); } };
  $('#valCat').onchange = async ev => { try { await api('valor_catastral', { id: v.id, valor: ev.target.value }); aviso('Valor catastral guardado'); } catch (er) { aviso(er.message, 1); } };
}

function fotosCaja(fotos, v) {
  return `<div class="caja"><b>Fotos para el informe</b> <small class="nota">(la primera es la portada · máximo 16 · se reducen solas antes de subir)</small>
  <div class="fotos mt">${(fotos || []).map((f, i) => `<figure><img src="/crm/informe.php?id=${v.id}&foto=${esc(f)}" alt="" loading="lazy"><figcaption>${i ? `<button class="btn peq sec" data-portada="${esc(f)}">Portada</button>` : '<b>Portada</b>'} <button class="btn peq sec" data-borrafoto="${esc(f)}">✕</button></figcaption></figure>`).join('') || '<p class="nota">Sin fotos. El informe sale con el plano de Catastro en la portada.</p>'}</div>
  <label class="btn sec mt">+ Subir fotos<input type="file" id="subirFotos" accept="image/*" multiple hidden></label></div>`;
}
function reducir(file) { return new Promise((ok, mal) => { const img = new Image(); img.onload = () => { const k = Math.min(1, 1600 / Math.max(img.width, img.height)); const cv = document.createElement('canvas'); cv.width = Math.round(img.width * k); cv.height = Math.round(img.height * k); cv.getContext('2d').drawImage(img, 0, 0, cv.width, cv.height); URL.revokeObjectURL(img.src); ok(cv.toDataURL('image/jpeg', 0.82)); }; img.onerror = () => mal(new Error('No se puede leer la foto ' + file.name)); img.src = URL.createObjectURL(file); }); }
function engancharFotos(v, id) {
  $('#subirFotos').onchange = async ev => { const fs = [...ev.target.files]; let n = 0;
    for (const f of fs) { try { aviso('Subiendo ' + (++n) + ' de ' + fs.length + '…'); await api('subir_foto', { id: v.id, data: await reducir(f) }); } catch (er) { aviso(er.message, 1); break; } }
    fichaValoracion(id); };
  app.querySelectorAll('[data-borrafoto]').forEach(b => b.onclick = async () => { if (!confirm('¿Quitar esta foto del informe?')) return; await api('borrar_foto', { id: v.id, foto: b.dataset.borrafoto }); fichaValoracion(id); });
  app.querySelectorAll('[data-portada]').forEach(b => b.onclick = async () => { await api('portada_foto', { id: v.id, foto: b.dataset.portada }); fichaValoracion(id); });
}

function compartirCaja(v) {
  const url = location.origin + '/informe/' + v.token + '/';
  return `<div class="caja compartir"><b>Enlace del cliente</b> · ${v.vistas > 0 ? `<span class="eti e-cerrado">Abierto ${v.vistas} ${v.vistas == 1 ? 'vez' : 'veces'} · última ${fecha(v.ultima_vista)}</span>` : '<span class="eti">Aún no lo ha abierto</span>'}
  <div class="acciones mt"><button class="btn" id="enviarWa">Enviar por WhatsApp</button><button class="btn sec" id="copiarEnlace">Copiar enlace</button>
  <a class="btn sec" target="_blank" href="${esc(url)}">Abrir (con fotos)</a><a class="btn sec" target="_blank" href="${esc(url)}sin-fotos/">Abrir (sin fotos)</a></div>
  <p class="nota">Cuando el cliente lo abra por primera vez, se crea una tarea «Llamar: ha abierto su informe». Si pide la visita desde el informe, entra en Contactos con su tarea.</p></div>`;
}
function engancharCompartir(v, s, d) {
  if (!v.token) return;
  const url = location.origin + '/informe/' + v.token + '/';
  const c = d.cliente || {};
  const msg = `Hola${c.nombre ? ' ' + c.nombre : ''}, soy ${YO?.nombre || ''} de Inmobiliaria de Toledo. Aquí tiene el informe de valoración de su vivienda${s.zona ? ' en ' + s.zona : ''}, con las viviendas comparables (puede comprobar cada una) y cómo se están moviendo los precios de la zona:\n${url}\nEl precio puede variar cuando veamos la vivienda. Si quiere, le hacemos una visita sin compromiso y se lo actualizamos.`;
  const b = $('#enviarWa'); if (b) b.onclick = () => { if (!c.telefono) { aviso('Este cliente no tiene teléfono. Asigna un cliente con móvil o copia el enlace.', 1); return; } window.open('https://wa.me/' + wa(c.telefono) + '?text=' + encodeURIComponent(msg), '_blank', 'noopener'); };
  const k = $('#copiarEnlace'); if (k) k.onclick = async () => { try { await navigator.clipboard.writeText(url); aviso('Enlace copiado'); } catch { prompt('Copia el enlace:', url); } };
}

// ---------- Revisión del agente: ver la vista previa, subir o bajar por criterios y buscar la justificación ----------
function revisionCaja(d) {
  const v = d.valoracion, c = d.calculo, a = c.ajuste || { total: 0, criterios: [] }; const ya = Object.fromEntries((a.criterios || []).map(x => [x.clave, x]));
  const base = c.base ? c.base.valor : c.valor;
  return `<div class="caja revision ${v.revisada_en ? 'ok' : ''}" id="cajaRev"><h2>Revisión del agente ${v.revisada_en ? '<span class="eti e-cerrado">Revisada ' + fecha(v.revisada_en) + '</span>' : '<span class="eti">Pendiente</span>'}</h2>
  <p><b>1.</b> Mira el informe completo: <a class="btn peq sec" target="_blank" href="/crm/informe.php?id=${v.id}">Vista previa con fotos</a> <a class="btn peq sec" target="_blank" href="/crm/informe.php?id=${v.id}&f=sinfotos">Vista previa sin fotos</a></p>
  <p><b>2.</b> Si con criterio profesional crees que el precio debe subir o bajar, indícalo abajo. Solo criterios que el cálculo no recoge ya (superficie, estado, planta, ascensor, antigüedad y extras ya están dentro). Máximo ±${d.ajuste_max} % en total.</p>
  <div class="tabla"><table class="crit"><tr><th>Criterio</th><th>Ajuste %</th><th>Lo que has visto (sale en el informe)</th></tr>
  ${d.criterios.map(k => `<tr><td><b>${esc(k.nombre)}</b><br><small>de ${k.min} a +${k.max} %</small></td><td><input class="pct" data-crit="${k.clave}" inputmode="decimal" value="${ya[k.clave] ? String(ya[k.clave].pct).replace('.', ',') : ''}" placeholder="0"></td><td><input class="nota-crit" data-nota="${k.clave}" value="${esc(ya[k.clave]?.nota || '')}" placeholder="Ej.: cocina y baños reformados en 2024 con calidades altas"></td></tr>`).join('')}</table></div>
  <div class="acciones"><button class="btn sec" id="buscarJust" type="button">🔎 Buscar la justificación</button></div>
  <div id="justRes">${a.criterios && a.criterios.length ? `<p>Ajuste guardado: <b>${a.total > 0 ? '+' : ''}${String(a.total).replace('.', ',')} %</b> · Valor por comparación ${eur(base)} → <b>${eur(c.valor)}</b></p>` : ''}</div>
  <label class="mt">Justificación que verá el cliente (puedes editarla)<textarea id="justTxt" rows="6">${esc(a.justificacion || '')}</textarea></label>
  <div class="acciones"><button class="btn sec" id="guardarAjuste" type="button">Guardar ajuste</button><button class="btn" id="darRevisada" type="button">3. Dar por revisada</button></div></div>`;
}
function engancharRevision(d, id) {
  const v = d.valoracion;
  const leer = () => [...app.querySelectorAll('[data-crit]')].map(i => ({ clave: i.dataset.crit, pct: i.value.replace(',', '.') || 0, nota: app.querySelector(`[data-nota="${i.dataset.crit}"]`).value })).filter(x => +x.pct || x.nota.trim());
  $('#buscarJust').onclick = async () => { try { const r = await api('justificar', { id: v.id, criterios: leer() });
      $('#justRes').innerHTML = `<div class="just"><p>Ajuste total: <b>${r.total > 0 ? '+' : ''}${String(r.total).replace('.', ',')} %</b> · Valor por comparación ${eur(r.base)} → <b>${eur(r.valor)}</b>${r.percentil != null ? ` · queda por encima del ${r.percentil} % de los testigos ajustados` : ''}</p>
      ${r.criterios.map(x => `<div class="prueba"><b>${esc(x.nombre)} ${x.pct > 0 ? '+' : ''}${String(x.pct).replace('.', ',')} %</b><br><small>${esc(x.fundamento)}</small>${x.prueba ? `<br><small class="dato">📊 ${esc(x.prueba.texto)}</small>` : '<br><small class="nota">Sin datos suficientes en el banco de testigos de la zona para medir este atributo: se apoya en lo que has visto.</small>'}</div>`).join('') || '<p class="nota">Sin ajuste: el informe sale con el valor por comparación.</p>'}
      ${r.avisos.length ? `<div class="avisos">${r.avisos.map(x => '⚠️ ' + esc(x)).join('<br>')}</div>` : '<p class="ok-txt">✔ Sin avisos: el ajuste es coherente con los datos.</p>'}</div>`;
      $('#justTxt').value = r.justificacion; } catch (er) { aviso(er.message, 1); } };
  $('#guardarAjuste').onclick = async () => { try { await api('guardar_ajuste', { id: v.id, criterios: leer(), justificacion: $('#justTxt').value }); aviso('Ajuste guardado. Mira la vista previa y da la valoración por revisada.'); fichaValoracion(id); } catch (er) { aviso(er.message, 1); } };
  $('#darRevisada').onclick = async () => { if (!confirm('¿Has visto la vista previa y das el informe por bueno?')) return; try { await api('revisar', { id: v.id }); aviso('Valoración revisada. Ya puedes emitirla.'); fichaValoracion(id); } catch (er) { aviso(er.message, 1); } };
}

// ---------- Mercado: series mensuales de precios por zona (para la tendencia) ----------
async function mercado() {
  const d = await api('mercado');
  app.innerHTML = `<h1>Mercado · tendencia de precios</h1>
  <p class="nota">Aquí se guarda el precio por m² de cada zona mes a mes. Con 3 meses o más, el informe dice si el precio lleva subiendo, bajando o estable y cuántos meses. Fuentes recomendadas: <a href="https://penotariado.com/inmobiliario/" target="_blank" rel="noopener">Portal Estadístico del Notariado</a> (precios reales de compraventa, gratis) o los informes mensuales de idealista. Copia los meses y pégalos: una línea por mes, por ejemplo «11/2026  2.191».</p>
  <div class="tabla"><table><tr><th>Zona</th><th>Precio actual publicado</th><th>Series cargadas</th><th></th></tr>
  ${d.zonas.map(z => `<tr><td><b>${esc(z.nombre)}</b></td><td>${z.venta ? z.venta.toLocaleString('es-ES') + ' €/m²' : '—'}</td><td>${z.series.map(x => `${esc(x.fuente)}: ${x.n} meses (hasta ${esc(x.ultimo)})`).join('<br>') || '<small class="venc">ninguna</small>'}</td><td><button class="btn peq sec" data-zona="${esc(z.clave)}" data-nombre="${esc(z.nombre)}">Ver / cargar</button></td></tr>`).join('')}</table></div><div id="zonaSerie"></div>`;
  app.querySelectorAll('[data-zona]').forEach(b => b.onclick = () => serieZona(b.dataset.zona, b.dataset.nombre));
}
async function serieZona(clave, nombre) {
  const d = await api('serie', { zona: clave }); const z = $('#zonaSerie');
  z.innerHTML = `<div class="caja"><h2>${esc(nombre)}</h2>${tendenciaCaja(d.tendencia, { nombre })}
  <div class="tabla"><table><tr><th>Mes</th><th>€/m²</th><th>Fuente</th></tr>${d.puntos.map(p => `<tr><td>${esc(p.mes)}</td><td>${Number(p.eur_m2).toLocaleString('es-ES')}</td><td>${esc(p.fuente)}</td></tr>`).join('') || '<tr><td colspan="3">Sin datos</td></tr>'}</table></div>
  <form id="fserie" class="mt"><div class="rejilla"><label>Fuente<select name="fuente"><option value="notariado">Notariado (compraventas)</option><option value="idealista">idealista (oferta)</option><option value="otra">Otra</option></select></label></div>
  <label>Pega aquí los meses<textarea name="texto" rows="8" placeholder="05/2026  2.090&#10;06/2026  2.110&#10;junio 2026 2.110 €/m²"></textarea></label><div class="acciones"><button class="btn">Guardar meses</button></div></form></div>`;
  const nt = (await api('notariado', { zona: clave })).datos || {};
  z.insertAdjacentHTML('beforeend', `<div class="caja"><h2>Datos del Notariado · ${esc(nombre)}</h2><p class="nota">Cópialos del <a href="https://penotariado.com/inmobiliario/" target="_blank" rel="noopener">Portal Estadístico del Notariado</a> (busca el municipio o el código postal). Salen en el informe como página «Lo que dicen las escrituras». Deja en blanco lo que no tengas.</p>
  <form id="fnot"><div class="rejilla">
    <label>Periodo de los datos<input name="periodo" value="${esc(nt.periodo || '')}" placeholder="Últimos 12 meses a noviembre 2026"></label>
    <label>Ámbito consultado<input name="ambito" value="${esc(nt.ambito || '')}" placeholder="Toledo · CP 45005"></label>
    <label>Compraventas<input name="compraventas" inputmode="numeric" value="${esc(nt.compraventas || '')}"></label>
    <label>Precio medio €/m²<input name="eur_m2" inputmode="numeric" value="${esc(nt.eur_m2 || '')}"></label>
    <label>Superficie media m²<input name="superficie" inputmode="numeric" value="${esc(nt.superficie || '')}"></label>
    <label>Importe medio €<input name="importe_medio" inputmode="numeric" value="${esc(nt.importe_medio || '')}"></label>
    <label>% con préstamo hipotecario<input name="pct_hipoteca" inputmode="decimal" value="${esc(nt.pct_hipoteca ?? '')}"></label>
    <label>Préstamo medio €<input name="prestamo_medio" inputmode="numeric" value="${esc(nt.prestamo_medio || '')}"></label>
  </div><div class="acciones"><button class="btn">Guardar datos del Notariado</button></div></form></div>`);
  $('#fnot').onsubmit = async ev => { ev.preventDefault(); try { await api('guardar_notariado', { zona: clave, datos: datosForm(ev.target) }); aviso('Datos del Notariado guardados'); } catch (er) { aviso(er.message, 1); } };
  $('#fserie').onsubmit = async ev => { ev.preventDefault(); try { const r = await api('pegar_serie', { zona: clave, fuente: ev.target.fuente.value, texto: ev.target.texto.value }); aviso(r.n + ' meses guardados'); mercado().then(() => serieZona(clave, nombre)); } catch (er) { aviso(er.message, 1); } };
  z.scrollIntoView();
}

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
    enlace: String(d.url || '').split('?')[0], notas: 'Anuncio de ' + sitio, descripcion: String(d.texto || '').slice(0, 3000) };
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
  const js = `(()=>{const q=s=>(document.querySelector(s)||{}).innerText||'';const d={url:location.href,titulo:q('h1')||document.title,texto:(q('main')||document.body.innerText).slice(0,6000)};window.open('${location.origin}/area-privada/#captura/'+encodeURIComponent(btoa(unescape(encodeURIComponent(JSON.stringify(d))))),'_blank')})()`;
  return 'javascript:' + encodeURIComponent(js);
}
