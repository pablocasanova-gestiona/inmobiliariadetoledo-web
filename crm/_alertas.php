<?php
// CRM · Captación desde las ALERTAS de los portales (Idealista, Fotocasa, pisos.com) que llegan a nuestro correo.
// No se rastrean los portales: se leen los correos que los propios portales nos envían por las búsquedas guardadas.
// Cada anuncio: 1) pasa al banco de testigos (oferta, con su enlace); 2) si parece de particular, crea un paso
//    de captación en «Tu día» con prevaloración orientativa. El primer contacto lo hace una persona por el canal del anuncio.
// El lector de correo (Microsoft Graph, conector propio) se configura en privado/alertas.json:
//   {"tenant":"…","client_id":"…","client_secret":"…","buzon":"captacion@…"}  (nunca en el repositorio)
declare(strict_types=1);
if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) { http_response_code(403); exit; }

function alertas_tablas(PDO $p): void {
    $p->exec('CREATE TABLE IF NOT EXISTS anuncios_portal (id INTEGER PRIMARY KEY, portal TEXT NOT NULL, anuncio TEXT NOT NULL, url TEXT NOT NULL, titulo TEXT NOT NULL DEFAULT \'\',
        precio INTEGER, m2 INTEGER, hab INTEGER, planta TEXT NOT NULL DEFAULT \'\', zona TEXT NOT NULL DEFAULT \'\', direccion TEXT NOT NULL DEFAULT \'\', tipo TEXT NOT NULL DEFAULT \'piso\',
        extras TEXT NOT NULL DEFAULT \'{}\', descripcion TEXT NOT NULL DEFAULT \'\', anunciante TEXT NOT NULL DEFAULT \'?\', estado TEXT NOT NULL DEFAULT \'nuevo\',
        testigo_id INTEGER, contacto_id INTEGER, inmueble_id INTEGER, creado TEXT NOT NULL, correo TEXT, UNIQUE(portal, anuncio))');
    $p->exec('CREATE TABLE IF NOT EXISTS alertas_leidas (mensaje TEXT PRIMARY KEY, leido TEXT NOT NULL, anuncios INTEGER NOT NULL DEFAULT 0)');
}

// ¿Lo anuncia una agencia? Solo con señales claras; si no, «?» (puede ser particular).
function alertas_anunciante(string $txt): string {
    $t = mb_strtolower($txt);
    foreach (['inmobiliaria', 'inmobiliario', 'agencia', 'real estate', 'gestión', 'gestion ', 'asesores', 'consulting', 'promoción', 'promocion', 'api ', 'nuestra oficina', 'le ofrece', ' ofrece ', 'grupo ', 'servicios inmobiliarios', 'tecnocasa', 'century 21', 'remax', 're/max', 'donpiso', 'look & find', 'redpiso'] as $w)
        if (str_contains($t, $w)) return 'profesional';
    foreach (['particular', 'sin intermediarios', 'abstenerse agencias', 'no agencias', 'dueño', 'propietario vende', 'vendo mi'] as $w) if (str_contains($t, $w)) return 'particular';
    return '?';
}

function alertas_num(string $s): ?int { $s = preg_replace('/[^\d]/', '', $s); return $s === '' ? null : (int)$s; }

// Lector de las alertas de Idealista (formato real comprobado con «Resumen diario de nuevos anuncios», dic 2026).
function alertas_idealista(string $html): array {
    $out = [];
    // Cada anuncio enlaza a /inmueble/<id>/ ; el bloque de texto entre un enlace y el siguiente es su ficha.
    if (!preg_match_all('#https?://www\.idealista\.com/inmueble/(\d+)/#', $html, $m, PREG_OFFSET_CAPTURE)) return [];
    $pos = []; foreach ($m[1] as $i => $x) { $id = $x[0]; if (!isset($pos[$id])) $pos[$id] = $m[0][$i][1]; }
    $ids = array_keys($pos); $cortes = array_values($pos);
    $fin = ($f = stripos($html, 'Sobre los anuncios')) !== false ? $f : (($f = stripos($html, 'tus-alertas')) !== false ? $f : strlen($html));
    foreach ($ids as $k => $id) {
        $ini = $cortes[$k]; $hasta = $cortes[$k + 1] ?? $fin; if ($hasta <= $ini) $hasta = $fin;
        $bloque = substr($html, $ini, $hasta - $ini);
        $txt = html_entity_decode(preg_replace('/\s+/u', ' ', strip_tags(preg_replace('/<(br|\/p|\/div|\/td|\/tr|\/a|\/span)[^>]*>/i', "\n", $bloque))), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $txt = trim(preg_replace('/^[^<]*?">/', '', $txt));
        if (!preg_match('/(\d{1,3}(?:\.\d{3})+|\d{4,7})\s*€(?!\s*\/)/u', $txt, $pm)) continue;
        $tit = ''; if (preg_match('/((?:Piso|Ático|Atico|Dúplex|Duplex|Casa|Chalet|Chalé|Estudio|Apartamento|Loft|Casa adosada|Casa pareada|Finca|Planta baja)[^€]*?)\s+\d{1,3}(?:\.\d{3})*\s*€/u', $txt, $tm)) $tit = trim($tm[1]);
        $m2 = preg_match('/(\d{2,4})\s*m²/u', $txt, $x) ? (int)$x[1] : null;
        $hab = preg_match('/(\d{1,2})\s*hab\./u', $txt, $x) ? (int)$x[1] : null;
        $planta = preg_match('/(\d{1,2})ª\s*planta/u', $txt, $x) ? $x[1] : (preg_match('/\bbajo\b/iu', $txt) ? 'Bj' : '');
        $low = mb_strtolower($txt);
        $partes = array_map('trim', explode(',', preg_replace('/^\S+(\s+\S+)?\s+en\s+/u', '', $tit)));
        $tipo = preg_match('/^(ático|atico)/iu', $tit) ? 'atico' : (preg_match('/^(dúplex|duplex)/iu', $tit) ? 'duplex' : (preg_match('/^estudio/iu', $tit) ? 'estudio' : (preg_match('/^(casa|chalet|chalé)/iu', $tit) ? (str_contains($low, 'adosad') ? 'adosado' : 'chalet') : 'piso')));
        $desc = ''; if (preg_match('/(?:planta|exterior|interior|ascensor|m²)\s+(.+?)\s+Ver \d+ fotos/u', $txt, $x)) $desc = trim($x[1]);
        $out[] = ['portal' => 'idealista', 'anuncio' => $id, 'url' => 'https://www.idealista.com/inmueble/' . $id . '/', 'titulo' => $tit, 'precio' => alertas_num($pm[1]), 'm2' => $m2, 'hab' => $hab,
            'planta' => $planta, 'tipo' => $tipo, 'direccion' => count($partes) >= 3 ? $partes[0] : '', 'zona' => count($partes) >= 3 ? $partes[count($partes) - 2] : ($partes[0] ?? ''),
            'extras' => ['ascensor' => str_contains($low, 'con ascensor') ? 1 : 0, 'garaje' => str_contains($low, 'garaje incluido') ? 1 : 0, 'exterior' => str_contains($low, 'interior') && !str_contains($low, 'exterior') ? 0 : 1,
                'terraza' => str_contains($low, 'terraza') ? 1 : 0, 'piscina' => str_contains($low, 'piscina') ? 1 : 0, 'trastero' => str_contains($low, 'trastero') ? 1 : 0],
            'descripcion' => $desc, 'anunciante' => alertas_anunciante($desc . ' ' . $txt)];
    }
    return $out;
}

// Fotocasa y pisos.com: lector genérico (enlace del anuncio + precio y metros cercanos). Se afinará con su primera alerta real.
function alertas_generico(string $html, string $portal, string $patron): array {
    $out = []; if (!preg_match_all($patron, $html, $m, PREG_OFFSET_CAPTURE)) return [];
    $vistos = [];
    foreach ($m[0] as $i => $x) {
        $url = html_entity_decode($x[0]); $id = $m[1][$i][0]; if (isset($vistos[$id])) continue; $vistos[$id] = true;
        $txt = html_entity_decode(preg_replace('/\s+/u', ' ', strip_tags(substr($html, $x[1], 3000))), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (!preg_match('/(\d{1,3}(?:\.\d{3})+|\d{4,7})\s*€/u', $txt, $pm)) continue;
        $out[] = ['portal' => $portal, 'anuncio' => $id, 'url' => preg_replace('/\?.*$/', '', $url), 'titulo' => mb_substr(trim($txt), 0, 120), 'precio' => alertas_num($pm[1]),
            'm2' => preg_match('/(\d{2,4})\s*m²/u', $txt, $y) ? (int)$y[1] : null, 'hab' => preg_match('/(\d{1,2})\s*hab/u', $txt, $y) ? (int)$y[1] : null,
            'planta' => '', 'tipo' => 'piso', 'direccion' => '', 'zona' => '', 'extras' => [], 'descripcion' => '', 'anunciante' => alertas_anunciante($txt)];
    }
    return $out;
}

function alertas_leer_correo(string $remitente, string $html): array {
    $r = strtolower($remitente);
    if (str_contains($r, 'idealista')) return alertas_idealista($html);
    if (str_contains($r, 'fotocasa')) return alertas_generico($html, 'fotocasa', '#https?://www\.fotocasa\.es/es/[^"\s]*?/(\d{6,})/d[^"\s]*#');
    if (str_contains($r, 'pisos.com')) return alertas_generico($html, 'pisos.com', '#https?://www\.pisos\.com/comprar/[^"\s]*?-(\d{6,}_\d+)/[^"\s]*#');
    return [];
}

// Guarda los anuncios nuevos: testigo + (si no es agencia) paso de captación. Devuelve cuántos eran nuevos.
function alertas_guardar(array $anuncios, string $correo, int $uid = 0): int {
    $p = crm_bd(); alertas_tablas($p); val_tablas_revision($p); $n = 0;
    foreach ($anuncios as $a) {
        if (!$a['precio'] || !$a['m2']) continue;
        $s = $p->prepare('SELECT id FROM anuncios_portal WHERE portal=? AND anuncio=?'); $s->execute([$a['portal'], $a['anuncio']]); if ($s->fetchColumn()) continue;
        $tid = null;
        try { $tid = val_guardar_testigo(['fuente' => 'portal', 'tipo_precio' => 'oferta', 'fecha' => date('Y-m-d'), 'direccion' => $a['direccion'], 'zona' => $a['zona'], 'tipo' => $a['tipo'], 'precio' => $a['precio'],
            'm2' => $a['m2'], 'hab' => $a['hab'], 'planta' => $a['planta'], 'enlace' => $a['url'], 'notas' => 'Alerta de ' . $a['portal'], 'descripcion' => $a['titulo'] . '. ' . $a['descripcion']] + $a['extras'], $uid); } catch (InvalidArgumentException $e) {}
        $p->prepare('INSERT INTO anuncios_portal (portal,anuncio,url,titulo,precio,m2,hab,planta,zona,direccion,tipo,extras,descripcion,anunciante,estado,testigo_id,creado,correo) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
          ->execute([$a['portal'], $a['anuncio'], $a['url'], $a['titulo'], $a['precio'], $a['m2'], $a['hab'], $a['planta'], $a['zona'], $a['direccion'], $a['tipo'], json_encode($a['extras']), $a['descripcion'],
            $a['anunciante'], $a['anunciante'] === 'profesional' ? 'agencia' : 'contactar', $tid, crm_ahora(), $correo]);
        $n++;
    }
    return $n;
}

// Prevaloración orientativa: precio medio publicado de la zona × m² (solo como referencia para la llamada).
function alertas_prevaloracion(array $a): ?array {
    $zona = preg_replace(['/\bSta\.?\s*Mª\b/u', '/\bSta\.?\s+/u', '/\bSto\.?\s+/u', '/\bStª\b/u'], ['Santa María', 'Santa ', 'Santo ', 'Santa'], (string)$a['zona']);
    $z = function_exists('val_zona') ? val_zona(['zona' => $zona, 'direccion' => $a['direccion']]) : null;
    if (!$z || empty($z['venta']) || !$a['m2']) return null;
    $v = (int)(round($z['venta'] * $a['m2'] / 1000) * 1000);
    return ['zona' => $z['nombre'], 'eur_m2' => (int)$z['venta'], 'valor' => $v, 'dif' => $a['precio'] ? round(($a['precio'] / $v - 1) * 100) : null];
}

// Lector de correo propio (Microsoft Graph, permiso de aplicación Mail.Read limitado al buzón de captación).
function alertas_graph(): array {
    $cfg = json_decode((string)@file_get_contents(crm_privado() . '/alertas.json'), true);
    if (!$cfg || empty($cfg['client_secret'])) return ['error' => 'Falta configurar el buzón de alertas (privado/alertas.json).'];
    $tok = json_decode((string)val_http_post('https://login.microsoftonline.com/' . rawurlencode($cfg['tenant']) . '/oauth2/v2.0/token',
        ['client_id' => $cfg['client_id'], 'client_secret' => $cfg['client_secret'], 'scope' => 'https://graph.microsoft.com/.default', 'grant_type' => 'client_credentials']), true)['access_token'] ?? null;
    if (!$tok) return ['error' => 'Microsoft no ha dado acceso al buzón. Revisa el permiso de la aplicación.'];
    $desde = gmdate('Y-m-d\TH:i:s\Z', time() - 3 * 86400);
    $url = 'https://graph.microsoft.com/v1.0/users/' . rawurlencode($cfg['buzon']) . '/messages?$top=50&$select=id,subject,from,receivedDateTime,body&$orderby=receivedDateTime desc&$filter=' . rawurlencode("receivedDateTime ge $desde");
    $ch = curl_init($url); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $tok, 'Prefer: outlook.body-content-type="html"']]);
    $j = json_decode((string)curl_exec($ch), true); curl_close($ch);
    if (!isset($j['value'])) return ['error' => 'No se ha podido leer el buzón: ' . ($j['error']['message'] ?? 'sin respuesta')];
    return ['mensajes' => array_map(fn($m) => ['id' => $m['id'], 'de' => $m['from']['emailAddress']['address'] ?? '', 'asunto' => $m['subject'] ?? '', 'html' => $m['body']['content'] ?? ''], $j['value'])];
}

function val_http_post(string $url, array $campos): ?string {
    $ch = curl_init($url); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($campos), CURLOPT_TIMEOUT => 20]);
    $r = curl_exec($ch); curl_close($ch); return $r === false ? null : (string)$r;
}

// Proceso completo (lo lanza el cron cada hora): lee los correos nuevos de los portales y guarda los anuncios.
function alertas_procesar(?array $mensajes = null): array {
    $p = crm_bd(); alertas_tablas($p);
    if ($mensajes === null) { $g = alertas_graph(); if (isset($g['error'])) return $g; $mensajes = $g['mensajes']; }
    $leidos = 0; $nuevos = 0;
    foreach ($mensajes as $m) {
        if (!preg_match('/idealista|fotocasa|pisos\.com/i', $m['de'])) continue;
        $s = $p->prepare('SELECT 1 FROM alertas_leidas WHERE mensaje=?'); $s->execute([$m['id']]); if ($s->fetchColumn()) continue;
        $a = alertas_leer_correo($m['de'], $m['html']); $n = alertas_guardar($a, $m['asunto']);
        $p->prepare('INSERT INTO alertas_leidas VALUES (?,?,?)')->execute([$m['id'], crm_ahora(), count($a)]); $leidos++; $nuevos += $n;
    }
    return ['correos' => $leidos, 'nuevos' => $nuevos];
}

// Ejecución por consola (tarea programada cada hora en el servidor): php crm/_alertas.php
if (PHP_SAPI === 'cli' && realpath($argv[0] ?? '') === __FILE__) {
    require_once __DIR__ . '/_lib.php'; require_once __DIR__ . '/_valorar.php'; require_once __DIR__ . '/_guia.php'; require_once __DIR__ . '/_proceso.php';
    $p = crm_bd(); val_tablas($p); val_tablas_extra($p); val_tablas_revision($p);
    echo json_encode(alertas_procesar(), JSON_UNESCAPED_UNICODE), "\n";
}
