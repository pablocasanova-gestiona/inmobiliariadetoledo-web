// CRM · Documentación del inmueble. Las fotos se convierten en PDF en el propio móvil u ordenador, antes de subirlas. Se carga antes que app.js.
const DOC_AYUDA = { nota_simple: 'La da el Registro de la Propiedad', escritura: 'La de compraventa, herencia o donación', ibi: 'El último recibo', comunidad: 'De deudas y gastos, lo firma el administrador', certificado: 'Con su etiqueta y número de registro' };
function pestanasInm(i, d, en) { const n = d.prescritos.filter(t => d.documentos.some(x => x.tipo === t)).length;
  return `<nav class="pestanas" aria-label="Apartados del inmueble"><a href="#i/${i.id}" class="${en === 'ficha' ? 'on' : ''}">Ficha</a><a href="#i/${i.id}/doc" class="${en === 'doc' ? 'on' : ''}">Documentación <b>${n} de ${d.prescritos.length}</b></a></nav>`; }

async function documentacionInm(id) {
  if (!L) await cargarListas(); const r = await api('inmueble', { id: +id }), i = r.inmueble, d = r.publicacion, ed = puedo('inmuebles_editar');
  const fich = t => d.documentos.filter(x => x.tipo === t).map(x => `<div class="doc-f"><a href="/crm/documento.php?id=${x.id}" target="_blank" rel="noopener">${esc(x.nombre)}</a><small>${fecha(x.creado)}</small><a class="enlace" href="/crm/documento.php?id=${x.id}&descargar=1">descargar</a>${puedo('inmuebles_borrar') ? `<button class="enlace" data-dborra="${x.id}">borrar</button>` : ''}</div>`).join('');
  const bot = t => ed ? `<div class="doc-b"><label class="btn peq">Hacer foto<input type="file" accept="image/*" capture="environment" data-foto="${t}" hidden></label><label class="btn sec peq">Adjuntar archivo<input type="file" accept="application/pdf,image/*" multiple data-foto="${t}" hidden></label></div>` : '';
  const caja = t => { const f = fich(t); return `<section class="doc ${f ? 'si' : ''}"><div class="doc-t"><i aria-hidden="true">${f ? '✓' : ''}</i><div><h2>${esc(d.doc_tipos[t])}</h2><small>${f ? 'Subido' : d.prescritos.includes(t) ? 'Falta' : 'Sin subir'}${DOC_AYUDA[t] ? ' · ' + DOC_AYUDA[t] : ''}</small></div>${bot(t)}</div>${f}
    ${t === 'certificado' && ed ? `<label class="doc-l">Letra del certificado<select id="letra">${opts(d.certificados, i.certificado || '')}</select></label>` : ''}</section>`; };
  app.innerHTML = `<div class="ficha-cab"><h1>${esc(i.ref)} · ${esc(L.tipos_inm[i.tipo])} en ${esc(i.zona || '—')}</h1><span class="eti">${esc(L.estados_inm[i.estado])}</span></div>${pestanasInm(i, d, 'doc')}
  <p class="nota">Haz una foto o adjunta un archivo. Las fotos se convierten en PDF antes de subirse. Puedes juntar varias páginas en un solo PDF.</p>
  <div class="docs">${d.prescritos.map(caja).join('')}</div>
  <h2>Contrato con el propietario</h2><p class="nota">Al subirlo, el inmueble pasa solo a EN VENTA o EN ALQUILER y se activa publicar.</p><div class="docs">${['exclusiva', 'encargo'].map(caja).join('')}</div>
  <h2>Otros documentos</h2><div class="docs">${caja('otro')}</div>`;
  app.querySelectorAll('[data-foto]').forEach(x => x.onchange = () => { const f = [...x.files]; x.value = ''; if (f.length) recibirDoc(i, d, x.dataset.foto, f); });
  app.querySelectorAll('[data-dborra]').forEach(b => b.onclick = async () => { if (confirm('¿Borrar este documento? No se puede deshacer.')) try { await api('borrar_documento', { inmueble_id: i.id, id: +b.dataset.dborra }); aviso('Borrado'); documentacionInm(i.id); } catch (er) { aviso(er.message, 1); } });
  const l = $('#letra'); if (l) l.onchange = async () => { try { await api('letra_certificado', { inmueble_id: i.id, letra: l.value }); aviso('Guardado'); } catch (er) { aviso(er.message, 1); } };
}

const esPdf = f => f.type === 'application/pdf' || /\.pdf$/i.test(f.name);
async function recibirDoc(i, d, tipo, files) {
  const pdfs = files.filter(esPdf), fotos = files.filter(f => !esPdf(f) && (f.type.startsWith('image/') || /\.(jpe?g|png|webp|heic|heif)$/i.test(f.name))), no = files.length - pdfs.length - fotos.length;
  if (no) aviso('Solo fotos o PDF. Si es un Word, guárdalo antes como PDF.', 1);
  try { for (const f of pdfs) await subirPdf(i, d, tipo, new Uint8Array(await f.arrayBuffer()), f.name); } catch (er) { aviso(er.message, 1); }
  if (fotos.length) return paginasDoc(i, d, tipo, fotos); if (pdfs.length) documentacionInm(i.id);
}
function cargarFoto(f) { return new Promise((ok, mal) => { const m = new Image(); m.onload = () => ok({ m, giro: 0, u: m.src }); m.onerror = () => mal(new Error(/hei[cf]/i.test(f.type + f.name) ? 'Este ordenador no sabe abrir fotos HEIC. Súbela desde el iPhone o guárdala como JPG.' : 'No se puede abrir «' + f.name + '».')); m.src = URL.createObjectURL(f); }); }

// Paso intermedio: ver las páginas, girarlas, añadir más y guardar todo en un PDF
async function paginasDoc(i, d, tipo, files) {
  const P = [], sub = document.createElement('div'); sub.className = 'capa'; document.body.append(sub);
  const mete = async l => { for (const f of l) try { P.push(await cargarFoto(f)); } catch (er) { aviso(er.message, 1); } }, cierra = () => { P.forEach(p => URL.revokeObjectURL(p.u)); sub.remove(); };
  const pinta = () => { if (!P.length) return cierra();
    sub.innerHTML = `<div class="hoja" role="dialog" aria-modal="true" aria-label="Páginas del documento"><h2>${esc(d.doc_tipos[tipo])}</h2><p class="nota">${P.length} página${P.length === 1 ? '' : 's'}. Mira que se lean bien antes de guardar.</p><div class="pags">${P.map((p, n) => `<figure><div><img src="${p.u}" alt="Página ${n + 1}" class="g${p.giro}"></div><figcaption><b>${n + 1}</b><button class="enlace" data-g="${n}">girar</button>${n ? `<button class="enlace" data-s="${n}">subir</button>` : ''}<button class="enlace" data-q="${n}">quitar</button></figcaption></figure>`).join('')}</div>
    <div class="acciones"><label class="btn sec">Otra foto<input type="file" accept="image/*" capture="environment" hidden></label><label class="btn sec">Añadir de la galería<input type="file" accept="image/*" multiple hidden></label></div><div class="acciones"><button class="btn grande" id="guardaPdf">Guardar en PDF</button><button class="btn sec" id="cancelaPdf">Cancelar</button></div></div>`;
    const q = (s, f) => sub.querySelectorAll(s).forEach(f);
    q('[data-g]', b => b.onclick = () => { P[b.dataset.g].giro = (P[b.dataset.g].giro + 90) % 360; pinta(); }); q('[data-q]', b => b.onclick = () => { P.splice(+b.dataset.q, 1); pinta(); }); q('[data-s]', b => b.onclick = () => { const n = +b.dataset.s; [P[n - 1], P[n]] = [P[n], P[n - 1]]; pinta(); });
    q('input[type=file]', x => x.onchange = async () => { await mete([...x.files]); pinta(); }); $('#cancelaPdf').onclick = cierra;
    $('#guardaPdf').onclick = async () => { const b = $('#guardaPdf'); b.disabled = true; b.textContent = 'Creando el PDF…'; try { const pdf = await fotosAPdf(P.map(p => ({ m: p.m, giro: p.giro }))); await subirPdf(i, d, tipo, pdf, ''); cierra(); documentacionInm(i.id); } catch (er) { aviso(er.message, 1); b.disabled = false; b.textContent = 'Guardar en PDF'; } };
  };
  await mete(files); pinta();
}

// PDF hecho aquí mismo, sin programas de fuera: cada foto, una hoja A4 (vertical u horizontal)
async function fotosAPdf(P) {
  const lado = P.length > 20 ? 1500 : P.length > 8 ? 1800 : 2200, cal = P.length > 20 ? .72 : .82, te = new TextEncoder(), T = [], pos = []; let n = 0;
  const pon = x => { const b = typeof x === 'string' ? te.encode(x) : x; T.push(b); n += b.length; }, obj = (k, x) => { pos[k] = n; pon(`${k} 0 obj\n`); x(); pon('\nendobj\n'); };
  pon('%PDF-1.4\n'); pon(new Uint8Array([37, 226, 227, 207, 211, 10])); const N = P.length;
  obj(1, () => pon('<</Type/Catalog/Pages 2 0 R>>')); obj(2, () => pon(`<</Type/Pages/Count ${N}/Kids[${P.map((_, k) => 3 + k * 3 + ' 0 R').join(' ')}]>>`));
  for (let k = 0; k < N; k++) {
    const { m, giro } = P[k], gi = giro % 180 !== 0, e = Math.min(1, lado / Math.max(m.naturalWidth, m.naturalHeight)), w = Math.round(m.naturalWidth * e), h = Math.round(m.naturalHeight * e), cv = document.createElement('canvas'); cv.width = gi ? h : w; cv.height = gi ? w : h;
    const x = cv.getContext('2d'); x.fillStyle = '#fff'; x.fillRect(0, 0, cv.width, cv.height); x.translate(cv.width / 2, cv.height / 2); x.rotate(giro * Math.PI / 180); x.drawImage(m, -w / 2, -h / 2, w, h);
    const bl = await new Promise(ok => cv.toBlob(ok, 'image/jpeg', cal)); if (!bl) throw new Error('No se ha podido preparar la página ' + (k + 1) + '.'); const j = new Uint8Array(await bl.arrayBuffer()), W = cv.width, H = cv.height; cv.width = cv.height = 0;
    const [pw, ph] = W > H ? [842, 595] : [595, 842], s = Math.min(pw / W, ph / H), a = (W * s).toFixed(2), b = (H * s).toFixed(2), c = `q ${a} 0 0 ${b} ${((pw - a) / 2).toFixed(2)} ${((ph - b) / 2).toFixed(2)} cm /I Do Q`, o = 3 + k * 3;
    obj(o, () => pon(`<</Type/Page/Parent 2 0 R/MediaBox[0 0 ${pw} ${ph}]/Resources<</XObject<</I ${o + 1} 0 R>>>>/Contents ${o + 2} 0 R>>`));
    obj(o + 1, () => { pon(`<</Type/XObject/Subtype/Image/Width ${W}/Height ${H}/ColorSpace/DeviceRGB/BitsPerComponent 8/Filter/DCTDecode/Length ${j.length}>>stream\n`); pon(j); pon('\nendstream'); });
    obj(o + 2, () => pon(`<</Length ${c.length}>>stream\n${c}\nendstream`));
  }
  const x0 = n, t = 3 + N * 3; pon(`xref\n0 ${t}\n0000000000 65535 f \n` + Array.from({ length: t - 1 }, (_, k) => String(pos[k + 1]).padStart(10, '0') + ' 00000 n \n').join('') + `trailer\n<</Size ${t}/Root 1 0 R>>\nstartxref\n${x0}\n%%EOF\n`);
  const s = new Uint8Array(n); let q = 0; for (const b of T) { s.set(b, q); q += b.length; } return s;
}
const aB64 = u => new Promise((ok, mal) => { const r = new FileReader(); r.onload = () => ok(r.result.split(',')[1]); r.onerror = mal; r.readAsDataURL(new Blob([u])); });
async function subirPdf(i, d, tipo, u, nombre) {
  if (u.length > 60e6) throw new Error('Ese PDF pasa de 60 MB. Pártelo en dos.'); const TR = 3e6, tot = Math.ceil(u.length / TR), id = [...crypto.getRandomValues(new Uint8Array(16))].map(x => x.toString(16).padStart(2, '0')).join('');
  for (let k = 0; k < tot; k++) { aviso(tot > 1 ? `Subiendo ${Math.round(100 * k / tot)} %…` : 'Subiendo…'); await api('subir_trozo', { inmueble_id: i.id, subida: id, n: k, data: await aB64(u.subarray(k * TR, (k + 1) * TR)) }); }
  const r = await api('subir_documento', { inmueble_id: i.id, tipo, nombre, subida: id }); aviso(r.mensaje);
}
