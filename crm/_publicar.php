<?php
// CRM · Del alta del inmueble a publicarlo: ficha completa + contrato subido → se activan los botones de cada portal.
declare(strict_types=1);
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) { http_response_code(403); exit; }

const DOC_TIPOS = ['nota_simple' => 'Nota simple', 'escritura' => 'Escritura', 'ibi' => 'IBI', 'comunidad' => 'Certificado de la comunidad', 'certificado' => 'Certificado energético', 'exclusiva' => 'Contrato de exclusiva', 'encargo' => 'Hoja de encargo (sin exclusiva)', 'otro' => 'Otro documento'];
const DOC_PRESCRITOS = ['nota_simple', 'escritura', 'ibi', 'comunidad', 'certificado']; // lo que tiene que tener cada inmueble (22/12/2026)
const CERT = ['' => 'Falta', 'tramite' => 'En trámite', 'exento' => 'Exento', 'A' => 'A', 'B' => 'B', 'C' => 'C', 'D' => 'D', 'E' => 'E', 'F' => 'F', 'G' => 'G'];

function pub_tablas(PDO $p): void {
    $p->exec('CREATE TABLE IF NOT EXISTS portales (clave TEXT PRIMARY KEY, nombre TEXT NOT NULL, activo INTEGER NOT NULL DEFAULT 1, orden INTEGER NOT NULL DEFAULT 9)');
    if (!(int)$p->query('SELECT COUNT(*) FROM portales')->fetchColumn()) $p->exec("INSERT INTO portales VALUES ('web','WEB',1,1),('idealista','IDEALISTA',1,2),('fotocasa','FOTOCASA',1,3),('pisos','PISOS.COM',1,4)");
    $p->exec('CREATE TABLE IF NOT EXISTS publicaciones (inmueble_id INTEGER NOT NULL REFERENCES inmuebles(id) ON DELETE CASCADE, portal TEXT NOT NULL, desde TEXT NOT NULL, enlace TEXT NOT NULL DEFAULT \'\', PRIMARY KEY (inmueble_id, portal))');
    $p->exec('CREATE TABLE IF NOT EXISTS documentos (id INTEGER PRIMARY KEY, inmueble_id INTEGER NOT NULL REFERENCES inmuebles(id) ON DELETE CASCADE, tipo TEXT NOT NULL, nombre TEXT NOT NULL, fichero TEXT NOT NULL, creado TEXT NOT NULL, usuario INTEGER)');
    $c = array_column($p->query('PRAGMA table_info(inmuebles)')->fetchAll(), 'name');
    foreach (['certificado' => "TEXT NOT NULL DEFAULT ''"] as $k => $t) if (!in_array($k, $c, true)) $p->exec("ALTER TABLE inmuebles ADD COLUMN $k $t");
}
function pub_dir(int $iid, string $que): string { $d = crm_privado() . "/$que/$iid"; if (!is_dir($d)) @mkdir($d, 0750, true); return $d; }
// Fotos del inmueble; si aún no tiene, valen las de su última valoración.
function pub_fotos(int $iid): array {
    $l = glob(crm_privado() . "/fotos-inmuebles/$iid/*.jpg") ?: [];
    if (!$l) { $s = crm_bd()->prepare('SELECT id FROM valoraciones WHERE inmueble_id=? ORDER BY id DESC'); $s->execute([$iid]); foreach ($s->fetchAll(PDO::FETCH_COLUMN) as $v) if ($l = glob(crm_privado() . "/fotos-valoraciones/$v/[0-9]*.jpg") ?: []) break; }
    sort($l); return $l;
}
function pub_contrato(int $iid): bool { $s = crm_bd()->prepare("SELECT COUNT(*) FROM documentos WHERE inmueble_id=? AND tipo IN ('exclusiva','encargo')"); $s->execute([$iid]); return (int)$s->fetchColumn() > 0; }
function pub_falta(array $i): array {
    $f = []; $viv = in_array($i['tipo'], ['piso', 'atico', 'duplex', 'estudio', 'chalet', 'adosado'], true);
    if (!$i['precio']) $f[] = 'Precio'; if (!$i['m2']) $f[] = 'Metros'; if ($i['zona'] === '') $f[] = 'Zona'; if ($i['direccion'] === '') $f[] = 'Dirección';
    if ($viv && $i['hab'] === null && $i['tipo'] !== 'estudio') $f[] = 'Habitaciones'; if ($viv && !$i['banos']) $f[] = 'Baños'; if ($viv && $i['conservacion'] === '') $f[] = 'Conservación';
    if (mb_strlen($i['descripcion']) < 80) $f[] = 'Descripción (80 letras o más)'; if (($i['certificado'] ?? '') === '') $f[] = 'Certificado energético (obligatorio para anunciar)';
    if (count(pub_fotos((int)$i['id'])) < 1) $f[] = 'Fotos'; if (!$i['propietario_id']) $f[] = 'Propietario'; if (!pub_contrato((int)$i['id'])) $f[] = 'Contrato firmado y subido';
    if (!in_array($i['estado'], ['en_venta', 'en_alquiler', 'reservado'], true)) $f[] = 'Estado «En venta» o «En alquiler»';
    return $f;
}
function pub_datos(array $i): array {
    $p = crm_bd(); $s = $p->prepare('SELECT portal, desde, enlace FROM publicaciones WHERE inmueble_id=?'); $s->execute([$i['id']]); $pub = []; foreach ($s->fetchAll() as $x) $pub[$x['portal']] = $x;
    $d = $p->prepare('SELECT id,tipo,nombre,creado FROM documentos WHERE inmueble_id=? ORDER BY id DESC'); $d->execute([$i['id']]);
    return ['portales' => array_map(fn($x) => $x + ['publicado' => $pub[$x['clave']] ?? null], $p->query('SELECT * FROM portales WHERE activo=1 ORDER BY orden, nombre')->fetchAll()),
        'falta' => pub_falta($i), 'documentos' => $d->fetchAll(), 'doc_tipos' => DOC_TIPOS, 'prescritos' => DOC_PRESCRITOS, 'certificados' => CERT, 'fotos' => count(pub_fotos((int)$i['id']))];
}
function pub_en_web(string $ref): ?array {
    $s = crm_bd()->prepare("SELECT i.*, x.desde publicado_desde FROM inmuebles i JOIN publicaciones x ON x.inmueble_id=i.id AND x.portal='web' WHERE i.ref=? AND i.estado IN ('en_venta','en_alquiler','reservado')"); $s->execute([$ref]); return $s->fetch() ?: null;
}
function pub_titulo(array $i): string { return (CRM_TIPOS_INM[$i['tipo']] ?? 'Inmueble') . ' en ' . ($i['operacion'] === 'alquiler' ? 'alquiler' : 'venta') . ' en ' . ($i['zona'] ?: 'Toledo'); }
// Borrador de descripción solo con lo que consta en la ficha.
function pub_descripcion(array $i): string {
    $t = (CRM_TIPOS_INM[$i['tipo']] ?? 'Inmueble') . ' en ' . ($i['operacion'] === 'alquiler' ? 'alquiler' : 'venta') . ' en ' . ($i['zona'] ?: 'Toledo') . ($i['m2'] ? ", de {$i['m2']} m² construidos" : '');
    $d = array_filter([$i['hab'] ? $i['hab'] . ($i['hab'] == 1 ? ' habitación' : ' habitaciones') : '', $i['banos'] ? $i['banos'] . ($i['banos'] == 1 ? ' baño' : ' baños') : '']); if ($d) $t .= ', con ' . implode(' y ', $d);
    $t .= '.'; $e = ['reformar' => 'Para reformar a tu gusto.', 'bueno' => 'Está en buen estado.', 'reformado' => 'Está reformada.', 'nuevo' => 'Es obra nueva.'][$i['conservacion']] ?? ''; if ($e) $t .= ' ' . $e;
    $x = array_keys(array_filter(['ascensor' => $i['ascensor'], 'garaje' => $i['garaje'], 'terraza' => $i['terraza'], 'piscina' => $i['piscina'], 'trastero' => $i['trastero']])); if ($x) $t .= ' Tiene ' . (count($x) > 1 ? implode(', ', array_slice($x, 0, -1)) . ' y ' . end($x) : $x[0]) . '.';
    if (!empty($i['ano'])) $t .= " Construcción del año {$i['ano']}, según Catastro."; return $t . ' Elige el día y la hora de tu visita en nuestra agenda.';
}
// Formato que espera el buscador de la web.
function pub_json(array $i): array {
    $z = val_zona($i); $k = $z['clave'] ?? ''; $tol = str_starts_with($k, 'toledo'); $n = count(pub_fotos((int)$i['id']));
    return ['ref' => $i['ref'], 'operacion' => $i['operacion'], 'titulo' => pub_titulo($i), 'tipo' => ['adosado' => 'chalet'][$i['tipo']] ?? $i['tipo'], 'precio' => (int)$i['precio'], 'm2_construidos' => (int)$i['m2'], 'habitaciones' => $i['hab'] === null ? null : (int)$i['hab'],
        'banos' => (int)$i['banos'], 'planta' => $i['planta'] === '' ? '' : (preg_match('/^(0|bj|bajo)$/i', $i['planta']) ? 'Bajo' : (ctype_digit($i['planta']) ? $i['planta'] . 'ª planta' : $i['planta'])), 'estado' => $i['conservacion'] === 'reformado' ? 'bueno' : $i['conservacion'],
        'municipio' => $tol ? 'Toledo' : ($z['nombre'] ?? $i['zona']), 'municipio_slug' => $tol ? 'toledo' : $k, 'zona' => str_contains($k, '/') ? explode('/', $k)[1] : '', 'ascensor' => (bool)$i['ascensor'], 'terraza' => (bool)$i['terraza'], 'exterior' => (bool)$i['exterior'],
        'piscina' => (bool)$i['piscina'], 'trastero' => (bool)$i['trastero'], 'garaje' => $i['garaje'] ? 'incluido' : '', 'fecha_publicacion' => $i['publicado_desde'] ?? $i['actualizado'], 'fotos' => array_map(fn($x) => "/inmueble/{$i['ref']}/foto/$x", $n ? range(1, $n) : [])];
}
