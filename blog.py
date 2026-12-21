# -*- coding: utf-8 -*-
"""Blog de Inmobiliaria de Toledo.

Cada artículo es un fichero Markdown en blog/AAAA-MM-DD-slug.md con esta cabecera:

---
titulo: Título del artículo (con la búsqueda principal)
descripcion: Resumen de 140-160 caracteres para Google
fecha: 2026-12-21
palabra_clave: cuánto vale mi casa en Toledo
---

Cuerpo en Markdown sencillo: «## Título», «### Subtítulo», párrafos, listas con «- » o «1. »,
**negrita**, *cursiva* y enlaces [texto](/ruta/). Los artículos con fecha futura no se publican.
Autor fijo: AUTOR (decisión de Pablo, 21/12/2026).
"""
import html
import os
import re
from datetime import date

AUTOR = "Pablo Casanova Freije"
CARPETA = os.path.join(os.path.dirname(os.path.abspath(__file__)), "blog")
MESES = ["enero", "febrero", "marzo", "abril", "mayo", "junio", "julio", "agosto",
         "septiembre", "octubre", "noviembre", "diciembre"]
CAMPOS = ("titulo", "descripcion", "fecha", "palabra_clave")


def fecha_larga(iso):
    a, m, d = (int(x) for x in iso.split("-"))
    return f"{d} de {MESES[m - 1]} de {a}"


def _en_linea(t):
    t = html.escape(t, quote=False)
    t = re.sub(r"\*\*(.+?)\*\*", r"<b>\1</b>", t)
    t = re.sub(r"(?<!\*)\*(?!\*)(.+?)(?<!\*)\*(?!\*)", r"<i>\1</i>", t)

    def enlace(m):
        url = m.group(2).replace('"', "%22")
        externo = url.startswith("http")
        extra = ' rel="noopener" target="_blank"' if externo else ""
        return f'<a href="{url}"{extra}>{m.group(1)}</a>'
    return re.sub(r"\[([^\]]+)\]\(([^)\s]+)\)", enlace, t)


def markdown(texto):
    """Markdown mínimo y sin dependencias. Devuelve (html, lista de (id, título) de los ##)."""
    salida, indice, parrafo, lista, tabla = [], [], [], None, []

    def cerrar():
        nonlocal parrafo, lista, tabla
        if tabla:
            filas = [[c.strip() for c in f.strip().strip("|").split("|")] for f in tabla
                     if not re.match(r"^\|?[\s:|-]+\|?$", f.strip())]
            cab, resto = filas[0], filas[1:]
            salida.append("<table><thead><tr>" + "".join(f"<th>{_en_linea(c)}</th>" for c in cab) + "</tr></thead><tbody>"
                          + "".join("<tr>" + "".join(f"<td>{_en_linea(c)}</td>" for c in f) + "</tr>" for f in resto)
                          + "</tbody></table>")
            tabla = []
        if parrafo:
            salida.append("<p>" + _en_linea(" ".join(parrafo)) + "</p>")
            parrafo = []
        if lista:
            tag, items = lista
            salida.append(f"<{tag}>" + "".join(f"<li>{_en_linea(i)}</li>" for i in items) + f"</{tag}>")
            lista = None

    for linea in texto.splitlines():
        s = linea.strip()
        if not s:
            cerrar()
            continue
        if s.startswith("|"):
            if parrafo or lista:
                t = tabla; tabla = []; cerrar(); tabla = t
            tabla.append(s)
            continue
        if tabla:
            cerrar()
        if s.startswith("### "):
            cerrar()
            salida.append(f"<h3>{_en_linea(s[4:])}</h3>")
        elif s.startswith("## "):
            cerrar()
            tit = s[3:].strip()
            ancla = re.sub(r"[^a-z0-9]+", "-", _sin_tildes(tit.lower())).strip("-")
            indice.append((ancla, tit))
            salida.append(f'<h2 id="{ancla}">{_en_linea(tit)}</h2>')
        elif re.match(r"^[-*] ", s) or re.match(r"^\d+\. ", s):
            if parrafo:
                salida.append("<p>" + _en_linea(" ".join(parrafo)) + "</p>")
                parrafo = []
            tag = "ul" if s[0] in "-*" else "ol"
            item = re.sub(r"^([-*]|\d+\.) ", "", s)
            if lista and lista[0] == tag:
                lista[1].append(item)
            else:
                cerrar()
                lista = (tag, [item])
        else:
            if lista:
                cerrar()
            parrafo.append(s)
    cerrar()
    return "\n".join(salida), indice


def _sin_tildes(t):
    for a, b in zip("áéíóúüñ", "aeiouun"):
        t = t.replace(a, b)
    return t


def leer(hoy=None):
    """Artículos publicados (fecha <= hoy), del más nuevo al más antiguo."""
    hoy = hoy or date.today().isoformat()
    arts = []
    if not os.path.isdir(CARPETA):
        return arts
    for nombre in sorted(os.listdir(CARPETA)):
        m = re.match(r"^(\d{4}-\d{2}-\d{2})-([a-z0-9-]+)\.md$", nombre)
        if not m:
            continue
        with open(os.path.join(CARPETA, nombre), encoding="utf-8") as f:
            bruto = f.read()
        cab = re.match(r"^---\n(.*?)\n---\n(.*)$", bruto, re.S)
        if not cab:
            raise SystemExit(f"blog/{nombre}: falta la cabecera --- ... ---")
        datos = {}
        for l in cab.group(1).splitlines():
            if ":" in l:
                k, v = l.split(":", 1)
                datos[k.strip()] = v.strip()
        falta = [c for c in CAMPOS if not datos.get(c)]
        if falta:
            raise SystemExit(f"blog/{nombre}: faltan campos {falta}")
        if datos["fecha"] != m.group(1):
            raise SystemExit(f"blog/{nombre}: la fecha del nombre y la de la cabecera no coinciden")
        if datos["fecha"] > hoy:
            continue
        cuerpo, indice = markdown(cab.group(2))
        palabras = len(re.sub(r"<[^>]+>", " ", cuerpo).split())
        arts.append({**datos, "slug": m.group(2), "html": cuerpo, "indice": indice, "palabras": palabras,
                     "ruta": f"/blog/{m.group(2)}/"})
    slugs = [a["slug"] for a in arts]
    if len(slugs) != len(set(slugs)):
        raise SystemExit("blog: hay dos artículos con el mismo slug")
    arts.sort(key=lambda a: (a["fecha"], a["slug"]), reverse=True)
    return arts
