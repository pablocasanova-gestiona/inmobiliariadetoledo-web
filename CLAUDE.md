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

## CRM (`crm/`)
- PHP + SQLite en `<dominio>/privado/crm.sqlite` (fuera de la carpeta pública). Se publica en `/crm/` (noindex, bloqueado en robots; `crm/_*` prohibido en .htaccess).
- Solo funciona con https. Entrada con correo y contraseña; el primer acceso de Dirección usa un código de un solo uso (en el código solo está su huella SHA-256).
- Al abrir el panel importa solo los contactos nuevos de la web (`privado/contactos.sqlite`): valoraciones → vendedor + inmueble en captación; avisos → comprador/inquilino; contacto → otro. Detecta duplicados por teléfono (últimas 9 cifras) o correo.
- En las consultas SQL, cadenas siempre entre comillas simples (nunca dobles).
- Antes de hacer push: `php -l crm/*.php` y probar en local con `INMO_PRIVADO=/tmp/x php -S 127.0.0.1:8099 -t out-prod`.
- Valoraciones (`crm/_valorar.php`, `crm/informe.php`): método de comparación con homogeneización (superficie, estado, planta/ascensor, antigüedad, extras; descuento de negociación en precios de oferta). Testigos con ajuste total fuera de ±30 % o atípicos (>2,5 MAD) no cuentan salvo que se fuercen. Informe completo con ≥10 testigos válidos; si no, «provisional». El informe NO es tasación oficial (Orden ECO/805/2003 solo como criterio técnico) y lo dice.
- Testigos de Idealista/Fotocasa: solo con el botón de marcadores que pulsa una persona en el anuncio que está viendo (`#captura/…`). Prohibido rastrear los portales con robots o saltarse sus protecciones.
- Informe v2 (`crm/informe.php` + `crm/informe.css`): enlace público `/informe/<token>/` (con fotos) y `/informe/<token>/sin-fotos/` (reglas en htaccess). noindex por cabecera; no se bloquea en robots para que WhatsApp pueda generar la vista previa.
- Fotos del informe en `privado/fotos-valoraciones/<id>/NNN.jpg` (la primera es la portada). Plano catastral + PNOA (IGN, CC BY 4.0) en `privado/cache-mapas/`, generado al consultar Catastro desde el CRM.
- Catastro: m², año, uso, participación, parcela y coordenadas son públicos. El valor catastral NO: solo se mete a mano desde el recibo del IBI.
- Tendencia (`val_tendencia`): serie mensual `serie_precios` (prioridad Notariado > idealista > otra > banco de testigos, mín. 3 meses). Estable si varía < 0,25 % al mes. Sin datos suficientes, el informe lo dice: nunca se inventa una tendencia.
- Visitas del cliente: cuentan solo las del enlace con token y no las de robots de vista previa. La primera crea la tarea «Llamar: ha abierto su informe». Pedir visita desde el informe crea contacto + tarea (ref `VAL-AAAA-NNNN`).
- Informe v3: documento por páginas A4 (`.pag`) con cabecera de marca, pie con la marca IT y numeración «n / total» en cada página; logos en `crm/img/`. La impresión no debe tomar el diseño móvil (media query `screen and`). Antes de hacer push, comprobar que ninguna página desborda al imprimir.
- Orden: resumen con la HORQUILLA al principio; el valor exacto y el precio de salida van en la página «Su valoración», después del método y los testigos.
- Datos oficiales (`crm/_oficiales.php`): API del INE (series fijas de la provincia de Toledo e IPV de Castilla-La Mancha), caché de 7 días en `privado/cache-oficiales/`. Notariado: sin API; se copia a mano en Mercado (`zona_notariado`). No inventar ningún dato: si falta, la página no sale.
- Logo: NUNCA sobre fondo oscuro (ni el logo ni la marca IT). Portada y pie de página van sobre fondo claro.
- Revisión obligatoria antes de emitir: borrador → «Dar por revisada» → emitir. Cualquier cambio (vivienda, testigos, Catastro, ajuste) vuelve la valoración a borrador.
- Ajuste del agente (`VAL_CRITERIOS` en `_valorar.php`): solo criterios que la homogeneización no recoge; cada uno con su margen y tope total ±15 %. Cada criterio con ajuste necesita la nota del agente. «Buscar la justificación» (`val_justificar`) compara en el banco de testigos de la zona los anuncios que mencionan el atributo frente a los que no, avisa de solapes y de valores fuera del rango de los testigos. No se inventan pruebas: si no hay datos, lo dice.

## Tu día (`crm/_guia.php`)
- Al abrir el CRM, tarjeta a tarjeta: qué hacer, por qué, qué decir y botones. Orden: visita pedida > ha abierto su informe > contactos nuevos > seguimientos vencidos/hoy > valoraciones > cruces > anuncios de portales. Cada resultado (contestó, cita, no contesta, no le interesa…) se anota y programa solo el siguiente paso.
- El botón de WhatsApp solo sale si el contacto tiene `consentimiento=1`. Nunca mensajes comerciales sin consentimiento (LSSI art. 21; política de WhatsApp).

## Captación desde alertas (`crm/_alertas.php`)
- Se leen SOLO los correos de alertas que los portales envían a nuestro buzón (Microsoft Graph, permiso de aplicación; config en `privado/alertas.json`, nunca en el repo). Prohibido rastrear los portales.
- Lector de Idealista comprobado con una alerta real; Fotocasa y pisos.com tienen lector genérico hasta tener su primera alerta real.
- Cada anuncio → testigo (oferta, con enlace). Si no hay señales de agencia → paso de captación con prevaloración orientativa. El primer contacto lo hace una persona por el canal del anuncio; el seguimiento automático por WhatsApp solo después de que el propietario conteste o pida la valoración.
- Cron cada hora en el servidor: `php crm/_alertas.php`.
- Entrada del equipo: `/area-privada/` (htaccess → crm/index.php). `/crm/` redirige ahí. CRM solo con colores de marca: rojo, oscuro, crema y blanco.

## Niveles, proceso y publicación (22/12/2026, pedido por Pablo)
- **Niveles** (`crm/_permisos.php`): Dirección, Coordinación, Jefe de Ventas, Comercial. Cada orden nueva de la API va en `CRM_ACCIONES` con su permiso y, si toca una ficha, en `perm_guardia`. Dirección lo puede todo; el resto se cambia en Equipo. Contraseña: mínimo 10, letras y números. «Mantener conectado» 30 días y «Recuperar contraseña» por correo (en la base solo la huella).
- **Proceso** (`crm/_proceso.php`): fases y pasos de vendedor y comprador, con sus textos. Todo lo que se dice al cliente tiene que ser verdad: la valoración de los 20 días se recalcula con datos (Pablo pidió subirla un 1 % fijo; no se hace), «tenemos clientes que buscan» solo sale si hay cruces, y se dice cuántos testigos hay.
- **WhatsApp automático y bot: preparados, sin conectar** (decisión de Pablo). El mensaje sale escrito y lo envía una persona. Para conectar: enviar desde `proc_tarjetas` los pasos con `mensaje=true` y llamar a `proc_respuesta(...,'enviado')`. Sin `consentimiento` no hay mensajes comerciales: se llama.
- **Páginas del cliente** (`_vista.php`): `/valoracion/`, `/agenda/`, `/ficha/`, `/dossier/`, `/inmueble/IT-…/`. Plantilla generada por `gen.py` (`p_plantilla`). El dossier no se abre hasta que Dirección lo aprueba.
- **Publicar** (`_publicar.php`): solo con ficha completa y contrato subido. WEB al momento (`/api/inmuebles.php`); los demás portales, a mano hasta tener conexión.
- **Campañas de Meta**: llevan a `/valora-en-5-datos/?utm_source=meta&utm_campaign=…`; el contacto entra con origen «Campaña Meta».
- Facturación: solo la pestaña (aparcado). Firma de contratos: la diseña Dignalia.

## Marketing (22/12/2026, pedido por Pablo)
- `crm/_marketing.php` + `crm/marketing.js`: pestaña Marketing. Diseños en `crm/_campanas.json` y ficheros en `common/meta/` (f = publicación, h = historia, r = reel). Centros de zona en `crm/_zonas_meta.json`.
- Conector propio con la API de Meta (v27.0). Se entra con «Conectar con Facebook» (`crm/meta.php`, un código de un solo uso con `state` y cookie propia); la llave y la clave de la aplicación viven en `privado/meta.json`; nunca al repositorio ni al navegador.
- **La campaña se crea siempre en pausa**; solo gasta al pulsar «Activar» (permiso `marketing_gasto`, confirmando el total). Tope por campaña en `ajustes.mk_tope`.
- Categoría especial «Vivienda»: radio mínimo 15 km, 18-65+, sin sexo, sin código postal ni zonas excluidas; `advantage_audience` explícito; `dsa_beneficiary` y `dsa_payor` obligatorios en la UE. No quitar.
- Contactos por campaña: `utm_campaign=<diseño>-c<id>`.
- La web no lleva píxel de Meta (no hay cookies de publicidad): se optimiza a clics.

## Documentación del inmueble (22/12/2026, pedido por Pablo)
- `crm/documentos.js`: pestaña `#i/<id>/doc`. Prescritos: nota simple, escritura, IBI, certificado de la comunidad y certificado energético (`DOC_PRESCRITOS`), más contrato y otros.
- Las fotos se convierten en PDF en el navegador **antes** de subirlas (`fotosAPdf`). El servidor solo guarda PDF. Suben a trozos de 3 MB (`subir_trozo`), hasta 60 MB, a `privado/documentos/<id>/`.
- El dossier comercial está en `crm/_dossier.pdf` y se abre en `/dossier/?pdf=1` cuando Dirección aprueba el dossier en Equipo.
