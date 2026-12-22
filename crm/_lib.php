<?php
// CRM de Inmobiliaria de Toledo · núcleo común (base de datos, entrada, permisos).
// Los datos viven FUERA de la carpeta pública: <dominio>/privado/crm.sqlite (o INMO_PRIVADO).
declare(strict_types=1);
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) { http_response_code(403); exit; }
date_default_timezone_set('Europe/Madrid');

const CRM_ETAPAS = ['nuevo' => 'Nuevo', 'contactado' => 'Contactado', 'cualificado' => 'Cualificado', 'visita' => 'Visita', 'oferta' => 'Oferta', 'cerrado' => 'Cerrado', 'perdido' => 'Perdido'];
const CRM_TIPOS = ['vendedor' => 'Vendedor', 'comprador' => 'Comprador', 'propietario_alquiler' => 'Propietario (alquiler)', 'inquilino' => 'Inquilino', 'otro' => 'Otro'];
const CRM_ORIGENES = ['web-valoracion' => 'Web · valoración', 'web-aviso' => 'Web · aviso de zona', 'web-contacto' => 'Web · contacto', 'telefono' => 'Teléfono', 'whatsapp' => 'WhatsApp', 'oficina' => 'Oficina', 'portal' => 'Portal (Idealista, Fotocasa…)', 'meta' => 'Campaña Meta', 'referido' => 'Recomendación', 'captacion' => 'Captación propia', 'otro' => 'Otro'];
const CRM_ESTADOS_INM = ['captacion' => 'En captación', 'en_venta' => 'En venta', 'en_alquiler' => 'En alquiler', 'reservado' => 'Reservado', 'vendido' => 'Vendido', 'alquilado' => 'Alquilado', 'retirado' => 'Retirado'];
const CRM_TIPOS_INM = ['piso' => 'Piso', 'atico' => 'Ático', 'duplex' => 'Dúplex', 'estudio' => 'Estudio', 'chalet' => 'Chalet / casa', 'adosado' => 'Adosado', 'rustica' => 'Finca rústica', 'local' => 'Local', 'oficina' => 'Oficina', 'garaje' => 'Garaje', 'trastero' => 'Trastero', 'terreno' => 'Terreno', 'nave' => 'Nave', 'edificio' => 'Edificio'];
const CRM_ACTIVIDADES = ['nota' => 'Nota', 'llamada' => 'Llamada', 'whatsapp' => 'WhatsApp', 'email' => 'Correo', 'visita' => 'Visita', 'tarea' => 'Tarea', 'oferta' => 'Oferta'];

require_once __DIR__ . '/_permisos.php';

function crm_privado(): string {
    $dir = getenv('INMO_PRIVADO') ?: dirname(__DIR__, 2) . '/privado';
    if (!is_dir($dir)) @mkdir($dir, 0750, true);
    return $dir;
}

function crm_bd(): PDO {
    static $p = null;
    if ($p) return $p;
    $p = new PDO('sqlite:' . crm_privado() . '/crm.sqlite');
    $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $p->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $p->exec('PRAGMA journal_mode=WAL; PRAGMA foreign_keys=ON; PRAGMA busy_timeout=5000');
    $p->exec('CREATE TABLE IF NOT EXISTS usuarios (id INTEGER PRIMARY KEY, email TEXT UNIQUE NOT NULL, nombre TEXT NOT NULL,
        hash TEXT NOT NULL, rol TEXT NOT NULL DEFAULT \'agente\', activo INTEGER NOT NULL DEFAULT 1, creado TEXT NOT NULL, ultimo TEXT)');
    $p->exec('CREATE TABLE IF NOT EXISTS contactos (id INTEGER PRIMARY KEY, creado TEXT NOT NULL, actualizado TEXT NOT NULL,
        nombre TEXT NOT NULL DEFAULT \'\', apellidos TEXT NOT NULL DEFAULT \'\', telefono TEXT NOT NULL DEFAULT \'\', email TEXT NOT NULL DEFAULT \'\',
        tipo TEXT NOT NULL DEFAULT \'otro\', origen TEXT NOT NULL DEFAULT \'otro\', etapa TEXT NOT NULL DEFAULT \'nuevo\', responsable INTEGER,
        operacion TEXT NOT NULL DEFAULT \'\', tipo_inmueble TEXT NOT NULL DEFAULT \'\', zonas TEXT NOT NULL DEFAULT \'\', presupuesto INTEGER,
        hab_min INTEGER, notas TEXT NOT NULL DEFAULT \'\', proxima_accion TEXT NOT NULL DEFAULT \'\', proxima_fecha TEXT,
        consentimiento INTEGER NOT NULL DEFAULT 0, web_id INTEGER UNIQUE)');
    $p->exec('CREATE TABLE IF NOT EXISTS inmuebles (id INTEGER PRIMARY KEY, ref TEXT UNIQUE, creado TEXT NOT NULL, actualizado TEXT NOT NULL,
        operacion TEXT NOT NULL DEFAULT \'venta\', tipo TEXT NOT NULL DEFAULT \'piso\', estado TEXT NOT NULL DEFAULT \'captacion\', exclusiva INTEGER NOT NULL DEFAULT 0,
        precio INTEGER, valor_estimado INTEGER, m2 INTEGER, hab INTEGER, banos INTEGER, planta TEXT NOT NULL DEFAULT \'\', ascensor INTEGER NOT NULL DEFAULT 0,
        garaje INTEGER NOT NULL DEFAULT 0, terraza INTEGER NOT NULL DEFAULT 0, piscina INTEGER NOT NULL DEFAULT 0, trastero INTEGER NOT NULL DEFAULT 0,
        exterior INTEGER NOT NULL DEFAULT 0, conservacion TEXT NOT NULL DEFAULT \'\', zona TEXT NOT NULL DEFAULT \'\', direccion TEXT NOT NULL DEFAULT \'\',
        rc TEXT NOT NULL DEFAULT \'\', propietario_id INTEGER REFERENCES contactos(id) ON DELETE SET NULL, responsable INTEGER,
        comision TEXT NOT NULL DEFAULT \'\', fin_encargo TEXT, descripcion TEXT NOT NULL DEFAULT \'\')');
    $p->exec('CREATE TABLE IF NOT EXISTS actividades (id INTEGER PRIMARY KEY, creado TEXT NOT NULL, usuario INTEGER,
        contacto_id INTEGER REFERENCES contactos(id) ON DELETE CASCADE, inmueble_id INTEGER REFERENCES inmuebles(id) ON DELETE CASCADE,
        tipo TEXT NOT NULL DEFAULT \'nota\', texto TEXT NOT NULL DEFAULT \'\', fecha TEXT, hecha INTEGER NOT NULL DEFAULT 1)');
    $p->exec('CREATE TABLE IF NOT EXISTS registro (id INTEGER PRIMARY KEY, momento TEXT NOT NULL, usuario INTEGER, accion TEXT NOT NULL, detalle TEXT, ip TEXT)');
    $p->exec('CREATE TABLE IF NOT EXISTS intentos (clave TEXT NOT NULL, momento INTEGER NOT NULL)');
    $p->exec('CREATE TABLE IF NOT EXISTS ajustes (clave TEXT PRIMARY KEY, valor TEXT)');
    $p->exec('CREATE INDEX IF NOT EXISTS i_cont_etapa ON contactos(etapa); CREATE INDEX IF NOT EXISTS i_act_fecha ON actividades(hecha, fecha);
        CREATE INDEX IF NOT EXISTS i_act_cont ON actividades(contacto_id); CREATE INDEX IF NOT EXISTS i_act_inm ON actividades(inmueble_id)');
    perm_tablas($p);
    return $p;
}

function crm_ahora(): string { return date('c'); }
function crm_ip(): string { return $_SERVER['REMOTE_ADDR'] ?? ''; }

function crm_es_https(): bool {
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') return true;
    if (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') return true;
    $h = strtolower(explode(':', $_SERVER['HTTP_HOST'] ?? '')[0]);
    return in_array($h, ['localhost', '127.0.0.1'], true) || getenv('CRM_PRUEBAS') === '1';
}

function crm_sesion(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $dir = crm_privado() . '/sesiones-crm';
    if (!is_dir($dir)) @mkdir($dir, 0700, true);
    session_save_path($dir);
    session_name('crm_sid');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/crm/', 'secure' => !in_array(strtolower(explode(':', $_SERVER['HTTP_HOST'] ?? '')[0]), ['localhost', '127.0.0.1'], true) && getenv('CRM_PRUEBAS') !== '1',
        'httponly' => true, 'samesite' => 'Strict']);
    ini_set('session.gc_maxlifetime', '43200');
    ini_set('session.use_strict_mode', '1');
    session_start();
    if (!empty($_SESSION['uid']) && (time() - ($_SESSION['visto'] ?? 0)) > 43200) { $_SESSION = []; session_regenerate_id(true); }
    $_SESSION['visto'] = time();
}

function crm_usuario(): ?array {
    crm_sesion();
    if (empty($_SESSION['uid']) && !empty($_COOKIE['crm_rec']) && ($rec = acceso_usuario((string)$_COOKIE['crm_rec'], 'recordar'))) { session_regenerate_id(true); $_SESSION['uid'] = $rec; } // «Mantener conectado»
    if (empty($_SESSION['uid'])) return null;
    $s = crm_bd()->prepare('SELECT id,email,nombre,rol FROM usuarios WHERE id=? AND activo=1');
    $s->execute([$_SESSION['uid']]);
    return $s->fetch() ?: null;
}

function crm_anotar(?int $uid, string $accion, string $detalle = ''): void {
    crm_bd()->prepare('INSERT INTO registro (momento,usuario,accion,detalle,ip) VALUES (?,?,?,?,?)')->execute([crm_ahora(), $uid, $accion, mb_substr($detalle, 0, 500), crm_ip()]);
}

// Frena a quien prueba contraseñas: máx. $n intentos por clave cada $seg segundos.
function crm_frenar(string $clave, int $n = 6, int $seg = 900): bool {
    $p = crm_bd(); $t = time();
    $p->prepare('DELETE FROM intentos WHERE momento < ?')->execute([$t - 86400]);
    $s = $p->prepare('SELECT COUNT(*) FROM intentos WHERE clave=? AND momento > ?'); $s->execute([$clave, $t - $seg]);
    return (int)$s->fetchColumn() >= $n;
}
function crm_intento(string $clave): void { crm_bd()->prepare('INSERT INTO intentos VALUES (?,?)')->execute([$clave, time()]); }

function crm_txt($v, int $max = 300): string { return mb_substr(trim(str_replace("\0", '', (string)($v ?? ''))), 0, $max); }
function crm_int($v): ?int { $d = preg_replace('/[^\d]/', '', (string)($v ?? '')); return $d === '' ? null : (int)$d; }
function crm_fecha($v): ?string { $v = trim((string)($v ?? '')); return preg_match('/^\d{4}-\d{2}-\d{2}(T\d{2}:\d{2})?$/', $v) ? $v : null; }
function crm_opcion($v, array $lista, string $def): string { $v = (string)($v ?? ''); return array_key_exists($v, $lista) ? $v : $def; }
function crm_bool($v): int { return !empty($v) && $v !== '0' && $v !== 'false' ? 1 : 0; }
function crm_tel(string $t): string { return preg_replace('/[^\d+]/', '', $t); }

// Busca un contacto que ya exista por teléfono o correo (para no duplicar a nadie).
function crm_duplicado(string $tel, string $email, int $excepto = 0): ?array {
    $p = crm_bd(); $t = crm_tel($tel); $t9 = substr(preg_replace('/\D/', '', $t), -9);
    if (strlen($t9) === 9) {
        foreach ($p->query('SELECT id,nombre,apellidos,telefono FROM contactos WHERE telefono <> \'\'') as $r)
            if ((int)$r['id'] !== $excepto && substr(preg_replace('/\D/', '', $r['telefono']), -9) === $t9) return $r;
    }
    if ($email !== '') {
        $s = $p->prepare('SELECT id,nombre,apellidos,telefono FROM contactos WHERE lower(email)=lower(?) AND id<>?'); $s->execute([$email, $excepto]);
        if ($r = $s->fetch()) return $r;
    }
    return null;
}

// Trae al CRM los contactos nuevos que han llegado por la web (valorador, avisos de zona y formulario de contacto).
function crm_importar_web(): int {
    $f = crm_privado() . '/contactos.sqlite';
    if (!is_file($f)) return 0;
    $p = crm_bd();
    $s0 = $p->prepare('SELECT valor FROM ajustes WHERE clave=\'ultimo_web\''); $s0->execute();
    $ult = max((int)$s0->fetchColumn(), (int)$p->query('SELECT COALESCE(MAX(web_id),0) FROM contactos')->fetchColumn());
    $w = new PDO('sqlite:' . $f); $w->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $s = $w->prepare('SELECT * FROM contactos WHERE id > ? ORDER BY id LIMIT 500'); $s->execute([$ult]);
    $n = 0;
    foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $d = json_decode($r['datos'] ?: '{}', true) ?: [];
        $tipo = ['valoracion' => 'vendedor', 'aviso' => 'comprador', 'contacto' => 'otro'][$r['tipo']] ?? 'otro';
        $origen = ['valoracion' => 'web-valoracion', 'aviso' => 'web-aviso', 'contacto' => 'web-contacto'][$r['tipo']] ?? 'otro';
        $op = ''; $pres = null; $zonas = '';
        if ($r['tipo'] === 'aviso') { $op = in_array($d['operacion'] ?? '', ['venta', 'alquiler'], true) ? ($d['operacion'] === 'venta' ? 'compra' : 'alquiler') : ''; $pres = crm_int($d['presupuesto'] ?? ''); $zonas = (string)$r['zona']; if ($op === 'alquiler') $tipo = 'inquilino'; }
        $pag = (string)($d['pagina'] ?? ''); parse_str((string)parse_url($pag, PHP_URL_QUERY), $utm);
        if (preg_match('/meta|facebook|instagram/i', (string)($utm['utm_source'] ?? ''))) $origen = 'meta';
        $permiso = ['valoracion' => !empty($d['contacto']['comercial']), 'aviso' => true, 'contacto' => !empty($d['comercial'])][$r['tipo']] ?? false; // solo quien lo marca recibe mensajes comerciales
        $interes = null;
        if ($r['tipo'] === 'contacto' && preg_match('/^IT-\d+$/', (string)($d['ref'] ?? ''))) { $si = $p->prepare('SELECT id, operacion FROM inmuebles WHERE ref=?'); $si->execute([$d['ref']]); if ($fi = $si->fetch()) { $interes = (int)$fi['id']; $tipo = $fi['operacion'] === 'alquiler' ? 'inquilino' : 'comprador'; } }
        $notas = $r['tipo'] === 'contacto' ? trim('Mensaje desde la web' . (!empty($d['ref']) ? ' (inmueble ' . $d['ref'] . ')' : '') . ': ' . ($d['mensaje'] ?? '')) : '';
        if ($r['tipo'] === 'valoracion') {
            $c = $d['contacto'] ?? [];
            $notas = trim('Ha valorado su vivienda en la web' . ($r['valor'] ? ': ' . number_format((int)$r['valor'], 0, ',', '.') . ' €' : '') . '.'
                . (!empty($c['intencion']) ? ' Intención: ' . $c['intencion'] . '.' : '') . (!empty($c['plazo']) ? ' Plazo: ' . $c['plazo'] . '.' : '') . (!empty($c['informe']) ? ' Quiere informe.' : '') . (!empty($utm['utm_campaign']) ? ' Campaña: ' . crm_txt($utm['utm_campaign'], 80) . '.' : ''));
        }
        $ya = crm_duplicado((string)$r['telefono'], (string)$r['email']);
        $momento = $r['creado'] ?: crm_ahora();
        $p->prepare('INSERT INTO ajustes VALUES (\'ultimo_web\', ?) ON CONFLICT(clave) DO UPDATE SET valor=excluded.valor')->execute([(string)$r['id']]);
        if ($ya) { // ya lo teníamos: se reactiva y se anota lo nuevo en su ficha, sin duplicarlo
            $cid = (int)$ya['id'];
            $p->prepare('UPDATE contactos SET etapa=CASE WHEN etapa IN (\'cerrado\',\'perdido\') THEN \'nuevo\' ELSE etapa END, proxima_accion=\'Llamar: ha vuelto a escribir por la web\', proxima_fecha=?, actualizado=? WHERE id=?')->execute([date('Y-m-d'), crm_ahora(), $cid]);
            $p->prepare('INSERT INTO actividades (creado,contacto_id,tipo,texto,hecha) VALUES (?,?,?,?,1)')->execute([$momento, $cid, 'nota', 'Ha vuelto a escribir por la web (' . (CRM_ORIGENES[$origen] ?? $origen) . '). ' . $notas]);
        } else {
        $p->prepare('INSERT INTO contactos (creado,actualizado,nombre,apellidos,telefono,email,tipo,origen,etapa,operacion,zonas,presupuesto,notas,consentimiento,web_id,proxima_accion,proxima_fecha)
            VALUES (?,?,?,?,?,?,?,?,\'nuevo\',?,?,?,?,?,?,?,?)')
          ->execute([$momento, crm_ahora(), $r['nombre'] ?? '', $r['apellidos'] ?? '', $r['telefono'] ?? '', $r['email'] ?? '', $tipo, $origen, $op, $zonas, $pres, $notas, (int)$permiso, (int)$r['id'],
            'Llamar: contacto nuevo de la web', date('Y-m-d')]);
        $cid = (int)$p->lastInsertId();
        }
        if ($ya && $permiso) $p->prepare('UPDATE contactos SET consentimiento=1 WHERE id=?')->execute([$cid]);
        if ($interes && function_exists('proc_crear')) { // pide un piso concreto: entra en INFORMACIÓN con ese piso
            $sx = $p->prepare("SELECT id FROM procesos WHERE tipo='comprador' AND contacto_id=?"); $sx->execute([$cid]);
            if ($pid = $sx->fetchColumn()) { $p->prepare('UPDATE procesos SET inmueble_id=?, no_escribir=0 WHERE id=?')->execute([$interes, $pid]); proc_mover((int)$pid, 'informacion', 'ficha', proc_en('now')); }
            else proc_crear('comprador', $cid, $interes, 'informacion', 'ficha');
        }
        if ($r['tipo'] === 'contacto' && preg_match('/^VAL-\d{4}-(\d+)$/', (string)($d['ref'] ?? ''), $mv)) { // pide visita desde su informe de valoración
            $sv = $p->prepare('SELECT inmueble_id FROM valoraciones WHERE id=?'); $sv->execute([(int)$mv[1]]); $iv = $sv->fetchColumn() ?: null;
            $p->prepare('INSERT INTO actividades (creado,contacto_id,inmueble_id,tipo,texto,fecha,hecha) VALUES (?,?,?,\'visita\',?,?,0)')
              ->execute([$momento, $cid, $iv, 'Pide una visita sin compromiso para actualizar su informe ' . $d['ref'] . '. Llamar para concretar día.', date('Y-m-d')]);
            $p->prepare('UPDATE contactos SET proxima_accion=\'Llamar: pide visita para actualizar su informe\', proxima_fecha=? WHERE id=?')->execute([date('Y-m-d'), $cid]);
        }
        if ($r['tipo'] === 'valoracion') {
            $v = $d['vivienda'] ?? []; $cat = $d['catastro'] ?? [];
            $m2 = crm_int($v['m2'] ?? '') ?: crm_int($cat['m2'] ?? '');
            $tipoInm = crm_opcion($v['tipo'] ?? 'piso', CRM_TIPOS_INM, 'piso');
            $p->prepare('INSERT INTO inmuebles (creado,actualizado,operacion,tipo,estado,valor_estimado,m2,hab,banos,planta,ascensor,garaje,terraza,piscina,exterior,conservacion,zona,direccion,rc,propietario_id)
                VALUES (?,?,\'venta\',?,\'captacion\',?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
              ->execute([$momento, crm_ahora(), $tipoInm, $r['valor'] ?: null, $m2, crm_int($v['habitaciones'] ?? $v['hab'] ?? ''), crm_int($v['banos'] ?? ''), crm_txt($v['planta'] ?? '', 10),
                crm_bool($v['ascensor'] ?? 0), crm_bool($v['garaje'] ?? 0), crm_bool($v['terraza'] ?? 0), crm_bool($v['piscina'] ?? 0), crm_bool($v['exterior'] ?? 0),
                crm_txt($v['estado'] ?? '', 20), (string)$r['zona'], (string)$r['direccion'], (string)$r['ref_catastral'], $cid]);
            crm_ref((int)$p->lastInsertId());
        }
        $n++;
    }
    return $n;
}

function crm_ref(int $id): string { $ref = 'IT-' . str_pad((string)$id, 5, '0', STR_PAD_LEFT); crm_bd()->prepare('UPDATE inmuebles SET ref=? WHERE id=? AND (ref IS NULL OR ref=\'\')')->execute([$ref, $id]); return $ref; }

function crm_norm(string $s): string { $s = mb_strtolower(trim($s)); return strtr($s, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']); }

// Inmuebles que encajan con lo que busca un comprador o inquilino.
function crm_cruce_contacto(array $c): array {
    if (!in_array($c['tipo'], ['comprador', 'inquilino'], true)) return [];
    $op = $c['tipo'] === 'inquilino' || $c['operacion'] === 'alquiler' ? 'alquiler' : 'venta';
    $estados = $op === 'alquiler' ? ['en_alquiler'] : ['en_venta'];
    $q = crm_bd()->prepare('SELECT * FROM inmuebles WHERE operacion=? AND estado IN (' . implode(',', array_fill(0, count($estados), '?')) . ')');
    $q->execute(array_merge([$op], $estados));
    $zonas = array_filter(array_map('crm_norm', preg_split('/[,;\/]+/', (string)$c['zonas'])));
    $out = [];
    foreach ($q->fetchAll() as $i) {
        if ($c['presupuesto'] && $i['precio'] && $i['precio'] > $c['presupuesto'] * 1.05) continue;
        if ($c['hab_min'] && $i['hab'] && $i['hab'] < $c['hab_min']) continue;
        if ($c['tipo_inmueble'] && $c['tipo_inmueble'] !== $i['tipo']) continue;
        if ($zonas) { $z = crm_norm($i['zona'] . ' ' . $i['direccion']); $ok = false; foreach ($zonas as $zz) if ($zz !== '' && str_contains($z, $zz)) { $ok = true; break; } if (!$ok) continue; }
        $out[] = $i;
    }
    return $out;
}

// Compradores o inquilinos activos que encajan con un inmueble.
function crm_cruce_inmueble(array $i): array {
    $tipos = $i['operacion'] === 'alquiler' ? ['inquilino', 'comprador'] : ['comprador'];
    $q = crm_bd()->query('SELECT * FROM contactos WHERE etapa NOT IN (\'cerrado\',\'perdido\') AND tipo IN (\'comprador\',\'inquilino\')');
    $out = [];
    foreach ($q->fetchAll() as $c) {
        if (!in_array($c['tipo'], $tipos, true)) continue;
        if ($i['operacion'] === 'alquiler' && $c['tipo'] === 'comprador' && $c['operacion'] !== 'alquiler') continue;
        if ($i['operacion'] === 'venta' && $c['operacion'] === 'alquiler') continue;
        $m = crm_cruce_contacto(array_merge($c, ['tipo' => $i['operacion'] === 'alquiler' ? 'inquilino' : 'comprador']));
        foreach ($m as $x) if ((int)$x['id'] === (int)$i['id']) { $out[] = $c; break; }
    }
    return $out;
}
