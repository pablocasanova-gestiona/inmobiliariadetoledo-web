<?php
// CRM · Los cuatro niveles (Dirección, Coordinación, Jefe de Ventas y Comercial) y lo que puede ver y hacer cada uno.
// Dirección lo puede todo siempre. Los otros tres se ajustan en la pestaña «Equipo» (tabla permisos).
declare(strict_types=1);
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) { http_response_code(403); exit; }

const CRM_ROLES = ['direccion' => 'Dirección', 'coordinacion' => 'Coordinación', 'jefe_ventas' => 'Jefe de Ventas', 'comercial' => 'Comercial'];
// permiso => [grupo, qué permite, Coordinación, Jefe de Ventas, Comercial] (valores de partida)
const CRM_PERMISOS = [
    'ver_todo' => ['Ver', 'Ver lo de todo el equipo (si no, solo lo suyo y lo que aún no tiene responsable)', 1, 1, 0],
    'resumen' => ['Ver', 'Ver el resumen de la oficina y los porcentajes', 1, 1, 0],
    'facturacion' => ['Ver', 'Ver Facturación', 1, 0, 0],
    'marketing' => ['Marketing', 'Ver Marketing y preparar campañas', 1, 1, 0],
    'marketing_gasto' => ['Marketing', 'Crear, activar y pausar campañas en Meta (gasta dinero)', 0, 0, 0],
    'registro' => ['Ver', 'Ver el registro de accesos', 1, 0, 0],
    'contactos_editar' => ['Contactos', 'Crear y editar contactos', 1, 1, 1],
    'contactos_borrar' => ['Contactos', 'Borrar contactos', 0, 0, 0],
    'asignar' => ['Contactos', 'Cambiar el responsable de un contacto o inmueble', 1, 1, 0],
    'exportar' => ['Contactos', 'Descargar los datos (Excel)', 0, 0, 0],
    'inmuebles_editar' => ['Inmuebles', 'Crear y editar inmuebles, fotos y documentos', 1, 1, 1],
    'inmuebles_borrar' => ['Inmuebles', 'Borrar inmuebles, contratos y valoraciones', 0, 0, 0],
    'publicar' => ['Inmuebles', 'Publicar y retirar anuncios', 1, 1, 0],
    'portales' => ['Inmuebles', 'Dar de alta otros portales', 1, 0, 0],
    'valorar' => ['Valoraciones', 'Hacer valoraciones y añadir testigos', 1, 1, 1],
    'emitir' => ['Valoraciones', 'Dar por revisado y emitir el informe', 1, 1, 1],
    'mercado' => ['Valoraciones', 'Cambiar los datos de Mercado', 1, 1, 0],
    'usuarios' => ['Equipo', 'Dar de alta y de baja a personas de un nivel inferior', 1, 0, 0],
    'ajustes' => ['Equipo', 'Cambiar el horario de visitas y aprobar el dossier', 1, 0, 0],
];
// Orden de la API => permiso que necesita. Lo que no está aquí solo pide haber entrado.
const CRM_ACCIONES = [
    'guardar_contacto' => 'contactos_editar', 'borrar_contacto' => 'contactos_borrar', 'guardar_inmueble' => 'inmuebles_editar', 'borrar_inmueble' => 'inmuebles_borrar',
    'nueva_valoracion' => 'valorar', 'catastro_valoracion' => 'valorar', 'valor_catastral' => 'valorar', 'subir_foto' => 'valorar', 'borrar_foto' => 'valorar', 'portada_foto' => 'valorar',
    'guardar_valoracion' => 'valorar', 'testigo' => 'valorar', 'marcar_testigo' => 'valorar', 'quitar_testigo' => 'valorar', 'anadir_testigos' => 'valorar', 'pegar_testigos' => 'valorar', 'guardar_ajuste' => 'valorar',
    'revisar' => 'emitir', 'emitir_valoracion' => 'emitir', 'borrar_valoracion' => 'inmuebles_borrar',
    'pegar_serie' => 'mercado', 'guardar_notariado' => 'mercado', 'borrar_serie' => 'mercado', 'registro' => 'registro', 'alertas_leer' => 'ajustes',
    'guardar_usuario' => 'usuarios', 'publicar' => 'publicar', 'enlace_portal' => 'publicar', 'guardar_portal' => 'portales', 'autocompletar' => 'inmuebles_editar',
    'subir_foto_inm' => 'inmuebles_editar', 'borrar_foto_inm' => 'inmuebles_editar', 'portada_foto_inm' => 'inmuebles_editar', 'subir_documento' => 'inmuebles_editar', 'subir_trozo' => 'inmuebles_editar', 'letra_certificado' => 'inmuebles_editar', 'borrar_documento' => 'inmuebles_borrar',
    'mk_inicio' => 'marketing', 'mk_guardar' => 'marketing', 'mk_borrar' => 'marketing', 'mk_resultados' => 'marketing', 'mk_enviar' => 'marketing_gasto', 'mk_activar' => 'marketing_gasto', 'mk_pausar' => 'marketing_gasto', 'mk_cambiar' => 'marketing_gasto',
    'mk_app' => 'marketing_gasto', 'mk_ida' => 'marketing_gasto', 'mk_llave' => 'marketing_gasto', 'mk_conectar' => 'marketing_gasto', 'mk_desconectar' => 'marketing_gasto', 'mk_guardar_tope' => 'marketing_gasto',
    'guardar_agenda' => 'ajustes', 'aprobar_dossier' => 'ajustes', 'embudo' => 'resumen',
];

function perm_tablas(PDO $p): void {
    $p->exec('CREATE TABLE IF NOT EXISTS permisos (rol TEXT NOT NULL, permiso TEXT NOT NULL, valor INTEGER NOT NULL, PRIMARY KEY (rol, permiso))');
    $p->exec('CREATE TABLE IF NOT EXISTS accesos (hash TEXT PRIMARY KEY, tipo TEXT NOT NULL, usuario INTEGER NOT NULL, caduca INTEGER NOT NULL)'); // «mantener conectado» y «recuperar contraseña»
    $p->exec("UPDATE usuarios SET rol='comercial' WHERE rol='agente'");
}
function perm_matriz(): array {
    $m = []; $i = ['coordinacion' => 2, 'jefe_ventas' => 3, 'comercial' => 4];
    foreach (CRM_ROLES as $r => $_) foreach (CRM_PERMISOS as $k => $d) $m[$r][$k] = $r === 'direccion' ? 1 : $d[$i[$r]];
    foreach (crm_bd()->query('SELECT * FROM permisos')->fetchAll() as $x) if (isset($i[$x['rol']], CRM_PERMISOS[$x['permiso']])) $m[$x['rol']][$x['permiso']] = (int)$x['valor'];
    return $m;
}
function puede(array $u, string $permiso): bool {
    static $m = null; if (($u['rol'] ?? '') === 'direccion') return true;
    $m ??= perm_matriz(); return !empty($m[$u['rol'] ?? ''][$permiso]);
}
function nivel(string $rol): int { $n = array_search($rol, array_keys(CRM_ROLES), true); return $n === false ? 99 : $n; }
function ve_fila(array $u, ?array $f): bool { return $f !== null && (puede($u, 'ver_todo') || ($f['responsable'] ?? null) === null || (int)$f['responsable'] === (int)$u['id']); }
// Trozo de SQL que limita una lista a lo que la persona puede ver.
function ve_sql(array $u, string $col = 'responsable'): string { return puede($u, 'ver_todo') ? '1=1' : "($col IS NULL OR $col=" . (int)$u['id'] . ')'; }

// Antes de cada orden: ¿tiene permiso?, ¿y ese contacto, inmueble o valoración es de los que puede ver?
function perm_guardia(array $u, string $acc, array $in): ?string {
    if (isset(CRM_ACCIONES[$acc]) && !puede($u, CRM_ACCIONES[$acc])) return 'Tu nivel (' . (CRM_ROLES[$u['rol']] ?? $u['rol']) . ') no permite hacer esto. Pídeselo a Dirección.';
    if (puede($u, 'ver_todo')) return null;
    $p = crm_bd(); $no = 'Esta ficha la lleva otra persona del equipo.';
    $mira = function (string $sql, $id) use ($p, $u): bool { if (!(int)$id) return true; $s = $p->prepare($sql); $s->execute([(int)$id]); $f = $s->fetch(); return !$f || ve_fila($u, $f); };
    $C = 'SELECT responsable FROM contactos WHERE id=?'; $I = 'SELECT responsable FROM inmuebles WHERE id=?';
    $V = 'SELECT i.responsable FROM valoraciones v JOIN inmuebles i ON i.id=v.inmueble_id WHERE v.id=?';
    $P = 'SELECT COALESCE(c.responsable, i.responsable) responsable FROM procesos x LEFT JOIN contactos c ON c.id=x.contacto_id LEFT JOIN inmuebles i ON i.id=x.inmueble_id WHERE x.id=?';
    $A = 'SELECT COALESCE(c.responsable, i.responsable) responsable FROM actividades a LEFT JOIN contactos c ON c.id=a.contacto_id LEFT JOIN inmuebles i ON i.id=a.inmueble_id WHERE a.id=?';
    $id = $in['id'] ?? 0;
    $ok = match (true) {
        in_array($acc, ['contacto', 'guardar_contacto', 'borrar_contacto', 'hecho_contacto'], true) => $mira($C, $id),
        in_array($acc, ['inmueble', 'guardar_inmueble', 'borrar_inmueble'], true) => $mira($I, $id),
        in_array($acc, ['valoracion', 'catastro_valoracion', 'valor_catastral', 'subir_foto', 'borrar_foto', 'portada_foto', 'guardar_valoracion', 'justificar', 'guardar_ajuste', 'revisar', 'emitir_valoracion', 'borrar_valoracion'], true) => $mira($V, $id),
        $acc === 'hecha' => $mira($A, $id),
        in_array($acc, ['proceso_respuesta', 'cambiar_fase'], true) => $mira($P, $id),
        $acc === 'guia_resultado' => perm_guia($mira, (string)($in['clave'] ?? ''), $C, $V, $P, $A),
        default => true,
    };
    if ($ok && isset($in['valoracion_id'])) $ok = $mira($V, $in['valoracion_id']);
    if ($ok && isset($in['inmueble_id'])) $ok = $mira($I, $in['inmueble_id']);
    if ($ok && isset($in['contacto_id'])) $ok = $mira($C, $in['contacto_id']);
    return $ok ? null : $no;
}
function perm_guia(callable $mira, string $clave, string $C, string $V, string $P, string $A): bool {
    [$t, $id] = array_pad(explode(':', $clave, 3), 2, '0');
    return match ($t) { 'nuevo', 'seg', 'cruce' => $mira($C, $id), 'tarea' => $mira($A, $id), 'proc' => $mira($P, $id), 'valsin' => $mira($V, $id), default => true };
}

// ---------- mantener conectado y recuperar contraseña (en la base solo se guarda la huella) ----------
function acceso_crear(int $uid, string $tipo, int $segundos): string {
    $t = bin2hex(random_bytes(32)); $p = crm_bd();
    $p->prepare('DELETE FROM accesos WHERE caduca < ?')->execute([time()]);
    $p->prepare('INSERT INTO accesos VALUES (?,?,?,?)')->execute([hash('sha256', $t), $tipo, $uid, time() + $segundos]); return $t;
}
function acceso_usuario(string $t, string $tipo): ?int {
    if (!preg_match('/^[a-f0-9]{64}$/', $t)) return null;
    $s = crm_bd()->prepare('SELECT a.usuario FROM accesos a JOIN usuarios u ON u.id=a.usuario AND u.activo=1 WHERE a.hash=? AND a.tipo=? AND a.caduca>=?'); $s->execute([hash('sha256', $t), $tipo, time()]);
    $r = $s->fetchColumn(); return $r === false ? null : (int)$r;
}
function acceso_borrar(int $uid, ?string $tipo = null): void { crm_bd()->prepare('DELETE FROM accesos WHERE usuario=?' . ($tipo ? ' AND tipo=?' : ''))->execute($tipo ? [$uid, $tipo] : [$uid]); }
function recuerdo_cookie(string $v, int $caduca): void {
    setcookie('crm_rec', $v, ['expires' => $caduca, 'path' => '/crm/', 'secure' => getenv('CRM_PRUEBAS') !== '1', 'httponly' => true, 'samesite' => 'Strict']);
}
