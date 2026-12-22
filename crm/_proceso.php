<?php
// CRM · El proceso, de principio a fin. El comercial no piensa: el sistema sabe en qué fase está cada persona,
// prepara el mensaje, lo pone en «Tu día» cuando toca y, según lo que conteste, la cambia de fase.
//
// VENDEDOR   entrada → (48 h) propuesta de visita → sí: gestión de venta · de momento no: dossier y seguimiento → 7 días → 20 días → baja (una vez al mes) · exclusiva: en venta → vendido
// COMPRADOR  información → visita → (3 días) llamada → segunda visita → cierre → venta · si no visita: seguimiento, a los 3 días se le pregunta; si no contesta, 15 días de respiro
//
// WhatsApp automático SIN conectar (decisión de Pablo, 22/12/2026: dejarlo preparado). Mientras, el mensaje sale escrito y lo envía una persona con un toque.
// Sin consentimiento comercial (contactos.consentimiento=0) solo se manda lo que la persona ha pedido (su valoración, la ficha del piso); lo demás se convierte en llamada.
declare(strict_types=1);
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) { http_response_code(403); exit; }

const PROC_FASES = [
    'vendedor' => ['entrada' => 'Entrada', 'seguimiento' => 'Seguimiento', 'gestion_venta' => 'Gestión de venta', 'en_venta' => 'En venta', 'vendido' => 'Vendido', 'baja' => 'Baja'],
    'comprador' => ['informacion' => 'Información', 'visita' => 'Visita', 'seguimiento' => 'Seguimiento', 'segunda_visita' => 'Segunda visita', 'cierre' => 'Cierre', 'venta' => 'Venta', 'comprado' => 'Ha comprado', 'baja' => 'Baja'],
];
// paso => [prioridad, icono, título (%s = nombre), por qué, respuestas posibles, ¿es un mensaje?, ¿lo ha pedido el cliente?]
const PROC_PASOS = [
    'valoracion' => [2, '📨', 'Envía a %s su valoración', 'La ha pedido él. Cuanto antes le llegue, más opciones de visita.', ['enviado', 'vendido', 'no_escribir', 'luego'], 1, 1],
    'visita48' => [3, '🏠', 'Propón la visita a %s', 'Han pasado 48 horas desde que recibió la valoración.', ['enviado', 'si', 'de_momento_no', 'vendido', 'no_escribir', 'luego'], 1, 0],
    'esp48' => [3.5, '📞', 'Llama a %s: no ha contestado', 'Le propusimos la visita hace 3 días y no ha dicho nada. Si no lo coge, sigue el proceso solo con el dossier.', ['si', 'de_momento_no', 'no_contesta', 'vendido', 'no_escribir', 'luego'], 0, 0],
    'dossier' => [4, '📘', 'Envía el dossier a %s', 'Ha dicho que de momento no. Le dejamos lo que hacemos y cómo lo hacemos, sin molestar.', ['enviado', 'si', 'vendido', 'no_escribir', 'luego'], 1, 0],
    'seg7' => [4.2, '🔁', 'Vuelve a escribir a %s', 'Hace 7 días que tiene el dossier.', ['enviado', 'si', 'de_momento_no', 'vendido', 'no_escribir', 'luego'], 1, 0],
    'seg20' => [4.4, '📊', 'Manda a %s su valoración actualizada', 'Han pasado 20 días. El sistema la ha vuelto a calcular con los datos de hoy.', ['enviado', 'si', 'de_momento_no', 'vendido', 'no_escribir', 'luego'], 1, 0],
    'mes' => [6.5, '📅', 'Pregunta a %s si ya vendió', 'Está en Baja: una vez al mes se le pregunta, y nada más.', ['enviado', 'vendido', 'no_vendido', 'si', 'no_escribir', 'luego'], 1, 0],
    'ayudar' => [2.5, '💪', 'PODEMOS AYUDARTE: escribe a %s', 'Ha contestado que aún no ha vendido. Es el momento.', ['enviado', 'si', 'vendido', 'no_escribir', 'luego'], 1, 0],
    'agenda' => [1.2, '📆', 'Manda a %s tu agenda', 'Ha dicho que SÍ quiere la visita. Que elija día y hora.', ['enviado', 'cita', 'de_momento_no', 'no_escribir', 'luego'], 1, 1],
    'esp_cita' => [1.4, '📞', 'Llama a %s para cerrar el día', 'Dijo que sí, tiene tu agenda y aún no ha elegido hora.', ['cita', 'de_momento_no', 'no_contesta', 'no_escribir', 'luego'], 0, 0],
    'cita' => [1, '🏠', 'Visita a %s', 'Lleva la valoración. Mira antigüedad, estado y calidades: después la actualizas.', ['visita_hecha', 'cita', 'cancelada', 'luego'], 0, 1],
    'exclusiva' => [1.3, '✍️', 'Actualiza la valoración y propón la exclusiva a %s', 'Ya has visto la casa. Cuando firme, sube el contrato en la ficha del inmueble: pasa sola a EN VENTA.', ['de_momento_no', 'no_escribir', 'luego'], 0, 1],
    'recomienda' => [5, '🤝', 'Pide a %s una recomendación', 'La venta ha salido bien. Los referidos son la captación más barata.', ['hecho', 'luego'], 0, 1],
    'ficha' => [1.8, '📄', 'Manda a %s la ficha del piso', 'Ha pedido información. Va con fotos, características y la agenda para visitarlo.', ['enviado', 'cita', 'no_visita', 'no_escribir', 'luego'], 1, 1],
    'sin_ficha' => [2.1, '📞', 'Llama a %s: ¿qué casa busca?', 'Ha escrito sin pedir ningún piso concreto. Apunta en su ficha zona, habitaciones y precio.', ['si_busca', 'no_contesta', 'no_escribir', 'luego'], 0, 1],
    'busca' => [4.5, '💬', 'Pregunta a %s si sigue buscando', 'No llegó a visitar o toca repasar lo que busca.', ['enviado', 'si_busca', 'cambia', 'cita', 'no_escribir', 'luego'], 1, 0],
    'preguntas' => [2.6, '📝', 'Pregunta a %s qué busca ahora', 'Ha dicho que ya no busca lo mismo. Actualiza su ficha con lo que conteste.', ['enviado', 'si_busca', 'cita', 'no_escribir', 'luego'], 1, 0],
    'llamar3' => [1.6, '📞', 'Llama a %s: ¿qué le pareció la visita?', 'Hace 3 días que vio la casa.', ['segunda', 'senal', 'no_visita', 'no_contesta', 'no_escribir', 'luego'], 0, 1],
    'agenda2' => [1.2, '📆', 'Manda a %s la agenda para la segunda visita', 'Quiere volver a verla: es la mejor señal de compra.', ['enviado', 'cita', 'no_visita', 'no_escribir', 'luego'], 1, 1],
    'senal' => [0.6, '💶', 'Cierra la señal de %s', 'Ha dejado una señal. Que la acepte el propietario y se firme el documento.', ['senal_aceptada', 'no_visita', 'luego'], 0, 1],
    'firma' => [0.8, '🖋️', 'Lleva a %s hasta el notario', 'Señal aceptada: arras, hipoteca, papeles y fecha de notaría.', ['sigue', 'escriturado', 'no_visita', 'luego'], 0, 1],
];
const PROC_RESPUESTAS = ['enviado' => 'Mensaje enviado', 'si' => 'SÍ quiere la visita', 'de_momento_no' => 'De momento no', 'vendido' => 'Ya ha vendido', 'no_vendido' => 'Aún no ha vendido', 'no_escribir' => 'No quiere más mensajes',
    'visita_hecha' => 'Visita hecha', 'cancelada' => 'Se ha cancelado', 'si_busca' => 'Sí, busca eso', 'cambia' => 'Ahora busca otra cosa', 'no_visita' => 'No le interesa ese piso', 'segunda' => 'Quiere una segunda visita', 'senal' => 'Deja señal',
    'senal_aceptada' => 'Señal aceptada y firmada', 'sigue' => 'En marcha: recuérdamelo en 7 días', 'escriturado' => 'Firmado en el notario'];

function proc_tablas(PDO $p): void {
    $p->exec('CREATE TABLE IF NOT EXISTS procesos (id INTEGER PRIMARY KEY, tipo TEXT NOT NULL, contacto_id INTEGER NOT NULL REFERENCES contactos(id) ON DELETE CASCADE,
        inmueble_id INTEGER REFERENCES inmuebles(id) ON DELETE SET NULL, fase TEXT NOT NULL, paso TEXT NOT NULL DEFAULT \'\', proximo TEXT, token TEXT UNIQUE NOT NULL, creado TEXT NOT NULL, movido TEXT NOT NULL,
        no_escribir INTEGER NOT NULL DEFAULT 0, datos TEXT NOT NULL DEFAULT \'{}\')');
    $p->exec('CREATE TABLE IF NOT EXISTS proceso_fases (proceso_id INTEGER NOT NULL REFERENCES procesos(id) ON DELETE CASCADE, fase TEXT NOT NULL, momento TEXT NOT NULL)');
    $p->exec('CREATE TABLE IF NOT EXISTS citas (id INTEGER PRIMARY KEY, proceso_id INTEGER REFERENCES procesos(id) ON DELETE CASCADE, contacto_id INTEGER, inmueble_id INTEGER, responsable INTEGER, inicio TEXT NOT NULL,
        minutos INTEGER NOT NULL DEFAULT 60, estado TEXT NOT NULL DEFAULT \'activa\', creado TEXT NOT NULL)');
    $p->exec('CREATE INDEX IF NOT EXISTS i_proc_cont ON procesos(contacto_id); CREATE INDEX IF NOT EXISTS i_citas ON citas(inicio)');
}
function ajuste(string $k, ?string $v = null): ?string {
    $p = crm_bd(); if ($v !== null) { $p->prepare('INSERT INTO ajustes VALUES (?,?) ON CONFLICT(clave) DO UPDATE SET valor=excluded.valor')->execute([$k, $v]); return $v; }
    $s = $p->prepare('SELECT valor FROM ajustes WHERE clave=?'); $s->execute([$k]); $r = $s->fetchColumn(); return $r === false ? null : (string)$r;
}
function proc_web(): string { $E = json_decode((string)@file_get_contents(__DIR__ . '/_empresa.json'), true) ?: []; return rtrim((string)($E['DOMINIO'] ?? 'https://www.inmobiliariadetoledo.com'), '/'); }
function proc(int $id): ?array { $s = crm_bd()->prepare('SELECT * FROM procesos WHERE id=?'); $s->execute([$id]); return $s->fetch() ?: null; }
function proc_en(string $cuando): string { return date('Y-m-d\TH:i', strtotime($cuando)); }

function proc_mover(int $id, string $fase, string $paso, ?string $proximo): void {
    $p = crm_bd(); $x = proc($id); if (!$x) return;
    $p->prepare('UPDATE procesos SET fase=?, paso=?, proximo=?, movido=? WHERE id=?')->execute([$fase, $paso, $proximo, crm_ahora(), $id]);
    if ($x['fase'] !== $fase) $p->prepare('INSERT INTO proceso_fases VALUES (?,?,?)')->execute([$id, $fase, crm_ahora()]);
}
function proc_crear(string $tipo, int $cid, ?int $iid, string $fase, string $paso, array $datos = []): int {
    $p = crm_bd();
    $p->prepare('INSERT INTO procesos (tipo,contacto_id,inmueble_id,fase,paso,proximo,token,creado,movido,datos) VALUES (?,?,?,?,?,?,?,?,?,?)')
      ->execute([$tipo, $cid, $iid, $fase, $paso, proc_en('now'), bin2hex(random_bytes(16)), crm_ahora(), crm_ahora(), json_encode($datos, JSON_UNESCAPED_UNICODE)]);
    $id = (int)$p->lastInsertId(); $p->prepare('INSERT INTO proceso_fases VALUES (?,?,?)')->execute([$id, $fase, crm_ahora()]);
    $p->prepare('UPDATE contactos SET proxima_accion=\'\', proxima_fecha=NULL WHERE id=? AND etapa=\'nuevo\'')->execute([$cid]); // desde ahora manda el proceso
    return $id;
}
function proc_anotar(array $x, ?int $uid, string $texto, string $tipo = 'nota'): void {
    crm_bd()->prepare('INSERT INTO actividades (creado,usuario,contacto_id,inmueble_id,tipo,texto,hecha) VALUES (?,?,?,?,?,?,1)')->execute([crm_ahora(), $uid, $x['contacto_id'], $x['inmueble_id'], $tipo, $texto]);
}

// Se ejecuta al abrir el CRM: mete en el proceso a quien acaba de entrar y mueve lo que avanza solo.
function proc_avanzar(): void {
    $p = crm_bd(); $ahora = proc_en('now');
    // Propietarios con vivienda en captación que aún no están en el proceso
    foreach ($p->query('SELECT i.id iid, c.id cid FROM inmuebles i JOIN contactos c ON c.id=i.propietario_id WHERE i.estado=\'captacion\' AND c.etapa NOT IN (\'cerrado\',\'perdido\') AND c.telefono<>\'\'
        AND NOT EXISTS (SELECT 1 FROM procesos x WHERE x.tipo=\'vendedor\' AND x.inmueble_id=i.id)')->fetchAll() as $r) proc_crear('vendedor', (int)$r['cid'], (int)$r['iid'], 'entrada', 'valoracion');
    // Compradores e inquilinos: uno por persona
    foreach ($p->query('SELECT id FROM contactos c WHERE tipo IN (\'comprador\',\'inquilino\') AND etapa NOT IN (\'cerrado\',\'perdido\') AND telefono<>\'\'
        AND NOT EXISTS (SELECT 1 FROM procesos x WHERE x.tipo=\'comprador\' AND x.contacto_id=c.id)')->fetchAll(PDO::FETCH_COLUMN) as $cid) proc_crear('comprador', (int)$cid, null, 'informacion', 'sin_ficha');
    // Lo que avanza sin que nadie haga nada
    $s = $p->prepare('SELECT * FROM procesos WHERE proximo<=? AND paso IN (\'esp20\',\'esp_info\',\'esp_busca\')'); $s->execute([$ahora]);
    foreach ($s->fetchAll() as $x) {
        if ($x['paso'] === 'esp20') { proc_mover((int)$x['id'], 'baja', 'mes', proc_en('+30 days')); proc_anotar($x, null, 'Sin respuesta a la valoración actualizada: pasa a BAJA. Se le preguntará una vez al mes.'); }
        if ($x['paso'] === 'esp_info') proc_mover((int)$x['id'], 'seguimiento', 'busca', $ahora);
        if ($x['paso'] === 'esp_busca') { proc_mover((int)$x['id'], 'seguimiento', 'busca', proc_en('+15 days')); proc_anotar($x, null, 'No contesta: lo dejamos respirar 15 días.'); }
    }
}

// Valoración de hoy de una vivienda. Nunca se sube un porcentaje fijo: se vuelve a calcular con los testigos y los precios que haya.
function proc_valoracion(array $x, bool $recalcular = false): ?array {
    $d = json_decode($x['datos'], true) ?: []; if (!$recalcular && !empty($d['valor'])) return $d;
    $s = crm_bd()->prepare('SELECT * FROM inmuebles WHERE id=?'); $s->execute([(int)$x['inmueble_id']]); $i = $s->fetch(); if (!$i) return null;
    $v = val_online($i); if (!$v) return empty($d['valor']) ? null : $d;
    if (!empty($d['valor'])) $v['anterior'] = $d['valor'];
    crm_bd()->prepare('UPDATE procesos SET datos=? WHERE id=?')->execute([json_encode($v + ['fecha' => date('Y-m-d')], JSON_UNESCAPED_UNICODE), $x['id']]);
    crm_bd()->prepare('UPDATE inmuebles SET valor_estimado=? WHERE id=?')->execute([$v['valor'], $i['id']]);
    return $v + ['fecha' => date('Y-m-d')];
}

function proc_texto(array $x, array $c, ?array $i, array $u): string {
    $h = (int)date('G'); $sal = $h < 14 ? 'buenos días' : ($h < 21 ? 'buenas tardes' : 'buenas noches');
    $n = explode(' ', trim((string)$c['nombre']))[0] ?: ''; $hola = 'Hola' . ($n ? ' ' . $n : '') . ', ' . $sal; $yo = explode(' ', (string)$u['nombre'])[0];
    $w = proc_web(); $agenda = "$w/agenda/{$x['token']}/"; $val = "$w/valoracion/{$x['token']}/"; $dos = "$w/dossier/";
    $s = crm_bd()->prepare('SELECT token FROM valoraciones WHERE inmueble_id=? AND emitida IS NOT NULL ORDER BY id DESC LIMIT 1'); $s->execute([(int)$x['inmueble_id']]); $tok = $s->fetchColumn();
    if ($tok) $val = "$w/informe/$tok/"; // si ya hay informe completo revisado, ese es el que se manda
    $lugar = $i ? ($i['zona'] ?: $i['direccion']) : '';
    $demanda = $i ? count(crm_cruce_inmueble(['estado' => 'en_venta', 'precio' => $i['precio'] ?: $i['valor_estimado']] + $i)) : 0;
    $busca = trim(($c['hab_min'] ? $c['hab_min'] . ' habitaciones o más' : '') . ($c['zonas'] ? ($c['hab_min'] ? ', ' : '') . 'en ' . $c['zonas'] : '') . ($c['presupuesto'] ? ', hasta ' . number_format((float)$c['presupuesto'], 0, ',', '.') . ' €' : ''), ', ');
    switch ($x['paso']) {
        case 'valoracion': return "$hola. Soy $yo, de Inmobiliaria de Toledo. Aquí tienes la valoración de tu vivienda" . ($lugar ? " en $lugar" : '') . ", con el precio medio de mercado" . (!empty((proc_valoracion($x) ?: [])['n']) ? ' y las viviendas parecidas de la zona que lo avalan' : '') . ":\n$val\nCualquier duda, me escribes por aquí.";
        case 'visita48': return "$hola. Hace unos días te mandamos la valoración de tu inmueble que, como sabes, hicimos sin visitarlo.\n\nNos encantaría ayudarte a sacar el mejor precio posible. Para eso es imprescindible ver la vivienda y comprobar antigüedad, estado y calidades, y con eso actualizar la valoración.\n\n¿Quieres que te mande el enlace de mi agenda para que elijas el día y la hora que mejor te vengan?";
        case 'dossier': return "$hola. No queremos molestarte. Simplemente te dejamos un dossier con lo que hacemos y cómo lo hacemos, con nuestros 20 compromisos por escrito:\n$dos\nQuedamos a tu disposición.";
        case 'seg7': return "$hola. El pasado día te mandamos nuestro dossier de servicios y solo queríamos decirte que seguimos a tu disposición para lo que necesites." . ($demanda ? "\n\nTenemos " . ($demanda === 1 ? 'un cliente que busca' : "$demanda clientes que buscan") . ' una vivienda similar a la tuya y creemos que podemos ayudarte.' : '') . "\n\n¿Quieres que actualicemos la valoración? Esta es nuestra agenda, para que elijas la fecha que mejor te venga:\n$agenda";
        case 'seg20': $v = proc_valoracion($x, true); $dif = $v && !empty($v['anterior']) ? $v['valor'] - $v['anterior'] : 0;
            return "$hola. Hemos vuelto a calcular la valoración de tu vivienda con los datos de mercado de hoy" . ($v ? ': ' . number_format((float)$v['valor'], 0, ',', '.') . ' €' . ($dif ? ' (' . ($dif > 0 ? 'sube ' : 'baja ') . number_format(abs($dif), 0, ',', '.') . ' €)' : ' (se mantiene)') : '') . ".\n$val\n\nNos encantaría afinarla con una visita, para que puedas hacer la mejor venta posible. Elige el día aquí:\n$agenda";
        case 'mes': return "Estimado/a cliente, ¿vendiste ya tu inmueble?\n\nEn Inmobiliaria de Toledo seguimos a tu disposición. Te dejamos de nuevo nuestro dossier para recordarte cómo trabajamos:\n$dos\n\nSi prefieres que no te escribamos más, dínoslo y lo respetamos.";
        case 'ayudar': return "¡PODEMOS AYUDARTE! Cerremos una visita. Elige el día y la hora que mejor te vengan:\n$agenda";
        case 'agenda': return "¡Perfecto! Esta es mi agenda. Elige el día y la hora que mejor se adapten a tus necesidades:\n$agenda";
        case 'agenda2': return "¡Genial! Para volver a verla con calma, elige el día y la hora que mejor te vengan:\n$agenda";
        case 'ficha': return "$hola. Soy $yo, de Inmobiliaria de Toledo. Aquí tienes la ficha" . ($i ? ' de ' . $i['ref'] . ($lugar ? " en $lugar" : '') : '') . ", con las características y las fotos:\n" . ($i ? "$w/ficha/{$x['token']}/" : $w) . "\n\n¿Quieres una visita? Elige la que mejor se adapte a tus necesidades:\n$agenda";
        case 'busca': return "$hola. ¿Sigues buscando casa?" . ($busca ? " ¿Son estas las características que buscas: $busca?" : ' Cuéntame qué buscas y te aviso solo de lo que encaje.');
        case 'preguntas': return "¡Gracias! Para avisarte solo de lo que te encaja:\n• ¿Cuántos dormitorios necesitas?\n• ¿Qué zonas te van bien?\n• ¿Hasta qué precio?\n• ¿Necesitas garaje, ascensor o terraza?";
        case 'esp48': return "$hola. Soy $yo, de Inmobiliaria de Toledo. Te escribimos para ver tu vivienda y afinar la valoración. ¿Te viene mejor mañana por la mañana o por la tarde? Son unos 30 minutos.";
        case 'esp_cita': return "$hola. Soy $yo, de Inmobiliaria de Toledo. ¿Cerramos el día para ver la vivienda? ¿Te viene mejor por la mañana o por la tarde?";
        case 'exclusiva': return 'He visto la casa y ya tengo la valoración actualizada. Si nos la das en exclusiva, nos comprometemos por escrito a 20 puntos; si no cumplimos, puedes rescindir de inmediato.';
        case 'llamar3': return "$hola. Soy $yo, de Inmobiliaria de Toledo. ¿Qué te pareció la casa que vimos? ¿Qué es lo que más te gustó y lo que menos? ¿Te gustaría volver a verla?";
        case 'sin_ficha': return "$hola. Soy $yo, de Inmobiliaria de Toledo. Para avisarte solo de lo que te encaja: ¿en qué zonas buscas, cuántos dormitorios y hasta qué precio?";
        case 'recomienda': return "$hola. Ha sido un placer acompañarte. ¿Conoces a alguien que esté pensando en vender o comprar? Si me pasas su contacto, con su permiso, le atiendo yo personalmente.";
    }
    return '';
}

// Tarjetas de «Tu día» que salen del proceso.
function proc_tarjetas(array $u): array {
    $p = crm_bd(); $out = []; $fin = date('Y-m-d') . 'T23:59';
    $q = $p->prepare('SELECT x.*, c.nombre, c.apellidos, c.telefono, c.consentimiento, c.responsable cresp, i.responsable iresp FROM procesos x JOIN contactos c ON c.id=x.contacto_id LEFT JOIN inmuebles i ON i.id=x.inmueble_id
        WHERE x.proximo IS NOT NULL AND x.proximo<=? AND x.no_escribir=0 ORDER BY x.proximo'); $q->execute([$fin]);
    foreach ($q->fetchAll() as $x) {
        $d = PROC_PASOS[$x['paso']] ?? null; if (!$d || !ve_fila($u, ['responsable' => $x['cresp'] ?? $x['iresp']])) continue;
        if ($x['paso'] !== 'cita' && $x['proximo'] > proc_en('now')) continue; // las visitas de hoy se ven desde primera hora; lo demás, cuando toca
        $s = $p->prepare('SELECT * FROM contactos WHERE id=?'); $s->execute([$x['contacto_id']]); $c = $s->fetch();
        $s = $p->prepare('SELECT * FROM inmuebles WHERE id=?'); $s->execute([(int)$x['inmueble_id']]); $i = $s->fetch() ?: null;
        $permiso = (int)$c['consentimiento'] === 1; $msg = $d[5] === 1; $porque = $d[3]; $tit = sprintf($d[2], guia_nombre($c));
        if ($x['paso'] === 'cita') $tit .= ' · ' . date('H:i', strtotime($x['proximo'])) . ($x['proximo'] < date('Y-m-d') ? ' (' . date('d/m', strtotime($x['proximo'])) . ')' : '');
        if ($msg && !$permiso && !$d[6]) $porque .= ' No ha dado permiso para mensajes comerciales: LLÁMALE en vez de escribirle.';
        if ($x['paso'] === 'dossier' && ajuste('dossier_ok') !== '1') $porque .= ' ⚠️ El dossier está sin aprobar por Dirección: el enlace aún no se abre.';
        $out[] = ['clave' => 'proc:' . $x['id'], 'prio' => $d[0] + ($x['proximo'] < date('Y-m-d') ? -0.1 : 0), 'icono' => $d[1], 'titulo' => $tit, 'porque' => $porque . ($i ? ' · ' . ($i['ref'] ?? '') . ' ' . ($i['zona'] ?: $i['direccion']) : ''),
            'guion' => proc_texto($x, $c, $i, $u), 'contacto_id' => $c['id'], 'inmueble_id' => $x['inmueble_id'], 'telefono' => $c['telefono'], 'whatsapp' => $permiso || $d[6] === 1, 'mensaje' => $msg && ($permiso || $d[6] === 1),
            'fase' => PROC_FASES[$x['tipo']][$x['fase']] ?? $x['fase'], 'resultados' => $d[4], 'acciones' => [], 'enlace' => $x['paso'] === 'exclusiva' ? '#i/' . $x['inmueble_id'] : null];
    }
    return $out;
}

// Qué pasa con cada respuesta. Devuelve lo que se le dice al comercial.
function proc_respuesta(array $u, int $id, string $r, string $nota = '', ?string $fecha = null): string {
    $x = proc($id); if (!$x) throw new InvalidArgumentException('Ese proceso ya no existe.');
    $p = crm_bd(); $uid = (int)$u['id']; $paso = $x['paso']; $V = $x['tipo'] === 'vendedor';
    $nombres = PROC_RESPUESTAS + GUIA_RESULTADOS; if (!isset($nombres[$r])) throw new InvalidArgumentException('Respuesta no válida.');
    if ($r === 'cita') { if (!$fecha) throw new InvalidArgumentException('Pon el día y la hora de la visita.'); return proc_cita($id, $fecha, $uid); }
    proc_anotar($x, $uid, (PROC_PASOS[$paso][2] ?? '') !== '' ? sprintf(PROC_PASOS[$paso][2], 'cliente') . ' → ' . $nombres[$r] . ($nota ? ': ' . $nota : '') . '.' : $nombres[$r] . ($nota ? ': ' . $nota : '') . '.', $r === 'enviado' ? 'whatsapp' : 'nota');
    $p->prepare('UPDATE contactos SET etapa=CASE WHEN etapa=\'nuevo\' THEN \'contactado\' ELSE etapa END, responsable=COALESCE(responsable,?), actualizado=? WHERE id=?')->execute([$uid, crm_ahora(), $x['contacto_id']]);
    if ($x['inmueble_id'] && $V) $p->prepare('UPDATE inmuebles SET responsable=COALESCE(responsable,?) WHERE id=?')->execute([$uid, $x['inmueble_id']]);
    $m = fn(string $f, string $s, ?string $c) => proc_mover($id, $f, $s, $c);
    if ($r === 'no_escribir') {
        $p->prepare('UPDATE procesos SET no_escribir=1 WHERE contacto_id=?')->execute([$x['contacto_id']]); $p->prepare('UPDATE contactos SET consentimiento=0 WHERE id=?')->execute([$x['contacto_id']]);
        $m('baja', '', null); return 'Hecho. No se le vuelve a escribir.';
    }
    if ($V) switch ($r) {
        case 'enviado': switch ($paso) {
            case 'valoracion': $m('entrada', 'visita48', proc_en('+48 hours')); return 'Está en ENTRADA. En 48 horas te diré que le propongas la visita.';
            case 'visita48': $m($x['fase'], 'esp48', proc_en('+3 days')); return 'Enviado. Si en 3 días no contesta, te lo pongo para llamar.';
            case 'dossier': $m('seguimiento', 'seg7', proc_en('+7 days')); return 'Está en SEGUIMIENTO. Vuelve dentro de 7 días.';
            case 'seg7': $m('seguimiento', 'seg20', proc_en('+20 days')); return 'Enviado. En 20 días le mandamos la valoración actualizada.';
            case 'seg20': $m('seguimiento', 'esp20', proc_en('+7 days')); return 'Enviado. Si en 7 días no contesta, pasa solo a BAJA.';
            case 'mes': case 'ayudar': $m('baja', 'mes', proc_en('+30 days')); return 'Enviado. No se le escribe hasta dentro de un mes, salvo que conteste.';
            case 'agenda': $m('gestion_venta', 'esp_cita', proc_en('+2 days')); return 'Enviada. Si en 2 días no elige hora, te lo pongo para llamar.';
        } break;
        case 'si': $m('gestion_venta', 'agenda', proc_en('now')); return '¡Bien! Pasa a GESTIÓN DE VENTA. Mándale la agenda ahora.';
        case 'de_momento_no': case 'no_contesta':
            if (in_array($paso, ['seg20', 'esp20', 'mes', 'ayudar'], true)) { $m('baja', 'mes', proc_en('+30 days')); return 'Pasa a BAJA. Le preguntaremos una vez al mes.'; }
            if ($paso === 'esp_cita' && $r === 'no_contesta') { $m($x['fase'], 'esp_cita', proc_en('+1 day')); return 'Te lo vuelvo a poner mañana.'; }
            if ($paso === 'seg7') { $m('seguimiento', 'seg20', proc_en('+20 days')); return 'Sigue en SEGUIMIENTO. En 20 días le mandamos la valoración actualizada.'; }
            $m('seguimiento', 'dossier', proc_en('now')); return 'Pasa a SEGUIMIENTO. Mándale el dossier ahora.';
        case 'vendido': $m('vendido', '', null); if ($x['inmueble_id']) $p->prepare('UPDATE inmuebles SET estado=\'retirado\' WHERE id=? AND estado=\'captacion\'')->execute([$x['inmueble_id']]); return 'Pasa a VENDIDO. No se hace nada más.';
        case 'no_vendido': $m('baja', 'ayudar', proc_en('now')); return 'Mándale ahora la agenda: PODEMOS AYUDARTE.';
        case 'visita_hecha': $p->prepare('UPDATE citas SET estado=\'hecha\' WHERE proceso_id=? AND estado=\'activa\'')->execute([$id]); $m('gestion_venta', 'exclusiva', proc_en('now')); return 'Ahora actualiza la valoración y propón la exclusiva.';
        case 'cancelada': $p->prepare('UPDATE citas SET estado=\'cancelada\' WHERE proceso_id=? AND estado=\'activa\'')->execute([$id]); $m('gestion_venta', 'agenda', proc_en('now')); return 'Mándale otra vez la agenda.';
        case 'hecho': $m('vendido', '', null); return 'Hecho. Si te da un nombre, créalo con origen «Recomendación».';
    }
    else switch ($r) {
        case 'enviado': switch ($paso) {
            case 'ficha': $m('informacion', 'esp_info', proc_en('+3 days')); return 'Está en INFORMACIÓN. Si no pide visita, en 3 días le preguntamos si sigue buscando.';
            case 'busca': $m('seguimiento', 'esp_busca', proc_en('+3 days')); return 'Enviado. Si no contesta, lo dejamos respirar 15 días.';
            case 'preguntas': $m('seguimiento', 'sin_ficha', proc_en('+1 day')); return 'Enviado. Cuando conteste, actualiza su ficha.';
            case 'agenda2': $m($x['fase'], 'llamar3', proc_en('+3 days')); return 'Enviada. Si no elige hora, te lo pongo para llamar en 3 días.';
        } break;
        case 'no_visita': // no le interesa ese piso: nos quedamos con lo que le gustó
            if ($x['inmueble_id'] && ($i = proc_inm((int)$x['inmueble_id']))) {
                $p->prepare('UPDATE contactos SET tipo_inmueble=CASE WHEN tipo_inmueble=\'\' THEN ? ELSE tipo_inmueble END, zonas=CASE WHEN zonas=\'\' THEN ? ELSE zonas END, hab_min=COALESCE(hab_min,?), presupuesto=COALESCE(presupuesto,?) WHERE id=?')
                  ->execute([$i['tipo'], $i['zona'], $i['hab'], $i['precio'], $x['contacto_id']]);
                if (in_array($x['fase'], ['cierre', 'venta'], true)) $p->prepare('UPDATE inmuebles SET estado=? WHERE id=? AND estado=\'reservado\'')->execute([$i['operacion'] === 'alquiler' ? 'en_alquiler' : 'en_venta', $i['id']]);
            }
            $m('seguimiento', 'busca', proc_en('+3 days')); return 'Pasa a SEGUIMIENTO con las características de ese piso guardadas. En 3 días le preguntamos.';
        case 'si_busca': $m('seguimiento', 'busca', proc_en('+30 days')); return 'Se queda en SEGUIMIENTO. Si entra algo que le encaje, te aviso antes.';
        case 'cambia': $m('seguimiento', 'preguntas', proc_en('now')); return 'Pregúntale qué busca ahora.';
        case 'no_contesta': $m('seguimiento', 'busca', proc_en($paso === 'llamar3' ? '+1 day' : '+15 days')); return $paso === 'llamar3' ? 'Mañana le escribimos.' : 'Lo dejamos respirar 15 días.';
        case 'visita_hecha': $p->prepare('UPDATE citas SET estado=\'hecha\' WHERE proceso_id=? AND estado=\'activa\'')->execute([$id]); $m($x['fase'], 'llamar3', proc_en('+3 days')); return 'En 3 días te digo que le llames.';
        case 'cancelada': $p->prepare('UPDATE citas SET estado=\'cancelada\' WHERE proceso_id=? AND estado=\'activa\'')->execute([$id]); $m($x['fase'], $x['fase'] === 'segunda_visita' ? 'agenda2' : ($x['inmueble_id'] ? 'ficha' : 'busca'), proc_en('now')); return 'Mándale otra vez la agenda.';
        case 'segunda': $m('segunda_visita', 'agenda2', proc_en('now')); return 'Pasa a SEGUNDA VISITA. Mándale la agenda ahora.';
        case 'senal': $m('cierre', 'senal', proc_en('now')); if ($x['inmueble_id']) $p->prepare('UPDATE inmuebles SET estado=\'reservado\', actualizado=? WHERE id=?')->execute([crm_ahora(), $x['inmueble_id']]); return '¡Enhorabuena! Pasa a CIERRE y el inmueble queda reservado.';
        case 'senal_aceptada': $m('venta', 'firma', proc_en('+7 days')); return 'Pasa a VENTA. Cada 7 días te recuerdo lo que falta hasta el notario.';
        case 'sigue': $m('venta', 'firma', proc_en('+7 days')); return 'Te lo recuerdo en 7 días.';
        case 'escriturado': $m('comprado', '', null);
            if ($x['inmueble_id'] && ($i = proc_inm((int)$x['inmueble_id']))) { $p->prepare('UPDATE inmuebles SET estado=?, actualizado=? WHERE id=?')->execute([$i['operacion'] === 'alquiler' ? 'alquilado' : 'vendido', crm_ahora(), $i['id']]); proc_inmueble_estado((int)$i['id']); }
            return '¡VENDIDO! El inmueble y el propietario pasan solos a VENDIDO.';
    }
    throw new InvalidArgumentException('Esa respuesta no toca en este paso.');
}
function proc_inm(int $id): ?array { $s = crm_bd()->prepare('SELECT * FROM inmuebles WHERE id=?'); $s->execute([$id]); return $s->fetch() ?: null; }

// El proceso del propietario sigue al estado del inmueble (contrato subido → en venta; vendido → vendido y pedir recomendación).
function proc_inmueble_estado(int $iid): void {
    $i = proc_inm($iid); if (!$i) return; $p = crm_bd();
    $s = $p->prepare('SELECT * FROM procesos WHERE tipo=\'vendedor\' AND inmueble_id=? ORDER BY id DESC LIMIT 1'); $s->execute([$iid]); $x = $s->fetch(); if (!$x) return;
    if (in_array($i['estado'], ['en_venta', 'en_alquiler', 'reservado'], true) && $x['fase'] !== 'en_venta') proc_mover((int)$x['id'], 'en_venta', '', null);
    if (in_array($i['estado'], ['vendido', 'alquilado'], true) && $x['fase'] !== 'vendido') {
        proc_mover((int)$x['id'], 'vendido', 'recomienda', proc_en('+2 days'));
        $p->prepare('DELETE FROM publicaciones WHERE inmueble_id=?')->execute([$iid]);
    }
}

// Cita elegida por el cliente en su agenda o apuntada por el comercial.
function proc_cita(int $id, string $inicio, ?int $uid): string {
    $x = proc($id); if (!$x) throw new InvalidArgumentException('Ese proceso ya no existe.');
    $t = strtotime($inicio); if (!$t || $t < time() - 3600) throw new InvalidArgumentException('Ese día y hora ya han pasado.');
    $p = crm_bd(); $ini = date('Y-m-d\TH:i', $t); $s = $p->prepare('SELECT responsable FROM contactos WHERE id=?'); $s->execute([$x['contacto_id']]); $resp = $s->fetchColumn(); $resp = $resp === false || $resp === null ? $uid : (int)$resp;
    $p->prepare('UPDATE citas SET estado=\'cambiada\' WHERE proceso_id=? AND estado=\'activa\'')->execute([$id]);
    $p->prepare('INSERT INTO citas (proceso_id,contacto_id,inmueble_id,responsable,inicio,minutos,creado) VALUES (?,?,?,?,?,?,?)')->execute([$id, $x['contacto_id'], $x['inmueble_id'], $resp, $ini, agenda_cfg()['minutos'], crm_ahora()]);
    $fase = $x['tipo'] === 'vendedor' ? 'gestion_venta' : ($x['fase'] === 'segunda_visita' || proc_visitas($id) ? 'segunda_visita' : 'visita');
    proc_mover($id, $fase, 'cita', $ini); proc_anotar($x, $uid, ($uid ? 'Visita apuntada' : 'El cliente ha elegido visita en la agenda') . ' para el ' . date('d/m/Y \a \l\a\s H:i', $t) . '.', 'visita');
    $p->prepare('UPDATE contactos SET etapa=\'visita\', actualizado=? WHERE id=?')->execute([crm_ahora(), $x['contacto_id']]);
    return 'Visita el ' . date('d/m \a \l\a\s H:i', $t) . '. Pasa a ' . mb_strtoupper(PROC_FASES[$x['tipo']][$fase]) . '.';
}
function proc_visitas(int $id): int { $s = crm_bd()->prepare('SELECT COUNT(*) FROM citas WHERE proceso_id=? AND estado=\'hecha\''); $s->execute([$id]); return (int)$s->fetchColumn(); }

// ---------- agenda ----------
function agenda_cfg(): array { $c = json_decode((string)ajuste('agenda'), true) ?: []; return ['dias' => $c['dias'] ?? [], 'minutos' => max(15, (int)($c['minutos'] ?? 60)), 'antelacion' => (int)($c['antelacion'] ?? 12)]; }
// Huecos libres de los próximos 21 días. Sin horario puesto por Dirección no se inventa ninguno.
function agenda_huecos(?int $resp): array {
    $c = agenda_cfg(); $out = []; $min = time() + $c['antelacion'] * 3600;
    $s = crm_bd()->prepare('SELECT inicio, minutos FROM citas WHERE estado=\'activa\' AND (responsable IS ? OR responsable IS NULL OR ? IS NULL)'); $s->execute([$resp, $resp]);
    $ocup = array_map(fn($x) => [strtotime($x['inicio']), strtotime($x['inicio']) + 60 * (int)$x['minutos']], $s->fetchAll());
    for ($d = 0; $d <= 21; $d++) {
        $f = date('Y-m-d', strtotime("+$d days")); foreach ($c['dias'][date('N', strtotime($f))] ?? [] as $tr) {
            $fin = strtotime("$f {$tr[1]}"); for ($t = strtotime("$f {$tr[0]}"); $t + 60 * $c['minutos'] <= $fin; $t += 60 * $c['minutos']) {
                if ($t < $min) continue; foreach ($ocup as $o) if ($t < $o[1] && $t + 60 * $c['minutos'] > $o[0]) continue 2;
                $out[$f][] = date('H:i', $t); } } }
    return $out;
}

// Cuántos pasan de una fase a la siguiente: cuantos más captemos, más venderemos.
function proc_embudo(): array {
    $q = crm_bd()->query('SELECT x.tipo, f.fase, COUNT(DISTINCT f.proceso_id) n FROM proceso_fases f JOIN procesos x ON x.id=f.proceso_id GROUP BY x.tipo, f.fase')->fetchAll(); $t = [];
    foreach ($q as $r) $t[$r['tipo']][$r['fase']] = (int)$r['n'];
    // «Vendido» solo cuenta lo que hemos vendido nosotros, no a quien vendió por su cuenta
    $t['vendedor']['vendido'] = (int)crm_bd()->query("SELECT COUNT(DISTINCT a.proceso_id) FROM proceso_fases a JOIN proceso_fases b ON b.proceso_id=a.proceso_id AND b.fase='en_venta' JOIN procesos x ON x.id=a.proceso_id AND x.tipo='vendedor' WHERE a.fase='vendido'")->fetchColumn(); return $t;
}
