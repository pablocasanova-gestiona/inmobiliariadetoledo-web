# Instrucciones para Claude en este repositorio
Web estática generada con Python (`gen.py`) + API en PHP (`api/`). Inmobiliaria de Toledo; titular de la web: IWEI, S.L..
- Antes de hacer push: `python3 gen.py prod` y `python3 gen.py preview` sin errores, y `php -l` de cada `api/*.php`.
- No inventes precios, teléfonos, horarios, opiniones de clientes ni inmuebles. Lo que falte va vacío en `config.py`.
- Precios por zona solo del informe público citado en `zonas.py`.
- Diseño: fondo claro, rojo #C60B12 y oscuro #1E130D; en el móvil el menú va abajo.
- Los datos de contactos nunca van al repositorio ni a la carpeta pública.

## Blog (artículo diario)
- Artículos en `blog/AAAA-MM-DD-slug.md` con cabecera `titulo`, `descripcion`, `fecha`, `palabra_clave` (ver `blog.py`). Temas en `blog/TEMAS.md`.
- Autor siempre **Pablo Casanova Freije** (lo pone `blog.py`; no se cambia).
- Mínimo 1.000 palabras, en castellano de España, frases cortas y claras, sin relleno. Título con la búsqueda principal.
- Precios: solo los de `zonas.py`, citando el informe. Leyes, impuestos, tipos y plazos: solo comprobados ese día en fuente oficial (BOE, DOCM, Agencia Tributaria, Junta de Castilla-La Mancha, Ayuntamiento de Toledo, Registradores, Notarios) y enlazados en el artículo. Si no se puede comprobar, no se pone.
- Prohibido inventar casos de clientes, testimonios, cifras de ventas propias o citas.
- Cada artículo enlaza al menos a 3 páginas internas que existan (zona, valorador, guías u otro artículo) y termina invitando al valorador.
- No repetir tema ni palabra clave de un artículo ya publicado.
