# Instrucciones para Claude en este repositorio
Web estática generada con Python (`gen.py`) + API en PHP (`api/`). Inmobiliaria de Toledo (ASSYSS Inmobiliarias de Toledo, S.L.).
- Antes de hacer push: `python3 gen.py prod` y `python3 gen.py preview` sin errores, y `php -l` de cada `api/*.php`.
- No inventes precios, teléfonos, horarios, opiniones de clientes ni inmuebles. Lo que falte va vacío en `config.py`.
- Precios por zona solo del informe público citado en `zonas.py`.
- Diseño: fondo claro, rojo #C60B12 y oscuro #1E130D; en el móvil el menú va abajo.
- Los datos de contactos nunca van al repositorio ni a la carpeta pública.
