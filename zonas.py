# -*- coding: utf-8 -*-
"""Zonas de la web: Toledo capital (12 distritos, como Idealista) y municipios
del área (25 km + corredor de La Sagra hasta Illescas y Seseña).

Precios: informe público de precios de idealista, noviembre 2026
(venta: €/m² construido de oferta; alquiler: €/m²/mes). Solo se ponen los
precios que publica el informe; si un municipio no tiene dato, se deja None y
la web no inventa cifra (el valorador pasa a valoración manual en 24 h).
"""

FUENTE_PRECIOS = "Informe de precios de idealista, noviembre 2026"
FECHA_PRECIOS = "noviembre 2026"

# Precio medio de Toledo capital (venta y alquiler)
TOLEDO_VENTA = 2191
TOLEDO_ALQUILER = 11.1

# Distritos de Toledo capital: (slug, nombre, precio venta €/m² o None, búsquedas reales de Google)
DISTRITOS = [
    ("casco-historico", "Casco Histórico", 2342,
     ["pisos casco histórico Toledo", "venta pisos casco histórico de Toledo 2 habitaciones", "alquiler pisos casco histórico Toledo"]),
    ("antequeruela-y-covachuelas", "Antequeruela y Covachuelas", None, []),
    ("avda-europa-san-anton", "Avda. Europa - San Antón", 2492, []),
    ("azucaica", "Azucaica", None, []),
    ("buenavista-valparaiso-la-legua", "Buenavista - Valparaíso - La Legua", 2273, []),
    ("el-beato", "El Beato", None, []),
    ("la-reconquista", "La Reconquista", None, []),
    ("los-cigarrales-la-bastida", "Los Cigarrales - La Bastida", 2200, []),
    ("palomarejos", "Palomarejos", None, ["pisos en venta Toledo Palomarejos"]),
    ("santa-barbara", "Santa Bárbara", 2063, ["pisos en venta Toledo Santa Bárbara"]),
    ("santa-teresa-vista-hermosa", "Santa Teresa - Vista Hermosa", None, ["pisos obra nueva Toledo Santa Teresa"]),
    ("sta-ma-de-benquerencia", "Santa María de Benquerencia (Polígono)", 1926,
     ["pisos en venta polígono Toledo", "pisos alquiler Toledo polígono Santa María de Benquerencia"]),
]

# Municipios: (slug, nombre, comarca, km aprox. a Toledo por carretera, venta €/m², alquiler €/m², notas de búsqueda)
# km: orientativos para ordenar; no se publican.
MUNICIPIOS = [
    ("bargas", "Bargas", "La Sagra", 9, 1426, None, ["casas en venta Bargas", "casas en venta en Las Perdices Bargas", "casas bajas en venta en Bargas"]),
    ("olias-del-rey", "Olías del Rey", "La Sagra", 9, 1451, None, ["casas en venta Olías del Rey", "casas de una planta en Olías del Rey"]),
    ("arges", "Argés", "Montes de Toledo", 8, None, None, ["casas Argés", "casas nuevas Argés", "terreno en venta Argés"]),
    ("cobisa", "Cobisa", "Montes de Toledo", 9, None, None, ["chalet Cobisa", "chalet en Cobisa con piscina"]),
    ("burguillos-de-toledo", "Burguillos de Toledo", "Montes de Toledo", 10, None, None, []),
    ("nambroca", "Nambroca", "Montes de Toledo", 12, None, None, []),
    ("layos", "Layos", "Montes de Toledo", 12, None, None, []),
    ("magan", "Magán", "La Sagra", 14, 1421, None, []),
    ("mocejon", "Mocejón", "La Sagra", 15, None, None, []),
    ("guadamur", "Guadamur", "Montes de Toledo", 15, None, None, []),
    ("polan", "Polán", "Montes de Toledo", 17, 826, None, []),
    ("almonacid-de-toledo", "Almonacid de Toledo", "Montes de Toledo", 19, None, None, []),
    ("villaluenga-de-la-sagra", "Villaluenga de la Sagra", "La Sagra", 20, 1112, None, []),
    ("villaseca-de-la-sagra", "Villaseca de la Sagra", "La Sagra", 20, None, None, []),
    ("yuncler", "Yuncler", "La Sagra", 22, 1458, None, []),
    ("cabanas-de-la-sagra", "Cabañas de la Sagra", "La Sagra", 22, None, None, []),
    ("yunclillos", "Yunclillos", "La Sagra", 21, None, None, []),
    ("recas", "Recas", "La Sagra", 26, None, None, []),
    ("numancia-de-la-sagra", "Numancia de la Sagra", "La Sagra", 28, 1291, None, []),
    ("pantoja", "Pantoja", "La Sagra", 30, None, None, []),
    ("alameda-de-la-sagra", "Alameda de la Sagra", "La Sagra", 30, None, None, []),
    ("anover-de-tajo", "Añover de Tajo", "La Sagra", 30, None, None, []),
    ("lominchar", "Lominchar", "La Sagra", 29, None, None, []),
    ("yuncos", "Yuncos", "La Sagra", 30, 1666, None, ["pisos en venta Yuncos", "chalet en venta Yuncos"]),
    ("cedillo-del-condado", "Cedillo del Condado", "La Sagra", 32, 1727, None, []),
    ("el-viso-de-san-juan", "El Viso de San Juan", "La Sagra", 35, 1529, None, []),
    ("illescas", "Illescas", "La Sagra", 35, 1880, 11.2, ["pisos en venta Illescas", "pisos en venta Señorío de Illescas", "pisos en venta en Illescas centro", "chalet en venta Illescas"]),
    ("ugena", "Ugena", "La Sagra", 38, 1579, None, ["chalet en venta Ugena"]),
    ("yeles", "Yeles", "La Sagra", 40, 1883, None, []),
    ("esquivias", "Esquivias", "La Sagra", 40, None, None, []),
    ("carranque", "Carranque", "La Sagra", 40, 1871, None, ["chalet en venta Carranque"]),
    ("sesena", "Seseña", "La Sagra", 45, 1586, 10.2, ["pisos en venta Seseña", "pisos en venta Seseña Nuevo", "pisos en venta Seseña Viejo"]),
]

# Tipos de inmueble (igual que Idealista)
TIPOS = [
    ("pisos", "Pisos, áticos y dúplex"),
    ("chalets", "Casas y chalets"),
    ("obra-nueva", "Obra nueva"),
    ("terrenos", "Terrenos"),
    ("locales", "Locales"),
    ("garajes", "Garajes"),
]

OPERACIONES = [("venta", "comprar", "en venta"), ("alquiler", "alquilar", "en alquiler")]


def municipio(slug):
    for m in MUNICIPIOS:
        if m[0] == slug:
            return m
    return None


def distrito(slug):
    for d in DISTRITOS:
        if d[0] == slug:
            return d
    return None
