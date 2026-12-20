# Web de Inmobiliaria de Toledo

- Generar: `python3 gen.py prod` → `out-prod/` (vista local: `python3 gen.py preview`).
- Publicación: push a `main` → GitHub Actions deja la web en la rama `publicado` → Plesk la vuelca en `httpdocs`.
- Zonas y precios: `zonas.py` (fuente: informe público de idealista; no inventar precios).
- Empresa: `config.py` (teléfono, WhatsApp y logo pendientes).
- Inmuebles: `datos/inmuebles.json` (lo rellenará el CRM).
- API PHP (`api/`): `catastro.php` (conector propio con Catastro), `valorar.php`, `aviso.php`, `contacto.php`.
  Los contactos se guardan en `../privado/contactos.sqlite`, fuera de la carpeta pública, y se avisa por correo.
  Ajustes privados opcionales en `../privado/ajustes.php` (destinatario del aviso, webhook del CRM).
