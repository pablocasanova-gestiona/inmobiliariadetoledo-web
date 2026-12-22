<?php
// CRM · API (JSON). Todas las órdenes van por POST con la cabecera X-CRM: 1 (frena peticiones de otras webs).
declare(strict_types=1);
require __DIR__ . '/_lib.php';
require __DIR__ . '/_valorar.php';
require __DIR__ . '/_oficiales.php';
require __DIR__ . '/_guia.php';
require __DIR__ . '/_proceso.php';
require __DIR__ . '/_publicar.php';
require __DIR__ . '/_alertas.php';
require __DIR__ . '/_marketing.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');

// Huella del código de primer acceso (el código no está en el repositorio; se lo dio Claude a Pablo).
const CRM_ALTA_SHA256 = 'a4abfb643a8108f56178cadf90ea5ba889cbaa05fa5c96205908fcdd2bf00939';

function r(array $d, int $c = 200): void { http_response_code($c); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; }
function fallo(string $m, int $c = 400): void { r(['ok' => false, 'error' => $m], $c); }

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && ($_GET['exportar'] ?? '') !== '') exportar();
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || ($_SERVER['HTTP_X_CRM'] ?? '') !== '1') fallo('Petición no válida', 405);
if (!crm_es_https()) fallo('El CRM solo funciona con conexión segura (https). Falta poner el certificado de la web.', 403);
$in = json_decode(file_get_contents('php://input', false, null, 0, 16000000) ?: '', true);
if (!is_array($in)) fallo('Datos no válidos');
$acc = (string)($in['accion'] ?? '');
crm_sesion();

try {
    // ---------- sin entrar ----------
    if ($acc === 'estado') { $u = crm_usuario(); r(['ok' => true, 'usuario' => $u, 'hay_usuarios' => (int)crm_bd()->query('SELECT COUNT(*) FROM usuarios')->fetchColumn() > 0]); }

    if ($acc === 'alta') { // solo cuando todavía no hay nadie: crea la cuenta de Dirección
        if ((int)crm_bd()->query('SELECT COUNT(*) FROM usuarios')->fetchColumn() > 0) fallo('El CRM ya tiene usuarios. Entra con tu correo y contraseña.', 403);
        if (crm_frenar('alta:' . crm_ip(), 5, 3600)) fallo('Demasiados intentos. Espera una hora.', 429);
        crm_intento('alta:' . crm_ip());
        $cod = strtoupper(preg_replace('/\s+/', '', (string)($in['codigo'] ?? '')));
        if (!hash_equals(CRM_ALTA_SHA256, hash('sha256', $cod))) fallo('El código de primer acceso no es correcto.', 403);
        $email = strtolower(crm_txt($in['email'] ?? '', 120)); $nombre = crm_txt($in['nombre'] ?? '', 80); $clave = (string)($in['clave'] ?? '');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $nombre === '') fallo('Pon tu nombre y un correo válido.');
        if (!clave_valida($clave)) fallo('La contraseña necesita al menos 10 caracteres, con letras y números.');
        crm_bd()->prepare('INSERT INTO usuarios (email,nombre,hash,rol,creado) VALUES (?,?,?,\'direccion\',?)')->execute([$email, $nombre, password_hash($clave, PASSWORD_DEFAULT), crm_ahora()]);
        $id = (int)crm_bd()->lastInsertId(); session_regenerate_id(true); $_SESSION['uid'] = $id; crm_anotar($id, 'alta', 'Cuenta de Dirección creada');
        r(['ok' => true]);
    }

    if ($acc === 'olvido') { // recuperar contraseña: enlace de una hora al correo de la persona. Se contesta lo mismo exista o no.
        $email = strtolower(crm_txt($in['email'] ?? '', 120));
        if (crm_frenar('olvido:' . crm_ip(), 5, 3600) || crm_frenar('olvido:' . $email, 3, 3600)) fallo('Demasiadas peticiones. Espera una hora.', 429);
        crm_intento('olvido:' . crm_ip()); crm_intento('olvido:' . $email);
        $s = crm_bd()->prepare('SELECT id,nombre FROM usuarios WHERE email=? AND activo=1'); $s->execute([$email]);
        if ($x = $s->fetch()) { acceso_borrar((int)$x['id'], 'clave'); $t = acceso_crear((int)$x['id'], 'clave', 3600);
            $m = "Hola, {$x['nombre']}:\n\nPara poner una contraseña nueva en el Área privada de Inmobiliaria de Toledo, abre este enlace. Vale una hora:\n\n" . proc_web() . "/area-privada/#clave/$t\n\nSi no lo has pedido tú, no hagas nada: tu contraseña sigue igual.";
            @mail($email, '=?UTF-8?B?' . base64_encode('Recuperar tu contraseña del CRM') . '?=', $m, "From: Inmobiliaria de Toledo <web@inmobiliariadetoledo.com>\r\nContent-Type: text/plain; charset=UTF-8"); crm_anotar((int)$x['id'], 'pide recuperar contraseña'); }
        r(['ok' => true]);
    }
    if ($acc === 'clave_nueva') {
        if (crm_frenar('nueva:' . crm_ip(), 10, 3600)) fallo('Demasiados intentos. Espera una hora.', 429); crm_intento('nueva:' . crm_ip());
        $id = acceso_usuario((string)($in['token'] ?? ''), 'clave'); if (!$id) fallo('El enlace ha caducado o ya se ha usado. Pide otro.', 403);
        if (!clave_valida((string)($in['clave'] ?? ''))) fallo('La contraseña necesita al menos 10 caracteres, con letras y números.');
        crm_bd()->prepare('UPDATE usuarios SET hash=? WHERE id=?')->execute([password_hash((string)$in['clave'], PASSWORD_DEFAULT), $id]); acceso_borrar($id); crm_anotar($id, 'contraseña recuperada'); r(['ok' => true]);
    }

    if ($acc === 'entrar') {
        $email = strtolower(crm_txt($in['email'] ?? '', 120));
        if (crm_frenar('ip:' . crm_ip(), 20) || crm_frenar('mail:' . $email)) fallo('Demasiados intentos. Espera 15 minutos.', 429);
        $s = crm_bd()->prepare('SELECT * FROM usuarios WHERE email=? AND activo=1'); $s->execute([$email]); $u = $s->fetch();
        if (!$u || !password_verify((string)($in['clave'] ?? ''), $u['hash'])) { crm_intento('ip:' . crm_ip()); crm_intento('mail:' . $email); crm_anotar(null, 'entrada fallida', $email); fallo('Correo o contraseña incorrectos.', 401); }
        crm_sesion(); session_regenerate_id(true); $_SESSION['uid'] = (int)$u['id'];
        crm_bd()->prepare('UPDATE usuarios SET ultimo=? WHERE id=?')->execute([crm_ahora(), $u['id']]); crm_anotar((int)$u['id'], 'entrada');
        if (!empty($in['recordar'])) recuerdo_cookie(acceso_crear((int)$u['id'], 'recordar', 30 * 86400), time() + 30 * 86400);
        r(['ok' => true]);
    }

    // ---------- con sesión ----------
    $u = crm_usuario(); if (!$u) fallo('Tu sesión ha terminado. Vuelve a entrar.', 401);
    $uid = (int)$u['id']; $dir = $u['rol'] === 'direccion'; $p = crm_bd(); val_tablas($p); val_tablas_extra($p); val_tabla_notariado($p); val_tablas_revision($p); proc_tablas($p); pub_tablas($p);
    if ($no = perm_guardia($u, $acc, $in)) fallo($no, 403);
    $u['permisos'] = $u['rol'] === 'direccion' ? array_fill_keys(array_keys(CRM_PERMISOS), 1) : perm_matriz()[$u['rol']] ?? [];

    if (str_starts_with($acc, 'mk_')) { // Marketing: puede tardar (sube vídeos a Meta), así que se suelta la sesión para no parar lo demás
        session_write_close(); @set_time_limit(180); try { r(['ok' => true] + mk_api($acc, $in, $u)); } catch (MkError $e) { fallo($e->getMessage()); }
    }
    switch ($acc) {
    case 'salir': crm_anotar($uid, 'salida'); if (!empty($_COOKIE['crm_rec'])) { $p->prepare('DELETE FROM accesos WHERE hash=?')->execute([hash('sha256', (string)$_COOKIE['crm_rec'])]); recuerdo_cookie('', 1); } $_SESSION = []; session_destroy(); r(['ok' => true]);

    case 'clave':
        $s = $p->prepare('SELECT hash FROM usuarios WHERE id=?'); $s->execute([$uid]);
        if (!password_verify((string)($in['actual'] ?? ''), (string)$s->fetchColumn())) fallo('La contraseña actual no es correcta.', 403);
        if (!clave_valida((string)($in['nueva'] ?? ''))) fallo('La contraseña nueva necesita al menos 10 caracteres, con letras y números.');
        $p->prepare('UPDATE usuarios SET hash=? WHERE id=?')->execute([password_hash((string)$in['nueva'], PASSWORD_DEFAULT), $uid]); acceso_borrar($uid); crm_anotar($uid, 'cambio de contraseña'); r(['ok' => true]);

    case 'panel':
        $nuevos = crm_importar_web(); proc_avanzar(); $ve = ve_sql($u);
        $hoy = date('Y-m-d');
        $cnt = fn(string $sql, array $a = []) => (function () use ($p, $sql, $a) { $s = $p->prepare($sql); $s->execute($a); return (int)$s->fetchColumn(); })();
        r(['ok' => true, 'importados' => $nuevos, 'usuario' => $u, 'listas' => listas(),
            'cifras' => [
                'sin_atender' => $cnt('SELECT COUNT(*) FROM contactos WHERE ' . $ve . ' AND etapa=\'nuevo\''),
                'vendedores' => $cnt('SELECT COUNT(*) FROM contactos WHERE ' . $ve . ' AND tipo IN (\'vendedor\',\'propietario_alquiler\') AND etapa NOT IN (\'cerrado\',\'perdido\')'),
                'compradores' => $cnt('SELECT COUNT(*) FROM contactos WHERE ' . $ve . ' AND tipo IN (\'comprador\',\'inquilino\') AND etapa NOT IN (\'cerrado\',\'perdido\')'),
                'en_cartera' => $cnt('SELECT COUNT(*) FROM inmuebles WHERE ' . $ve . ' AND estado IN (\'en_venta\',\'en_alquiler\',\'reservado\')'),
                'captacion' => $cnt('SELECT COUNT(*) FROM inmuebles WHERE ' . $ve . ' AND estado=\'captacion\''),
                'exclusivas' => $cnt('SELECT COUNT(*) FROM inmuebles WHERE ' . $ve . ' AND exclusiva=1 AND estado IN (\'en_venta\',\'en_alquiler\',\'reservado\')'),
                'vencidas' => $cnt('SELECT COUNT(*) FROM contactos WHERE ' . $ve . ' AND proxima_fecha IS NOT NULL AND substr(proxima_fecha,1,10) < ? AND etapa NOT IN (\'cerrado\',\'perdido\')', [$hoy])
                            + count(array_filter(pendientes($hoy, 5000, $u), fn($x) => $x['vencida'] && $x['de'] === 'tarea')),
            ],
            'embudo' => $p->query("SELECT etapa, COUNT(*) n FROM contactos WHERE $ve GROUP BY etapa")->fetchAll(PDO::FETCH_KEY_PAIR),
            'pendientes' => pendientes($hoy, 40, $u),
            'recientes' => $p->query("SELECT id,nombre,apellidos,telefono,tipo,origen,etapa,creado FROM contactos WHERE $ve ORDER BY creado DESC LIMIT 8")->fetchAll()]);

    case 'guia':
        crm_importar_web(); proc_avanzar(); r(['ok' => true] + guia_pasos($u));

    case 'alertas_leer': // ejecuta ahora la lectura del buzón de alertas
        $r0 = alertas_procesar(); if (isset($r0['error'])) fallo($r0['error']); r(['ok' => true] + $r0);

    case 'guia_resultado':
        try { $m = guia_resultado($u, (string)($in['clave'] ?? ''), (string)($in['resultado'] ?? ''), (string)($in['nota'] ?? ''), crm_fecha($in['fecha'] ?? '')); } catch (InvalidArgumentException $e) { fallo($e->getMessage()); }
        r(['ok' => true, 'mensaje' => $m] + guia_pasos($u));

    case 'contactos':
        [$w, $a] = filtros($in, ['nombre', 'apellidos', 'telefono', 'email', 'zonas', 'notas']);
        foreach (['etapa' => CRM_ETAPAS, 'tipo' => CRM_TIPOS, 'origen' => CRM_ORIGENES] as $k => $l) if (isset($l[$in[$k] ?? ''])) { $w[] = "$k=?"; $a[] = $in[$k]; }
        $w[] = ve_sql($u); if (($in['activos'] ?? '') === '1') $w[] = 'etapa NOT IN ("cerrado","perdido")';
        $s = $p->prepare('SELECT id,nombre,apellidos,telefono,email,tipo,origen,etapa,presupuesto,zonas,proxima_accion,proxima_fecha,responsable,creado FROM contactos'
            . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . ' ORDER BY CASE etapa WHEN "nuevo" THEN 0 ELSE 1 END, COALESCE(proxima_fecha,"9999"), creado DESC LIMIT 500');
        $s->execute($a); r(['ok' => true, 'contactos' => $s->fetchAll()]);

    case 'contacto':
        $c = fila('contactos', (int)($in['id'] ?? 0)); if (!$c) fallo('No existe', 404);
        $s = $p->prepare('SELECT a.*, u.nombre usuario_nombre FROM actividades a LEFT JOIN usuarios u ON u.id=a.usuario WHERE contacto_id=? ORDER BY COALESCE(a.fecha,a.creado) DESC'); $s->execute([$c['id']]);
        $i = $p->prepare('SELECT * FROM inmuebles WHERE propietario_id=? ORDER BY creado DESC'); $i->execute([$c['id']]);
        r(['ok' => true, 'contacto' => $c, 'actividades' => $s->fetchAll(), 'inmuebles' => array_values(array_filter($i->fetchAll(), fn($x) => ve_fila($u, $x))), 'cruces' => crm_cruce_contacto($c), 'procesos' => procesos_de($c['id'])]);

    case 'guardar_contacto':
        $id = (int)($in['id'] ?? 0); $d = $in['datos'] ?? [];
        $v = ['nombre' => crm_txt($d['nombre'] ?? '', 80), 'apellidos' => crm_txt($d['apellidos'] ?? '', 120), 'telefono' => crm_txt($d['telefono'] ?? '', 30), 'email' => strtolower(crm_txt($d['email'] ?? '', 120)),
            'tipo' => crm_opcion($d['tipo'] ?? '', CRM_TIPOS, 'otro'), 'origen' => crm_opcion($d['origen'] ?? '', CRM_ORIGENES, 'otro'), 'etapa' => crm_opcion($d['etapa'] ?? '', CRM_ETAPAS, 'nuevo'),
            'responsable' => crm_int($d['responsable'] ?? ''), 'operacion' => crm_opcion($d['operacion'] ?? '', ['' => '', 'compra' => 1, 'alquiler' => 1], ''),
            'tipo_inmueble' => crm_opcion($d['tipo_inmueble'] ?? '', ['' => ''] + CRM_TIPOS_INM, ''), 'zonas' => crm_txt($d['zonas'] ?? '', 300), 'presupuesto' => crm_int($d['presupuesto'] ?? ''),
            'hab_min' => crm_int($d['hab_min'] ?? ''), 'notas' => crm_txt($d['notas'] ?? '', 5000), 'proxima_accion' => crm_txt($d['proxima_accion'] ?? '', 200), 'proxima_fecha' => crm_fecha($d['proxima_fecha'] ?? ''),
            'consentimiento' => crm_bool($d['consentimiento'] ?? 0)];
        if (!puede($u, 'asignar')) $v['responsable'] = $id ? (fila('contactos', $id)['responsable'] ?? $uid) : $uid;
        if ($v['nombre'] === '' && $v['telefono'] === '') fallo('Pon al menos el nombre o el teléfono.');
        if ($v['email'] !== '' && !filter_var($v['email'], FILTER_VALIDATE_EMAIL)) fallo('El correo no es válido.');
        if (empty($in['forzar']) && ($dup = crm_duplicado($v['telefono'], $v['email'], $id))) r(['ok' => false, 'duplicado' => $dup, 'error' => 'Ya existe un contacto con ese teléfono o correo: ' . trim($dup['nombre'] . ' ' . $dup['apellidos']) . ' (#' . $dup['id'] . ').']);
        $id = escribir('contactos', $id, $v); crm_anotar($uid, 'contacto guardado', '#' . $id); r(['ok' => true, 'id' => $id]);

    case 'borrar_contacto':
        $p->prepare('DELETE FROM contactos WHERE id=?')->execute([(int)($in['id'] ?? 0)]); crm_anotar($uid, 'contacto borrado', '#' . (int)($in['id'] ?? 0)); r(['ok' => true]);

    case 'inmuebles':
        [$w, $a] = filtros($in, ['i.ref', 'i.zona', 'i.direccion', 'i.rc', 'i.descripcion', 'c.nombre', 'c.apellidos', 'c.telefono']);
        foreach (['estado' => CRM_ESTADOS_INM, 'tipo' => CRM_TIPOS_INM] as $k => $l) if (isset($l[$in[$k] ?? ''])) { $w[] = "i.$k=?"; $a[] = $in[$k]; }
        $w[] = ve_sql($u, 'i.responsable'); if (in_array($in['operacion'] ?? '', ['venta', 'alquiler'], true)) { $w[] = 'i.operacion=?'; $a[] = $in['operacion']; }
        $s = $p->prepare('SELECT i.*, c.nombre prop_nombre, c.apellidos prop_apellidos, c.telefono prop_telefono FROM inmuebles i LEFT JOIN contactos c ON c.id=i.propietario_id'
            . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . ' ORDER BY i.actualizado DESC LIMIT 500');
        $s->execute($a); r(['ok' => true, 'inmuebles' => $s->fetchAll()]);

    case 'inmueble':
        $i = fila('inmuebles', (int)($in['id'] ?? 0)); if (!$i) fallo('No existe', 404);
        $s = $p->prepare('SELECT a.*, u.nombre usuario_nombre, c.nombre c_nombre, c.apellidos c_apellidos FROM actividades a LEFT JOIN usuarios u ON u.id=a.usuario LEFT JOIN contactos c ON c.id=a.contacto_id WHERE inmueble_id=? ORDER BY COALESCE(a.fecha,a.creado) DESC'); $s->execute([$i['id']]);
        r(['ok' => true, 'inmueble' => $i, 'propietario' => $i['propietario_id'] && ve_fila($u, $pr = fila('contactos', (int)$i['propietario_id'])) ? $pr : null, 'publicacion' => pub_datos($i), 'actividades' => $s->fetchAll(), 'cruces' => array_values(array_filter(crm_cruce_inmueble($i), fn($x) => ve_fila($u, $x)))]);

    case 'guardar_inmueble':
        $id = (int)($in['id'] ?? 0); $d = $in['datos'] ?? [];
        $v = ['operacion' => crm_opcion($d['operacion'] ?? '', ['venta' => 1, 'alquiler' => 1], 'venta'), 'tipo' => crm_opcion($d['tipo'] ?? '', CRM_TIPOS_INM, 'piso'),
            'estado' => crm_opcion($d['estado'] ?? '', CRM_ESTADOS_INM, 'captacion'), 'exclusiva' => crm_bool($d['exclusiva'] ?? 0), 'precio' => crm_int($d['precio'] ?? ''),
            'valor_estimado' => crm_int($d['valor_estimado'] ?? ''), 'm2' => crm_int($d['m2'] ?? ''), 'hab' => crm_int($d['hab'] ?? ''), 'banos' => crm_int($d['banos'] ?? ''),
            'planta' => crm_txt($d['planta'] ?? '', 10), 'conservacion' => crm_txt($d['conservacion'] ?? '', 30), 'zona' => crm_txt($d['zona'] ?? '', 120),
            'direccion' => crm_txt($d['direccion'] ?? '', 200), 'rc' => strtoupper(crm_txt($d['rc'] ?? '', 20)), 'propietario_id' => crm_int($d['propietario_id'] ?? '') ?: null,
            'responsable' => crm_int($d['responsable'] ?? ''), 'comision' => crm_txt($d['comision'] ?? '', 60), 'fin_encargo' => crm_fecha($d['fin_encargo'] ?? ''), 'descripcion' => crm_txt($d['descripcion'] ?? '', 8000), 'certificado' => crm_opcion($d['certificado'] ?? '', CERT, '')];
        if (!puede($u, 'asignar')) $v['responsable'] = $id ? (fila('inmuebles', $id)['responsable'] ?? $uid) : $uid;
        foreach (['ascensor', 'garaje', 'terraza', 'piscina', 'trastero', 'exterior'] as $k) $v[$k] = crm_bool($d[$k] ?? 0);
        if ($v['propietario_id'] && !fila('contactos', $v['propietario_id'])) $v['propietario_id'] = null;
        $id = escribir('inmuebles', $id, $v); crm_ref($id); proc_inmueble_estado($id); crm_anotar($uid, 'inmueble guardado', '#' . $id); r(['ok' => true, 'id' => $id]);

    case 'borrar_inmueble':
        $p->prepare('DELETE FROM inmuebles WHERE id=?')->execute([(int)($in['id'] ?? 0)]); crm_anotar($uid, 'inmueble borrado', '#' . (int)($in['id'] ?? 0)); r(['ok' => true]);

    case 'actividad':
        $cid = crm_int($in['contacto_id'] ?? '') ?: null; $iid = crm_int($in['inmueble_id'] ?? '') ?: null;
        if (!$cid && !$iid) fallo('Falta a quién va la actividad.');
        $fecha = crm_fecha($in['fecha'] ?? ''); $hecha = $fecha && substr($fecha, 0, 10) >= date('Y-m-d') && empty($in['hecha']) ? 0 : 1;
        $texto = crm_txt($in['texto'] ?? '', 5000); if ($texto === '') fallo('Escribe qué ha pasado o qué hay que hacer.');
        $p->prepare('INSERT INTO actividades (creado,usuario,contacto_id,inmueble_id,tipo,texto,fecha,hecha) VALUES (?,?,?,?,?,?,?,?)')
          ->execute([crm_ahora(), $uid, $cid, $iid, crm_opcion($in['tipo'] ?? '', CRM_ACTIVIDADES, 'nota'), $texto, $fecha, $hecha]);
        if ($cid) { // tocar a un contacto nuevo lo pasa a «contactado»
            $p->prepare('UPDATE contactos SET actualizado=?, etapa=CASE WHEN etapa=\'nuevo\' AND ? IN (\'llamada\',\'whatsapp\',\'email\',\'visita\') THEN \'contactado\' ELSE etapa END WHERE id=?')->execute([crm_ahora(), $in['tipo'] ?? '', $cid]);
            if (!empty($in['siguiente'])) $p->prepare('UPDATE contactos SET proxima_accion=?, proxima_fecha=? WHERE id=?')->execute([crm_txt($in['siguiente'], 200), crm_fecha($in['siguiente_fecha'] ?? '') ?: date('Y-m-d', strtotime('+2 days')), $cid]);
        }
        r(['ok' => true]);

    case 'hecha':
        $p->prepare('UPDATE actividades SET hecha=1 WHERE id=?')->execute([(int)($in['id'] ?? 0)]); r(['ok' => true]);

    case 'hecho_contacto': // la «próxima acción» del contacto está hecha
        $id = (int)($in['id'] ?? 0); $c = fila('contactos', $id); if (!$c) fallo('No existe', 404);
        $p->prepare('INSERT INTO actividades (creado,usuario,contacto_id,tipo,texto,hecha) VALUES (?,?,?,?,?,1)')->execute([crm_ahora(), $uid, $id, 'tarea', 'Hecho: ' . ($c['proxima_accion'] ?: 'seguimiento')]);
        $p->prepare('UPDATE contactos SET proxima_accion=\'\', proxima_fecha=NULL, etapa=CASE WHEN etapa=\'nuevo\' THEN \'contactado\' ELSE etapa END, actualizado=? WHERE id=?')->execute([crm_ahora(), $id]);
        r(['ok' => true]);

    case 'tareas': r(['ok' => true, 'pendientes' => pendientes(date('Y-m-d'), 300, $u)]);

    // ---------- equipo: cuatro niveles y lo que puede cada uno ----------
    case 'usuarios':
        $ge = puede($u, 'usuarios'); $l = $p->query('SELECT id,email,nombre,rol,activo,creado,ultimo FROM usuarios ORDER BY id')->fetchAll();
        r(['ok' => true, 'usuarios' => $ge ? $l : array_values(array_filter($l, fn($x) => (int)$x['id'] === $uid)), 'yo' => $uid, 'direccion' => $dir, 'gestiona' => $ge, 'mi_nivel' => nivel($u['rol']), 'roles' => CRM_ROLES,
            'permisos' => $dir ? CRM_PERMISOS : null, 'matriz' => $dir ? perm_matriz() : null, 'agenda' => puede($u, 'ajustes') ? agenda_cfg() : null, 'dossier_ok' => ajuste('dossier_ok') === '1', 'portales' => puede($u, 'portales') ? $p->query('SELECT * FROM portales ORDER BY orden, nombre')->fetchAll() : null]);

    case 'guardar_usuario':
        $id = (int)($in['id'] ?? 0); $email = strtolower(crm_txt($in['email'] ?? '', 120)); $nombre = crm_txt($in['nombre'] ?? '', 80);
        $rol = crm_opcion($in['rol'] ?? '', CRM_ROLES, 'comercial'); $activo = crm_bool($in['activo'] ?? 1);
        if ($id === $uid && ($rol !== $u['rol'] || !$activo)) fallo('No puedes cambiar tu propio nivel ni quitarte el acceso.');
        $s = $p->prepare('SELECT rol FROM usuarios WHERE id=?'); $s->execute([$id]); $antes = $s->fetchColumn(); if ($id && $antes === false) fallo('Esa persona no existe.', 404);
        if (!$dir && (nivel($rol) <= nivel($u['rol']) || ($antes !== false && nivel((string)$antes) <= nivel($u['rol'])))) fallo('Solo puedes gestionar a personas de un nivel inferior al tuyo.', 403);
        if (!$id) {
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $nombre === '') fallo('Pon nombre y correo.');
            if (!clave_valida((string)($in['clave'] ?? ''))) fallo('La contraseña inicial necesita al menos 10 caracteres, con letras y números.');
            $p->prepare('INSERT INTO usuarios (email,nombre,hash,rol,creado) VALUES (?,?,?,?,?)')->execute([$email, $nombre, password_hash((string)$in['clave'], PASSWORD_DEFAULT), $rol, crm_ahora()]);
        } else {
            $p->prepare('UPDATE usuarios SET nombre=COALESCE(NULLIF(?,\'\'),nombre), rol=?, activo=? WHERE id=?')->execute([$nombre, $rol, $activo, $id]); if (!$activo) acceso_borrar($id);
            if (!empty($in['clave'])) { if (!clave_valida((string)$in['clave'])) fallo('La contraseña necesita al menos 10 caracteres, con letras y números.'); $p->prepare('UPDATE usuarios SET hash=? WHERE id=?')->execute([password_hash((string)$in['clave'], PASSWORD_DEFAULT), $id]); acceso_borrar($id); }
        }
        crm_anotar($uid, 'usuario guardado', ($email ?: '#' . $id) . ' · ' . CRM_ROLES[$rol]); r(['ok' => true]);

    case 'guardar_permiso':
        if (!$dir) fallo('Solo Dirección decide lo que puede cada nivel.', 403);
        $ro = (string)($in['rol'] ?? ''); $pe = (string)($in['permiso'] ?? ''); if ($ro === 'direccion' || !isset(CRM_ROLES[$ro], CRM_PERMISOS[$pe])) fallo('Ese permiso no se puede cambiar.');
        $p->prepare('INSERT INTO permisos VALUES (?,?,?) ON CONFLICT(rol,permiso) DO UPDATE SET valor=excluded.valor')->execute([$ro, $pe, crm_bool($in['valor'] ?? 0)]);
        crm_anotar($uid, 'permiso cambiado', CRM_ROLES[$ro] . ': ' . $pe . '=' . crm_bool($in['valor'] ?? 0)); r(['ok' => true]);

    // ---------- proceso ----------
    case 'procesos':
        proc_avanzar(); $t = ($in['tipo'] ?? '') === 'comprador' ? 'comprador' : 'vendedor';
        $s = $p->prepare('SELECT x.id,x.fase,x.paso,x.proximo,x.movido,x.no_escribir,x.contacto_id,x.inmueble_id,c.nombre,c.apellidos,c.telefono,c.origen,i.ref,i.zona,i.valor_estimado,i.precio FROM procesos x JOIN contactos c ON c.id=x.contacto_id LEFT JOIN inmuebles i ON i.id=x.inmueble_id
            WHERE x.tipo=? AND ' . ve_sql($u, 'COALESCE(c.responsable,i.responsable)') . ' ORDER BY COALESCE(x.proximo,\'9999\') LIMIT 1000'); $s->execute([$t]);
        r(['ok' => true, 'fases' => PROC_FASES[$t], 'procesos' => array_map(fn($x) => $x + ['que' => isset(PROC_PASOS[$x['paso']]) ? sprintf(PROC_PASOS[$x['paso']][2], $x['nombre'] ?: 'cliente') : '', 'respuestas' => respuestas_de($x['paso'])], $s->fetchAll()),
            'nombres' => PROC_RESPUESTAS + GUIA_RESULTADOS, 'embudo' => puede($u, 'resumen') ? (proc_embudo()[$t] ?? []) : null]);

    case 'proceso_respuesta':
        try { $m = proc_respuesta($u, (int)($in['id'] ?? 0), (string)($in['respuesta'] ?? ''), crm_txt($in['nota'] ?? '', 1000), crm_fecha($in['fecha'] ?? '')); } catch (InvalidArgumentException $e) { fallo($e->getMessage()); }
        r(['ok' => true, 'mensaje' => $m]);

    case 'agenda':
        $s = $p->query('SELECT t.*, c.nombre, c.apellidos, c.telefono, i.ref, i.direccion, i.zona, us.nombre quien FROM citas t LEFT JOIN contactos c ON c.id=t.contacto_id LEFT JOIN inmuebles i ON i.id=t.inmueble_id LEFT JOIN usuarios us ON us.id=t.responsable
            WHERE t.estado=\'activa\' AND substr(t.inicio,1,10) >= \'' . date('Y-m-d') . '\' AND ' . ve_sql($u, 't.responsable') . ' ORDER BY t.inicio LIMIT 300');
        r(['ok' => true, 'citas' => $s->fetchAll(), 'configurada' => (bool)agenda_cfg()['dias']]);

    case 'guardar_agenda':
        $dias = []; foreach ((array)($in['dias'] ?? []) as $n => $l) if ((int)$n >= 1 && (int)$n <= 7) foreach ((array)$l as $t) if (preg_match('/^\d\d:\d\d$/', $t[0] ?? '') && preg_match('/^\d\d:\d\d$/', $t[1] ?? '') && $t[0] < $t[1]) $dias[(int)$n][] = [$t[0], $t[1]];
        ajuste('agenda', json_encode(['dias' => $dias, 'minutos' => min(240, max(15, (int)($in['minutos'] ?? 60))), 'antelacion' => min(168, max(0, (int)($in['antelacion'] ?? 12)))])); crm_anotar($uid, 'horario de visitas'); r(['ok' => true]);

    case 'aprobar_dossier':
        ajuste('dossier_ok', crm_bool($in['valor'] ?? 0) ? '1' : '0'); crm_anotar($uid, 'dossier ' . (crm_bool($in['valor'] ?? 0) ? 'aprobado' : 'retirado')); r(['ok' => true]);

    // ---------- publicar ----------
    case 'publicar':
        $i = fila('inmuebles', (int)($in['inmueble_id'] ?? 0)); if (!$i) fallo('No existe', 404); $po = (string)($in['portal'] ?? '');
        $s = $p->prepare('SELECT nombre FROM portales WHERE clave=? AND activo=1'); $s->execute([$po]); $pn = $s->fetchColumn(); if ($pn === false) fallo('Ese portal no existe.');
        if (!crm_bool($in['valor'] ?? 0)) { $p->prepare('DELETE FROM publicaciones WHERE inmueble_id=? AND portal=?')->execute([$i['id'], $po]); crm_anotar($uid, 'anuncio retirado', $i['ref'] . ' · ' . $pn);
            r(['ok' => true, 'mensaje' => $po === 'web' ? 'Retirado de la web.' : 'Marcado como no publicado. Acuérdate de retirarlo también en ' . $pn . '.']); }
        if ($f = pub_falta($i)) fallo('Todavía no se puede publicar. Falta: ' . implode(', ', $f) . '.');
        $p->prepare('INSERT OR IGNORE INTO publicaciones (inmueble_id,portal,desde) VALUES (?,?,?)')->execute([$i['id'], $po, crm_ahora()]); crm_anotar($uid, 'anuncio publicado', $i['ref'] . ' · ' . $pn);
        r(['ok' => true, 'mensaje' => $po === 'web' ? 'Publicado en la web.' : $pn . ' aún no está conectado: súbelo a mano y pega aquí el enlace.']);

    case 'enlace_portal':
        $e = (string)($in['enlace'] ?? ''); if (!preg_match('#^https://#', $e)) fallo('Pega el enlace completo del anuncio (empieza por https://).');
        $p->prepare('UPDATE publicaciones SET enlace=? WHERE inmueble_id=? AND portal=?')->execute([crm_txt($e, 300), (int)($in['inmueble_id'] ?? 0), (string)($in['portal'] ?? '')]); r(['ok' => true]);

    case 'guardar_portal':
        $k = (string)($in['clave'] ?? ''); $n = mb_strtoupper(crm_txt($in['nombre'] ?? '', 40));
        if ($k === '') { $k = trim(preg_replace('/[^a-z0-9]+/', '-', crm_norm($n)), '-'); if ($k === '') fallo('Pon el nombre del portal.'); $p->prepare('INSERT INTO portales (clave,nombre) VALUES (?,?)')->execute([$k, $n]); }
        elseif ($k === 'web') fallo('La web no se puede quitar.'); else $p->prepare('UPDATE portales SET activo=? WHERE clave=?')->execute([crm_bool($in['activo'] ?? 1), $k]);
        crm_anotar($uid, 'portal guardado', $k); r(['ok' => true]);

    case 'autocompletar': // Catastro + borrador de descripción con lo que consta
        $i = fila('inmuebles', (int)($in['inmueble_id'] ?? 0)); if (!$i) fallo('No existe', 404); $hecho = [];
        if ($i['rc'] !== '') { try { $c = val_catastro($i['rc']); if (empty($c['varios'])) { $p->prepare('UPDATE inmuebles SET m2=COALESCE(m2,?), ano=COALESCE(ano,?), planta=CASE WHEN planta=\'\' THEN ? ELSE planta END, direccion=CASE WHEN direccion=\'\' THEN ? ELSE direccion END WHERE id=?')
            ->execute([$c['m2'] ?? null, $c['ano'] ?? null, (string)($c['planta'] ?? ''), (string)($c['direccion'] ?? ''), $i['id']]); $hecho[] = 'Catastro'; } } catch (Throwable $e) { $hecho[] = 'Catastro no ha contestado'; } }
        $i = fila('inmuebles', (int)$i['id']); if ($i['descripcion'] === '') { $p->prepare('UPDATE inmuebles SET descripcion=? WHERE id=?')->execute([pub_descripcion($i), $i['id']]); $hecho[] = 'borrador de descripción'; }
        r(['ok' => true, 'mensaje' => $hecho ? 'Completado: ' . implode(' y ', $hecho) . '. Repásalo.' : 'No había nada que completar. Añade la referencia catastral.']);

    case 'subir_foto_inm':
        $iid = (int)($in['inmueble_id'] ?? 0); if (!fila('inmuebles', $iid)) fallo('No existe', 404); $d = pub_dir($iid, 'fotos-inmuebles'); $l = glob("$d/*.jpg") ?: [];
        if (!$l) foreach (pub_fotos($iid) as $n => $f) copy($f, sprintf('%s/%03d.jpg', $d, $n + 1)); $l = glob("$d/*.jpg") ?: []; if (count($l) >= 40) fallo('Como mucho 40 fotos.');
        $b = base64_decode(preg_replace('#^data:image/jpeg;base64,#', '', (string)($in['data'] ?? '')), true);
        if (!$b || strlen($b) > 4000000 || substr($b, 0, 3) !== "\xFF\xD8\xFF" || (function_exists('imagecreatefromstring') && !@imagecreatefromstring($b))) fallo('La foto no es válida.');
        $n = $l ? (int)basename(end($l)) + 1 : 1; file_put_contents(sprintf('%s/%03d.jpg', $d, $n), $b); r(['ok' => true, 'n' => count($l) + 1]);

    case 'borrar_foto_inm': case 'portada_foto_inm':
        $iid = (int)($in['inmueble_id'] ?? 0); $n = (int)($in['n'] ?? 0); $d = pub_dir($iid, 'fotos-inmuebles'); if (!(glob("$d/*.jpg") ?: [])) foreach (pub_fotos($iid) as $k => $f) copy($f, sprintf('%s/%03d.jpg', $d, $k + 1));
        $l = glob("$d/*.jpg") ?: []; if (!isset($l[$n - 1])) fallo('Esa foto ya no está.'); $x = $l[$n - 1]; unset($l[$n - 1]); if ($acc === 'borrar_foto_inm') unlink($x); else array_unshift($l, $x);
        foreach (array_values($l) as $k => $f) rename($f, "$d/t" . sprintf('%03d.jpg', $k + 1)); foreach (glob("$d/t*.jpg") ?: [] as $f) rename($f, "$d/" . substr(basename($f), 1)); r(['ok' => true]);

    case 'subir_documento': // al subir el contrato el inmueble pasa solo a «En venta»
        $i = fila('inmuebles', (int)($in['inmueble_id'] ?? 0)); if (!$i) fallo('No existe', 404); $t = crm_opcion($in['tipo'] ?? '', DOC_TIPOS, 'otro');
        $dd = pub_dir((int)$i['id'], 'documentos'); $su = (string)($in['subida'] ?? ''); if (!preg_match('/^[a-f0-9]{32}$/', $su)) fallo('Falta el fichero.'); $tm = "$dd/$su.subiendo"; if (!is_file($tm)) fallo('No ha llegado el fichero. Inténtalo otra vez.');
        $cab = (string)file_get_contents($tm, false, null, 0, 1024); $fin = (string)file_get_contents($tm, false, null, max(0, filesize($tm) - 2048)); if (!str_contains($cab, '%PDF-') || !str_contains($fin, '%%EOF')) { @unlink($tm); fallo('El fichero no es un PDF o ha llegado cortado. Inténtalo otra vez.'); }
        $f = bin2hex(random_bytes(12)) . '.pdf'; rename($tm, "$dd/$f"); @chmod("$dd/$f", 0640); $nom = crm_txt($in['nombre'] ?? '', 120); if ($nom === '') $nom = $i['ref'] . ' ' . DOC_TIPOS[$t] . '.pdf';
        $p->prepare('INSERT INTO documentos (inmueble_id,tipo,nombre,fichero,creado,usuario) VALUES (?,?,?,?,?,?)')->execute([$i['id'], $t, $nom, $f, crm_ahora(), $uid]); crm_anotar($uid, 'documento subido', $i['ref'] . ' · ' . $t); $m = DOC_TIPOS[$t] . ': guardado en PDF.';
        if (in_array($t, ['exclusiva', 'encargo'], true)) { $es = $i['operacion'] === 'alquiler' ? 'en_alquiler' : 'en_venta';
            $p->prepare('UPDATE inmuebles SET exclusiva=CASE WHEN ? THEN 1 ELSE exclusiva END, estado=CASE WHEN estado IN (\'captacion\',\'retirado\') THEN ? ELSE estado END, actualizado=? WHERE id=?')->execute([(int)($t === 'exclusiva'), $es, crm_ahora(), $i['id']]); proc_inmueble_estado((int)$i['id']); $m = 'Contrato guardado. Pasa a ' . mb_strtoupper(CRM_ESTADOS_INM[$es]) . '.'; }
        r(['ok' => true, 'mensaje' => $m]);

    case 'subir_trozo': // los PDF llegan a trozos: así caben escrituras largas
        $i = fila('inmuebles', (int)($in['inmueble_id'] ?? 0)); if (!$i) fallo('No existe', 404); $su = (string)($in['subida'] ?? ''); $n = (int)($in['n'] ?? -1); $b = base64_decode((string)($in['data'] ?? ''), true);
        if (!preg_match('/^[a-f0-9]{32}$/', $su) || $n < 0 || !$b || strlen($b) > 3100000) fallo('Trozo no válido'); $dd = pub_dir((int)$i['id'], 'documentos'); $tm = "$dd/$su.subiendo";
        if ($n === 0) foreach (glob("$dd/*.subiendo") ?: [] as $v) if (filemtime($v) < time() - 3600) @unlink($v); // restos de subidas cortadas
        clearstatcache(); $ya = is_file($tm) ? filesize($tm) : 0; if ($ya !== $n * 3000000) fallo('La subida se ha cortado. Inténtalo otra vez.'); if ($ya + strlen($b) > 60000000) { @unlink($tm); fallo('El PDF pasa de 60 MB.'); }
        file_put_contents($tm, $b, FILE_APPEND | LOCK_EX); r(['ok' => true]);

    case 'letra_certificado':
        $i = fila('inmuebles', (int)($in['inmueble_id'] ?? 0)); if (!$i) fallo('No existe', 404); $le = (string)($in['letra'] ?? ''); if (!isset(CERT[$le])) fallo('Letra no válida');
        $p->prepare('UPDATE inmuebles SET certificado=?, actualizado=? WHERE id=?')->execute([$le, crm_ahora(), $i['id']]); r(['ok' => true]);

    case 'borrar_documento':
        $s = $p->prepare('SELECT * FROM documentos WHERE id=? AND inmueble_id=?'); $s->execute([(int)($in['id'] ?? 0), (int)($in['inmueble_id'] ?? 0)]); if ($x = $s->fetch()) { @unlink(pub_dir((int)$x['inmueble_id'], 'documentos') . '/' . $x['fichero']); $p->prepare('DELETE FROM documentos WHERE id=?')->execute([$x['id']]); crm_anotar($uid, 'documento borrado', $x['nombre']); }
        r(['ok' => true]);

    // ---------- valoraciones con testigos ----------
    case 'valoraciones':
        $s = $p->prepare('SELECT v.id, v.creado, v.estado, v.emitida, v.finalidad, v.token, i.ref, i.zona, i.direccion FROM valoraciones v JOIN inmuebles i ON i.id=v.inmueble_id'
            . ' WHERE ' . ve_sql($u, 'i.responsable') . (!empty($in['inmueble_id']) ? ' AND v.inmueble_id=?' : '') . ' ORDER BY v.id DESC LIMIT 200');
        $s->execute(!empty($in['inmueble_id']) ? [(int)$in['inmueble_id']] : []);
        $l = $s->fetchAll();
        foreach ($l as &$x) { $d = val_datos((int)$x['id']); $x['valor'] = $d['calculo']['valor'] ?? null; $x['n'] = $d['calculo']['n'] ?? 0; }
        r(['ok' => true, 'valoraciones' => $l]);

    case 'nueva_valoracion':
        $iid = (int)($in['inmueble_id'] ?? 0); $inm = fila('inmuebles', $iid); if (!$inm) fallo('Primero guarda el inmueble.');
        $p->prepare('INSERT INTO valoraciones (creado,actualizado,usuario,inmueble_id,cliente_id,finalidad) VALUES (?,?,?,?,?,?)')
          ->execute([crm_ahora(), crm_ahora(), $uid, $iid, $inm['propietario_id'], crm_opcion($in['finalidad'] ?? '', ['venta' => 1, 'alquiler' => 1, 'herencia' => 1, 'divorcio' => 1, 'otra' => 1], 'venta')]);
        $vid = (int)$p->lastInsertId(); $n = val_sugerir($vid, $uid);
        crm_anotar($uid, 'valoración creada', '#' . $vid . ' de ' . $inm['ref']); r(['ok' => true, 'id' => $vid, 'sugeridos' => $n]);

    case 'valoracion':
        $d = val_datos((int)($in['id'] ?? 0)); if (!$d) fallo('No existe', 404);
        $z = val_zona($d['inmueble']);
        r(['ok' => true] + $d + ['fuentes' => VAL_FUENTES, 'minimo' => VAL_MIN_TESTIGOS, 'zona' => $z, 'fotos' => val_fotos((int)$d['valoracion']['id']),
            'tendencia' => val_tendencia($z, $d['inmueble']), 'catastro' => json_decode((string)$d['valoracion']['catastro'], true),
            'criterios' => array_map(fn($k, $c) => ['clave' => $k, 'nombre' => $c[0], 'min' => $c[1], 'max' => $c[2]], array_keys(VAL_CRITERIOS), VAL_CRITERIOS), 'ajuste_max' => VAL_AJUSTE_MAX]);

    case 'catastro_valoracion':
        $p->prepare('UPDATE valoraciones SET estado=\'borrador\', revisada_en=NULL WHERE id=?')->execute([(int)($in['id'] ?? 0)]);
        $vid = (int)($in['id'] ?? 0); $d = val_datos($vid); if (!$d) fallo('No existe', 404);
        $rc = (string)($in['rc'] ?? $d['inmueble']['rc']);
        try { $c = val_catastro($rc); } catch (Throwable $e) { fallo($e->getMessage()); }
        if (!empty($c['varios']) && empty($c['m2'])) r(['ok' => true, 'varios' => $c['varios']]);
        if (!empty($c['lat'])) { $c['mapa'] = (bool)val_mapa((float)$c['lat'], (float)$c['lon'], 'parcela'); } // se genera ahora para que el informe no espere
        $p->prepare('UPDATE valoraciones SET catastro=?, actualizado=? WHERE id=?')->execute([json_encode($c, JSON_UNESCAPED_UNICODE), crm_ahora(), $vid]);
        $p->prepare('UPDATE inmuebles SET rc=?, m2=COALESCE(?, m2), ano=COALESCE(?, ano), direccion=CASE WHEN direccion=\'\' THEN ? ELSE direccion END, actualizado=? WHERE id=?')
          ->execute([$c['rc'], $c['m2'] ?? null, $c['ano'] ?? null, $c['direccion'] ?? '', crm_ahora(), $d['inmueble']['id']]);
        r(['ok' => true, 'catastro' => $c]);

    case 'valor_catastral':
        $p->prepare('UPDATE valoraciones SET estado=\'borrador\', revisada_en=NULL WHERE id=?')->execute([(int)($in['id'] ?? 0)]);
        $p->prepare('UPDATE valoraciones SET valor_catastral=? WHERE id=?')->execute([crm_int($in['valor'] ?? ''), (int)($in['id'] ?? 0)]); r(['ok' => true]);

    case 'subir_foto':
        $vid = (int)($in['id'] ?? 0); if (!val_datos($vid)) fallo('No existe', 404);
        if (count(val_fotos($vid)) >= 16) fallo('Como mucho 16 fotos por informe.');
        $b = base64_decode(preg_replace('#^data:image/jpeg;base64,#', '', (string)($in['data'] ?? '')), true);
        if (!$b || strlen($b) > 2500000 || substr($b, 0, 3) !== "\xFF\xD8\xFF") fallo('La foto no es válida (solo JPEG de hasta 2,5 MB).');
        if (function_exists('imagecreatefromstring') && !@imagecreatefromstring($b)) fallo('La foto está dañada.');
        $dirf = val_dir_fotos($vid); $lk = fopen($dirf . '/.lock', 'c'); flock($lk, LOCK_EX); // nada de pisarse con otra subida o con el cambio de portada
        $n = 1; foreach (val_fotos($vid) as $f) $n = max($n, (int)$f + 1);
        file_put_contents($dirf . '/' . str_pad((string)$n, 3, '0', STR_PAD_LEFT) . '.jpg', $b); flock($lk, LOCK_UN); r(['ok' => true, 'fotos' => val_fotos($vid)]);

    case 'borrar_foto':
        $vid = (int)($in['id'] ?? 0); $f = basename((string)($in['foto'] ?? ''));
        if (preg_match('/^\d{3}\.jpg$/', $f)) @unlink(val_dir_fotos($vid) . '/' . $f); r(['ok' => true, 'fotos' => val_fotos($vid)]);

    case 'portada_foto': // la elegida pasa a ser la primera
        $vid = (int)($in['id'] ?? 0); $f = basename((string)($in['foto'] ?? '')); $dirf = val_dir_fotos($vid); $lk = fopen($dirf . '/.lock', 'c'); flock($lk, LOCK_EX);
        $orden = val_fotos($vid);
        if (preg_match('/^\d{3}\.jpg$/', $f) && in_array($f, $orden, true)) {
            $orden = array_merge([$f], array_values(array_diff($orden, [$f]))); // la elegida primero, el resto en su orden
            foreach ($orden as $i => $x) rename("$dirf/$x", sprintf('%s/t%03d.jpg', $dirf, $i + 1));
            foreach (glob("$dirf/t*.jpg") ?: [] as $x) rename($x, "$dirf/" . substr(basename($x), 1));
        }
        r(['ok' => true, 'fotos' => val_fotos($vid)]);

    case 'mercado':
        $l = val_zonas_lista();
        $s = $p->query('SELECT zona, fuente, COUNT(*) n, MAX(mes) ultimo FROM serie_precios GROUP BY zona, fuente')->fetchAll();
        foreach ($l as &$z) $z['series'] = array_values(array_filter($s, fn($x) => $x['zona'] === $z['clave']));
        r(['ok' => true, 'zonas' => $l]);

    case 'serie':
        $zc = (string)($in['zona'] ?? '');
        $s = $p->prepare('SELECT mes, eur_m2, fuente FROM serie_precios WHERE zona=? ORDER BY mes'); $s->execute([$zc]);
        $z = array_values(array_filter(val_zonas_lista(), fn($x) => $x['clave'] === $zc))[0] ?? null;
        r(['ok' => true, 'puntos' => $s->fetchAll(), 'tendencia' => $z ? val_tendencia($z + ['nombre' => $z['nombre']], ['zona' => $z['nombre']]) : null]);

    case 'pegar_serie':
        $zc = (string)($in['zona'] ?? ''); $fu = crm_opcion($in['fuente'] ?? '', ['notariado' => 1, 'idealista' => 1, 'otra' => 1], 'otra');
        if (!in_array($zc, array_column(val_zonas_lista(), 'clave'), true)) fallo('Zona desconocida.');
        $l = val_leer_serie((string)($in['texto'] ?? '')); if (!$l) fallo('No he encontrado meses con su precio. Pon una línea por mes: «11/2026  2.191».');
        $s = $p->prepare('INSERT INTO serie_precios VALUES (?,?,?,?) ON CONFLICT(zona,mes,fuente) DO UPDATE SET eur_m2=excluded.eur_m2');
        foreach ($l as $m => $v) $s->execute([$zc, $m, $v, $fu]);
        crm_anotar($uid, 'serie de precios', "$zc $fu " . count($l) . ' meses'); r(['ok' => true, 'n' => count($l)]);

    case 'notariado':
        $s = $p->prepare('SELECT * FROM zona_notariado WHERE zona=?'); $s->execute([(string)($in['zona'] ?? '')]); r(['ok' => true, 'datos' => $s->fetch() ?: null]);

    case 'guardar_notariado':
        $zc = (string)($in['zona'] ?? ''); if (!in_array($zc, array_column(val_zonas_lista(), 'clave'), true)) fallo('Zona desconocida.');
        $x = $in['datos'] ?? []; $per = crm_txt($x['periodo'] ?? '', 60); if ($per === '') fallo('Pon el periodo de los datos (p. ej. «últimos 12 meses a noviembre 2026»).');
        $dec = fn($v) => ($t = str_replace(',', '.', preg_replace('/[^\d,.]/', '', (string)$v))) === '' ? null : (float)$t;
        $p->prepare('INSERT INTO zona_notariado VALUES (?,?,?,?,?,?,?,?,?,?) ON CONFLICT(zona) DO UPDATE SET periodo=excluded.periodo, compraventas=excluded.compraventas, eur_m2=excluded.eur_m2,
            superficie=excluded.superficie, importe_medio=excluded.importe_medio, pct_hipoteca=excluded.pct_hipoteca, prestamo_medio=excluded.prestamo_medio, ambito=excluded.ambito, actualizado=excluded.actualizado')
          ->execute([$zc, $per, crm_int($x['compraventas'] ?? ''), crm_int($x['eur_m2'] ?? ''), crm_int($x['superficie'] ?? ''), crm_int($x['importe_medio'] ?? ''), $dec($x['pct_hipoteca'] ?? ''),
            crm_int($x['prestamo_medio'] ?? ''), crm_txt($x['ambito'] ?? '', 80), crm_ahora()]);
        crm_anotar($uid, 'datos notariado', $zc); r(['ok' => true]);

    case 'borrar_serie':
        $p->prepare('DELETE FROM serie_precios WHERE zona=? AND fuente=?')->execute([(string)($in['zona'] ?? ''), (string)($in['fuente'] ?? '')]); r(['ok' => true]);

    case 'guardar_valoracion':
        $vid = (int)($in['id'] ?? 0); $d = val_datos($vid); if (!$d) fallo('No existe', 404);
        $neg = max(0, min(0.2, (float)str_replace(',', '.', (string)($in['negociacion'] ?? 6)) / 100));
        $p->prepare('UPDATE valoraciones SET negociacion=?, precio_salida=?, conclusiones=?, finalidad=?, cliente_id=?, actualizado=?, estado=\'borrador\' WHERE id=?')
          ->execute([$neg, crm_int($in['precio_salida'] ?? ''), crm_txt($in['conclusiones'] ?? '', 4000), crm_opcion($in['finalidad'] ?? '', ['venta' => 1, 'alquiler' => 1, 'herencia' => 1, 'divorcio' => 1, 'otra' => 1], 'venta'),
            crm_int($in['cliente_id'] ?? '') ?: null, crm_ahora(), $vid]);
        $s0 = $in['sujeto'] ?? []; // características de la vivienda valorada (se guardan en el inmueble)
        $v = ['m2' => crm_int($s0['m2'] ?? ''), 'ano' => crm_int($s0['ano'] ?? ''), 'planta' => crm_txt($s0['planta'] ?? '', 10), 'conservacion' => crm_opcion($s0['conservacion'] ?? '', VAL_CONSERVACION, 'bueno'),
            'hab' => crm_int($s0['hab'] ?? ''), 'banos' => crm_int($s0['banos'] ?? ''), 'tipo' => crm_opcion($s0['tipo'] ?? '', CRM_TIPOS_INM, $d['inmueble']['tipo'])];
        foreach (['ascensor', 'garaje', 'terraza', 'piscina', 'trastero', 'exterior'] as $k) $v[$k] = crm_bool($s0[$k] ?? 0);
        $v['actualizado'] = crm_ahora();
        $p->prepare('UPDATE inmuebles SET ' . implode(',', array_map(fn($k) => "$k=?", array_keys($v))) . ' WHERE id=?')->execute(array_merge(array_values($v), [$d['inmueble']['id']]));
        r(['ok' => true] + val_datos($vid));

    case 'testigo':
        $vid = (int)($in['valoracion_id'] ?? 0);
        try { $tid = val_guardar_testigo($in['datos'] ?? [], $uid); } catch (InvalidArgumentException $e) { fallo($e->getMessage()); }
        if ($vid) { $p->prepare('INSERT OR IGNORE INTO valoracion_testigos (valoracion_id,testigo_id) VALUES (?,?)')->execute([$vid, $tid]); $p->prepare('UPDATE valoraciones SET estado=\'borrador\', revisada_en=NULL, actualizado=? WHERE id=?')->execute([crm_ahora(), $vid]); }
        r(['ok' => true, 'id' => $tid]);

    case 'marcar_testigo':
        $p->prepare('UPDATE valoracion_testigos SET incluido=?, forzado=?, coef_manual=?, motivo=? WHERE valoracion_id=? AND testigo_id=?')
          ->execute([crm_bool($in['incluido'] ?? 1), crm_bool($in['forzado'] ?? 0), ($cm = (float)str_replace(',', '.', (string)($in['coef_manual'] ?? ''))) > 0.5 && $cm < 1.5 ? $cm : null,
            crm_txt($in['motivo'] ?? '', 200), (int)($in['valoracion_id'] ?? 0), (int)($in['testigo_id'] ?? 0)]);
        $p->prepare('UPDATE valoraciones SET estado=\'borrador\', revisada_en=NULL WHERE id=?')->execute([(int)($in['valoracion_id'] ?? 0)]);
        r(['ok' => true]);

    case 'quitar_testigo':
        $p->prepare('UPDATE valoraciones SET estado=\'borrador\', revisada_en=NULL WHERE id=?')->execute([(int)($in['valoracion_id'] ?? 0)]);
        $p->prepare('DELETE FROM valoracion_testigos WHERE valoracion_id=? AND testigo_id=?')->execute([(int)($in['valoracion_id'] ?? 0), (int)($in['testigo_id'] ?? 0)]); r(['ok' => true]);

    case 'banco_testigos': // testigos guardados y de la cartera que encajan con la zona y el tipo
        $d = val_datos((int)($in['valoracion_id'] ?? 0)); if (!$d) fallo('No existe', 404);
        val_cartera_a_testigos($uid);
        $ya = array_column($d['calculo']['filas'], 'id');
        $q = trim((string)($in['q'] ?? '')); $z = crm_norm($q !== '' ? $q : (string)$d['inmueble']['zona']);
        $l = array_values(array_filter($p->query('SELECT * FROM testigos ORDER BY fecha DESC LIMIT 2000')->fetchAll(), function ($t) use ($ya, $z, $d) {
            if (in_array($t['id'], $ya) || (int)$t['inmueble_id'] === (int)$d['inmueble']['id']) return false;
            return $z === '' || str_contains(crm_norm($t['zona'] . ' ' . $t['direccion']), $z);
        }));
        r(['ok' => true, 'testigos' => array_slice($l, 0, 150), 'fuentes' => VAL_FUENTES]);

    case 'anadir_testigos':
        $p->prepare('UPDATE valoraciones SET estado=\'borrador\', revisada_en=NULL WHERE id=?')->execute([(int)($in['valoracion_id'] ?? 0)]);
        $vid = (int)($in['valoracion_id'] ?? 0); $n = 0;
        foreach ((array)($in['ids'] ?? []) as $tid) { $p->prepare('INSERT OR IGNORE INTO valoracion_testigos (valoracion_id,testigo_id) VALUES (?,?)')->execute([$vid, (int)$tid]); $n++; }
        r(['ok' => true, 'n' => $n]);

    case 'pegar_testigos':
        $p->prepare('UPDATE valoraciones SET estado=\'borrador\', revisada_en=NULL WHERE id=?')->execute([(int)($in['valoracion_id'] ?? 0)]);
        $vid = (int)($in['valoracion_id'] ?? 0); $l = val_leer_pegado((string)($in['texto'] ?? ''));
        if (isset($l['error'])) fallo($l['error']); if (!$l) fallo('No he encontrado filas con precio y metros. La primera fila debe tener los nombres de las columnas.');
        $n = 0; $malos = [];
        foreach ($l as $i => $t) { try { $tid = val_guardar_testigo($t, $uid); if ($vid) $p->prepare('INSERT OR IGNORE INTO valoracion_testigos (valoracion_id,testigo_id) VALUES (?,?)')->execute([$vid, $tid]); $n++; } catch (InvalidArgumentException $e) { $malos[] = 'Fila ' . ($i + 2) . ': ' . $e->getMessage(); } }
        r(['ok' => true, 'n' => $n, 'avisos' => $malos]);

    case 'justificar': // «buscar la justificación» sin guardar nada
        $d = val_datos((int)($in['id'] ?? 0)); if (!$d) fallo('No existe', 404);
        r(['ok' => true] + val_justificar($d, (array)($in['criterios'] ?? [])));

    case 'guardar_ajuste':
        $vid = (int)($in['id'] ?? 0); $d = val_datos($vid); if (!$d) fallo('No existe', 404);
        $j = val_justificar($d, (array)($in['criterios'] ?? []));
        $texto = crm_txt($in['justificacion'] ?? '', 6000); if ($j['criterios'] && $texto === '') $texto = $j['justificacion'];
        $a = ['total' => $j['total'], 'criterios' => $j['criterios'], 'justificacion' => $j['criterios'] ? $texto : '', 'avisos' => $j['avisos'], 'percentil' => $j['percentil'], 'por' => $u['nombre'], 'en' => crm_ahora()];
        $p->prepare('UPDATE valoraciones SET ajuste=?, estado=\'borrador\', revisada_en=NULL, actualizado=? WHERE id=?')->execute([json_encode($a, JSON_UNESCAPED_UNICODE), crm_ahora(), $vid]);
        crm_anotar($uid, 'ajuste del agente', '#' . $vid . ' ' . $j['total'] . ' %'); r(['ok' => true] + val_datos($vid));

    case 'revisar': // el agente da el informe por bueno tras verlo
        $vid = (int)($in['id'] ?? 0); $d = val_datos($vid); if (!$d) fallo('No existe', 404);
        if (!$d['calculo']['valor']) fallo('Todavía no hay valor: faltan testigos o los metros de la vivienda.');
        $a = $d['calculo']['ajuste'];
        foreach ($a['criterios'] as $cr) if ($cr['pct'] && mb_strlen((string)$cr['nota']) < 15) fallo('Falta la nota del agente en «' . $cr['nombre'] . '». Sin ella no se puede justificar el ajuste ante el cliente.');
        $p->prepare('UPDATE valoraciones SET estado=\'revisada\', revisada_por=?, revisada_en=? WHERE id=?')->execute([$uid, crm_ahora(), $vid]);
        crm_anotar($uid, 'valoración revisada', '#' . $vid); r(['ok' => true]);

    case 'emitir_valoracion':
        $vid = (int)($in['id'] ?? 0); $d = val_datos($vid); if (!$d) fallo('No existe', 404);
        if (!in_array($d['valoracion']['estado'], ['revisada', 'emitida'], true) || empty($d['valoracion']['revisada_en'])) fallo('Antes de emitir, revisa la vista previa y pulsa «Dar por revisada» en la revisión del agente.');
        if (!$d['calculo']['valor']) fallo('Todavía no hay valor: faltan testigos o los metros de la vivienda.');
        if (!$d['calculo']['suficiente'] && empty($in['provisional'])) r(['ok' => false, 'pocos' => true, 'error' => 'Hay ' . $d['calculo']['n'] . ' testigos válidos y el informe completo pide al menos ' . VAL_MIN_TESTIGOS . '.']);
        $d['zona'] = val_zona($d['inmueble']); $d['agente'] = $u; $d['emitida'] = crm_ahora(); $d['tendencia'] = val_tendencia($d['zona'], $d['inmueble']);
        $d['zonas'] = val_zonas_lista(); unset($d['agente']['clave'], $d['agente']['hash']);
        $d['notariado'] = val_notariado($d['zona']); $d['oficiales'] = ine_resumen(ine_datos()); $d['fotos'] = val_fotos($vid);
        $tok = $d['valoracion']['token'] ?: bin2hex(random_bytes(16));
        $p->prepare('UPDATE valoraciones SET estado=\'emitida\', emitida=?, instantanea=?, token=? WHERE id=?')->execute([$d['emitida'], json_encode($d, JSON_UNESCAPED_UNICODE), $tok, $vid]);
        crm_anotar($uid, 'informe de valoración emitido', '#' . $vid); r(['ok' => true, 'token' => $tok]);

    case 'borrar_valoracion':
        $p->prepare('DELETE FROM valoraciones WHERE id=?')->execute([(int)($in['id'] ?? 0)]); r(['ok' => true]);

    case 'registro':
        r(['ok' => true, 'registro' => $p->query('SELECT g.momento,g.accion,g.detalle,g.ip,u.nombre FROM registro g LEFT JOIN usuarios u ON u.id=g.usuario ORDER BY g.id DESC LIMIT 200')->fetchAll()]);
    }
    fallo('Orden desconocida');
} catch (PDOException $e) {
    error_log('CRM: ' . $e->getMessage());
    fallo(str_contains($e->getMessage(), 'UNIQUE') ? 'Ese dato ya existe (correo o referencia repetidos).' : 'No se ha podido guardar. Inténtalo otra vez.', 500);
}

function clave_valida(string $c): bool { return mb_strlen($c) >= 10 && preg_match('/\pL/u', $c) && preg_match('/\d/', $c); }

function listas(): array {
    $us = crm_bd()->query('SELECT id,nombre FROM usuarios WHERE activo=1 ORDER BY nombre')->fetchAll(PDO::FETCH_KEY_PAIR);
    return ['etapas' => CRM_ETAPAS, 'tipos' => CRM_TIPOS, 'origenes' => CRM_ORIGENES, 'estados_inm' => CRM_ESTADOS_INM, 'tipos_inm' => CRM_TIPOS_INM, 'actividades' => CRM_ACTIVIDADES, 'usuarios' => $us, 'roles' => CRM_ROLES];
}

function fila(string $t, int $id): ?array { if (!in_array($t, ['contactos', 'inmuebles'], true)) return null; $s = crm_bd()->prepare("SELECT * FROM $t WHERE id=?"); $s->execute([$id]); return $s->fetch() ?: null; }

function escribir(string $t, int $id, array $v): int {
    $p = crm_bd(); $v['actualizado'] = crm_ahora();
    if ($id && fila($t, $id)) {
        $p->prepare("UPDATE $t SET " . implode(',', array_map(fn($k) => "$k=?", array_keys($v))) . ' WHERE id=?')->execute(array_merge(array_values($v), [$id]));
        return $id;
    }
    $v['creado'] = crm_ahora();
    $p->prepare("INSERT INTO $t (" . implode(',', array_keys($v)) . ') VALUES (' . implode(',', array_fill(0, count($v), '?')) . ')')->execute(array_values($v));
    return (int)$p->lastInsertId();
}

function filtros(array $in, array $campos): array {
    $w = []; $a = [];
    $q = trim((string)($in['q'] ?? ''));
    if ($q !== '') foreach (preg_split('/\s+/', mb_substr($q, 0, 100)) as $pal) {
        $tel = preg_replace('/\D/', '', $pal);
        $w[] = '(' . implode(' OR ', array_map(fn($c) => "$c LIKE ?", $campos)) . ($tel !== '' && strlen($tel) >= 3 && ($tc = array_values(array_filter($campos, fn($c) => str_ends_with($c, 'telefono')))[0] ?? '') !== '' ? " OR replace(replace($tc,' ',''),'+','') LIKE ?" : '') . ')';
        foreach ($campos as $c) $a[] = '%' . $pal . '%';
        if ($tel !== '' && strlen($tel) >= 3 && $tc !== '') $a[] = '%' . $tel . '%';
    }
    return [$w, $a];
}

// Lo que hay que hacer: próximas acciones de contactos y tareas con fecha, vencidas primero.
function procesos_de($cid): array { $s = crm_bd()->prepare('SELECT x.*, i.ref FROM procesos x LEFT JOIN inmuebles i ON i.id=x.inmueble_id WHERE x.contacto_id=?'); $s->execute([$cid]);
    return array_map(fn($x) => ['id' => $x['id'], 'fase' => PROC_FASES[$x['tipo']][$x['fase']] ?? $x['fase'], 'tipo' => $x['tipo'], 'ref' => $x['ref'], 'proximo' => $x['proximo'], 'que' => isset(PROC_PASOS[$x['paso']]) ? sprintf(PROC_PASOS[$x['paso']][2], 'cliente') : '', 'respuestas' => respuestas_de($x['paso']), 'nombres' => PROC_RESPUESTAS + GUIA_RESULTADOS], $s->fetchAll()); }
// Respuestas que se pueden apuntar en cualquier momento (el cliente puede contestar mientras esperamos).
function respuestas_de(string $paso): array {
    $r = PROC_PASOS[$paso][4] ?? ['esp20' => ['si', 'de_momento_no', 'vendido', 'no_escribir'], 'esp_info' => ['cita', 'no_visita', 'no_escribir'], 'esp_busca' => ['si_busca', 'cambia', 'cita', 'no_escribir']][$paso] ?? [];
    return array_values(array_diff($r, ['luego']));
}

function pendientes(string $hoy, int $lim, array $u): array {
    $p = crm_bd();
    $a = $p->query('SELECT \'contacto\' de, id contacto_id, NULL inmueble_id, NULL id, proxima_accion texto, proxima_fecha fecha, nombre, apellidos, telefono, etapa FROM contactos
        WHERE ' . ve_sql($u) . ' AND proxima_fecha IS NOT NULL AND etapa NOT IN (\'cerrado\',\'perdido\')')->fetchAll();
    $b = $p->query('SELECT \'tarea\' de, a.contacto_id, a.inmueble_id, a.id, a.tipo || \': \' || a.texto texto, a.fecha, c.nombre, c.apellidos, c.telefono, c.etapa, i.ref
        FROM actividades a LEFT JOIN contactos c ON c.id=a.contacto_id LEFT JOIN inmuebles i ON i.id=a.inmueble_id WHERE a.hecha=0 AND ' . ve_sql($u, 'COALESCE(c.responsable,i.responsable)'))->fetchAll();
    $c = [];
    foreach ($p->query('SELECT \'proceso\' de, x.contacto_id, x.inmueble_id, x.id, x.paso, x.proximo fecha, c.nombre, c.apellidos, c.telefono, c.etapa, i.ref FROM procesos x JOIN contactos c ON c.id=x.contacto_id LEFT JOIN inmuebles i ON i.id=x.inmueble_id
        WHERE x.proximo IS NOT NULL AND x.no_escribir=0 AND ' . ve_sql($u, 'COALESCE(c.responsable,i.responsable)'))->fetchAll() as $x) if (isset(PROC_PASOS[$x['paso']])) $c[] = $x + ['texto' => sprintf(PROC_PASOS[$x['paso']][2], $x['nombre'] ?: 'cliente')];
    $l = array_merge($a, $b, $c);
    usort($l, fn($x, $y) => strcmp((string)$x['fecha'], (string)$y['fecha']));
    foreach ($l as &$x) $x['vencida'] = substr((string)$x['fecha'], 0, 10) < $hoy;
    return array_slice($l, 0, $lim);
}

function exportar(): void {
    if (!crm_es_https()) { http_response_code(403); exit; }
    $u = crm_usuario(); if (!$u || !puede($u, 'exportar')) { http_response_code(403); exit('Tu nivel no permite descargar los datos'); }
    $t = $_GET['exportar'] === 'inmuebles' ? 'inmuebles' : 'contactos';
    crm_anotar((int)$u['id'], 'exportación', $t);
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="crm-' . $t . '-' . date('Y-m-d') . '.csv"');
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
    $rows = crm_bd()->query("SELECT * FROM $t ORDER BY id")->fetchAll();
    if ($rows) { fputcsv($o, array_keys($rows[0]), ';'); foreach ($rows as $row) fputcsv($o, array_map(fn($x) => is_string($x) && preg_match('/^[=+\-@]/', $x) ? "'" . $x : $x, $row), ';'); }
    exit;
}
