# -*- coding: utf-8 -*-
"""Generador de la web de Inmobiliaria de Toledo.

Uso:  python3 gen.py prod      -> out-prod/   (para publicar)
      python3 gen.py preview   -> out-preview/ (enlaces relativos para ver en local)

Genera páginas estáticas para SEO (una por zona, operación y tipo con inmuebles)
y copia la API en PHP (Catastro, valoración, avisos y contactos).
"""
import html
import json
import hashlib
import os
import re
import shutil
import sys
from datetime import date

import config as C
import zonas as Z
import textos as T
import blog as B

MODO = sys.argv[1] if len(sys.argv) > 1 else "prod"
OUT = "out-prod" if MODO == "prod" else "out-preview"
BASE = C.DOMINIO
HOY = date.today().isoformat()
RAIZ = os.path.dirname(os.path.abspath(__file__))

def huella(f):
    ruta = os.path.join(RAIZ, "common", f)
    return hashlib.md5(open(ruta, "rb").read()).hexdigest()[:8] if os.path.exists(ruta) else "0"


PAGINAS = []  # (ruta, prioridad, lastmod) para el sitemap
ARTICULOS = B.leer(HOY)


def e(t):
    return html.escape(str(t), quote=True)


def euros(n):
    return f"{n:,.0f}".replace(",", ".") + " €"


def m2(n):
    s = f"{n:,.0f}".replace(",", ".") if isinstance(n, int) or float(n).is_integer() else f"{n:.1f}".replace(".", ",")
    return s


def cargar_inmuebles():
    ruta = os.path.join(RAIZ, "datos", "inmuebles.json")
    if not os.path.exists(ruta):
        return []
    with open(ruta, encoding="utf-8") as f:
        datos = json.load(f)
    return [i for i in datos if i.get("publicado", True)]


INMUEBLES = cargar_inmuebles()


# ---------------------------------------------------------------- plantilla
def cabecera_marca():
    if C.LOGO:
        return f'<img src="/assets/img/logo.png" alt="{e(C.MARCA)}" width="190" height="48" class="logo">'
    return f'<span class="marca-texto"><b>Inmobiliaria</b> de Toledo</span>'


def contacto_rapido():
    partes = []
    if C.TELEFONO:
        partes.append(f'<a class="btn-sec" href="tel:+34{C.TELEFONO}">Llamar</a>')
    if C.WHATSAPP:
        partes.append(f'<a class="btn-wa" href="https://wa.me/{C.WHATSAPP}" rel="nofollow">WhatsApp</a>')
    return "".join(partes)


def schema_agencia():
    d = {
        "@context": "https://schema.org",
        "@type": "RealEstateAgent",
        "name": C.MARCA,
        "url": BASE + "/",
        "email": C.EMAIL,
        "address": {"@type": "PostalAddress", "streetAddress": C.DIRECCION, "postalCode": C.CP,
                    "addressLocality": C.CIUDAD, "addressRegion": C.PROVINCIA, "addressCountry": "ES"},
        "areaServed": ["Toledo"] + [m[1] for m in Z.MUNICIPIOS],
    }
    if C.TELEFONO:
        d["telephone"] = "+34" + C.TELEFONO
    if C.LOGO:
        d["logo"] = BASE + "/assets/img/logo.png"
    return d


def pagina(ruta, titulo, descripcion, cuerpo, *, migas=None, schemas=None, prioridad="0.6",
           indexar=True, extra_head="", og_tipo="website", lastmod=None):
    """ruta: '/venta-viviendas/bargas/' ; escribe OUT/ruta/index.html"""
    canon = BASE + ruta
    # Google corta el título hacia los 65 caracteres y la descripción hacia los 160: la marca solo va si cabe
    if len(titulo) > 68:
        titulo = titulo.removesuffix(" | Inmobiliaria de Toledo")
    if len(titulo) > 72:
        titulo = titulo.replace("Valoración gratis online", "Valoración gratis")
    if len(descripcion) > 165:
        corte = descripcion[:166].rfind(". ")
        descripcion = descripcion[:corte + 1] if corte >= 110 else descripcion[:158].rsplit(" ", 1)[0].rstrip(",;:. ") + "…"
    sch = [schema_agencia()] + (schemas or [])
    if migas:
        sch.append({"@context": "https://schema.org", "@type": "BreadcrumbList",
                    "itemListElement": [{"@type": "ListItem", "position": i + 1, "name": n, "item": BASE + u}
                                        for i, (n, u) in enumerate(migas)]})
    migas_html = ""
    if migas:
        migas_html = '<nav class="migas" aria-label="Estás en">' + " › ".join(
            f'<a href="{u}">{e(n)}</a>' if i < len(migas) - 1 else f"<span>{e(n)}</span>"
            for i, (n, u) in enumerate(migas)) + "</nav>"
    robots = "index,follow" if indexar else "noindex,follow"
    doc = f"""<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>{e(titulo)}</title>
<meta name="description" content="{e(descripcion)}">
<meta name="robots" content="{robots}">
<link rel="canonical" href="{canon}">
<meta property="og:type" content="{og_tipo}">
<meta property="og:locale" content="es_ES">
<meta property="og:site_name" content="{e(C.MARCA)}">
<meta property="og:title" content="{e(titulo)}">
<meta property="og:description" content="{e(descripcion)}">
<meta property="og:url" content="{canon}">
<meta property="og:image" content="{BASE}/assets/img/compartir.jpg">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta name="twitter:card" content="summary_large_image">
<meta name="theme-color" content="{C.ROJO}">
<link rel="icon" href="/assets/img/icono-180.png" type="image/png">
<link rel="apple-touch-icon" href="/assets/img/icono-180.png">
<link rel="stylesheet" href="/assets/css/estilo.css">
<link rel="alternate" type="application/rss+xml" title="Blog de {e(C.MARCA)}" href="/blog/feed.xml">
{extra_head}
<script type="application/ld+json">{json.dumps(sch, ensure_ascii=False)}</script>
</head>
<body>
<a class="saltar" href="#contenido">Saltar al contenido</a>
<header class="cab">
  <div class="cab-in">
    <a class="marca" href="/" aria-label="{e(C.MARCA)}, inicio">{cabecera_marca()}</a>
    <nav class="menu" aria-label="Principal">
      <a href="/buscar/?op=venta">Comprar</a>
      <a href="/buscar/?op=alquiler">Alquilar</a>
      <a href="/vender/">Vender</a>
      <a href="/zonas/">Zonas</a>
      <a href="/blog/">Blog</a>
      <a class="menu-priv" href="/area-privada/" rel="nofollow">Área privada</a>
      <a class="menu-cta" href="/valora-tu-vivienda/">Valora tu vivienda gratis</a>
    </nav>
  </div>
</header>
<main id="contenido">
{migas_html}
{cuerpo}
</main>
<footer class="pie">
  <div class="pie-in">
    <div>
      <p class="pie-marca">{e(C.MARCA)}</p>
      <p>{e(C.DIRECCION)}, {e(C.CP)} {e(C.CIUDAD)}<br><a href="mailto:{C.EMAIL}">{C.EMAIL}</a>{('<br><a href="tel:+34' + C.TELEFONO + '">' + C.TELEFONO + '</a>') if C.TELEFONO else ''}</p>
    </div>
    <div>
      <p class="pie-tit">Toledo capital</p>
      {''.join(f'<a href="/venta-viviendas/toledo/{d[0]}/">{e(d[1])}</a>' for d in Z.DISTRITOS[:6])}
    </div>
    <div>
      <p class="pie-tit">Alrededores</p>
      {''.join(f'<a href="/zona/{m[0]}/">{e(m[1])}</a>' for m in Z.MUNICIPIOS[:8])}
      <a href="/zonas/">Todas las zonas</a>
    </div>
    <div>
      <p class="pie-tit">Propietarios</p>
      <a href="/valora-tu-vivienda/">Valora tu vivienda</a>
      <a href="/vender/">Vender con nosotros</a>
      <a href="/guias/">Guías</a>
      <a href="/blog/">Blog</a>
      <a href="/contacto/">Contacto</a>
      <a href="/aviso-legal/">Aviso legal</a>
      <a href="/privacidad/">Privacidad</a>
      <a href="/cookies/">Cookies</a>
      <a href="/area-privada/" rel="nofollow">Área privada</a>
    </div>
  </div>
  <p class="pie-legal">© {date.today().year} {e(C.RAZON_SOCIAL)}</p>
</footer>
<nav class="barra-movil" aria-label="Accesos rápidos">
  <a href="/buscar/">Buscar</a>
  <a href="/valora-tu-vivienda/" class="bm-cta">Valorar gratis</a>
  {('<a href="https://wa.me/' + C.WHATSAPP + '" rel="nofollow">WhatsApp</a>') if C.WHATSAPP else '<a href="/contacto/">Contacto</a>'}
</nav>
<script src="/assets/js/web.js" defer></script>
<script src="/assets/chat/chat.js?v=d56a9f3b" defer></script>
</body>
</html>
"""
    doc = re.sub(r'"/assets/((?:css|js|chat)/[\w.-]+)(?:\?v=\w+)?"', lambda x: f'"/assets/{x[1]}?v={huella(x[1])}"', doc)  # la caché es de un año: al cambiar el fichero cambia la dirección
    if MODO == "preview":
        doc = relativizar(doc, ruta)
    destino = os.path.join(OUT, ruta.strip("/"), "index.html") if ruta != "/" else os.path.join(OUT, "index.html")
    os.makedirs(os.path.dirname(destino), exist_ok=True)
    with open(destino, "w", encoding="utf-8") as f:
        f.write(doc)
    if indexar:
        PAGINAS.append((ruta, prioridad, lastmod or HOY))


def relativizar(doc, ruta):
    profundidad = len([p for p in ruta.strip("/").split("/") if p])
    pre = "../" * profundidad or "./"
    doc = doc.replace('href="/', f'href="{pre}').replace('src="/', f'src="{pre}')
    return doc


# ------------------------------------------------------------- componentes
def bloque_precio(nombre, venta, alquiler):
    if not venta and not alquiler:
        return f"""<div class="dato-precio sin-dato"><p>Aún no hay un precio medio publicado para {e(nombre)}.
Te damos el valor real de tu vivienda con <b>testigos reales de tu zona</b> (ventas comparables) en 24 horas.</p>
<a class="btn" href="/valora-tu-vivienda/">Pedir valoración gratis</a></div>"""
    filas = ""
    if venta:
        filas += f'<div><span class="dp-num">{m2(venta)} €/m²</span><span class="dp-txt">precio medio de venta</span></div>'
    if alquiler:
        filas += f'<div><span class="dp-num">{m2(alquiler)} €/m²</span><span class="dp-txt">alquiler al mes</span></div>'
    return f"""<div class="dato-precio">{filas}
<p class="fuente">Fuente: {e(Z.FUENTE_PRECIOS)} (precio de oferta por m² construido).</p></div>"""


def tarjeta(i):
    foto = (i.get("fotos") or [None])[0]
    img = f'<img src="{e(foto)}" alt="{e(i["titulo"])}" loading="lazy" width="400" height="300">' if foto else '<div class="sin-foto">Fotos próximamente</div>'
    rasgos = []
    if i.get("habitaciones") is not None:
        rasgos.append(f'{i["habitaciones"]} hab.')
    if i.get("m2_construidos"):
        rasgos.append(f'{i["m2_construidos"]} m²')
    if i.get("planta"):
        rasgos.append(i["planta"])
    if i.get("garaje") == "incluido":
        rasgos.append("Garaje incluido")
    rebaja = ""
    if i.get("precio_anterior") and i["precio_anterior"] > i["precio"]:
        pct = round((i["precio_anterior"] - i["precio"]) * 100 / i["precio_anterior"])
        rebaja = f'<span class="rebaja">{euros(i["precio_anterior"])} · −{pct} %</span>'
    sufijo = "/mes" if i["operacion"] == "alquiler" else ""
    return f"""<article class="tarjeta"><a href="/inmueble/{e(i['ref'])}/">{img}
<div class="t-in"><p class="t-precio">{euros(i['precio'])}{sufijo} {rebaja}</p>
<h3>{e(i['titulo'])}</h3><p class="t-rasgos">{' · '.join(e(r) for r in rasgos)}</p></div></a></article>"""


def lista_inmuebles(filtro, zona_nombre, op):
    lista = [i for i in INMUEBLES if filtro(i)]
    if lista:
        return '<div class="rejilla">' + "".join(tarjeta(i) for i in lista) + "</div>"
    verbo = "comprar" if op == "venta" else "alquilar"
    return f"""<div class="vacio">
<p><b>Ahora mismo no tenemos inmuebles publicados {('en venta' if op=='venta' else 'en alquiler')} en {e(zona_nombre)}.</b>
Muchas viviendas las vendemos antes de anunciarlas: déjanos lo que buscas y te avisamos el primero.</p>
<form class="form-aviso" data-api="aviso" novalidate>
<input type="hidden" name="operacion" value="{op}"><input type="hidden" name="zona" value="{e(zona_nombre)}">
<label>Nombre<input name="nombre" required autocomplete="name"></label>
<label>Teléfono<input name="telefono" required inputmode="tel" autocomplete="tel"></label>
<label>Email<input name="email" type="email" autocomplete="email"></label>
<label>Presupuesto máximo<input name="presupuesto" inputmode="numeric" placeholder="p. ej. 200000"></label>
<label class="check"><input type="checkbox" name="rgpd" required> Acepto la <a href="/privacidad/">política de privacidad</a> y que me llaméis o escribáis sobre inmuebles para {verbo}.</label>
<button class="btn" type="submit">Avisadme</button><p class="form-msg" role="status"></p>
</form></div>"""


def faq(preguntas):
    sch = {"@context": "https://schema.org", "@type": "FAQPage",
           "mainEntity": [{"@type": "Question", "name": p, "acceptedAnswer": {"@type": "Answer", "text": r}}
                          for p, r in preguntas]}
    h = '<section class="faq"><h2>Preguntas frecuentes</h2>' + "".join(
        f"<details><summary>{e(p)}</summary><p>{e(r)}</p></details>" for p, r in preguntas) + "</section>"
    return h, sch


def cta_valorar(zona_nombre, zona_param):
    return f"""<section class="cta-valorar">
<h2>¿Cuánto vale tu casa en {e(zona_nombre)}?</h2>
<p>Pon la dirección y te decimos el precio al momento, con los datos de Catastro. Sin llamadas y gratis.</p>
<a class="btn btn-grande" href="/valora-tu-vivienda/?zona={e(zona_param)}">Valorar mi vivienda gratis</a>
</section>"""



def parrafos(lista):
    return "".join(f"<p>{e(x)}</p>" for x in lista)


def comparar(venta, nombre):
    """Frase calculada con los datos del informe (sin inventar nada)."""
    if not venta or nombre.startswith("Toledo"):
        return ""
    dif = round((venta - Z.TOLEDO_VENTA) * 100 / Z.TOLEDO_VENTA)
    if dif < 0:
        return (f"Comprar en {nombre} sale de media un {-dif} % más barato por metro que en Toledo capital "
                f"({m2(venta)} €/m² frente a {m2(Z.TOLEDO_VENTA)} €/m²). Con el mismo presupuesto se consigue bastante más vivienda.")
    return (f"El metro en {nombre} está de media un {dif} % por encima de Toledo capital "
            f"({m2(venta)} €/m² frente a {m2(Z.TOLEDO_VENTA)} €/m²).")


def ejemplo(venta, nombre):
    """Ejemplo de cálculo con el precio medio: 90 m² y 120 m²."""
    if not venta:
        return ""
    return (f"Como referencia, con el precio medio de {nombre}, un piso de 90 m² construidos rondaría los {euros(round(90*venta/1000)*1000)} "
            f"y una vivienda de 120 m² los {euros(round(120*venta/1000)*1000)}, antes de ajustar por estado, planta, garaje o terraza.")


def cercanas(slug_actual, op="venta"):
    """Enlaces internos a zonas cercanas (SEO): mismos alrededores ordenados por distancia."""
    otros = [m for m in Z.MUNICIPIOS if m[0] != slug_actual][:10]
    return ('<section class="seccion"><h2>Otras zonas cerca</h2><div class="chips">'
            + f'<a class="chip" href="/{op}-viviendas/toledo/">Toledo capital</a>'
            + "".join(f'<a class="chip" href="/{op}-viviendas/{m[0]}/">{e(m[1])}</a>' for m in otros) + "</div></section>")


def texto_zona(slug, es_distrito):
    if es_distrito:
        return T.DISTRITOS_TXT.get(slug, [])
    t = T.MUNICIPIOS_TXT.get(slug)
    return [t] if t else []


def consejos_compra(nombre, op):
    if op == "venta":
        return [f"Antes de comprar en {nombre}, pide la nota simple para ver quién es el dueño y si hay cargas, comprueba en Catastro que "
                "los metros y el uso coinciden con el anuncio y pregunta a la comunidad por derramas aprobadas.",
                "Si es tu primera vivienda habitual y no supera los 240.000 €, en Castilla-La Mancha puedes tener derecho a un ITP reducido "
                "del 6 % (o del 3 % si tienes menos de 36 años y cumples los requisitos) en lugar del 9 % general. "
                '<a href="/guias/comprar-casa-en-toledo/">Lee la guía de compra</a>.']
    return [f"Para alquilar en {nombre} ten preparada tu documentación de ingresos: los propietarios eligen al inquilino que antes demuestra solvencia.",
            "Revisa el certificado energético, haz fotos del estado de la vivienda el día de la entrada y no pagues nada sin contrato firmado. "
            '<a href="/guias/alquilar-piso-en-toledo/">Lee la guía de alquiler</a>.']

# ------------------------------------------------------------------ páginas
def p_inicio():
    distritos = "".join(f'<a class="chip" href="/venta-viviendas/toledo/{d[0]}/">{e(d[1])}</a>' for d in Z.DISTRITOS)
    pueblos = "".join(f'<a class="chip" href="/zona/{m[0]}/">{e(m[1])}</a>' for m in Z.MUNICIPIOS)
    opciones = '<option value="toledo">Toledo capital</option>' + "".join(
        f'<option value="toledo/{d[0]}">Toledo · {e(d[1])}</option>' for d in Z.DISTRITOS) + "".join(
        f'<option value="{m[0]}">{e(m[1])}</option>' for m in Z.MUNICIPIOS)
    tipos = "".join(f'<option value="{t[0]}">{e(t[1])}</option>' for t in Z.TIPOS)
    f_html, f_sch = faq([
        ("¿Cuánto vale mi casa en Toledo?",
         f"El precio medio de oferta en Toledo capital es de {m2(Z.TOLEDO_VENTA)} €/m² ({Z.FECHA_PRECIOS}), pero cambia mucho de un barrio a otro. Con nuestro valorador pones la dirección, cogemos los metros de Catastro y te damos un precio al momento."),
        ("¿La valoración es gratis?", "Sí. La valoración online y el informe con testigos reales de tu zona (viviendas comparables) son gratis y sin compromiso."),
        ("¿En qué zonas trabajáis?", "En Toledo capital y en los pueblos de alrededor: La Sagra hasta Illescas y Seseña, y los Montes de Toledo (Argés, Cobisa, Burguillos, Nambroca…)."),
    ])
    cuerpo = f"""
<section class="portada">
  <div class="portada-in">
    <h1>Casas y pisos en Toledo y alrededores</h1>
    <p class="entradilla">Compra, vende o alquila con la inmobiliaria de Toledo. Y si vendes, te decimos cuánto vale tu casa al momento.</p>
    <form class="buscador" action="/buscar/" method="get">
      <div class="op-tabs" role="radiogroup" aria-label="Operación">
        <label><input type="radio" name="op" value="venta" checked><span>Comprar</span></label>
        <label><input type="radio" name="op" value="alquiler"><span>Alquilar</span></label>
      </div>
      <label class="campo">Dónde<select name="zona">{opciones}</select></label>
      <label class="campo">Qué<select name="tipo"><option value="">Todos</option>{tipos}</select></label>
      <label class="campo">Precio máximo<input name="max" inputmode="numeric" placeholder="Sin límite"></label>
      <button class="btn" type="submit">Buscar</button>
    </form>
  </div>
</section>
<section class="banda-valorar">
  <div>
    <h2>¿Quieres saber lo que vale tu casa?</h2>
    <p>Nosotros te lo decimos. Solo con la dirección: buscamos tu vivienda en Catastro y te damos el precio al instante.</p>
  </div>
  <a class="btn btn-grande btn-blanco" href="/valora-tu-vivienda/">Valorar gratis</a>
</section>
<section class="seccion pasos">
  <h2>Vender tu casa con nosotros</h2>
  <ol>
    <li><b>Valoración real.</b> Con testigos reales de tu zona: viviendas parecidas vendidas o anunciadas cerca de la tuya.</li>
    <li><b>Compradores ya buscando.</b> Cruzamos tu casa con las personas que nos han pedido aviso en tu zona.</li>
    <li><b>Publicidad en todos los portales</b> y en nuestras campañas, con fotos y plano.</li>
    <li><b>Te acompañamos hasta la firma</b> en el notario, con todos los papeles revisados.</li>
  </ol>
  <a class="btn" href="/vender/">Cómo vendemos</a>
</section>
<section class="seccion texto">
<h2>Inmobiliaria en Toledo capital y alrededores</h2>
{parrafos(T.TOLEDO)}
<h2>Precio de la vivienda en Toledo y su área</h2>
<p>El precio medio de oferta en Toledo capital es de {m2(Z.TOLEDO_VENTA)} €/m² ({Z.FECHA_PRECIOS}). Por barrios, va de {m2(min(d[2] for d in Z.DISTRITOS if d[2]))} €/m² en Santa María de Benquerencia a {m2(max(d[2] for d in Z.DISTRITOS if d[2]))} €/m² en Avenida de Europa - San Antón. En los pueblos de alrededor, Illescas, Yeles y Carranque superan los 1.850 €/m², mientras que en Bargas u Olías del Rey ronda los 1.450 €/m².</p>
<p>Por eso cada vez más familias de Toledo miran a Bargas, Olías, Argés, Cobisa o Burguillos, y quienes trabajan en Madrid se fijan en el eje de la A-42: Yuncos, Illescas, Ugena o Seseña.</p>
<p><a href="/zonas/">Ver todas las zonas y precios</a> · <a href="/guias/">Guías para comprar, vender y alquilar</a></p>
</section>
{bloque_blog()}
{f_html}
<section class="seccion">
  <h2>Toledo capital, barrio a barrio</h2>
  <p>Precio medio de venta en Toledo: <b>{m2(Z.TOLEDO_VENTA)} €/m²</b> · alquiler: <b>{m2(Z.TOLEDO_ALQUILER)} €/m² al mes</b> <span class="fuente">({e(Z.FUENTE_PRECIOS)})</span></p>
  <div class="chips">{distritos}</div>
</section>
<section class="seccion">
  <h2>Pueblos de alrededor: La Sagra y Montes de Toledo</h2>
  <div class="chips">{pueblos}</div>
</section>
"""
    pagina("/", "Inmobiliaria en Toledo · Casas y pisos en venta y alquiler | Inmobiliaria de Toledo",
           "Inmobiliaria en Toledo capital y alrededores (Bargas, Olías, Illescas, Seseña…). Pisos y casas en venta y alquiler. Valora tu vivienda gratis al momento.",
           cuerpo, schemas=[f_sch], prioridad="1.0")


def p_zona_venta_alquiler(op, nombre, ruta, venta, alquiler, filtro, migas, busquedas, zona_param, comarca=None, slug=None, es_distrito=False):
    op_txt = "en venta" if op == "venta" else "en alquiler"
    verbo = "Comprar" if op == "venta" else "Alquilar"
    otra = "alquiler" if op == "venta" else "venta"
    otra_ruta = ruta.replace(f"/{op}-viviendas/", f"/{otra}-viviendas/")
    busq = ""
    if busquedas:
        busq = '<p class="nota">Lo que más se busca aquí: ' + ", ".join(f"«{e(b)}»" for b in busquedas) + ".</p>"
    precio_rel = venta if op == "venta" else alquiler
    precio_txt = ""
    if precio_rel:
        unidad = "€/m²" if op == "venta" else "€/m² al mes"
        precio_txt = f" El precio medio {('de venta' if op=='venta' else 'del alquiler')} es de {m2(precio_rel)} {unidad} ({Z.FECHA_PRECIOS})."
    cuerpo = f"""
<section class="cab-zona">
<h1>Casas y pisos {op_txt} en {e(nombre)}</h1>
<p class="entradilla">{verbo} vivienda en {e(nombre)}{(' (' + e(comarca) + ')') if comarca else ''} con Inmobiliaria de Toledo.{precio_txt}</p>
{bloque_precio(nombre, venta, alquiler)}
{busq}
</section>
<section class="seccion">
<h2>Inmuebles {op_txt} en {e(nombre)}</h2>
{lista_inmuebles(filtro, nombre, op)}
<p><a href="{otra_ruta}">Ver también {('alquiler' if op=='venta' else 'venta')} en {e(nombre)}</a></p>
</section>
<section class="seccion texto">
<h2>{'Vivir' if op=='venta' else 'Alquilar'} en {e(nombre)}</h2>
{parrafos(texto_zona(slug, es_distrito) if slug else T.TOLEDO)}
{('<p>' + e(comparar(venta, nombre)) + '</p>') if op=='venta' and comparar(venta, nombre) else ''}
{('<p>' + e(ejemplo(venta, nombre)) + '</p>') if op=='venta' and ejemplo(venta, nombre) else ''}
<h2>Consejos para {('comprar' if op=='venta' else 'alquilar')} en {e(nombre)}</h2>
{''.join('<p>' + c + '</p>' for c in consejos_compra(nombre, op))}
</section>
{cta_valorar(nombre, zona_param)}
{cercanas(slug or '', op)}
"""
    titulo = f"Casas y pisos {op_txt} en {nombre} | Inmobiliaria de Toledo"
    desc = f"Pisos, casas y chalets {op_txt} en {nombre}.{precio_txt} Avisos de nuevos inmuebles y valoración gratis de tu vivienda."
    pagina(ruta, titulo, desc, cuerpo, migas=migas, prioridad="0.8")


def p_valorar_zona(nombre, ruta, venta, alquiler, migas, zona_param, slug=None, es_distrito=False):
    f_html, f_sch = faq([
        (f"¿Cuánto vale mi casa en {nombre}?",
         (f"El precio medio de oferta en {nombre} es de {m2(venta)} €/m² ({Z.FECHA_PRECIOS}). Multiplicado por los metros construidos de tu vivienda en Catastro da una primera cifra; luego se ajusta por estado, planta, ascensor, garaje y terraza."
          if venta else f"Depende de la calle, los metros y el estado. Pon la dirección en el valorador y te damos un precio; si en {nombre} no hay datos suficientes, te lo damos en 24 horas con testigos reales de tu zona.")),
        ("¿Necesito la referencia catastral?", "No. Basta con la dirección: el valorador busca tu vivienda en Catastro y coge los metros y el año de construcción."),
        ("¿Me vais a llamar?", "Solo si tú quieres. Te damos el precio en pantalla; si marcas que quieres el informe detallado, un agente te lo prepara."),
    ])
    cuerpo = f"""
<section class="cab-zona">
<h1>¿Cuánto vale mi casa en {e(nombre)}? Valoración gratis</h1>
<p class="entradilla">Calcula el precio de tu piso o casa en {e(nombre)} en un minuto, con los datos de Catastro. Gratis y sin compromiso.</p>
{bloque_precio(nombre, venta, alquiler)}
<a class="btn btn-grande" href="/valora-tu-vivienda/?zona={e(zona_param)}">Empezar la valoración</a>
</section>
<section class="seccion texto">
<h2>El mercado de vivienda en {e(nombre)}</h2>
{parrafos(texto_zona(slug, es_distrito) if slug else T.TOLEDO)}
{('<p>' + e(ejemplo(venta, nombre)) + '</p>') if ejemplo(venta, nombre) else ''}
<h2>Cómo calculamos lo que vale tu casa en {e(nombre)}</h2>
<p>Primero buscamos tu vivienda en Catastro para tener los metros construidos reales y el año de construcción. Después aplicamos el precio medio por metro de la zona y lo ajustamos por lo que de verdad mueve el precio: estado, planta y ascensor, garaje, terraza, piscina y si es exterior.</p>
<p>Si quieres vender, el siguiente paso es el informe con testigos reales de tu zona: viviendas parecidas a la tuya, cerca y recientes, con sus metros y precios. Es lo que te permite salir al mercado con un precio que se vende y defenderlo ante cualquier comprador.</p>
<p><a href="/guias/cuanto-vale-mi-casa/">Cómo se calcula el precio de una vivienda</a> · <a href="/guias/vender-casa-en-toledo/">Guía para vender</a></p>
</section>
{f_html}
"""
    pagina(ruta, f"¿Cuánto vale mi casa en {nombre}? Valoración gratis online | Inmobiliaria de Toledo",
           f"Valora gratis tu vivienda en {nombre}: pon la dirección, cogemos los metros de Catastro y te damos el precio al momento. Informe con testigos reales de tu zona.",
           cuerpo, migas=migas, schemas=[f_sch], prioridad="0.8")


def p_hub_zona(m):
    slug, nombre, comarca, _km, venta, alquiler, busq = m
    cuerpo = f"""
<section class="cab-zona">
<h1>Inmobiliaria en {e(nombre)}</h1>
<p class="entradilla">Compra, venta y alquiler de viviendas en {e(nombre)} ({e(comarca)}, Toledo). Trabajamos {e(nombre)} desde nuestra oficina de Toledo.</p>
{bloque_precio(nombre, venta, alquiler)}
</section>
<section class="seccion tres">
<a class="caja" href="/venta-viviendas/{slug}/"><h2>Comprar en {e(nombre)}</h2><p>Casas, pisos y chalets en venta.</p></a>
<a class="caja" href="/alquiler-viviendas/{slug}/"><h2>Alquilar en {e(nombre)}</h2><p>Viviendas en alquiler.</p></a>
<a class="caja caja-roja" href="/valorar-vivienda/{slug}/"><h2>Vender en {e(nombre)}</h2><p>¿Cuánto vale tu casa? Te lo decimos gratis.</p></a>
</section>
<section class="seccion texto">
<h2>Comprar, vender y alquilar en {e(nombre)}</h2>
{parrafos(texto_zona(slug, False))}
{('<p>' + e(comparar(venta, nombre)) + '</p>') if comparar(venta, nombre) else ''}
<p>Desde nuestra oficina de Toledo llevamos {e(nombre)} y el resto de {e(comarca)}: valoramos tu vivienda con datos de Catastro y testigos de la zona, la publicamos en los principales portales y en nuestras campañas, y la cruzamos con los compradores que ya nos han pedido aviso en {e(nombre)}.</p>
{('<p class="nota">Lo que más se busca en ' + e(nombre) + ': ' + ', '.join('«' + e(b) + '»' for b in busq) + '.</p>') if busq else ''}
</section>
{cercanas(slug)}
"""
    pagina(f"/zona/{slug}/", f"Inmobiliaria en {nombre} (Toledo) · Comprar, vender y alquilar | Inmobiliaria de Toledo",
           f"Inmobiliaria en {nombre}: casas y pisos en venta y alquiler y valoración gratis de tu vivienda." + (f" Precio medio {m2(venta)} €/m²." if venta else ""),
           cuerpo, migas=[("Inicio", "/"), ("Zonas", "/zonas/"), (nombre, f"/zona/{slug}/")], prioridad="0.8")


def p_zonas():
    d = "".join(f'<li><a href="/venta-viviendas/toledo/{x[0]}/">{e(x[1])}</a>{(" · " + m2(x[2]) + " €/m²") if x[2] else ""}</li>' for x in Z.DISTRITOS)
    grupos = {}
    for m in Z.MUNICIPIOS:
        grupos.setdefault(m[2], []).append(m)
    pueblos = ""
    for comarca, lista in grupos.items():
        pueblos += f"<h2>{e(comarca)}</h2><ul class='lista-zonas'>" + "".join(
            f'<li><a href="/zona/{m[0]}/">{e(m[1])}</a>{(" · " + m2(m[4]) + " €/m²") if m[4] else ""}</li>' for m in lista) + "</ul>"
    cuerpo = f"""<section class="cab-zona"><h1>Zonas en las que trabajamos</h1>
<p class="entradilla">Toledo capital y su área: La Sagra hasta Illescas y Seseña, y los Montes de Toledo.</p>
<p class="fuente">Precios medios de venta: {e(Z.FUENTE_PRECIOS)}.</p></section>
<section class="seccion"><h2>Toledo capital</h2><ul class="lista-zonas">{d}</ul>{pueblos}</section>"""
    pagina("/zonas/", "Zonas: Toledo, La Sagra y Montes de Toledo | Inmobiliaria de Toledo",
           "Barrios de Toledo y pueblos de alrededor en los que compramos, vendemos y alquilamos viviendas, con su precio medio por m².",
           cuerpo, migas=[("Inicio", "/"), ("Zonas", "/zonas/")], prioridad="0.7")


def p_valorador():
    opciones = '<option value="TOLEDO">Toledo</option>' + "".join(
        f'<option value="{e(m[1].upper())}">{e(m[1])}</option>' for m in Z.MUNICIPIOS)
    distritos = "".join(f'<option value="{d[0]}">{e(d[1])}</option>' for d in Z.DISTRITOS)
    cuerpo = f"""
<section class="valorador" id="valorador">
<h1>¿Cuánto vale tu casa? Valoración gratis al momento</h1>
<p class="entradilla">Pon la dirección: buscamos tu vivienda en Catastro, cogemos los metros y te damos el precio. Sin llamadas.</p>
<ol class="pasos-v" aria-label="Pasos"><li class="activo">Dirección</li><li>Tu vivienda</li><li>Tus datos</li><li>Precio</li></ol>

<form id="v-paso1" class="v-paso" novalidate>
  <label>Municipio<select name="municipio" id="v-municipio">{opciones}</select></label>
  <label id="v-distrito-l">Barrio (Toledo capital)<select name="distrito" id="v-distrito"><option value="">Elige el barrio</option>{distritos}</select></label>
  <label>Calle<input name="calle" id="v-calle" autocomplete="off" placeholder="Empieza a escribir el nombre de la calle" required>
    <ul id="v-calles" class="sugerencias" role="listbox"></ul></label>
  <label>Número<input name="numero" id="v-numero" inputmode="numeric" required></label>
  <button class="btn" type="submit">Buscar en Catastro</button>
  <p class="v-alt">¿Tienes la referencia catastral? <a href="#" id="v-usar-rc">Valorar con la referencia</a></p>
  <label id="v-rc-l" hidden>Referencia catastral (20 caracteres)<input name="rc" id="v-rc" maxlength="20"></label>
  <p class="form-msg" role="status"></p>
</form>

<form id="v-paso2" class="v-paso" hidden novalidate>
  <div id="v-inmuebles"></div>
  <div id="v-ficha" class="ficha-cat" hidden></div>
  <fieldset><legend>Cómo es tu vivienda</legend>
  <label>Tipo<select name="tipo"><option value="piso">Piso</option><option value="atico">Ático</option><option value="duplex">Dúplex</option><option value="chalet">Casa o chalet</option></select></label>
  <label>Habitaciones<input name="habitaciones" inputmode="numeric"></label>
  <label>Baños<input name="banos" inputmode="numeric"></label>
  <label>Estado<select name="estado"><option value="bueno">Buen estado</option><option value="reformado">Reformado</option><option value="reformar">A reformar</option><option value="nuevo">Obra nueva</option></select></label>
  <label>Planta<input name="planta" inputmode="numeric" placeholder="0 = bajo"></label>
  <label class="check"><input type="checkbox" name="ascensor"> Ascensor</label>
  <label class="check"><input type="checkbox" name="garaje"> Garaje</label>
  <label class="check"><input type="checkbox" name="terraza"> Terraza</label>
  <label class="check"><input type="checkbox" name="exterior" checked> Exterior</label>
  <label class="check"><input type="checkbox" name="piscina"> Piscina</label>
  <label>Metros construidos<input name="m2" id="v-m2" inputmode="numeric"></label>
  </fieldset>
  <button class="btn" type="submit">Siguiente</button>
  <p class="form-msg" role="status"></p>
</form>

<form id="v-paso3" class="v-paso" hidden novalidate>
  <p>Te enseñamos el precio en la pantalla siguiente. ¿A nombre de quién preparamos la valoración?</p>
  <label>Nombre<input name="nombre" required autocomplete="given-name"></label>
  <label>Apellidos<input name="apellidos" required autocomplete="family-name"></label>
  <label>Teléfono<input name="telefono" required inputmode="tel" autocomplete="tel"></label>
  <label>Email<input name="email" type="email" autocomplete="email"></label>
  <label>¿Qué piensas hacer?<select name="intencion"><option value="vender">Vender</option><option value="alquilar">Alquilar</option><option value="saber">Solo saber lo que vale</option><option value="comprar-otra">Vender para comprar otra</option></select></label>
  <label>¿Cuándo?<select name="plazo"><option value="ya">Ya</option><option value="3m">En los próximos 3 meses</option><option value="6m">En 6 meses</option><option value="mas">Más adelante</option></select></label>
  <label class="check"><input type="checkbox" name="informe" checked> Quiero también el informe detallado, con 10 testigos o los más cercanos a esa cifra (gratis)</label>
  <label class="check"><input type="checkbox" name="comercial" value="1"> Quiero que me escribáis por WhatsApp para actualizar la valoración y contarme vuestros servicios (opcional)</label>
  <label class="check"><input type="checkbox" name="rgpd" required> He leído la <a href="/privacidad/" target="_blank">política de privacidad</a> y acepto que {e(C.MARCA)} use mis datos para darme la valoración y contactarme sobre ella.</label>
  <button class="btn" type="submit">Ver el precio de mi casa</button>
  <p class="form-msg" role="status"></p>
</form>

<section id="v-paso4" class="v-paso" hidden aria-live="polite"></section>
<p class="aviso-legal-v">Valoración orientativa: precio medio de mercado de la zona, apoyado en viviendas comparables cuando las hay, y datos públicos de Catastro. No es una tasación oficial ni sirve para el banco.</p>
</section>
"""
    pagina("/valora-tu-vivienda/", "Valora tu vivienda gratis: ¿cuánto vale tu casa en Toledo? | Inmobiliaria de Toledo",
           "¿Quieres saber lo que vale tu casa? Pon la dirección y te damos el precio al momento con los datos de Catastro. Gratis, online y sin llamadas.",
           cuerpo, migas=[("Inicio", "/"), ("Valora tu vivienda", "/valora-tu-vivienda/")], prioridad="1.0",
           extra_head='<script src="/assets/js/valorador.js" defer></script>')


def p_buscar():
    opciones_zona = '<option value="">Todas</option><option value="toledo">Toledo capital</option>' + "".join(
        f'<option value="toledo/{d[0]}">Toledo · {e(d[1])}</option>' for d in Z.DISTRITOS) + "".join(
        f'<option value="{m[0]}">{e(m[1])}</option>' for m in Z.MUNICIPIOS)
    tipos = "".join(f'<option value="{t[0]}">{e(t[1])}</option>' for t in Z.TIPOS)
    carac = [("aire", "Aire acondicionado"), ("armarios", "Armarios empotrados"), ("ascensor", "Ascensor"),
             ("terraza", "Balcón y terraza"), ("exterior", "Exterior"), ("garaje", "Garaje"), ("jardin", "Jardín"),
             ("piscina", "Piscina"), ("trastero", "Trastero"), ("accesible", "Vivienda accesible"), ("lujo", "Vivienda de lujo")]
    caracs = "".join(f'<label class="check"><input type="checkbox" name="c" value="{k}"> {e(v)}</label>' for k, v in carac)
    cuerpo = f"""
<section class="buscar">
<h1 id="b-titulo">Buscar casas y pisos</h1>
<div class="b-cols">
<form id="filtros" class="filtros" aria-label="Filtros">
  <div class="op-tabs"><label><input type="radio" name="op" value="venta" checked><span>Comprar</span></label><label><input type="radio" name="op" value="alquiler"><span>Alquilar</span></label></div>
  <label>Zona<select name="zona">{opciones_zona}</select></label>
  <label>Tipo de inmueble<select name="tipo"><option value="">Todos</option>{tipos}</select></label>
  <fieldset><legend>Precio</legend><input name="min" inputmode="numeric" placeholder="Mín."><input name="max" inputmode="numeric" placeholder="Máx."></fieldset>
  <fieldset><legend>Tamaño (m²)</legend><input name="m2min" inputmode="numeric" placeholder="Mín."><input name="m2max" inputmode="numeric" placeholder="Máx."></fieldset>
  <fieldset><legend>Habitaciones</legend>{''.join(f'<label class="check"><input type="radio" name="hab" value="{v}"> {t}</label>' for v,t in [('','Indiferente'),('0','Estudios'),('1','1'),('2','2'),('3','3'),('4','4 o más')])}</fieldset>
  <fieldset><legend>Baños</legend>{''.join(f'<label class="check"><input type="radio" name="banos" value="{v}"> {t}</label>' for v,t in [('','Indiferente'),('1','1'),('2','2'),('3','3 o más')])}</fieldset>
  <fieldset><legend>Estado</legend>{''.join(f'<label class="check"><input type="checkbox" name="estado" value="{v}"> {t}</label>' for v,t in [('nuevo','Obra nueva'),('bueno','Buen estado'),('reformar','A reformar')])}</fieldset>
  <fieldset><legend>Características</legend>{caracs}</fieldset>
  <fieldset><legend>Planta</legend>{''.join(f'<label class="check"><input type="checkbox" name="planta" value="{v}"> {t}</label>' for v,t in [('ultima','Última planta'),('intermedia','Plantas intermedias'),('bajo','Bajos')])}</fieldset>
  <fieldset><legend>Situación</legend>{''.join(f'<label class="check"><input type="checkbox" name="situacion" value="{v}"> {t}</label>' for v,t in [('libre','Disponible'),('alquilada','Alquilada, con inquilinos'),('nuda','Nuda propiedad')])}</fieldset>
  <fieldset><legend>Publicado</legend><select name="fecha"><option value="">Indiferente</option><option value="2">Últimas 48 horas</option><option value="7">La última semana</option><option value="30">El último mes</option></select></fieldset>
  <fieldset><legend>Multimedia</legend><label class="check"><input type="checkbox" name="plano" value="1"> Con plano</label><label class="check"><input type="checkbox" name="tour" value="1"> Con visita virtual</label></fieldset>
  <label>Ordenar<select name="orden"><option value="reciente">Más recientes</option><option value="barato">Más baratos</option><option value="caro">Más caros</option><option value="m2">Más grandes</option></select></label>
</form>
<div><p id="b-total" role="status"></p><div id="resultados" class="rejilla"></div><div id="b-vacio" hidden>{lista_inmuebles(lambda i: False, 'esta zona', 'venta')}</div></div>
</div>
</section>
"""
    pagina("/buscar/", "Buscar casas y pisos en Toledo | Inmobiliaria de Toledo",
           "Busca pisos, casas, chalets, terrenos y locales en venta y alquiler en Toledo y alrededores, con todos los filtros.",
           cuerpo, migas=[("Inicio", "/"), ("Buscar", "/buscar/")], indexar=False,
           extra_head='<script src="/assets/js/buscar.js" defer></script>')


def p_inmueble(i):
    filas = []
    def f(k, t, fmt=lambda v: v):
        if i.get(k) not in (None, "", False):
            filas.append((t, fmt(i[k])))
    f("m2_construidos", "Superficie construida", lambda v: f"{v} m²")
    f("m2_utiles", "Superficie útil", lambda v: f"{v} m²")
    f("parcela_m2", "Parcela", lambda v: f"{v} m²")
    f("habitaciones", "Habitaciones")
    f("banos", "Baños")
    f("planta", "Planta")
    f("estado", "Estado", lambda v: {"nuevo": "Obra nueva", "bueno": "Segunda mano / buen estado", "reformar": "A reformar"}.get(v, v))
    f("orientacion", "Orientación")
    f("ano_construccion", "Año de construcción")
    f("calefaccion", "Calefacción")
    for k, t in [("ascensor", "Ascensor"), ("exterior", "Exterior"), ("terraza", "Terraza"), ("balcon", "Balcón"),
                 ("trastero", "Trastero"), ("piscina", "Piscina"), ("jardin", "Jardín"), ("aire", "Aire acondicionado"),
                 ("armarios", "Armarios empotrados"), ("accesible", "Vivienda accesible")]:
        if i.get(k) is True:
            filas.append((t, "Sí"))
    if i.get("garaje"):
        filas.append(("Garaje", "Incluido" if i["garaje"] == "incluido" else f"Opcional ({euros(i.get('garaje_precio', 0))})" if i.get("garaje_precio") else "Opcional"))
    cert = i.get("certificado") or {}
    if cert:
        filas.append(("Certificado energético", " · ".join(x for x in [
            f"Letra {cert['letra']}" if cert.get("letra") else "",
            f"Consumo {cert['consumo']} kWh/m² año" if cert.get("consumo") else "",
            f"Emisiones {cert['emisiones']} kg CO2/m² año" if cert.get("emisiones") else ""] if x) or "En trámite"))
    tabla = "".join(f"<tr><th>{e(a)}</th><td>{e(b)}</td></tr>" for a, b in filas)
    fotos = "".join(f'<img src="{e(u)}" alt="{e(i["titulo"])} · foto {n+1}" loading="lazy">' for n, u in enumerate(i.get("fotos") or []))
    sufijo = " al mes" if i["operacion"] == "alquiler" else ""
    sch = {"@context": "https://schema.org", "@type": "Offer", "price": i["precio"], "priceCurrency": "EUR",
           "itemOffered": {"@type": "Accommodation", "name": i["titulo"], "floorSize": {"@type": "QuantitativeValue", "value": i.get("m2_construidos"), "unitCode": "MTK"},
                           "numberOfRooms": i.get("habitaciones")}}
    cuerpo = f"""
<article class="ficha">
<h1>{e(i['titulo'])}</h1>
<p class="ficha-zona">{e(i.get('zona_nombre') or i['municipio'])}</p>
<p class="ficha-precio">{euros(i['precio'])}{sufijo}</p>
<div class="galeria">{fotos or '<div class="sin-foto">Fotos próximamente</div>'}</div>
<div class="ficha-cols"><div>
<h2>Descripción</h2><p>{e(i.get('descripcion',''))}</p>
<h2>Características</h2><table class="carac">{tabla}</table>
<p class="ref">Referencia: {e(i['ref'])}</p></div>
<aside class="contactar"><h2>¿Te interesa?</h2>
<form class="form-aviso" data-api="contacto" novalidate>
<input type="hidden" name="ref" value="{e(i['ref'])}">
<label>Nombre<input name="nombre" required></label><label>Teléfono<input name="telefono" required inputmode="tel"></label>
<label>Email<input name="email" type="email"></label><label>Mensaje<textarea name="mensaje">Quiero más información y visitar este inmueble.</textarea></label>
<label class="check"><input type="checkbox" name="rgpd" required> Acepto la <a href="/privacidad/">política de privacidad</a>.</label>
<button class="btn" type="submit">Pedir visita</button><p class="form-msg" role="status"></p></form>{contacto_rapido()}</aside></div>
</article>"""
    pagina(f"/inmueble/{i['ref']}/", f"{i['titulo']} · {euros(i['precio'])}{sufijo} | Inmobiliaria de Toledo",
           (i.get("descripcion") or i["titulo"])[:155], cuerpo,
           migas=[("Inicio", "/"), (i["municipio"], "/"), (i["titulo"], f"/inmueble/{i['ref']}/")], schemas=[sch], prioridad="0.7")


def p_vender():
    cuerpo = f"""<section class="cab-zona"><h1>Vender tu casa en Toledo</h1>
<p class="entradilla">Te decimos lo que vale, la enseñamos a quien de verdad puede comprarla y te acompañamos hasta el notario.</p></section>
<section class="seccion pasos"><ol>
<li><b>Valoración con testigos reales de tu zona.</b> Viviendas parecidas a la tuya, vendidas o anunciadas cerca, con sus metros y precios.</li>
<li><b>Revisamos los papeles:</b> nota simple del Registro, Catastro, certificado energético y cargas.</li>
<li><b>Fotos, plano y anuncio</b> en los principales portales y en nuestras campañas.</li>
<li><b>Compradores filtrados:</b> solo visitan quienes pueden pagarla.</li>
<li><b>Arras, contrato y notario</b> con todo revisado.</li></ol>
<a class="btn btn-grande" href="/valora-tu-vivienda/">Empezar por la valoración gratis</a></section>"""
    pagina("/vender/", "Vender tu casa en Toledo · Valoración gratis | Inmobiliaria de Toledo",
           "Vende tu casa o piso en Toledo y alrededores: valoración con testigos reales de tu zona, papeles revisados, publicidad en portales y compradores filtrados.",
           cuerpo, migas=[("Inicio", "/"), ("Vender", "/vender/")], prioridad="0.9")


def p_contacto():
    cuerpo = f"""<section class="cab-zona"><h1>Contacto</h1>
<p>{e(C.DIRECCION)}, {e(C.CP)} {e(C.CIUDAD)} · <a href="mailto:{C.EMAIL}">{C.EMAIL}</a></p>{contacto_rapido()}
<form class="form-aviso" data-api="contacto" novalidate>
<label>Nombre<input name="nombre" required></label><label>Teléfono<input name="telefono" required inputmode="tel"></label>
<label>Email<input name="email" type="email"></label><label>Mensaje<textarea name="mensaje" required></textarea></label>
<label class="check"><input type="checkbox" name="rgpd" required> Acepto la <a href="/privacidad/">política de privacidad</a>.</label>
<button class="btn" type="submit">Enviar</button><p class="form-msg" role="status"></p></form></section>"""
    pagina("/contacto/", "Contacto | Inmobiliaria de Toledo", "Contacta con Inmobiliaria de Toledo: C/ Aljibillo 1, Toledo.",
           cuerpo, migas=[("Inicio", "/"), ("Contacto", "/contacto/")], prioridad="0.5")


def p_legales():
    tit = f"{e(C.RAZON_SOCIAL)}, NIF {e(C.CIF)}"
    priv = f"""<section class="cab-zona legal"><h1>Política de privacidad</h1>
<h2>Responsable</h2><p>{tit}. Domicilio social: {e(C.DOMICILIO_SOCIAL)}. Oficina: {e(C.DIRECCION)}, {e(C.CP)} {e(C.CIUDAD)}. Correo: {e(C.EMAIL)}.</p>
<h2>Qué datos usamos</h2><p>Los que escribes en los formularios (nombre, teléfono, correo y lo que nos cuentas) y los datos públicos de Catastro de la vivienda que quieres valorar.</p>
<h2>Para qué y con qué base legal</h2><ul>
<li><b>Darte la valoración, la información o la visita que pides, y hablar contigo sobre ella.</b> Base: tu solicitud y tu consentimiento.</li>
<li><b>Enviarte por WhatsApp, correo o teléfono seguimiento comercial, valoraciones actualizadas o viviendas que te encajen.</b> Solo si marcas la casilla. Base: tu consentimiento.</li>
<li><b>Gestionar el encargo de venta, compra o alquiler.</b> Base: el contrato.</li></ul>
<p>Puedes retirar tu consentimiento cuando quieras contestando «no quiero más mensajes» o escribiendo a {e(C.EMAIL)}. No afecta a lo que ya se haya hecho.</p>
<h2>Cuánto tiempo</h2><p>Mientras dure tu solicitud o tu consentimiento y, después, el tiempo que exija la ley.</p>
<h2>Quién los recibe</h2><p>No los vendemos. Solo acceden a ellos los proveedores que nos prestan servicio de alojamiento, correo y mensajería, y las administraciones cuando la ley obliga. Algún proveedor de mensajería puede tratar datos fuera del Espacio Económico Europeo con las garantías que exige la normativa.</p>
<h2>La valoración online</h2><p>El precio lo calcula un programa con precios de la zona, viviendas comparables y los datos de Catastro. Es orientativo y no produce efectos legales. Puedes pedir que lo revise una persona.</p>
<h2>Tus derechos</h2><p>Acceso, rectificación, supresión, oposición, limitación y portabilidad escribiendo a {e(C.EMAIL)}. También puedes reclamar ante la Agencia Española de Protección de Datos (www.aepd.es).</p></section>"""
    pagina("/privacidad/", "Política de privacidad | Inmobiliaria de Toledo", "Política de privacidad de Inmobiliaria de Toledo.", priv, indexar=False)
    pagina("/aviso-legal/", "Aviso legal | Inmobiliaria de Toledo", "Aviso legal.",
           f"""<section class="cab-zona legal"><h1>Aviso legal</h1>
<h2>Titular</h2><p>{tit}. Domicilio social: {e(C.DOMICILIO_SOCIAL)}. Oficina: {e(C.DIRECCION)}, {e(C.CP)} {e(C.CIUDAD)}. {e(C.REGISTRO)}. Correo: {e(C.EMAIL)}.{(' Teléfono: ' + e(C.TELEFONO) + '.') if C.TELEFONO else ''}</p>
<h2>Uso de la web</h2><p>Los precios, superficies y características de los inmuebles son informativos y pueden cambiar. Las valoraciones son orientativas y no son una tasación oficial.</p>
<h2>Contenidos</h2><p>Los textos, el diseño y la marca de esta web son de su titular o se usan con permiso. Los datos de Catastro proceden de la Dirección General del Catastro.</p></section>""", indexar=False)
    pagina("/cookies/", "Cookies | Inmobiliaria de Toledo", "Política de cookies.",
           f'<section class="cab-zona legal"><h1>Política de cookies</h1><p>Esta web no usa cookies de publicidad ni de análisis. Contamos las visitas con los registros de nuestro servidor, sin cookies y sin identificar a nadie: la huella técnica que evita contar dos veces cambia cada día y se borra, y solo guardamos totales, también por país, ciudad aproximada, tipo de aparato y hora. La zona se calcula en nuestro servidor con la dirección IP, que no se guarda en el recuento. Solo usa almacenamiento técnico imprescindible para que funcionen los formularios.</p></section>', indexar=False)


def p_cinco():
    """Página de las campañas de Meta: valoración gratis con cinco datos."""
    opciones = '<option value="TOLEDO">Toledo</option>' + "".join(f'<option value="{e(m[1].upper())}">{e(m[1])}</option>' for m in Z.MUNICIPIOS)
    distritos = "".join(f'<option value="{d[0]}">{e(d[1])}</option>' for d in Z.DISTRITOS)
    cuerpo = f"""
<section class="valorador" id="cinco">
<h1>Tu casa, valorada gratis con solo 5 datos</h1>
<p class="entradilla">Online, sin visitas y al momento. Te damos el precio medio de mercado, apoyado en viviendas parecidas de tu zona.</p>
<form id="f5" class="v-paso" novalidate>
  <p class="d5"><b>1</b> ¿Dónde está?</p>
  <label>Municipio<select id="c-mun">{opciones}</select></label>
  <label id="c-dis-l">Barrio<select id="c-dis"><option value="">Elige el barrio</option>{distritos}</select></label>
  <label>Calle<input id="c-calle" autocomplete="off" placeholder="Escribe el nombre y elígela de la lista"><ul id="c-calles" class="sugerencias" role="listbox"></ul></label>
  <label>Número<input id="c-num" inputmode="numeric"></label>
  <div id="c-pisos"></div>
  <label><span class="d5"><b>2</b> ¿Qué es?</span><select id="c-tipo"><option value="piso">Piso</option><option value="atico">Ático</option><option value="duplex">Dúplex</option><option value="chalet">Casa o chalet</option></select></label>
  <label><span class="d5"><b>3</b> ¿Cómo está?</span><select id="c-estado"><option value="bueno">En buen estado</option><option value="reformado">Reformada</option><option value="reformar">Para reformar</option><option value="nuevo">Obra nueva</option></select></label>
  <label><span class="d5"><b>4</b> Tu nombre y apellidos</span><input id="c-nombre" autocomplete="name"></label>
  <label><span class="d5"><b>5</b> Tu móvil</span><input id="c-tel" inputmode="tel" autocomplete="tel"></label>
  <label class="check"><input type="checkbox" id="c-rgpd"> He leído la <a href="/privacidad/" target="_blank">política de privacidad</a> y quiero recibir la valoración de mi vivienda, también por WhatsApp.</label>
  <label class="check"><input type="checkbox" id="c-com"> Quiero que me escribáis por WhatsApp para actualizar la valoración y contarme vuestros servicios (opcional).</label>
  <button class="btn btn-grande" type="submit">Ver lo que vale mi casa</button>
  <p class="form-msg" role="status"></p>
</form>
<section id="r5" class="v-paso" hidden aria-live="polite"></section>
<p class="aviso-legal-v">Valoración orientativa con precios de la zona, viviendas comparables y datos públicos de Catastro. No es una tasación oficial.</p>
</section>"""
    pagina("/valora-en-5-datos/", "Valora gratis tu casa con 5 datos | Inmobiliaria de Toledo", "Valoración gratis y online de tu vivienda en Toledo y alrededores con solo 5 datos.", cuerpo, indexar=False,
           extra_head='<script src="/assets/js/cinco.js" defer></script>')


def p_plantilla():
    """Molde de las páginas que genera el CRM (ficha, agenda, valoración y dossier)."""
    pagina("/%%RUTA%%/", "%%TITULO%%", "%%DESC%%", "%%CUERPO%%", indexar=False)
    viejo = os.path.join(OUT, "%%RUTA%%")
    shutil.move(os.path.join(viejo, "index.html"), os.path.join(OUT, "crm", "_plantilla.html"))
    os.rmdir(viejo)


def p_guias():
    lista = ""
    for slug, tit, desc, secciones in T.GUIAS:
        cuerpo = f'<article class="cab-zona texto"><h1>{e(tit)}</h1><p class="entradilla">{e(desc)}</p>'
        for h, ps in secciones:
            cuerpo += f"<h2>{e(h)}</h2>" + "".join(f"<p>{e(x)}</p>" for x in ps)
        cuerpo += '<p class="fuente">Información general, no sustituye al asesoramiento fiscal o legal de tu caso.</p></article>'
        cuerpo += cta_valorar("Toledo", "toledo")
        pagina(f"/guias/{slug}/", f"{tit} | Inmobiliaria de Toledo", desc, cuerpo,
               migas=[("Inicio", "/"), ("Guías", "/guias/"), (tit, f"/guias/{slug}/")], prioridad="0.7",
               schemas=[{"@context": "https://schema.org", "@type": "Article", "headline": tit, "description": desc,
                         "author": {"@type": "Organization", "name": C.MARCA}, "datePublished": HOY}])
        lista += f'<li><a href="/guias/{slug}/">{e(tit)}</a> — {e(desc)}</li>'
    pagina("/guias/", "Guías para comprar, vender y alquilar en Toledo | Inmobiliaria de Toledo",
           "Guías prácticas para vender tu casa, comprar vivienda, alquilar y saber cuánto vale tu piso en Toledo.",
           f'<section class="cab-zona texto"><h1>Guías para comprar, vender y alquilar en Toledo</h1><ul>{lista}</ul></section>',
           migas=[("Inicio", "/"), ("Guías", "/guias/")], prioridad="0.7")


# ------------------------------------------------------------------- blog
def tarjeta_articulo(a):
    return (f'<article class="art-tarjeta"><p class="art-fecha"><time datetime="{a["fecha"]}">{B.fecha_larga(a["fecha"])}</time></p>'
            f'<h3><a href="{a["ruta"]}">{e(a["titulo"])}</a></h3><p>{e(a["descripcion"])}</p></article>')


def bloque_blog():
    if not ARTICULOS:
        return ""
    return ('<section class="seccion"><h2>Últimos artículos del blog</h2><div class="art-rejilla">'
            + "".join(tarjeta_articulo(a) for a in ARTICULOS[:3])
            + '</div><p><a href="/blog/">Ver todos los artículos</a></p></section>')


def p_blog():
    for i, a in enumerate(ARTICULOS):
        url = BASE + a["ruta"]
        indice = ""
        if len(a["indice"]) >= 3:
            indice = ('<nav class="art-indice" aria-label="En este artículo"><p class="art-indice-tit">En este artículo</p><ol>'
                      + "".join(f'<li><a href="#{ancla}">{e(t)}</a></li>' for ancla, t in a["indice"]) + "</ol></nav>")
        otros = [x for x in ARTICULOS if x is not a][:3]
        mas = ""
        if otros:
            mas = ('<section class="seccion"><h2>Sigue leyendo</h2><div class="art-rejilla">'
                   + "".join(tarjeta_articulo(x) for x in otros) + "</div></section>")
        minutos = max(1, round(a["palabras"] / 220))
        cuerpo = f"""
<article class="cab-zona texto articulo">
<h1>{e(a["titulo"])}</h1>
<p class="art-autor">Por <b>{e(B.AUTOR)}</b> · <time datetime="{a["fecha"]}">{B.fecha_larga(a["fecha"])}</time> · {minutos} min de lectura</p>
<p class="entradilla">{e(a["descripcion"])}</p>
{indice}
{a["html"]}
<p class="fuente">Información general, no sustituye al asesoramiento fiscal o legal de tu caso.</p>
</article>
{cta_valorar("Toledo", "toledo")}
{mas}"""
        sch = {"@context": "https://schema.org", "@type": "BlogPosting", "headline": a["titulo"],
               "description": a["descripcion"], "datePublished": a["fecha"], "dateModified": a["fecha"],
               "inLanguage": "es-ES", "mainEntityOfPage": url, "keywords": a["palabra_clave"],
               "wordCount": a["palabras"],
               "author": {"@type": "Person", "name": B.AUTOR},
               "publisher": {"@type": "Organization", "name": C.MARCA, "url": BASE}}
        if C.LOGO:
            sch["publisher"]["logo"] = {"@type": "ImageObject", "url": BASE + "/assets/img/logo.png"}
        extra = (f'<meta property="article:published_time" content="{a["fecha"]}">\n'
                 f'<meta property="article:author" content="{e(B.AUTOR)}">\n<meta name="author" content="{e(B.AUTOR)}">')
        pagina(a["ruta"], f'{a["titulo"]} | Inmobiliaria de Toledo', a["descripcion"], cuerpo,
               migas=[("Inicio", "/"), ("Blog", "/blog/"), (a["titulo"], a["ruta"])], schemas=[sch],
               prioridad="0.7", extra_head=extra, og_tipo="article", lastmod=a["fecha"])
    lista = "".join(tarjeta_articulo(a) for a in ARTICULOS) or "<p>Muy pronto, el primer artículo.</p>"
    pagina("/blog/", "Blog de vivienda en Toledo: comprar, vender y alquilar | Inmobiliaria de Toledo",
           "Artículos diarios sobre el mercado de la vivienda en Toledo y alrededores: precios por barrio, cómo vender, comprar o alquilar, impuestos y trámites.",
           f'<section class="cab-zona"><h1>Blog de vivienda en Toledo</h1><p class="entradilla">Un artículo nuevo cada día sobre comprar, vender y alquilar en Toledo capital y los pueblos de alrededor. Escribe {e(B.AUTOR)}.</p></section>'
           f'<section class="seccion"><div class="art-rejilla">{lista}</div></section>',
           migas=[("Inicio", "/"), ("Blog", "/blog/")], prioridad="0.8",
           lastmod=ARTICULOS[0]["fecha"] if ARTICULOS else None)
    # RSS
    items = "".join(
        f"<item><title>{e(a['titulo'])}</title><link>{BASE}{a['ruta']}</link><guid>{BASE}{a['ruta']}</guid>"
        f"<pubDate>{date.fromisoformat(a['fecha']).strftime('%a, %d %b %Y')} 08:00:00 +0100</pubDate>"
        f"<dc:creator>{e(B.AUTOR)}</dc:creator><description>{e(a['descripcion'])}</description></item>"
        for a in ARTICULOS[:30])
    os.makedirs(os.path.join(OUT, "blog"), exist_ok=True)
    with open(os.path.join(OUT, "blog", "feed.xml"), "w", encoding="utf-8") as f:
        f.write(f'<?xml version="1.0" encoding="UTF-8"?>\n<rss version="2.0" xmlns:dc="http://purl.org/dc/elements/1.1/"><channel>'
                f"<title>Blog de {e(C.MARCA)}</title><link>{BASE}/blog/</link><language>es-es</language>"
                f"<description>Vivienda en Toledo y alrededores</description>{items}</channel></rss>\n")


# ------------------------------------------------------------------- main
def main():
    if os.path.exists(OUT):
        shutil.rmtree(OUT)
    shutil.copytree(os.path.join(RAIZ, "common"), os.path.join(OUT, "assets"))
    shutil.copytree(os.path.join(RAIZ, "api"), os.path.join(OUT, "api"))
    shutil.copytree(os.path.join(RAIZ, "crm"), os.path.join(OUT, "crm"))  # CRM privado (no se indexa)
    with open(os.path.join(OUT, "crm", "_empresa.json"), "w", encoding="utf-8") as f:  # datos de empresa para el informe
        json.dump({k: getattr(C, k) for k in ("MARCA", "RAZON_SOCIAL", "CIF", "DIRECCION", "CP", "CIUDAD", "EMAIL", "TELEFONO", "DOMINIO")}, f, ensure_ascii=False)
    # datos de zonas para el valorador (sin inventar precios)
    precios = {"toledo": {"venta": Z.TOLEDO_VENTA, "alquiler": Z.TOLEDO_ALQUILER, "nombre": "Toledo"}}
    for d in Z.DISTRITOS:
        precios["toledo/" + d[0]] = {"venta": d[2], "alquiler": None, "nombre": d[1]}
    for m in Z.MUNICIPIOS:
        precios[m[0]] = {"venta": m[4], "alquiler": m[5], "nombre": m[1], "catastro": m[1].upper()}
    with open(os.path.join(OUT, "api", "precios.json"), "w", encoding="utf-8") as f:
        json.dump({"fuente": Z.FUENTE_PRECIOS, "zonas": precios}, f, ensure_ascii=False, indent=1)
    with open(os.path.join(OUT, "assets", "inmuebles.json"), "w", encoding="utf-8") as f:
        json.dump(INMUEBLES, f, ensure_ascii=False)

    p_inicio()
    p_valorador()
    p_cinco()
    p_plantilla()
    p_buscar()
    p_vender()
    p_contacto()
    p_zonas()
    p_legales()
    p_guias()
    p_blog()

    # Toledo capital
    tol_migas = lambda op, extra=None: [("Inicio", "/"), (("Venta" if op == "venta" else "Alquiler") + " en Toledo", f"/{op}-viviendas/toledo/")] + (extra or [])
    for op, _, _ in Z.OPERACIONES:
        p_zona_venta_alquiler(op, "Toledo capital", f"/{op}-viviendas/toledo/", Z.TOLEDO_VENTA, Z.TOLEDO_ALQUILER,
                              lambda i, op=op: i["operacion"] == op and i["municipio"] == "Toledo",
                              tol_migas(op), [], "toledo")
        for d in Z.DISTRITOS:
            p_zona_venta_alquiler(op, f"{d[1]} (Toledo)", f"/{op}-viviendas/toledo/{d[0]}/", d[2], None,
                                  lambda i, op=op, d=d: i["operacion"] == op and i.get("zona") == d[0],
                                  tol_migas(op, [(d[1], f"/{op}-viviendas/toledo/{d[0]}/")]), d[3], "toledo/" + d[0], slug=d[0], es_distrito=True)
    p_valorar_zona("Toledo", "/valorar-vivienda/toledo/", Z.TOLEDO_VENTA, Z.TOLEDO_ALQUILER,
                   [("Inicio", "/"), ("Valorar en Toledo", "/valorar-vivienda/toledo/")], "toledo")
    for d in Z.DISTRITOS:
        p_valorar_zona(f"{d[1]} (Toledo)", f"/valorar-vivienda/toledo/{d[0]}/", d[2], None,
                       [("Inicio", "/"), ("Valorar en Toledo", "/valorar-vivienda/toledo/"), (d[1], f"/valorar-vivienda/toledo/{d[0]}/")], "toledo/" + d[0], slug=d[0], es_distrito=True)

    # Municipios
    for m in Z.MUNICIPIOS:
        slug, nombre, comarca, _km, venta, alquiler, busq = m
        p_hub_zona(m)
        for op, _, _ in Z.OPERACIONES:
            p_zona_venta_alquiler(op, nombre, f"/{op}-viviendas/{slug}/", venta, alquiler,
                                  lambda i, op=op, nombre=nombre: i["operacion"] == op and i["municipio"] == nombre,
                                  [("Inicio", "/"), (nombre, f"/zona/{slug}/"), ("Venta" if op == "venta" else "Alquiler", f"/{op}-viviendas/{slug}/")],
                                  busq, slug, comarca, slug=slug)
        p_valorar_zona(nombre, f"/valorar-vivienda/{slug}/", venta, alquiler,
                       [("Inicio", "/"), (nombre, f"/zona/{slug}/"), ("Valorar", f"/valorar-vivienda/{slug}/")], slug, slug=slug)

    # Fichas
    for i in INMUEBLES:
        p_inmueble(i)

    # sitemap, robots, llms, 404, htaccess
    with open(os.path.join(OUT, "sitemap.xml"), "w", encoding="utf-8") as f:
        f.write('<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n')
        for ruta, pr, lm in PAGINAS:
            f.write(f"<url><loc>{BASE}{ruta}</loc><lastmod>{lm}</lastmod><priority>{pr}</priority></url>\n")
        f.write("</urlset>\n")
    with open(os.path.join(OUT, "robots.txt"), "w") as f:
        f.write(f"User-agent: *\nAllow: /\nAllow: /api/inmuebles.php\nDisallow: /api/\nDisallow: /crm/\nSitemap: {BASE}/sitemap.xml\nSitemap: {BASE}/api/inmuebles.php?mapa=1\n")
    with open(os.path.join(OUT, "llms.txt"), "w", encoding="utf-8") as f:
        f.write(f"# {C.MARCA}\n\n> Inmobiliaria en Toledo capital y alrededores (La Sagra hasta Illescas y Seseña; Montes de Toledo). Compra, venta y alquiler de viviendas y valoración gratis online con datos de Catastro.\n\n"
                f"- Oficina: {C.DIRECCION}, {C.CP} {C.CIUDAD}\n- Email: {C.EMAIL}\n- Valorador: {BASE}/valora-tu-vivienda/\n- Zonas: {BASE}/zonas/\n- Blog: {BASE}/blog/\n")
    shutil.copy(os.path.join(RAIZ, "htaccess.txt"), os.path.join(OUT, ".htaccess"))
    # Verificación de Google Search Console: no quitar
    with open(os.path.join(OUT, "google5d52ce0a5b57aea7.html"), "w") as f:
        f.write("google-site-verification: google5d52ce0a5b57aea7.html")
    pagina("/404/", "Página no encontrada | Inmobiliaria de Toledo", "Página no encontrada.",
           '<section class="cab-zona"><h1>Esta página no existe</h1><p><a class="btn" href="/">Ir al inicio</a> <a class="btn" href="/valora-tu-vivienda/">Valorar mi vivienda</a></p></section>', indexar=False)
    shutil.move(os.path.join(OUT, "404", "index.html"), os.path.join(OUT, "404.html"))
    shutil.rmtree(os.path.join(OUT, "404"))
    print(f"{len(PAGINAS)} páginas indexables generadas en {OUT}/ · {len(INMUEBLES)} inmuebles")


if __name__ == "__main__":
    main()
